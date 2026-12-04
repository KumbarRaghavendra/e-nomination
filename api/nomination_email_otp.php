<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;

header('Content-Type: application/json; charset=utf-8');

function nominationOtpResponse(int $status, string $message): void
{
    http_response_code($status);
    echo json_encode(['message' => $message]);
    exit;
}

function sendNominationEmailOtp(string $recipient, string $name, string $otp): void
{
    $mailConfig = require __DIR__ . '/../config/mail.php';
    if ($mailConfig['host'] === '' || $mailConfig['username'] === '' || $mailConfig['password'] === '' || $mailConfig['from_email'] === '') {
        throw new RuntimeException('Email delivery is not configured.');
    }

    $smtpPassword = str_replace(' ', '', $mailConfig['password']);
    if (strcasecmp($mailConfig['host'], 'smtp.gmail.com') === 0 && strlen($smtpPassword) !== 16) {
        throw new RuntimeException('Email delivery is not configured correctly.');
    }

    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $mailConfig['host'];
    $mail->Port = $mailConfig['port'];
    $mail->SMTPAuth = true;
    $mail->Username = $mailConfig['username'];
    $mail->Password = $smtpPassword;
    $mail->SMTPSecure = $mailConfig['encryption'] === 'ssl'
        ? PHPMailer::ENCRYPTION_SMTPS
        : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom($mailConfig['from_email'], $mailConfig['from_name']);
    $mail->addAddress($recipient, $name);
    $mail->Subject = 'Verify your nomination email';
    $mail->isHTML(true);
    $mail->Body = '<p>Hello ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',</p><p>Your nomination verification OTP is:</p><h2>' . htmlspecialchars($otp, ENT_QUOTES, 'UTF-8') . '</h2><p>This OTP expires in 5 minutes.</p>';
    $mail->AltBody = "Hello {$name},\n\nYour nomination verification OTP is {$otp}\n\nThis OTP expires in 5 minutes.";
    $mail->send();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    nominationOtpResponse(405, 'Use POST to request or verify an OTP.');
}

try {
    verifyCsrf();
    $user = currentUser();
    if (!$user) {
        nominationOtpResponse(401, 'Please log in to verify your nomination email.');
    }

    $action = (string) ($_POST['action'] ?? '');
    $aadhaarRef = trim((string) ($_POST['aadhaar_ref'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    if ($aadhaarRef === '' || strlen($aadhaarRef) > 50 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        nominationOtpResponse(422, 'Enter a valid Aadhaar/reference number and email address.');
    }

    $recordQuery = db()->prepare(
        'SELECT aadhaar_ref, candidate_name, email
         FROM dummy_aadhaar_records
         WHERE LOWER(TRIM(aadhaar_ref)) = LOWER(TRIM(:aadhaar_ref))
         LIMIT 1'
    );
    $recordQuery->execute(['aadhaar_ref' => $aadhaarRef]);
    $aadhaarRecord = $recordQuery->fetch();
    if (
        !$aadhaarRecord
        || trim((string) $aadhaarRecord['email']) === ''
        || !hash_equals(strtolower(trim((string) $aadhaarRecord['email'])), $email)
    ) {
        nominationOtpResponse(422, 'The Aadhaar/reference number and email could not be verified against the record.');
    }

    $canonicalAadhaarRef = (string) $aadhaarRecord['aadhaar_ref'];
    $registeredEmail = strtolower(trim((string) $aadhaarRecord['email']));
    $pdo = db();
    $userId = (int) $user['id'];

    if ($action === 'send') {
        $lockName = 'nom_otp:' . substr(hash('sha256', $userId . ':' . strtolower($canonicalAadhaarRef)), 0, 56);
        $lock = $pdo->prepare('SELECT GET_LOCK(:lock_name, 10)');
        $lock->execute(['lock_name' => $lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            nominationOtpResponse(429, 'Please try requesting the OTP again shortly.');
        }

        try {
            $pdo->beginTransaction();
            $existingQuery = $pdo->prepare(
                'SELECT resend_after, daily_send_date, daily_send_count
                 FROM nomination_email_otps
                 WHERE user_id = :user_id AND aadhaar_ref = :aadhaar_ref
                 LIMIT 1 FOR UPDATE'
            );
            $existingQuery->execute([
                'user_id' => $userId,
                'aadhaar_ref' => $canonicalAadhaarRef,
            ]);
            $existing = $existingQuery->fetch();
            $today = date('Y-m-d');
            $sendCount = $existing && (string) $existing['daily_send_date'] === $today
                ? (int) $existing['daily_send_count']
                : 0;
            if ($existing && strtotime((string) $existing['resend_after']) > time()) {
                $waitSeconds = strtotime((string) $existing['resend_after']) - time();
                throw new RuntimeException('Wait ' . $waitSeconds . ' seconds before requesting another OTP.');
            }
            if ($sendCount >= 3) {
                throw new RuntimeException('The daily OTP send limit has been reached. Try again tomorrow.');
            }

            $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $now = date('Y-m-d H:i:s');
            $upsert = $pdo->prepare(
                'INSERT INTO nomination_email_otps
                    (user_id, aadhaar_ref, email, otp_hash, expires_at, resend_after, daily_send_date,
                     daily_send_count, attempt_count, verified_at, used_at, created_at)
                 VALUES
                    (:user_id, :aadhaar_ref, :email, :otp_hash, :expires_at, :resend_after, :daily_send_date,
                     1, 0, NULL, NULL, :created_at)
                 ON DUPLICATE KEY UPDATE
                    email = VALUES(email),
                    otp_hash = VALUES(otp_hash),
                    expires_at = VALUES(expires_at),
                    resend_after = VALUES(resend_after),
                    daily_send_count = IF(daily_send_date = VALUES(daily_send_date), daily_send_count + 1, 1),
                    daily_send_date = VALUES(daily_send_date),
                    attempt_count = 0,
                    verified_at = NULL,
                    used_at = NULL,
                    created_at = VALUES(created_at)'
            );
            $upsert->execute([
                'user_id' => $userId,
                'aadhaar_ref' => $canonicalAadhaarRef,
                'email' => $registeredEmail,
                'otp_hash' => hash('sha256', $otp),
                'expires_at' => date('Y-m-d H:i:s', time() + 300),
                'resend_after' => date('Y-m-d H:i:s', time() + 120),
                'daily_send_date' => $today,
                'created_at' => $now,
            ]);

            sendNominationEmailOtp($registeredEmail, (string) $aadhaarRecord['candidate_name'], $otp);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        } finally {
            $releaseLock = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
            $releaseLock->execute(['lock_name' => $lockName]);
        }

        nominationOtpResponse(200, 'A verification OTP was sent to the email registered for this Aadhaar number.');
    }

    if ($action === 'verify') {
        $otp = trim((string) ($_POST['otp'] ?? ''));
        if (!preg_match('/^\d{6}$/', $otp)) {
            nominationOtpResponse(422, 'Enter the 6-digit OTP.');
        }

        $pdo->beginTransaction();
        try {
            $tokenQuery = $pdo->prepare(
                'SELECT id, otp_hash, expires_at, attempt_count, verified_at, used_at
                 FROM nomination_email_otps
                 WHERE user_id = :user_id AND aadhaar_ref = :aadhaar_ref AND email = :email
                 LIMIT 1 FOR UPDATE'
            );
            $tokenQuery->execute([
                'user_id' => $userId,
                'aadhaar_ref' => $canonicalAadhaarRef,
                'email' => $registeredEmail,
            ]);
            $token = $tokenQuery->fetch();
            if (
                !$token
                || $token['used_at'] !== null
                || strtotime((string) $token['expires_at']) <= time()
                || (int) $token['attempt_count'] >= 5
            ) {
                $pdo->rollBack();
                nominationOtpResponse(422, 'This OTP is invalid or expired. Request a new one.');
            }
            if ($token['verified_at'] !== null) {
                $pdo->commit();
                nominationOtpResponse(200, 'Email verified. You can submit your nomination.');
            }
            if (!hash_equals((string) $token['otp_hash'], hash('sha256', $otp))) {
                $attempt = $pdo->prepare('UPDATE nomination_email_otps SET attempt_count = attempt_count + 1 WHERE id = :id');
                $attempt->execute(['id' => $token['id']]);
                $pdo->commit();
                nominationOtpResponse(422, 'The OTP is incorrect.');
            }

            $verified = $pdo->prepare('UPDATE nomination_email_otps SET verified_at = NOW() WHERE id = :id');
            $verified->execute(['id' => $token['id']]);
            $pdo->commit();
            nominationOtpResponse(200, 'Email verified. You can submit your nomination.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    nominationOtpResponse(400, 'Invalid OTP action.');
} catch (PDOException $e) {
    error_log('Nomination email OTP database error: ' . $e->getMessage());
    nominationOtpResponse(500, 'The email verification request could not be completed. Please try again.');
} catch (RuntimeException $e) {
    nominationOtpResponse(422, $e->getMessage());
} catch (Throwable $e) {
    error_log('Nomination email OTP failed: ' . $e->getMessage());
    nominationOtpResponse(500, 'The email verification request could not be completed. Please try again.');
}

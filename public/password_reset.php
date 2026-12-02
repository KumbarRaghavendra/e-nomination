<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';

require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$allowedTypes = ['candidate', 'party', 'admin', 'police'];
$accountType = $_GET['account'] ?? $_POST['account_type'] ?? 'candidate';
if (!in_array($accountType, $allowedTypes, true)) {
    $accountType = 'candidate';
}
$labels = [
    'candidate' => 'Candidate',
    'party' => 'Party Administrator',
    'admin' => 'Election Administrator',
    'police' => 'Police Station',
];

function findPasswordResetAccount(string $accountType, string $email): ?array
{
    $email = strtolower(trim($email));
    if ($email === '') {
        return null;
    }
    if ($accountType === 'candidate') {
        $stmt = db()->prepare('SELECT id, email, name AS display_name FROM users WHERE LOWER(email) = :email LIMIT 1');
    } elseif ($accountType === 'party') {
        $stmt = db()->prepare('SELECT id, email, full_name AS display_name FROM party_admins WHERE LOWER(email) = :email AND is_active = 1 LIMIT 1');
    } elseif ($accountType === 'admin') {
        $stmt = db()->prepare('SELECT id, email, full_name AS display_name FROM admin_users WHERE LOWER(email) = :email AND is_active = 1 LIMIT 1');
    } else {
        $stmt = db()->prepare('SELECT id, email, officer_name AS display_name FROM police_stations WHERE LOWER(email) = :email AND is_active = 1 LIMIT 1');
    }
    $stmt->execute(['email' => $email]);
    $account = $stmt->fetch();
    return $account ?: null;
}

function sendResetOtp(string $recipient, string $name, string $otp): void
{
    $mailConfig = require __DIR__ . '/../config/mail.php';
    if ($mailConfig['host'] === '' || $mailConfig['username'] === '' || $mailConfig['password'] === '' || $mailConfig['from_email'] === '') {
        throw new RuntimeException('Email delivery is not configured. Set SMTP_HOST, SMTP_PORT, SMTP_USERNAME, SMTP_PASSWORD, and SMTP_FROM_EMAIL.');
    }
    $smtpPassword = str_replace(' ', '', $mailConfig['password']);
    if (strcasecmp($mailConfig['host'], 'smtp.gmail.com') === 0 && strlen($smtpPassword) !== 16) {
        throw new RuntimeException('Configure a valid 16-character Gmail app password in SMTP_PASSWORD. Do not use your Google account password or a 6-digit OTP.');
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
    $mail->Subject = 'Your password reset OTP';
    $mail->isHTML(true);
    $mail->Body = '<p>Hello ' . htmlspecialchars($name) . ',</p><p>Your password reset OTP is:</p><h2>' . htmlspecialchars($otp) . '</h2><p>This OTP expires in 5 minutes.</p>';
    $mail->AltBody = "Hello {$name},\n\nYour password reset OTP is {$otp}\n\nThis OTP expires in 5 minutes.";
    $mail->send();
}

$email = trim($_POST['email'] ?? $_GET['email'] ?? '');
$step = 'email';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $action = $_POST['action'] ?? 'send';

        if ($action === 'send') {
            $account = findPasswordResetAccount($accountType, $email);
            if (!$account) {
                throw new RuntimeException('No active account was found with that email address.');
            }

            $otpCheck = db()->prepare(
                'SELECT resend_after FROM password_reset_otps
                 WHERE account_type = :account_type AND account_id = :account_id LIMIT 1'
            );
            $otpCheck->execute(['account_type' => $accountType, 'account_id' => (int) $account['id']]);
            $existing = $otpCheck->fetch();
            if ($existing && strtotime((string) $existing['resend_after']) > time()) {
                $seconds = strtotime((string) $existing['resend_after']) - time();
                throw new RuntimeException('Please wait ' . $seconds . ' seconds before requesting another OTP.');
            }

            $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $otpHash = hash('sha256', $otp);
            $now = date('Y-m-d H:i:s');
            $expires = date('Y-m-d H:i:s', time() + 300);
            $resendAfter = date('Y-m-d H:i:s', time() + 120);

            $pdo = db();
            $pdo->beginTransaction();
            $upsert = $pdo->prepare(
                'INSERT INTO password_reset_otps (account_type, account_id, otp_hash, expires_at, resend_after, used_at, created_at)
                 VALUES (:account_type, :account_id, :otp_hash, :expires_at, :resend_after, NULL, :created_at)
                 ON DUPLICATE KEY UPDATE otp_hash = VALUES(otp_hash), expires_at = VALUES(expires_at),
                   resend_after = VALUES(resend_after), used_at = NULL, created_at = VALUES(created_at)'
            );
            $upsert->execute([
                'account_type' => $accountType,
                'account_id' => (int) $account['id'],
                'otp_hash' => $otpHash,
                'expires_at' => $expires,
                'resend_after' => $resendAfter,
                'created_at' => $now,
            ]);
            try {
                sendResetOtp((string) $account['email'], (string) $account['display_name'], $otp);
                $pdo->commit();
            } catch (Throwable $mailError) {
                $pdo->rollBack();
                throw $mailError;
            }

            $_SESSION['password_reset_request'] = [
                'account_type' => $accountType,
                'account_id' => (int) $account['id'],
                'email' => (string) $account['email'],
            ];
            setFlash('A 6-digit OTP was sent to your email. It expires in 5 minutes.', 'success');
        } elseif ($action === 'reset') {
            $request = $_SESSION['password_reset_request'] ?? null;
            $otp = trim($_POST['otp'] ?? '');
            $password = $_POST['password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            if (!$request || $request['account_type'] !== $accountType) {
                throw new RuntimeException('Please request a new OTP first.');
            }
            if (!preg_match('/^\d{6}$/', $otp)) {
                throw new RuntimeException('Enter the 6-digit OTP.');
            }
            if (strlen($password) < 8) {
                throw new RuntimeException('The new password must be at least 8 characters.');
            }
            if ($password !== $confirmPassword) {
                throw new RuntimeException('Passwords do not match.');
            }

            $tokenStmt = db()->prepare(
                'SELECT otp_hash, expires_at, used_at
                 FROM password_reset_otps
                 WHERE account_type = :account_type AND account_id = :account_id LIMIT 1'
            );
            $tokenStmt->execute([
                'account_type' => $accountType,
                'account_id' => (int) $request['account_id'],
            ]);
            $token = $tokenStmt->fetch();
            if (!$token || $token['used_at'] !== null) {
                throw new RuntimeException('This OTP is no longer valid. Request a new one.');
            }
            if (strtotime((string) $token['expires_at']) < time()) {
                throw new RuntimeException('This OTP has expired. Request a new one.');
            }
            if (!hash_equals((string) $token['otp_hash'], hash('sha256', $otp))) {
                throw new RuntimeException('The OTP is incorrect.');
            }

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $tables = [
                'candidate' => 'users',
                'party' => 'party_admins',
                'admin' => 'admin_users',
                'police' => 'police_stations',
            ];
            $update = db()->prepare('UPDATE ' . $tables[$accountType] . ' SET password_hash = :password_hash WHERE id = :id');
            $update->execute(['password_hash' => $passwordHash, 'id' => (int) $request['account_id']]);

            $used = db()->prepare(
                'UPDATE password_reset_otps SET used_at = NOW()
                 WHERE account_type = :account_type AND account_id = :account_id'
            );
            $used->execute(['account_type' => $accountType, 'account_id' => (int) $request['account_id']]);
            unset($_SESSION['password_reset_request']);

            $loginPaths = [
                'candidate' => '/public/login.php',
                'party' => '/party/login.php',
                'admin' => '/admin/login.php',
                'police' => '/police/login.php',
            ];
            setFlash('Password reset successful. Please log in.', 'success');
            redirect($loginPaths[$accountType]);
        }
    } catch (Exception $e) {
        setFlash('The OTP email could not be sent: ' . $e->getMessage(), 'danger');
    } catch (RuntimeException $e) {
        setFlash($e->getMessage(), 'danger');
    } catch (Throwable $e) {
        error_log('Password reset failed: ' . $e->getMessage());
        setFlash('Password reset could not be completed. Please try again.', 'danger');
    }
}

if (isset($_SESSION['password_reset_request']) && $_SESSION['password_reset_request']['account_type'] === $accountType) {
    $step = 'otp';
    $email = $_SESSION['password_reset_request']['email'];
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-lg-5">
        <div class="card p-4">
            <h3 class="mb-2">Reset <?= htmlspecialchars($labels[$accountType]) ?> Password</h3>
            <p class="text-muted">The OTP is valid for 5 minutes. Another OTP can be requested after 2 minutes.</p>
            <?php displayFlash(); ?>

            <?php if ($step === 'email'): ?>
                <form method="post">
                    <?= csrfField(); ?>
                    <input type="hidden" name="account_type" value="<?= htmlspecialchars($accountType) ?>">
                    <input type="hidden" name="action" value="send">
                    <div class="mb-3">
                        <label class="form-label" for="email">Registered email address</label>
                        <input id="email" name="email" type="email" class="form-control" value="<?= htmlspecialchars($email) ?>" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Send OTP</button>
                </form>
            <?php else: ?>
                <form method="post" class="mb-3">
                    <?= csrfField(); ?>
                    <input type="hidden" name="account_type" value="<?= htmlspecialchars($accountType) ?>">
                    <input type="hidden" name="email" value="<?= htmlspecialchars($email) ?>">
                    <input type="hidden" name="action" value="send">
                    <p class="mb-2">OTP sent to <strong><?= htmlspecialchars($email) ?></strong>.</p>
                    <p class="mb-1">Didn't receive it?</p>
                    <button type="submit" class="btn btn-link p-0">Resend OTP</button>
                </form>
                <hr>
                <form method="post">
                    <?= csrfField(); ?>
                    <input type="hidden" name="account_type" value="<?= htmlspecialchars($accountType) ?>">
                    <input type="hidden" name="email" value="<?= htmlspecialchars($email) ?>">
                    <input type="hidden" name="action" value="reset">
                    <div class="mb-3">
                        <label class="form-label" for="otp">6-digit OTP</label>
                        <input id="otp" name="otp" class="form-control" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="password">New password</label>
                        <input id="password" name="password" type="password" class="form-control" minlength="8" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="confirm_password">Confirm new password</label>
                        <input id="confirm_password" name="confirm_password" type="password" class="form-control" minlength="8" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Reset password</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

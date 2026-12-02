<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function sendRegistrationOtp(string $recipient, string $name, string $otp): void
{
    $mailConfig = require __DIR__ . '/../config/mail.php';
    if ($mailConfig['host'] === '' || $mailConfig['username'] === '' || $mailConfig['password'] === '' || $mailConfig['from_email'] === '') {
        throw new RuntimeException('Email delivery is not configured. Set SMTP_HOST, SMTP_PORT, SMTP_USERNAME, SMTP_PASSWORD, and SMTP_FROM_EMAIL.');
    }
    $smtpPassword = str_replace(' ', '', $mailConfig['password']);
    if (strcasecmp($mailConfig['host'], 'smtp.gmail.com') === 0 && strlen($smtpPassword) !== 16) {
        throw new RuntimeException('Configure a valid 16-character Gmail app password in SMTP_PASSWORD.');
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
    $mail->Subject = 'Verify your email - Candidate Registration';
    $mail->isHTML(true);
    $mail->Body = '<p>Hello ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',</p><p>Your account verification OTP is:</p><h2>' . htmlspecialchars($otp, ENT_QUOTES, 'UTF-8') . '</h2><p>This OTP expires in 5 minutes.</p>';
    $mail->AltBody = "Hello {$name},\n\nYour account verification OTP is {$otp}\n\nThis OTP expires in 5 minutes.";
    $mail->send();
}

$flow = $_GET['flow'] ?? '';
if (!in_array($flow, ['normal', 'party'], true)) {
    $flow = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['start'] ?? '') === '1') {
    unset($_SESSION['candidate_registration_pending']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $action = $_POST['action'] ?? 'register';

        if ($action === 'register') {
            if (empty($_POST['name']) || empty($_POST['mobile']) || empty($_POST['email']) || empty($_POST['caste_category']) || empty($_POST['password']) || empty($_POST['confirm_password'])) {
                throw new RuntimeException('All fields are required.');
            }
            $casteCategory = trim($_POST['caste_category']);
            if (!in_array($casteCategory, ['General', 'SC', 'ST', 'OBC'], true)) {
                throw new RuntimeException('Please select a valid caste category.');
            }
            if ($_POST['password'] !== $_POST['confirm_password']) {
                throw new RuntimeException('Passwords do not match.');
            }
            if (strlen((string) $_POST['password']) < 8) {
                throw new RuntimeException('Password must be at least 8 characters.');
            }

            $name = trim((string) $_POST['name']);
            $mobile = trim((string) $_POST['mobile']);
            $email = strtolower(trim((string) $_POST['email']));
            $password = (string) $_POST['password'];
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Enter a valid email address.');
            }

            $check = db()->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
            $check->execute(['email' => $email]);
            if ($check->fetch()) {
                throw new RuntimeException('This email is already registered.');
            }

            $_SESSION['candidate_registration_pending'] = [
                'name' => $name,
                'mobile' => $mobile,
                'email' => $email,
                'caste_category' => $casteCategory,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ];
            $action = 'send';
        }

        if ($action === 'send') {
            $pending = $_SESSION['candidate_registration_pending'] ?? null;
            if (!$pending) {
                throw new RuntimeException('Please submit the registration form first.');
            }
            $email = (string) $pending['email'];
            $lockName = 'email_otp:' . hash('sha256', $email);
            $lockStmt = db()->prepare('SELECT GET_LOCK(:lock_name, 10)');
            $lockStmt->execute(['lock_name' => $lockName]);
            if ((int) $lockStmt->fetchColumn() !== 1) {
                throw new RuntimeException('Please try requesting the OTP again.');
            }

            $pdo = db();
            $pdo->beginTransaction();
            $otpRow = $pdo->prepare(
                'SELECT resend_after, daily_send_date, daily_send_count
                 FROM email_verification_otps WHERE email = :email LIMIT 1 FOR UPDATE'
            );
            $otpRow->execute(['email' => $email]);
            $existing = $otpRow->fetch();

            $today = date('Y-m-d');
            $sendCount = $existing && (string) $existing['daily_send_date'] === $today
                ? (int) $existing['daily_send_count']
                : 0;
            if ($existing && strtotime((string) $existing['resend_after']) > time()) {
                $seconds = strtotime((string) $existing['resend_after']) - time();
                $pdo->rollBack();
                db()->prepare('SELECT RELEASE_LOCK(:lock_name)')->execute(['lock_name' => $lockName]);
                throw new RuntimeException('Please wait ' . $seconds . ' seconds before requesting another OTP.');
            }
            if ($sendCount >= 3) {
                $pdo->rollBack();
                db()->prepare('SELECT RELEASE_LOCK(:lock_name)')->execute(['lock_name' => $lockName]);
                throw new RuntimeException('You have reached the 3 OTP sends allowed per day. Try again tomorrow.');
            }

            $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $otpHash = hash('sha256', $otp);
            $now = date('Y-m-d H:i:s');
            $expires = date('Y-m-d H:i:s', time() + 300);
            $resendAfter = date('Y-m-d H:i:s', time() + 120);
            $upsert = $pdo->prepare(
                'INSERT INTO email_verification_otps
                    (email, otp_hash, expires_at, resend_after, daily_send_date, daily_send_count, used_at, created_at)
                 VALUES
                    (:email, :otp_hash, :expires_at, :resend_after, :daily_send_date, 1, NULL, :created_at)
                 ON DUPLICATE KEY UPDATE
                    otp_hash = VALUES(otp_hash),
                    expires_at = VALUES(expires_at),
                    resend_after = VALUES(resend_after),
                    daily_send_count = IF(daily_send_date = VALUES(daily_send_date), daily_send_count + 1, 1),
                    daily_send_date = VALUES(daily_send_date),
                    used_at = NULL,
                    created_at = VALUES(created_at)'
            );
            $upsert->execute([
                'email' => $email,
                'otp_hash' => $otpHash,
                'expires_at' => $expires,
                'resend_after' => $resendAfter,
                'daily_send_date' => $today,
                'created_at' => $now,
            ]);

            try {
                sendRegistrationOtp($email, (string) $pending['name'], $otp);
                $pdo->commit();
                db()->prepare('SELECT RELEASE_LOCK(:lock_name)')->execute(['lock_name' => $lockName]);
            } catch (Throwable $mailError) {
                $pdo->rollBack();
                db()->prepare('SELECT RELEASE_LOCK(:lock_name)')->execute(['lock_name' => $lockName]);
                throw $mailError;
            }
            setFlash('A 6-digit OTP was sent to ' . $email . '. It expires in 5 minutes.', 'success');
        } elseif ($action === 'verify') {
            $pending = $_SESSION['candidate_registration_pending'] ?? null;
            if (!$pending) {
                throw new RuntimeException('Please submit the registration form and request a new OTP.');
            }
            $otp = trim((string) ($_POST['otp'] ?? ''));
            if (!preg_match('/^\d{6}$/', $otp)) {
                throw new RuntimeException('Enter the 6-digit OTP.');
            }

            $tokenStmt = db()->prepare(
                'SELECT otp_hash, expires_at, used_at
                 FROM email_verification_otps WHERE email = :email LIMIT 1'
            );
            $tokenStmt->execute(['email' => (string) $pending['email']]);
            $token = $tokenStmt->fetch();
            if (!$token || $token['used_at'] !== null) {
                throw new RuntimeException('This OTP is no longer valid. Request a new one.');
            }
            if (strtotime((string) $token['expires_at']) <= time()) {
                throw new RuntimeException('This OTP has expired. Request a new one.');
            }
            if (!hash_equals((string) $token['otp_hash'], hash('sha256', $otp))) {
                throw new RuntimeException('The OTP is incorrect.');
            }

            $pdo = db();
            $pdo->beginTransaction();
            try {
                $check = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
                $check->execute(['email' => (string) $pending['email']]);
                if ($check->fetch()) {
                    throw new RuntimeException('This email is already registered.');
                }

                $insertUser = $pdo->prepare(
                    'INSERT INTO users
                        (name, mobile, email, caste_category, password_hash, email_verified_at, created_at)
                     VALUES
                        (:name, :mobile, :email, :caste_category, :password_hash, NOW(), NOW())'
                );
                $insertUser->execute([
                    'name' => (string) $pending['name'],
                    'mobile' => (string) $pending['mobile'],
                    'email' => (string) $pending['email'],
                    'caste_category' => (string) $pending['caste_category'],
                    'password_hash' => (string) $pending['password_hash'],
                ]);
                $userId = (int) $pdo->lastInsertId();

                $role = $pdo->prepare('INSERT INTO user_roles (user_id, role_name) VALUES (:user_id, :role_name)');
                $role->execute(['user_id' => $userId, 'role_name' => 'candidate']);
                $used = $pdo->prepare(
                    'UPDATE email_verification_otps SET used_at = NOW() WHERE email = :email'
                );
                $used->execute(['email' => (string) $pending['email']]);
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }

            unset($_SESSION['candidate_registration_pending']);
            setFlash('Email verified. Registration successful. Please log in.', 'success');
            redirect('/public/login.php' . ($flow !== '' ? '?flow=' . rawurlencode($flow) : ''));
        }
    } catch (PDOException $e) {
        error_log('Candidate registration failed: ' . $e->getMessage());
        setFlash('Registration could not be completed. Please try again.', 'danger');
    } catch (RuntimeException $e) {
        setFlash($e->getMessage(), 'danger');
    } catch (Exception $e) {
        setFlash('The OTP email could not be sent: ' . $e->getMessage(), 'danger');
    } catch (Throwable $e) {
        error_log('Candidate registration verification failed: ' . $e->getMessage());
        setFlash('Registration could not be completed. Please try again.', 'danger');
    }
}

$registrationOtpState = null;
if (isset($_SESSION['candidate_registration_pending'])) {
    $otpStateStmt = db()->prepare(
        'SELECT resend_after, daily_send_date, daily_send_count
         FROM email_verification_otps WHERE email = :email LIMIT 1'
    );
    $otpStateStmt->execute([
        'email' => (string) $_SESSION['candidate_registration_pending']['email'],
    ]);
    $registrationOtpState = $otpStateStmt->fetch() ?: null;
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2>Candidate Registration</h2>
    <p class="mb-0 text-muted">Create a new account to begin your nomination process.</p>
</div>

<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="card p-4">
            <?php displayFlash(); ?>
                        <?php if (isset($_SESSION['candidate_registration_pending'])): ?>
                        <?php $pending = $_SESSION['candidate_registration_pending']; ?>
                        <form method="post" class="mb-3">
                            <?= csrfField(); ?>
                            <input type="hidden" name="action" value="send">
                            <p class="mb-2">Verification OTP sent to <strong><?= htmlspecialchars((string) $pending['email'], ENT_QUOTES, 'UTF-8') ?></strong>.</p>
                            <p class="mb-2">Up to 3 OTP sends are allowed per day.</p>
                            <p id="otp-resend-countdown" class="small text-muted mb-2" role="status" aria-live="polite"></p>
                            <button id="resend-otp-button" type="submit" class="btn btn-link p-0">Resend OTP</button>
                        </form>
                        <hr>
                        <form method="post">
                            <?= csrfField(); ?>
                            <input type="hidden" name="action" value="verify">
                            <div class="mb-3">
                                <label class="form-label" for="otp">6-digit verification OTP</label>
                                <input id="otp" name="otp" type="text" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" class="form-control" required>
                            </div>
                            <button type="submit" class="btn btn-primary w-100">Verify email and create account</button>
                        </form>
                        <?php else: ?>
                        <form method="post">
                <?= csrfField(); ?>
                            <input type="hidden" name="action" value="register">
                <div class="mb-3">
                    <label class="form-label">Full name</label>
                                <input type="text" name="name" class="form-control" value="<?= htmlspecialchars((string) ($_POST['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Mobile number</label>
                                <input type="tel" name="mobile" class="form-control" value="<?= htmlspecialchars((string) ($_POST['mobile'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Email address</label>
                                <input type="email" name="email" class="form-control" value="<?= htmlspecialchars((string) ($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="caste_category">Caste category</label>
                    <select id="caste_category" name="caste_category" class="form-select" required>
                        <option value="">Select category</option>
                        <?php foreach (['General', 'SC', 'ST', 'OBC'] as $category): ?>
                            <option value="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($category) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Confirm password</label>
                    <input type="password" name="confirm_password" class="form-control" required>
                </div>
                <button type="submit" class="btn btn-primary w-100">Register</button>
            </form>
            <?php endif; ?>
            <p class="mt-3 mb-0 text-center">Already have an account? <a href="<?= htmlspecialchars(appUrl('/public/login.php' . ($flow !== '' ? '?flow=' . rawurlencode($flow) : '')), ENT_QUOTES, 'UTF-8') ?>">Login here</a>.</p>
        </div>
    </div>
</div>

<?php if (isset($_SESSION['candidate_registration_pending'])): ?>
<script>
    (function () {
        const countdown = document.getElementById('otp-resend-countdown');
        const resendButton = document.getElementById('resend-otp-button');
        const resendAt = <?= json_encode(
            $registrationOtpState ? strtotime((string) $registrationOtpState['resend_after']) : 0,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        ) ?>;
        const sendsToday = <?= json_encode(
            $registrationOtpState && (string) $registrationOtpState['daily_send_date'] === date('Y-m-d')
                ? (int) $registrationOtpState['daily_send_count']
                : 0
        ) ?>;

        function updateResendCountdown() {
            if (sendsToday >= 3) {
                countdown.textContent = 'Daily OTP send limit reached. Try again tomorrow.';
                resendButton.disabled = true;
                return;
            }

            const secondsRemaining = Math.max(0, resendAt - Math.floor(Date.now() / 1000));
            if (secondsRemaining === 0) {
                countdown.textContent = 'You can resend the OTP now.';
                resendButton.disabled = false;
                return;
            }

            const minutes = Math.floor(secondsRemaining / 60);
            const seconds = secondsRemaining % 60;
            countdown.textContent = 'Resend available in ' + minutes + ':' + String(seconds).padStart(2, '0');
            resendButton.disabled = true;
        }

        updateResendCountdown();
        window.setInterval(updateResendCountdown, 1000);
    })();
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

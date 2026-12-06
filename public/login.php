<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';

$flow = $_GET['flow'] ?? '';
if (!in_array($flow, ['normal', 'party'], true)) {
    $flow = '';
}

if (currentUser()) {
    redirect($flow !== '' ? '/public/new_nomination.php?flow=' . rawurlencode($flow) : '/public/dashboard.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        if ($email === '' || $password === '') {
            throw new RuntimeException('Email and password are required.');
        }

        $stmt = db()->prepare('SELECT * FROM users WHERE BINARY email = BINARY :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            throw new RuntimeException('Invalid email or password.');
        }
        if (isset($user['email_verified_at']) && $user['email_verified_at'] === null) {
            throw new RuntimeException('Please verify your email before logging in.');
        }

        unset($_SESSION['party_admin'], $_SESSION['admin'], $_SESSION['police_officer']);
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
        ];
        session_regenerate_id(true);
        if ($flow !== '') {
            $_SESSION['candidate_nomination_flow'] = $flow;
        } else {
            unset($_SESSION['candidate_nomination_flow']);
        }
        setFlash('Login successful.', 'success');
        redirect($flow !== '' ? '/public/new_nomination.php?flow=' . rawurlencode($flow) : '/public/dashboard.php');
    } catch (RuntimeException $e) {
        setFlash($e->getMessage(), 'danger');
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-lg-5">
        <div class="card p-4">
            <h3 class="mb-3">Candidate Login</h3>
            <?php displayFlash(); ?>
            <form method="post">
                <?= csrfField(); ?>
                <div class="mb-3">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" class="form-control" required>
                </div>
                <button type="submit" class="btn btn-primary w-100">Log in</button>
            </form>
            <p class="mt-3 mb-1 text-center"><a href="<?= htmlspecialchars(appUrl('/public/password_reset.php?account=candidate'), ENT_QUOTES, 'UTF-8') ?>">Forgot password? Reset with OTP</a></p>
            <p class="mb-0 text-center">New candidate? <a href="<?= htmlspecialchars(appUrl('/public/register.php?start=1' . ($flow !== '' ? '&flow=' . rawurlencode($flow) : '')), ENT_QUOTES, 'UTF-8') ?>">Create an account</a>.</p>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';

if (currentAdmin()) {
    redirect('/admin/dashboard.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        if ($username === '' || $password === '') {
            throw new RuntimeException('Both username and password are required.');
        }
        $stmt = db()->prepare('SELECT * FROM admin_users WHERE username = :username LIMIT 1');
        $stmt->execute(['username' => $username]);
        $admin = $stmt->fetch();
        if (!$admin || !password_verify($password, $admin['password_hash'])) {
            throw new RuntimeException('Invalid admin credentials.');
        }
        $_SESSION['admin'] = ['id' => (int) $admin['id'], 'username' => $admin['username'], 'full_name' => $admin['full_name']];
        session_regenerate_id(true);
        setFlash('Administrator login successful.', 'success');
        redirect('/admin/dashboard.php');
    } catch (RuntimeException $e) {
        setFlash($e->getMessage(), 'danger');
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
    <div class="col-lg-5">
        <div class="card p-4">
            <h3 class="mb-3">Election System Administrator Login</h3>
            <?php displayFlash(); ?>
            <form method="post">
                <?= csrfField(); ?>
                <div class="mb-3">
                    <label class="form-label">Username</label>
                    <input type="text" name="username" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" class="form-control" required>
                </div>
                <button type="submit" class="btn btn-primary w-100">Login</button>
            </form>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

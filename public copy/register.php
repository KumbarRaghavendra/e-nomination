<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        if (empty($_POST['name']) || empty($_POST['mobile']) || empty($_POST['email']) || empty($_POST['password']) || empty($_POST['confirm_password'])) {
            throw new RuntimeException('All fields are required.');
        }
        if ($_POST['password'] !== $_POST['confirm_password']) {
            throw new RuntimeException('Passwords do not match.');
        }
        $name = trim($_POST['name']);
        $mobile = trim($_POST['mobile']);
        $email = trim($_POST['email']);
        $password = $_POST['password'];

        $check = db()->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $check->execute(['email' => strtolower($email)]);
        if ($check->fetch()) {
            throw new RuntimeException('This email is already registered.');
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $insertUser = db()->prepare('INSERT INTO users (name, mobile, email, password_hash, created_at) VALUES (:name, :mobile, :email, :password_hash, NOW())');
        $insertUser->execute([
            'name' => $name,
            'mobile' => $mobile,
            'email' => strtolower($email),
            'password_hash' => $hash,
        ]);
        $userId = (int) db()->lastInsertId();

        $role = db()->prepare('INSERT INTO user_roles (user_id, role_name) VALUES (:user_id, :role_name)');
        $role->execute(['user_id' => $userId, 'role_name' => 'candidate']);

        setFlash('Registration successful. Please log in.', 'success');
        redirect('/public/login.php');
    } catch (RuntimeException $e) {
        setFlash($e->getMessage(), 'danger');
    }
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
            <form method="post">
                <?= csrfField(); ?>
                <div class="mb-3">
                    <label class="form-label">Full name</label>
                    <input type="text" name="name" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Mobile number</label>
                    <input type="tel" name="mobile" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Email address</label>
                    <input type="email" name="email" class="form-control" required>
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
            <p class="mt-3 mb-0 text-center">Already have an account? <a href="/public/login.php">Login here</a>.</p>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

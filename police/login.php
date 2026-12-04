<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';

if (currentPoliceOfficer()) {
    redirect('/police/dashboard.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        if ($username === '' || $password === '') {
            throw new RuntimeException('Username and password are required.');
        }

        $stmt = db()->prepare(
            'SELECT ps.id, ps.username, ps.password_hash, ps.officer_name, ps.station_name,
                    ps.district_id, ps.mandal_id, d.district_name, m.mandal_name
             FROM police_stations ps
             JOIN districts d ON d.id = ps.district_id
             JOIN mandals m ON m.id = ps.mandal_id
             WHERE BINARY ps.username = BINARY :username AND ps.is_active = 1
             LIMIT 1'
        );
        $stmt->execute(['username' => $username]);
        $station = $stmt->fetch();
        if (!$station || !password_verify($password, $station['password_hash'])) {
            throw new RuntimeException('Invalid police station credentials.');
        }

        unset($_SESSION['user'], $_SESSION['party_admin'], $_SESSION['admin']);
        $_SESSION['police_officer'] = [
            'id' => (int) $station['id'],
            'station_id' => (int) $station['id'],
            'username' => $station['username'],
            'officer_name' => $station['officer_name'],
            'station_name' => $station['station_name'],
            'district_name' => $station['district_name'],
            'mandal_name' => $station['mandal_name'],
        ];
        session_regenerate_id(true);
        setFlash('Police station login successful.', 'success');
        redirect('/police/dashboard.php');
    } catch (RuntimeException $e) {
        setFlash($e->getMessage(), 'danger');
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<section class="police-login-layout">
    <div class="police-login-aside">
        <img src="<?= htmlspecialchars(appUrl('/assets/img/ap-police-emblems.png'), ENT_QUOTES, 'UTF-8') ?>" alt="Government of Andhra Pradesh and AP Police emblems">
        <p class="police-eyebrow">Andhra Pradesh</p>
        <h1>Police Verification Portal</h1>
        <p>Review nomination verification requests assigned to your police station and record an official decision.</p>
    </div>
    <div class="card police-login-card">
        <div class="police-section-kicker">Station access</div>
        <h2 class="h4 mb-2">Officer sign in</h2>
        <p class="text-muted mb-4">Use the credentials provided by the election administrator.</p>
        <?php displayFlash(); ?>
        <form method="post">
            <?= csrfField(); ?>
            <div class="mb-3">
                <label class="form-label" for="username">Station username</label>
                <input id="username" name="username" class="form-control" autocomplete="username" required>
            </div>
            <div class="mb-4">
                <label class="form-label" for="password">Password</label>
                <input id="password" name="password" type="password" class="form-control" autocomplete="current-password" required>
            </div>
            <button type="submit" class="btn btn-police w-100">Sign in to station queue</button>
        </form>
        <a class="police-back-link" href="<?= htmlspecialchars(appUrl('/public/password_reset.php?account=police'), ENT_QUOTES, 'UTF-8') ?>">Forgot password? Reset with OTP</a>
        <a class="police-back-link" href="<?= htmlspecialchars(appUrl('/')) ?>">Back to nomination portal</a>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

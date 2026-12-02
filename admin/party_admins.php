<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requireAdminLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $action = $_POST['action'] ?? '';

        if ($action === 'create') {
            $partyId = (int) ($_POST['party_id'] ?? 0);
            $districtId = (int) ($_POST['district_id'] ?? 0);
            $username = trim($_POST['username'] ?? '');
            $fullName = trim($_POST['full_name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $password = $_POST['password'] ?? '';

            if ($partyId <= 0 || $districtId <= 0 || $username === '' || $fullName === '' || $email === '' || strlen($password) < 6) {
                throw new RuntimeException('Fill every field and use a password of at least 6 characters.');
            }

            $partyCheck = db()->prepare('SELECT COUNT(*) FROM parties WHERE id = :id AND is_active = 1');
            $partyCheck->execute(['id' => $partyId]);
            $districtCheck = db()->prepare('SELECT COUNT(*) FROM districts WHERE id = :id');
            $districtCheck->execute(['id' => $districtId]);
            if ((int) $partyCheck->fetchColumn() !== 1 || (int) $districtCheck->fetchColumn() !== 1) {
                throw new RuntimeException('Select a valid party and district.');
            }

            $duplicateCheck = db()->prepare(
                'SELECT COUNT(*) FROM party_admins
                 WHERE party_id = :party_id AND district_id = :district_id'
            );
            $duplicateCheck->execute([
                'party_id' => $partyId,
                'district_id' => $districtId,
            ]);
            if ((int) $duplicateCheck->fetchColumn() !== 0) {
                throw new RuntimeException('This party already has an administrator for the selected district.');
            }

            $stmt = db()->prepare(
                'INSERT INTO party_admins (party_id, district_id, username, password_hash, full_name, email, is_active)
                 VALUES (:party_id, :district_id, :username, :password_hash, :full_name, :email, 1)'
            );
            $stmt->execute([
                'party_id' => $partyId,
                'district_id' => $districtId,
                'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'full_name' => $fullName,
                'email' => $email,
            ]);
            setFlash('District party administrator created.', 'success');
        } elseif ($action === 'toggle') {
            $adminId = (int) ($_POST['admin_id'] ?? 0);
            if ($adminId <= 0) {
                throw new RuntimeException('Invalid party administrator.');
            }
            $stmt = db()->prepare('UPDATE party_admins SET is_active = IF(is_active = 1, 0, 1) WHERE id = :id');
            $stmt->execute(['id' => $adminId]);
            setFlash('Party administrator status updated.', 'success');
        } else {
            throw new RuntimeException('Invalid action.');
        }
    } catch (PDOException $e) {
        if ((int) $e->errorInfo[1] === 1062) {
            setFlash('This party already has an administrator for the selected district, or the username is in use.', 'danger');
        } else {
            error_log('Party administrator management failed: ' . $e->getMessage());
            setFlash('The party administrator could not be saved.', 'danger');
        }
    } catch (RuntimeException $e) {
        setFlash($e->getMessage(), 'danger');
    }
    redirect('/admin/party_admins.php');
}

$parties = db()->query('SELECT id, party_name FROM parties WHERE is_active = 1 ORDER BY party_name')->fetchAll();
$districts = db()->query('SELECT id, district_name FROM districts ORDER BY district_name')->fetchAll();
$admins = db()->query(
    'SELECT pa.*, p.party_name, d.district_name
     FROM party_admins pa
     JOIN parties p ON p.id = pa.party_id
     JOIN districts d ON d.id = pa.district_id
     ORDER BY d.district_name, p.party_name'
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2>District Party Administrators</h2>
        <p class="mb-0 text-muted">Create one administrator account for each party and district.</p>
    </div>
</div>
<?php displayFlash(); ?>

<div class="card p-4 mb-4">
    <h3 class="h5 mb-3">Add administrator</h3>
    <form method="post" class="row g-3">
        <?= csrfField(); ?>
        <input type="hidden" name="action" value="create">
        <div class="col-md-4">
            <label class="form-label">Party</label>
            <select name="party_id" class="form-select" required>
                <option value="">Select party</option>
                <?php foreach ($parties as $party): ?>
                    <option value="<?= (int) $party['id'] ?>"><?= htmlspecialchars($party['party_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">District</label>
            <select name="district_id" class="form-select" required>
                <option value="">Select district</option>
                <?php foreach ($districts as $district): ?>
                    <option value="<?= (int) $district['id'] ?>"><?= htmlspecialchars($district['district_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Username</label>
            <input type="text" name="username" class="form-control" required>
        </div>
        <div class="col-md-4">
            <label class="form-label">Full name</label>
            <input type="text" name="full_name" class="form-control" required>
        </div>
        <div class="col-md-4">
            <label class="form-label">Email</label>
            <input type="email" name="email" class="form-control" required>
        </div>
        <div class="col-md-4">
            <label class="form-label">Password</label>
            <input type="password" name="password" class="form-control" minlength="6" required>
        </div>
        <div class="col-12">
            <button type="submit" class="btn btn-primary">Create administrator</button>
        </div>
    </form>
</div>

<div class="table-responsive">
    <table class="table table-bordered table-striped align-middle">
        <thead><tr><th>District</th><th>Party</th><th>Username</th><th>Full name</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
            <?php foreach ($admins as $admin): ?>
                <tr>
                    <td><?= htmlspecialchars($admin['district_name']) ?></td>
                    <td><?= htmlspecialchars($admin['party_name']) ?></td>
                    <td><?= htmlspecialchars($admin['username']) ?></td>
                    <td><?= htmlspecialchars($admin['full_name']) ?></td>
                    <td><?= $admin['is_active'] ? 'Active' : 'Inactive' ?></td>
                    <td>
                        <form method="post" class="d-inline">
                            <?= csrfField(); ?>
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="admin_id" value="<?= (int) $admin['id'] ?>">
                            <button type="submit" class="btn btn-sm <?= $admin['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                <?= $admin['is_active'] ? 'Deactivate' : 'Activate' ?>
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

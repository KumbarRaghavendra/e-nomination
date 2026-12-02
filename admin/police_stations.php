<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requireAdminLogin();

$editStation = null;
$editId = (int) ($_GET['edit'] ?? 0);
if ($editId > 0) {
    $editQuery = db()->prepare(
        'SELECT ps.*, d.district_name, m.mandal_name
         FROM police_stations ps
         JOIN districts d ON d.id = ps.district_id
         JOIN mandals m ON m.id = ps.mandal_id
         WHERE ps.id = :id
         LIMIT 1'
    );
    $editQuery->execute(['id' => $editId]);
    $editStation = $editQuery->fetch();
    if (!$editStation) {
        setFlash('Police station account not found.', 'danger');
        redirect('/admin/police_stations.php');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $action = $_POST['action'] ?? '';
        if ($action === 'toggle') {
            $stationId = (int) ($_POST['station_id'] ?? 0);
            $toggle = db()->prepare('UPDATE police_stations SET is_active = 1 - is_active WHERE id = :id');
            $toggle->execute(['id' => $stationId]);
            if ($toggle->rowCount() !== 1) {
                throw new RuntimeException('Police station account was not found or its status did not change.');
            }
            setFlash('Police station account status updated.', 'success');
            redirect('/admin/police_stations.php');
        }

        if ($action !== 'save') {
            throw new RuntimeException('Invalid police station action.');
        }

        $stationId = (int) ($_POST['station_id'] ?? 0);
        $stationName = trim($_POST['station_name'] ?? '');
        $officerName = trim($_POST['officer_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $passwordLength = preg_match_all('/./us', $password);
        if ($stationName === '' || $officerName === '' || $email === '' || $username === '') {
            throw new RuntimeException('Station name, officer name, email, and username are required.');
        }
        $stationNameLength = preg_match_all('/./us', $stationName);
        $officerNameLength = preg_match_all('/./us', $officerName);
        $usernameLength = preg_match_all('/./us', $username);
        if ($passwordLength === false || $stationNameLength === false
            || $officerNameLength === false || $usernameLength === false
            || $stationNameLength > 150 || $officerNameLength > 120 || $usernameLength > 80) {
            throw new RuntimeException('One or more fields exceed the allowed length.');
        }
        if ($stationId > 0) {
            if ($password !== '' && $passwordLength < 8) {
                throw new RuntimeException('A replacement password must be at least 8 characters.');
            }
            $sql = 'UPDATE police_stations
                    SET station_name = :station_name, officer_name = :officer_name, email = :email, username = :username';
            $params = [
                'station_name' => $stationName,
                'officer_name' => $officerName,
                'email' => $email,
                'username' => $username,
                'id' => $stationId,
            ];
            if ($password !== '') {
                $sql .= ', password_hash = :password_hash';
                $params['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            }
            $sql .= ' WHERE id = :id';
            db()->prepare($sql)->execute($params);
            setFlash('Police station account updated.', 'success');
        } else {
            $districtId = (int) ($_POST['district_id'] ?? 0);
            $mandalId = (int) ($_POST['mandal_id'] ?? 0);
            if ($districtId <= 0 || $mandalId <= 0 || $passwordLength < 8) {
                throw new RuntimeException('Select a district and mandal, and enter a password of at least 8 characters.');
            }
            $mandalCheck = db()->prepare('SELECT COUNT(*) FROM mandals WHERE id = :mandal_id AND district_id = :district_id');
            $mandalCheck->execute(['mandal_id' => $mandalId, 'district_id' => $districtId]);
            if ((int) $mandalCheck->fetchColumn() !== 1) {
                throw new RuntimeException('Select a mandal within the chosen district.');
            }
            $existingStation = db()->prepare('SELECT COUNT(*) FROM police_stations WHERE mandal_id = :mandal_id');
            $existingStation->execute(['mandal_id' => $mandalId]);
            if ((int) $existingStation->fetchColumn() !== 0) {
                throw new RuntimeException('A police station account already exists for this mandal.');
            }
            $insert = db()->prepare(
                'INSERT INTO police_stations (district_id, mandal_id, station_name, officer_name, email, username, password_hash)
                 VALUES (:district_id, :mandal_id, :station_name, :officer_name, :email, :username, :password_hash)'
            );
            $insert->execute([
                'district_id' => $districtId,
                'mandal_id' => $mandalId,
                'station_name' => $stationName,
                'officer_name' => $officerName,
                'email' => $email,
                'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ]);
            setFlash('Police station account created. NOC requests from this mandal will be routed to it.', 'success');
        }
        redirect('/admin/police_stations.php');
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            setFlash('That station username or mandal already has an account.', 'danger');
        } else {
            error_log('Police station account update failed: ' . $e->getMessage());
            setFlash('The police station account could not be saved. Please try again.', 'danger');
        }
    } catch (RuntimeException $e) {
        setFlash($e->getMessage(), 'danger');
    }
}

$districts = fetchDistricts();
$mandals = db()->query(
    'SELECT m.id, m.district_id, m.mandal_name, d.district_name
     FROM mandals m
     JOIN districts d ON d.id = m.district_id
     ORDER BY d.district_name, m.mandal_name'
)->fetchAll();
$stations = db()->query(
    'SELECT ps.*, d.district_name, m.mandal_name,
            (SELECT COUNT(*) FROM police_reviews pr WHERE pr.police_station_id = ps.id AND pr.status = \'PENDING\') AS pending_count
     FROM police_stations ps
     JOIN districts d ON d.id = ps.district_id
     JOIN mandals m ON m.id = ps.mandal_id
     ORDER BY d.district_name, m.mandal_name'
)->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2>Police Station Routing</h2>
    <p class="mb-0 text-muted">No Objection Certificate requests are routed to the police station assigned to the candidate's selected mandal.</p>
</div>
<?php displayFlash(); ?>
<div class="row g-4">
    <div class="col-lg-5">
        <div class="card p-4">
            <h3 class="h5 mb-3"><?= $editStation ? 'Update station account' : 'Add police station' ?></h3>
            <form method="post">
                <?= csrfField(); ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="station_id" value="<?= (int) ($editStation['id'] ?? 0) ?>">
                <?php if ($editStation): ?>
                    <div class="alert alert-light border">
                        <?= htmlspecialchars($editStation['district_name'] . ' / ' . $editStation['mandal_name']) ?>
                        <div class="small text-muted">Requests for this mandal are assigned to this station.</div>
                    </div>
                <?php else: ?>
                    <div class="mb-3">
                        <label class="form-label" for="district_id">District</label>
                        <select id="district_id" name="district_id" class="form-select" required>
                            <option value="">Select district</option>
                            <?php foreach ($districts as $district): ?>
                                <option value="<?= (int) $district['id'] ?>"><?= htmlspecialchars($district['district_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="mandal_id">Mandal</label>
                        <select id="mandal_id" name="mandal_id" class="form-select" required>
                            <option value="">Select mandal</option>
                            <?php foreach ($mandals as $mandal): ?>
                                <option value="<?= (int) $mandal['id'] ?>" data-district="<?= (int) $mandal['district_id'] ?>">
                                    <?= htmlspecialchars($mandal['district_name'] . ' / ' . $mandal['mandal_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="mb-3">
                    <label class="form-label" for="station_name">Police station name</label>
                    <input id="station_name" name="station_name" class="form-control" maxlength="150" value="<?= htmlspecialchars($editStation['station_name'] ?? '') ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="officer_name">Officer name</label>
                    <input id="officer_name" name="officer_name" class="form-control" maxlength="120" value="<?= htmlspecialchars($editStation['officer_name'] ?? '') ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="email">Officer email</label>
                    <input id="email" name="email" type="email" class="form-control" maxlength="120" value="<?= htmlspecialchars($editStation['email'] ?? '') ?>" required>
                    <div class="form-text">Used for password-reset OTP messages.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="username">Station login username</label>
                    <input id="username" name="username" class="form-control" maxlength="80" autocomplete="username" value="<?= htmlspecialchars($editStation['username'] ?? '') ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="password"><?= $editStation ? 'New password (optional)' : 'Password' ?></label>
                    <input id="password" name="password" type="password" class="form-control" minlength="8" autocomplete="<?= $editStation ? 'new-password' : 'new-password' ?>" <?= $editStation ? '' : 'required' ?>>
                    <?php if ($editStation): ?><div class="form-text">Leave blank to keep the current password.</div><?php else: ?><div class="form-text">Use at least 8 characters.</div><?php endif; ?>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-primary" type="submit"><?= $editStation ? 'Save changes' : 'Create station login' ?></button>
                    <?php if ($editStation): ?><a class="btn btn-outline-secondary" href="<?= htmlspecialchars(appUrl('/admin/police_stations.php')) ?>">Cancel</a><?php endif; ?>
                </div>
            </form>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card p-4">
            <h3 class="h5 mb-3">Configured police stations</h3>
            <?php if (!$stations): ?>
                <p class="text-muted mb-0">No stations are configured. Add one station for each mandal that needs NOC review.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead><tr><th>Station</th><th>Location</th><th>Login</th><th>Queue</th><th>Account</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($stations as $station): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($station['station_name']) ?></strong><span class="d-block small text-muted"><?= htmlspecialchars($station['officer_name']) ?></span></td>
                                <td><?= htmlspecialchars($station['district_name'] . ' / ' . $station['mandal_name']) ?></td>
                                <td><?= htmlspecialchars($station['username']) ?></td>
                                <td><?= (int) $station['pending_count'] ?> pending</td>
                                <td><span class="badge <?= $station['is_active'] ? 'bg-success' : 'bg-secondary' ?>"><?= $station['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                                <td class="text-nowrap">
                                    <a class="btn btn-sm btn-outline-primary" href="<?= htmlspecialchars(appUrl('/admin/police_stations.php?edit=' . (int) $station['id'])) ?>">Edit</a>
                                    <form method="post" class="d-inline">
                                        <?= csrfField(); ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="station_id" value="<?= (int) $station['id'] ?>">
                                        <button class="btn btn-sm btn-outline-secondary" type="submit"><?= $station['is_active'] ? 'Disable' : 'Enable' ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const district = document.getElementById('district_id');
    const mandal = document.getElementById('mandal_id');
    if (!district || !mandal) return;
    const updateMandals = function () {
        Array.from(mandal.options).forEach(function (option) {
            if (option.value) option.hidden = option.dataset.district !== district.value;
        });
        if (mandal.selectedOptions.length && mandal.selectedOptions[0].hidden) mandal.value = '';
    };
    district.addEventListener('change', updateMandals);
    updateMandals();
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

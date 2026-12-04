<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requirePartyLogin();

$partyAdmin = currentPartyAdmin();
$partyId = (int) $partyAdmin['party_id'];
$districtId = (int) $partyAdmin['district_id'];
$selectedDistrictId = filter_var($_GET['district_id'] ?? $districtId, FILTER_VALIDATE_INT);
if ($selectedDistrictId !== false && (int) $selectedDistrictId !== $districtId) {
    $selectedDistrictId = $districtId;
}
$selectedMandalId = filter_var($_GET['mandal_id'] ?? null, FILTER_VALIDATE_INT);
$selectedPositionId = filter_var($_GET['position_id'] ?? null, FILTER_VALIDATE_INT);
$districts = [];
$mandals = [];
$positions = fetchPositions();
$items = [];
$selectedDistrict = null;
$selectedMandal = null;
$selectedPosition = null;
$selectionReady = false;

$districtStmt = db()->prepare(
    'SELECT id, district_name FROM districts WHERE id = :district_id'
);
$districtStmt->execute(['district_id' => $districtId]);
$districts = $districtStmt->fetchAll();

foreach ($districts as $district) {
    if ((int) $district['id'] === $selectedDistrictId) {
        $selectedDistrict = $district;
        break;
    }
}

if ($selectedDistrict) {
    $mandalStmt = db()->prepare(
        'SELECT id, mandal_name
         FROM mandals
         WHERE district_id = :district_id
         ORDER BY mandal_name'
    );
    $mandalStmt->execute([
        'district_id' => $selectedDistrictId,
    ]);
    $mandals = $mandalStmt->fetchAll();
}

foreach ($mandals as $mandal) {
    if ((int) $mandal['id'] === $selectedMandalId) {
        $selectedMandal = $mandal;
        break;
    }
}

foreach ($positions as $position) {
    if ((int) $position['id'] === $selectedPositionId) {
        $selectedPosition = $position;
        break;
    }
}

if ($selectedDistrict && $selectedMandal && $selectedPosition) {
    $requestStmt = db()->prepare(
        'SELECT n.*, e.election_name, e.election_year, p.name AS position_name
         FROM nominations n
         JOIN elections e ON e.id = n.election_id
         JOIN positions p ON p.id = n.position_id
         WHERE n.party_id = :party_id
           AND n.district_id = :district_id
           AND n.mandal_id = :mandal_id
           AND n.position_id = :position_id
           AND n.status IN (\'WAITING_FOR_PARTY_SELECTION\', \'PARTY_SELECTED\', \'WAITING_FOR_B_FORM\', \'PUBLISHED\', \'NOT_SELECTED\')
         ORDER BY n.created_at DESC'
    );
    $requestStmt->execute([
        'party_id' => $partyId,
        'district_id' => $selectedDistrictId,
        'mandal_id' => $selectedMandalId,
        'position_id' => $selectedPositionId,
    ]);
    $items = $requestStmt->fetchAll();
    $selectionReady = true;
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2>Nomination Requests</h2>
    <p class="mb-0 text-muted">Filter requests by district, mandal, and position type for <?= htmlspecialchars($partyAdmin['party_name']) ?>.</p>
</div>
<?php displayFlash(); ?>

<div class="card p-4 mb-4">
    <form method="get" class="row g-3 align-items-end">
        <div class="col-md-3">
            <label for="district_id" class="form-label">1. District</label>
            <select id="district_id" name="district_id" class="form-select" required>
                <option value="">Select district</option>
                <?php foreach ($districts as $district): ?>
                    <option value="<?= (int) $district['id'] ?>" <?= $selectedDistrictId === (int) $district['id'] ? 'selected' : '' ?>><?= htmlspecialchars($district['district_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label for="mandal_id" class="form-label">2. Mandal</label>
            <select id="mandal_id" name="mandal_id" class="form-select" required <?= $selectedDistrict ? '' : 'disabled' ?>>
                <option value="">Select mandal</option>
                <?php foreach ($mandals as $mandal): ?>
                    <option value="<?= (int) $mandal['id'] ?>" <?= $selectedMandalId === (int) $mandal['id'] ? 'selected' : '' ?>><?= htmlspecialchars($mandal['mandal_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label for="position_id" class="form-label">3. Position type</label>
            <select id="position_id" name="position_id" class="form-select" required>
                <option value="">Select position</option>
                <?php foreach (fetchPositions() as $position): ?>
                    <option value="<?= (int) $position['id'] ?>" <?= $selectedPositionId === (int) $position['id'] ? 'selected' : '' ?>><?= htmlspecialchars($position['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12">
            <button type="submit" class="btn btn-primary">View requests</button>
        </div>
    </form>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const appBase = document.body.dataset.appBase || '';
    const district = document.getElementById('district_id');
    const mandal = document.getElementById('mandal_id');
    const selectedMandal = <?= json_encode($selectedMandalId ?: '') ?>;

    function setOptions(select, placeholder, options, selectedValue) {
        select.replaceChildren(new Option(placeholder, ''));
        options.forEach(function (item) {
            const option = new Option(item.name, item.id);
            if (String(item.id) === String(selectedValue)) option.selected = true;
            select.add(option);
        });
        select.disabled = options.length === 0;
    }

    function loadMandals(selectedValue) {
        setOptions(mandal, 'Select mandal', [], '');
        if (!district.value) return Promise.resolve();

        return fetch(`${appBase}/api/area_options.php?type=mandals&district_id=${encodeURIComponent(district.value)}`)
            .then(function (response) {
                if (!response.ok) throw new Error('Unable to load mandals.');
                return response.json();
            })
            .then(function (options) {
                setOptions(mandal, 'Select mandal', options, selectedValue);
            });
    }

    district.addEventListener('change', function () {
        loadMandals('').catch(function () {
            setOptions(mandal, 'Select mandal', [], '');
        });
    });

    if (district.value && !mandal.options.length) {
        loadMandals(selectedMandal).catch(function () {
            setOptions(mandal, 'Unable to load mandals', [], '');
        });
    }
});
</script>

<?php if ($selectionReady): ?>
    <h3 class="h5 mb-3">
        <?= htmlspecialchars($selectedDistrict['district_name']) ?>
        / <?= htmlspecialchars($selectedMandal['mandal_name']) ?>
        / <?= htmlspecialchars($selectedPosition['name']) ?>
    </h3>
    <?php if (!$items): ?>
        <div class="alert alert-info">No requests were found for these selections.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-striped table-bordered align-middle">
                <thead>
                    <tr><th>ID</th><th>Candidate</th><th>Election</th><th>Position</th><th>Status</th><th>Reason</th><th>Action</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td>NM-<?= (int) $item['id'] ?></td>
                            <td><?= htmlspecialchars($item['candidate_name']) ?></td>
                            <td><?= htmlspecialchars($item['election_name'] . ' (' . $item['election_year'] . ')') ?></td>
                            <td><?= htmlspecialchars($item['position_name']) ?></td>
                            <td><?= statusBadge($item['status']) ?></td>
                            <td><?= htmlspecialchars($item['reason'] ?? '-') ?></td>
                            <td>
                                <a href="<?= htmlspecialchars(appUrl('/party/selection.php?id=' . (int) $item['id']), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm <?= $item['status'] === 'WAITING_FOR_PARTY_SELECTION' ? 'btn-primary' : 'btn-outline-secondary' ?>">
                                    <?= $item['status'] === 'WAITING_FOR_PARTY_SELECTION' ? 'Review request' : 'View details' ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php elseif (!$districts): ?>
    <div class="alert alert-info">There are no nomination requests available for your party yet.</div>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

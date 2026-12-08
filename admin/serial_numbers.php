<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requireAdminLogin();

$pdo = db();
$elections = $pdo->query(electionDisplaySelectSql() . ' ORDER BY e.id DESC')->fetchAll();
$selectedElectionId = (int) ($_POST['election_id'] ?? $_GET['election_id'] ?? ($elections[0]['id'] ?? 0));
$selectedDistrictId = (int) ($_POST['district_id'] ?? $_GET['district_id'] ?? 0);
$selectedMandalId = (int) ($_POST['mandal_id'] ?? $_GET['mandal_id'] ?? 0);
$selectedVillage = trim((string) ($_POST['village'] ?? $_GET['village'] ?? ''));
$selectedPositionId = (int) ($_POST['position_id'] ?? $_GET['position_id'] ?? 0);
$selectedElection = null;
foreach ($elections as $election) {
    if ((int) $election['id'] === $selectedElectionId) {
        $selectedElection = $election;
        break;
    }
}

$districts = $pdo->query('SELECT id, district_name FROM districts ORDER BY district_name')->fetchAll();
$selectedDistrict = null;
foreach ($districts as $district) {
    if ((int) $district['id'] === $selectedDistrictId) {
        $selectedDistrict = $district;
        break;
    }
}

$mandals = [];
$selectedMandal = null;
if ($selectedDistrict) {
    $mandalQuery = $pdo->prepare(
        'SELECT id, mandal_name FROM mandals
         WHERE district_id = :district_id
         ORDER BY mandal_name'
    );
    $mandalQuery->execute(['district_id' => $selectedDistrictId]);
    $mandals = $mandalQuery->fetchAll();
    foreach ($mandals as $mandal) {
        if ((int) $mandal['id'] === $selectedMandalId) {
            $selectedMandal = $mandal;
            break;
        }
    }
}

$villages = [];
$villageIsValid = false;
if ($selectedElection && $selectedMandal) {
    $villageQuery = $pdo->prepare(
        "SELECT DISTINCT native_village
         FROM nominations
         WHERE election_id = :election_id
           AND district_id = :district_id
           AND mandal_id = :mandal_id
           AND status IN ('APPROVED', 'PUBLISHED')
         ORDER BY native_village"
    );
    $villageQuery->execute([
        'election_id' => $selectedElectionId,
        'district_id' => $selectedDistrictId,
        'mandal_id' => $selectedMandalId,
    ]);
    $villages = $villageQuery->fetchAll(PDO::FETCH_COLUMN);
    $villageIsValid = in_array($selectedVillage, $villages, true);
}

$positions = fetchPositions();
$selectedPosition = null;
foreach ($positions as $position) {
    if ((int) $position['id'] === $selectedPositionId) {
        $selectedPosition = $position;
        break;
    }
}

$selectionReady = $selectedElection && $selectedDistrict
    && $selectedMandal && $villageIsValid && $selectedPosition;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    if (!$selectedElection) {
        setFlash('Select a valid election before releasing serial numbers.', 'danger');
        redirect('/admin/serial_numbers.php');
    }

    $pdo->beginTransaction();
    try {
        $lockElection = $pdo->prepare('SELECT id FROM elections WHERE id = :id FOR UPDATE');
        $lockElection->execute(['id' => $selectedElectionId]);
        if (!$lockElection->fetchColumn()) {
            $pdo->rollBack();
            setFlash('The selected election could not be found.', 'danger');
            redirect('/admin/serial_numbers.php');
        }

        $serialScopeSql = "CASE WHEN p.code = 'MPTC' AND n.constituency_id IS NOT NULL
                           THEN CONCAT('constituency:', n.constituency_id)
                           ELSE CONCAT('village:', LOWER(TRIM(n.native_village))) END";
        $maximumsQuery = $pdo->prepare(
            "SELECT n.position_id, {$serialScopeSql} AS serial_scope, MAX(n.serial_number) AS max_serial
             FROM nominations n
             JOIN positions p ON p.id = n.position_id
             WHERE n.election_id = :election_id AND n.serial_number IS NOT NULL
             GROUP BY n.position_id, serial_scope"
        );
        $maximumsQuery->execute(['election_id' => $selectedElectionId]);
        $groupMaximums = [];
        foreach ($maximumsQuery->fetchAll() as $maximum) {
            $groupKey = $maximum['position_id'] . ':' . $maximum['serial_scope'];
            $groupMaximums[$groupKey] = (int) $maximum['max_serial'];
        }

        $pendingQuery = $pdo->prepare(
            "SELECT n.id, n.position_id, n.native_village, {$serialScopeSql} AS serial_scope
             FROM nominations n
             JOIN positions p ON p.id = n.position_id
             WHERE n.election_id = :election_id
               AND n.status IN ('APPROVED', 'PUBLISHED')
               AND n.serial_number IS NULL
             ORDER BY n.native_village ASC, n.candidate_name ASC, n.id ASC
             FOR UPDATE"
        );
        $pendingQuery->execute(['election_id' => $selectedElectionId]);
        $pendingNominations = $pendingQuery->fetchAll();
        $updateSerial = $pdo->prepare(
            'UPDATE nominations
             SET serial_number = :serial_number, updated_at = NOW()
             WHERE id = :id AND serial_number IS NULL'
        );
        foreach ($pendingNominations as $nomination) {
            $groupKey = $nomination['position_id'] . ':' . $nomination['serial_scope'];
            $groupMaximums[$groupKey] = ($groupMaximums[$groupKey] ?? 0) + 1;
            $updateSerial->execute([
                'serial_number' => $groupMaximums[$groupKey],
                'id' => $nomination['id'],
            ]);
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }

    $releasedCount = count($pendingNominations);
    setFlash(
        $releasedCount > 0
            ? $releasedCount . ' serial number(s) released. The numbered nominations are now on the public final list.'
            : 'There are no approved nominations awaiting serial numbers for this election.',
        $releasedCount > 0 ? 'success' : 'info'
    );
    $filterQuery = http_build_query([
        'election_id' => $selectedElectionId,
        'district_id' => $selectedDistrictId,
        'mandal_id' => $selectedMandalId,
        'village' => $selectedVillage,
        'position_id' => $selectedPositionId,
    ]);
    redirect('/admin/serial_numbers.php?' . $filterQuery);
}

$items = [];
if ($selectionReady) {
    $itemsQuery = $pdo->prepare(
        "SELECT n.id, n.candidate_name, n.native_village, n.serial_number, mc.name AS constituency_name,
                COALESCE(NULLIF(s.symbol_name, ''), NULLIF(pa.symbol_name, ''), 'Not assigned') AS symbol_name,
                e.election_name, e.election_year, d.district_name, m.mandal_name,
                p.name AS position_name
         FROM nominations n
         JOIN elections e ON e.id = n.election_id
         JOIN positions p ON p.id = n.position_id
         JOIN districts d ON d.id = n.district_id
         JOIN mandals m ON m.id = n.mandal_id
         LEFT JOIN mptc_constituencies mc ON mc.id = n.constituency_id AND p.code = 'MPTC'
         LEFT JOIN assigned_symbols a ON a.nomination_id = n.id
         LEFT JOIN independent_symbols s ON s.id = a.symbol_id
         LEFT JOIN parties pa ON pa.id = n.party_id
         WHERE n.election_id = :election_id
           AND n.district_id = :district_id
           AND n.mandal_id = :mandal_id
           AND n.native_village = :native_village
           AND n.position_id = :position_id
           AND n.status IN ('APPROVED', 'PUBLISHED')
         ORDER BY n.serial_number IS NULL, n.serial_number ASC, n.candidate_name ASC, n.id ASC"
    );
    $itemsQuery->execute([
        'election_id' => $selectedElectionId,
        'district_id' => $selectedDistrictId,
        'mandal_id' => $selectedMandalId,
        'native_village' => $selectedVillage,
        'position_id' => $selectedPositionId,
    ]);
    $items = $itemsQuery->fetchAll();
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2>Serial numbers by area</h2>
        <p class="mb-0 text-muted">MPTC serial numbers are separate for each constituency. Other positions are numbered separately in each village.</p>
    </div>
</div>
<?php displayFlash(); ?>

<form method="get" class="row g-3 align-items-end mb-4">
    <div class="col-md-4">
        <label for="election_id" class="form-label">Election</label>
        <select id="election_id" name="election_id" class="form-select" required>
            <option value="">Select an election</option>
            <?php foreach ($elections as $election): ?>
                <option value="<?= (int) $election['id'] ?>" <?= (int) $election['id'] === $selectedElectionId ? 'selected' : '' ?>>
                    <?= htmlspecialchars($election['election_name'] . ' (' . $election['election_year'] . ') - ' . $election['notification_areas']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-4">
        <label for="district_id" class="form-label">1. District</label>
        <select id="district_id" name="district_id" class="form-select" required>
            <option value="">Select district</option>
            <?php foreach ($districts as $district): ?>
                <option value="<?= (int) $district['id'] ?>" <?= (int) $district['id'] === $selectedDistrictId ? 'selected' : '' ?>><?= htmlspecialchars($district['district_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-3">
        <label for="mandal_id" class="form-label">2. Mandal</label>
        <select id="mandal_id" name="mandal_id" class="form-select" required <?= $selectedDistrict ? '' : 'disabled' ?>>
            <option value="">Select mandal</option>
            <?php foreach ($mandals as $mandal): ?>
                <option value="<?= (int) $mandal['id'] ?>" <?= (int) $mandal['id'] === $selectedMandalId ? 'selected' : '' ?>><?= htmlspecialchars($mandal['mandal_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-3">
        <label for="village" class="form-label">3. Village</label>
        <select id="village" name="village" class="form-select" required <?= $selectedMandal ? '' : 'disabled' ?>>
            <option value="">Select village</option>
            <?php foreach ($villages as $village): ?>
                <option value="<?= htmlspecialchars($village, ENT_QUOTES, 'UTF-8') ?>" <?= $selectedVillage === $village ? 'selected' : '' ?>><?= htmlspecialchars($village) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-3">
        <label for="position_id" class="form-label">4. Position</label>
        <select id="position_id" name="position_id" class="form-select" required>
            <option value="">Select position</option>
            <?php foreach ($positions as $position): ?>
                <option value="<?= (int) $position['id'] ?>" <?= (int) $position['id'] === $selectedPositionId ? 'selected' : '' ?>><?= htmlspecialchars($position['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-12"><button type="submit" class="btn btn-outline-primary">View serial numbers</button></div>
</form>

<?php if (!$elections): ?>
    <div class="alert alert-info">No elections are available.</div>
<?php elseif (!$selectionReady): ?>
    <div class="alert alert-info">Select an election, district, mandal, village, and position to view serial numbers.</div>
<?php else: ?>
    <div class="d-flex justify-content-between align-items-center gap-3 mb-3">
        <p class="mb-0 text-muted">
            <?= htmlspecialchars($selectedDistrict['district_name'] . ' / ' . $selectedMandal['mandal_name'] . ' / ' . $selectedVillage . ' / ' . $selectedPosition['name']) ?>
            — <?= count($items) ?> approved nomination(s).
        </p>
        <form method="post">
            <?= csrfField() ?>
            <input type="hidden" name="election_id" value="<?= $selectedElectionId ?>">
            <input type="hidden" name="district_id" value="<?= $selectedDistrictId ?>">
            <input type="hidden" name="mandal_id" value="<?= $selectedMandalId ?>">
            <input type="hidden" name="village" value="<?= htmlspecialchars($selectedVillage, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="position_id" value="<?= $selectedPositionId ?>">
            <button type="submit" class="btn btn-primary" <?= !$items ? 'disabled' : '' ?>>Release serial numbers for election</button>
        </form>
    </div>
    <?php if ($items): ?>
        <div class="table-responsive">
            <table class="table table-striped table-bordered align-middle">
                <thead>
                    <tr><th>Village name</th><th>Constituency</th><th>Serial number</th><th>Candidate name</th><th>Position</th><th>Symbol</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><?= htmlspecialchars($item['native_village']) ?></td>
                            <td><?= $item['constituency_name'] ? htmlspecialchars($item['constituency_name']) : '&mdash;' ?></td>
                            <td><?= $item['serial_number'] === null ? '<span class="text-muted">Not released</span>' : (int) $item['serial_number'] ?></td>
                            <td><?= htmlspecialchars($item['candidate_name']) ?></td>
                            <td><?= htmlspecialchars($item['position_name']) ?></td>
                            <td><?= htmlspecialchars($item['symbol_name']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="alert alert-info">No approved nominations are available for this election.</div>
    <?php endif; ?>
<?php endif; ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const appBase = document.body.dataset.appBase || '';
    const district = document.getElementById('district_id');
    const mandal = document.getElementById('mandal_id');
    const village = document.getElementById('village');
    const election = document.getElementById('election_id');
    const selectedMandal = <?= json_encode($selectedMandalId ?: '') ?>;
    const selectedVillage = <?= json_encode($selectedVillage) ?>;

    function setOptions(select, placeholder, options, selectedValue) {
        select.replaceChildren(new Option(placeholder, ''));
        options.forEach(function (item) {
            const value = item.id === undefined ? item.name : item.id;
            const option = new Option(item.name, value);
            if (String(value) === String(selectedValue)) option.selected = true;
            select.add(option);
        });
        select.disabled = options.length === 0;
    }

    function loadVillages(selectedValue) {
        setOptions(village, 'Select village', [], '');
        if (!election.value || !mandal.value) return Promise.resolve();
        const query = new URLSearchParams({
            type: 'villages',
            election_id: election.value,
            district_id: district.value,
            mandal_id: mandal.value
        });
        return fetch(`${appBase}/api/area_options.php?${query}`)
            .then(function (response) {
                if (!response.ok) throw new Error('Unable to load villages.');
                return response.json();
            })
            .then(function (options) {
                setOptions(village, 'Select village', options, selectedValue);
            });
    }

    function loadMandals(selectedMandalValue, selectedVillageValue) {
        const query = new URLSearchParams({
            type: 'mandals',
            district_id: district.value
        });
        setOptions(mandal, 'Select mandal', [], '');
        setOptions(village, 'Select village', [], '');
        if (!district.value) return Promise.resolve();
        return fetch(`${appBase}/api/area_options.php?${query}`)
            .then(function (response) {
                if (!response.ok) throw new Error('Unable to load mandals.');
                return response.json();
            })
            .then(function (options) {
                setOptions(mandal, 'Select mandal', options, selectedMandalValue);
                return loadVillages(selectedVillageValue);
            });
    }

    district.addEventListener('change', function () {
        loadMandals('', '').catch(function () {
            setOptions(mandal, 'Select mandal', [], '');
            setOptions(village, 'Select village', [], '');
        });
    });
    mandal.addEventListener('change', function () {
        loadVillages('').catch(function () {
            setOptions(village, 'Unable to load villages', [], '');
        });
    });
    election.addEventListener('change', function () {
        loadVillages('').catch(function () {
            setOptions(village, 'Unable to load villages', [], '');
        });
    });

    if (district.value && (!mandal.options.length || !village.options.length)) {
        loadMandals(selectedMandal, selectedVillage).catch(function () {
            setOptions(mandal, 'Select mandal', [], '');
            setOptions(village, 'Select village', [], '');
        });
    }
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

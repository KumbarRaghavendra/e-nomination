<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requireAdminLogin();
deactivateExpiredElections();

$districts = fetchDistricts();
$mandals = fetchMandals();
$positions = fetchPositions();
$positionCodes = [];
$positionNames = [];
foreach ($positions as $position) {
    $positionCodes[(int) $position['id']] = (string) $position['code'];
    $positionNames[(int) $position['id']] = (string) $position['name'];
}
$reservationOptions = electionReservationOptions();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo = null;
    try {
        verifyCsrf();

        foreach (['election_name', 'election_year', 'position_id', 'notification_message', 'nomination_deadline', 'withdrawal_deadline', 'target_district_id', 'target_mandal_id', 'target_village_name'] as $field) {
            if (isset($_POST[$field]) && !is_scalar($_POST[$field])) {
                throw new RuntimeException('Enter valid election notification details.');
            }
        }
        $electionName = trim((string) ($_POST['election_name'] ?? ''));
        $electionYear = filter_var($_POST['election_year'] ?? null, FILTER_VALIDATE_INT);
        $positionId = filter_var($_POST['position_id'] ?? null, FILTER_VALIDATE_INT);
        $notificationMessage = trim((string) ($_POST['notification_message'] ?? ''));
        $deadlineInput = trim((string) ($_POST['nomination_deadline'] ?? ''));
        $withdrawalDeadlineInput = trim((string) ($_POST['withdrawal_deadline'] ?? ''));
        $districtInput = trim((string) ($_POST['target_district_id'] ?? ''));
        $mandalInput = trim((string) ($_POST['target_mandal_id'] ?? ''));
        $targetVillageName = trim((string) ($_POST['target_village_name'] ?? ''));
        $targetDistrictId = $districtInput === '' ? null : filter_var($districtInput, FILTER_VALIDATE_INT);
        $targetMandalId = $mandalInput === '' ? null : filter_var($mandalInput, FILTER_VALIDATE_INT);

        if ($electionName === '' || mb_strlen($electionName) > 120) {
            throw new RuntimeException('Enter an election type or name of up to 120 characters.');
        }
        if ($electionYear === false || $electionYear < 1900 || $electionYear > 2200) {
            throw new RuntimeException('Enter a valid election year.');
        }
        if (
            $positionId === false
            || $positionId <= 0
            || !isset($positionCodes[$positionId])
            || !in_array($positionCodes[$positionId], ['ZPTC', 'MPTC', 'GRAM_SARPANCH', 'WARD_MEMBER'], true)
        ) {
            throw new RuntimeException('Select a valid election position type.');
        }
        $positionCode = $positionCodes[$positionId];
        $positionName = $positionNames[$positionId];
        if (mb_strlen($notificationMessage) > 1000) {
            throw new RuntimeException('The notification message must be 1000 characters or fewer.');
        }
        if ($targetDistrictId === false || $targetDistrictId !== null && $targetDistrictId <= 0) {
            throw new RuntimeException('Select a valid target district.');
        }
        if ($targetMandalId === false || $targetMandalId !== null && $targetMandalId <= 0) {
            throw new RuntimeException('Select a valid target mandal.');
        }
        if (mb_strlen($targetVillageName) > 120) {
            throw new RuntimeException('The target village name must be 120 characters or fewer.');
        }
        if (($targetMandalId !== null || $targetVillageName !== '') && $targetDistrictId === null) {
            throw new RuntimeException('Select a district before choosing a mandal or village.');
        }
        if ($targetVillageName !== '' && $targetMandalId === null) {
            throw new RuntimeException('Select a mandal before choosing a village.');
        }
        if ($targetVillageName !== '' && !in_array($positionCode, ['GRAM_SARPANCH', 'WARD_MEMBER'], true)) {
            throw new RuntimeException('Village-targeted elections are only available for Gram Sarpanch and Ward Member positions.');
        }

        if ($targetDistrictId !== null) {
            $districtCheck = db()->prepare('SELECT COUNT(*) FROM districts WHERE id = :district_id');
            $districtCheck->execute(['district_id' => $targetDistrictId]);
            if ((int) $districtCheck->fetchColumn() !== 1) {
                throw new RuntimeException('The selected target district is invalid.');
            }
        }
        if ($targetMandalId !== null) {
            $mandalCheck = db()->prepare('SELECT COUNT(*) FROM mandals WHERE id = :mandal_id AND district_id = :district_id');
            $mandalCheck->execute([
                'mandal_id' => $targetMandalId,
                'district_id' => $targetDistrictId,
            ]);
            if ((int) $mandalCheck->fetchColumn() !== 1) {
                throw new RuntimeException('The selected mandal does not belong to the target district.');
            }
        }
        if ($targetVillageName !== '') {
            $villageCount = db()->prepare('SELECT COUNT(*) FROM villages WHERE mandal_id = :mandal_id');
            $villageCount->execute(['mandal_id' => $targetMandalId]);
            $villageCheck = (int) $villageCount->fetchColumn() > 0
                ? db()->prepare('SELECT COUNT(*) FROM villages WHERE mandal_id = :mandal_id AND village_name = :village_name')
                : db()->prepare('SELECT COUNT(*) FROM gram_panchayats WHERE mandal_id = :mandal_id AND panchayat_name = :village_name');
            $villageCheck->execute([
                'mandal_id' => $targetMandalId,
                'village_name' => $targetVillageName,
            ]);
            if ((int) $villageCheck->fetchColumn() === 0) {
                throw new RuntimeException('The selected village does not belong to the target mandal.');
            }
        }

        $reservationInputs = $_POST['reservations'] ?? [];
        if (!is_array($reservationInputs)) {
            throw new RuntimeException('Select valid reservation categories.');
        }
        $reservations = [];
        foreach ($reservationInputs as $positionIdInput => $categoryInput) {
            $reservationPositionId = filter_var((string) $positionIdInput, FILTER_VALIDATE_INT);
            if ($reservationPositionId === false || !isset($positionCodes[$reservationPositionId]) || !is_scalar($categoryInput)) {
                throw new RuntimeException('Select valid reservation categories.');
            }
            $category = trim((string) $categoryInput);
            if ($category === '') {
                continue;
            }
            if ((int) $reservationPositionId !== (int) $positionId) {
                throw new RuntimeException('Reservations must match the released election position type.');
            }
            if (!isset($reservationOptions[$category])) {
                throw new RuntimeException('Select a valid reservation category.');
            }
            if ($positionCodes[$reservationPositionId] === 'MPTC' || $positionCodes[$reservationPositionId] === 'WARD_MEMBER') {
                continue;
            }
            if ($targetVillageName !== '' && $positionCodes[$reservationPositionId] !== 'GRAM_SARPANCH') {
                throw new RuntimeException('Village-targeted notifications can only reserve Gram Sarpanch positions.');
            }
            $reservations[(int) $reservationPositionId] = $category;
        }

        $mptcReservationInputs = $_POST['mptc_reservations'] ?? [];
        if (!is_array($mptcReservationInputs)) {
            throw new RuntimeException('Select valid MPTC seat reservation categories.');
        }
        $mptcPositionId = null;
        foreach ($positions as $position) {
            if ($position['code'] === 'MPTC') {
                $mptcPositionId = (int) $position['id'];
                break;
            }
        }
        $mptcReservations = [];
        foreach ($mptcReservationInputs as $mptcIdInput => $categoryInput) {
            $mptcId = filter_var((string) $mptcIdInput, FILTER_VALIDATE_INT);
            if ($mptcId === false || $mptcId <= 0 || !is_scalar($categoryInput)) {
                throw new RuntimeException('Select valid MPTC seat reservation categories.');
            }
            $category = trim((string) $categoryInput);
            if ($category === '') {
                continue;
            }
            if (!isset($reservationOptions[$category])) {
                throw new RuntimeException('Select a valid MPTC seat reservation category.');
            }
            if ($mptcPositionId === null) {
                throw new RuntimeException('The MPTC Member position is not configured.');
            }
            if ($positionId !== $mptcPositionId) {
                throw new RuntimeException('MPTC seat reservations require an MPTC election release.');
            }
            if ($targetMandalId === null) {
                throw new RuntimeException('Select a target mandal before assigning MPTC seat reservations.');
            }
            $mptcCheck = db()->prepare(
                'SELECT COUNT(*) FROM mptc_constituencies
                 WHERE id = :mptc_id AND mandal_id = :mandal_id'
            );
            $mptcCheck->execute([
                'mptc_id' => $mptcId,
                'mandal_id' => $targetMandalId,
            ]);
            if ((int) $mptcCheck->fetchColumn() !== 1) {
                throw new RuntimeException('One of the selected MPTC seats does not belong to the target mandal.');
            }
            $mptcReservations[$mptcId] = $category;
        }

        $deadline = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $deadlineInput);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (
            !$deadline
            || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $deadline->format('Y-m-d\TH:i') !== $deadlineInput
        ) {
            throw new RuntimeException('Enter a valid nomination deadline.');
        }
        $deadlineCheck = db()->prepare('SELECT CAST(:deadline AS DATETIME) > NOW()');
        $deadlineCheck->execute(['deadline' => $deadline->format('Y-m-d H:i:s')]);
        if (!(bool) $deadlineCheck->fetchColumn()) {
            throw new RuntimeException('The nomination deadline must be in the future.');
        }

        $withdrawalDeadline = null;
        if ($withdrawalDeadlineInput !== '') {
            $withdrawalDeadline = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $withdrawalDeadlineInput);
            $withdrawalErrors = DateTimeImmutable::getLastErrors();
            if (
                !$withdrawalDeadline
                || ($withdrawalErrors !== false && ($withdrawalErrors['warning_count'] > 0 || $withdrawalErrors['error_count'] > 0))
                || $withdrawalDeadline->format('Y-m-d\TH:i') !== $withdrawalDeadlineInput
            ) {
                throw new RuntimeException('Enter a valid withdrawal deadline.');
            }
            $withdrawalCheck = db()->prepare('SELECT CAST(:deadline AS DATETIME) > NOW()');
            $withdrawalCheck->execute(['deadline' => $withdrawalDeadline->format('Y-m-d H:i:s')]);
            if (!(bool) $withdrawalCheck->fetchColumn()) {
                throw new RuntimeException('The withdrawal deadline must be in the future.');
            }
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $duplicate = $pdo->prepare(
                'SELECT e.id FROM elections e
                 WHERE e.election_name = :election_name
                   AND e.election_year = :election_year
                   AND e.target_district_id <=> :target_district_id
                   AND e.target_mandal_id <=> :target_mandal_id
                   AND e.target_village_name <=> :target_village_name
                   AND (e.position_id IS NULL OR e.position_id = :position_id)
                   AND (
                       e.target_district_id IS NOT NULL
                       OR e.target_mandal_id IS NOT NULL
                       OR e.target_village_name IS NOT NULL
                       OR NOT EXISTS (
                           SELECT 1 FROM election_mandals legacy
                           WHERE legacy.election_id = e.id
                       )
                   )
                 LIMIT 1
                 FOR UPDATE'
            );
            $duplicate->execute([
                'election_name' => $electionName,
                'election_year' => $electionYear,
                'target_district_id' => $targetDistrictId,
                'target_mandal_id' => $targetMandalId,
                'target_village_name' => $targetVillageName !== '' ? $targetVillageName : null,
                'position_id' => $positionId,
            ]);
            if ($duplicate->fetchColumn()) {
                throw new RuntimeException('An election with this name, year, target area, and position type already exists.');
            }

            $insert = $pdo->prepare(
                "INSERT INTO elections (
                    election_name, election_year, position_id, target_district_id, target_mandal_id, target_village_name,
                    notification_message, nomination_deadline, withdrawal_deadline, status
                 ) VALUES (
                    :election_name, :election_year, :position_id, :target_district_id, :target_mandal_id, :target_village_name,
                    :notification_message, :nomination_deadline, :withdrawal_deadline, 'ACTIVE'
                 )"
            );
            $insert->execute([
                'election_name' => $electionName,
                'election_year' => $electionYear,
                'position_id' => $positionId,
                'target_district_id' => $targetDistrictId,
                'target_mandal_id' => $targetMandalId,
                'target_village_name' => $targetVillageName !== '' ? $targetVillageName : null,
                'notification_message' => $notificationMessage,
                'nomination_deadline' => $deadline->format('Y-m-d H:i:s'),
                'withdrawal_deadline' => $withdrawalDeadline ? $withdrawalDeadline->format('Y-m-d H:i:s') : null,
            ]);
            $electionId = (int) $pdo->lastInsertId();

            if ($reservations) {
                $insertReservation = $pdo->prepare(
                    'INSERT INTO election_reservations (election_id, position_id, reservation_category)
                     VALUES (:election_id, :position_id, :reservation_category)'
                );
                foreach ($reservations as $positionId => $category) {
                    $insertReservation->execute([
                        'election_id' => $electionId,
                        'position_id' => $positionId,
                        'reservation_category' => $category,
                    ]);
                }
            }
            if ($mptcReservations && $mptcPositionId !== null) {
                $insertAreaReservation = $pdo->prepare(
                    'INSERT INTO election_area_reservations
                        (election_id, position_id, area_type, area_id, reservation_category)
                     VALUES
                        (:election_id, :position_id, :area_type, :area_id, :reservation_category)'
                );
                foreach ($mptcReservations as $mptcId => $category) {
                    $insertAreaReservation->execute([
                        'election_id' => $electionId,
                        'position_id' => $mptcPositionId,
                        'area_type' => 'MPTC',
                        'area_id' => $mptcId,
                        'reservation_category' => $category,
                    ]);
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $scope = $targetVillageName !== ''
            ? $targetVillageName
            : ($targetMandalId !== null
                ? 'the selected mandal'
                : ($targetDistrictId !== null ? 'the selected district' : 'all areas'));
        setFlash('Election notification released for ' . $positionName . ' in ' . $scope . '.', 'success');
        redirect('/admin/elections.php');
    } catch (PDOException $e) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Election notification release failed: ' . $e->getMessage());
        setFlash('The election notification could not be released. Please try again.', 'danger');
    } catch (RuntimeException $e) {
        setFlash($e->getMessage(), 'danger');
    } catch (Throwable $e) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Unexpected election notification failure: ' . $e->getMessage());
        setFlash('The election notification could not be released. Please try again.', 'danger');
    }
}

$elections = db()->query(electionDisplaySelectSql() . ' ORDER BY e.id DESC')->fetchAll();
$postedReservations = isset($_POST['reservations']) && is_array($_POST['reservations']) ? $_POST['reservations'] : [];
require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="<?= htmlspecialchars(appUrl('/assets/css/admin-elections.css?v=2'), ENT_QUOTES, 'UTF-8') ?>">
<div class="bulk-election-panel card p-4 mb-4" id="bulk-election-upload">
    <div class="bulk-election-heading">
        <div>
            <h3 class="h5 mb-1">Bulk election upload</h3>
            <p class="text-muted mb-0">Upload multiple elections from an Excel file.</p>
        </div>
    </div>
    <form class="bulk-election-upload-form" id="bulkElectionForm">
        <?= csrfField(); ?>
        <div class="bulk-election-controls">
            <a href="<?= htmlspecialchars(appUrl('/admin/elections_bulk.php?action=template'), ENT_QUOTES, 'UTF-8') ?>" class="small">Download Excel template</a>
            <div class="bulk-election-file-picker">
                <label class="visually-hidden" for="bulk_election_file">Excel workbook</label>
                <input id="bulk_election_file" name="bulk_election_file" type="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
                <span class="bulk-election-file-hint">Excel workbook: .xlsx (maximum 5 MB; up to 200 elections)</span>
            </div>
        </div>
        <div class="bulk-election-selected-file" id="bulkElectionFileInfo" hidden aria-live="polite"></div>
        <div class="bulk-election-actions">
            <button class="btn btn-primary" type="button" id="bulkElectionValidate" disabled>Validate file</button>
        </div>
    </form>
        <div class="bulk-election-results" id="bulkElectionResults" hidden aria-live="polite">
        <div class="bulk-election-result-summary" id="bulkElectionSummary"></div>
        <div class="table-responsive"><table class="table table-sm align-middle mb-3"><thead><tr><th>Excel row</th><th>Election</th><th>Result</th></tr></thead><tbody id="bulkElectionResultRows"></tbody></table></div>
        <div class="bulk-election-result-actions">
            <button class="btn btn-outline-danger" type="button" id="bulkElectionReport" hidden>Download failed rows</button>
            <button class="btn btn-success" type="button" id="bulkElectionRelease" hidden>Release valid elections</button>
        </div>
    </div>
</div>
<div class="page-header">
    <h2>Election Notifications</h2>
    <p class="mb-0 text-muted">Release each election position type for all areas or a specific district, mandal, or village.</p>
</div>
<?php displayFlash(); ?>

<div class="card p-4 mb-4">
    <h3 class="h5 mb-3">Release a new election</h3>
    <form method="post" class="row g-3">
        <?= csrfField(); ?>
        <div class="col-md-6">
            <label for="election_name" class="form-label">Election / release name</label>
            <input id="election_name" name="election_name" type="text" maxlength="120" class="form-control" value="<?= htmlspecialchars((string) ($_POST['election_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
        </div>
        <div class="col-md-6">
            <label for="election_position_id" class="form-label">Election position type</label>
            <select id="election_position_id" name="position_id" class="form-select" required>
                <option value="">Select position type</option>
                <?php foreach ($positions as $position): ?>
                    <?php if (!in_array($position['code'], ['ZPTC', 'MPTC', 'GRAM_SARPANCH', 'WARD_MEMBER'], true)) continue; ?>
                    <option value="<?= (int) $position['id'] ?>" data-code="<?= htmlspecialchars($position['code'], ENT_QUOTES, 'UTF-8') ?>" <?= (string) ($_POST['position_id'] ?? '') === (string) $position['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($position['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label for="election_year" class="form-label">Election year</label>
            <input id="election_year" name="election_year" type="number" min="1900" max="2200" class="form-control" value="<?= htmlspecialchars((string) ($_POST['election_year'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
        </div>
        <div class="col-md-3">
            <label for="nomination_deadline" class="form-label">Nomination deadline</label>
            <input id="nomination_deadline" name="nomination_deadline" type="datetime-local" min="<?= htmlspecialchars((new DateTimeImmutable())->format('Y-m-d\TH:i'), ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars((string) ($_POST['nomination_deadline'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="form-control" required>
        </div>
        <div class="col-md-3">
            <label for="withdrawal_deadline" class="form-label">Withdrawal deadline <span class="text-muted">(optional)</span></label>
            <input id="withdrawal_deadline" name="withdrawal_deadline" type="datetime-local" min="<?= htmlspecialchars((new DateTimeImmutable())->format('Y-m-d\TH:i'), ENT_QUOTES, 'UTF-8') ?>" value="<?= htmlspecialchars((string) ($_POST['withdrawal_deadline'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="form-control">
        </div>
        <div class="col-md-4">
            <label for="target_district_id" class="form-label">Target district <span class="text-muted">(optional)</span></label>
            <select id="target_district_id" name="target_district_id" class="form-select">
                <option value="">All districts</option>
                <?php foreach ($districts as $district): ?>
                    <option value="<?= (int) $district['id'] ?>" <?= (string) ($_POST['target_district_id'] ?? '') === (string) $district['id'] ? 'selected' : '' ?>><?= htmlspecialchars($district['district_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label for="target_mandal_id" class="form-label">Target mandal <span class="text-muted">(optional)</span></label>
            <select id="target_mandal_id" name="target_mandal_id" class="form-select">
                <option value="">All mandals in selected district</option>
                <?php foreach ($mandals as $mandal): ?>
                    <option value="<?= (int) $mandal['id'] ?>" data-district-id="<?= (int) $mandal['district_id'] ?>" <?= (string) ($_POST['target_mandal_id'] ?? '') === (string) $mandal['id'] ? 'selected' : '' ?>><?= htmlspecialchars($mandal['mandal_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label for="target_village_name" class="form-label">Target village <span class="text-muted">(optional)</span></label>
            <select id="target_village_name" name="target_village_name" class="form-select" data-selected-value="<?= htmlspecialchars((string) ($_POST['target_village_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <option value="">All villages in selected mandal</option>
            </select>
        </div>
        <div class="col-12">
            <div id="target_village_error" class="small text-danger" role="status" aria-live="polite"></div>
        </div>
        <div class="col-12">
            <div class="form-text">Choose one geographic path. Village-targeted releases are available for Gram Sarpanch and Ward Member areas, based on the candidate's selected contest area, not their native village.</div>
        </div>
        <div class="col-12">
            <h4 class="h6 mb-2">Position reservations</h4>
            <div class="row g-3">
                <?php foreach ($positions as $position): ?>
                    <?php $reservationField = $postedReservations[(int) $position['id']] ?? ''; ?>
                    <?php if ($position['code'] === 'MPTC'): ?>
                        <?php continue; ?>
                    <?php endif; ?>
                    <?php if ($position['code'] === 'WARD_MEMBER'): ?>
                        <?php continue; ?>
                    <?php endif; ?>
                    <div class="col-md-6 reservation-field" data-position-id="<?= (int) $position['id'] ?>" data-position-code="<?= htmlspecialchars($position['code'], ENT_QUOTES, 'UTF-8') ?>">
                        <label for="reservation_<?= (int) $position['id'] ?>" class="form-label"><?= htmlspecialchars($position['name']) ?></label>
                        <select id="reservation_<?= (int) $position['id'] ?>" name="reservations[<?= (int) $position['id'] ?>]" class="form-select">
                            <option value="">No reservation</option>
                            <?php foreach ($reservationOptions as $code => $label): ?>
                                <option value="<?= htmlspecialchars($code, ENT_QUOTES, 'UTF-8') ?>" <?= $reservationField === $code ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="form-text mt-2">General reservations are open to every caste category. SC/ST/OBC reservations require a matching caste category. Women reservations require Female candidates. Village targets apply only to Gram Sarpanch positions.</div>
        </div>
        <div class="col-12" id="mptc_reservations_section" hidden>
            <h4 class="h6 mb-2">MPTC reservations by seat number</h4>
            <div id="mptc_reservations_fields" class="row g-3"></div>
            <div class="form-text mt-2">Assign the reservation category separately to each MPTC seat number.</div>
        </div>
        <div class="col-12">
            <label for="notification_message" class="form-label">Notification message <span class="text-muted">(optional)</span></label>
            <textarea id="notification_message" name="notification_message" maxlength="1000" rows="3" class="form-control" placeholder="Add important details for nominators"><?= htmlspecialchars((string) ($_POST['notification_message'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>
        <div class="col-12">
            <button type="submit" class="btn btn-primary">Release election notification</button>
        </div>
    </form>
</div>

<h3 class="h5 section-title">Released elections</h3>
<?php if (!$elections): ?>
    <div class="alert alert-info">No elections have been released yet.</div>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-striped table-bordered align-middle">
            <thead>
                <tr><th>Election / release name</th><th>Position type</th><th>Year</th><th>Target areas</th><th>Reservations</th><th>Nomination deadline</th><th>Withdrawal deadline</th><th>Status</th><th>Notification</th><th>Deadlines</th></tr>
            </thead>
            <tbody>
                <?php foreach ($elections as $election): ?>
                    <tr>
                        <td><?= htmlspecialchars($election['election_name']) ?></td>
                        <td><?= htmlspecialchars($election['election_position_name']) ?></td>
                        <td><?= (int) $election['election_year'] ?></td>
                        <td><?= htmlspecialchars($election['notification_areas']) ?></td>
                        <td><?= htmlspecialchars($election['reservation_summary'] ?: 'None') ?></td>
                        <td><?= htmlspecialchars($election['nomination_deadline'] ?? 'No deadline set') ?></td>
                        <td><?= htmlspecialchars($election['withdrawal_deadline'] ?? 'Not set') ?></td>
                        <td>
                            <span class="badge <?= $election['status'] === 'ACTIVE' ? 'bg-success' : 'bg-secondary' ?>">
                                <?= htmlspecialchars($election['status'] === 'ACTIVE' ? 'Active' : 'Inactive') ?>
                            </span>
                        </td>
                        <td><?= htmlspecialchars($election['notification_message'] ?: '-') ?></td>
                        <td><a class="btn btn-sm btn-outline-primary" href="<?= htmlspecialchars(appUrl('/admin/election_deadlines.php?election_id=' . (int) $election['id']), ENT_QUOTES, 'UTF-8') ?>">Manage</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<script>
const targetDistrict = document.getElementById('target_district_id');
const targetMandal = document.getElementById('target_mandal_id');
const targetVillage = document.getElementById('target_village_name');
const targetVillageError = document.getElementById('target_village_error');
const electionPosition = document.getElementById('election_position_id');
const mptcReservationsSection = document.getElementById('mptc_reservations_section');
const mptcReservationsFields = document.getElementById('mptc_reservations_fields');
const postedMptcReservations = <?= json_encode(
    isset($_POST['mptc_reservations']) && is_array($_POST['mptc_reservations'])
        ? $_POST['mptc_reservations']
        : [],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?>;
const reservationOptions = <?= json_encode($reservationOptions, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const initialVillage = targetVillage.dataset.selectedValue || '';
const mandalOptions = Array.from(targetMandal.options)
    .filter(function (option) { return option.value !== ''; })
    .map(function (option) {
        return { value: option.value, label: option.textContent, districtId: option.dataset.districtId };
    });
let villageRequestId = 0;

function resetVillageOptions(selectedValue) {
    targetVillage.innerHTML = '';
    const requestId = ++villageRequestId;
    targetVillageError.textContent = '';
    const allOption = document.createElement('option');
    allOption.value = '';
    allOption.textContent = 'All villages in selected mandal';
    targetVillage.appendChild(allOption);
    targetVillage.disabled = !targetMandal.value;

    if (!targetMandal.value) return Promise.resolve();
    const appBase = document.body.dataset.appBase || '';
    const query = new URLSearchParams({ type: 'mandal_villages', mandal_id: targetMandal.value });
    return fetch(`${appBase}/api/area_options.php?${query.toString()}`)
        .then(function (response) {
            if (!response.ok) throw new Error('Unable to load target villages.');
            return response.json();
        })
        .then(function (villages) {
            if (requestId !== villageRequestId) return;
            villages.forEach(function (village) {
                const option = document.createElement('option');
                option.value = village.name;
                option.textContent = village.name;
                targetVillage.appendChild(option);
            });
            targetVillage.value = selectedValue || '';
        })
        .catch(function () {
            if (requestId !== villageRequestId) return;
            targetVillage.disabled = true;
            targetVillageError.textContent = 'Target villages could not be loaded. Please try again.';
        });
}

function updateMandals(selectedMandal, selectedVillage) {
    const districtId = targetDistrict.value;
    targetMandal.innerHTML = '';
    const allOption = document.createElement('option');
    allOption.value = '';
    allOption.textContent = districtId ? 'All mandals in selected district' : 'All mandals';
    targetMandal.appendChild(allOption);
    mandalOptions.forEach(function (mandal) {
        if (!districtId || mandal.districtId === districtId) {
            const option = document.createElement('option');
            option.value = mandal.value;
            option.textContent = mandal.label;
            targetMandal.appendChild(option);
        }
    });
    targetMandal.disabled = !districtId;
    targetMandal.value = selectedMandal || '';
    return resetVillageOptions(selectedVillage);
}

targetDistrict.addEventListener('change', function () {
    updateMandals('', '').then(function () {
        targetVillage.dispatchEvent(new Event('change'));
    });
});
targetMandal.addEventListener('change', function () {
    resetVillageOptions('').then(function () {
        targetVillage.dispatchEvent(new Event('change'));
    });
});
function updateReservationFields() {
    const villageTargeted = targetVillage.value !== '';
    document.querySelectorAll('.reservation-field').forEach(function (field) {
        const select = field.querySelector('select');
        const positionMatches = field.dataset.positionId === electionPosition.value;
        const villageMatches = !villageTargeted || field.dataset.positionCode === 'GRAM_SARPANCH';
        select.disabled = !positionMatches || !villageMatches;
        if (select.disabled) select.value = '';
    });
}
function loadMptcReservations() {
    mptcReservationsFields.innerHTML = '';
    const selectedOption = electionPosition.options[electionPosition.selectedIndex];
    const isMptc = selectedOption && selectedOption.dataset.code === 'MPTC';
    mptcReservationsSection.hidden = !isMptc || targetMandal.value === '' || targetVillage.value !== '';
    if (!isMptc || targetMandal.value === '' || targetVillage.value !== '') return;
    const appBase = document.body.dataset.appBase || '';
    const query = new URLSearchParams({
        type: 'mptc_options',
        mandal_id: targetMandal.value
    });
    fetch(`${appBase}/api/area_options.php?${query.toString()}`)
        .then(function (response) {
            if (!response.ok) throw new Error('Unable to load MPTC seats.');
            return response.json();
        })
        .then(function (seats) {
            mptcReservationsSection.hidden = seats.length === 0;
            seats.forEach(function (seat) {
                const wrapper = document.createElement('div');
                wrapper.className = 'col-md-6';
                const label = document.createElement('label');
                label.className = 'form-label';
                label.htmlFor = `mptc_reservation_${seat.id}`;
                label.textContent = seat.name;
                const select = document.createElement('select');
                select.className = 'form-select';
                select.id = `mptc_reservation_${seat.id}`;
                select.name = `mptc_reservations[${seat.id}]`;
                const noReservation = document.createElement('option');
                noReservation.value = '';
                noReservation.textContent = 'No reservation';
                noReservation.selected = !postedMptcReservations[seat.id];
                select.appendChild(noReservation);
                Object.entries(reservationOptions).forEach(function ([code, label]) {
                    const copy = document.createElement('option');
                    copy.value = code;
                    copy.textContent = label;
                    copy.selected = String(postedMptcReservations[seat.id] || '') === code;
                    select.appendChild(copy);
                });
                wrapper.appendChild(label);
                wrapper.appendChild(select);
                mptcReservationsFields.appendChild(wrapper);
            });
        })
        .catch(function () {
            mptcReservationsSection.hidden = true;
        });
}
targetVillage.addEventListener('change', function () {
    updateReservationFields();
    loadMptcReservations();
});
electionPosition.addEventListener('change', function () {
    updateReservationFields();
    loadMptcReservations();
});
updateMandals(
    <?= json_encode((string) ($_POST['target_mandal_id'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    initialVillage
).then(function () {
    targetVillage.dispatchEvent(new Event('change'));
});
</script>
<script src="<?= htmlspecialchars(appUrl('/assets/js/admin-elections-bulk.js?v=1'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requireAdminLogin();

function parseAdminElectionDeadline(string $input, string $label): ?string
{
    $input = trim($input);
    if ($input === '') {
        return null;
    }

    $deadline = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $input);
    $errors = DateTimeImmutable::getLastErrors();
    if (
        !$deadline
        || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
        || $deadline->format('Y-m-d\TH:i') !== $input
    ) {
        throw new RuntimeException('Enter a valid ' . $label . '.');
    }
    return $deadline->format('Y-m-d H:i:s');
}

function adminElectionDeadlineAreaOptions(int $electionId, int $positionId): array
{
    $positionQuery = db()->prepare('SELECT code FROM positions WHERE id = :position_id LIMIT 1');
    $positionQuery->execute(['position_id' => $positionId]);
    $positionCode = $positionQuery->fetchColumn();
    if ($positionCode === false) {
        return [];
    }

    if ($positionCode === 'ZPTC') {
        $stmt = db()->query(
            'SELECT z.id, CONCAT(d.district_name, \' / \', m.mandal_name, \' / \', z.name) AS name,
                    m.id AS mandal_id, m.district_id, NULL AS contest_village_name
             FROM zptc_constituencies z
             JOIN mandals m ON m.id = z.mandal_id
             JOIN districts d ON d.id = m.district_id
             ORDER BY d.district_name, m.mandal_name, z.name'
        );
    } elseif ($positionCode === 'MPTC') {
        $stmt = db()->query(
            'SELECT c.id, CONCAT(d.district_name, \' / \', m.mandal_name, \' / \', c.name) AS name,
                    m.id AS mandal_id, m.district_id, NULL AS contest_village_name
             FROM mptc_constituencies c
             JOIN mandals m ON m.id = c.mandal_id
             JOIN districts d ON d.id = m.district_id
             ORDER BY d.district_name, m.mandal_name, c.name'
        );
    } elseif ($positionCode === 'GRAM_SARPANCH') {
        $stmt = db()->query(
            'SELECT contest_area.id, CONCAT(d.district_name, \' / \', m.mandal_name, \' / \', contest_area.name) AS name,
                    contest_area.mandal_id, m.district_id, contest_area.contest_village_name
             FROM (
                 SELECT MIN(v.id) AS id, v.village_name AS name, v.mandal_id,
                        v.village_name AS contest_village_name
                 FROM villages v
                 GROUP BY v.mandal_id, v.village_name
                 UNION ALL
                 SELECT gp.id, gp.panchayat_name AS name, gp.mandal_id,
                        gp.panchayat_name AS contest_village_name
                 FROM gram_panchayats gp
                 WHERE NOT EXISTS (
                     SELECT 1 FROM villages v WHERE v.mandal_id = gp.mandal_id
                 )
             ) contest_area
             JOIN mandals m ON m.id = contest_area.mandal_id
             JOIN districts d ON d.id = m.district_id
             ORDER BY d.district_name, m.mandal_name, contest_area.name'
        );
    } elseif ($positionCode === 'WARD_MEMBER') {
        $stmt = db()->query(
            'SELECT contest_area.id, CONCAT(d.district_name, \' / \', m.mandal_name, \' / \', contest_area.name) AS name,
                    contest_area.mandal_id, m.district_id, contest_area.contest_village_name
             FROM (
                 SELECT v.id, CONCAT(v.village_name, \' - Ward \', v.ward_no) AS name,
                        v.mandal_id, v.village_name AS contest_village_name
                 FROM villages v
                 WHERE v.ward_no IS NOT NULL
                 UNION ALL
                 SELECT w.id, CONCAT(gp.panchayat_name, \' - Ward \', w.ward_no) AS name,
                        gp.mandal_id, gp.panchayat_name AS contest_village_name
                 FROM wards w
                 JOIN gram_panchayats gp ON gp.id = w.gram_panchayat_id
                 WHERE NOT EXISTS (
                     SELECT 1
                     FROM villages v
                     WHERE v.mandal_id = gp.mandal_id AND v.ward_no IS NOT NULL
                 )
             ) contest_area
             JOIN mandals m ON m.id = contest_area.mandal_id
             JOIN districts d ON d.id = m.district_id
             ORDER BY d.district_name, m.mandal_name, contest_area.name'
        );
    } else {
        return [];
    }

    $electionQuery = db()->prepare(
        'SELECT target_district_id, target_mandal_id, target_village_name, position_id
         FROM elections WHERE id = :election_id LIMIT 1'
    );
    $electionQuery->execute(['election_id' => $electionId]);
    $election = $electionQuery->fetch();
    if (!$election) {
        return [];
    }
    if ($election['position_id'] !== null && (int) $election['position_id'] !== $positionId) {
        return [];
    }

    $legacyMandalsQuery = db()->prepare('SELECT mandal_id FROM election_mandals WHERE election_id = :election_id');
    $legacyMandalsQuery->execute(['election_id' => $electionId]);
    $legacyMandalIds = array_map('intval', $legacyMandalsQuery->fetchAll(PDO::FETCH_COLUMN));

    return array_values(array_filter($stmt->fetchAll(), static function (array $area) use ($election, $legacyMandalIds): bool {
        if ($election['target_district_id'] !== null && (int) $election['target_district_id'] !== (int) $area['district_id']) {
            return false;
        }
        if ($election['target_mandal_id'] !== null && (int) $election['target_mandal_id'] !== (int) $area['mandal_id']) {
            return false;
        }
        if ($legacyMandalIds && !in_array((int) $area['mandal_id'], $legacyMandalIds, true)) {
            return false;
        }
        if (
            $election['target_village_name'] !== null
            && strcasecmp(trim((string) $election['target_village_name']), trim((string) $area['contest_village_name'])) !== 0
        ) {
            return false;
        }
        return true;
    }));
}

function adminElectionDeadlineInputValue(?string $deadline): string
{
    return $deadline === null || $deadline === ''
        ? ''
        : (new DateTimeImmutable($deadline))->format('Y-m-d\TH:i');
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['ajax'] ?? '') === 'contest_areas') {
    header('Content-Type: application/json; charset=utf-8');
    $electionId = (int) ($_GET['election_id'] ?? 0);
    $positionId = (int) ($_GET['position_id'] ?? 0);
    $areas = $electionId > 0 && $positionId > 0
        ? adminElectionDeadlineAreaOptions($electionId, $positionId)
        : [];
    echo json_encode(array_map(static function (array $area): array {
        return ['id' => (int) $area['id'], 'name' => (string) $area['name']];
    }, $areas));
    exit;
}

$electionId = (int) ($_GET['election_id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $electionId = (int) ($_POST['election_id'] ?? 0);
    try {
        verifyCsrf();
        $action = (string) ($_POST['action'] ?? '');
        if ($electionId <= 0) {
            throw new RuntimeException('Select a valid election.');
        }
        $electionCheck = db()->prepare('SELECT id FROM elections WHERE id = :election_id LIMIT 1');
        $electionCheck->execute(['election_id' => $electionId]);
        if (!$electionCheck->fetchColumn()) {
            throw new RuntimeException('The selected election could not be found.');
        }

        if ($action === 'save_election_deadlines') {
            foreach (['nomination_deadline', 'withdrawal_deadline'] as $field) {
                if (isset($_POST[$field]) && !is_scalar($_POST[$field])) {
                    throw new RuntimeException('Enter valid election deadlines.');
                }
            }
            $nominationDeadline = parseAdminElectionDeadline((string) ($_POST['nomination_deadline'] ?? ''), 'nomination deadline');
            $withdrawalDeadline = parseAdminElectionDeadline((string) ($_POST['withdrawal_deadline'] ?? ''), 'withdrawal deadline');

            $update = db()->prepare(
                'UPDATE elections
                 SET nomination_deadline = :nomination_deadline,
                     withdrawal_deadline = :withdrawal_deadline
                 WHERE id = :election_id'
            );
            $update->execute([
                'nomination_deadline' => $nominationDeadline,
                'withdrawal_deadline' => $withdrawalDeadline,
                'election_id' => $electionId,
            ]);
            $reactivate = db()->prepare(
                "UPDATE elections
                 SET status = 'ACTIVE'
                 WHERE id = :election_id
                   AND (
                       nomination_deadline IS NULL
                       OR nomination_deadline > NOW()
                       OR EXISTS (
                           SELECT 1
                           FROM election_area_deadlines area_deadline
                           WHERE area_deadline.election_id = elections.id
                             AND area_deadline.nomination_deadline > NOW()
                       )
                   )"
            );
            $reactivate->execute(['election_id' => $electionId]);
            deactivateExpiredElections();
            setFlash('Election-wide nomination and withdrawal deadlines updated.', 'success');
        } elseif ($action === 'save_area_deadline') {
            $positionId = filter_var($_POST['position_id'] ?? null, FILTER_VALIDATE_INT);
            $areaId = filter_var($_POST['area_id'] ?? null, FILTER_VALIDATE_INT);
            if ($positionId === false || $positionId <= 0 || $areaId === false || $areaId <= 0) {
                throw new RuntimeException('Select a valid position and contest area.');
            }
            $nominationDeadline = parseAdminElectionDeadline((string) ($_POST['area_nomination_deadline'] ?? ''), 'area nomination deadline');
            $withdrawalDeadline = parseAdminElectionDeadline((string) ($_POST['area_withdrawal_deadline'] ?? ''), 'area withdrawal deadline');
            $areaOptions = adminElectionDeadlineAreaOptions($electionId, $positionId);
            $areaOption = null;
            foreach ($areaOptions as $option) {
                if ((int) $option['id'] === $areaId) {
                    $areaOption = $option;
                    break;
                }
            }
            if (!$areaOption || !isElectionAreaInScope(
                $electionId,
                (int) $areaOption['district_id'],
                (int) $areaOption['mandal_id'],
                $positionId,
                $areaId
            )) {
                throw new RuntimeException('The selected contest area is not included in this election.');
            }

            if ($nominationDeadline === null && $withdrawalDeadline === null) {
                $delete = db()->prepare(
                    'DELETE FROM election_area_deadlines
                     WHERE election_id = :election_id AND position_id = :position_id AND area_id = :area_id'
                );
                $delete->execute([
                    'election_id' => $electionId,
                    'position_id' => $positionId,
                    'area_id' => $areaId,
                ]);
            } else {
                $upsert = db()->prepare(
                    'INSERT INTO election_area_deadlines
                        (election_id, position_id, area_id, nomination_deadline, withdrawal_deadline)
                     VALUES
                        (:election_id, :position_id, :area_id, :nomination_deadline, :withdrawal_deadline)
                     ON DUPLICATE KEY UPDATE
                        nomination_deadline = VALUES(nomination_deadline),
                        withdrawal_deadline = VALUES(withdrawal_deadline)'
                );
                $upsert->execute([
                    'election_id' => $electionId,
                    'position_id' => $positionId,
                    'area_id' => $areaId,
                    'nomination_deadline' => $nominationDeadline,
                    'withdrawal_deadline' => $withdrawalDeadline,
                ]);
                $reactivate = db()->prepare(
                    "UPDATE elections
                     SET status = 'ACTIVE'
                     WHERE id = :election_id
                       AND (
                           nomination_deadline IS NULL
                           OR nomination_deadline > NOW()
                           OR EXISTS (
                               SELECT 1
                               FROM election_area_deadlines area_deadline
                               WHERE area_deadline.election_id = elections.id
                                 AND area_deadline.nomination_deadline > NOW()
                           )
                       )"
                );
                $reactivate->execute(['election_id' => $electionId]);
            }
            deactivateExpiredElections();
            setFlash('Contest-area deadlines updated. Empty deadlines inherit the election-wide value.', 'success');
        } elseif ($action === 'delete_area_deadline') {
            $positionId = filter_var($_POST['position_id'] ?? null, FILTER_VALIDATE_INT);
            $areaId = filter_var($_POST['area_id'] ?? null, FILTER_VALIDATE_INT);
            if ($positionId === false || $positionId <= 0 || $areaId === false || $areaId <= 0) {
                throw new RuntimeException('Select a valid contest-area deadline.');
            }
            $delete = db()->prepare(
                'DELETE FROM election_area_deadlines
                 WHERE election_id = :election_id AND position_id = :position_id AND area_id = :area_id'
            );
            $delete->execute([
                'election_id' => $electionId,
                'position_id' => $positionId,
                'area_id' => $areaId,
            ]);
            deactivateExpiredElections();
            setFlash('Contest-area deadline override removed.', 'success');
        } else {
            throw new RuntimeException('Choose a valid deadline action.');
        }
        redirect('/admin/election_deadlines.php?election_id=' . $electionId);
    } catch (PDOException $e) {
        error_log('Election deadline update failed: ' . $e->getMessage());
        setFlash('The election deadlines could not be updated. Please try again.', 'danger');
    } catch (RuntimeException $e) {
        setFlash($e->getMessage(), 'danger');
    } catch (Throwable $e) {
        error_log('Unexpected election deadline update failure: ' . $e->getMessage());
        setFlash('The election deadlines could not be updated. Please try again.', 'danger');
    }
    redirect('/admin/election_deadlines.php?election_id=' . $electionId);
}

$elections = db()->query(electionDisplaySelectSql('e.id, e.election_name, e.election_year, e.position_id, e.nomination_deadline, e.withdrawal_deadline, e.status') . ' ORDER BY e.id DESC')->fetchAll();
if ($electionId <= 0 && $elections) {
    $electionId = (int) $elections[0]['id'];
}
$selectedElection = null;
foreach ($elections as $election) {
    if ((int) $election['id'] === $electionId) {
        $selectedElection = $election;
        break;
    }
}

$positions = fetchPositions();
if ($selectedElection && $selectedElection['position_id'] !== null) {
    $positions = array_values(array_filter(
        $positions,
        static fn(array $position): bool => (int) $position['id'] === (int) $selectedElection['position_id']
    ));
}
$areaDeadlines = [];
$areaDeadlineEdit = null;
$editPositionId = (int) ($_GET['edit_position_id'] ?? 0);
$editAreaId = (int) ($_GET['edit_area_id'] ?? 0);
if ($selectedElection) {
    $areaDeadlineQuery = db()->prepare(
        'SELECT area_deadline.*, contest_position.name AS position_name, contest_position.code AS position_code
         FROM election_area_deadlines area_deadline
         JOIN positions contest_position ON contest_position.id = area_deadline.position_id
         WHERE area_deadline.election_id = :election_id
         ORDER BY contest_position.name, area_deadline.area_id'
    );
    $areaDeadlineQuery->execute(['election_id' => $electionId]);
    $areaDeadlines = $areaDeadlineQuery->fetchAll();
    foreach ($areaDeadlines as $areaDeadline) {
        if ((int) $areaDeadline['position_id'] === $editPositionId && (int) $areaDeadline['area_id'] === $editAreaId) {
            $areaDeadlineEdit = $areaDeadline;
            break;
        }
    }
}

$areaNamesByPosition = [];
foreach ($areaDeadlines as $areaDeadline) {
    $positionId = (int) $areaDeadline['position_id'];
    if (!isset($areaNamesByPosition[$positionId])) {
        $areaNamesByPosition[$positionId] = [];
        foreach (adminElectionDeadlineAreaOptions($electionId, $positionId) as $areaOption) {
            $areaNamesByPosition[$positionId][(int) $areaOption['id']] = (string) $areaOption['name'];
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2>Election Deadlines</h2>
    <p class="mb-0 text-muted">Set election-wide defaults and override deadlines for individual position contest areas.</p>
</div>
<?php displayFlash(); ?>

<form method="get" class="card p-3 mb-4">
    <label for="election_id" class="form-label">Election</label>
    <div class="d-flex gap-2">
        <select id="election_id" name="election_id" class="form-select" required>
            <option value="">Select election</option>
            <?php foreach ($elections as $election): ?>
                <option value="<?= (int) $election['id'] ?>" <?= (int) $election['id'] === $electionId ? 'selected' : '' ?>>
                    <?= htmlspecialchars($election['election_name'] . ' (' . $election['election_year'] . ') - ' . $election['election_position_name'] . ' - ' . $election['notification_areas']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-outline-primary">Select</button>
    </div>
</form>

<?php if (!$selectedElection): ?>
    <div class="alert alert-info">No election is available to manage.</div>
<?php else: ?>
    <div class="card p-4 mb-4">
        <h3 class="h5 mb-3">Election-wide deadlines</h3>
        <form method="post" class="row g-3">
            <?= csrfField(); ?>
            <input type="hidden" name="action" value="save_election_deadlines">
            <input type="hidden" name="election_id" value="<?= $electionId ?>">
            <div class="col-md-6">
                <label for="nomination_deadline" class="form-label">Default nomination deadline</label>
                <input id="nomination_deadline" name="nomination_deadline" type="datetime-local" value="<?= htmlspecialchars(adminElectionDeadlineInputValue($selectedElection['nomination_deadline']), ENT_QUOTES, 'UTF-8') ?>" class="form-control">
            </div>
            <div class="col-md-6">
                <label for="withdrawal_deadline" class="form-label">Default withdrawal deadline</label>
                <input id="withdrawal_deadline" name="withdrawal_deadline" type="datetime-local" value="<?= htmlspecialchars(adminElectionDeadlineInputValue($selectedElection['withdrawal_deadline']), ENT_QUOTES, 'UTF-8') ?>" class="form-control">
            </div>
            <div class="col-12">
                <div class="form-text">An area-specific deadline replaces the matching election-wide default. Leave it empty to inherit the default; an empty election-wide withdrawal deadline disables candidate withdrawal.</div>
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-primary">Save election deadlines</button>
            </div>
        </form>
    </div>

    <div class="card p-4 mb-4">
        <h3 class="h5 mb-3"><?= $areaDeadlineEdit ? 'Edit contest-area deadline' : 'Set a contest-area deadline' ?></h3>
        <form method="post" class="row g-3">
            <?= csrfField(); ?>
            <input type="hidden" name="action" value="save_area_deadline">
            <input type="hidden" name="election_id" value="<?= $electionId ?>">
            <div class="col-md-6">
                <label for="position_id" class="form-label">Position</label>
                <select id="position_id" name="position_id" class="form-select" required>
                    <option value="">Select position</option>
                    <?php foreach ($positions as $position): ?>
                        <option value="<?= (int) $position['id'] ?>" <?= (int) ($areaDeadlineEdit['position_id'] ?? 0) === (int) $position['id'] ? 'selected' : '' ?>><?= htmlspecialchars($position['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label for="area_id" class="form-label">Contest area</label>
                <select id="area_id" name="area_id" class="form-select" data-selected-value="<?= (int) ($areaDeadlineEdit['area_id'] ?? 0) ?>" required>
                    <option value="">Select position first</option>
                </select>
            </div>
            <div class="col-md-6">
                <label for="area_nomination_deadline" class="form-label">Area nomination deadline</label>
                <input id="area_nomination_deadline" name="area_nomination_deadline" type="datetime-local" value="<?= htmlspecialchars(adminElectionDeadlineInputValue($areaDeadlineEdit['nomination_deadline'] ?? null), ENT_QUOTES, 'UTF-8') ?>" class="form-control">
            </div>
            <div class="col-md-6">
                <label for="area_withdrawal_deadline" class="form-label">Area withdrawal deadline</label>
                <input id="area_withdrawal_deadline" name="area_withdrawal_deadline" type="datetime-local" value="<?= htmlspecialchars(adminElectionDeadlineInputValue($areaDeadlineEdit['withdrawal_deadline'] ?? null), ENT_QUOTES, 'UTF-8') ?>" class="form-control">
            </div>
            <div class="col-12">
                <div class="form-text">An empty area field inherits the election-wide deadline. Leave both empty to remove this override.</div>
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-primary">Save area deadlines</button>
                <?php if ($areaDeadlineEdit): ?>
                    <a class="btn btn-outline-secondary" href="<?= htmlspecialchars(appUrl('/admin/election_deadlines.php?election_id=' . $electionId), ENT_QUOTES, 'UTF-8') ?>">Cancel edit</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <h3 class="h5 section-title">Contest-area overrides</h3>
    <?php if (!$areaDeadlines): ?>
        <div class="alert alert-info">No contest-area deadline overrides are set. All areas use the election-wide defaults.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-striped table-bordered align-middle">
                <thead>
                    <tr><th>Position</th><th>Contest area</th><th>Nomination deadline</th><th>Withdrawal deadline</th><th>Actions</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($areaDeadlines as $areaDeadline): ?>
                        <?php
                        $rowPositionId = (int) $areaDeadline['position_id'];
                        $rowAreaId = (int) $areaDeadline['area_id'];
                        $areaLabel = $areaNamesByPosition[$rowPositionId][$rowAreaId] ?? ('Area #' . $rowAreaId);
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($areaDeadline['position_name']) ?></td>
                            <td><?= htmlspecialchars($areaLabel) ?></td>
                            <td><?= htmlspecialchars($areaDeadline['nomination_deadline'] ?? 'Inherit election default') ?></td>
                            <td><?= htmlspecialchars($areaDeadline['withdrawal_deadline'] ?? 'Inherit election default') ?></td>
                            <td class="text-nowrap">
                                <a class="btn btn-sm btn-outline-primary" href="<?= htmlspecialchars(appUrl('/admin/election_deadlines.php?election_id=' . $electionId . '&edit_position_id=' . $rowPositionId . '&edit_area_id=' . $rowAreaId), ENT_QUOTES, 'UTF-8') ?>">Edit</a>
                                <form method="post" class="d-inline">
                                    <?= csrfField(); ?>
                                    <input type="hidden" name="action" value="delete_area_deadline">
                                    <input type="hidden" name="election_id" value="<?= $electionId ?>">
                                    <input type="hidden" name="position_id" value="<?= $rowPositionId ?>">
                                    <input type="hidden" name="area_id" value="<?= $rowAreaId ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
<?php endif; ?>
<script>
const deadlineElectionSelect = document.getElementById('election_id');
const deadlinePositionSelect = document.getElementById('position_id');
const deadlineAreaSelect = document.getElementById('area_id');
const deadlineElectionId = <?= json_encode($electionId) ?>;
const deadlineAppBase = document.body.dataset.appBase || '';

function loadDeadlineAreas() {
    if (!deadlinePositionSelect || !deadlineAreaSelect || !deadlinePositionSelect.value || !deadlineElectionId) return;
    const params = new URLSearchParams({
        ajax: 'contest_areas',
        election_id: String(deadlineElectionId),
        position_id: deadlinePositionSelect.value
    });
    deadlineAreaSelect.innerHTML = '<option value="">Loading areas...</option>';
    fetch(`${deadlineAppBase}/admin/election_deadlines.php?${params.toString()}`, {
        headers: { 'Accept': 'application/json' }
    })
        .then(function (response) {
            if (!response.ok) throw new Error('Unable to load contest areas.');
            return response.json();
        })
        .then(function (areas) {
            deadlineAreaSelect.innerHTML = '<option value="">Select contest area</option>';
            areas.forEach(function (area) {
                const option = document.createElement('option');
                option.value = area.id;
                option.textContent = area.name;
                if (String(area.id) === String(deadlineAreaSelect.dataset.selectedValue)) option.selected = true;
                deadlineAreaSelect.appendChild(option);
            });
            if (areas.length === 0) {
                deadlineAreaSelect.innerHTML = '<option value="">No contest areas available for this election</option>';
            }
        })
        .catch(function () {
            deadlineAreaSelect.innerHTML = '<option value="">Contest areas could not be loaded</option>';
        });
}

if (deadlineElectionSelect) {
    deadlineElectionSelect.addEventListener('change', function () {
        deadlineElectionSelect.form.submit();
    });
}
if (deadlinePositionSelect) {
    deadlinePositionSelect.addEventListener('change', function () {
        deadlineAreaSelect.dataset.selectedValue = '';
        loadDeadlineAreas();
    });
    loadDeadlineAreas();
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

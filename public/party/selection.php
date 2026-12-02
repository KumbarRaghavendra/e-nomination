<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requirePartyLogin();

$id = (int) ($_GET['id'] ?? 0);
$nomination = fetchNominationById($id);
if (!$nomination || !isGrantedByParty($id, currentPartyAdmin()['party_id'])) {
    setFlash('Invalid nomination or unauthorized access.', 'danger');
    redirect('/party/nominations.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $action = $_POST['action'] ?? '';
        $reason = trim($_POST['reason'] ?? '');
        if (!in_array($action, ['select', 'reject'], true)) {
            throw new RuntimeException('Action is invalid.');
        }

        $previousStatus = $nomination['status'];
        if ($action === 'select') {
            db()->prepare('UPDATE nominations SET status = :status, reason = :reason, updated_at = NOW() WHERE id = :id')->execute([
                'status' => 'PARTY_SELECTED',
                'reason' => 'Selected by party administrator for ticket.',
                'id' => $id,
            ]);
            addStatusHistory($id, $previousStatus, 'PARTY_SELECTED', currentPartyAdmin()['party_name'], 'Selected by party administrator.');
            $stmt = db()->prepare('UPDATE nominations SET status = :status, reason = :reason, updated_at = NOW() WHERE party_id = :party_id AND election_id = :election_id AND position_id = :position_id AND id != :id AND status IN (\'WAITING_FOR_PARTY_SELECTION\', \'UNDER_REVIEW\')');
            $stmt->execute([
                'status' => 'NOT_SELECTED',
                'reason' => 'Another candidate was selected by the party.',
                'party_id' => currentPartyAdmin()['party_id'],
                'election_id' => $nomination['election_id'],
                'position_id' => $nomination['position_id'],
                'id' => $id,
            ]);
            setFlash('Candidate selected for the party ticket.', 'success');
        } else {
            db()->prepare('UPDATE nominations SET status = :status, reason = :reason, updated_at = NOW() WHERE id = :id')->execute([
                'status' => 'NOT_SELECTED',
                'reason' => $reason !== '' ? $reason : 'Rejected by party administrator.',
                'id' => $id,
            ]);
            addStatusHistory($id, $previousStatus, 'NOT_SELECTED', currentPartyAdmin()['party_name'], $reason !== '' ? $reason : 'Rejected by party administrator.');
            setFlash('Candidate request rejected.', 'success');
        }
        redirect('/party/nominations.php');
    } catch (RuntimeException $e) {
        setFlash($e->getMessage(), 'danger');
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2>Candidate Review</h2>
    <p class="mb-0 text-muted">Review verification details for <?= htmlspecialchars($nomination['candidate_name']) ?>.</p>
</div>

<div class="card p-4">
    <div class="row">
        <div class="col-md-6">
            <p><strong>Candidate:</strong> <?= htmlspecialchars($nomination['candidate_name']) ?></p>
            <p><strong>Election:</strong> <?= htmlspecialchars($nomination['election_name']) ?></p>
            <p><strong>Position:</strong> <?= htmlspecialchars($nomination['position_name']) ?></p>
            <p><strong>Application status:</strong> <?= statusBadge($nomination['status']) ?></p>
        </div>
        <div class="col-md-6">
            <p><strong>Native village:</strong> <?= htmlspecialchars($nomination['native_village']) ?></p>
            <p><strong>Resident address:</strong> <?= htmlspecialchars($nomination['address']) ?></p>
            <p><strong>Email:</strong> <?= htmlspecialchars($nomination['email']) ?></p>
            <p><strong>Mobile:</strong> <?= htmlspecialchars($nomination['mobile']) ?></p>
        </div>
    </div>
    <hr>
    <?php
    $res = db()->prepare('SELECT * FROM verification_results WHERE nomination_id = :id ORDER BY created_at DESC LIMIT 1');
    $res->execute(['id' => $id]);
    $verification = $res->fetch();
    ?>
    <?php if ($verification): ?>
        <ul class="list-group">
            <li class="list-group-item"><strong>Native place:</strong> <?= htmlspecialchars(getVerificationStatusLabel($verification['native_status'])) ?></li>
            <li class="list-group-item"><strong>Panchayat dues:</strong> <?= htmlspecialchars(getVerificationStatusLabel($verification['panchayat_status'])) ?></li>
            <li class="list-group-item"><strong>Police record:</strong> <?= htmlspecialchars(getVerificationStatusLabel($verification['police_status'])) ?></li>
        </ul>
    <?php endif; ?>

    <form method="post" class="mt-4">
        <?= csrfField(); ?>
        <div class="mb-3">
            <label class="form-label">Reason (for rejection or non-selection)</label>
            <textarea name="reason" class="form-control" rows="3"></textarea>
        </div>
        <div class="d-flex gap-2">
            <button type="submit" name="action" value="select" class="btn btn-success">Select candidate</button>
            <button type="submit" name="action" value="reject" class="btn btn-danger">Reject candidate</button>
        </div>
    </form>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requirePartyLogin();

$id = (int) ($_GET['id'] ?? 0);
$partyAdmin = currentPartyAdmin();
$nomination = fetchNominationById($id);
if (!$nomination || !isGrantedByParty($id, (int) $partyAdmin['party_id'], (int) $partyAdmin['district_id'])) {
    setFlash('Nomination not found or unavailable to this party.', 'danger');
    redirect('/party/nominations.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $action = $_POST['action'] ?? '';
        $reason = trim($_POST['reason'] ?? '');
        $bFormNumber = strtoupper(trim($_POST['b_form_number'] ?? ''));

        if (!in_array($action, ['select', 'reject'], true)) {
            throw new RuntimeException('Action is invalid.');
        }
        if ($nomination['nomination_type'] !== 'party' || $nomination['status'] !== 'WAITING_FOR_PARTY_SELECTION') {
            throw new RuntimeException('This nomination is not available for ticket selection.');
        }
        if ($action === 'reject' && $reason === '') {
            throw new RuntimeException('Please provide a reason for rejecting this request.');
        }
        if ($bFormNumber !== '' && preg_match('/^[A-Z0-9-]{3,80}$/', $bFormNumber) !== 1) {
            throw new RuntimeException('B-Form number may contain only letters, numbers, and hyphens (3-80 characters).');
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $previousStatus = $nomination['status'];
            if ($action === 'select') {
                $checksQuery = $pdo->prepare(
                    'SELECT vr.native_status, vr.panchayat_status, pr.status AS police_status
                     FROM verification_results vr
                     LEFT JOIN police_reviews pr ON pr.nomination_id = vr.nomination_id
                     WHERE vr.nomination_id = :nomination_id
                     ORDER BY vr.id DESC
                     LIMIT 1
                     FOR UPDATE'
                );
                $checksQuery->execute(['nomination_id' => $id]);
                $checks = $checksQuery->fetch();
                if (!$checks
                    || $checks['native_status'] !== 'MATCHED'
                    || $checks['panchayat_status'] !== 'NO PENDING DUES'
                    || $checks['police_status'] !== 'APPROVED'
                ) {
                    throw new RuntimeException('A B-Form can be issued only after passing due checks and police approval.');
                }

                $selected = $pdo->prepare('SELECT id FROM nominations WHERE party_id = :party_id AND district_id = :district_id AND election_id = :election_id AND position_id = :position_id AND constituency_id <=> :constituency_id AND gram_panchayat_id <=> :gram_panchayat_id AND ward_id <=> :ward_id AND status IN (\'PARTY_SELECTED\', \'WAITING_FOR_B_FORM\', \'PUBLISHED\') AND id != :id LIMIT 1 FOR UPDATE');
                $selected->execute([
                    'party_id' => $partyAdmin['party_id'],
                    'district_id' => $partyAdmin['district_id'],
                    'election_id' => $nomination['election_id'],
                    'position_id' => $nomination['position_id'],
                    'constituency_id' => $nomination['constituency_id'],
                    'gram_panchayat_id' => $nomination['gram_panchayat_id'],
                    'ward_id' => $nomination['ward_id'],
                    'id' => $id,
                ]);
                if ($selected->fetch()) {
                    throw new RuntimeException('A candidate has already been selected for this election position.');
                }

                $issuedForm = $pdo->prepare('SELECT id FROM party_b_forms WHERE request_id = :request_id LIMIT 1 FOR UPDATE');
                $issuedForm->execute(['request_id' => $id]);
                if ($issuedForm->fetch()) {
                    throw new RuntimeException('A B-Form has already been issued for this request.');
                }

                if ($bFormNumber === '') {
                    $bFormNumber = 'BF-D' . $partyAdmin['district_id'] . '-P' . $partyAdmin['party_id'] . '-R' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
                }
                $formCollision = $pdo->prepare('SELECT id FROM party_b_forms WHERE b_form_number = :b_form_number LIMIT 1');
                $formCollision->execute(['b_form_number' => $bFormNumber]);
                if ($formCollision->fetch()) {
                    throw new RuntimeException('This B-Form number is already in use. Enter a unique number.');
                }

                $insertForm = $pdo->prepare(
                    'INSERT INTO party_b_forms (request_id, party_admin_id, party_id, district_id, b_form_number)
                     VALUES (:request_id, :party_admin_id, :party_id, :district_id, :b_form_number)'
                );
                $insertForm->execute([
                    'request_id' => $id,
                    'party_admin_id' => $partyAdmin['id'],
                    'party_id' => $partyAdmin['party_id'],
                    'district_id' => $partyAdmin['district_id'],
                    'b_form_number' => $bFormNumber,
                ]);

                $updateCandidate = $pdo->prepare('UPDATE nominations SET status = :new_status, reason = :reason, updated_at = NOW() WHERE id = :id AND party_id = :party_id AND status = :previous_status');
                $updateCandidate->execute([
                    'new_status' => 'WAITING_FOR_B_FORM',
                    'reason' => 'Selected by party administrator. Waiting for candidate B-Form confirmation.',
                    'id' => $id,
                    'party_id' => $partyAdmin['party_id'],
                    'previous_status' => 'WAITING_FOR_PARTY_SELECTION',
                ]);
                if ($updateCandidate->rowCount() !== 1) {
                    throw new RuntimeException('This nomination has already been updated.');
                }
                addStatusHistory($id, $previousStatus, 'WAITING_FOR_B_FORM', $partyAdmin['party_name'], 'B-Form ' . $bFormNumber . ' issued. Waiting for candidate confirmation.');

                $others = $pdo->prepare('SELECT id FROM nominations WHERE party_id = :party_id AND district_id = :district_id AND election_id = :election_id AND position_id = :position_id AND constituency_id <=> :constituency_id AND gram_panchayat_id <=> :gram_panchayat_id AND ward_id <=> :ward_id AND id != :id AND status = :status FOR UPDATE');
                $others->execute([
                    'party_id' => $partyAdmin['party_id'],
                    'district_id' => $partyAdmin['district_id'],
                    'election_id' => $nomination['election_id'],
                    'position_id' => $nomination['position_id'],
                    'constituency_id' => $nomination['constituency_id'],
                    'gram_panchayat_id' => $nomination['gram_panchayat_id'],
                    'ward_id' => $nomination['ward_id'],
                    'id' => $id,
                    'status' => 'WAITING_FOR_PARTY_SELECTION',
                ]);
                $notSelectedReason = 'Another candidate was selected by the party.';
                $updateOther = $pdo->prepare('UPDATE nominations SET status = :new_status, reason = :reason, updated_at = NOW() WHERE id = :id AND party_id = :party_id AND status = :previous_status');
                foreach ($others->fetchAll() as $other) {
                    $otherId = (int) $other['id'];
                    $updateOther->execute([
                        'new_status' => 'NOT_SELECTED',
                        'reason' => $notSelectedReason,
                        'id' => $otherId,
                        'party_id' => $partyAdmin['party_id'],
                        'previous_status' => 'WAITING_FOR_PARTY_SELECTION',
                    ]);
                    if ($updateOther->rowCount() === 1) {
                        addStatusHistory($otherId, 'WAITING_FOR_PARTY_SELECTION', 'NOT_SELECTED', $partyAdmin['party_name'], $notSelectedReason);
                    }
                }
                $successMessage = 'Candidate selected. B-Form ' . $bFormNumber . ' issued and awaiting candidate confirmation.';
            } else {
                $updateCandidate = $pdo->prepare('UPDATE nominations SET status = :new_status, reason = :reason, updated_at = NOW() WHERE id = :id AND party_id = :party_id AND status = :previous_status');
                $updateCandidate->execute([
                    'new_status' => 'NOT_SELECTED',
                    'reason' => $reason,
                    'id' => $id,
                    'party_id' => $partyAdmin['party_id'],
                    'previous_status' => 'WAITING_FOR_PARTY_SELECTION',
                ]);
                if ($updateCandidate->rowCount() !== 1) {
                    throw new RuntimeException('This nomination has already been updated.');
                }
                addStatusHistory($id, $previousStatus, 'NOT_SELECTED', $partyAdmin['party_name'], $reason);
                $successMessage = 'Candidate request rejected.';
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        setFlash($successMessage, 'success');
        redirect('/party/nominations.php');
    } catch (RuntimeException $e) {
        setFlash($e->getMessage(), 'danger');
    }
}

$verificationStmt = db()->prepare('SELECT * FROM verification_results WHERE nomination_id = :id ORDER BY created_at DESC LIMIT 1');
$verificationStmt->execute(['id' => $id]);
$verification = $verificationStmt->fetch();
$documents = fetchNominationDocuments($id);
$historyStmt = db()->prepare('SELECT previous_status, new_status, updated_by, reason, created_at FROM nomination_status_history WHERE nomination_id = :id ORDER BY created_at DESC, id DESC');
$historyStmt->execute(['id' => $id]);
$history = $historyStmt->fetchAll();
$bFormStmt = db()->prepare('SELECT * FROM party_b_forms WHERE request_id = :request_id LIMIT 1');
$bFormStmt->execute(['request_id' => $id]);
$bForm = $bFormStmt->fetch();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2>Candidate Details</h2>
    <p class="mb-0 text-muted">Review this party application and its selection history.</p>
</div>
<?php displayFlash(); ?>

<div class="card p-4 mb-4">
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
    <?php if ($verification): ?>
        <hr>
        <h3 class="h6">Verification results</h3>
        <ul class="list-group">
            <li class="list-group-item"><strong>Identity details:</strong> <?= htmlspecialchars(getVerificationStatusLabel($verification['native_status'])) ?></li>
            <li class="list-group-item"><strong>Panchayat dues:</strong> <?= htmlspecialchars(getVerificationStatusLabel($verification['panchayat_status'])) ?></li>
            <li class="list-group-item"><strong>Police review:</strong> <?= htmlspecialchars(getVerificationStatusLabel($verification['police_status'])) ?></li>
        </ul>
    <?php endif; ?>

    <hr>
    <h3 class="h6">Supporting documents</h3>
    <?php if ($documents): ?>
        <ul class="list-group">
            <?php foreach ($documents as $document): ?>
                <li class="list-group-item d-flex justify-content-between align-items-center gap-3">
                    <span><?= htmlspecialchars(nominationDocumentLabel($document['document_type'])) ?> <small class="text-muted">(<?= htmlspecialchars(formatFileSize((int) $document['file_size'])) ?>)</small></span>
                    <a href="<?= htmlspecialchars(appUrl('/public/document.php?id=' . (int) $document['id']), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-outline-primary">Download</a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p class="text-muted mb-0">No supporting documents were uploaded.</p>
    <?php endif; ?>

    <?php if ($nomination['status'] === 'WAITING_FOR_PARTY_SELECTION' && $nomination['nomination_type'] === 'party'): ?>
        <form method="post" class="mt-4">
            <?= csrfField(); ?>
            <div class="mb-3">
                <label class="form-label" for="b_form_number">B-Form number</label>
                <input id="b_form_number" name="b_form_number" class="form-control" maxlength="80" pattern="[A-Za-z0-9-]{3,80}" placeholder="Leave blank to generate automatically">
                <div class="form-text">Enter a unique B-Form number, or leave blank to generate one automatically.</div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="reason">Reason for rejection</label>
                <textarea id="reason" name="reason" class="form-control" rows="3" maxlength="255"></textarea>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button type="submit" name="action" value="select" class="btn btn-success">Select for party ticket</button>
                <button type="submit" name="action" value="reject" class="btn btn-outline-danger">Reject request</button>
            </div>
        </form>
    <?php elseif ($bForm): ?>
        <hr>
        <p class="mb-1"><strong>B-Form number:</strong> <?= htmlspecialchars($bForm['b_form_number']) ?></p>
        <p class="mb-0 text-muted">
            <?= $bForm['candidate_confirmed_at'] ? 'Confirmed by the candidate on ' . htmlspecialchars($bForm['candidate_confirmed_at']) : 'Waiting for candidate confirmation.' ?>
        </p>
    <?php endif; ?>
</div>

<section>
    <h3 class="h5 mb-3">Selection history</h3>
    <?php if (!$history): ?>
        <p class="text-muted">No status history is available.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-bordered table-striped align-middle">
                <thead><tr><th>Date</th><th>Change</th><th>Updated by</th><th>Reason</th></tr></thead>
                <tbody>
                    <?php foreach ($history as $entry): ?>
                        <tr>
                            <td><?= htmlspecialchars($entry['created_at']) ?></td>
                            <td><?= htmlspecialchars(formatStatus($entry['previous_status'])) ?> → <?= htmlspecialchars(formatStatus($entry['new_status'])) ?></td>
                            <td><?= htmlspecialchars($entry['updated_by']) ?></td>
                            <td><?= htmlspecialchars($entry['reason'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

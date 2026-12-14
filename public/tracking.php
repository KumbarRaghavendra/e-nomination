<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'withdraw_nomination') {
    try {
        verifyCsrf();
        $nominationId = (int) ($_POST['nomination_id'] ?? 0);
        if ($nominationId <= 0) {
            throw new RuntimeException('Select a valid nomination to withdraw.');
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $nominationQuery = $pdo->prepare(
                'SELECT n.id, n.status, n.election_id, n.position_id, pos.code,
                        CASE
                            WHEN pos.code IN (\'ZPTC\', \'MPTC\') THEN n.constituency_id
                            WHEN pos.code = \'GRAM_SARPANCH\' THEN n.gram_panchayat_id
                            WHEN pos.code = \'WARD_MEMBER\' THEN n.ward_id
                            ELSE NULL
                        END AS area_id
                 FROM nominations n
                 JOIN positions pos ON pos.id = n.position_id
                 WHERE n.id = :nomination_id AND n.user_id = :user_id
                 LIMIT 1
                 FOR UPDATE'
            );
            $nominationQuery->execute([
                'nomination_id' => $nominationId,
                'user_id' => (int) currentUser()['id'],
            ]);
            $nomination = $nominationQuery->fetch();
            if (!$nomination) {
                throw new RuntimeException('This nomination is not available to your account.');
            }
            if (in_array($nomination['status'], ['DRAFT', 'WITHDRAWN', 'REJECTED', 'NOT_SELECTED'], true)) {
                throw new RuntimeException('This nomination cannot be withdrawn in its current status.');
            }
            if ($nomination['area_id'] === null) {
                throw new RuntimeException('The contest area for this nomination could not be determined.');
            }

            $deadlineQuery = $pdo->prepare(
                'SELECT COALESCE(area_deadline.withdrawal_deadline, e.withdrawal_deadline) AS withdrawal_deadline,
                        COALESCE(area_deadline.withdrawal_deadline, e.withdrawal_deadline)
                        > DATE_ADD(UTC_TIMESTAMP(), INTERVAL 330 MINUTE) AS withdrawal_open
                 FROM elections e
                 LEFT JOIN election_area_deadlines area_deadline
                   ON area_deadline.election_id = e.id
                  AND area_deadline.position_id = :position_id
                  AND area_deadline.area_id = :area_id
                 WHERE e.id = :election_id
                 LIMIT 1
                 FOR UPDATE'
            );
            $deadlineQuery->execute([
                'position_id' => (int) $nomination['position_id'],
                'area_id' => (int) $nomination['area_id'],
                'election_id' => (int) $nomination['election_id'],
            ]);
            $deadline = $deadlineQuery->fetch();
            if (!$deadline || (int) $deadline['withdrawal_open'] !== 1) {
                throw new RuntimeException('The withdrawal deadline has passed or is not set for this election area.');
            }

            $withdraw = $pdo->prepare(
                "UPDATE nominations
                 SET status = 'WITHDRAWN', reason = 'Withdrawn by candidate.', updated_at = NOW()
                 WHERE id = :nomination_id AND user_id = :user_id AND status = :previous_status"
            );
            $withdraw->execute([
                'nomination_id' => $nominationId,
                'user_id' => (int) currentUser()['id'],
                'previous_status' => (string) $nomination['status'],
            ]);
            if ($withdraw->rowCount() !== 1) {
                throw new RuntimeException('This nomination was already updated.');
            }
            addStatusHistory(
                $nominationId,
                (string) $nomination['status'],
                'WITHDRAWN',
                (string) currentUser()['name'],
                'Candidate withdrew the nomination.'
            );
            $pdo->commit();
            setFlash('Your nomination has been withdrawn.', 'success');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } catch (PDOException $e) {
        error_log('Candidate nomination withdrawal failed: ' . $e->getMessage());
        setFlash('The nomination could not be withdrawn. Please try again.', 'danger');
    } catch (RuntimeException $e) {
        setFlash($e->getMessage(), 'danger');
    } catch (Throwable $e) {
        error_log('Unexpected candidate nomination withdrawal failure: ' . $e->getMessage());
        setFlash('The nomination could not be withdrawn. Please try again.', 'danger');
    }
    redirect('/public/tracking.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $requestId = (int) ($_POST['request_id'] ?? 0);
        $enteredNumber = strtoupper(trim($_POST['b_form_number'] ?? ''));
        if ($requestId <= 0 || $enteredNumber === '') {
            throw new RuntimeException('Select a request and enter its B-Form number.');
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $requestStmt = $pdo->prepare(
                'SELECT n.id, n.status, n.nomination_type, bf.b_form_number
                 FROM nominations n
                 JOIN party_b_forms bf ON bf.request_id = n.id
                 WHERE n.id = :request_id AND n.user_id = :user_id
                 LIMIT 1
                 FOR UPDATE'
            );
            $requestStmt->execute([
                'request_id' => $requestId,
                'user_id' => currentUser()['id'],
            ]);
            $request = $requestStmt->fetch();
            if (!$request) {
                throw new RuntimeException('This request or B-Form is not available to your account.');
            }
            if ($request['nomination_type'] !== 'party' || $request['status'] !== 'WAITING_FOR_B_FORM') {
                throw new RuntimeException('This request is not waiting for B-Form confirmation.');
            }
            if (!hash_equals(strtoupper($request['b_form_number']), $enteredNumber)) {
                throw new RuntimeException('The entered B-Form number does not match this request.');
            }

            $checksStmt = $pdo->prepare(
                'SELECT vr.native_status, vr.panchayat_status, pr.status AS police_status
                 FROM verification_results vr
                 LEFT JOIN police_reviews pr ON pr.nomination_id = vr.nomination_id
                 WHERE vr.nomination_id = :request_id
                 ORDER BY vr.id DESC
                 LIMIT 1
                 FOR UPDATE'
            );
            $checksStmt->execute(['request_id' => $requestId]);
            $checks = $checksStmt->fetch();
            if (!$checks
                || $checks['native_status'] !== 'MATCHED'
                || $checks['panchayat_status'] !== 'NO PENDING DUES'
                || $checks['police_status'] !== 'APPROVED'
            ) {
                throw new RuntimeException('The request must pass panchayat dues and police approval checks before publication.');
            }

            $confirmStmt = $pdo->prepare(
                'UPDATE party_b_forms
                 SET candidate_confirmed_at = COALESCE(candidate_confirmed_at, NOW()), updated_at = NOW()
                 WHERE request_id = :request_id AND candidate_confirmed_at IS NULL'
            );
            $confirmStmt->execute(['request_id' => $requestId]);
            if ($confirmStmt->rowCount() !== 1) {
                throw new RuntimeException('This B-Form has already been confirmed.');
            }

            $publishStmt = $pdo->prepare(
                'UPDATE nominations
                 SET status = :published, reason = :reason, updated_at = NOW()
                 WHERE id = :request_id AND user_id = :user_id AND status = :waiting'
            );
            $publishStmt->execute([
                'published' => 'PUBLISHED',
                'reason' => 'B-Form confirmed by candidate and nomination published.',
                'request_id' => $requestId,
                'user_id' => currentUser()['id'],
                'waiting' => 'WAITING_FOR_B_FORM',
            ]);
            if ($publishStmt->rowCount() !== 1) {
                throw new RuntimeException('This request was already updated.');
            }

            addStatusHistory(
                $requestId,
                'WAITING_FOR_B_FORM',
                'PUBLISHED',
                currentUser()['name'],
                'Candidate confirmed B-Form ' . $enteredNumber . '. Nomination published.'
            );
            $pdo->commit();
            setFlash('B-Form confirmed. Your nomination is published.', 'success');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    } catch (RuntimeException $e) {
        setFlash($e->getMessage(), 'danger');
    } catch (Throwable $e) {
        error_log('B-Form confirmation failed: ' . $e->getMessage());
        setFlash('The B-Form could not be confirmed. Please try again.', 'danger');
    }
    redirect('/public/tracking.php');
}

$stmt = db()->prepare(
    'SELECT n.*, e.election_name, pos.name AS position_name,
            COALESCE(area_deadline.withdrawal_deadline, e.withdrawal_deadline) AS effective_withdrawal_deadline,
            COALESCE(area_deadline.withdrawal_deadline, e.withdrawal_deadline)
                > DATE_ADD(UTC_TIMESTAMP(), INTERVAL 330 MINUTE) AS withdrawal_open,
            COALESCE(NULLIF(assigned_symbol.symbol_name, \'\'), NULLIF(party.symbol_name, \'\')) AS assigned_symbol_name,
            pr.status AS police_review_status, pr.review_notes AS police_review_notes,
            ps.station_name, d.district_name, m.mandal_name,
            bf.b_form_number, bf.candidate_confirmed_at
     FROM nominations n
     JOIN elections e ON e.id = n.election_id
     JOIN positions pos ON pos.id = n.position_id
     LEFT JOIN election_area_deadlines area_deadline
       ON area_deadline.election_id = e.id
      AND area_deadline.position_id = n.position_id
      AND area_deadline.area_id = CASE
          WHEN pos.code IN (\'ZPTC\', \'MPTC\') THEN n.constituency_id
          WHEN pos.code = \'GRAM_SARPANCH\' THEN n.gram_panchayat_id
          WHEN pos.code = \'WARD_MEMBER\' THEN n.ward_id
          ELSE NULL
      END
     JOIN districts d ON d.id = n.district_id
     JOIN mandals m ON m.id = n.mandal_id
     LEFT JOIN parties party ON party.id = n.party_id
     LEFT JOIN police_reviews pr ON pr.nomination_id = n.id
     LEFT JOIN police_stations ps ON ps.id = pr.police_station_id
     LEFT JOIN party_b_forms bf ON bf.request_id = n.id
     LEFT JOIN independent_symbols assigned_symbol ON assigned_symbol.id = (
         SELECT a.symbol_id
         FROM assigned_symbols a
         WHERE a.nomination_id = n.id
         ORDER BY a.id ASC
         LIMIT 1
     )
     WHERE n.user_id = :user_id
       AND n.status <> \'DRAFT\'
     ORDER BY n.created_at DESC'
);
$stmt->execute(['user_id' => currentUser()['id']]);
$items = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2>Nomination Tracking</h2>
    <p class="mb-0 text-muted">Track status and reasons for each submission.</p>
</div>
<?php displayFlash(); ?>

<?php if (empty($items)): ?>
    <div class="alert alert-info">You have no nominations yet.</div>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-bordered table-striped">
            <thead>
                <tr>
                    <th>Nomination ID</th>
                    <th>Type</th>
                    <th>Election</th>
                    <th>Position</th>
                    <th>Status</th>
                    <th>Withdrawal</th>
                    <th>B-Form</th>
                    <th>No Objection Certificate request</th>
                    <th>Symbol</th>
                    <th>Verification</th>
                    <th>Supporting documents</th>
                    <th>Reason</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td>NM-<?= htmlspecialchars($item['id']) ?></td>
                        <td><?= htmlspecialchars(ucfirst($item['nomination_type'])) ?></td>
                        <td><?= htmlspecialchars($item['election_name'] ?? '') ?></td>
                        <td><?= htmlspecialchars($item['position_name'] ?? '') ?></td>
                        <td><?= statusBadge($item['status']) ?></td>
                        <td>
                            <?php if (!empty($item['effective_withdrawal_deadline'])): ?>
                                <span class="d-block small"><?= htmlspecialchars($item['effective_withdrawal_deadline']) ?></span>
                                <?php if ((int) $item['withdrawal_open'] === 1 && !in_array($item['status'], ['WITHDRAWN', 'REJECTED', 'NOT_SELECTED'], true)): ?>
                                    <form method="post" class="mt-2" onsubmit="return confirm('Withdraw this nomination? This action cannot be undone.');">
                                        <?= csrfField(); ?>
                                        <input type="hidden" name="action" value="withdraw_nomination">
                                        <input type="hidden" name="nomination_id" value="<?= (int) $item['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Withdraw nomination</button>
                                    </form>
                                <?php else: ?>
                                    <span class="small text-muted"><?= $item['status'] === 'WITHDRAWN' ? 'Withdrawn' : 'Withdrawal closed' ?></span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="small text-muted">No deadline set</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($item['b_form_number'])): ?>
                                <strong><?= htmlspecialchars($item['b_form_number']) ?></strong>
                                <?php if ($item['status'] === 'WAITING_FOR_B_FORM' && empty($item['candidate_confirmed_at'])): ?>
                                    <form method="post" class="mt-2">
                                        <?= csrfField(); ?>
                                        <input type="hidden" name="request_id" value="<?= (int) $item['id'] ?>">
                                        <label class="form-label small" for="b_form_<?= (int) $item['id'] ?>">Enter B-Form number</label>
                                        <input id="b_form_<?= (int) $item['id'] ?>" name="b_form_number" class="form-control form-control-sm mb-2" maxlength="80" required>
                                        <button type="submit" class="btn btn-sm btn-primary">Submit B-Form</button>
                                    </form>
                                <?php elseif (!empty($item['candidate_confirmed_at'])): ?>
                                    <span class="d-block small text-success">Confirmed</span>
                                <?php endif; ?>
                            <?php elseif ($item['nomination_type'] === 'party'): ?>
                                <span class="text-muted">Waiting for party administrator</span>
                            <?php else: ?>
                                <span class="text-muted">Not applicable</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($item['police_review_status'])): ?>
                                <?= statusBadge($item['police_review_status']) ?>
                                <span class="d-block small text-muted">Sent to <?= htmlspecialchars($item['station_name'] ?? 'police station') ?></span>
                                <span class="d-block small text-muted"><?= htmlspecialchars($item['district_name'] . ' / ' . $item['mandal_name']) ?></span>
                                <?php if (!empty($item['police_review_notes'])): ?>
                                    <span class="d-block small"><?= htmlspecialchars($item['police_review_notes']) ?></span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-muted">Not forwarded to police at this stage</span>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($item['assigned_symbol_name'] ?? 'Not allocated') ?></td>
                        <td><?= htmlspecialchars($item['verification_summary'] ?? 'Pending') ?></td>
                        <td>
                            <?php $documents = fetchNominationDocuments((int) $item['id']); ?>
                            <?php if ($documents): ?>
                                <?php foreach ($documents as $document): ?>
                                    <a class="d-block" href="<?= htmlspecialchars(appUrl('/public/document.php?id=' . (int) $document['id']), ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars(nominationDocumentLabel($document['document_type'])) ?>
                                    </a>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <span class="text-muted">No files uploaded</span>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($item['reason'] ?? '-') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

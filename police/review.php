<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requirePoliceLogin();

$reviewId = (int) ($_GET['id'] ?? 0);
$officer = currentPoliceOfficer();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $action = $_POST['action'] ?? '';
        $notes = trim($_POST['review_notes'] ?? '');
        if (!in_array($action, ['approve', 'reject'], true)) {
            throw new RuntimeException('Choose approve or reject to record a decision.');
        }
        if ($action === 'reject' && $notes === '') {
            throw new RuntimeException('Enter the reason for rejecting this request.');
        }
        $notesLength = preg_match_all('/./us', $notes);
        if ($notesLength === false || $notesLength > 1000) {
            throw new RuntimeException('Review notes must be 1,000 characters or fewer.');
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $reviewQuery = $pdo->prepare(
                'SELECT pr.id, pr.status AS review_status, n.id AS nomination_id,
                        n.status AS nomination_status, n.nomination_type, n.verification_summary
                 FROM police_reviews pr
                 JOIN nominations n ON n.id = pr.nomination_id
                 WHERE pr.id = :review_id AND pr.police_station_id = :station_id
                 LIMIT 1
                 FOR UPDATE'
            );
            $reviewQuery->execute([
                'review_id' => $reviewId,
                'station_id' => $officer['station_id'],
            ]);
            $review = $reviewQuery->fetch();
            if (!$review) {
                throw new RuntimeException('This request is not assigned to your police station.');
            }
            if ($review['nomination_status'] === 'WITHDRAWN') {
                throw new RuntimeException('This nomination has been withdrawn and can no longer be reviewed.');
            }
            if (!in_array($review['nomination_status'], ['POLICE_REVIEW', 'UNDER_REVIEW'], true)) {
                throw new RuntimeException('This nomination has not passed the previous validation stage or is no longer available for police review.');
            }
            if ($review['review_status'] !== 'PENDING') {
                throw new RuntimeException('This police request already has a decision.');
            }

            $checksQuery = $pdo->prepare(
                'SELECT native_status, panchayat_status
                 FROM verification_results
                 WHERE nomination_id = :nomination_id
                 ORDER BY id DESC
                 LIMIT 1
                 FOR UPDATE'
            );
            $checksQuery->execute(['nomination_id' => $review['nomination_id']]);
            $checks = $checksQuery->fetch();
            if (!$checks
                || $checks['native_status'] !== 'MATCHED'
                || $checks['panchayat_status'] !== 'NO PENDING DUES'
            ) {
                throw new RuntimeException('This nomination has not passed identity and panchayat dues validation.');
            }

            $decision = $action === 'approve' ? 'APPROVED' : 'REJECTED';
            $updateReview = $pdo->prepare(
                'UPDATE police_reviews
                 SET status = :status, review_notes = :review_notes, reviewed_by = :reviewed_by, reviewed_at = NOW()
                 WHERE id = :id AND status = \'PENDING\''
            );
            $updateReview->execute([
                'status' => $decision,
                'review_notes' => $notes !== '' ? $notes : null,
                'reviewed_by' => $officer['officer_name'],
                'id' => $reviewId,
            ]);
            if ($updateReview->rowCount() !== 1) {
                throw new RuntimeException('This request was updated by another officer. Reload and check its status.');
            }

            $nominationStatus = $review['nomination_status'];
            $nextStatus = $nominationStatus;
            $reason = null;
            $policeLabel = $decision === 'APPROVED' ? 'APPROVED' : 'REJECTED';
            if ($action === 'reject') {
                if (!in_array($nominationStatus, ['PUBLISHED', 'PARTY_SELECTED', 'NOT_SELECTED'], true)) {
                    $nextStatus = 'REJECTED';
                    $reason = 'Rejected by ' . $officer['station_name'] . '.';
                }
            } else {
                if (in_array($nominationStatus, ['POLICE_REVIEW', 'UNDER_REVIEW'], true)) {
                    if ($review['nomination_type'] === 'party') {
                        $nextStatus = 'WAITING_FOR_PARTY_SELECTION';
                        $reason = 'Police station approved. Awaiting party ticket selection.';
                    } else {
                        $symbolQuery = $pdo->prepare('SELECT COUNT(*) FROM assigned_symbols WHERE nomination_id = :nomination_id');
                        $symbolQuery->execute(['nomination_id' => $review['nomination_id']]);
                        if ((int) $symbolQuery->fetchColumn() > 0) {
                            $nextStatus = 'PUBLISHED';
                            $reason = 'Police station approved. Nomination published.';
                        } else {
                            $nextStatus = 'UNDER_REVIEW';
                            $reason = 'Police station approved. Awaiting an available election symbol.';
                        }
                    }
                }
            }

            if ($nextStatus !== $nominationStatus || $reason !== null) {
                $summary = str_replace('Police: PENDING MANUAL REVIEW', 'Police: ' . $policeLabel, $review['verification_summary']);
                $updateNomination = $pdo->prepare(
                    'UPDATE nominations
                     SET status = :status, reason = :reason, verification_summary = :summary, updated_at = NOW()
                     WHERE id = :id'
                );
                $updateNomination->execute([
                    'status' => $nextStatus,
                    'reason' => $reason ?? $review['nomination_status'],
                    'summary' => $summary,
                    'id' => $review['nomination_id'],
                ]);
                if ($nextStatus !== $nominationStatus) {
                    addStatusHistory(
                        (int) $review['nomination_id'],
                        $nominationStatus,
                        $nextStatus,
                        $officer['officer_name'],
                        'Police station ' . strtolower($decision) . ' the request.'
                    );
                }
            } else {
                $summary = str_replace('Police: PENDING MANUAL REVIEW', 'Police: ' . $policeLabel, $review['verification_summary']);
                $pdo->prepare('UPDATE nominations SET verification_summary = :summary, updated_at = NOW() WHERE id = :id')
                    ->execute(['summary' => $summary, 'id' => $review['nomination_id']]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        setFlash($action === 'approve' ? 'Police verification approved.' : 'Police verification rejected.', 'success');
        redirect('/police/dashboard.php');
    } catch (PDOException $e) {
        error_log('Police review decision failed: ' . $e->getMessage());
        setFlash('The police decision could not be saved. Please try again.', 'danger');
    } catch (RuntimeException $e) {
        setFlash($e->getMessage(), 'danger');
    }
}

$detailQuery = db()->prepare(
    'SELECT pr.*, n.id AS nomination_id, n.status AS nomination_status, n.nomination_type,
            n.candidate_name, n.dob, n.gender, n.mobile, n.email, n.aadhaar_ref, n.address,
            n.native_village, n.verification_summary, n.reason, n.created_at AS nomination_created_at,
            e.election_name, pos.name AS position_name, COALESCE(zc.name, mc.name) AS constituency_name,
            d.district_name, m.mandal_name,
            ps.station_name,
            party.party_name, vr.native_status, vr.panchayat_status,
            symbol.symbol_name
     FROM police_reviews pr
     JOIN nominations n ON n.id = pr.nomination_id
     JOIN elections e ON e.id = n.election_id
     JOIN positions pos ON pos.id = n.position_id
     LEFT JOIN zptc_constituencies zc ON zc.id = n.constituency_id AND pos.code = \'ZPTC\'
     LEFT JOIN mptc_constituencies mc ON mc.id = n.constituency_id AND pos.code = \'MPTC\'
     JOIN districts d ON d.id = n.district_id
     JOIN mandals m ON m.id = n.mandal_id
     JOIN police_stations ps ON ps.id = pr.police_station_id
     LEFT JOIN parties party ON party.id = n.party_id
     LEFT JOIN verification_results vr ON vr.id = (
         SELECT result.id FROM verification_results result
         WHERE result.nomination_id = n.id ORDER BY result.id DESC LIMIT 1
     )
     LEFT JOIN assigned_symbols assigned_symbol ON assigned_symbol.id = (
         SELECT a.id FROM assigned_symbols a WHERE a.nomination_id = n.id ORDER BY a.id ASC LIMIT 1
     )
     LEFT JOIN independent_symbols symbol ON symbol.id = assigned_symbol.symbol_id
     WHERE pr.id = :review_id AND pr.police_station_id = :station_id
     LIMIT 1'
);
$detailQuery->execute(['review_id' => $reviewId, 'station_id' => $officer['station_id']]);
$review = $detailQuery->fetch();
if (!$review) {
    setFlash('Police review request not found.', 'danger');
    redirect('/police/dashboard.php');
}
$documents = fetchNominationDocuments((int) $review['nomination_id']);

require_once __DIR__ . '/../includes/header.php';
?>
<div class="police-page-heading">
    <div><a class="police-back-link" href="<?= htmlspecialchars(appUrl('/police/dashboard.php')) ?>">← Station queue</a><p class="police-section-kicker mt-3 mb-1">PR-<?= (int) $review['id'] ?> · NM-<?= (int) $review['nomination_id'] ?></p><h1 class="h3 mb-0">No Objection Certificate request</h1></div>
    <div><?= statusBadge($review['status']) ?></div>
</div>
<?php displayFlash(); ?>
<div class="row g-4">
    <div class="col-lg-8">
        <section class="police-detail-card">
            <div class="police-detail-top">
                <div><p class="police-section-kicker mb-1">Candidate information</p><h2 class="h4 mb-0"><?= htmlspecialchars($review['candidate_name']) ?></h2></div>
                <span class="badge text-bg-light"><?= htmlspecialchars(ucfirst($review['nomination_type'])) ?> nomination</span>
            </div>
            <div class="police-detail-grid">
                <div><span>Election</span><strong><?= htmlspecialchars($review['election_name']) ?></strong></div>
                <div><span>Position</span><strong><?= htmlspecialchars($review['position_name'] . (!empty($review['constituency_name']) ? ' - ' . $review['constituency_name'] : '')) ?></strong></div>
                <div><span>Date of birth</span><strong><?= htmlspecialchars($review['dob']) ?></strong></div>
                <div><span>Gender</span><strong><?= htmlspecialchars($review['gender']) ?></strong></div>
                <div><span>Phone</span><strong><?= htmlspecialchars($review['mobile']) ?></strong></div>
                <div><span>Email</span><strong><?= htmlspecialchars($review['email']) ?></strong></div>
                <div><span>Candidate ID reference</span><strong><?= htmlspecialchars($review['aadhaar_ref']) ?></strong></div>
                <div><span>Party</span><strong><?= htmlspecialchars($review['party_name'] ?? 'Independent') ?></strong></div>
                <div><span>Native village</span><strong><?= htmlspecialchars($review['native_village']) ?></strong></div>
                <div><span>Jurisdiction</span><strong><?= htmlspecialchars($review['district_name'] . ' / ' . $review['mandal_name']) ?></strong></div>
                <div class="police-detail-wide"><span>Address</span><strong><?= htmlspecialchars($review['address']) ?></strong></div>
            </div>
        </section>
        <section class="police-detail-card mt-4">
            <p class="police-section-kicker mb-2">Automated checks (for reference)</p>
            <p class="small text-muted">Your station's manual review is required; the automated checks shown here cover identity and panchayat dues.</p>
            <div class="d-flex flex-wrap gap-2">
                <span class="police-check-chip">Identity: <?= htmlspecialchars($review['native_status'] ?? 'Not available') ?></span>
                <span class="police-check-chip">Panchayat dues: <?= htmlspecialchars($review['panchayat_status'] ?? 'Not available') ?></span>
                <span class="police-check-chip">Nomination: <?= statusBadge($review['nomination_status']) ?></span>
            </div>
        </section>
        <section class="police-detail-card mt-4">
            <p class="police-section-kicker mb-2">Supporting documents</p>
            <?php if ($documents): ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($documents as $document): ?>
                        <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center px-0" href="<?= htmlspecialchars(appUrl('/public/document.php?id=' . (int) $document['id'] . '&inline=1')) ?>" target="_blank" rel="noopener">
                            <?= htmlspecialchars(nominationDocumentLabel($document['document_type'])) ?><span class="small text-muted"><?= htmlspecialchars(formatFileSize((int) $document['file_size'])) ?> · View</span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?><p class="text-muted mb-0">No supporting documents available.</p><?php endif; ?>
        </section>
    </div>
    <div class="col-lg-4">
        <section class="police-decision-card">
            <p class="police-section-kicker mb-1">Station decision</p>
            <h2 class="h5">Review this request</h2>
            <p class="small text-muted">This decision will be visible to the candidate in nomination tracking.</p>
            <?php if ($review['status'] === 'PENDING'): ?>
                <form method="post" id="police-review-form">
                    <?= csrfField(); ?>
                    <div class="mb-3">
                        <label class="form-label" for="review_notes">Review notes / rejection reason</label>
                        <textarea id="review_notes" name="review_notes" class="form-control" rows="5" maxlength="1000" placeholder="Add notes. A reason is required when rejecting."></textarea>
                    </div>
                    <div class="d-grid gap-2">
                        <button class="btn btn-police" type="submit" name="action" value="approve">Approve police verification</button>
                        <button class="btn btn-outline-danger" type="submit" name="action" value="reject" id="police-reject-button">Reject request</button>
                    </div>
                </form>
            <?php else: ?>
                <div class="police-recorded-decision">
                    <strong><?= htmlspecialchars($review['reviewed_by'] ?? $officer['officer_name']) ?></strong>
                    <span><?= htmlspecialchars($review['reviewed_at'] ? date('d M Y, H:i', strtotime($review['reviewed_at'])) : '') ?></span>
                    <?php if (!empty($review['review_notes'])): ?><p><?= nl2br(htmlspecialchars($review['review_notes'])) ?></p><?php endif; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
<script>
document.getElementById('police-reject-button')?.addEventListener('click', function (event) {
    const notes = document.getElementById('review_notes');
    if (!notes.value.trim()) {
        event.preventDefault();
        notes.focus();
        notes.setCustomValidity('Enter a reason before rejecting.');
        notes.reportValidity();
        notes.addEventListener('input', function clearValidity() {
            notes.setCustomValidity('');
            notes.removeEventListener('input', clearValidity);
        });
    }
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

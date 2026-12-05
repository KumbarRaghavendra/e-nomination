<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requirePoliceLogin();

$officer = currentPoliceOfficer();
$counts = getPoliceReviewCounts((int) $officer['station_id']);
$reviewsQuery = db()->prepare(
    'SELECT pr.id AS review_id, pr.status AS review_status, pr.requested_at,
            n.id AS nomination_id, n.candidate_name, n.nomination_type, n.status AS nomination_status,
            n.native_village,
            e.election_name, pos.name AS position_name, COALESCE(zc.name, mc.name) AS constituency_name,
            d.district_name, m.mandal_name
     FROM police_reviews pr
     JOIN nominations n ON n.id = pr.nomination_id
     JOIN police_stations ps ON ps.id = pr.police_station_id
     JOIN elections e ON e.id = n.election_id
     JOIN positions pos ON pos.id = n.position_id
     LEFT JOIN zptc_constituencies zc ON zc.id = n.constituency_id AND pos.code = \'ZPTC\'
     LEFT JOIN mptc_constituencies mc ON mc.id = n.constituency_id AND pos.code = \'MPTC\'
     JOIN districts d ON d.id = n.district_id
     JOIN mandals m ON m.id = n.mandal_id
     WHERE pr.police_station_id = :station_id
       AND n.status <> \'WITHDRAWN\'
       AND (n.status <> \'REJECTED\' OR pr.status = \'REJECTED\')
       AND EXISTS (
           SELECT 1
           FROM verification_results check_result
           WHERE check_result.nomination_id = n.id
             AND check_result.id = (
                 SELECT MAX(latest_check.id)
                 FROM verification_results latest_check
                 WHERE latest_check.nomination_id = n.id
             )
             AND check_result.native_status = \'MATCHED\'
             AND check_result.panchayat_status = \'NO PENDING DUES\'
       )
     ORDER BY CASE WHEN pr.status = \'PENDING\' THEN 0 ELSE 1 END, pr.requested_at DESC'
);
$reviewsQuery->execute(['station_id' => $officer['station_id']]);
$reviews = $reviewsQuery->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<section class="police-dashboard-hero">
    <div>
        <p class="police-eyebrow">AP Police · Nomination verification</p>
        <h1><?= htmlspecialchars($officer['station_name']) ?></h1>
        <p class="mb-0"><?= htmlspecialchars($officer['district_name'] . ' / ' . $officer['mandal_name']) ?> · Officer <?= htmlspecialchars($officer['officer_name']) ?></p>
    </div>
    <div class="police-hero-seal" aria-hidden="true">
        <img src="<?= htmlspecialchars(appUrl('/assets/img/ap-police-emblems.png'), ENT_QUOTES, 'UTF-8') ?>" alt="">
    </div>
</section>
<?php displayFlash(); ?>
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-3"><div class="police-stat-card"><span>All requests</span><strong><?= $counts['total'] ?></strong></div></div>
    <div class="col-sm-6 col-lg-3"><div class="police-stat-card police-stat-pending"><span>Awaiting decision</span><strong><?= $counts['pending'] ?></strong></div></div>
    <div class="col-sm-6 col-lg-3"><div class="police-stat-card police-stat-approved"><span>Approved</span><strong><?= $counts['approved'] ?></strong></div></div>
    <div class="col-sm-6 col-lg-3"><div class="police-stat-card police-stat-rejected"><span>Rejected</span><strong><?= $counts['rejected'] ?></strong></div></div>
</div>
<div class="police-queue-heading">
    <div><p class="police-section-kicker">Station inbox</p><h2 class="h4 mb-1">No Objection Certificate requests</h2><p class="text-muted mb-0">Requests are routed to this station by the candidate's selected mandal.</p></div>
</div>
<div class="police-queue-card">
    <?php if (!$reviews): ?>
        <div class="police-empty-state"><span class="police-empty-icon" aria-hidden="true">✓</span><h3 class="h5">No requests yet</h3><p class="mb-0">New requests assigned to this station will appear here.</p></div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle police-queue-table mb-0">
                <thead><tr><th>Request</th><th>Candidate</th><th>Election / position</th><th>Area</th><th>Decision</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($reviews as $review): ?>
                    <tr>
                        <td><strong>PR-<?= (int) $review['review_id'] ?></strong><span class="d-block small text-muted">NM-<?= (int) $review['nomination_id'] ?></span></td>
                        <td><strong><?= htmlspecialchars($review['candidate_name']) ?></strong><span class="d-block small text-muted"><?= htmlspecialchars(ucfirst($review['nomination_type'])) ?></span></td>
                        <td><?= htmlspecialchars($review['election_name']) ?><span class="d-block small text-muted"><?= htmlspecialchars($review['position_name'] . (!empty($review['constituency_name']) ? ' - ' . $review['constituency_name'] : '')) ?></span></td>
                        <td><?= htmlspecialchars($review['district_name'] . ' / ' . $review['mandal_name']) ?><span class="d-block small text-muted"><?= htmlspecialchars($review['native_village']) ?></span></td>
                        <td><?= statusBadge($review['review_status']) ?><span class="d-block small text-muted"><?= htmlspecialchars(date('d M Y, H:i', strtotime($review['requested_at']))) ?></span></td>
                        <td><a class="btn btn-sm <?= $review['review_status'] === 'PENDING' ? 'btn-police' : 'btn-outline-secondary' ?>" href="<?= htmlspecialchars(appUrl('/police/review.php?id=' . (int) $review['review_id'])) ?>"><?= $review['review_status'] === 'PENDING' ? 'Review request' : 'View decision' ?></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requireAdminLogin();

$stmt = db()->query(
    'SELECT n.*, e.election_name, p.name AS position_name,
            pr.status AS police_review_status, ps.station_name
     FROM nominations n
     JOIN elections e ON e.id = n.election_id
     JOIN positions p ON p.id = n.position_id
     LEFT JOIN police_reviews pr ON pr.nomination_id = n.id
     LEFT JOIN police_stations ps ON ps.id = pr.police_station_id
     WHERE n.status <> \'DRAFT\'
     ORDER BY n.created_at DESC'
);
$items = $stmt->fetchAll();
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2>Nomination Management</h2>
    <p class="mb-0 text-muted">Monitor nomination checks and the police station's decision for each request.</p>
</div>
<div class="table-responsive">
    <table class="table table-striped table-bordered align-middle">
        <thead>
            <tr>
                <th>ID</th><th>Candidate</th><th>Type</th><th>Election</th><th>Position</th><th>Status</th><th>Police station</th><th>Police review</th><th>Reason</th><th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td>NM-<?= htmlspecialchars($item['id']) ?></td>
                    <td><?= htmlspecialchars($item['candidate_name']) ?></td>
                    <td><?= htmlspecialchars(ucfirst($item['nomination_type'])) ?></td>
                    <td><?= htmlspecialchars($item['election_name']) ?></td>
                    <td><?= htmlspecialchars($item['position_name']) ?></td>
                    <td><?= statusBadge($item['status']) ?></td>
                    <td><?= htmlspecialchars($item['station_name'] ?? 'Not assigned') ?></td>
                    <td><?= !empty($item['police_review_status']) ? statusBadge($item['police_review_status']) : '<span class="text-muted">No request</span>' ?></td>
                    <td><?= htmlspecialchars($item['reason'] ?? '-') ?></td>
                    <td><a href="<?= htmlspecialchars(appUrl('/admin/approve.php?id=' . (int) $item['id']), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-outline-primary">View details</a></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

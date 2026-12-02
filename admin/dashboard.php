<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requireAdminLogin();

$counts = db()->query("SELECT status, COUNT(*) AS c FROM nominations WHERE status <> 'DRAFT' GROUP BY status");
$counter = ['total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
foreach ($counts->fetchAll() as $row) {
    $counter['total'] += (int) $row['c'];
    if (in_array($row['status'], ['SUBMITTED','VERIFYING','UNDER_REVIEW','POLICE_REVIEW','PENDING','WAITING_FOR_PARTY_SELECTION'], true)) {
        $counter['pending'] += (int) $row['c'];
    }
    if (in_array($row['status'], ['APPROVED','PUBLISHED'], true)) {
        $counter['approved'] += (int) $row['c'];
    }
    if ($row['status'] === 'REJECTED') {
        $counter['rejected'] += (int) $row['c'];
    }
}

$recent = db()->query("SELECT n.*, e.election_name, p.name AS position_name FROM nominations n JOIN elections e ON e.id = n.election_id JOIN positions p ON p.id = n.position_id WHERE n.status <> 'DRAFT' ORDER BY n.created_at DESC LIMIT 10");
$rows = $recent->fetchAll();
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <div>
        <h2>Election Administration Dashboard</h2>
        <p class="mb-0 text-muted">Manage election notifications and monitor nomination outcomes.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= htmlspecialchars(appUrl('/admin/serial_numbers.php'), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-primary">Village-wise serial numbers</a>
        <a href="<?= htmlspecialchars(appUrl('/admin/police_stations.php'), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-primary">Configure police stations</a>
        <a href="<?= htmlspecialchars(appUrl('/admin/elections.php'), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-primary">Release an election</a>
    </div>
</div>
<?php displayFlash(); ?>
<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="stat-card"><div class="text-muted small">Total nominations</div><div class="display-6 fw-bold mt-2"><?= $counter['total'] ?></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="text-muted small">Pending</div><div class="display-6 fw-bold mt-2"><?= $counter['pending'] ?></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="text-muted small">Approved</div><div class="display-6 fw-bold mt-2"><?= $counter['approved'] ?></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="text-muted small">Rejected</div><div class="display-6 fw-bold mt-2"><?= $counter['rejected'] ?></div></div></div>
</div>

<h4 class="section-title">Recent nominations</h4>
<div class="table-responsive">
    <table class="table table-striped table-bordered">
        <thead><tr><th>ID</th><th>Candidate</th><th>Election</th><th>Position</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td>NM-<?= htmlspecialchars($row['id']) ?></td>
                    <td><?= htmlspecialchars($row['candidate_name']) ?></td>
                    <td><?= htmlspecialchars($row['election_name']) ?></td>
                    <td><?= htmlspecialchars($row['position_name']) ?></td>
                    <td><?= statusBadge($row['status']) ?></td>
                    <td><a href="<?= htmlspecialchars(appUrl('/admin/approve.php?id=' . (int) $row['id']), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-outline-primary">View details</a></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requireAdminLogin();

$counts = db()->query('SELECT status, COUNT(*) AS c FROM nominations GROUP BY status');
$counter = ['total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
foreach ($counts->fetchAll() as $row) {
    $counter['total'] += (int) $row['c'];
    if (in_array($row['status'], ['SUBMITTED','VERIFYING','UNDER_REVIEW','PENDING','WAITING_FOR_PARTY_SELECTION','SYMBOL_PENDING'], true)) {
        $counter['pending'] += (int) $row['c'];
    }
    if (in_array($row['status'], ['APPROVED','PUBLISHED'], true)) {
        $counter['approved'] += (int) $row['c'];
    }
    if ($row['status'] === 'REJECTED') {
        $counter['rejected'] += (int) $row['c'];
    }
}

$recent = db()->query('SELECT n.*, e.election_name, p.name AS position_name FROM nominations n JOIN elections e ON e.id = n.election_id JOIN positions p ON p.id = n.position_id ORDER BY n.created_at DESC LIMIT 10');
$rows = $recent->fetchAll();
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2>Election Administration Dashboard</h2>
    <p class="mb-0 text-muted">Review nominations, symbols and approvals.</p>
</div>
<?php displayFlash(); ?>
<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="stat-card"><div class="text-muted small">Total nominations</div><div class="display-6 fw-bold mt-2"><?= $counter['total'] ?></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="text-muted small">Pending</div><div class="display-6 fw-bold mt-2"><?= $counter['pending'] ?></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="text-muted small">Approved</div><div class="display-6 fw-bold mt-2"><?= $counter['approved'] ?></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="text-muted small">Rejected</div><div class="display-6 fw-bold mt-2"><?= $counter['rejected'] ?></div></div></div>
</div>

<h4 class="section-title">Recent review queue</h4>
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
                    <td><a href="/admin/approve.php?id=<?= (int) $row['id'] ?>" class="btn btn-sm btn-primary">Review</a></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

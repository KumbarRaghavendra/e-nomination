<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requireAdminLogin();

$stmt = db()->query('SELECT n.*, e.election_name, p.name AS position_name FROM nominations n JOIN elections e ON e.id = n.election_id JOIN positions p ON p.id = n.position_id ORDER BY n.created_at DESC');
$items = $stmt->fetchAll();
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2>Nomination Management</h2>
    <p class="mb-0 text-muted">Review all nomination requests across the system.</p>
</div>
<div class="table-responsive">
    <table class="table table-striped table-bordered align-middle">
        <thead>
            <tr>
                <th>ID</th><th>Candidate</th><th>Type</th><th>Election</th><th>Position</th><th>Status</th><th>Reason</th><th>Action</th>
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
                    <td><?= htmlspecialchars($item['reason'] ?? '-') ?></td>
                    <td><a href="/admin/approve.php?id=<?= (int) $item['id'] ?>" class="btn btn-sm btn-primary">Review</a></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

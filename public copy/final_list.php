<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';

$stmt = db()->query('SELECT n.*, e.election_name, p.name AS position_name FROM nominations n JOIN elections e ON e.id = n.election_id JOIN positions p ON p.id = n.position_id WHERE n.status IN (\'APPROVED\', \'PUBLISHED\') ORDER BY n.created_at DESC');
$items = $stmt->fetchAll();
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2>Final Nomination List</h2>
    <p class="mb-0 text-muted">Approved and published nominations are visible here.</p>
</div>

<div class="table-responsive">
    <table class="table table-striped table-bordered">
        <thead>
            <tr>
                <th>Nomination ID</th>
                <th>Candidate</th>
                <th>Election</th>
                <th>Position</th>
                <th>Type</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $row): ?>
                <tr>
                    <td>NM-<?= htmlspecialchars($row['id']) ?></td>
                    <td><?= htmlspecialchars($row['candidate_name']) ?></td>
                    <td><?= htmlspecialchars($row['election_name']) ?></td>
                    <td><?= htmlspecialchars($row['position_name']) ?></td>
                    <td><?= htmlspecialchars(ucfirst($row['nomination_type'])) ?></td>
                    <td><?= statusBadge($row['status']) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

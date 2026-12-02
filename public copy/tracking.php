<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

$stmt = db()->prepare('SELECT * FROM nominations WHERE user_id = :user_id ORDER BY created_at DESC');
$stmt->execute(['user_id' => currentUser()['id']]);
$items = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2>Nomination Tracking</h2>
    <p class="mb-0 text-muted">Track status and reasons for each submission.</p>
</div>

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
                    <th>Verification</th>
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
                        <td><?= htmlspecialchars($item['verification_summary'] ?? 'Pending') ?></td>
                        <td><?= htmlspecialchars($item['reason'] ?? '-') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requirePartyLogin();
$partyId = currentPartyAdmin()['party_id'];
$stmt = db()->prepare('SELECT n.*, e.election_name, p.name AS position_name FROM nominations n JOIN elections e ON e.id = n.election_id JOIN positions p ON p.id = n.position_id WHERE n.party_id = :party_id ORDER BY n.created_at DESC');
$stmt->execute(['party_id' => $partyId]);
$items = $stmt->fetchAll();
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2>Nomination Requests</h2>
    <p class="mb-0 text-muted">Review all applications through <?= htmlspecialchars(currentPartyAdmin()['party_name']) ?>.</p>
</div>

<div class="table-responsive">
    <table class="table table-striped table-bordered align-middle">
        <thead>
            <tr>
                <th>ID</th><th>Candidate</th><th>Election</th><th>Position</th><th>Status</th><th>Reason</th><th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $item): ?>
                <tr>
                    <td>NM-<?= htmlspecialchars($item['id']) ?></td>
                    <td><?= htmlspecialchars($item['candidate_name']) ?></td>
                    <td><?= htmlspecialchars($item['election_name']) ?></td>
                    <td><?= htmlspecialchars($item['position_name']) ?></td>
                    <td><?= statusBadge($item['status']) ?></td>
                    <td><?= htmlspecialchars($item['reason']) ?></td>
                    <td>
                        <?php if (in_array($item['status'], ['WAITING_FOR_PARTY_SELECTION', 'UNDER_REVIEW'], true)): ?>
                            <a href="/party/selection.php?id=<?= (int) $item['id'] ?>" class="btn btn-sm btn-primary">Review</a>
                        <?php else: ?>
                            <span class="text-muted">Closed</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

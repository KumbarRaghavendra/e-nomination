<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requirePartyLogin();
$partyId = currentPartyAdmin()['party_id'];
$counts = getPartyNominationCounts($partyId);
$recent = db()->prepare('SELECT n.*, e.election_name, p.name AS position_name FROM nominations n JOIN elections e ON e.id = n.election_id JOIN positions p ON p.id = n.position_id WHERE n.party_id = :party_id ORDER BY n.created_at DESC LIMIT 8');
$recent->execute(['party_id' => $partyId]);
$rows = $recent->fetchAll();
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2><?= htmlspecialchars(currentPartyAdmin()['party_name']) ?> Dashboard</h2>
    <p class="mb-0 text-muted">Review pending nominations and manage ticket selection.</p>
</div>
<?php displayFlash(); ?>
<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="stat-card"><div class="text-muted small">Total requests</div><div class="display-6 fw-bold mt-2"><?= $counts['total'] ?></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="text-muted small">Pending</div><div class="display-6 fw-bold mt-2"><?= $counts['pending'] ?></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="text-muted small">Selected</div><div class="display-6 fw-bold mt-2"><?= $counts['selected'] ?></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="text-muted small">Rejected</div><div class="display-6 fw-bold mt-2"><?= $counts['rejected'] ?></div></div></div>
</div>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="section-title mb-0">Recent requests</h4>
    <a href="/party/nominations.php" class="btn btn-primary">Review all</a>
</div>
<div class="table-responsive">
    <table class="table table-striped table-bordered">
        <thead><tr><th>ID</th><th>Candidate</th><th>Election</th><th>Position</th><th>Status</th></tr></thead>
        <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td>NM-<?= htmlspecialchars($row['id']) ?></td>
                    <td><?= htmlspecialchars($row['candidate_name']) ?></td>
                    <td><?= htmlspecialchars($row['election_name']) ?></td>
                    <td><?= htmlspecialchars($row['position_name']) ?></td>
                    <td><?= statusBadge($row['status']) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

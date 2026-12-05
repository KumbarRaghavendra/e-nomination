<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requirePartyLogin();
$partyId = currentPartyAdmin()['party_id'];
$districtId = (int) currentPartyAdmin()['district_id'];
$counts = getPartyNominationCounts($partyId, $districtId);
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2><?= htmlspecialchars(currentPartyAdmin()['party_name']) ?> Dashboard</h2>
    <p class="mb-0 text-muted">District: <?= htmlspecialchars(currentPartyAdmin()['district_name']) ?> — review nominations and manage ticket selection.</p>
</div>
<?php displayFlash(); ?>
<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="stat-card"><div class="text-muted small">Total requests</div><div class="display-6 fw-bold mt-2"><?= $counts['total'] ?></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="text-muted small">Pending</div><div class="display-6 fw-bold mt-2"><?= $counts['pending'] ?></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="text-muted small">Selected</div><div class="display-6 fw-bold mt-2"><?= $counts['selected'] ?></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="text-muted small">Rejected</div><div class="display-6 fw-bold mt-2"><?= $counts['rejected'] ?></div></div></div>
</div>

<div class="card p-4">
    <h4 class="h5">Review nomination requests</h4>
    <p class="text-muted">Browse all requests for your district, or narrow them by mandal and position type.</p>
    <div>
        <a href="<?= htmlspecialchars(appUrl('/party/nominations.php'), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-primary">Browse requests</a>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

$userId = currentUser()['id'];
$stats = getCandidateCounts($userId);

$stmt = db()->prepare('SELECT * FROM nominations WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 5');
$stmt->execute(['user_id' => $userId]);
$latest = $stmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h2>Candidate Dashboard</h2>
        <p class="mb-0 text-muted">Welcome, <?= htmlspecialchars(currentUser()['name']) ?>.</p>
    </div>
    <a href="/public/new_nomination.php" class="btn btn-primary">New Nomination</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="text-muted small">Total applications</div>
            <div class="display-6 fw-bold mt-2"><?= $stats['total'] ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="text-muted small">Approved</div>
            <div class="display-6 fw-bold mt-2"><?= $stats['approved'] ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card">
            <div class="text-muted small">Current actions</div>
            <div class="display-6 fw-bold mt-2">
                <?php
                $active = db()->prepare('SELECT COUNT(*) FROM nominations WHERE user_id = :user_id AND status NOT IN (\'APPROVED\', \'REJECTED\', \'NOT_SELECTED\', \'PUBLISHED\')');
                $active->execute(['user_id' => $userId]);
                echo (int) $active->fetchColumn();
                ?>
            </div>
        </div>
    </div>
</div>

<h4 class="section-title">Recent nominations</h4>
<?php if (empty($latest)): ?>
    <div class="alert alert-info">No nominations yet. Start your first application.</div>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-striped align-middle">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Election</th>
                    <th>Position</th>
                    <th>Status</th>
                    <th>Reason</th>
                    <th>Created</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($latest as $item): ?>
                    <tr>
                        <td>NM-<?= htmlspecialchars($item['id']) ?></td>
                        <td><?= htmlspecialchars($item['election_name'] ?? '') ?></td>
                        <td><?= htmlspecialchars($item['position_name'] ?? '') ?></td>
                        <td><?= statusBadge($item['status']) ?></td>
                        <td><?= htmlspecialchars($item['reason'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($item['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

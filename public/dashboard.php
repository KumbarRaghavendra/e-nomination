<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

$userId = currentUser()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_caste_category') {
    try {
        verifyCsrf();
        $casteCategory = trim($_POST['caste_category'] ?? '');
        if (!in_array($casteCategory, ['General', 'SC', 'ST', 'OBC'], true)) {
            throw new RuntimeException('Please select a valid caste category.');
        }

        $updateCategory = db()->prepare(
            "UPDATE users
             SET caste_category = :caste_category
             WHERE id = :user_id
               AND (caste_category IS NULL OR caste_category = '')"
        );
        $updateCategory->execute([
            'caste_category' => $casteCategory,
            'user_id' => $userId,
        ]);
        if ($updateCategory->rowCount() !== 1) {
            throw new RuntimeException('Your caste category is already set and cannot be changed.');
        }
        setFlash('Caste category saved to your profile.', 'success');
        redirect('/public/dashboard.php');
    } catch (PDOException $e) {
        error_log('Candidate caste category update failed: ' . $e->getMessage());
        setFlash('Your caste category could not be saved. Please try again.', 'danger');
    } catch (RuntimeException $e) {
        setFlash($e->getMessage(), 'danger');
    }
}

$profile = db()->prepare('SELECT caste_category FROM users WHERE id = :user_id');
$profile->execute(['user_id' => $userId]);
$casteCategory = $profile->fetchColumn();
$stats = getCandidateCounts($userId);
$electionNotifications = fetchElectionNotifications((int) $userId);

$stmt = db()->prepare(
    'SELECT n.*, e.election_name, pos.name AS position_name,
            COALESCE(NULLIF(assigned_symbol.symbol_name, \'\'), NULLIF(party.symbol_name, \'\')) AS assigned_symbol_name
     FROM nominations n
     JOIN elections e ON e.id = n.election_id
     JOIN positions pos ON pos.id = n.position_id
     LEFT JOIN parties party ON party.id = n.party_id
     LEFT JOIN independent_symbols assigned_symbol ON assigned_symbol.id = (
         SELECT a.symbol_id
         FROM assigned_symbols a
         WHERE a.nomination_id = n.id
         ORDER BY a.id ASC
         LIMIT 1
     )
     WHERE n.user_id = :user_id
       AND n.status <> \'DRAFT\'
     ORDER BY n.created_at DESC
     LIMIT 5'
);
$stmt->execute(['user_id' => $userId]);
$latest = $stmt->fetchAll();
$draftQuery = db()->prepare(
    "SELECT n.id, n.candidate_name, n.updated_at, e.election_name, pos.name AS position_name
     FROM nominations n
     LEFT JOIN elections e ON e.id = n.election_id
     LEFT JOIN positions pos ON pos.id = n.position_id
     WHERE n.user_id = :user_id AND n.status = 'DRAFT'
     ORDER BY n.updated_at DESC"
);
$draftQuery->execute(['user_id' => $userId]);
$drafts = $draftQuery->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">
    <div>
        <h2>Candidate Dashboard</h2>
        <p class="mb-0 text-muted">Welcome, <?= htmlspecialchars(currentUser()['name']) ?>.</p>
    </div>
    <a href="<?= htmlspecialchars(appUrl('/public/new_nomination.php'), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-primary">New Nomination</a>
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
                $active = db()->prepare('SELECT COUNT(*) FROM nominations WHERE user_id = :user_id AND status NOT IN (\'DRAFT\', \'APPROVED\', \'REJECTED\', \'NOT_SELECTED\', \'PUBLISHED\', \'WITHDRAWN\')');
                $active->execute(['user_id' => $userId]);
                echo (int) $active->fetchColumn();
                ?>
            </div>
        </div>
    </div>
</div>

<?php displayFlash(); ?>
<div class="card p-3 mb-4">
    <h4 class="h6 mb-2">Caste category</h4>
    <?php if ($casteCategory === false || $casteCategory === null || $casteCategory === ''): ?>
        <p class="text-muted mb-3">Set your caste category in your profile before submitting a nomination.</p>
    <?php else: ?>
        <p class="text-muted mb-3">Your saved category is <?= htmlspecialchars($casteCategory) ?>. It cannot be changed, and the category entered on a nomination must match.</p>
    <?php endif; ?>
    <?php if ($casteCategory === false || $casteCategory === null || $casteCategory === ''): ?>
        <form method="post" class="row g-2 align-items-end">
            <?= csrfField(); ?>
            <input type="hidden" name="action" value="update_caste_category">
            <div class="col-md-4">
                <label for="profile_caste_category" class="form-label">Caste category</label>
                <select id="profile_caste_category" name="caste_category" class="form-select" required>
                    <option value="">Select category</option>
                    <?php foreach (['General', 'SC', 'ST', 'OBC'] as $category): ?>
                        <option value="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($category) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-outline-primary">Save category</button>
            </div>
        </form>
    <?php endif; ?>
</div>

<h4 class="section-title">Election notifications</h4>
<?php if (!$electionNotifications): ?>
    <div class="alert alert-info">There are no new election notifications at this time.</div>
<?php else: ?>
    <div class="row g-3 mb-4">
        <?php foreach ($electionNotifications as $notification): ?>
            <div class="col-12">
                <div class="card p-3">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                        <h5 class="mb-1"><?= htmlspecialchars($notification['election_name']) ?> (<?= (int) $notification['election_year'] ?>)</h5>
                        <span class="badge <?= (int) $notification['deadline_passed'] === 1 ? 'bg-secondary' : 'bg-success' ?>"><?= (int) $notification['deadline_passed'] === 1 ? 'Nominations closed' : 'Nominations open' ?></span>
                    </div>
                    <?php if ($notification['notification_message'] !== ''): ?>
                        <p class="mb-2"><?= nl2br(htmlspecialchars($notification['notification_message'])) ?></p>
                    <?php endif; ?>
                    <div class="small text-muted">
                        Election position: <?= htmlspecialchars($notification['election_position_name']) ?><br>
                        Target areas: <?= htmlspecialchars($notification['notification_areas'] ?: 'All areas') ?><br>
                        Position reservations: <?= htmlspecialchars($notification['reservation_summary'] ?: 'None') ?><br>
                        Default nomination deadline: <?= htmlspecialchars($notification['nomination_deadline'] ?? 'Not specified') ?><br>
                        Area-specific deadlines may apply.
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<h4 class="section-title">Recent nominations</h4>
<?php if ($drafts): ?>
    <div class="card p-3 mb-4">
        <h5 class="h6">Saved drafts</h5>
        <div class="table-responsive">
            <table class="table table-striped align-middle mb-0">
                <thead>
                    <tr><th>Candidate</th><th>Election</th><th>Position</th><th>Last saved</th><th></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($drafts as $draftItem): ?>
                        <tr>
                            <td><?= htmlspecialchars($draftItem['candidate_name'] ?: 'Untitled draft') ?></td>
                            <td><?= htmlspecialchars($draftItem['election_name'] ?? 'Not selected') ?></td>
                            <td><?= htmlspecialchars($draftItem['position_name'] ?? 'Not selected') ?></td>
                            <td><?= htmlspecialchars($draftItem['updated_at']) ?></td>
                            <td><a class="btn btn-sm btn-outline-primary" href="<?= htmlspecialchars(appUrl('/public/new_nomination.php?draft_id=' . (int) $draftItem['id']), ENT_QUOTES, 'UTF-8') ?>">Continue draft</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
<?php if (empty($latest)): ?>
    <?php if (!$drafts): ?><div class="alert alert-info">No nominations yet. Start your first application.</div><?php endif; ?>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-striped align-middle">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Election</th>
                    <th>Position</th>
                    <th>Status</th>
                    <th>Symbol</th>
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
                        <td><?= htmlspecialchars($item['assigned_symbol_name'] ?? 'Not allocated') ?></td>
                        <td><?= htmlspecialchars($item['reason'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($item['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

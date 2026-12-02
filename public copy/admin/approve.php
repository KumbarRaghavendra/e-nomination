<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requireAdminLogin();

$id = (int) ($_GET['id'] ?? 0);
$nomination = fetchNominationById($id);
if (!$nomination) {
    setFlash('Nomination not found.', 'danger');
    redirect('/admin/nominations.php');
}

$symbols = fetchActiveSymbols();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $action = $_POST['action'] ?? '';
        $symbolId = isset($_POST['symbol_id']) ? (int) $_POST['symbol_id'] : 0;
        $reason = trim($_POST['reason'] ?? '');
        if (!in_array($action, ['approve', 'reject'], true)) {
            throw new RuntimeException('Invalid approval action.');
        }

        $previousStatus = $nomination['status'];
        if ($action === 'approve') {
            $status = 'PUBLISHED';
            $reasonText = 'Approved by the election administrator.';
            if ($nomination['nomination_type'] === 'independent') {
                if ($symbolId <= 0) {
                    throw new RuntimeException('Please select an available symbol before approval.');
                }
                $newSymbol = db()->prepare('INSERT INTO assigned_symbols (nomination_id, symbol_id, assigned_at) VALUES (:nomination_id, :symbol_id, NOW())');
                $newSymbol->execute(['nomination_id' => $id, 'symbol_id' => $symbolId]);
            }
            db()->prepare('UPDATE nominations SET status = :status, reason = :reason, updated_at = NOW() WHERE id = :id')->execute([
                'status' => $status,
                'reason' => $reasonText,
                'id' => $id,
            ]);
            addStatusHistory($id, $previousStatus, $status, currentAdmin()['username'], $reasonText);
            setFlash('Nomination approved and published.', 'success');
        } else {
            db()->prepare('UPDATE nominations SET status = :status, reason = :reason, updated_at = NOW() WHERE id = :id')->execute([
                'status' => 'REJECTED',
                'reason' => $reason !== '' ? $reason : 'Rejected by the election administrator.',
                'id' => $id,
            ]);
            addStatusHistory($id, $previousStatus, 'REJECTED', currentAdmin()['username'], $reason !== '' ? $reason : 'Rejected by the election administrator.');
            setFlash('Nomination rejected.', 'success');
        }
        redirect('/admin/nominations.php');
    } catch (RuntimeException $e) {
        setFlash($e->getMessage(), 'danger');
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2>Nomination Review</h2>
    <p class="mb-0 text-muted">Review application and confirm final approval.</p>
</div>
<?php displayFlash(); ?>
<div class="card p-4">
    <div class="row">
        <div class="col-md-6">
            <p><strong>Candidate:</strong> <?= htmlspecialchars($nomination['candidate_name']) ?></p>
            <p><strong>Nomination type:</strong> <?= htmlspecialchars($nomination['nomination_type']) ?></p>
            <p><strong>Election:</strong> <?= htmlspecialchars($nomination['election_name']) ?></p>
            <p><strong>Status:</strong> <?= statusBadge($nomination['status']) ?></p>
        </div>
        <div class="col-md-6">
            <p><strong>Party:</strong> <?= htmlspecialchars($nomination['party_name'] ?? 'Independent') ?></p>
            <p><strong>Verification:</strong> <?= htmlspecialchars($nomination['verification_summary']) ?></p>
            <p><strong>Reason:</strong> <?= htmlspecialchars($nomination['reason'] ?? '-') ?></p>
        </div>
    </div>
    <form method="post" class="mt-4">
        <?= csrfField(); ?>
        <?php if ($nomination['nomination_type'] === 'independent'): ?>
            <div class="mb-3">
                <label class="form-label">Available symbol</label>
                <select name="symbol_id" class="form-select">
                    <option value="">Select symbol</option>
                    <?php foreach ($symbols as $symbol): ?>
                        <option value="<?= (int) $symbol['id'] ?>"><?= htmlspecialchars($symbol['symbol_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="mb-3">
            <label class="form-label">Reason / notes</label>
            <textarea name="reason" class="form-control" rows="3"></textarea>
        </div>
        <div class="d-flex gap-2">
            <button type="submit" name="action" value="approve" class="btn btn-success">Approve</button>
            <button type="submit" name="action" value="reject" class="btn btn-danger">Reject</button>
        </div>
    </form>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

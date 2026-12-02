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
if ($nomination['status'] === 'DRAFT') {
    setFlash('Draft nominations are not available for review.', 'info');
    redirect('/admin/nominations.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    setFlash('Police verification decisions are made by the assigned police station.', 'info');
    redirect('/admin/nominations.php');
}

$assignedSymbolQuery = db()->prepare(
    'SELECT s.symbol_name
     FROM assigned_symbols a
     JOIN independent_symbols s ON s.id = a.symbol_id
     WHERE a.nomination_id = :nomination_id
     LIMIT 1'
);
$assignedSymbolQuery->execute(['nomination_id' => $id]);
$assignedSymbol = $assignedSymbolQuery->fetchColumn();
$documents = fetchNominationDocuments($id);

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2>Nomination Details</h2>
    <p class="mb-0 text-muted">Police verification is reviewed by the assigned station; party-ticket decisions remain with party administrators.</p>
</div>
<?php displayFlash(); ?>
<div class="card p-4">
    <div class="row">
        <div class="col-md-6">
            <p><strong>Candidate:</strong> <?= htmlspecialchars($nomination['candidate_name']) ?></p>
            <p><strong>Nomination type:</strong> <?= htmlspecialchars($nomination['nomination_type']) ?></p>
            <p><strong>Election:</strong> <?= htmlspecialchars($nomination['election_name']) ?></p>
            <p><strong>Position:</strong> <?= htmlspecialchars($nomination['position_name']) ?></p>
            <p><strong>Status:</strong> <?= statusBadge($nomination['status']) ?></p>
        </div>
        <div class="col-md-6">
            <p><strong>Party:</strong> <?= htmlspecialchars($nomination['party_name'] ?? 'Independent') ?></p>
            <p><strong>Assigned symbol:</strong> <?= htmlspecialchars($assignedSymbol ?: 'Not applicable') ?></p>
            <p><strong>Verification:</strong> <?= htmlspecialchars($nomination['verification_summary']) ?></p>
            <p><strong>Reason:</strong> <?= htmlspecialchars($nomination['reason'] ?? '-') ?></p>
        </div>
    </div>
    <hr>
    <h3 class="h6">Supporting documents</h3>
    <?php if ($documents): ?>
        <ul class="list-group">
            <?php foreach ($documents as $document): ?>
                <li class="list-group-item d-flex justify-content-between align-items-center gap-3">
                    <span><?= htmlspecialchars(nominationDocumentLabel($document['document_type'])) ?> <small class="text-muted">(<?= htmlspecialchars(formatFileSize((int) $document['file_size'])) ?>)</small></span>
                    <a href="<?= htmlspecialchars(appUrl('/public/document.php?id=' . (int) $document['id'] . '&inline=1'), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener">View</a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p class="text-muted">No supporting documents were uploaded.</p>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

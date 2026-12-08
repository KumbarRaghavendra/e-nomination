<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';

$stmt = db()->query('SELECT n.*, e.election_name, p.name AS position_name, mc.name AS constituency_name
    FROM nominations n
    JOIN elections e ON e.id = n.election_id
    JOIN positions p ON p.id = n.position_id
    LEFT JOIN mptc_constituencies mc ON mc.id = n.constituency_id AND p.code = \'MPTC\'
    WHERE n.serial_number IS NOT NULL AND n.status IN (\'APPROVED\', \'PUBLISHED\')
    ORDER BY e.election_name ASC, n.native_village ASC, p.name ASC, mc.name ASC, n.serial_number ASC');
$items = $stmt->fetchAll();
require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2>Final Nomination List</h2>
    <p class="mb-0 text-muted">Nominations with released serial numbers are listed by village, position, and MPTC constituency.</p>
</div>

<div class="table-responsive">
    <table class="table table-striped table-bordered">
        <thead>
            <tr>
                <th>Village</th>
                <th>Serial number</th>
                <th>Nomination ID</th>
                <th>Candidate</th>
                <th>Election</th>
                <th>Position</th>
                <th>MPTC constituency</th>
                <th>Type</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $row): ?>
                <tr>
                    <td><?= htmlspecialchars($row['native_village']) ?></td>
                    <td><?= (int) $row['serial_number'] ?></td>
                    <td>NM-<?= htmlspecialchars($row['id']) ?></td>
                    <td><?= htmlspecialchars($row['candidate_name']) ?></td>
                    <td><?= htmlspecialchars($row['election_name']) ?></td>
                    <td><?= htmlspecialchars($row['position_name']) ?></td>
                    <td><?= $row['constituency_name'] ? htmlspecialchars($row['constituency_name']) : '&mdash;' ?></td>
                    <td><?= htmlspecialchars(ucfirst($row['nomination_type'])) ?></td>
                    <td><?= statusBadge($row['status']) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

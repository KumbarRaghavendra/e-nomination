<?php
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        require __DIR__ . '/../config/database.php';
        $pdo = $GLOBALS['pdo'] ?? null;
        if (!$pdo instanceof PDO) {
            throw new RuntimeException('Database connection is not available.');
        }
    }
    return $pdo;
}

function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

function currentPartyAdmin(): ?array
{
    return $_SESSION['party_admin'] ?? null;
}

function currentAdmin(): ?array
{
    return $_SESSION['admin'] ?? null;
}

function requireLogin(): void
{
    if (!currentUser()) {
        redirect('/public/login.php');
    }
}

function requirePartyLogin(): void
{
    if (!currentPartyAdmin()) {
        redirect('/party/login.php');
    }
}

function requireAdminLogin(): void
{
    if (!currentAdmin()) {
        redirect('/admin/login.php');
    }
}

function isGrantedByParty(int $nominationId, int $partyId): bool
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM nominations WHERE id = :id AND party_id = :party_id LIMIT 1');
    $stmt->execute(['id' => $nominationId, 'party_id' => $partyId]);
    return (int) $stmt->fetchColumn() === 1;
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function setFlash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function displayFlash(): void
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        $class = 'alert-' . ($flash['type'] ?? 'info');
        echo '<div class="alert ' . htmlspecialchars($class) . ' mt-3">' . htmlspecialchars($flash['message']) . '</div>';
        unset($_SESSION['flash']);
    }
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrfToken()) . '">';
}

function verifyCsrf(): void
{
    if (!isset($_POST['csrf']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf'])) {
        throw new RuntimeException('Invalid CSRF token.');
    }
}

function formatStatus(string $status): string
{
    $map = [
        'DRAFT' => 'Draft',
        'SUBMITTED' => 'Submitted',
        'VERIFYING' => 'Verifying',
        'UNDER_REVIEW' => 'Under Review',
        'PENDING' => 'Pending',
        'VERIFICATION_FAILED' => 'Verification Failed',
        'WAITING_FOR_PARTY_SELECTION' => 'Waiting for Party Selection',
        'PARTY_SELECTED' => 'Party Selected',
        'NOT_SELECTED' => 'Not Selected',
        'SYMBOL_PENDING' => 'Symbol Pending',
        'APPROVED' => 'Approved',
        'REJECTED' => 'Rejected',
        'PUBLISHED' => 'Published',
    ];
    return $map[$status] ?? ucfirst(strtolower(str_replace('_', ' ', $status)));
}

function statusBadge(string $status): string
{
    $classes = [
        'SUBMITTED' => 'bg-secondary',
        'VERIFYING' => 'bg-info',
        'UNDER_REVIEW' => 'bg-warning text-dark',
        'PENDING' => 'bg-secondary',
        'VERIFICATION_FAILED' => 'bg-danger',
        'WAITING_FOR_PARTY_SELECTION' => 'bg-primary',
        'PARTY_SELECTED' => 'bg-success',
        'NOT_SELECTED' => 'bg-dark',
        'SYMBOL_PENDING' => 'bg-warning text-dark',
        'APPROVED' => 'bg-success',
        'REJECTED' => 'bg-danger',
        'PUBLISHED' => 'bg-success',
    ];
    return '<span class="badge ' . ($classes[$status] ?? 'bg-light text-dark') . '">' . htmlspecialchars(formatStatus($status)) . '</span>';
}

function fetchElections(): array
{
    return db()->query('SELECT * FROM elections ORDER BY election_name ASC')->fetchAll();
}

function fetchDistricts(): array
{
    return db()->query('SELECT * FROM districts ORDER BY district_name ASC')->fetchAll();
}

function fetchMandals(): array
{
    return db()->query('SELECT * FROM mandals ORDER BY mandal_name ASC')->fetchAll();
}

function fetchPositions(): array
{
    return db()->query('SELECT * FROM positions ORDER BY id ASC')->fetchAll();
}

function fetchParties(): array
{
    return db()->query('SELECT * FROM parties WHERE is_active = 1 ORDER BY party_name ASC')->fetchAll();
}

function fetchActiveSymbols(): array
{
    return db()->query('SELECT * FROM independent_symbols WHERE active = 1 ORDER BY symbol_name ASC')->fetchAll();
}

function fetchNominationById(int $id): ?array
{
    $stmt = db()->prepare('SELECT n.*, e.election_name, p.party_name, pos.name AS position_name FROM nominations n LEFT JOIN elections e ON e.id = n.election_id LEFT JOIN parties p ON p.id = n.party_id LEFT JOIN positions pos ON pos.id = n.position_id WHERE n.id = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function addStatusHistory(int $nominationId, string $previousStatus, string $newStatus, string $updatedBy, string $reason = ''): void
{
    $stmt = db()->prepare('INSERT INTO nomination_status_history (nomination_id, previous_status, new_status, updated_by, reason, created_at) VALUES (:nomination_id, :previous_status, :new_status, :updated_by, :reason, NOW())');
    $stmt->execute([
        'nomination_id' => $nominationId,
        'previous_status' => $previousStatus,
        'new_status' => $newStatus,
        'updated_by' => $updatedBy,
        'reason' => $reason,
    ]);
}

function getVerificationStatusLabel(string $status): string
{
    $map = [
        'MATCHED' => 'Matched',
        'MISMATCHED' => 'Mismatched',
        'RECORD NOT FOUND' => 'Record not found',
        'NO PENDING DUES' => 'No pending dues',
        'PENDING DUES' => 'Pending dues',
        'NO RECORD FOUND' => 'No record found',
        'RECORD FOUND' => 'Record found',
        'VERIFICATION UNAVAILABLE' => 'Verification unavailable',
    ];
    return $map[$status] ?? $status;
}

function runVerification(int $nominationId): void
{
    $nomination = fetchNominationById($nominationId);
    if (!$nomination) {
        return;
    }

    $aadhaarStmt = db()->prepare('SELECT * FROM dummy_aadhaar_records WHERE aadhaar_ref = :aadhaar_ref LIMIT 1');
    $aadhaarStmt->execute(['aadhaar_ref' => $nomination['aadhaar_ref']]);
    $aadhaar = $aadhaarStmt->fetch();

    $nativeStatus = 'RECORD NOT FOUND';
    if ($aadhaar) {
        $isMatch = strtolower(trim($aadhaar['candidate_name'])) === strtolower(trim($nomination['candidate_name']))
            && strtolower(trim($aadhaar['village'])) === strtolower(trim($nomination['native_village']));
        $nativeStatus = $isMatch ? 'MATCHED' : 'MISMATCHED';
    }

    $duesStmt = db()->prepare('SELECT * FROM panchayat_dues WHERE aadhaar_ref = :aadhaar_ref LIMIT 1');
    $duesStmt->execute(['aadhaar_ref' => $nomination['aadhaar_ref']]);
    $dues = $duesStmt->fetch();
    $panchayatStatus = 'RECORD NOT FOUND';
    if ($dues) {
        $panchayatStatus = ((float) $dues['pending_due_amount'] > 0 || strtolower($dues['dues_status']) !== 'cleared') ? 'PENDING DUES' : 'NO PENDING DUES';
    }

    $policeStmt = db()->prepare('SELECT * FROM police_records WHERE aadhaar_ref = :aadhaar_ref LIMIT 1');
    $policeStmt->execute(['aadhaar_ref' => $nomination['aadhaar_ref']]);
    $police = $policeStmt->fetch();
    $policeStatus = 'NO RECORD FOUND';
    if ($police) {
        $status = strtolower($police['complaint_status']);
        if ($status === 'under review') {
            $policeStatus = 'VERIFICATION UNAVAILABLE';
        } elseif ($status === 'resolved' || $status === 'no complaint') {
            $policeStatus = 'NO RECORD FOUND';
        } else {
            $policeStatus = 'RECORD FOUND';
        }
    }

    $eligible = $nativeStatus === 'MATCHED' && $panchayatStatus === 'NO PENDING DUES' && $policeStatus === 'NO RECORD FOUND';
    $nextStatus = $nomination['nomination_type'] === 'party' ? 'WAITING_FOR_PARTY_SELECTION' : 'SYMBOL_PENDING';
    $reason = 'All configured checks passed.';
    if (!$eligible) {
        $nextStatus = 'UNDER_REVIEW';
        $reason = 'One or more checks require review or administrator action.';
    }

    $stmt = db()->prepare('INSERT INTO verification_results (nomination_id, native_status, panchayat_status, police_status, created_at) VALUES (:nomination_id, :native_status, :panchayat_status, :police_status, NOW())');
    $stmt->execute([
        'nomination_id' => $nominationId,
        'native_status' => $nativeStatus,
        'panchayat_status' => $panchayatStatus,
        'police_status' => $policeStatus,
    ]);

    db()->prepare('UPDATE nominations SET status = :status, verification_summary = :summary, reason = :reason, updated_at = NOW() WHERE id = :id')->execute([
        'status' => $nextStatus,
        'summary' => 'Native: ' . $nativeStatus . '; Panchayat: ' . $panchayatStatus . '; Police: ' . $policeStatus,
        'reason' => $reason,
        'id' => $nominationId,
    ]);

    addStatusHistory($nominationId, 'SUBMITTED', $nextStatus, 'system', $reason);
}

function getPartyNominationCounts(int $partyId): array
{
    $counts = ['total' => 0, 'pending' => 0, 'selected' => 0, 'rejected' => 0];
    $stmt = db()->prepare('SELECT status, COUNT(*) AS c FROM nominations WHERE party_id = :party_id GROUP BY status');
    $stmt->execute(['party_id' => $partyId]);
    foreach ($stmt->fetchAll() as $row) {
        $counts['total'] += (int) $row['c'];
        if (in_array($row['status'], ['WAITING_FOR_PARTY_SELECTION', 'SUBMITTED', 'VERIFYING', 'UNDER_REVIEW', 'PENDING'], true)) {
            $counts['pending'] += (int) $row['c'];
        }
        if ($row['status'] === 'PARTY_SELECTED') {
            $counts['selected'] += (int) $row['c'];
        }
        if ($row['status'] === 'NOT_SELECTED' || $row['status'] === 'REJECTED') {
            $counts['rejected'] += (int) $row['c'];
        }
    }
    return $counts;
}

function getCandidateCounts(int $userId): array
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM nominations WHERE user_id = :user_id');
    $stmt->execute(['user_id' => $userId]);
    $total = (int) $stmt->fetchColumn();

    $approvedStmt = db()->prepare('SELECT COUNT(*) FROM nominations WHERE user_id = :user_id AND status = :status');
    $approvedStmt->execute(['user_id' => $userId, 'status' => 'APPROVED']);
    $approved = (int) $approvedStmt->fetchColumn();

    return ['total' => $total, 'approved' => $approved];
}

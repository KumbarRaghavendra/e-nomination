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

function currentPoliceOfficer(): ?array
{
    return $_SESSION['police_officer'] ?? null;
}

function appBasePath(): string
{
    $scriptDirectory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $basePath = preg_replace('~/(public|party|admin|api|police)$~', '', $scriptDirectory);
    $basePath = rtrim((string) $basePath, '/');
    return $basePath === '' ? '' : $basePath;
}

function appUrl(string $path): string
{
    return appBasePath() . '/' . ltrim($path, '/');
}

function requireLogin(): void
{
    if (!currentUser()) {
        redirect('/public/login.php');
    }
}

function requirePartyLogin(): void
{
    $admin = currentPartyAdmin();
    if (!$admin) {
        redirect('/party/login.php');
    }
    $stmt = db()->prepare(
        'SELECT COUNT(*)
         FROM party_admins pa
         JOIN parties p ON p.id = pa.party_id
         WHERE pa.id = :id
           AND pa.party_id = :party_id
           AND pa.district_id = :district_id
           AND pa.is_active = 1
           AND p.is_active = 1'
    );
    $stmt->execute([
        'id' => (int) $admin['id'],
        'party_id' => (int) $admin['party_id'],
        'district_id' => (int) $admin['district_id'],
    ]);
    if ((int) $stmt->fetchColumn() !== 1) {
        unset($_SESSION['party_admin']);
        setFlash('This district party administrator account is inactive.', 'danger');
        redirect('/party/login.php');
    }
}

function requireAdminLogin(): void
{
    if (!currentAdmin()) {
        redirect('/admin/login.php');
    }
}

function requirePoliceLogin(): void
{
    $officer = currentPoliceOfficer();
    if (!$officer) {
        redirect('/police/login.php');
    }
    $stmt = db()->prepare('SELECT id FROM police_stations WHERE id = :id AND is_active = 1 LIMIT 1');
    $stmt->execute(['id' => $officer['station_id']]);
    if (!$stmt->fetchColumn()) {
        unset($_SESSION['police_officer']);
        setFlash('This police station account is inactive.', 'danger');
        redirect('/police/login.php');
    }
}

function isGrantedByParty(int $nominationId, int $partyId, int $districtId): bool
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM nominations WHERE id = :id AND party_id = :party_id AND district_id = :district_id LIMIT 1');
    $stmt->execute(['id' => $nominationId, 'party_id' => $partyId, 'district_id' => $districtId]);
    return (int) $stmt->fetchColumn() === 1;
}

function redirect(string $path): void
{
    header('Location: ' . appUrl($path));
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
        'POLICE_REVIEW' => 'Awaiting Police Review',
        'PENDING' => 'Pending',
        'VERIFICATION_FAILED' => 'Verification Failed',
        'WAITING_FOR_PARTY_SELECTION' => 'Waiting for Party Selection',
        'WAITING_FOR_B_FORM' => 'Waiting for B-Form Confirmation',
        'PARTY_SELECTED' => 'Party Selected',
        'NOT_SELECTED' => 'Not Selected',
        'SYMBOL_PENDING' => 'Symbol Pending',
        'APPROVED' => 'Approved',
        'REJECTED' => 'Rejected',
        'PUBLISHED' => 'Published',
        'WITHDRAWN' => 'Withdrawn',
    ];
    return $map[$status] ?? ucfirst(strtolower(str_replace('_', ' ', $status)));
}

function statusBadge(string $status): string
{
    $classes = [
        'SUBMITTED' => 'bg-secondary',
        'VERIFYING' => 'bg-info',
        'UNDER_REVIEW' => 'bg-warning text-dark',
        'POLICE_REVIEW' => 'bg-warning text-dark',
        'PENDING' => 'bg-secondary',
        'VERIFICATION_FAILED' => 'bg-danger',
        'WAITING_FOR_PARTY_SELECTION' => 'bg-primary',
        'WAITING_FOR_B_FORM' => 'bg-primary',
        'PARTY_SELECTED' => 'bg-success',
        'NOT_SELECTED' => 'bg-dark',
        'WITHDRAWN' => 'bg-dark',
        'SYMBOL_PENDING' => 'bg-warning text-dark',
        'APPROVED' => 'bg-success',
        'REJECTED' => 'bg-danger',
        'PUBLISHED' => 'bg-success',
    ];
    return '<span class="badge ' . ($classes[$status] ?? 'bg-light text-dark') . '">' . htmlspecialchars(formatStatus($status)) . '</span>';
}

function deactivateExpiredElections(): int
{
    return db()->exec(
        "UPDATE elections
         SET status = 'INACTIVE'
         WHERE status = 'ACTIVE'
           AND nomination_deadline IS NOT NULL
           AND nomination_deadline <= NOW()
           AND NOT EXISTS (
               SELECT 1
               FROM election_area_deadlines area_deadline
               WHERE area_deadline.election_id = elections.id
                 AND area_deadline.nomination_deadline > NOW()
           )"
    );
}

function fetchElectionDeadlineForArea(int $electionId, int $positionId, int $areaId, string $deadlineType): ?string
{
    if (!in_array($deadlineType, ['nomination', 'withdrawal'], true)) {
        throw new RuntimeException('Invalid election deadline type.');
    }

    $column = $deadlineType . '_deadline';
    $stmt = db()->prepare(
        'SELECT COALESCE(area_deadline.' . $column . ', e.' . $column . ')
         FROM elections e
         LEFT JOIN election_area_deadlines area_deadline
           ON area_deadline.election_id = e.id
          AND area_deadline.position_id = :position_id
          AND area_deadline.area_id = :area_id
         WHERE e.id = :election_id
         LIMIT 1'
    );
    $stmt->execute([
        'position_id' => $positionId,
        'area_id' => $areaId,
        'election_id' => $electionId,
    ]);
    $deadline = $stmt->fetchColumn();
    return $deadline === false || $deadline === null ? null : (string) $deadline;
}

function isElectionDeadlineOpen(?string $deadline): bool
{
    if ($deadline === null) {
        return true;
    }
    $stmt = db()->prepare('SELECT CAST(:deadline AS DATETIME) > NOW()');
    $stmt->execute(['deadline' => $deadline]);
    return (bool) $stmt->fetchColumn();
}

function isAnyElectionNominationDeadlineOpen(int $electionId): bool
{
    $stmt = db()->prepare(
        'SELECT CASE
             WHEN e.nomination_deadline IS NULL OR e.nomination_deadline > NOW()
               OR EXISTS (
                   SELECT 1
                   FROM election_area_deadlines area_deadline
                   WHERE area_deadline.election_id = e.id
                     AND area_deadline.nomination_deadline > NOW()
               )
             THEN 1 ELSE 0
         END
         FROM elections e
         WHERE e.id = :election_id'
    );
    $stmt->execute(['election_id' => $electionId]);
    return (bool) $stmt->fetchColumn();
}

function electionReservationOptions(): array
{
    return [
        'GENERAL' => 'General',
        'SC' => 'SC',
        'ST' => 'ST',
        'OBC' => 'OBC',
        'GENERAL_WOMEN' => 'General Women',
        'SC_WOMEN' => 'SC Women',
        'ST_WOMEN' => 'ST Women',
        'OBC_WOMEN' => 'OBC Women',
    ];
}

function electionReservationLabel(string $category): string
{
    $options = electionReservationOptions();
    return $options[$category] ?? $category;
}

function fetchElectionReservation(int $electionId, int $positionId): ?string
{
    $stmt = db()->prepare(
        'SELECT reservation_category
         FROM election_reservations
         WHERE election_id = :election_id AND position_id = :position_id'
    );
    $stmt->execute(['election_id' => $electionId, 'position_id' => $positionId]);
    $category = $stmt->fetchColumn();
    return $category === false ? null : (string) $category;
}

function fetchElectionAreaReservation(int $electionId, int $positionId, string $areaType, int $areaId): ?string
{
    $stmt = db()->prepare(
        'SELECT reservation_category
         FROM election_area_reservations
         WHERE election_id = :election_id
           AND position_id = :position_id
           AND area_type = :area_type
           AND area_id = :area_id'
    );
    $stmt->execute([
        'election_id' => $electionId,
        'position_id' => $positionId,
        'area_type' => $areaType,
        'area_id' => $areaId,
    ]);
    $category = $stmt->fetchColumn();
    return $category === false ? null : (string) $category;
}

function isCandidateEligibleForElectionReservation(?string $reservation, string $casteCategory, string $gender): bool
{
    if ($reservation === null) {
        return true;
    }

    $womenOnly = substr($reservation, -6) === '_WOMEN';
    $baseCategory = $womenOnly ? substr($reservation, 0, -6) : $reservation;
    $casteCategories = [
        'SC' => 'SC',
        'ST' => 'ST',
        'OBC' => 'OBC',
    ];
    if ($baseCategory !== 'GENERAL'
        && (!isset($casteCategories[$baseCategory]) || $casteCategories[$baseCategory] !== $casteCategory)
    ) {
        return false;
    }
    return !$womenOnly || strcasecmp(trim($gender), 'Female') === 0;
}

function candidateContestVillageName(string $positionCode, int $mandalId, int $areaId): ?string
{
    if ($positionCode === 'GRAM_SARPANCH') {
        $villageCount = db()->prepare('SELECT COUNT(*) FROM villages WHERE mandal_id = :mandal_id');
        $villageCount->execute(['mandal_id' => $mandalId]);
        $query = (int) $villageCount->fetchColumn() > 0
            ? 'SELECT village_name FROM villages WHERE id = :area_id AND mandal_id = :mandal_id LIMIT 1'
            : 'SELECT panchayat_name FROM gram_panchayats WHERE id = :area_id AND mandal_id = :mandal_id LIMIT 1';
    } elseif ($positionCode === 'WARD_MEMBER') {
        $villageWardCount = db()->prepare('SELECT COUNT(*) FROM villages WHERE mandal_id = :mandal_id AND ward_no IS NOT NULL');
        $villageWardCount->execute(['mandal_id' => $mandalId]);
        $query = (int) $villageWardCount->fetchColumn() > 0
            ? 'SELECT village_name FROM villages WHERE id = :area_id AND mandal_id = :mandal_id AND ward_no IS NOT NULL LIMIT 1'
            : 'SELECT gp.panchayat_name
               FROM wards w
               JOIN gram_panchayats gp ON gp.id = w.gram_panchayat_id
               WHERE w.id = :area_id AND gp.mandal_id = :mandal_id
               LIMIT 1';
    } else {
        return null;
    }

    $stmt = db()->prepare($query);
    $stmt->execute(['area_id' => $areaId, 'mandal_id' => $mandalId]);
    $villageName = $stmt->fetchColumn();
    return $villageName === false ? null : (string) $villageName;
}

function electionDisplaySelectSql(string $select = 'e.*'): string
{
    return "SELECT $select,
                   COALESCE(
                       (SELECT election_position.name FROM positions election_position WHERE election_position.id = e.position_id),
                       'All position types'
                   ) AS election_position_name,
                   COALESCE(
                       NULLIF(CONCAT_WS(' / ', target_district.district_name, target_mandal.mandal_name, e.target_village_name), ''),
                       legacy_areas.notification_areas,
                       'All areas'
                   ) AS notification_areas,
                   CONCAT_WS(', ',
                       (
                           SELECT GROUP_CONCAT(
                           CONCAT(pos.name, ': ', CASE reservation.reservation_category
                               WHEN 'GENERAL' THEN 'General'
                               WHEN 'SC' THEN 'SC'
                               WHEN 'ST' THEN 'ST'
                               WHEN 'OBC' THEN 'OBC'
                               WHEN 'GENERAL_WOMEN' THEN 'General Women'
                               WHEN 'SC_WOMEN' THEN 'SC Women'
                               WHEN 'ST_WOMEN' THEN 'ST Women'
                               WHEN 'OBC_WOMEN' THEN 'OBC Women'
                               ELSE reservation.reservation_category
                           END)
                           ORDER BY pos.id SEPARATOR ', '
                       )
                       FROM election_reservations reservation
                       JOIN positions pos ON pos.id = reservation.position_id
                       WHERE reservation.election_id = e.id
                       ),
                       (
                           SELECT GROUP_CONCAT(
                               CONCAT(
                                   pos.name,
                                   ' ',
                                   COALESCE(mptc.name, CONCAT('Seat ', area_reservation.area_id)),
                                   ': ',
                                   CASE area_reservation.reservation_category
                                       WHEN 'GENERAL' THEN 'General'
                                       WHEN 'SC' THEN 'SC'
                                       WHEN 'ST' THEN 'ST'
                                       WHEN 'OBC' THEN 'OBC'
                                       WHEN 'GENERAL_WOMEN' THEN 'General Women'
                                       WHEN 'SC_WOMEN' THEN 'SC Women'
                                       WHEN 'ST_WOMEN' THEN 'ST Women'
                                       WHEN 'OBC_WOMEN' THEN 'OBC Women'
                                       ELSE area_reservation.reservation_category
                                   END
                               )
                               ORDER BY pos.id, area_reservation.area_type, area_reservation.area_id
                               SEPARATOR ', '
                           )
                           FROM election_area_reservations area_reservation
                           JOIN positions pos ON pos.id = area_reservation.position_id
                           LEFT JOIN mptc_constituencies mptc
                               ON area_reservation.area_type = 'MPTC'
                               AND mptc.id = area_reservation.area_id
                           WHERE area_reservation.election_id = e.id
                       )
                   ) AS reservation_summary
            FROM elections e
            LEFT JOIN districts target_district ON target_district.id = e.target_district_id
            LEFT JOIN mandals target_mandal ON target_mandal.id = e.target_mandal_id
            LEFT JOIN (
                SELECT em.election_id,
                       GROUP_CONCAT(CONCAT(d.district_name, ' / ', m.mandal_name)
                                    ORDER BY d.district_name, m.mandal_name SEPARATOR ', ') AS notification_areas
                FROM election_mandals em
                JOIN mandals m ON m.id = em.mandal_id
                JOIN districts d ON d.id = m.district_id
                GROUP BY em.election_id
            ) legacy_areas ON legacy_areas.election_id = e.id";
}

function fetchElections(): array
{
    deactivateExpiredElections();
    return db()->query(
        electionDisplaySelectSql() . "
         WHERE status = 'ACTIVE'
           AND (
               e.nomination_deadline IS NULL
               OR e.nomination_deadline > NOW()
               OR EXISTS (
                   SELECT 1
                   FROM election_area_deadlines area_deadline
                   WHERE area_deadline.election_id = e.id
                     AND area_deadline.nomination_deadline > NOW()
               )
           )
         ORDER BY election_name ASC, election_year DESC, e.id DESC"
    )->fetchAll();
}

function isElectionAreaInScope(
    int $electionId,
    int $districtId,
    int $mandalId,
    ?int $positionId = null,
    ?int $areaId = null
): bool
{
    $selectedVillageName = null;
    $checkVillageScope = $positionId !== null && $positionId > 0 && $areaId !== null && $areaId > 0;
    $positionCode = false;
    if ($checkVillageScope) {
        $positionQuery = db()->prepare('SELECT code FROM positions WHERE id = :position_id LIMIT 1');
        $positionQuery->execute(['position_id' => $positionId]);
        $positionCode = $positionQuery->fetchColumn();
        if ($positionCode === false) {
            return false;
        }
        $selectedVillageName = candidateContestVillageName((string) $positionCode, $mandalId, $areaId);
    }

    $stmt = db()->prepare(
        "SELECT COUNT(*)
         FROM elections e
         JOIN mandals m ON m.id = :mandal_id AND m.district_id = :district_id
         LEFT JOIN election_mandals target
           ON target.election_id = e.id AND target.mandal_id = m.id
         WHERE e.id = :election_id
           AND (e.target_district_id IS NULL OR e.target_district_id = m.district_id)
           AND (e.target_mandal_id IS NULL OR e.target_mandal_id = m.id)
           AND (:position_id IS NULL OR e.position_id IS NULL OR e.position_id = :election_position_id)
           AND (
               e.target_village_name IS NULL
               OR :check_village_scope = 0
               OR e.target_village_name <=> :selected_village_name
           )
           AND (
               target.mandal_id IS NOT NULL
               OR NOT EXISTS (
                   SELECT 1 FROM election_mandals scoped
                   WHERE scoped.election_id = e.id
               )
           )"
    );
    $stmt->execute([
        'election_id' => $electionId,
        'district_id' => $districtId,
        'mandal_id' => $mandalId,
        'position_id' => $positionId,
        'election_position_id' => $positionId,
        'check_village_scope' => $checkVillageScope ? 1 : 0,
        'selected_village_name' => $selectedVillageName,
    ]);
    return (int) $stmt->fetchColumn() === 1;
}

function isElectionAvailableForMandal(
    int $electionId,
    int $districtId,
    int $mandalId,
    ?int $positionId = null,
    ?int $areaId = null
): bool {
    deactivateExpiredElections();
    $activeElection = db()->prepare("SELECT COUNT(*) FROM elections WHERE id = :election_id AND status = 'ACTIVE'");
    $activeElection->execute(['election_id' => $electionId]);
    if ((int) $activeElection->fetchColumn() !== 1
        || !isElectionAreaInScope($electionId, $districtId, $mandalId, $positionId, $areaId)
    ) {
        return false;
    }

    if ($positionId !== null && $positionId > 0 && $areaId !== null && $areaId > 0) {
        return isElectionDeadlineOpen(fetchElectionDeadlineForArea($electionId, $positionId, $areaId, 'nomination'));
    }
    return isAnyElectionNominationDeadlineOpen($electionId);
}

function fetchElectionNotifications(int $userId): array
{
    deactivateExpiredElections();
    $stmt = db()->prepare(
        electionDisplaySelectSql(
            'e.id, e.election_name, e.election_year, e.notification_message, e.nomination_deadline,
             CASE
                 WHEN e.nomination_deadline IS NOT NULL
                   AND e.nomination_deadline <= NOW()
                   AND NOT EXISTS (
                       SELECT 1
                       FROM election_area_deadlines area_deadline
                       WHERE area_deadline.election_id = e.id
                         AND area_deadline.nomination_deadline > NOW()
                   )
                 THEN 1 ELSE 0
             END AS deadline_passed'
        ) . "
         WHERE e.status = 'ACTIVE'
           AND (
               e.target_district_id IS NOT NULL
               OR e.target_mandal_id IS NOT NULL
               OR e.target_village_name IS NOT NULL
               OR
               NOT EXISTS (SELECT 1 FROM election_mandals em WHERE em.election_id = e.id)
               OR EXISTS (
                   SELECT 1
                   FROM election_mandals em
                   JOIN nominations n ON n.mandal_id = em.mandal_id
                   WHERE em.election_id = e.id AND n.user_id = :user_id
               )
           )
         ORDER BY e.id DESC"
    );
    $stmt->execute(['user_id' => $userId]);
    return $stmt->fetchAll();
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

function fetchAvailableSymbolsForNomination(array $nomination): array
{
    $stmt = db()->prepare(
        'SELECT s.* FROM independent_symbols s
         WHERE s.active = 1
           AND NOT EXISTS (
               SELECT 1
               FROM assigned_symbols a
               JOIN nominations assigned_nomination ON assigned_nomination.id = a.nomination_id
               WHERE a.symbol_id = s.id
                 AND assigned_nomination.id != :nomination_id
                 AND assigned_nomination.election_id = :election_id
                 AND assigned_nomination.position_id = :position_id
                 AND assigned_nomination.constituency_id <=> :constituency_id
                 AND assigned_nomination.gram_panchayat_id <=> :gram_panchayat_id
                 AND assigned_nomination.ward_id <=> :ward_id
           )
         ORDER BY s.symbol_name ASC'
    );
    $stmt->execute([
        'nomination_id' => $nomination['id'],
        'election_id' => $nomination['election_id'],
        'position_id' => $nomination['position_id'],
        'constituency_id' => $nomination['constituency_id'],
        'gram_panchayat_id' => $nomination['gram_panchayat_id'],
        'ward_id' => $nomination['ward_id'],
    ]);
    return $stmt->fetchAll();
}

function assignAvailableSymbolForNomination(array $nomination): ?array
{
    $pdo = db();
    if (!$pdo->inTransaction()) {
        throw new RuntimeException('Symbol allocation must run inside a transaction.');
    }

    $existing = $pdo->prepare(
        'SELECT s.id, s.symbol_name
         FROM assigned_symbols a
         JOIN independent_symbols s ON s.id = a.symbol_id
         WHERE a.nomination_id = :nomination_id
         LIMIT 1
         FOR UPDATE'
    );
    $existing->execute(['nomination_id' => $nomination['id']]);
    $assignedSymbol = $existing->fetch();
    if ($assignedSymbol) {
        return $assignedSymbol;
    }

    $symbols = $pdo->query('SELECT id, symbol_name FROM independent_symbols WHERE active = 1 ORDER BY symbol_name ASC, id ASC')->fetchAll();
    $symbolLock = $pdo->prepare('SELECT id FROM independent_symbols WHERE id = :symbol_id AND active = 1 LIMIT 1 FOR UPDATE');
    $conflict = $pdo->prepare(
        'SELECT a.nomination_id
         FROM assigned_symbols a
         JOIN nominations assigned_nomination ON assigned_nomination.id = a.nomination_id
         WHERE a.symbol_id = :symbol_id
           AND assigned_nomination.id != :nomination_id
           AND assigned_nomination.election_id = :election_id
           AND assigned_nomination.position_id = :position_id
           AND assigned_nomination.constituency_id <=> :constituency_id
           AND assigned_nomination.gram_panchayat_id <=> :gram_panchayat_id
           AND assigned_nomination.ward_id <=> :ward_id
         LIMIT 1
         FOR UPDATE'
    );
    $insert = $pdo->prepare('INSERT INTO assigned_symbols (nomination_id, symbol_id, assigned_at) VALUES (:nomination_id, :symbol_id, NOW())');

    foreach ($symbols as $symbol) {
        $symbolLock->execute(['symbol_id' => $symbol['id']]);
        if (!$symbolLock->fetch()) {
            continue;
        }

        $conflict->execute([
            'symbol_id' => $symbol['id'],
            'nomination_id' => $nomination['id'],
            'election_id' => $nomination['election_id'],
            'position_id' => $nomination['position_id'],
            'constituency_id' => $nomination['constituency_id'],
            'gram_panchayat_id' => $nomination['gram_panchayat_id'],
            'ward_id' => $nomination['ward_id'],
        ]);
        if ($conflict->fetch()) {
            continue;
        }

        $insert->execute([
            'nomination_id' => $nomination['id'],
            'symbol_id' => $symbol['id'],
        ]);
        return $symbol;
    }

    return null;
}

function fetchNominationById(int $id): ?array
{
    $stmt = db()->prepare('SELECT n.*, e.election_name, p.party_name, pos.name AS position_name FROM nominations n LEFT JOIN elections e ON e.id = n.election_id LEFT JOIN parties p ON p.id = n.party_id LEFT JOIN positions pos ON pos.id = n.position_id WHERE n.id = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function nominationDocumentRequirements(): array
{
    return [
        'id_proof' => [
            'label' => 'Government ID proof',
            'accept' => '.pdf,.jpg,.jpeg,.png',
            'mime_types' => ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'],
        ],
        'residence_proof' => [
            'label' => 'Residence proof',
            'accept' => '.pdf,.jpg,.jpeg,.png',
            'mime_types' => ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'],
        ],
        'candidate_photo' => [
            'label' => 'Candidate photo',
            'accept' => '.jpg,.jpeg,.png',
            'mime_types' => ['image/jpeg' => 'jpg', 'image/png' => 'png'],
        ],
    ];
}

function validateNominationUploads(array $files, bool $requireAll = true): array
{
    $requirements = nominationDocumentRequirements();
    $validated = [];
    $maxFileSize = 5 * 1024 * 1024;
    $finfo = new finfo(FILEINFO_MIME_TYPE);

    foreach ($requirements as $type => $requirement) {
        $file = $files[$type] ?? null;
        if (!is_array($file) || !isset($file['error'], $file['tmp_name'], $file['name'], $file['size'])) {
            if (!$requireAll) {
                continue;
            }
            throw new RuntimeException('Please upload ' . $requirement['label'] . '.');
        }
        if ((int) $file['error'] !== UPLOAD_ERR_OK) {
            if ((int) $file['error'] === UPLOAD_ERR_NO_FILE && !$requireAll) {
                continue;
            }
            $message = (int) $file['error'] === UPLOAD_ERR_NO_FILE
                ? 'Please upload ' . $requirement['label'] . '.'
                : 'The ' . strtolower($requirement['label']) . ' upload failed. Please choose the file again.';
            throw new RuntimeException($message);
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('The uploaded ' . strtolower($requirement['label']) . ' could not be verified.');
        }
        if ((int) $file['size'] <= 0 || (int) $file['size'] > $maxFileSize) {
            throw new RuntimeException($requirement['label'] . ' must be a non-empty file no larger than 5 MB.');
        }

        $mimeType = $finfo->file($file['tmp_name']);
        if (!is_string($mimeType) || !isset($requirement['mime_types'][$mimeType])) {
            throw new RuntimeException($requirement['label'] . ' must be one of the listed PDF or image formats.');
        }
        $extension = $requirement['mime_types'][$mimeType];
        $originalName = basename(str_replace('\\', '/', (string) $file['name']));
        if ($originalName === '' || strlen($originalName) > 255) {
            throw new RuntimeException('The uploaded file name is invalid.');
        }

        $validated[$type] = [
            'tmp_name' => $file['tmp_name'],
            'original_name' => $originalName,
            'mime_type' => $mimeType,
            'file_size' => (int) $file['size'],
            'extension' => $extension,
        ];
    }

    return $validated;
}

function fetchNominationDocuments(int $nominationId): array
{
    $stmt = db()->prepare('SELECT id, document_type, original_name, mime_type, file_size, uploaded_at FROM nomination_documents WHERE nomination_id = :nomination_id ORDER BY id ASC');
    $stmt->execute(['nomination_id' => $nominationId]);
    return $stmt->fetchAll();
}

function nominationDocumentLabel(string $type): string
{
    $requirements = nominationDocumentRequirements();
    return $requirements[$type]['label'] ?? 'Supporting document';
}

function formatFileSize(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1024 * 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return number_format($bytes / (1024 * 1024), 1) . ' MB';
}

function removeStoredFiles(array $paths): void
{
    foreach ($paths as $path) {
        if (is_string($path) && is_file($path) && !unlink($path)) {
            error_log('Unable to remove failed nomination upload: ' . $path);
        }
    }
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
        'INCOMPLETE RECORD' => 'Identity record is incomplete',
        'NO PENDING DUES' => 'No pending dues',
        'PENDING DUES' => 'Pending dues',
        'NO RECORD FOUND' => 'No police cases found; police check clear',
        'NO CASES FOUND' => 'No police cases found; police check clear',
        'CASES RESOLVED' => 'Police case found and resolved; police check clear',
        'RECORD FOUND' => 'Active police case found',
        'ACTIVE CASE FOUND' => 'Active police case found',
        'PENDING MANUAL REVIEW' => 'Awaiting police station decision',
        'NOT FORWARDED' => 'Not forwarded to police',
        'VERIFICATION UNAVAILABLE' => 'Verification unavailable',
    ];
    return $map[$status] ?? $status;
}

function runVerification(int $nominationId): bool
{
    $nomination = fetchNominationById($nominationId);
    if (!$nomination) {
        throw new RuntimeException('Nomination could not be loaded for verification.');
    }

    $aadhaarStmt = db()->prepare(
        'SELECT *
         FROM dummy_aadhaar_records
         WHERE LOWER(TRIM(aadhaar_ref)) = LOWER(TRIM(:aadhaar_ref))
         LIMIT 1'
    );
    $aadhaarStmt->execute(['aadhaar_ref' => $nomination['aadhaar_ref']]);
    $aadhaar = $aadhaarStmt->fetch();

    $nativeStatus = 'RECORD NOT FOUND';
    $identityMismatchFields = [];
    if ($aadhaar) {
        $requiredIdentityFields = ['candidate_name', 'dob', 'gender', 'email', 'address', 'village'];
        $identityRecordIncomplete = false;
        foreach ($requiredIdentityFields as $field) {
            if (trim((string) ($aadhaar[$field] ?? '')) === '') {
                $identityRecordIncomplete = true;
                break;
            }
        }

        if ($identityRecordIncomplete) {
            $nativeStatus = 'INCOMPLETE RECORD';
        } else {
            $caseInsensitiveFields = [
                'candidate_name' => ['candidate_name', 'name'],
                'gender' => ['gender', 'gender'],
                'email' => ['email', 'email'],
                'address' => ['address', 'address'],
                'village' => ['native_village', 'native village'],
            ];
            foreach ($caseInsensitiveFields as $recordField => [$nominationField, $label]) {
                if (strcasecmp(trim((string) $aadhaar[$recordField]), trim((string) $nomination[$nominationField])) !== 0) {
                    $identityMismatchFields[] = $label;
                }
            }
            if ((string) $aadhaar['dob'] !== (string) $nomination['dob']) {
                $identityMismatchFields[] = 'date of birth';
            }
            $nativeStatus = $identityMismatchFields ? 'MISMATCHED' : 'MATCHED';
        }
    }

    $duesStmt = db()->prepare(
        'SELECT *
         FROM panchayat_dues
         WHERE LOWER(TRIM(aadhaar_ref)) = LOWER(TRIM(:aadhaar_ref))
         LIMIT 1'
    );
    $duesStmt->execute(['aadhaar_ref' => $nomination['aadhaar_ref']]);
    $dues = $duesStmt->fetch();
    $panchayatStatus = 'RECORD NOT FOUND';
    if ($dues) {
        $panchayatStatus = ((float) $dues['pending_due_amount'] > 0 || strtolower($dues['dues_status']) !== 'cleared') ? 'PENDING DUES' : 'NO PENDING DUES';
    }

    $eligible = $nativeStatus === 'MATCHED' && $panchayatStatus === 'NO PENDING DUES';
    $policeStatus = $eligible ? 'PENDING MANUAL REVIEW' : 'NOT FORWARDED';
    $nextStatus = 'POLICE_REVIEW';
    $reason = 'Automated checks passed. Awaiting police station review.';
    $rejectionReasons = [];
    if ($nativeStatus === 'MISMATCHED') {
        $rejectionReasons[] = 'Submitted identity details do not match the identity record: ' . implode(', ', $identityMismatchFields) . '.';
    }
    if ($panchayatStatus === 'PENDING DUES') {
        $rejectionReasons[] = 'Panchayat verification found pending dues.';
    }
    if ($rejectionReasons) {
        $nextStatus = 'REJECTED';
        $reason = 'Nomination rejected: ' . implode(' ', $rejectionReasons);
    } elseif (!$eligible) {
        $nextStatus = 'UNDER_REVIEW';
        $reviewReasons = [];
        if ($nativeStatus === 'RECORD NOT FOUND') {
            $reviewReasons[] = 'identity record not found';
        } elseif ($nativeStatus === 'INCOMPLETE RECORD') {
            $reviewReasons[] = 'identity record is missing details required for validation';
        }
        if ($panchayatStatus === 'RECORD NOT FOUND') {
            $reviewReasons[] = 'panchayat dues record not found';
        }
        $reason = 'Verification incomplete: ' . implode('; ', $reviewReasons) . '.';
    }
    if ($eligible && $nomination['nomination_type'] === 'independent') {
        $symbol = assignAvailableSymbolForNomination($nomination);
        if ($symbol) {
            $reason .= ' Symbol ' . $symbol['symbol_name'] . ' allocated automatically.';
        } else {
            $nextStatus = 'UNDER_REVIEW';
            $reason .= ' No symbols are currently available, so the nomination cannot be published yet.';
        }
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
        'summary' => 'Identity: ' . $nativeStatus . '; Panchayat: ' . $panchayatStatus . '; Police: ' . $policeStatus,
        'reason' => $reason,
        'id' => $nominationId,
    ]);

    addStatusHistory($nominationId, 'SUBMITTED', $nextStatus, 'system', $reason);
    return $eligible;
}

function getPoliceReviewCounts(int $stationId): array
{
    $stmt = db()->prepare(
        "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN pr.status = 'PENDING' THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN pr.status = 'APPROVED' THEN 1 ELSE 0 END) AS approved,
            SUM(CASE WHEN pr.status = 'REJECTED' THEN 1 ELSE 0 END) AS rejected
         FROM police_reviews pr
         JOIN nominations n ON n.id = pr.nomination_id
         WHERE pr.police_station_id = :station_id
           AND n.status <> 'WITHDRAWN'
           AND (n.status <> 'REJECTED' OR pr.status = 'REJECTED')
           AND EXISTS (
               SELECT 1
               FROM verification_results check_result
               WHERE check_result.nomination_id = n.id
                 AND check_result.id = (
                     SELECT MAX(latest_check.id)
                     FROM verification_results latest_check
                     WHERE latest_check.nomination_id = n.id
                 )
                 AND check_result.native_status = 'MATCHED'
                 AND check_result.panchayat_status = 'NO PENDING DUES'
           )"
    );
    $stmt->execute(['station_id' => $stationId]);
    $counts = $stmt->fetch() ?: [];
    return [
        'total' => (int) ($counts['total'] ?? 0),
        'pending' => (int) ($counts['pending'] ?? 0),
        'approved' => (int) ($counts['approved'] ?? 0),
        'rejected' => (int) ($counts['rejected'] ?? 0),
    ];
}

function getPartyNominationCounts(int $partyId, int $districtId): array
{
    $counts = ['total' => 0, 'pending' => 0, 'selected' => 0, 'rejected' => 0];
    $stmt = db()->prepare(
        "SELECT status, COUNT(*) AS c
         FROM nominations
         WHERE party_id = :party_id
           AND district_id = :district_id
           AND status IN ('WAITING_FOR_PARTY_SELECTION', 'PARTY_SELECTED', 'WAITING_FOR_B_FORM', 'PUBLISHED', 'NOT_SELECTED')
         GROUP BY status"
    );
    $stmt->execute(['party_id' => $partyId, 'district_id' => $districtId]);
    foreach ($stmt->fetchAll() as $row) {
        $counts['total'] += (int) $row['c'];
        if ($row['status'] === 'WAITING_FOR_PARTY_SELECTION') {
            $counts['pending'] += (int) $row['c'];
        }
        if (in_array($row['status'], ['PARTY_SELECTED', 'WAITING_FOR_B_FORM', 'PUBLISHED'], true)) {
            $counts['selected'] += (int) $row['c'];
        }
        if ($row['status'] === 'NOT_SELECTED') {
            $counts['rejected'] += (int) $row['c'];
        }
    }
    return $counts;
}

function getCandidateCounts(int $userId): array
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM nominations WHERE user_id = :user_id AND status <> 'DRAFT'");
    $stmt->execute(['user_id' => $userId]);
    $total = (int) $stmt->fetchColumn();

    $approvedStmt = db()->prepare('SELECT COUNT(*) FROM nominations WHERE user_id = :user_id AND status IN (:approved, :published)');
    $approvedStmt->execute(['user_id' => $userId, 'approved' => 'APPROVED', 'published' => 'PUBLISHED']);
    $approved = (int) $approvedStmt->fetchColumn();

    return ['total' => $total, 'approved' => $approved];
}

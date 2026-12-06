<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';

$districtId = isset($_GET['district_id']) ? (int) $_GET['district_id'] : 0;
$mandalId = isset($_GET['mandal_id']) ? (int) $_GET['mandal_id'] : 0;
$positionId = isset($_GET['position_id']) ? (int) $_GET['position_id'] : 0;
$areaId = isset($_GET['area_id']) ? (int) $_GET['area_id'] : 0;

header('Content-Type: application/json');
if (($_GET['type'] ?? '') === 'election_area') {
    $electionId = isset($_GET['election_id']) ? (int) $_GET['election_id'] : 0;
    if ($districtId <= 0 || $mandalId <= 0 || $electionId <= 0) {
        echo json_encode([
            'available' => false,
            'message' => 'Select an election, district, and mandal to check availability.',
        ]);
        exit;
    }

    $available = isElectionAvailableForMandal(
        $electionId,
        $districtId,
        $mandalId,
        $positionId > 0 ? $positionId : null,
        $areaId > 0 ? $areaId : null
    );
    $reservation = $available && $positionId > 0
        ? fetchElectionReservation($electionId, $positionId)
        : null;
    if ($available && $positionId > 0 && $areaId > 0) {
        $position = db()->prepare('SELECT code FROM positions WHERE id = :position_id');
        $position->execute(['position_id' => $positionId]);
        $positionCode = $position->fetchColumn();
        if ($positionCode === 'MPTC') {
            $mptcReservation = fetchElectionAreaReservation($electionId, $positionId, 'MPTC', $areaId);
            if ($mptcReservation !== null) {
                $reservation = $mptcReservation;
            }
        }
    }
    $message = $available
        ? 'This election is open for the selected area.'
        : 'This election is not available in the selected district, mandal, and position area. Choose an area included in the election notification.';
    if ($positionId > 0 && $areaId > 0) {
        $effectiveNominationDeadline = fetchElectionDeadlineForArea($electionId, $positionId, $areaId, 'nomination');
        if ($effectiveNominationDeadline !== null) {
            $message .= ' Effective nomination deadline: ' . $effectiveNominationDeadline . '.';
            if (!isElectionDeadlineOpen($effectiveNominationDeadline)) {
                $message .= ' The nomination deadline has passed.';
            }
        }
    }
    if ($reservation !== null) {
        $message .= ' This position is reserved for ' . electionReservationLabel($reservation) . '.';
    }
    echo json_encode([
        'available' => $available,
        'message' => $message,
        'reservation' => $reservation,
    ]);
    exit;
}

if (($_GET['type'] ?? '') === 'mptc_options') {
    if ($mandalId <= 0) {
        echo json_encode([]);
        exit;
    }
    $stmt = db()->prepare(
        'SELECT id, name
         FROM mptc_constituencies
         WHERE mandal_id = :mandal_id
         ORDER BY name ASC'
    );
    $stmt->execute(['mandal_id' => $mandalId]);
    echo json_encode($stmt->fetchAll());
    exit;
}

if (($_GET['type'] ?? '') === 'ward_options') {
    $villageName = trim((string) ($_GET['village_name'] ?? ''));
    if ($mandalId <= 0) {
        echo json_encode([]);
        exit;
    }

    if ($villageName === '') {
        $villageCount = db()->prepare(
            'SELECT COUNT(*) FROM villages
             WHERE mandal_id = :mandal_id AND ward_no IS NOT NULL'
        );
        $villageCount->execute(['mandal_id' => $mandalId]);
        if ((int) $villageCount->fetchColumn() > 0) {
            $stmt = db()->prepare(
                'SELECT id, CONCAT(village_name, " - Ward ", ward_no) AS name
                 FROM villages
                 WHERE mandal_id = :mandal_id AND ward_no IS NOT NULL
                 ORDER BY village_name ASC, ward_no ASC'
            );
            $stmt->execute(['mandal_id' => $mandalId]);
        } else {
            $stmt = db()->prepare(
                'SELECT w.id, CONCAT(gp.panchayat_name, " - Ward ", w.ward_no) AS name
                 FROM wards w
                 JOIN gram_panchayats gp ON gp.id = w.gram_panchayat_id
                 WHERE gp.mandal_id = :mandal_id
                 ORDER BY gp.panchayat_name ASC, w.ward_no ASC'
            );
            $stmt->execute(['mandal_id' => $mandalId]);
        }
        echo json_encode($stmt->fetchAll());
        exit;
    }

    $villageCount = db()->prepare(
        'SELECT COUNT(*) FROM villages
         WHERE mandal_id = :mandal_id AND village_name = :village_name AND ward_no IS NOT NULL'
    );
    $villageCount->execute([
        'mandal_id' => $mandalId,
        'village_name' => $villageName,
    ]);
    if ((int) $villageCount->fetchColumn() > 0) {
        $stmt = db()->prepare(
            'SELECT id, CONCAT(village_name, " - Ward ", ward_no) AS name
             FROM villages
             WHERE mandal_id = :mandal_id AND village_name = :village_name AND ward_no IS NOT NULL
             ORDER BY ward_no ASC'
        );
        $stmt->execute([
            'mandal_id' => $mandalId,
            'village_name' => $villageName,
        ]);
    } else {
        $stmt = db()->prepare(
            'SELECT w.id, CONCAT(gp.panchayat_name, " - Ward ", w.ward_no) AS name
             FROM wards w
             JOIN gram_panchayats gp ON gp.id = w.gram_panchayat_id
             WHERE gp.mandal_id = :mandal_id AND gp.panchayat_name = :village_name
             ORDER BY w.ward_no ASC'
        );
        $stmt->execute([
            'mandal_id' => $mandalId,
            'village_name' => $villageName,
        ]);
    }
    echo json_encode($stmt->fetchAll());
    exit;
}

if (($_GET['type'] ?? '') === 'mandal_villages') {
    if ($mandalId <= 0) {
        echo json_encode([]);
        exit;
    }
    $villageCount = db()->prepare('SELECT COUNT(*) FROM villages WHERE mandal_id = :mandal_id');
    $villageCount->execute(['mandal_id' => $mandalId]);
    $stmt = (int) $villageCount->fetchColumn() > 0
        ? db()->prepare('SELECT DISTINCT village_name AS name FROM villages WHERE mandal_id = :mandal_id ORDER BY village_name ASC')
        : db()->prepare('SELECT panchayat_name AS name FROM gram_panchayats WHERE mandal_id = :mandal_id ORDER BY panchayat_name ASC');
    $stmt->execute(['mandal_id' => $mandalId]);
    echo json_encode($stmt->fetchAll());
    exit;
}

if (($_GET['type'] ?? '') === 'villages') {
    $electionId = isset($_GET['election_id']) ? (int) $_GET['election_id'] : 0;
    $mandalId = isset($_GET['mandal_id']) ? (int) $_GET['mandal_id'] : 0;
    if ($districtId <= 0 || $electionId <= 0 || $mandalId <= 0) {
        echo json_encode([]);
        exit;
    }
    $stmt = db()->prepare(
        "SELECT DISTINCT native_village AS name
         FROM nominations
         WHERE election_id = :election_id
           AND district_id = :district_id
           AND mandal_id = :mandal_id
           AND status IN ('APPROVED', 'PUBLISHED')
         ORDER BY native_village ASC"
    );
    $stmt->execute([
        'election_id' => $electionId,
        'district_id' => $districtId,
        'mandal_id' => $mandalId,
    ]);
    echo json_encode($stmt->fetchAll());
    exit;
}

if (($_GET['type'] ?? '') === 'mandals') {
    if ($districtId <= 0) {
        echo json_encode([]);
        exit;
    }
    $stmt = db()->prepare('SELECT id, mandal_name AS name FROM mandals WHERE district_id = :district_id ORDER BY mandal_name ASC');
    $stmt->execute(['district_id' => $districtId]);
    echo json_encode($stmt->fetchAll());
    exit;
}

if ($districtId <= 0 || $mandalId <= 0 || $positionId <= 0) {
    echo json_encode([]);
    exit;
}

$mandal = db()->prepare('SELECT COUNT(*) FROM mandals WHERE id = :mandal_id AND district_id = :district_id');
$mandal->execute(['mandal_id' => $mandalId, 'district_id' => $districtId]);
if ((int) $mandal->fetchColumn() !== 1) {
    echo json_encode([]);
    exit;
}

$position = db()->prepare('SELECT code FROM positions WHERE id = :id LIMIT 1');
$position->execute(['id' => $positionId]);
$code = $position->fetchColumn();
if (!in_array($code, ['ZPTC', 'MPTC', 'GRAM_SARPANCH', 'WARD_MEMBER'], true)) {
    echo json_encode([]);
    exit;
}

$html = [];
if ($code === 'ZPTC') {
    $stmt = db()->prepare('SELECT id, name FROM zptc_constituencies WHERE mandal_id = :mandal_id ORDER BY name ASC');
    $stmt->execute(['mandal_id' => $mandalId]);
    $html = $stmt->fetchAll();
} elseif ($code === 'MPTC') {
    $stmt = db()->prepare('SELECT id, name FROM mptc_constituencies WHERE mandal_id = :mandal_id ORDER BY name ASC');
    $stmt->execute(['mandal_id' => $mandalId]);
    $html = $stmt->fetchAll();
} elseif ($code === 'GRAM_SARPANCH') {
    $stmt = db()->prepare('SELECT MIN(id) AS id, village_name AS name FROM villages WHERE mandal_id = :mandal_id GROUP BY village_name ORDER BY village_name ASC');
    $stmt->execute(['mandal_id' => $mandalId]);
    $html = $stmt->fetchAll();
    if (!$html) {
        $stmt = db()->prepare('SELECT id, panchayat_name AS name FROM gram_panchayats WHERE mandal_id = :mandal_id ORDER BY panchayat_name ASC');
        $stmt->execute(['mandal_id' => $mandalId]);
        $html = $stmt->fetchAll();
    }
} else {
    $stmt = db()->prepare('SELECT id, CONCAT(village_name, " - Ward ", ward_no) AS name FROM villages WHERE mandal_id = :mandal_id AND ward_no IS NOT NULL ORDER BY village_name, ward_no');
    $stmt->execute(['mandal_id' => $mandalId]);
    $html = $stmt->fetchAll();
    if (!$html) {
        $stmt = db()->prepare('SELECT w.id, CONCAT(gp.panchayat_name, " - Ward ", w.ward_no) AS name FROM wards w JOIN gram_panchayats gp ON gp.id = w.gram_panchayat_id WHERE gp.mandal_id = :mandal_id ORDER BY gp.panchayat_name, w.ward_no');
        $stmt->execute(['mandal_id' => $mandalId]);
        $html = $stmt->fetchAll();
    }
}

echo json_encode($html);

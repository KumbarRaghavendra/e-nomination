<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';

$districtId = isset($_GET['district_id']) ? (int) $_GET['district_id'] : 0;
$mandalId = isset($_GET['mandal_id']) ? (int) $_GET['mandal_id'] : 0;
$positionId = isset($_GET['position_id']) ? (int) $_GET['position_id'] : 0;

if ($districtId <= 0 || $mandalId <= 0 || $positionId <= 0) {
    echo json_encode([]);
    exit;
}

$position = db()->prepare('SELECT code FROM positions WHERE id = :id LIMIT 1');
$position->execute(['id' => $positionId]);
$code = $position->fetchColumn();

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
    $stmt = db()->prepare('SELECT id, panchayat_name AS name FROM gram_panchayats WHERE mandal_id = :mandal_id ORDER BY panchayat_name ASC');
    $stmt->execute(['mandal_id' => $mandalId]);
    $html = $stmt->fetchAll();
} else {
    $stmt = db()->prepare('SELECT w.id, CONCAT(gp.panchayat_name, " - Ward ", w.ward_no) AS name FROM wards w JOIN gram_panchayats gp ON gp.id = w.gram_panchayat_id WHERE gp.mandal_id = :mandal_id ORDER BY gp.panchayat_name, w.ward_no');
    $stmt->execute(['mandal_id' => $mandalId]);
    $html = $stmt->fetchAll();
}

header('Content-Type: application/json');
echo json_encode($html);

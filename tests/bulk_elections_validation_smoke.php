<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/bulk_elections.php';

function expectValidationFailure(callable $callback, string $message, string $expectedPart = ''): void
{
    try {
        $callback();
    } catch (RuntimeException $error) {
        if ($expectedPart !== '' && !str_contains($error->getMessage(), $expectedPart)) {
            throw new RuntimeException($message . ' Actual error: ' . $error->getMessage());
        }
        return;
    }
    throw new RuntimeException($message);
}

$positions = fetchPositions();
$options = electionReservationOptions();
$record = [
    'election_name' => 'Bulk validation smoke ' . bin2hex(random_bytes(5)),
    'election_year' => '2199',
    'position_type' => '',
    'nomination_deadline' => '2099-12-31 23:59:59',
    'target_district' => '',
    'target_mandal' => '',
    'target_village' => '',
    'position_reservations' => '',
    'mptc_reservations' => '',
    'notification_message' => 'Validation smoke only',
];
$valid = validateBulkElectionRecord($record, $positions, $options);
if ($valid['election_name'] !== $record['election_name']) throw new RuntimeException('Valid election did not normalize as expected.');
if ($valid['nomination_deadline'] !== '2099-12-31 23:59:59') throw new RuntimeException('Valid election deadline did not preserve seconds.');
if ($valid['position_id'] !== null) throw new RuntimeException('Blank position type must keep all-position bulk release behavior.');
$typedRecord = $record;
$typedRecord['position_type'] = 'MPTC';
$typed = validateBulkElectionRecord($typedRecord, $positions, $options);
$mptcPositionId = null;
foreach ($positions as $position) {
    if ($position['code'] === 'MPTC') $mptcPositionId = (int) $position['id'];
}
if ($mptcPositionId === null || $typed['position_id'] !== $mptcPositionId) throw new RuntimeException('Typed bulk release must resolve its position ID.');
expectValidationFailure(function () use ($record, $positions, $options) {
    $bad = $record; $bad['position_type'] = 'UNKNOWN';
    validateBulkElectionRecord($bad, $positions, $options);
}, 'Unknown election position types must fail.', 'Unknown election position type');

$ordinaryPosition = null;
foreach ($positions as $position) {
    if (!in_array($position['code'], ['MPTC', 'WARD_MEMBER'], true)) { $ordinaryPosition = $position; break; }
}
if ($ordinaryPosition) {
    $withReservation = $record;
    $withReservation['position_reservations'] = $ordinaryPosition['code'] . '=SC';
    $normalizedReservation = validateBulkElectionRecord($withReservation, $positions, $options);
    if (($normalizedReservation['reservations'][(int) $ordinaryPosition['id']] ?? null) !== 'SC') throw new RuntimeException('Valid position reservation did not normalize.');
}

expectValidationFailure(function () use ($record, $positions, $options) {
    $bad = $record; $bad['election_name'] = '';
    validateBulkElectionRecord($bad, $positions, $options);
}, 'Empty election names must fail.', 'Election name');
expectValidationFailure(function () use ($record, $positions, $options) {
    $bad = $record; $bad['election_year'] = '2201';
    validateBulkElectionRecord($bad, $positions, $options);
}, 'Out-of-range election years must fail.', 'Election year');
expectValidationFailure(function () use ($record, $positions, $options) {
    $bad = $record; $bad['nomination_deadline'] = 'not-a-date';
    validateBulkElectionRecord($bad, $positions, $options);
}, 'Malformed deadlines must fail.', 'YYYY-MM-DD HH:MM:SS');
expectValidationFailure(function () use ($record, $positions, $options) {
    $bad = $record; $bad['nomination_deadline'] = '2099-12-31 23:59';
    validateBulkElectionRecord($bad, $positions, $options);
}, 'Deadlines without seconds must fail.', 'YYYY-MM-DD HH:MM:SS');
expectValidationFailure(function () use ($record, $positions, $options) {
    $bad = $record; $bad['nomination_deadline'] = '2000-01-01 00:00:00';
    validateBulkElectionRecord($bad, $positions, $options);
}, 'Past deadlines must fail.', 'future');
expectValidationFailure(function () use ($record, $positions, $options) {
    $bad = $record; $bad['notification_message'] = str_repeat('m', 1001);
    validateBulkElectionRecord($bad, $positions, $options);
}, 'Overlong messages must fail.', '1000 characters');
expectValidationFailure(function () use ($record, $positions, $options) {
    $bad = $record; $bad['target_mandal'] = 'Some mandal';
    validateBulkElectionRecord($bad, $positions, $options);
}, 'A mandal without a district must fail.', 'district');
expectValidationFailure(function () use ($record, $positions, $options) {
    $bad = $record; $bad['target_village'] = str_repeat('v', 121);
    validateBulkElectionRecord($bad, $positions, $options);
}, 'Overlong village names must fail.', '120 characters');
expectValidationFailure(function () use ($record, $positions, $options) {
    $bad = $record; $bad['position_reservations'] = 'UNKNOWN_POSITION=SC';
    validateBulkElectionRecord($bad, $positions, $options);
}, 'Unknown reservation positions must fail.', 'Unknown reservation position');
if ($ordinaryPosition) {
    expectValidationFailure(function () use ($record, $positions, $options, $ordinaryPosition) {
        $bad = $record; $bad['position_reservations'] = $ordinaryPosition['code'] . '=NOT_A_CATEGORY';
        validateBulkElectionRecord($bad, $positions, $options);
    }, 'Unknown reservation categories must fail.', 'Invalid reservation category');
}
if ($ordinaryPosition) {
    expectValidationFailure(function () use ($record, $positions, $options, $ordinaryPosition) {
        $bad = $record; $bad['position_reservations'] = $ordinaryPosition['code'] . '=SC; ' . $ordinaryPosition['code'] . '=OBC';
        validateBulkElectionRecord($bad, $positions, $options);
    }, 'Repeated reservation position codes must fail.', 'repeated');
}

$pdo = db();
$seat = $pdo->query('SELECT mc.name, m.mandal_name, d.district_name FROM mptc_constituencies mc JOIN mandals m ON m.id=mc.mandal_id JOIN districts d ON d.id=m.district_id ORDER BY mc.id LIMIT 1')->fetch();
if ($seat) {
    $mptcRecord = $record;
    $mptcRecord['target_district'] = $seat['district_name'];
    $mptcRecord['target_mandal'] = $seat['mandal_name'];
    $mptcRecord['mptc_reservations'] = $seat['name'] . '=SC';
    $normalizedMptc = validateBulkElectionRecord($mptcRecord, $positions, $options);
    if (count($normalizedMptc['mptc_reservations']) !== 1) throw new RuntimeException('A valid MPTC seat reservation did not normalize.');
    expectValidationFailure(function () use ($record, $positions, $options, $seat) {
        $bad = $record; $bad['mptc_reservations'] = $seat['name'] . '=SC';
        validateBulkElectionRecord($bad, $positions, $options);
    }, 'MPTC reservations without a target mandal must fail.', 'Target mandal');
    expectValidationFailure(function () use ($record, $positions, $options, $seat) {
        $bad = $record;
        $bad['target_district'] = $seat['district_name']; $bad['target_mandal'] = $seat['mandal_name'];
        $bad['mptc_reservations'] = $seat['name'] . '=SC; ' . $seat['name'] . '=OBC';
        validateBulkElectionRecord($bad, $positions, $options);
    }, 'Repeated MPTC seats must fail.', 'repeated');
}

$area = $pdo->query('SELECT d.district_name,m.mandal_name,v.village_name AS name FROM villages v JOIN mandals m ON m.id=v.mandal_id JOIN districts d ON d.id=m.district_id ORDER BY v.id LIMIT 1')->fetch();
if (!$area) {
    $area = $pdo->query('SELECT d.district_name,m.mandal_name,g.panchayat_name AS name FROM gram_panchayats g JOIN mandals m ON m.id=g.mandal_id JOIN districts d ON d.id=m.district_id WHERE NOT EXISTS (SELECT 1 FROM villages v WHERE v.mandal_id=g.mandal_id) ORDER BY g.id LIMIT 1')->fetch();
}
if ($area && $ordinaryPosition && $ordinaryPosition['code'] !== 'GRAM_SARPANCH') {
    expectValidationFailure(function () use ($record, $positions, $options, $area, $ordinaryPosition) {
        $bad = $record;
        $bad['target_district'] = $area['district_name']; $bad['target_mandal'] = $area['mandal_name']; $bad['target_village'] = $area['name'];
        $bad['position_reservations'] = $ordinaryPosition['code'] . '=SC';
        validateBulkElectionRecord($bad, $positions, $options);
    }, 'Village targets must reject non-Gram-Sarpanch reservations.', 'Gram Sarpanch');
    expectValidationFailure(function () use ($record, $positions, $options, $area) {
        $bad = $record;
        $bad['target_district'] = $area['district_name']; $bad['target_mandal'] = $area['mandal_name']; $bad['target_village'] = 'No such village ' . bin2hex(random_bytes(3));
        validateBulkElectionRecord($bad, $positions, $options);
    }, 'Village names outside the selected mandal must fail.', 'does not belong');
}

$wrongPath = $pdo->query('SELECT d1.district_name AS district_name,m2.mandal_name AS mandal_name FROM districts d1 JOIN mandals m2 ON m2.district_id<>d1.id ORDER BY d1.id,m2.id LIMIT 1')->fetch();
if ($wrongPath) {
    expectValidationFailure(function () use ($record, $positions, $options, $wrongPath) {
        $bad = $record; $bad['target_district'] = $wrongPath['district_name']; $bad['target_mandal'] = $wrongPath['mandal_name'];
        validateBulkElectionRecord($bad, $positions, $options);
    }, 'A mandal from another district must fail.', 'not found in the selected district');
}

$existing = $pdo->query('SELECT e.election_name,e.election_year,e.target_village_name,d.district_name,m.mandal_name FROM elections e LEFT JOIN districts d ON d.id=e.target_district_id LEFT JOIN mandals m ON m.id=e.target_mandal_id WHERE NOT EXISTS (SELECT 1 FROM election_mandals em WHERE em.election_id=e.id) ORDER BY e.id LIMIT 1')->fetch();
if ($existing) {
    $duplicateRecord = $record;
    $duplicateRecord['election_name'] = $existing['election_name']; $duplicateRecord['election_year'] = (string) $existing['election_year'];
    $duplicateRecord['target_district'] = $existing['district_name'] ?? ''; $duplicateRecord['target_mandal'] = $existing['mandal_name'] ?? '';
    $duplicateRecord['target_village'] = $existing['target_village_name'] ?? '';
    [$duplicateErrors] = bulkElectionErrorsForRecord($duplicateRecord, $positions, $options);
    if (!in_array('An election with this name, year, and target area already exists.', $duplicateErrors, true)) throw new RuntimeException('Existing election duplicates must be rejected.');
}

$transactionTest = $record;
$transactionTest['election_name'] .= ' insert rollback';
if ($ordinaryPosition) $transactionTest['position_reservations'] = $ordinaryPosition['code'] . '=SC';
$transactionNormalized = validateBulkElectionRecord($transactionTest, $positions, $options);
$mptcTestName = null;
$pdo->beginTransaction();
try {
    insertBulkElectionRecord($transactionNormalized, $positions, $pdo);
    $find = $pdo->prepare('SELECT id,status FROM elections WHERE election_name=:name AND election_year=:year');
    $find->execute(['name'=>$transactionNormalized['election_name'],'year'=>$transactionNormalized['election_year']]);
    $inserted = $find->fetch();
    if (!$inserted || $inserted['status'] !== 'ACTIVE') throw new RuntimeException('Bulk insert did not create an active election.');
    if ($ordinaryPosition) {
        $reservationCount = $pdo->prepare('SELECT COUNT(*) FROM election_reservations WHERE election_id=:id AND position_id=:position_id AND reservation_category="SC"');
        $reservationCount->execute(['id'=>$inserted['id'],'position_id'=>$ordinaryPosition['id']]);
        if ((int) $reservationCount->fetchColumn() !== 1) throw new RuntimeException('Bulk insert did not save the position reservation.');
    }
    if ($seat) {
        $mptcInsert = $record;
        $mptcInsert['election_name'] .= ' MPTC insert rollback';
        $mptcTestName = $mptcInsert['election_name'];
        $mptcInsert['target_district'] = $seat['district_name']; $mptcInsert['target_mandal'] = $seat['mandal_name'];
        $mptcInsert['mptc_reservations'] = $seat['name'] . '=SC';
        $mptcNormalized = validateBulkElectionRecord($mptcInsert, $positions, $options);
        insertBulkElectionRecord($mptcNormalized, $positions, $pdo);
        $mptcFind = $pdo->prepare('SELECT id FROM elections WHERE election_name=:name AND election_year=:year');
        $mptcFind->execute(['name'=>$mptcNormalized['election_name'],'year'=>$mptcNormalized['election_year']]);
        $mptcElectionId = $mptcFind->fetchColumn();
        $areaReservation = $pdo->prepare('SELECT COUNT(*) FROM election_area_reservations WHERE election_id=:id AND area_type="MPTC" AND reservation_category="SC"');
        $areaReservation->execute(['id'=>$mptcElectionId]);
        if ((int) $areaReservation->fetchColumn() !== 1) throw new RuntimeException('Bulk insert did not save the MPTC seat reservation.');
    }
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
$rollbackCheck = $pdo->prepare('SELECT COUNT(*) FROM elections WHERE election_name=:ordinary OR election_name=:mptc');
$rollbackCheck->execute(['ordinary'=>$transactionTest['election_name'],'mptc'=>$mptcTestName ?? '']);
if ((int) $rollbackCheck->fetchColumn() !== 0) throw new RuntimeException('Rollback smoke test left election rows in the database.');

$sameElectionKey = $valid;
$sameElectionKey['election_name'] = strtolower($sameElectionKey['election_name']);
if (bulkRowKey($valid) !== bulkRowKey($sameElectionKey)) throw new RuntimeException('Within-file duplicate key must normalize election-name case.');
echo "Bulk election database validation smoke checks passed; no election rows were inserted.\n";

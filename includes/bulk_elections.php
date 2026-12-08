<?php
require_once __DIR__ . '/../vendor/autoload.php';

use OpenSpout\Reader\Common\Creator\ReaderEntityFactory;
use OpenSpout\Writer\Common\Creator\WriterEntityFactory;

const BULK_ELECTION_MAX_BYTES = 5242880;
const BULK_ELECTION_MAX_ROWS = 200;
const BULK_ELECTION_BATCH_TTL = 3600;

function bulkElectionHeaders(array $positions): array
{
    return [
        'election_name',
        'election_year',
        'position_type',
        'nomination_deadline',
        'target_district',
        'target_mandal',
        'target_village',
        'position_reservations',
        'mptc_reservations',
        'notification_message',
    ];
}

function bulkElectionTempDirectory(): string
{
    $path = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'enomination_bulk_' . substr(hash('sha256', __DIR__), 0, 12);
    if (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) {
        throw new RuntimeException('Bulk upload storage is unavailable.');
    }
    return $path;
}

function bulkElectionSpreadsheetRows(string $path): array
{
    $reader = ReaderEntityFactory::createXLSXReader();
    $reader->setShouldPreserveEmptyRows(true);
    $reader->setShouldFormatDates(false);
    $reader->open($path);
    try {
        $sheets = $reader->getSheetIterator();
        $sheets->rewind();
        if (!$sheets->valid()) {
            throw new RuntimeException('The Excel file has no worksheet.');
        }
        $sheet = $sheets->current();
        $rows = [];
        $physicalRow = 0;
        $nonEmptyRows = 0;
        foreach ($sheet->getRowIterator() as $row) {
            $physicalRow++;
            $values = array_map(static function ($cell): string {
                $value = $cell->getValue();
                if ($value instanceof DateTimeInterface) return $value->format('Y-m-d H:i:s');
                return trim((string) ($value ?? ''));
            }, $row->getCells());
            if (!$values || count(array_filter($values, static fn($v) => $v !== '')) === 0) {
                $rows[] = ['excel_row' => $physicalRow, 'values' => []];
                continue;
            }
            if ($physicalRow > 1 && ++$nonEmptyRows > BULK_ELECTION_MAX_ROWS) throw new RuntimeException('The file exceeds the 200 election row limit.');
            $rows[] = ['excel_row' => $physicalRow, 'values' => $values];
        }
        if (!$rows || !$rows[0]['values']) {
            throw new RuntimeException('The Excel file must contain a header row.');
        }
        return $rows;
    } finally {
        $reader->close();
    }
}

function bulkElectionNormalizeSpreadsheetRows(array $rows, array $expectedHeaders): array
{
    if (!$rows || empty($rows[0]['values'])) {
        throw new RuntimeException('The Excel file must contain a header row.');
    }

    $headers = array_map(static fn($value) => strtolower(trim((string) $value)), $rows[0]['values']);
    while ($headers && end($headers) === '') array_pop($headers);
    $hasIndexColumn = isset($headers[0]) && $headers[0] === 'index';
    if ($hasIndexColumn) array_shift($headers);

    $legacyHeaders = $expectedHeaders;
    array_splice($legacyHeaders, 2, 1);
    $hasLegacyPositionType = $headers === $legacyHeaders;

    if ($headers !== $expectedHeaders && !$hasLegacyPositionType) {
        throw new RuntimeException(
            'Template columns do not match. Expected this header row in order: '
            . implode(', ', $expectedHeaders)
            . ' (or the older format without position_type: '
            . implode(', ', $legacyHeaders)
            . '). Download a fresh Excel template and use its exact header row/order.'
        );
    }

    if ($hasIndexColumn || $hasLegacyPositionType) {
        foreach ($rows as $rowIndex => &$row) {
            if (!$row['values']) continue;
            if ($hasIndexColumn) array_shift($row['values']);
            if ($hasLegacyPositionType) {
                if ($rowIndex === 0) {
                    $row['values'] = $expectedHeaders;
                } else {
                    array_splice($row['values'], 2, 0, ['']);
                    $row['values'] = array_pad($row['values'], count($expectedHeaders), '');
                }
            }
        }
        unset($row);
    }

    return $rows;
}

function bulkElectionResolveArea(array $record): array
{
    $pdo = db();
    $districtName = trim((string) ($record['target_district'] ?? ''));
    $mandalName = trim((string) ($record['target_mandal'] ?? ''));
    $villageName = trim((string) ($record['target_village'] ?? ''));
    if (mb_strlen($villageName) > 120) throw new RuntimeException('Target village name must be 120 characters or fewer.');
    $districtId = null;
    $mandalId = null;
    if ($districtName === '' && ($mandalName !== '' || $villageName !== '')) {
        throw new RuntimeException('Target district is required when a target mandal or village is provided.');
    }
    if ($districtName !== '') {
        $stmt = $pdo->prepare('SELECT id FROM districts WHERE district_name = :name');
        $stmt->execute(['name' => $districtName]);
        $districtId = $stmt->fetchColumn();
        if (!$districtId) throw new RuntimeException('Target district was not found: ' . $districtName . '.');
        $districtId = (int) $districtId;
    }
    if ($mandalName !== '') {
        $stmt = $pdo->prepare('SELECT id FROM mandals WHERE mandal_name = :name AND district_id = :district_id');
        $stmt->execute(['name' => $mandalName, 'district_id' => $districtId]);
        $mandalId = $stmt->fetchColumn();
        if (!$mandalId) throw new RuntimeException('Target mandal was not found in the selected district: ' . $mandalName . '.');
        $mandalId = (int) $mandalId;
    }
    if ($villageName !== '') {
        if ($mandalId === null) throw new RuntimeException('Target mandal is required when a target village is provided.');
        $count = $pdo->prepare('SELECT COUNT(*) FROM villages WHERE mandal_id = :mandal_id');
        $count->execute(['mandal_id' => $mandalId]);
        $check = (int) $count->fetchColumn() > 0
            ? $pdo->prepare('SELECT COUNT(*) FROM villages WHERE mandal_id = :mandal_id AND village_name = :name')
            : $pdo->prepare('SELECT COUNT(*) FROM gram_panchayats WHERE mandal_id = :mandal_id AND panchayat_name = :name');
        $check->execute(['mandal_id' => $mandalId, 'name' => $villageName]);
        if ((int) $check->fetchColumn() === 0) throw new RuntimeException('Target village does not belong to the selected mandal.');
    }
    return [$districtId, $mandalId, $villageName === '' ? null : $villageName];
}

function validateBulkElectionRecord(array $record, array $positions, array $reservationOptions): array
{
    $name = trim((string) ($record['election_name'] ?? ''));
    $yearRaw = trim((string) ($record['election_year'] ?? ''));
    $year = filter_var($yearRaw, FILTER_VALIDATE_INT);
    $message = trim((string) ($record['notification_message'] ?? ''));
    if ($name === '' || mb_strlen($name) > 120) throw new RuntimeException('Election name is required and must be 120 characters or fewer.');
    if ($year === false || $year < 1900 || $year > 2200) throw new RuntimeException('Election year must be between 1900 and 2200.');
    if (mb_strlen($message) > 1000) throw new RuntimeException('Notification message must be 1000 characters or fewer.');
    [$districtId, $mandalId, $villageName] = bulkElectionResolveArea($record);

    $deadlineText = trim((string) ($record['nomination_deadline'] ?? ''));
    $normalizedDeadline = str_replace('T', ' ', $deadlineText);
    $deadline = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $normalizedDeadline);
    $dateErrors = DateTimeImmutable::getLastErrors();
    if (!$deadline || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) || $deadline->format('Y-m-d H:i:s') !== $normalizedDeadline) {
        throw new RuntimeException('Nomination deadline must use YYYY-MM-DD HH:MM:SS format.');
    }
    $future = db()->prepare('SELECT CAST(:deadline AS DATETIME) > NOW()');
    $future->execute(['deadline' => $deadline->format('Y-m-d H:i:s')]);
    if (!(bool) $future->fetchColumn()) throw new RuntimeException('Nomination deadline must be in the future.');

    $codes = [];
    foreach ($positions as $position) $codes[(string) $position['code']] = (int) $position['id'];
    $reservations = [];
    $positionReservations = trim((string) ($record['position_reservations'] ?? ''));
    $positionsByCode = [];
    foreach ($positions as $position) {
        $positionsByCode[(string) $position['code']] = $position;
    }
    $positionType = trim((string) ($record['position_type'] ?? ''));
    if (
        $positionType !== ''
        && (
            !isset($positionsByCode[$positionType])
            || !in_array($positionType, ['ZPTC', 'MPTC', 'GRAM_SARPANCH', 'WARD_MEMBER'], true)
        )
    ) {
        throw new RuntimeException('Unsupported election position type: ' . $positionType . '.');
    }
    if (
        $villageName !== null
        && $positionType !== ''
        && !in_array($positionType, ['GRAM_SARPANCH', 'WARD_MEMBER'], true)
    ) {
        throw new RuntimeException('Village-targeted elections are only available for Gram Sarpanch and Ward Member positions.');
    }
    $seenPositionCodes = [];
    if ($positionReservations !== '') {
        foreach (explode(';', $positionReservations) as $entry) {
            $parts = array_map('trim', explode('=', $entry, 2));
            if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
                throw new RuntimeException('Position reservations must use CODE=CATEGORY pairs separated by semicolons.');
            }
            [$code, $category] = $parts;
            if (!isset($positionsByCode[$code])) throw new RuntimeException('Unknown reservation position code: ' . $code . '.');
            if (isset($seenPositionCodes[$code])) throw new RuntimeException('Position reservation is repeated for ' . $positionsByCode[$code]['name'] . '.');
            $seenPositionCodes[$code] = true;
            if ($positionType !== '' && $code !== $positionType) throw new RuntimeException('Position reservations must match the released election position type.');
            if (!isset($reservationOptions[$category])) throw new RuntimeException('Invalid reservation category for ' . $positionsByCode[$code]['name'] . '.');
            if (in_array($code, ['MPTC', 'WARD_MEMBER'], true)) continue;
            $position = $positionsByCode[$code];
            if ($villageName !== null && $code !== 'GRAM_SARPANCH') throw new RuntimeException('Village targets can reserve Gram Sarpanch only.');
            $reservations[(int) $position['id']] = $category;
        }
    }

    $mptcReservations = [];
    $mptcText = trim((string) ($record['mptc_reservations'] ?? ''));
    if ($mptcText !== '') {
        if (!isset($codes['MPTC'])) throw new RuntimeException('MPTC position is not configured.');
        if ($positionType !== '' && $positionType !== 'MPTC') throw new RuntimeException('MPTC seat reservations require an MPTC election release.');
        if ($mandalId === null) throw new RuntimeException('Target mandal is required for MPTC seat reservations.');
        foreach (explode(';', $mptcText) as $entry) {
            $parts = array_map('trim', explode('=', $entry, 2));
            if (count($parts) !== 2 || $parts[0] === '' || !isset($reservationOptions[$parts[1]])) throw new RuntimeException('MPTC reservations must use Seat name=Category pairs separated by semicolons.');
            $seat = db()->prepare('SELECT id FROM mptc_constituencies WHERE mandal_id = :mandal_id AND name = :seat_name');
            $seat->execute(['mandal_id' => $mandalId, 'seat_name' => $parts[0]]);
            $seatId = $seat->fetchColumn();
            if (!$seatId) throw new RuntimeException('MPTC seat was not found in the selected mandal: ' . $parts[0] . '.');
            $seatId = (int) $seatId;
            if (isset($mptcReservations[$seatId])) throw new RuntimeException('MPTC seat reservation is repeated for ' . $parts[0] . '.');
            $mptcReservations[$seatId] = $parts[1];
        }
    }
    return [
        'election_name' => $name,
        'election_year' => (int) $year,
        'position_id' => $positionType === '' ? null : $codes[$positionType],
        'target_district_id' => $districtId,
        'target_mandal_id' => $mandalId,
        'target_village_name' => $villageName,
        'notification_message' => $message,
        'nomination_deadline' => $deadline->format('Y-m-d H:i:s'),
        'reservations' => $reservations,
        'mptc_reservations' => $mptcReservations,
    ];
}

function bulkRowKey(array $row): string
{
    return mb_strtolower(trim($row['election_name'])) . '|' . $row['election_year'] . '|' . ($row['target_district_id'] ?? '') . '|' . ($row['target_mandal_id'] ?? '') . '|' . mb_strtolower((string) ($row['target_village_name'] ?? '')) . '|' . ($row['position_id'] ?? '');
}

function bulkElectionErrorsForRecord(array $record, array $positions, array $reservationOptions): array
{
    try {
        $valid = validateBulkElectionRecord($record, $positions, $reservationOptions);
        $duplicate = db()->prepare(
            'SELECT e.id FROM elections e WHERE e.election_name = :name AND e.election_year = :year
             AND e.target_district_id <=> :district AND e.target_mandal_id <=> :mandal AND e.target_village_name <=> :village
             AND (e.position_id IS NULL OR :candidate_position_id IS NULL OR e.position_id = :existing_position_id)
             AND (e.target_district_id IS NOT NULL OR e.target_mandal_id IS NOT NULL OR e.target_village_name IS NOT NULL
                  OR NOT EXISTS (SELECT 1 FROM election_mandals legacy WHERE legacy.election_id = e.id)) LIMIT 1'
        );
        $duplicate->execute(['name'=>$valid['election_name'],'year'=>$valid['election_year'],'district'=>$valid['target_district_id'],'mandal'=>$valid['target_mandal_id'],'village'=>$valid['target_village_name'],'candidate_position_id'=>$valid['position_id'],'existing_position_id'=>$valid['position_id']]);
        if ($duplicate->fetchColumn()) throw new RuntimeException('An election with this name, year, and target area already exists.');
        return [[], $valid];
    } catch (PDOException $e) {
        error_log('Bulk election database validation failed: ' . $e->getMessage());
        return [['This row could not be validated because of a database error.'], null];
    } catch (RuntimeException $e) {
        return [[$e->getMessage()], null];
    } catch (Throwable $e) {
        error_log('Bulk election row validation failed: ' . $e->getMessage());
        return [['This row could not be validated because of a server error.'], null];
    }
}

function insertBulkElectionRecord(array $record, array $positions, ?PDO $connection = null): void
{
    $pdo = $connection ?? db();
    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) $pdo->beginTransaction();
    try {
        $duplicate = $pdo->prepare(
            'SELECT e.id FROM elections e WHERE e.election_name = :election_name AND e.election_year = :election_year
             AND e.target_district_id <=> :target_district_id AND e.target_mandal_id <=> :target_mandal_id
             AND e.target_village_name <=> :target_village_name
             AND (e.position_id IS NULL OR :candidate_position_id IS NULL OR e.position_id = :existing_position_id)
             AND (e.target_district_id IS NOT NULL OR e.target_mandal_id IS NOT NULL OR e.target_village_name IS NOT NULL
                  OR NOT EXISTS (SELECT 1 FROM election_mandals legacy WHERE legacy.election_id = e.id))
             LIMIT 1 FOR UPDATE'
        );
        $duplicate->execute([
            'election_name' => $record['election_name'], 'election_year' => $record['election_year'],
            'target_district_id' => $record['target_district_id'], 'target_mandal_id' => $record['target_mandal_id'],
            'target_village_name' => $record['target_village_name'],
            'candidate_position_id' => $record['position_id'], 'existing_position_id' => $record['position_id'],
        ]);
        if ($duplicate->fetchColumn()) throw new RuntimeException('An election with this name, year, and target area already exists.');
        $insert = $pdo->prepare("INSERT INTO elections (election_name,election_year,position_id,target_district_id,target_mandal_id,target_village_name,notification_message,nomination_deadline,status) VALUES (:election_name,:election_year,:position_id,:target_district_id,:target_mandal_id,:target_village_name,:notification_message,:nomination_deadline,'ACTIVE')");
        $insert->execute(array_intersect_key($record, array_flip(['election_name','election_year','position_id','target_district_id','target_mandal_id','target_village_name','notification_message','nomination_deadline'])));
        $electionId = (int) $pdo->lastInsertId();
        if ($record['reservations']) {
            $stmt = $pdo->prepare('INSERT INTO election_reservations (election_id,position_id,reservation_category) VALUES (:election_id,:position_id,:reservation_category)');
            foreach ($record['reservations'] as $positionId => $category) $stmt->execute(['election_id'=>$electionId,'position_id'=>$positionId,'reservation_category'=>$category]);
        }
        if ($record['mptc_reservations']) {
            $mptcId = null;
            foreach ($positions as $position) if ($position['code'] === 'MPTC') $mptcId = (int) $position['id'];
            $stmt = $pdo->prepare("INSERT INTO election_area_reservations (election_id,position_id,area_type,area_id,reservation_category) VALUES (:election_id,:position_id,'MPTC',:area_id,:reservation_category)");
            foreach ($record['mptc_reservations'] as $areaId => $category) $stmt->execute(['election_id'=>$electionId,'position_id'=>$mptcId,'area_id'=>$areaId,'reservation_category'=>$category]);
        }
        if ($ownsTransaction) $pdo->commit();
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function writeBulkElectionWorkbook(string $path, array $headers, array $rows): void
{
    $writer = WriterEntityFactory::createWriterFromFile($path);
    $writer->openToFile($path);
    try {
        $writer->addRow(WriterEntityFactory::createRowFromArray($headers));
        foreach ($rows as $row) $writer->addRow(WriterEntityFactory::createRowFromArray($row));
    } finally {
        $writer->close();
    }
}

function writeBulkElectionTemplate(string $path, array $headers, array $reservationOptions): void
{
    $writer = WriterEntityFactory::createWriterFromFile($path);
    $writer->openToFile($path);
    try {
        $writer->getCurrentSheet()->setName('Elections');
        $writer->addRow(WriterEntityFactory::createRowFromArray($headers));
        $instructions = $writer->addNewSheetAndMakeItCurrent();
        $instructions->setName('Instructions');
        $writer->addRow(WriterEntityFactory::createRowFromArray(['Column', 'How to fill it']));
        $writer->addRow(WriterEntityFactory::createRowFromArray(['election_name', 'Required. Up to 120 characters.']));
        $writer->addRow(WriterEntityFactory::createRowFromArray(['election_year', 'Required. Whole number from 1900 to 2200.']));
        $writer->addRow(WriterEntityFactory::createRowFromArray(['position_type', 'Optional. Enter ZPTC, MPTC, GRAM_SARPANCH, or WARD_MEMBER to scope this release to one position type. Leave blank for all position types.']));
        $writer->addRow(WriterEntityFactory::createRowFromArray(['nomination_deadline', 'Required. Text must use YYYY-MM-DD HH:MM:SS; Excel date-formatted cells are normalized to this format. Deadline must be in the future.']));
        $writer->addRow(WriterEntityFactory::createRowFromArray(['target_district / target_mandal / target_village', 'Optional. Use exact names from the application. A mandal requires its district; a village requires its district and mandal.']));
        $writer->addRow(WriterEntityFactory::createRowFromArray(['position_reservations', 'Optional. Use POSITION_CODE=CATEGORY pairs separated by semicolons, for example POSITION_CODE=SC; POSITION_CODE=GENERAL_WOMEN.']));
        $writer->addRow(WriterEntityFactory::createRowFromArray(['mptc_reservations', 'Optional. Requires a target mandal. Use Seat name=Category pairs separated by semicolons, for example Seat name=SC; Seat name=OBC.']));
        $writer->addRow(WriterEntityFactory::createRowFromArray(['notification_message', 'Optional. Up to 1000 characters.']));
        $writer->addRow(WriterEntityFactory::createRowFromArray(['Reservation categories', implode(', ', array_keys($reservationOptions))]));
        $writer->addRow(WriterEntityFactory::createRowFromArray(['Important', 'Keep the Elections sheet header names and order unchanged. Leave optional values blank when not used.']));
    } finally {
        $writer->close();
    }
}


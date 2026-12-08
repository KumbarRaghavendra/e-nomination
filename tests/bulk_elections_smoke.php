<?php
require_once __DIR__ . '/../includes/bulk_elections.php';
use OpenSpout\Reader\Common\Creator\ReaderEntityFactory;

function expectBulk(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$positions = [
    ['id' => 1, 'code' => 'ZPTC', 'name' => 'ZPTC'],
    ['id' => 2, 'code' => 'MPTC', 'name' => 'MPTC Member'],
    ['id' => 3, 'code' => 'GRAM_SARPANCH', 'name' => 'Gram Sarpanch'],
    ['id' => 4, 'code' => 'WARD_MEMBER', 'name' => 'Ward Member'],
];
$headers = bulkElectionHeaders($positions);
$expectedHeaders = [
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
expectBulk($headers === $expectedHeaders, 'Bulk template headers must match the current workbook format and exact order.');

$temp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bulk_elections_smoke_' . bin2hex(random_bytes(6)) . '.xlsx';
$template = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bulk_elections_template_' . bin2hex(random_bytes(6)) . '.xlsx';
try {
    writeBulkElectionTemplate($template, $headers, ['GENERAL' => 'General', 'SC' => 'SC', 'GENERAL_WOMEN' => 'General Women']);
    $reader = ReaderEntityFactory::createXLSXReader();
    $reader->open($template);
    try {
        $sheets = $reader->getSheetIterator();
        $sheets->rewind();
        $sheet = $sheets->current();
        foreach ($sheet->getRowIterator() as $templateHeader) break;
        $templateHeaders = array_map(static fn($cell) => (string) $cell->getValue(), $templateHeader->getCells());
        expectBulk($templateHeaders === $headers, 'Generated template must use the expected election field order.');
    } finally {
        $reader->close();
    }
    unset($reader, $sheet, $templateHeader);
    gc_collect_cycles();

    writeBulkElectionWorkbook($temp, $headers, []);
    $headerOnly = bulkElectionSpreadsheetRows($temp);
    expectBulk($headerOnly[0]['values'] === $expectedHeaders, 'A header-only template must preserve the attached workbook header order.');

    $first = array_fill(0, 10, '');
    $first[0] = 'Example election';
    $first[1] = '2028';
    $first[2] = 'MPTC';
    $first[3] = '2028-12-31 10:00:00';
    $rows = [
        $first,
        array_fill(0, 10, ''),
        array_merge($first, ['']),
    ];
    writeBulkElectionWorkbook($temp, $headers, array_map(static fn($values) => array_values($values), $rows));
    $parsed = bulkElectionSpreadsheetRows($temp);
    expectBulk($parsed[0]['values'] === $headers, 'Workbook round trip must preserve the template headers.');
    expectBulk($parsed[2]['values'] === [], 'Parser must preserve an empty spreadsheet row.');
    expectBulk($parsed[3]['excel_row'] === 4, 'Parser must preserve physical Excel row numbers across blank rows.');
    expectBulk($parsed[3]['values'][0] === 'Example election', 'Parser must retain election row values.');
    expectBulk($parsed[3]['values'][3] === '2028-12-31 10:00:00', 'Parser must preserve seconds in election deadlines.');

    $indexedHeaders = array_merge(['index'], $headers);
    writeBulkElectionWorkbook($temp, $indexedHeaders, [array_merge(['1'], $first)]);
    $indexedRows = bulkElectionNormalizeSpreadsheetRows(bulkElectionSpreadsheetRows($temp), $headers);
    expectBulk($indexedRows[0]['values'] === $headers, 'Leading index header must be removed before validating workbook columns.');
    expectBulk($indexedRows[1]['values'] === $first, 'Leading index value must be ignored when normalizing election rows.');
    expectBulk($indexedRows[1]['excel_row'] === 2, 'Index column normalization must preserve physical Excel row numbers.');

    $legacyHeaders = $headers;
    array_splice($legacyHeaders, 2, 1);
    $legacyHeaders = array_merge(['index'], $legacyHeaders);
    $legacyRow = $first;
    array_splice($legacyRow, 2, 1);
    $legacyRow = array_merge(['0'], $legacyRow);
    writeBulkElectionWorkbook($temp, $legacyHeaders, [$legacyRow]);
    $legacyRows = bulkElectionNormalizeSpreadsheetRows(bulkElectionSpreadsheetRows($temp), $headers);
    expectBulk($legacyRows[0]['values'] === $headers, 'Legacy headers without position_type must normalize to the current header row.');
    expectBulk($legacyRows[1]['values'] === array_merge(array_slice($first, 0, 2), [''], array_slice($first, 3)), 'Legacy election rows must receive a blank position_type.');
    expectBulk($legacyRows[1]['values'][2] === '', 'Legacy rows must default to all-position releases.');
    echo "Bulk election workbook smoke checks passed.\n";
} finally {
    if (is_file($temp)) unlink($temp);
    if (is_file($template)) unlink($template);
}


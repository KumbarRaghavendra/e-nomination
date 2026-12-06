<?php
require_once __DIR__ . '/../includes/bulk_elections.php';
use OpenSpout\Reader\XLSX\Reader as XLSXReader;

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
expectBulk(count($headers) === 9, 'Bulk template must have the same nine conceptual fields as the manual release form.');
expectBulk($headers[6] === 'position_reservations' && $headers[7] === 'mptc_reservations', 'Reservation sections must stay grouped into their two manual-form columns.');

$temp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bulk_elections_smoke_' . bin2hex(random_bytes(6)) . '.xlsx';
$template = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bulk_elections_template_' . bin2hex(random_bytes(6)) . '.xlsx';
try {
    writeBulkElectionTemplate($template, $headers, ['GENERAL' => 'General', 'SC' => 'SC', 'GENERAL_WOMEN' => 'General Women']);
    $reader = new XLSXReader();
    $reader->open($template);
    try {
        $sheet = $reader->getSheetIterator()->current();
        foreach ($sheet->getRowIterator() as $templateHeader) break;
        $templateHeaders = array_map(static fn($cell) => (string) $cell->getValue(), $templateHeader->getCells());
        expectBulk($templateHeaders === $headers, 'Generated template must use the same nine grouped fields as the manual form.');
    } finally {
        $reader->close();
    }
    unset($reader, $sheet, $templateHeader);
    gc_collect_cycles();

    $first = array_fill(0, 9, '');
    $first[0] = 'Example election';
    $first[1] = '2028';
    $first[2] = '2028-12-31 10:00';
    $rows = [
        $first,
        array_fill(0, 9, ''),
        array_merge($first, ['']),
    ];
    writeBulkElectionWorkbook($temp, $headers, array_map(static fn($values) => array_values($values), $rows));
    $parsed = bulkElectionSpreadsheetRows($temp);
    expectBulk($parsed[0]['values'] === $headers, 'Workbook round trip must preserve the template headers.');
    expectBulk($parsed[2]['values'] === [], 'Parser must preserve an empty spreadsheet row.');
    expectBulk($parsed[3]['excel_row'] === 4, 'Parser must preserve physical Excel row numbers across blank rows.');
    expectBulk($parsed[3]['values'][0] === 'Example election', 'Parser must retain election row values.');
    echo "Bulk election workbook smoke checks passed.\n";
} finally {
    if (is_file($temp)) unlink($temp);
    if (is_file($template)) unlink($template);
}


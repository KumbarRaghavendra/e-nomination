<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/bulk_elections.php';
requireAdminLogin();

function bulkJson(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function bulkRequireCsrf(): void
{
    $submitted = $_POST['csrf'] ?? '';
    if (!is_string($submitted) || !hash_equals($_SESSION['csrf_token'] ?? '', $submitted)) {
        throw new RuntimeException('Security token expired. Refresh the page and try again.');
    }
}

function bulkBatch(string $id): array
{
    $batch = $_SESSION['bulk_election_batches'][$id] ?? null;
    if (!is_array($batch) || ($batch['admin_id'] ?? null) !== (int) (currentAdmin()['id'] ?? 0) || ($batch['expires'] ?? 0) < time()) {
        unset($_SESSION['bulk_election_batches'][$id]);
        throw new RuntimeException('This upload session expired. Upload the file again.');
    }
    return $batch;
}

function bulkDownloadReport(array $batch, string $batchId): never
{
    $temp = bulkElectionTempDirectory() . DIRECTORY_SEPARATOR . 'report_' . bin2hex(random_bytes(8)) . '.xlsx';
    $headers = array_merge($batch['headers'], ['Validation errors', 'Release result']);
    $rows = [];
    foreach ($batch['rows'] as $entry) {
        if (!$entry['errors']) continue;
        $rows[] = array_merge($entry['values'], [implode(' | ', $entry['errors']), $entry['released'] ? 'Released' : ($entry['result'] ?? 'Not released')]);
    }
    writeBulkElectionWorkbook($temp, $headers, $rows);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="failed_elections_' . $batchId . '.xlsx"');
    header('Content-Length: ' . filesize($temp));
    readfile($temp);
    @unlink($temp);
    exit;
}

$action = (string) ($_POST['action'] ?? $_GET['action'] ?? '');
try {
    if ($action === 'template' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $headers = bulkElectionHeaders(fetchPositions());
        $temp = bulkElectionTempDirectory() . DIRECTORY_SEPARATOR . 'template_' . bin2hex(random_bytes(8)) . '.xlsx';
        writeBulkElectionTemplate($temp, $headers, electionReservationOptions());
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="election_upload_template.xlsx"');
        header('Content-Length: ' . filesize($temp));
        readfile($temp);
        @unlink($temp);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') bulkJson(['error' => 'Unsupported request.'], 405);
    bulkRequireCsrf();

    if ($action === 'validate') {
        if (!isset($_FILES['bulk_election_file']) || !is_array($_FILES['bulk_election_file'])) throw new RuntimeException('Choose an Excel file first.');
        $file = $_FILES['bulk_election_file'];
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('The file upload failed. Please choose the Excel file again.');
        if (!is_uploaded_file($file['tmp_name'] ?? '') || (int) $file['size'] < 1 || (int) $file['size'] > BULK_ELECTION_MAX_BYTES) throw new RuntimeException('Excel file must be smaller than 5 MB.');
        $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if ($extension !== 'xlsx' || !in_array($mime, ['application/zip', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/octet-stream'], true)) {
            throw new RuntimeException('Upload a valid .xlsx workbook. Legacy .xls files are not supported.');
        }
        $sourceRows = bulkElectionSpreadsheetRows($file['tmp_name']);
        $positions = fetchPositions();
        $expected = bulkElectionHeaders($positions);
        $headerValues = array_map(static fn($v) => strtolower(trim((string) $v)), $sourceRows[0]['values']);
        while ($headerValues && end($headerValues) === '') array_pop($headerValues);
        $headers = $headerValues;
        if ($headers !== $expected) throw new RuntimeException('Template columns do not match. Download a fresh Excel template and use its exact header row/order.');
        $seen = [];
        $rows = [];
        foreach (array_slice($sourceRows, 1) as $sourceRow) {
            $values = $sourceRow['values'];
            if (!$values) continue;
            $extraCells = array_slice($values, count($expected));
            $hasExtraCells = count(array_filter($extraCells, static fn($v) => trim((string) $v) !== '')) > 0;
            $values = array_pad(array_slice($values, 0, count($expected)), count($expected), '');
            $record = array_combine($expected, $values);
            [$errors, $normalized] = $hasExtraCells
                ? [['This row has values beyond the template columns.'], null]
                : bulkElectionErrorsForRecord($record, $positions, electionReservationOptions());
            if (!$errors) {
                $key = bulkRowKey($normalized);
                if (isset($seen[$key])) $errors[] = 'Duplicate election in this upload (same election name, year, and target area).';
                else $seen[$key] = true;
            }
            $rows[] = ['excel_row' => $sourceRow['excel_row'], 'values' => $values, 'record' => $record, 'normalized' => $normalized, 'errors' => $errors, 'released' => false, 'result' => 'Not released'];
        }
        $batchId = bin2hex(random_bytes(16));
        foreach (($_SESSION['bulk_election_batches'] ?? []) as $existingId => $existingBatch) {
            if (!is_array($existingBatch) || ($existingBatch['expires'] ?? 0) < time()) {
                unset($_SESSION['bulk_election_batches'][$existingId]);
            }
        }
        while (count($_SESSION['bulk_election_batches'] ?? []) >= 5) {
            array_shift($_SESSION['bulk_election_batches']);
        }
        $_SESSION['bulk_election_batches'][$batchId] = [
            'admin_id' => (int) (currentAdmin()['id'] ?? 0), 'expires' => time() + BULK_ELECTION_BATCH_TTL,
            'headers' => $expected, 'rows' => $rows,
        ];
        bulkJson(['batch_id'=>$batchId,'valid_count'=>count(array_filter($rows, static fn($r) => !$r['errors'])),'invalid_count'=>count(array_filter($rows, static fn($r) => (bool) $r['errors'])),'rows'=>array_map(static fn($r) => ['excel_row'=>$r['excel_row'],'election_name'=>$r['record']['election_name'] ?? '', 'errors'=>$r['errors']], $rows)]);
    }

    $batchId = (string) ($_POST['batch_id'] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/', $batchId)) throw new RuntimeException('Upload session is invalid. Upload the file again.');
    $batch = bulkBatch($batchId);

    if ($action === 'report') bulkDownloadReport($batch, $batchId);

    if ($action === 'release') {
        $positions = fetchPositions();
        $reservationOptions = electionReservationOptions();
        foreach ($batch['rows'] as &$entry) {
            if ($entry['errors'] || $entry['released']) continue;
            [$errors, $normalized] = bulkElectionErrorsForRecord($entry['record'], $positions, $reservationOptions);
            if ($errors) {
                $entry['errors'] = $errors;
                $entry['result'] = 'Validation changed before release';
                continue;
            }
            try {
                insertBulkElectionRecord($normalized, $positions);
                $entry['released'] = true;
                $entry['result'] = 'Released';
            } catch (PDOException $e) {
                error_log('Bulk election row release database failure: ' . $e->getMessage());
                $entry['errors'] = ['This row could not be released because of a database error.'];
                $entry['result'] = 'Release failed';
            } catch (RuntimeException $e) {
                $entry['errors'] = [$e->getMessage()];
                $entry['result'] = 'Release failed';
            } catch (Throwable $e) {
                error_log('Bulk election row release failed: ' . $e->getMessage());
                $entry['errors'] = ['This row could not be released because of a server error.'];
                $entry['result'] = 'Release failed';
            }
        }
        unset($entry);
        $batch['expires'] = time() + BULK_ELECTION_BATCH_TTL;
        $_SESSION['bulk_election_batches'][$batchId] = $batch;
        bulkJson(['released_count'=>count(array_filter($batch['rows'], static fn($r) => $r['released'])),'failed_count'=>count(array_filter($batch['rows'], static fn($r) => !$r['released'])),'rows'=>array_map(static fn($r) => ['excel_row'=>$r['excel_row'],'election_name'=>$r['record']['election_name'] ?? '', 'errors'=>$r['errors'],'released'=>$r['released']],$batch['rows'])]);
    }
    bulkJson(['error'=>'Unknown action.'], 400);
} catch (Throwable $e) {
    if (!$e instanceof RuntimeException || $e instanceof PDOException) {
        error_log('Bulk election operation failed: ' . $e->getMessage());
    }
    if ($action === 'template' || $action === 'report') {
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        echo $e instanceof RuntimeException && !$e instanceof PDOException ? $e->getMessage() : 'The requested file could not be generated.';
        exit;
    }
    bulkJson(['error'=>$e instanceof RuntimeException && !$e instanceof PDOException ? $e->getMessage() : 'The bulk election request could not be completed.'], 400);
}

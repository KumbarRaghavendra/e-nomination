<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';

$documentId = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT d.id, d.original_name, d.stored_name, d.mime_type, n.user_id, n.party_id, n.nomination_type, n.status FROM nomination_documents d JOIN nominations n ON n.id = d.nomination_id WHERE d.id = :id LIMIT 1');
$stmt->execute(['id' => $documentId]);
$document = $stmt->fetch();

$user = currentUser();
$partyAdmin = currentPartyAdmin();
$policeOfficer = currentPoliceOfficer();
$policeAccess = false;
if ($document && $policeOfficer) {
    $policeAccessQuery = db()->prepare(
        'SELECT COUNT(*)
         FROM police_reviews pr
         JOIN police_stations ps ON ps.id = pr.police_station_id
         WHERE pr.nomination_id = (
             SELECT n.id FROM nomination_documents d
             JOIN nominations n ON n.id = d.nomination_id
             WHERE d.id = :document_id
         )
           AND pr.police_station_id = :station_id
           AND ps.is_active = 1'
    );
    $policeAccessQuery->execute([
        'document_id' => $documentId,
        'station_id' => $policeOfficer['station_id'],
    ]);
    $policeAccess = (int) $policeAccessQuery->fetchColumn() === 1;
}
$isAuthorized = $document && (
    ($user && (int) $document['user_id'] === (int) $user['id'])
    || ($document['status'] !== 'DRAFT' && (
        currentAdmin()
        || $policeAccess
        || ($partyAdmin
            && $document['nomination_type'] === 'party'
            && (int) $document['party_id'] === (int) $partyAdmin['party_id'])
    ))
);

if (!$isAuthorized) {
    http_response_code(404);
    exit('Document not found.');
}

$storedName = (string) $document['stored_name'];
if (!preg_match('/\A[a-f0-9]{32}\.(pdf|jpg|png)\z/', $storedName)) {
    error_log('Invalid stored nomination document name for document ID ' . $documentId);
    http_response_code(404);
    exit('Document not found.');
}

$filePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'nomination_documents' . DIRECTORY_SEPARATOR . $storedName;
if (!is_file($filePath) || !is_readable($filePath)) {
    http_response_code(404);
    exit('Document not found.');
}

$allowedMimeTypes = ['application/pdf', 'image/jpeg', 'image/png'];
$mimeType = (string) $document['mime_type'];
if (!in_array($mimeType, $allowedMimeTypes, true)) {
    error_log('Invalid MIME type for nomination document ID ' . $documentId);
    http_response_code(404);
    exit('Document not found.');
}

$safeName = str_replace(["\r", "\n", '"'], '', basename(str_replace('\\', '/', (string) $document['original_name'])));
$inline = ($_GET['inline'] ?? '') === '1';
header('Content-Type: ' . $mimeType);
header('Content-Length: ' . (string) filesize($filePath));
$disposition = $inline ? 'inline' : 'attachment';
header('Content-Disposition: ' . $disposition . '; filename="document-' . $documentId . '.' . pathinfo($storedName, PATHINFO_EXTENSION) . '"; filename*=UTF-8\'\'' . rawurlencode($safeName));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
readfile($filePath);
exit;

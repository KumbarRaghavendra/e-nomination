<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

function saveCandidateNominationDraft(array $post, array $files, int $userId, ?int $draftId, string $forcedType, array &$storedUploadPaths): int
{
    $nominationType = $forcedType !== '' ? $forcedType : trim($post['nomination_type'] ?? '');
    if ($nominationType !== '' && !in_array($nominationType, ['independent', 'party'], true)) {
        throw new RuntimeException('Please choose a valid nomination type.');
    }

    $casteCategory = trim($post['caste_category'] ?? '');
    if ($casteCategory !== '' && !in_array($casteCategory, ['General', 'SC', 'ST', 'OBC'], true)) {
        throw new RuntimeException('Please select a valid caste category.');
    }

    $fieldLengths = [
        'candidate_name' => 120, 'gender' => 30, 'mobile' => 20, 'email' => 120,
        'aadhaar_ref' => 50, 'address' => 255, 'native_village' => 120,
    ];
    $values = [];
    foreach ($fieldLengths as $field => $maxLength) {
        $value = trim($post[$field] ?? '');
        $characterCount = preg_match_all('/./us', $value, $characters);
        if ($characterCount === false || $characterCount > $maxLength) {
            throw new RuntimeException('Please shorten the ' . str_replace('_', ' ', $field) . ' field.');
        }
        $values[$field] = $value !== '' ? $value : null;
    }
    $dob = trim($post['dob'] ?? '');
    if ($dob !== '') {
        $parsedDob = DateTime::createFromFormat('!Y-m-d', $dob);
        if (!$parsedDob || $parsedDob->format('Y-m-d') !== $dob) {
            throw new RuntimeException('Please enter a valid date of birth.');
        }
    }
    $values['dob'] = $dob !== '' ? $dob : null;

    $idFields = ['election_id' => 'elections', 'district_id' => 'districts', 'mandal_id' => 'mandals', 'position_id' => 'positions'];
    foreach ($idFields as $field => $table) {
        $id = (int) ($post[$field] ?? 0);
        if ($id > 0) {
            $check = db()->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE id = :id');
            $check->execute(['id' => $id]);
            if ((int) $check->fetchColumn() !== 1) {
                throw new RuntimeException('Please choose a valid ' . str_replace('_id', '', str_replace('_', ' ', $field)) . '.');
            }
            $values[$field] = $id;
        } else {
            $values[$field] = null;
        }
    }

    $partyId = $nominationType === 'party' ? (int) ($post['party_id'] ?? 0) : 0;
    if ($partyId > 0) {
        $partyCheck = db()->prepare('SELECT COUNT(*) FROM parties WHERE id = :id AND is_active = 1');
        $partyCheck->execute(['id' => $partyId]);
        if ((int) $partyCheck->fetchColumn() !== 1) {
            throw new RuntimeException('Please choose an active recognized political party.');
        }
    }
    $values['party_id'] = $partyId > 0 ? $partyId : null;
    $values['nomination_type'] = $nominationType !== '' ? $nominationType : null;
    $values['caste_category'] = $casteCategory !== '' ? $casteCategory : null;
    $values['constituency_id'] = null;
    $values['gram_panchayat_id'] = null;
    $values['ward_id'] = null;

    $positionCode = null;
    if ($values['position_id'] !== null) {
        $positionQuery = db()->prepare('SELECT code FROM positions WHERE id = :id');
        $positionQuery->execute(['id' => $values['position_id']]);
        $positionCode = $positionQuery->fetchColumn();
    }
    $areaId = (int) ($post['area_id'] ?? 0);
    $areaColumn = [
        'ZPTC' => 'constituency_id',
        'MPTC' => 'constituency_id',
        'GRAM_SARPANCH' => 'gram_panchayat_id',
        'WARD_MEMBER' => 'ward_id',
    ][$positionCode] ?? null;
    if ($areaColumn && $areaId > 0) {
        $values[$areaColumn] = $areaId;
    }

    $validatedUploads = validateNominationUploads($files, false);
    $uploadDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'nomination_documents';
    if ($validatedUploads && !is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0750, true) && !is_dir($uploadDirectory)) {
        throw new RuntimeException('Document storage is unavailable. Please contact the election administrator.');
    }
    foreach ($validatedUploads as $type => &$upload) {
        $storedName = bin2hex(random_bytes(16)) . '.' . $upload['extension'];
        $storedPath = $uploadDirectory . DIRECTORY_SEPARATOR . $storedName;
        if (!move_uploaded_file($upload['tmp_name'], $storedPath)) {
            throw new RuntimeException('Unable to store ' . strtolower(nominationDocumentLabel($type)) . '. Please try again.');
        }
        $storedUploadPaths[] = $storedPath;
        $upload['stored_name'] = $storedName;
    }
    unset($upload);

    $pdo = db();
    $replacedFiles = [];
    $pdo->beginTransaction();
    try {
        if ($draftId !== null) {
            $lock = $pdo->prepare("SELECT id FROM nominations WHERE id = :id AND user_id = :user_id AND status = 'DRAFT' FOR UPDATE");
            $lock->execute(['id' => $draftId, 'user_id' => $userId]);
            if (!$lock->fetchColumn()) {
                throw new RuntimeException('This draft is no longer available. Please start a new nomination.');
            }
        }

        $columns = [
            'nomination_type', 'election_id', 'district_id', 'mandal_id', 'position_id',
            'constituency_id', 'gram_panchayat_id', 'ward_id', 'party_id', 'candidate_name',
            'dob', 'gender', 'mobile', 'email', 'aadhaar_ref', 'address', 'native_village', 'caste_category',
        ];
        if ($draftId === null) {
            $insertValues = ['user_id' => $userId, 'status' => 'DRAFT', 'verification_summary' => '', 'reason' => 'Draft saved'];
            foreach ($columns as $column) {
                $insertValues[$column] = $values[$column] ?? null;
            }
            $insertColumns = array_keys($insertValues);
            $sql = 'INSERT INTO nominations (' . implode(', ', $insertColumns) . ', created_at, updated_at) VALUES (:' . implode(', :', $insertColumns) . ', NOW(), NOW())';
            $pdo->prepare($sql)->execute($insertValues);
            $draftId = (int) $pdo->lastInsertId();
        } else {
            $updates = [];
            foreach ($columns as $column) {
                $updates[] = $column . ' = :' . $column;
            }
            $values['id'] = $draftId;
            $values['user_id'] = $userId;
            $sql = "UPDATE nominations SET " . implode(', ', $updates) . ", status = 'DRAFT', verification_summary = '', reason = 'Draft saved', updated_at = NOW() WHERE id = :id AND user_id = :user_id AND status = 'DRAFT'";
            $pdo->prepare($sql)->execute($values);
        }

        $existingDocument = $pdo->prepare('SELECT stored_name FROM nomination_documents WHERE nomination_id = :nomination_id AND document_type = :document_type FOR UPDATE');
        $updateDocument = $pdo->prepare('UPDATE nomination_documents SET original_name = :original_name, stored_name = :stored_name, mime_type = :mime_type, file_size = :file_size WHERE nomination_id = :nomination_id AND document_type = :document_type');
        $insertDocument = $pdo->prepare('INSERT INTO nomination_documents (nomination_id, document_type, original_name, stored_name, mime_type, file_size) VALUES (:nomination_id, :document_type, :original_name, :stored_name, :mime_type, :file_size)');
        foreach ($validatedUploads as $type => $upload) {
            $existingDocument->execute(['nomination_id' => $draftId, 'document_type' => $type]);
            $oldName = $existingDocument->fetchColumn();
            $documentValues = [
                'nomination_id' => $draftId,
                'document_type' => $type,
                'original_name' => $upload['original_name'],
                'stored_name' => $upload['stored_name'],
                'mime_type' => $upload['mime_type'],
                'file_size' => $upload['file_size'],
            ];
            if ($oldName !== false) {
                $updateDocument->execute($documentValues);
                $replacedFiles[] = $oldName;
            } else {
                $insertDocument->execute($documentValues);
            }
        }
        $invalidateVerifiedOtp = $pdo->prepare(
            'UPDATE nomination_email_otps
             SET used_at = NOW(), resend_after = NOW()
             WHERE user_id = :user_id
               AND verified_at IS NOT NULL
               AND used_at IS NULL'
        );
        $invalidateVerifiedOtp->execute(['user_id' => $userId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    foreach ($replacedFiles as $oldName) {
        $oldPath = $uploadDirectory . DIRECTORY_SEPARATOR . basename($oldName);
        removeStoredFiles([$oldPath]);
    }
    return $draftId;
}

$draftId = isset($_GET['draft_id']) ? (int) $_GET['draft_id'] : null;
$draft = null;
if ($draftId !== null && $draftId > 0) {
    $draftQuery = db()->prepare("SELECT * FROM nominations WHERE id = :id AND user_id = :user_id AND status = 'DRAFT' LIMIT 1");
    $draftQuery->execute(['id' => $draftId, 'user_id' => currentUser()['id']]);
    $draft = $draftQuery->fetch();
    if (!$draft) {
        setFlash('That draft could not be found.', 'danger');
        redirect('/public/dashboard.php');
    }
} else {
    $draftId = null;
}
$formValues = $draft ?: [];
$savedDocuments = [];
if ($draft) {
    $formValues['area_id'] = $draft['constituency_id'] ?: ($draft['gram_panchayat_id'] ?: $draft['ward_id']);
    $savedDocumentsQuery = db()->prepare('SELECT id, document_type, original_name FROM nomination_documents WHERE nomination_id = :nomination_id');
    $savedDocumentsQuery->execute(['nomination_id' => $draftId]);
    foreach ($savedDocumentsQuery->fetchAll() as $savedDocument) {
        $savedDocuments[$savedDocument['document_type']] = [
            'id' => (int) $savedDocument['id'],
            'original_name' => $savedDocument['original_name'],
        ];
    }
}

$elections = fetchElections();
$districts = fetchDistricts();
$parties = fetchParties();
$positions = fetchPositions();
$profileCategoryQuery = db()->prepare('SELECT caste_category FROM users WHERE id = :user_id LIMIT 1');
$profileCategoryQuery->execute(['user_id' => currentUser()['id']]);
$profileCasteCategory = $profileCategoryQuery->fetchColumn();
$hasProfileCasteCategory = $profileCasteCategory !== false && $profileCasteCategory !== null && $profileCasteCategory !== '';
$flow = $_GET['flow'] ?? '';
$forcedNominationType = ['normal' => 'independent', 'party' => 'party'][$flow] ?? '';
$storedUploadPaths = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formValues = array_merge($formValues, $_POST);
    try {
        verifyCsrf();
        if (($_POST['action'] ?? '') === 'save_draft') {
            $postedDraftId = (int) ($_POST['draft_id'] ?? 0);
            $draftId = $postedDraftId > 0 ? $postedDraftId : null;
            $draftId = saveCandidateNominationDraft($_POST, $_FILES, (int) currentUser()['id'], $draftId, $forcedNominationType, $storedUploadPaths);
            setFlash('Draft saved. You can return to it from your dashboard.', 'success');
            redirect('/public/new_nomination.php?draft_id=' . $draftId);
        }
        $postedDraftId = (int) ($_POST['draft_id'] ?? 0);
        $draftId = $postedDraftId > 0 ? $postedDraftId : null;
        $existingDraftDocuments = [];
        if ($draftId !== null) {
            $draftCheck = db()->prepare("SELECT id FROM nominations WHERE id = :id AND user_id = :user_id AND status = 'DRAFT' LIMIT 1");
            $draftCheck->execute(['id' => $draftId, 'user_id' => currentUser()['id']]);
            if (!$draftCheck->fetchColumn()) {
                throw new RuntimeException('This draft is no longer available. Please start a new nomination.');
            }
            $documentQuery = db()->prepare('SELECT document_type, stored_name FROM nomination_documents WHERE nomination_id = :nomination_id');
            $documentQuery->execute(['nomination_id' => $draftId]);
            foreach ($documentQuery->fetchAll() as $document) {
                $existingDraftDocuments[$document['document_type']] = $document['stored_name'];
            }
        }
        $nominationType = $forcedNominationType !== '' ? $forcedNominationType : ($_POST['nomination_type'] ?? '');
        $electionId = (int) ($_POST['election_id'] ?? 0);
        $districtId = (int) ($_POST['district_id'] ?? 0);
        $mandalId = (int) ($_POST['mandal_id'] ?? 0);
        $positionId = (int) ($_POST['position_id'] ?? 0);
        $areaId = (int) ($_POST['area_id'] ?? 0);
        $partyId = $nominationType === 'party' && isset($_POST['party_id']) ? (int) $_POST['party_id'] : null;
        $casteCategory = trim($_POST['caste_category'] ?? '');

        if (!in_array($nominationType, ['independent', 'party'], true)) {
            throw new RuntimeException('Please choose a valid nomination type.');
        }
        if (!in_array($casteCategory, ['General', 'SC', 'ST', 'OBC'], true)) {
            throw new RuntimeException('Please select a valid caste category.');
        }

        $profileCategory = db()->prepare('SELECT caste_category FROM users WHERE id = :user_id LIMIT 1');
        $profileCategory->execute(['user_id' => currentUser()['id']]);
        $savedCasteCategory = $profileCategory->fetchColumn();
        if ($savedCasteCategory === false || $savedCasteCategory === null || $savedCasteCategory === '') {
            throw new RuntimeException('Set your caste category on your candidate dashboard before submitting a nomination.');
        }
        if ($casteCategory !== $savedCasteCategory) {
            throw new RuntimeException('The caste category must match the one saved on your candidate profile.');
        }

        foreach (['candidate_name', 'dob', 'gender', 'mobile', 'email', 'aadhaar_ref', 'address', 'native_village'] as $field) {
            if (empty($_POST[$field])) {
                throw new RuntimeException('Please fill all required candidate information.');
            }
        }

        if ($electionId <= 0 || $districtId <= 0 || $mandalId <= 0 || $positionId <= 0 || $areaId <= 0) {
            throw new RuntimeException('Please select a valid election, district, mandal, position and area.');
        }

        if (!array_filter($elections, static fn(array $election): bool => (int) $election['id'] === $electionId)) {
            throw new RuntimeException('This election is not accepting nominations.');
        }

        $mandalCheck = db()->prepare('SELECT COUNT(*) FROM mandals WHERE id = :mandal_id AND district_id = :district_id');
        $mandalCheck->execute(['mandal_id' => $mandalId, 'district_id' => $districtId]);
        if ((int) $mandalCheck->fetchColumn() !== 1) {
            throw new RuntimeException('Please select a mandal within the selected district.');
        }
        if (!isElectionAvailableForMandal($electionId, $districtId, $mandalId)) {
            throw new RuntimeException('This election is not available in the selected district and mandal. Choose an area included in the election notification.');
        }

        $candidateName = trim($_POST['candidate_name']);
        $dob = $_POST['dob'];
        $gender = trim($_POST['gender']);
        $mobile = trim($_POST['mobile']);
        $email = strtolower(trim($_POST['email']));
        $aadhaarRef = trim($_POST['aadhaar_ref']);
        $address = trim($_POST['address']);
        $nativeVillage = trim($_POST['native_village']);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid email address.');
        }
        $aadhaarRecordQuery = db()->prepare(
            'SELECT aadhaar_ref, email
             FROM dummy_aadhaar_records
             WHERE LOWER(TRIM(aadhaar_ref)) = LOWER(TRIM(:aadhaar_ref))
             LIMIT 1'
        );
        $aadhaarRecordQuery->execute(['aadhaar_ref' => $aadhaarRef]);
        $aadhaarRecord = $aadhaarRecordQuery->fetch();
        if (
            !$aadhaarRecord
            || trim((string) $aadhaarRecord['email']) === ''
            || !hash_equals(strtolower(trim((string) $aadhaarRecord['email'])), $email)
        ) {
            throw new RuntimeException('The candidate email must match the email registered for this Aadhaar/reference number.');
        }
        $canonicalAadhaarRef = (string) $aadhaarRecord['aadhaar_ref'];
        $nominationOtpQuery = db()->prepare(
            'SELECT id
             FROM nomination_email_otps
             WHERE user_id = :user_id
               AND aadhaar_ref = :aadhaar_ref
               AND email = :email
               AND verified_at IS NOT NULL
               AND used_at IS NULL
               AND expires_at > NOW()
             LIMIT 1'
        );
        $nominationOtpQuery->execute([
            'user_id' => (int) currentUser()['id'],
            'aadhaar_ref' => $canonicalAadhaarRef,
            'email' => $email,
        ]);
        $nominationOtpId = (int) $nominationOtpQuery->fetchColumn();
        if ($nominationOtpId <= 0) {
            throw new RuntimeException('Verify the OTP sent to the email registered for this Aadhaar/reference number before submitting.');
        }

        $stationQuery = db()->prepare(
            'SELECT id
             FROM police_stations
             WHERE district_id = :district_id
               AND mandal_id = :mandal_id
               AND is_active = 1
             ORDER BY id ASC
             LIMIT 2'
        );
        $stationQuery->execute([
            'district_id' => $districtId,
            'mandal_id' => $mandalId,
        ]);
        $matchingStations = $stationQuery->fetchAll(PDO::FETCH_COLUMN);
        if (count($matchingStations) !== 1) {
            throw new RuntimeException(count($matchingStations) === 0
                ? 'No active police station is configured for the selected mandal. Please contact the election administrator.'
                : 'More than one active police station is configured for the selected mandal. Please contact the election administrator.');
        }
        $policeStationId = (int) $matchingStations[0];

        $position = db()->prepare('SELECT code FROM positions WHERE id = :id LIMIT 1');
        $position->execute(['id' => $positionId]);
        $positionCode = $position->fetchColumn();
        if (!in_array($positionCode, ['ZPTC', 'MPTC', 'GRAM_SARPANCH', 'WARD_MEMBER'], true)) {
            throw new RuntimeException('Please select a valid election position.');
        }

        $isLocalBodyPosition = in_array($positionCode, ['GRAM_SARPANCH', 'WARD_MEMBER'], true);
        if ($isLocalBodyPosition && $nominationType === 'party') {
            throw new RuntimeException('Party nominations are not available for Gram Panchayat Sarpanch or Ward Member positions. Choose a different position or select Normal Nomination.');
        }
        if ($nominationType === 'party') {
            if (!$partyId || $partyId <= 0) {
                throw new RuntimeException('Please select a recognized political party.');
            }
            $partyCheck = db()->prepare('SELECT COUNT(*) FROM parties WHERE id = :party_id AND is_active = 1');
            $partyCheck->execute(['party_id' => $partyId]);
            if ((int) $partyCheck->fetchColumn() !== 1) {
                throw new RuntimeException('Please select an active recognized political party.');
            }
        }

        $constituencyId = null; $gramPanchayatId = null; $wardId = null;
        if (in_array($positionCode, ['ZPTC', 'MPTC'], true)) {
            $constituencyId = $areaId;
        } elseif ($positionCode === 'GRAM_SARPANCH') {
            $gramPanchayatId = $areaId;
        } else {
            $wardId = $areaId;
        }

        if ($positionCode === 'GRAM_SARPANCH') {
            $villageCheck = db()->prepare('SELECT COUNT(*) FROM villages WHERE mandal_id = :mandal_id');
            $villageCheck->execute(['mandal_id' => $mandalId]);
            $areaSql = (int) $villageCheck->fetchColumn() > 0
                ? 'SELECT COUNT(*) FROM (SELECT MIN(id) AS id FROM villages WHERE mandal_id = :mandal_id GROUP BY village_name) village_positions WHERE id = :area_id'
                : 'SELECT COUNT(*) FROM gram_panchayats WHERE id = :area_id AND mandal_id = :mandal_id';
            $areaParams = ['area_id' => $areaId, 'mandal_id' => $mandalId];
        } elseif ($positionCode === 'WARD_MEMBER') {
            $villageWardCheck = db()->prepare('SELECT COUNT(*) FROM villages WHERE mandal_id = :mandal_id AND ward_no IS NOT NULL');
            $villageWardCheck->execute(['mandal_id' => $mandalId]);
            $areaSql = (int) $villageWardCheck->fetchColumn() > 0
                ? 'SELECT COUNT(*) FROM villages WHERE id = :area_id AND mandal_id = :mandal_id AND ward_no IS NOT NULL'
                : 'SELECT COUNT(*) FROM wards w JOIN gram_panchayats gp ON gp.id = w.gram_panchayat_id WHERE w.id = :area_id AND gp.mandal_id = :mandal_id';
            $areaParams = ['area_id' => $areaId, 'mandal_id' => $mandalId];
        } else {
            $areaQueries = [
                'ZPTC' => ['SELECT COUNT(*) FROM zptc_constituencies WHERE id = :area_id AND mandal_id = :mandal_id', ['area_id' => $areaId, 'mandal_id' => $mandalId]],
                'MPTC' => ['SELECT COUNT(*) FROM mptc_constituencies WHERE id = :area_id AND mandal_id = :mandal_id', ['area_id' => $areaId, 'mandal_id' => $mandalId]],
            ];
            [$areaSql, $areaParams] = $areaQueries[$positionCode];
        }
        $areaCheck = db()->prepare($areaSql);
        $areaCheck->execute($areaParams);
        if ((int) $areaCheck->fetchColumn() !== 1) {
            throw new RuntimeException('Please select a valid area for the chosen position and mandal.');
        }
        $selectedContestVillageName = candidateContestVillageName($positionCode, $mandalId, $areaId);
        if (!isElectionAvailableForMandal($electionId, $districtId, $mandalId, $positionId, $areaId)) {
            throw new RuntimeException('This election is not available for the selected position area.');
        }

        $validatedUploads = validateNominationUploads($_FILES, false);
        foreach (array_keys(nominationDocumentRequirements()) as $documentType) {
            $storedName = $existingDraftDocuments[$documentType] ?? '';
            $storedPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'nomination_documents' . DIRECTORY_SEPARATOR . basename($storedName);
            if (!isset($validatedUploads[$documentType]) && ($storedName === '' || !is_file($storedPath))) {
                throw new RuntimeException('Please upload ' . nominationDocumentLabel($documentType) . '.');
            }
        }
        $uploadDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'nomination_documents';
        if ($validatedUploads && !is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0750, true) && !is_dir($uploadDirectory)) {
            throw new RuntimeException('Document storage is unavailable. Please contact the election administrator.');
        }

        foreach ($validatedUploads as $type => &$upload) {
            $storedName = bin2hex(random_bytes(16)) . '.' . $upload['extension'];
            $storedPath = $uploadDirectory . DIRECTORY_SEPARATOR . $storedName;
            if (!move_uploaded_file($upload['tmp_name'], $storedPath)) {
                throw new RuntimeException('Unable to store ' . strtolower(nominationDocumentLabel($type)) . '. Please try again.');
            }
            $storedUploadPaths[] = $storedPath;
            $upload['stored_name'] = $storedName;
        }
        unset($upload);

        $pdo = db();
        $replacedDocumentNames = [];
        $pdo->beginTransaction();
        try {
            $lockedOtp = $pdo->prepare(
                'SELECT id
                 FROM nomination_email_otps
                 WHERE id = :id
                   AND user_id = :user_id
                   AND aadhaar_ref = :aadhaar_ref
                   AND email = :email
                   AND verified_at IS NOT NULL
                   AND used_at IS NULL
                   AND expires_at > NOW()
                 LIMIT 1
                 FOR UPDATE'
            );
            $lockedOtp->execute([
                'id' => $nominationOtpId,
                'user_id' => (int) currentUser()['id'],
                'aadhaar_ref' => $canonicalAadhaarRef,
                'email' => $email,
            ]);
            if (!$lockedOtp->fetchColumn()) {
                throw new RuntimeException('Your email verification expired. Request and verify a new OTP before submitting.');
            }

            $lockedProfile = $pdo->prepare('SELECT caste_category FROM users WHERE id = :user_id LIMIT 1 FOR UPDATE');
            $lockedProfile->execute(['user_id' => currentUser()['id']]);
            if ($lockedProfile->fetchColumn() !== $casteCategory) {
                throw new RuntimeException('The caste category must match the one saved on your candidate profile.');
            }

            $lockedCasteCertificate = $pdo->prepare(
                'SELECT caste_category
                 FROM caste_certificates
                 WHERE LOWER(TRIM(aadhaar_number)) = LOWER(TRIM(:aadhaar_number))
                 LIMIT 1
                 FOR UPDATE'
            );
            $lockedCasteCertificate->execute(['aadhaar_number' => $canonicalAadhaarRef]);
            $verifiedCasteCategory = $lockedCasteCertificate->fetchColumn();
            if ($verifiedCasteCategory === false || $verifiedCasteCategory === null) {
                throw new RuntimeException('No caste certificate record was found for this Aadhaar/reference number. Please contact the election administrator.');
            }
            if ((string) $verifiedCasteCategory !== $casteCategory) {
                throw new RuntimeException('The caste category does not match the caste certificate recorded for this Aadhaar/reference number.');
            }

            $lockedStation = $pdo->prepare(
                'SELECT ps.id
                 FROM police_stations ps
                 WHERE ps.id = :station_id
                   AND ps.is_active = 1
                   AND ps.district_id = :district_id
                   AND ps.mandal_id = :mandal_id
                 LIMIT 1
                 FOR UPDATE'
            );
            $lockedStation->execute([
                'station_id' => $policeStationId,
                'district_id' => $districtId,
                'mandal_id' => $mandalId,
            ]);
            if (!$lockedStation->fetchColumn()) {
                throw new RuntimeException('The police station for the selected mandal is unavailable. Please contact the election administrator.');
            }

            $openElection = $pdo->prepare(
                "SELECT elections.id FROM elections
                 LEFT JOIN election_area_deadlines area_deadline
                   ON area_deadline.election_id = elections.id
                  AND area_deadline.position_id = :deadline_position_id
                  AND area_deadline.area_id = :deadline_area_id
                 WHERE id = :election_id
                   AND status = 'ACTIVE'
                   AND (
                       COALESCE(area_deadline.nomination_deadline, elections.nomination_deadline) IS NULL
                       OR COALESCE(area_deadline.nomination_deadline, elections.nomination_deadline) > NOW()
                   )
                   AND (target_district_id IS NULL OR target_district_id = :target_district_id)
                   AND (target_mandal_id IS NULL OR target_mandal_id = :target_mandal_id)
                   AND (target_village_name IS NULL OR target_village_name <=> :selected_village_name)
                   AND (elections.position_id IS NULL OR elections.position_id = :selected_position_id)
                   AND (
                       NOT EXISTS (
                           SELECT 1 FROM election_mandals scoped
                           WHERE scoped.election_id = elections.id
                       )
                       OR EXISTS (
                           SELECT 1
                           FROM election_mandals target
                           JOIN mandals target_mandal ON target_mandal.id = target.mandal_id
                           WHERE target.election_id = elections.id
                             AND target.mandal_id = :legacy_mandal_id
                             AND target_mandal.district_id = :legacy_district_id
                       )
                   )
                 LIMIT 1
                 FOR UPDATE"
            );
            $openElection->execute([
                'election_id' => $electionId,
                'deadline_position_id' => $positionId,
                'deadline_area_id' => $areaId,
                'target_district_id' => $districtId,
                'target_mandal_id' => $mandalId,
                'selected_village_name' => $selectedContestVillageName,
                'selected_position_id' => $positionId,
                'legacy_mandal_id' => $mandalId,
                'legacy_district_id' => $districtId,
            ]);
            if (!$openElection->fetchColumn()) {
                throw new RuntimeException('This election is no longer available for the selected area.');
            }

            $reservationQuery = $pdo->prepare(
                'SELECT reservation_category
                 FROM election_reservations
                 WHERE election_id = :election_id AND position_id = :position_id
                 FOR UPDATE'
            );
            $reservationQuery->execute([
                'election_id' => $electionId,
                'position_id' => $positionId,
            ]);
            $reservation = $reservationQuery->fetchColumn();
            $reservation = $reservation === false ? null : (string) $reservation;
            if ($positionCode === 'MPTC') {
                $mptcReservation = fetchElectionAreaReservation(
                    $electionId,
                    $positionId,
                    'MPTC',
                    $areaId
                );
                if ($mptcReservation !== null) {
                    $reservation = $mptcReservation;
                }
            }
            if (!isCandidateEligibleForElectionReservation($reservation, $casteCategory, $gender)) {
                throw new RuntimeException(
                    'This position is reserved for ' . electionReservationLabel((string) $reservation)
                    . '. Your caste category and gender do not meet the reservation requirements.'
                );
            }

            $areaColumn = [
                'ZPTC' => 'constituency_id',
                'MPTC' => 'constituency_id',
                'GRAM_SARPANCH' => 'gram_panchayat_id',
                'WARD_MEMBER' => 'ward_id',
            ][$positionCode];
            $duplicateNomination = $pdo->prepare(
                'SELECT id
                 FROM nominations
                 WHERE election_id = :election_id
                   AND position_id = :position_id
                   AND status <> \'DRAFT\'
                   AND (user_id = :user_id OR LOWER(TRIM(aadhaar_ref)) = LOWER(TRIM(:aadhaar_ref)))
                   AND ' . $areaColumn . ' = :area_id
                 LIMIT 1'
            );
            $duplicateNomination->execute([
                'election_id' => $electionId,
                'position_id' => $positionId,
                'user_id' => currentUser()['id'],
                'aadhaar_ref' => $aadhaarRef,
                'area_id' => $areaId,
            ]);
            if ($duplicateNomination->fetchColumn()) {
                throw new RuntimeException('You have already submitted a nomination for this position in this area for the selected election.');
            }

            $nominationValues = [
                'user_id' => currentUser()['id'],
                'nomination_type' => $nominationType,
                'election_id' => $electionId,
                'district_id' => $districtId,
                'mandal_id' => $mandalId,
                'position_id' => $positionId,
                'constituency_id' => $constituencyId,
                'gram_panchayat_id' => $gramPanchayatId,
                'ward_id' => $wardId,
                'party_id' => $partyId,
                'candidate_name' => $candidateName,
                'dob' => $dob,
                'gender' => $gender,
                'mobile' => $mobile,
                'email' => $email,
                'aadhaar_ref' => $aadhaarRef,
                'address' => $address,
                'native_village' => $nativeVillage,
                'caste_category' => $casteCategory,
                'status' => 'SUBMITTED',
                'verification_summary' => 'Pending verification',
                'reason' => 'Submitted for verification',
            ];
            if ($draftId !== null) {
                $lockDraft = $pdo->prepare("SELECT id FROM nominations WHERE id = :id AND user_id = :user_id AND status = 'DRAFT' FOR UPDATE");
                $lockDraft->execute(['id' => $draftId, 'user_id' => currentUser()['id']]);
                if (!$lockDraft->fetchColumn()) {
                    throw new RuntimeException('This draft is no longer available. Please start a new nomination.');
                }
                $updateNomination = $pdo->prepare(
                    "UPDATE nominations SET nomination_type = :nomination_type, election_id = :election_id,
                     district_id = :district_id, mandal_id = :mandal_id, position_id = :position_id,
                     constituency_id = :constituency_id, gram_panchayat_id = :gram_panchayat_id, ward_id = :ward_id,
                     party_id = :party_id, candidate_name = :candidate_name, dob = :dob, gender = :gender,
                     mobile = :mobile, email = :email, aadhaar_ref = :aadhaar_ref, address = :address,
                     native_village = :native_village, caste_category = :caste_category, status = :status,
                     verification_summary = :verification_summary, reason = :reason, updated_at = NOW()
                     WHERE id = :id AND user_id = :owner_id AND status = 'DRAFT'"
                );
                $updateValues = $nominationValues;
                $updateValues['id'] = $draftId;
                $updateValues['owner_id'] = currentUser()['id'];
                $updateNomination->execute($updateValues);
                $nominationId = $draftId;
            } else {
                $stmt = $pdo->prepare('INSERT INTO nominations (user_id, nomination_type, election_id, district_id, mandal_id, position_id, constituency_id, gram_panchayat_id, ward_id, party_id, candidate_name, dob, gender, mobile, email, aadhaar_ref, address, native_village, caste_category, status, verification_summary, reason, created_at, updated_at) VALUES (:user_id, :nomination_type, :election_id, :district_id, :mandal_id, :position_id, :constituency_id, :gram_panchayat_id, :ward_id, :party_id, :candidate_name, :dob, :gender, :mobile, :email, :aadhaar_ref, :address, :native_village, :caste_category, :status, :verification_summary, :reason, NOW(), NOW())');
                $stmt->execute($nominationValues);
                $nominationId = (int) $pdo->lastInsertId();
            }
            $documentExists = $pdo->prepare('SELECT stored_name FROM nomination_documents WHERE nomination_id = :nomination_id AND document_type = :document_type FOR UPDATE');
            $documentUpdate = $pdo->prepare('UPDATE nomination_documents SET original_name = :original_name, stored_name = :stored_name, mime_type = :mime_type, file_size = :file_size WHERE nomination_id = :nomination_id AND document_type = :document_type');
            $documentInsert = $pdo->prepare('INSERT INTO nomination_documents (nomination_id, document_type, original_name, stored_name, mime_type, file_size) VALUES (:nomination_id, :document_type, :original_name, :stored_name, :mime_type, :file_size)');
            foreach ($validatedUploads as $type => $upload) {
                $documentValues = [
                    'nomination_id' => $nominationId,
                    'document_type' => $type,
                    'original_name' => $upload['original_name'],
                    'stored_name' => $upload['stored_name'],
                    'mime_type' => $upload['mime_type'],
                    'file_size' => $upload['file_size'],
                ];
                $documentExists->execute(['nomination_id' => $nominationId, 'document_type' => $type]);
                $oldName = $documentExists->fetchColumn();
                if ($oldName !== false) {
                    $documentUpdate->execute($documentValues);
                    $replacedDocumentNames[] = $oldName;
                } else {
                    $documentInsert->execute($documentValues);
                }
            }
            addStatusHistory($nominationId, 'DRAFT', 'SUBMITTED', currentUser()['name'], 'Nomination submitted.');
            $automatedChecksPassed = runVerification($nominationId);
            if ($automatedChecksPassed) {
                $policeReview = $pdo->prepare(
                    "INSERT INTO police_reviews (nomination_id, police_station_id, status, requested_at)
                     VALUES (:nomination_id, :police_station_id, 'PENDING', NOW())"
                );
                $policeReview->execute([
                    'nomination_id' => $nominationId,
                    'police_station_id' => $policeStationId,
                ]);
            }
            $consumeOtp = $pdo->prepare('UPDATE nomination_email_otps SET used_at = NOW() WHERE id = :id AND used_at IS NULL');
            $consumeOtp->execute(['id' => $nominationOtpId]);
            if ($consumeOtp->rowCount() !== 1) {
                throw new RuntimeException('Your email verification could not be confirmed. Request and verify a new OTP before submitting.');
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        foreach ($replacedDocumentNames ?? [] as $oldName) {
            removeStoredFiles([dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'nomination_documents' . DIRECTORY_SEPARATOR . basename($oldName)]);
        }
        $storedUploadPaths = [];
        setFlash(
            $automatedChecksPassed
                ? 'Nomination submitted and forwarded to the assigned police station after passing the automated checks.'
                : 'Nomination submitted but was not forwarded to the police station because the identity or panchayat dues checks did not pass or need review.',
            'success'
        );
        redirect('/public/tracking.php');
    } catch (PDOException $e) {
        removeStoredFiles($storedUploadPaths);
        error_log('Nomination submission failed: ' . $e->getMessage());
        setFlash('Your nomination could not be saved. Please review your details and try again.', 'danger');
    } catch (RuntimeException $e) {
        removeStoredFiles($storedUploadPaths);
        setFlash($e->getMessage(), 'danger');
    } catch (Throwable $e) {
        removeStoredFiles($storedUploadPaths);
        error_log('Unexpected nomination submission failure: ' . $e->getMessage());
        setFlash('Your nomination could not be submitted. Please try again.', 'danger');
    }
}

$nominationOtpVerified = false;
$savedAadhaarRef = trim((string) ($formValues['aadhaar_ref'] ?? ''));
$savedCandidateEmail = strtolower(trim((string) ($formValues['email'] ?? '')));
if ($savedAadhaarRef !== '' && filter_var($savedCandidateEmail, FILTER_VALIDATE_EMAIL)) {
    $savedOtpQuery = db()->prepare(
        'SELECT otp.id
         FROM nomination_email_otps otp
         JOIN dummy_aadhaar_records aadhaar ON aadhaar.aadhaar_ref = otp.aadhaar_ref
         WHERE otp.user_id = :user_id
           AND LOWER(TRIM(aadhaar.aadhaar_ref)) = LOWER(TRIM(:aadhaar_ref))
           AND LOWER(TRIM(aadhaar.email)) = :registry_email
           AND otp.email = :otp_email
           AND otp.verified_at IS NOT NULL
           AND otp.used_at IS NULL
           AND otp.expires_at > NOW()
         LIMIT 1'
    );
    $savedOtpQuery->execute([
        'user_id' => (int) currentUser()['id'],
        'aadhaar_ref' => $savedAadhaarRef,
        'registry_email' => $savedCandidateEmail,
        'otp_email' => $savedCandidateEmail,
    ]);
    $nominationOtpVerified = (bool) $savedOtpQuery->fetchColumn();
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2><?= $draftId !== null ? 'Edit Nomination Draft' : ($forcedNominationType === 'party' ? 'Through Party Nomination' : ($forcedNominationType === 'independent' ? 'Normal Nomination' : 'New Nomination')) ?></h2>
    <p class="mb-0 text-muted"><?= $forcedNominationType === 'party' ? 'Choose a recognized political party and submit your candidate details.' : ($forcedNominationType === 'independent' ? 'Submit your independent candidate details for verification.' : 'Choose between independent nomination or party-backed nomination.') ?></p>
    <p class="mb-0 mt-2 text-muted">You can save an incomplete draft and return later. Required details and supporting documents are checked when you submit. After submission, the candidate's selected mandal routes a No Objection Certificate review request to its police station.</p>
</div>
<?php displayFlash(); ?>
<?php if (!$elections): ?>
    <div class="alert alert-warning">There are no elections currently accepting nominations.</div>
<?php endif; ?>
<?php if (!$hasProfileCasteCategory): ?>
    <div class="alert alert-info">Your profile must have a caste category before you can submit a nomination. <a href="<?= htmlspecialchars(appUrl('/public/dashboard.php'), ENT_QUOTES, 'UTF-8') ?>">Set it on your dashboard</a>.</div>
<?php endif; ?>
<form method="post" enctype="multipart/form-data" class="row g-3">
    <?= csrfField(); ?>
    <?php if ($draftId !== null): ?>
        <input type="hidden" name="draft_id" value="<?= (int) $draftId ?>">
    <?php endif; ?>
    <div class="col-md-6">
        <?php if ($forcedNominationType !== ''): ?>
            <label class="form-label">Nomination type</label>
            <input type="text" class="form-control" value="<?= $forcedNominationType === 'party' ? 'Through Party Nomination' : 'Normal Nomination' ?>" readonly>
            <input type="hidden" name="nomination_type" value="<?= htmlspecialchars($forcedNominationType) ?>">
        <?php else: ?>
            <label class="form-label">Nomination type</label>
            <select name="nomination_type" id="nomination_type" class="form-select" required>
                <option value="">Select type</option>
                <option value="independent" <?= ($formValues['nomination_type'] ?? '') === 'independent' ? 'selected' : '' ?>>Independent Nomination</option>
                <option value="party" <?= ($formValues['nomination_type'] ?? '') === 'party' ? 'selected' : '' ?>>Nomination through recognized political party</option>
            </select>
        <?php endif; ?>
    </div>
    <div class="col-md-6">
        <label class="form-label">Election</label>
        <select id="election_id" name="election_id" class="form-select" required>
            <option value="">Select election</option>
            <?php foreach ($elections as $e): ?>
                <option value="<?= (int) $e['id'] ?>" data-position-id="<?= (int) ($e['position_id'] ?? 0) ?>" <?= (string) ($formValues['election_id'] ?? '') === (string) $e['id'] ? 'selected' : '' ?>><?= htmlspecialchars($e['election_name'] . ' (' . $e['election_year'] . ') - ' . $e['election_position_name'] . ' - ' . $e['notification_areas']) ?><?= !empty($e['reservation_summary']) ? ' - ' . htmlspecialchars($e['reservation_summary']) : '' ?><?= !empty($e['nomination_deadline']) ? ' - Deadline: ' . htmlspecialchars($e['nomination_deadline']) : '' ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label">District</label>
        <select id="district_id" name="district_id" class="form-select" required>
            <option value="">Select district</option>
            <?php foreach ($districts as $d): ?>
                <option value="<?= (int) $d['id'] ?>" <?= (string) ($formValues['district_id'] ?? '') === (string) $d['id'] ? 'selected' : '' ?>><?= htmlspecialchars($d['district_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label">Mandal</label>
        <select id="mandal_id" name="mandal_id" class="form-select" required>
            <option value="">Select mandal</option>
            <?php foreach (fetchMandals() as $m): ?>
                <option value="<?= (int) $m['id'] ?>" <?= (string) ($formValues['mandal_id'] ?? '') === (string) $m['id'] ? 'selected' : '' ?>><?= htmlspecialchars($m['mandal_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-12">
        <div id="election_area_message" class="alert d-none mb-0" role="status" aria-live="polite"></div>
    </div>
    <div class="col-md-6">
        <label for="position_id" class="form-label">Position type</label>
        <select id="position_id" name="position_id" class="form-select" required>
            <option value="">Select position</option>
            <?php foreach ($positions as $p): ?>
                <option value="<?= (int) $p['id'] ?>" data-code="<?= htmlspecialchars($p['code'], ENT_QUOTES, 'UTF-8') ?>" <?= (string) ($formValues['position_id'] ?? '') === (string) $p['id'] ? 'selected' : '' ?>><?= htmlspecialchars($p['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-6">
        <label for="area_id" class="form-label">Position</label>
        <select id="area_id" name="area_id" class="form-select" data-selected-value="<?= htmlspecialchars((string) ($formValues['area_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
            <option value="">Select position type and mandal first</option>
        </select>
    </div>
    <div class="col-md-6" id="party_field" style="display:<?= $forcedNominationType === 'party' ? 'block' : 'none' ?>;">
        <label class="form-label">Recognized political party</label>
        <select name="party_id" class="form-select" <?= $forcedNominationType === 'party' ? 'required' : '' ?>>
            <option value="">Select party</option>
            <?php foreach ($parties as $party): ?>
                <option value="<?= (int) $party['id'] ?>" <?= (string) ($formValues['party_id'] ?? '') === (string) $party['id'] ? 'selected' : '' ?>><?= htmlspecialchars($party['party_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-12">
        <div id="party_position_error" class="alert alert-danger d-none mb-0" role="alert">
            Party nominations are not available for Gram Panchayat Sarpanch or Ward Member positions.
            <?php if ($forcedNominationType === 'party'): ?>
                <a href="<?= htmlspecialchars(appUrl('/public/new_nomination.php?flow=normal'), ENT_QUOTES, 'UTF-8') ?>" class="alert-link">Continue with Normal Nomination</a>.
            <?php else: ?>
                Choose a different position or select Normal Nomination.
            <?php endif; ?>
        </div>
    </div>
    <div class="col-md-6">
        <label class="form-label">Candidate name</label>
        <input type="text" name="candidate_name" class="form-control" value="<?= htmlspecialchars((string) ($formValues['candidate_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
    </div>
    <div class="col-md-6">
        <label for="caste_category" class="form-label">Caste category</label>
        <select id="caste_category" name="caste_category" class="form-select" required>
            <option value="">Select category</option>
            <?php foreach (['General', 'SC', 'ST', 'OBC'] as $category): ?>
                <option value="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>" <?= ($formValues['caste_category'] ?? $profileCasteCategory) === $category ? 'selected' : '' ?>><?= htmlspecialchars($category) ?></option>
            <?php endforeach; ?>
        </select>
        <div class="form-text">Must match your candidate profile and the caste category recorded for your Aadhaar/reference number.</div>
    </div>
    <div class="col-md-3">
        <label class="form-label">Date of birth</label>
        <input type="date" name="dob" class="form-control" value="<?= htmlspecialchars((string) ($formValues['dob'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
    </div>
    <div class="col-md-3">
        <label class="form-label">Gender</label>
        <select name="gender" class="form-select" required>
            <option value="">Select</option>
            <option value="Male" <?= ($formValues['gender'] ?? '') === 'Male' ? 'selected' : '' ?>>Male</option>
            <option value="Female" <?= ($formValues['gender'] ?? '') === 'Female' ? 'selected' : '' ?>>Female</option>
            <option value="Other" <?= ($formValues['gender'] ?? '') === 'Other' ? 'selected' : '' ?>>Other</option>
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label">Mobile number</label>
        <input type="tel" name="mobile" class="form-control" value="<?= htmlspecialchars((string) ($formValues['mobile'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
    </div>
    <div class="col-md-6">
        <label class="form-label">Email address</label>
        <input type="email" id="candidate_email" name="email" class="form-control" value="<?= htmlspecialchars((string) ($formValues['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
    </div>
    <div class="col-md-6">
        <label class="form-label">Dummy Aadhaar/reference number</label>
        <input type="text" id="candidate_aadhaar_ref" name="aadhaar_ref" class="form-control" value="<?= htmlspecialchars((string) ($formValues['aadhaar_ref'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
    </div>
    <div class="col-12">
        <div class="border rounded p-3">
            <p class="mb-2">Verify the email registered to this Aadhaar/reference number before submitting your nomination. Saving a draft invalidates any previous verification, so verify again when you return to submit.</p>
            <button type="button" id="send_nomination_otp" class="btn btn-outline-primary" <?= $nominationOtpVerified ? 'hidden' : '' ?>>Send email OTP</button>
            <div id="nomination_otp_entry" class="mt-3" hidden>
                <label for="nomination_otp" class="form-label">6-digit email OTP</label>
                <div class="d-flex gap-2">
                    <input type="text" id="nomination_otp" class="form-control" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" aria-describedby="nomination_otp_message">
                    <button type="button" id="verify_nomination_otp" class="btn btn-outline-primary text-nowrap">Verify OTP</button>
                </div>
            </div>
            <div id="nomination_otp_message" class="form-text mt-2" role="status" aria-live="polite"><?= $nominationOtpVerified ? 'Email verified. You can submit your nomination.' : '' ?></div>
        </div>
    </div>
    <div class="col-md-12">
        <label class="form-label">Residential address</label>
        <textarea name="address" class="form-control" rows="3" required><?= htmlspecialchars((string) ($formValues['address'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
    </div>
    <div class="col-md-6">
        <label class="form-label">Native village</label>
        <input type="text" name="native_village" class="form-control" value="<?= htmlspecialchars((string) ($formValues['native_village'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
    </div>
    <div class="col-12">
        <h3 class="h5 mb-1">Required supporting documents</h3>
        <p class="form-text mb-0">Documents are required to submit. You can save the draft without uploading them. When reopening a draft, the file selectors stay blank for security; saved documents remain attached. Upload a new file only to replace one. PDF, JPG or PNG; maximum 5 MB per file.</p>
    </div>
    <div class="col-md-4">
        <label class="form-label" for="id_proof">Government ID proof</label>
        <input type="file" id="id_proof" name="id_proof" class="form-control" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
        <div class="form-text">
            <?php if (isset($savedDocuments['id_proof'])): ?>
                Saved: <a href="<?= htmlspecialchars(appUrl('/public/document.php?id=' . $savedDocuments['id_proof']['id'] . '&inline=1'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener"><?= htmlspecialchars($savedDocuments['id_proof']['original_name'], ENT_QUOTES, 'UTF-8') ?></a>. Leave empty to keep it, or choose another file to replace it.
            <?php else: ?>
                PDF, JPG or PNG · up to 5 MB
            <?php endif; ?>
        </div>
    </div>
    <div class="col-md-4">
        <label class="form-label" for="residence_proof">Residence proof</label>
        <input type="file" id="residence_proof" name="residence_proof" class="form-control" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png">
        <div class="form-text">
            <?php if (isset($savedDocuments['residence_proof'])): ?>
                Saved: <a href="<?= htmlspecialchars(appUrl('/public/document.php?id=' . $savedDocuments['residence_proof']['id'] . '&inline=1'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener"><?= htmlspecialchars($savedDocuments['residence_proof']['original_name'], ENT_QUOTES, 'UTF-8') ?></a>. Leave empty to keep it, or choose another file to replace it.
            <?php else: ?>
                PDF, JPG or PNG · up to 5 MB
            <?php endif; ?>
        </div>
    </div>
    <div class="col-md-4">
        <label class="form-label" for="candidate_photo">Candidate photo</label>
        <input type="file" id="candidate_photo" name="candidate_photo" class="form-control" accept=".jpg,.jpeg,.png,image/jpeg,image/png">
        <div class="form-text">
            <?php if (isset($savedDocuments['candidate_photo'])): ?>
                Saved: <a href="<?= htmlspecialchars(appUrl('/public/document.php?id=' . $savedDocuments['candidate_photo']['id'] . '&inline=1'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener"><?= htmlspecialchars($savedDocuments['candidate_photo']['original_name'], ENT_QUOTES, 'UTF-8') ?></a>. Leave empty to keep it, or choose another file to replace it.
            <?php else: ?>
                JPG or PNG · up to 5 MB
            <?php endif; ?>
        </div>
    </div>
    <div class="col-12">
        <button type="submit" name="action" value="save_draft" class="btn btn-outline-secondary btn-lg" formnovalidate>Save Draft</button>
        <button id="nomination_submit" type="submit" class="btn btn-primary btn-lg" <?= !$elections || !$hasProfileCasteCategory || !$nominationOtpVerified ? 'disabled' : '' ?>>Submit Nomination</button>
        <div id="nomination_submit_status" class="form-text" role="status" aria-live="polite"></div>
    </div>
</form>
<script>
const nominationType = document.getElementById('nomination_type');
const partyField = document.getElementById('party_field');
const positionSelect = document.getElementById('position_id');
const electionSelect = document.getElementById('election_id');
const districtSelect = document.getElementById('district_id');
const mandalSelect = document.getElementById('mandal_id');
const areaSelect = document.getElementById('area_id');
const partyPositionError = document.getElementById('party_position_error');
const electionAreaMessage = document.getElementById('election_area_message');
const nominationSubmit = document.getElementById('nomination_submit');
const nominationForm = document.querySelector('form[enctype="multipart/form-data"]');
const nominationEmailInput = document.getElementById('candidate_email');
const nominationAadhaarInput = document.getElementById('candidate_aadhaar_ref');
const nominationOtpInput = document.getElementById('nomination_otp');
const nominationOtpEntry = document.getElementById('nomination_otp_entry');
const nominationOtpMessage = document.getElementById('nomination_otp_message');
const sendNominationOtpButton = document.getElementById('send_nomination_otp');
const verifyNominationOtpButton = document.getElementById('verify_nomination_otp');
const forcedNominationType = <?= json_encode($forcedNominationType, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const hasOpenElections = <?= json_encode((bool) $elections) ?>;
const hasProfileCasteCategory = <?= json_encode($hasProfileCasteCategory) ?>;
let nominationOtpVerified = <?= json_encode($nominationOtpVerified) ?>;
let nominationOtpSent = false;
let electionAreaState = '';
let electionAreaCheckId = 0;
const nominationOtpEndpoint = (document.body.dataset.appBase || '') + '/api/nomination_email_otp.php';

function updateNominationSubmitState() {
    let disabledReason = '';
    if (!hasOpenElections) {
        disabledReason = 'There are no elections currently accepting nominations.';
    } else if (!hasProfileCasteCategory) {
        disabledReason = 'Set your caste category on your candidate dashboard before submitting.';
    } else if (!nominationOtpVerified) {
        disabledReason = 'Verify the email OTP before submitting.';
    } else if (electionAreaState === 'checking') {
        disabledReason = 'Wait while election availability is checked.';
    } else if (electionAreaState === 'unavailable') {
        disabledReason = 'The selected election is not available for this area.';
    }

    nominationSubmit.disabled = disabledReason !== '';
    document.getElementById('nomination_submit_status').textContent = disabledReason
        || 'Submit is enabled. Complete any remaining required fields before submitting.';
}

function showNominationOtpMessage(message, isError) {
    nominationOtpMessage.textContent = message;
    nominationOtpMessage.className = 'form-text mt-2' + (isError ? ' text-danger' : ' text-success');
}

function requestNominationOtp(action, otp) {
    const csrfInput = nominationForm.querySelector('input[name="csrf"]');
    const body = new FormData();
    body.append('csrf', csrfInput ? csrfInput.value : '');
    body.append('action', action);
    body.append('email', nominationEmailInput.value.trim());
    body.append('aadhaar_ref', nominationAadhaarInput.value.trim());
    if (otp) body.append('otp', otp);

    return fetch(nominationOtpEndpoint, {
        method: 'POST',
        body: body,
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json' }
    }).then(function (response) {
        return response.json().then(function (result) {
            if (!response.ok) throw new Error(result.message || 'Email verification could not be completed.');
            return result;
        });
    });
}

function checkElectionAreaAvailability() {
    const electionId = electionSelect ? electionSelect.value : '';
    const districtId = districtSelect ? districtSelect.value : '';
    const mandalId = mandalSelect ? mandalSelect.value : '';
    const positionId = positionSelect ? positionSelect.value : '';
    const areaId = areaSelect ? areaSelect.value : '';
    const checkId = ++electionAreaCheckId;

    if (!electionId || !districtId || !mandalId) {
        electionAreaState = '';
        electionAreaMessage.className = 'alert d-none mb-0';
        electionAreaMessage.textContent = '';
        updateNominationSubmitState();
        return Promise.resolve(false);
    }

    electionAreaState = 'checking';
    electionAreaMessage.className = 'alert alert-info mb-0';
    electionAreaMessage.textContent = 'Checking election availability for the selected area...';
    updateNominationSubmitState();

    const appBase = document.body.dataset.appBase || '';
    const query = new URLSearchParams({
        type: 'election_area',
        election_id: electionId,
        district_id: districtId,
        mandal_id: mandalId,
        position_id: positionId,
        area_id: areaId
    });

    return fetch(`${appBase}/api/area_options.php?${query.toString()}`)
        .then(function (response) {
            if (!response.ok) throw new Error('Unable to check election area availability.');
            return response.json();
        })
        .then(function (result) {
            if (checkId !== electionAreaCheckId) return false;
            electionAreaState = result.available ? 'available' : 'unavailable';
            electionAreaMessage.className = 'alert ' + (result.available ? 'alert-success' : 'alert-danger') + ' mb-0';
            electionAreaMessage.textContent = result.message;
            updateNominationSubmitState();
            return result.available;
        })
        .catch(function () {
            if (checkId !== electionAreaCheckId) return false;
            electionAreaState = 'unavailable';
            electionAreaMessage.className = 'alert alert-danger mb-0';
            electionAreaMessage.textContent = 'Election availability could not be checked. Please try again.';
            updateNominationSubmitState();
            return false;
        });
}

function updateAllowedPositions() {
    const selectedElectionOption = electionSelect.options[electionSelect.selectedIndex];
    const releasedPositionId = selectedElectionOption ? selectedElectionOption.dataset.positionId : '';
    let selectedPositionAllowed = false;
    Array.from(positionSelect.options).forEach(function (option) {
        if (!option.value) return;
        const allowed = !releasedPositionId || releasedPositionId === '0' || option.value === releasedPositionId;
        option.disabled = !allowed;
        option.hidden = !allowed;
        if (option.value === positionSelect.value) selectedPositionAllowed = allowed;
    });
    if (!selectedPositionAllowed) positionSelect.value = '';
}

function updateNominationTypeForPosition() {
    const selectedOption = positionSelect ? positionSelect.options[positionSelect.selectedIndex] : null;
    const positionCode = selectedOption ? selectedOption.dataset.code : '';
    const isLocalBodyPosition = positionCode === 'GRAM_SARPANCH' || positionCode === 'WARD_MEMBER';
    const partySelect = partyField ? partyField.querySelector('select') : null;
    const isPartyNomination = nominationType ? nominationType.value === 'party' : forcedNominationType === 'party';
    const invalidPartyPosition = isPartyNomination && isLocalBodyPosition;

    if (partyField) partyField.style.display = isPartyNomination ? 'block' : 'none';
    if (partySelect) partySelect.required = isPartyNomination;
    if (partyPositionError) partyPositionError.classList.toggle('d-none', !invalidPartyPosition);

    return invalidPartyPosition;
}

if (nominationType) {
    nominationType.addEventListener('change', updateNominationTypeForPosition);
}
if (positionSelect) {
    positionSelect.addEventListener('change', function () {
        updateNominationTypeForPosition();
        checkElectionAreaAvailability();
    });
}
if (electionSelect) {
    electionSelect.addEventListener('change', function () {
        updateAllowedPositions();
        checkElectionAreaAvailability();
    });
}
if (districtSelect) {
    districtSelect.addEventListener('change', function () {
        if (mandalSelect) mandalSelect.value = '';
        checkElectionAreaAvailability();
    });
}
if (mandalSelect) {
    mandalSelect.addEventListener('change', checkElectionAreaAvailability);
}
if (areaSelect) {
    areaSelect.addEventListener('change', checkElectionAreaAvailability);
}
sendNominationOtpButton.addEventListener('click', function () {
    nominationOtpVerified = false;
    nominationOtpSent = false;
    nominationOtpEntry.hidden = true;
    nominationOtpInput.value = '';
    updateNominationSubmitState();
    sendNominationOtpButton.disabled = true;
    showNominationOtpMessage('Sending OTP to the email registered for this Aadhaar/reference number...', false);
    requestNominationOtp('send')
        .then(function (result) {
            nominationOtpSent = true;
            nominationOtpEntry.hidden = false;
            showNominationOtpMessage(result.message, false);
            nominationOtpInput.focus();
        })
        .catch(function (error) {
            showNominationOtpMessage(error.message, true);
        })
        .finally(function () {
            sendNominationOtpButton.disabled = false;
        });
});
verifyNominationOtpButton.addEventListener('click', function () {
    if (!nominationOtpSent) return;
    verifyNominationOtpButton.disabled = true;
    requestNominationOtp('verify', nominationOtpInput.value.trim())
        .then(function (result) {
            nominationOtpVerified = true;
            nominationOtpSent = false;
            nominationOtpEntry.hidden = true;
            sendNominationOtpButton.hidden = true;
            showNominationOtpMessage(result.message, false);
            updateNominationSubmitState();
        })
        .catch(function (error) {
            showNominationOtpMessage(error.message, true);
        })
        .finally(function () {
            verifyNominationOtpButton.disabled = false;
        });
});
function invalidateNominationOtp() {
    if (!nominationOtpVerified && !nominationOtpSent) return;
    nominationOtpVerified = false;
    nominationOtpSent = false;
    nominationOtpInput.value = '';
    nominationOtpEntry.hidden = true;
    sendNominationOtpButton.hidden = false;
    showNominationOtpMessage('The Aadhaar/reference number or email changed. Send and verify a new OTP.', true);
    updateNominationSubmitState();
}
nominationEmailInput.addEventListener('input', invalidateNominationOtp);
nominationAadhaarInput.addEventListener('input', invalidateNominationOtp);
if (nominationForm) {
    nominationForm.addEventListener('submit', function (event) {
        if (event.submitter && event.submitter.value === 'save_draft') {
            return;
        }
        if (!nominationOtpVerified) {
            event.preventDefault();
            showNominationOtpMessage('Verify the email OTP before submitting your nomination.', true);
            sendNominationOtpButton.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        if (updateNominationTypeForPosition()) {
            event.preventDefault();
            partyPositionError.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        if (electionSelect.value && districtSelect.value && mandalSelect.value && electionAreaState !== 'available') {
            event.preventDefault();
            checkElectionAreaAvailability();
            electionAreaMessage.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    });
}
updateAllowedPositions();
updateNominationTypeForPosition();
if (electionSelect.value && districtSelect.value && mandalSelect.value) {
    checkElectionAreaAvailability();
} else {
    updateNominationSubmitState();
}
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

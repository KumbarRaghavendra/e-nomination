<?php
session_start();
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

$elections = fetchElections();
$districts = fetchDistricts();
$parties = fetchParties();
$positions = fetchPositions();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifyCsrf();
        $nominationType = $_POST['nomination_type'] ?? '';
        $electionId = (int) ($_POST['election_id'] ?? 0);
        $districtId = (int) ($_POST['district_id'] ?? 0);
        $mandalId = (int) ($_POST['mandal_id'] ?? 0);
        $positionId = (int) ($_POST['position_id'] ?? 0);
        $areaId = (int) ($_POST['area_id'] ?? 0);
        $partyId = isset($_POST['party_id']) ? (int) $_POST['party_id'] : null;

        if (!in_array($nominationType, ['independent', 'party'], true)) {
            throw new RuntimeException('Please choose a valid nomination type.');
        }

        foreach (['candidate_name', 'dob', 'gender', 'mobile', 'email', 'aadhaar_ref', 'address', 'native_village'] as $field) {
            if (empty($_POST[$field])) {
                throw new RuntimeException('Please fill all required candidate information.');
            }
        }

        if ($electionId <= 0 || $districtId <= 0 || $mandalId <= 0 || $positionId <= 0 || $areaId <= 0) {
            throw new RuntimeException('Please select a valid election, district, mandal, position and area.');
        }

        if ($nominationType === 'party' && (!$partyId || $partyId <= 0)) {
            throw new RuntimeException('Please select a recognized political party.');
        }

        $candidateName = trim($_POST['candidate_name']);
        $dob = $_POST['dob'];
        $gender = trim($_POST['gender']);
        $mobile = trim($_POST['mobile']);
        $email = strtolower(trim($_POST['email']));
        $aadhaarRef = trim($_POST['aadhaar_ref']);
        $address = trim($_POST['address']);
        $nativeVillage = trim($_POST['native_village']);
        $position = db()->prepare('SELECT code FROM positions WHERE id = :id LIMIT 1');
        $position->execute(['id' => $positionId]);
        $positionCode = $position->fetchColumn();

        $constituencyId = null; $gramPanchayatId = null; $wardId = null;
        if (in_array($positionCode, ['ZPTC', 'MPTC'], true)) {
            $constituencyId = $areaId;
        } elseif ($positionCode === 'GRAM_SARPANCH') {
            $gramPanchayatId = $areaId;
        } else {
            $wardId = $areaId;
        }

        $stmt = db()->prepare('INSERT INTO nominations (user_id, nomination_type, election_id, district_id, mandal_id, position_id, constituency_id, gram_panchayat_id, ward_id, party_id, candidate_name, dob, gender, mobile, email, aadhaar_ref, address, native_village, status, verification_summary, reason, created_at, updated_at) VALUES (:user_id, :nomination_type, :election_id, :district_id, :mandal_id, :position_id, :constituency_id, :gram_panchayat_id, :ward_id, :party_id, :candidate_name, :dob, :gender, :mobile, :email, :aadhaar_ref, :address, :native_village, :status, :verification_summary, :reason, NOW(), NOW())');
        $stmt->execute([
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
            'status' => 'SUBMITTED',
            'verification_summary' => 'Pending verification',
            'reason' => 'Submitted for verification',
        ]);
        $nominationId = (int) db()->lastInsertId();
        addStatusHistory($nominationId, 'DRAFT', 'SUBMITTED', currentUser()['name'], 'Nomination submitted.');
        runVerification($nominationId);
        setFlash('Nomination submitted successfully.', 'success');
        redirect('/public/tracking.php');
    } catch (RuntimeException $e) {
        setFlash($e->getMessage(), 'danger');
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
    <h2>New Nomination</h2>
    <p class="mb-0 text-muted">Choose between independent nomination or party-backed nomination.</p>
</div>
<?php displayFlash(); ?>
<form method="post" class="row g-3">
    <?= csrfField(); ?>
    <div class="col-md-6">
        <label class="form-label">Nomination type</label>
        <select name="nomination_type" id="nomination_type" class="form-select" required>
            <option value="">Select type</option>
            <option value="independent">Independent Nomination</option>
            <option value="party">Nomination through recognized political party</option>
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label">Election</label>
        <select name="election_id" class="form-select" required>
            <option value="">Select election</option>
            <?php foreach ($elections as $e): ?>
                <option value="<?= (int) $e['id'] ?>"><?= htmlspecialchars($e['election_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label">District</label>
        <select id="district_id" name="district_id" class="form-select" required>
            <option value="">Select district</option>
            <?php foreach ($districts as $d): ?>
                <option value="<?= (int) $d['id'] ?>"><?= htmlspecialchars($d['district_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label">Mandal</label>
        <select id="mandal_id" name="mandal_id" class="form-select" required>
            <option value="">Select mandal</option>
            <?php foreach (fetchMandals() as $m): ?>
                <option value="<?= (int) $m['id'] ?>"><?= htmlspecialchars($m['mandal_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label">Position</label>
        <select id="position_id" name="position_id" class="form-select" required>
            <option value="">Select position</option>
            <?php foreach ($positions as $p): ?>
                <option value="<?= (int) $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label">Relevant area</label>
        <select id="area_id" name="area_id" class="form-select" required>
            <option value="">Select relevant area</option>
        </select>
    </div>
    <div class="col-md-6" id="party_field" style="display:none;">
        <label class="form-label">Recognized political party</label>
        <select name="party_id" class="form-select">
            <option value="">Select party</option>
            <?php foreach ($parties as $party): ?>
                <option value="<?= (int) $party['id'] ?>"><?= htmlspecialchars($party['party_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label">Candidate name</label>
        <input type="text" name="candidate_name" class="form-control" required>
    </div>
    <div class="col-md-3">
        <label class="form-label">Date of birth</label>
        <input type="date" name="dob" class="form-control" required>
    </div>
    <div class="col-md-3">
        <label class="form-label">Gender</label>
        <select name="gender" class="form-select" required>
            <option value="">Select</option>
            <option value="Male">Male</option>
            <option value="Female">Female</option>
            <option value="Other">Other</option>
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label">Mobile number</label>
        <input type="tel" name="mobile" class="form-control" required>
    </div>
    <div class="col-md-6">
        <label class="form-label">Email address</label>
        <input type="email" name="email" class="form-control" required>
    </div>
    <div class="col-md-6">
        <label class="form-label">Dummy Aadhaar/reference number</label>
        <input type="text" name="aadhaar_ref" class="form-control" required>
    </div>
    <div class="col-md-12">
        <label class="form-label">Residential address</label>
        <textarea name="address" class="form-control" rows="3" required></textarea>
    </div>
    <div class="col-md-6">
        <label class="form-label">Native village</label>
        <input type="text" name="native_village" class="form-control" required>
    </div>
    <div class="col-md-6">
        <label class="form-label">Required supporting documents</label>
        <input type="text" class="form-control" value="ID proof, residence proof, photo" readonly>
    </div>
    <div class="col-12">
        <button type="submit" class="btn btn-primary btn-lg">Submit Nomination</button>
    </div>
</form>
<script>
const nominationType = document.getElementById('nomination_type');
const partyField = document.getElementById('party_field');
nominationType.addEventListener('change', function () {
    partyField.style.display = this.value === 'party' ? 'block' : 'none';
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>

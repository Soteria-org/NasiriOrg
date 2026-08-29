<?php
require_once 'config.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(array('ok' => false, 'msg' => 'Invalid request.'));
    exit;
}

$memberId = (int)(isset($_POST['member_id']) ? $_POST['member_id'] : 0);
if ($memberId <= 0) {
    echo json_encode(array('ok' => false, 'msg' => 'Invalid member.'));
    exit;
}

$mSt = $pdo->prepare("SELECT MemberID FROM members WHERE MemberID = ?");
$mSt->execute(array($memberId));
if (!$mSt->fetch()) {
    echo json_encode(array('ok' => false, 'msg' => 'Member not found.'));
    exit;
}

$currentYear     = isset($_POST['current_year'])     ? (int)$_POST['current_year']     : 0;
$currentSemester = isset($_POST['current_semester']) ? (int)$_POST['current_semester'] : 0;
$program         = trim(isset($_POST['program'])     ? $_POST['program']               : '');
$programLength   = isset($_POST['program_length'])   ? (int)$_POST['program_length']   : 0;
$campus          = resolveCampusPost();

$currentYear     = ($currentYear >= 1 && $currentYear <= 6) ? $currentYear : null;
$currentSemester = ($currentSemester === 1 || $currentSemester === 2) ? $currentSemester : null;
$programLength   = ($programLength >= 1 && $programLength <= 8) ? $programLength : null;

// Build the AcademicYear display string from the structured year, so the
// old free-text column and reports that still read it stay in sync.
$yearLabels = array(1 => '1st Year', 2 => '2nd Year', 3 => '3rd Year',
                     4 => '4th Year', 5 => '5th Year', 6 => '6th Year');
$acYear = $currentYear !== null ? $yearLabels[$currentYear] : null;

try {
    $sets = array(
        'CurrentYearNum = ?', 'CurrentSemesterNum = ?', 'ProgramLengthYears = ?',
        'AcademicDataVerified = 1'
    );
    $params = array($currentYear, $currentSemester, $programLength);

    if ($program !== '') {
        $sets[]   = 'Course = ?';
        $params[] = $program;
    }
    if ($campus !== '') {
        $sets[]   = 'Campus = ?';
        $params[] = $campus;
    }
    if ($acYear !== null) {
        $sets[]   = 'AcademicYear = ?';
        $params[] = $acYear;
    }

    $params[] = $memberId;

    $pdo->prepare(
        "UPDATE members SET " . implode(', ', $sets) . " WHERE MemberID = ?"
    )->execute($params);

    echo json_encode(array('ok' => true));

} catch (PDOException $ex) {
    echo json_encode(array('ok' => false, 'msg' => 'Could not save. Please try again.'));
}

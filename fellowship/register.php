<?php
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$fullname  = trim(isset($_POST['fullname'])      ? $_POST['fullname']      : '');
$contact   = trim(isset($_POST['contact'])       ? $_POST['contact']       : '');
$campus    = resolveCampusPost();
$residence = trim(isset($_POST['residence'])     ? $_POST['residence']     : '');
$course    = trim(isset($_POST['course'])        ? $_POST['course']        : '');
$acYear    = trim(isset($_POST['academic_year']) ? $_POST['academic_year'] : '');
$status    = trim(isset($_POST['status'])        ? $_POST['status']        : 'Regular');
$consent   = isset($_POST['consent'])            ? 1 : 0;
$progLen   = (int)(isset($_POST['program_length']) ? $_POST['program_length'] : 3);
$today     = date('Y-m-d');

$allowed = array('First Timer', 'Regular', 'Alumni');
if (!in_array($status, $allowed)) { $status = 'Regular'; }

if ($progLen < 1 || $progLen > 8) { $progLen = 3; }

// Structured year number, derived from the same Academic Year picked on
// the form — captured firsthand, so this member's data starts verified.
$yearMap = array('1st Year' => 1, '2nd Year' => 2, '3rd Year' => 3, '4th Year' => 4);
$yearNum = isset($yearMap[$acYear]) ? $yearMap[$acYear] : null;

$contact = preg_replace('/[^0-9+]/', '', $contact);

if ($fullname === '' || strlen($fullname) < 2) {
    header('Location: index.php?err=' . urlencode('Please enter a valid full name.'));
    exit;
}
if (strlen($contact) < 10) {
    header('Location: index.php?err=' . urlencode('Phone number must be at least 10 digits.'));
    exit;
}

$dup = $pdo->prepare("SELECT MemberID, FullName FROM members WHERE Contact = ?");
$dup->execute(array($contact));
$existing = $dup->fetch();
if ($existing) {
    header('Location: index.php?err=' . urlencode(
        'That number is already registered to "' . $existing['FullName'] . '". Search their name to check them in.'
    ));
    exit;
}

$token = generateToken();

try {
    $pdo->beginTransaction();

    $ins = $pdo->prepare(
        "INSERT INTO members
         (qr_token, FullName, Contact, Campus, Residence, Course, AcademicYear, Status, Consent,
          AcademicDataVerified, CurrentYearNum, CurrentSemesterNum, ProgramLengthYears)
         VALUES (?,?,?,?,?,?,?,?,?,1,?,1,?)"
    );
    $ins->execute(array($token, $fullname, $contact, $campus, $residence, $course, $acYear, $status, $consent, $yearNum, $progLen));
    $newID = (int)$pdo->lastInsertId();

    $att = $pdo->prepare(
        "INSERT INTO attendance (MemberID, SessionDate, AttendanceMode) VALUES (?,?,?)"
    );
    $att->execute(array($newID, $today, 'in-person'));

    $pdo->commit();

    // Redirect to QR display page immediately
    header('Location: qr_new.php?id=' . $newID . '&name=' . urlencode($fullname));

} catch (PDOException $ex) {
    $pdo->rollBack();
    header('Location: index.php?err=' . urlencode('Registration failed. Please try again.'));
}
exit;

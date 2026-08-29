<?php
require_once 'config.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(array('ok' => false, 'msg' => 'Invalid request.'));
    exit;
}

$id    = (int)(isset($_POST['id'])   ? $_POST['id']   : 0);
$mode  = isset($_POST['mode'])       ? $_POST['mode']  : 'in-person';
$today = date('Y-m-d');

if (!in_array($mode, array('in-person','online'))) { $mode = 'in-person'; }
if ($id <= 0) {
    echo json_encode(array('ok' => false, 'msg' => 'Invalid member.'));
    exit;
}

$chk = $pdo->prepare(
    "SELECT AttendanceID FROM attendance
     WHERE MemberID = ? AND SessionDate = ?"
);
$chk->execute(array($id, $today));
if ($chk->fetch()) {
    echo json_encode(array('ok' => false, 'msg' => 'Already checked in today.'));
    exit;
}

$mSt = $pdo->prepare("SELECT FullName, Status, AcademicDataVerified FROM members WHERE MemberID = ?");
$mSt->execute(array($id));
$member = $mSt->fetch();
if (!$member) {
    echo json_encode(array('ok' => false, 'msg' => 'Member not found.'));
    exit;
}

try {
    $ins = $pdo->prepare(
        "INSERT INTO attendance (MemberID, SessionDate, AttendanceMode)
         VALUES (?, ?, ?)"
    );
    $ins->execute(array($id, $today, $mode));

    $upgraded = false;
    if ($member['Status'] === 'First Timer') {
        $cnt = $pdo->prepare(
            "SELECT COUNT(*) AS c FROM attendance WHERE MemberID = ?"
        );
        $cnt->execute(array($id));
        $row = $cnt->fetch();
        if ((int)$row['c'] >= 2) {
            $pdo->prepare(
                "UPDATE members SET Status = 'Regular' WHERE MemberID = ?"
            )->execute(array($id));
            $upgraded = true;
        }
    }

    $totalSessions = (int)$pdo->prepare(
        "SELECT COUNT(*) FROM attendance WHERE MemberID = ?"
    )->execute(array($id)) ? $pdo->query(
        "SELECT COUNT(*) FROM attendance WHERE MemberID = " . (int)$id
    )->fetchColumn() : 1;

    // Accurate session count
    $cntSt = $pdo->prepare(
        "SELECT COUNT(*) AS c FROM attendance WHERE MemberID = ?"
    );
    $cntSt->execute(array($id));
    $totalSessions = (int)$cntSt->fetch()['c'];

    echo json_encode(array(
        'ok'                => true,
        'name'              => $member['FullName'],
        'sessions'          => $totalSessions,
        'upgraded'          => $upgraded,
        'mode'              => $mode,
        'msg'               => $member['FullName'] . ($upgraded ? ' upgraded to Regular!' : ' checked in!'),
        'memberId'          => $id,
        'needsVerification' => needsAcademicVerification($member),
    ));

} catch (PDOException $ex) {
    echo json_encode(array('ok' => false, 'msg' => 'Check-in failed. Try again.'));
}

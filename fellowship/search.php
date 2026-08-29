<?php
require_once 'config.php';
header('Content-Type: application/json; charset=utf-8');

$q     = isset($_GET['q']) ? trim($_GET['q']) : '';
$today = date('Y-m-d');
if ($q === '') { echo '[]'; exit; }

$like = '%' . $q . '%';

$stmt = $pdo->prepare(
    "SELECT m.MemberID, m.FullName, m.Contact, m.Campus, m.Course,
            m.AcademicYear, m.Status,
            (SELECT COUNT(*) FROM attendance a
             WHERE a.MemberID = m.MemberID) AS SessionCount,
            (SELECT COUNT(*) FROM attendance a
             WHERE a.MemberID = m.MemberID
             AND a.SessionDate = ?) AS AlreadyIn
     FROM members m
     WHERE m.FullName LIKE ? OR m.Contact LIKE ?
     ORDER BY AlreadyIn ASC, m.FullName ASC
     LIMIT 8"
);
$stmt->execute(array($today, $like, $like));
$rows = $stmt->fetchAll();

foreach ($rows as $k => $row) {
    $rows[$k]['SessionCount'] = (int)$row['SessionCount'];
    $rows[$k]['AlreadyIn']    = (int)$row['AlreadyIn'];
}
echo json_encode($rows);

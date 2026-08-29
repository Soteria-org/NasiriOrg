<?php
ob_start();
session_start();
require_once 'config.php';

if (empty($_SESSION['fadmin'])) {
    header('Location: admin.php');
    exit;
}

$date    = isset($_GET['date'])   ? $_GET['date']   : date('Y-m-d');
$sheet   = isset($_GET['sheet'])  ? $_GET['sheet']  : 'all';
$display = date('l, F j Y', strtotime($date));

// ── HELPER: write CSV and return as string ────────────────────────
function makeCSV($headers, $rows) {
    $out = fopen('php://temp', 'r+');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
    fputcsv($out, $headers);
    foreach ($rows as $r) fputcsv($out, $r);
    rewind($out);
    $content = stream_get_contents($out);
    fclose($out);
    return $content;
}

// ── QUERIES ──────────────────────────────────────────────────────
$attStmt = $pdo->prepare(
    "SELECT m.MemberID, m.FullName, m.Contact, m.Campus, m.Residence,
            m.Course, m.AcademicYear, m.Status, m.Consent,
            a.CheckInTime, a.AttendanceMode,
            (SELECT COUNT(*) FROM attendance a2 WHERE a2.MemberID=m.MemberID) AS TotalSessions
     FROM attendance a JOIN members m ON a.MemberID=m.MemberID
     WHERE a.SessionDate=? ORDER BY m.FullName"
);
$attStmt->execute(array($date));
$attendees = $attStmt->fetchAll();
$totalAtt  = count($attendees);

$ftList = $alList = $reList = $onlineList = $inPersonList = array();
foreach ($attendees as $a) {
    if ($a['Status'] === 'First Timer')       $ftList[]     = $a;
    elseif ($a['Status'] === 'Alumni')        $alList[]     = $a;
    else                                      $reList[]     = $a;
    if ($a['AttendanceMode'] === 'online')    $onlineList[] = $a;
    else                                      $inPersonList[] = $a;
}

$soulsRows = $pdo->prepare("SELECT * FROM souls_won WHERE SessionDate=? ORDER BY RegisteredOn");
$soulsRows->execute(array($date));
$souls = $soulsRows->fetchAll();

$allMembers = $pdo->query(
    "SELECT m.MemberID, m.FullName, m.Contact, m.Campus, m.Residence,
            m.Course, m.AcademicYear, m.Status, m.Consent, m.RegisteredOn,
            (SELECT COUNT(*) FROM attendance a WHERE a.MemberID=m.MemberID) AS TotalSessions
     FROM members m ORDER BY m.FullName"
)->fetchAll();

$ftAlumni = $retAlumni = array();
foreach ($alList as $a) {
    if ((int)$a['TotalSessions'] === 1) $ftAlumni[] = $a;
    else                                $retAlumni[] = $a;
}

// Year breakdown
$yearOrder = array('1st Year','2nd Year','3rd Year','4th Year','Postgrad','Graduated','N/A','');
$yearAtt   = array(); foreach ($yearOrder as $y) $yearAtt[$y] = 0;
foreach ($attendees as $a) {
    $y = trim($a['AcademicYear']);
    if (!isset($yearAtt[$y])) $yearAtt[$y] = 0;
    $yearAtt[$y]++;
}
$yearDB = array();
foreach ($yearOrder as $y) {
    $st = $pdo->prepare("SELECT COUNT(*) AS c FROM members WHERE AcademicYear=?");
    $st->execute(array($y)); $yearDB[$y] = (int)$st->fetch()['c'];
}

// Campus breakdown
$campusAtt = array(); $campusDB = array();
foreach ($attendees as $a) {
    $c = trim($a['Campus']); if (!$c) $c = 'Not Specified';
    if (!isset($campusAtt[$c])) $campusAtt[$c] = array('total'=>0,'ft'=>0,'re'=>0,'al'=>0,'online'=>0);
    $campusAtt[$c]['total']++;
    if ($a['Status'] === 'First Timer')     $campusAtt[$c]['ft']++;
    elseif ($a['Status'] === 'Alumni')      $campusAtt[$c]['al']++;
    else                                    $campusAtt[$c]['re']++;
    if ($a['AttendanceMode'] === 'online')  $campusAtt[$c]['online']++;
}
foreach ($allMembers as $m) {
    $c = trim($m['Campus']); if (!$c) $c = 'Not Specified';
    if (!isset($campusDB[$c])) $campusDB[$c] = 0; $campusDB[$c]++;
}
arsort($campusAtt);

// ── SINGLE SHEET DOWNLOAD ─────────────────────────────────────────
function pct($n, $total) {
    return $total > 0 ? round(($n / $total) * 100, 1) . '%' : '0%';
}

if ($sheet !== 'zip') {
    $safeName = 'ManifestFellowship_' . $date . '_';
    ob_end_clean(); // discard any buffered output — must be clean before CSV headers
    header('Content-Type: text/csv; charset=utf-8');

    if ($sheet === 'summary') {
        header('Content-Disposition: attachment; filename="' . $safeName . 'Summary.csv"');
        echo makeCSV(
            array('Metric', 'Count', 'Of Session', 'Notes'),
            array(
                array('Session Date', $GLOBALS['display'], '', ''),
                array('Total Attendance', $GLOBALS['totalAtt'], '100%', ''),
                array('In-Person', count($GLOBALS['inPersonList']), pct(count($GLOBALS['inPersonList']),$GLOBALS['totalAtt']), ''),
                array('Online', count($GLOBALS['onlineList']), pct(count($GLOBALS['onlineList']),$GLOBALS['totalAtt']), 'Via Google Meet'),
                array('First Timers', count($GLOBALS['ftList']), pct(count($GLOBALS['ftList']),$GLOBALS['totalAtt']), 'See First Timers sheet'),
                array('Regular Members', count($GLOBALS['reList']), pct(count($GLOBALS['reList']),$GLOBALS['totalAtt']), ''),
                array('Alumni', count($GLOBALS['alList']), pct(count($GLOBALS['alList']),$GLOBALS['totalAtt']), ''),
                array('First-Time Alumni', count($GLOBALS['ftAlumni']), '', 'Alumni visiting for 1st time'),
                array('Souls Won', count($GLOBALS['souls']), '', ''),
                array('Total in Database', count($GLOBALS['allMembers']), '', ''),
            )
        );
        exit;
    }

    if ($sheet === 'year') {
        header('Content-Disposition: attachment; filename="' . $safeName . 'ByYear.csv"');
        $rows = array();
        $labels = array('1st Year'=>'1st Year','2nd Year'=>'2nd Year','3rd Year'=>'3rd Year',
            '4th Year'=>'4th Year','Postgrad'=>'Postgrad','Graduated'=>'Graduated/Alumni Track',
            'N/A'=>'N/A',''=>'Not Specified');
        foreach ($GLOBALS['yearOrder'] as $y) {
            $cnt  = isset($GLOBALS['yearAtt'][$y]) ? (int)$GLOBALS['yearAtt'][$y] : 0;
            $dbCnt= isset($GLOBALS['yearDB'][$y])  ? (int)$GLOBALS['yearDB'][$y]  : 0;
            $rows[] = array(
                isset($labels[$y]) ? $labels[$y] : $y,
                $cnt,
                pct($cnt, $GLOBALS['totalAtt']),
                $dbCnt,
                $dbCnt > 0 ? pct($cnt, $dbCnt) : '—',
                $cnt > 0 ? 'Attended' : 'None'
            );
        }
        $rows[] = array('TOTAL', $GLOBALS['totalAtt'], '100%', count($GLOBALS['allMembers']), '', '');
        echo makeCSV(array('Academic Year','Attended','% of Session','Total in DB','% DB Attended','Status'), $rows);
        exit;
    }

    if ($sheet === 'campus') {
        header('Content-Disposition: attachment; filename="' . $safeName . 'ByCampus.csv"');
        $rows = array();
        foreach ($GLOBALS['campusAtt'] as $campus => $d) {
            $dbCnt = isset($GLOBALS['campusDB'][$campus]) ? (int)$GLOBALS['campusDB'][$campus] : 0;
            $rows[] = array($campus, $d['total'], $d['ft'], $d['re'], $d['al'], $d['online'],
                pct($d['total'], $GLOBALS['totalAtt']), $dbCnt);
        }
        foreach ($GLOBALS['campusDB'] as $campus => $cnt) {
            if (!isset($GLOBALS['campusAtt'][$campus]))
                $rows[] = array($campus, 0, 0, 0, 0, 0, '0%', $cnt);
        }
        $rows[] = array('TOTAL', $GLOBALS['totalAtt'], count($GLOBALS['ftList']),
            count($GLOBALS['reList']), count($GLOBALS['alList']),
            count($GLOBALS['onlineList']), '100%', count($GLOBALS['allMembers']));
        echo makeCSV(array('Campus/University','Attended','First Timers','Regular','Alumni','Online','% of Session','Total in DB'), $rows);
        exit;
    }

    if ($sheet === 'alumni') {
        header('Content-Disposition: attachment; filename="' . $safeName . 'Alumni.csv"');
        $rows = array(
            array('ALUMNI SUMMARY', '', '', '', '', '', ''),
            array('Total Alumni', count($GLOBALS['alList']), '', '', '', '', ''),
            array('First-Time Alumni', count($GLOBALS['ftAlumni']), '', '', '', '', ''),
            array('Returning Alumni', count($GLOBALS['retAlumni']), '', '', '', '', ''),
            array('', '', '', '', '', '', ''),
            array('--- FIRST-TIME ALUMNI ---', '', '', '', '', '', ''),
        );
        $rows[] = array('Name','Contact','Campus','Course','Sessions','Mode','Arrived');
        foreach ($GLOBALS['ftAlumni'] as $a) {
            $rows[] = array($a['FullName'], $a['Contact'],
                $a['Campus'] ?: '—', $a['Course'] ?: '—',
                (int)$a['TotalSessions'], $a['AttendanceMode'],
                date('g:ia', strtotime($a['CheckInTime'])));
        }
        $rows[] = array('--- RETURNING ALUMNI ---', '', '', '', '', '', '');
        foreach ($GLOBALS['retAlumni'] as $a) {
            $rows[] = array($a['FullName'], $a['Contact'],
                $a['Campus'] ?: '—', $a['Course'] ?: '—',
                (int)$a['TotalSessions'], $a['AttendanceMode'],
                date('g:ia', strtotime($a['CheckInTime'])));
        }
        echo makeCSV(array(), $rows);
        exit;
    }

    if ($sheet === 'firsttimers') {
        header('Content-Disposition: attachment; filename="' . $safeName . 'FirstTimers.csv"');
        $rows = array();
        foreach ($GLOBALS['ftList'] as $a) {
            $rows[] = array($a['FullName'], $a['Contact'],
                $a['Campus'] ?: '—', $a['Residence'] ?: '—',
                $a['Course'] ?: '—', $a['AcademicYear'] ?: '—',
                $a['Consent'] ? 'Yes' : 'No',
                date('g:ia', strtotime($a['CheckInTime'])));
        }
        echo makeCSV(array('Full Name','Contact','Campus','Residence','Course','Year','Consent','Arrived'), $rows);
        exit;
    }

    if ($sheet === 'attendees') {
        header('Content-Disposition: attachment; filename="' . $safeName . 'AllAttendees.csv"');
        $rows = array();
        $n = 1;
        foreach ($GLOBALS['attendees'] as $a) {
            $rows[] = array($n++, $a['FullName'], $a['Status'], $a['Contact'],
                $a['AttendanceMode'], $a['Campus'] ?: '—', $a['Course'] ?: '—',
                $a['AcademicYear'] ?: '—', (int)$a['TotalSessions'],
                date('g:ia', strtotime($a['CheckInTime'])));
        }
        $rows[] = array('', 'TOTAL: ' . $GLOBALS['totalAtt'] . ' attendees', '', '', '', '', '', '', '', '');
        echo makeCSV(array('#','Full Name','Status','Contact','Mode','Campus','Course','Year','Sessions','Arrived'), $rows);
        exit;
    }

    if ($sheet === 'souls') {
        header('Content-Disposition: attachment; filename="' . $safeName . 'SoulsWon.csv"');
        $rows = array();
        $n = 1;
        foreach ($GLOBALS['souls'] as $s) {
            $rows[] = array($n++, $s['FullName'], $s['Contact'] ?: '—',
                $s['Campus'] ?: '—', $s['LeadBy'] ?: '—',
                $s['Notes'] ?: '',
                date('g:ia', strtotime($s['RegisteredOn'])));
        }
        echo makeCSV(array('#','Full Name','Contact','Campus','Led By','Notes','Time'), $rows);
        exit;
    }

    if ($sheet === 'database') {
        header('Content-Disposition: attachment; filename="' . $safeName . 'MemberDatabase.csv"');
        $rows = array();
        $n = 1;
        foreach ($GLOBALS['allMembers'] as $m) {
            $rows[] = array($n++, $m['FullName'], $m['Status'], $m['Contact'],
                $m['Campus'] ?: '—', $m['Residence'] ?: '—',
                $m['Course'] ?: '—', $m['AcademicYear'] ?: '—',
                (int)$m['TotalSessions'],
                $m['Consent'] ? 'Yes' : 'No',
                date('M j Y', strtotime($m['RegisteredOn'])));
        }
        $rows[] = array('', 'TOTAL: ' . count($GLOBALS['allMembers']) . ' members', '', '', '', '', '', '', '', '', '');
        echo makeCSV(array('#','Full Name','Status','Contact','Campus','Residence','Course','Year','Sessions','Consent','Member Since'), $rows);
        exit;
    }
}

// ── ZIP OF ALL CSVs ───────────────────────────────────────────────
if ($sheet === 'zip') {
    $safeDate = str_replace('-', '', $date);

    // Build all CSVs in memory
    $files = array();

    // 1. Summary
    $files['1_Summary.csv'] = makeCSV(
        array('Metric', 'Count', 'Of Session', 'Notes'),
        array(
            array('Session Date', $display, '', ''),
            array('Total Attendance', $totalAtt, '100%', ''),
            array('In-Person', count($inPersonList), pct(count($inPersonList),$totalAtt), ''),
            array('Online', count($onlineList), pct(count($onlineList),$totalAtt), 'Via Google Meet'),
            array('First Timers', count($ftList), pct(count($ftList),$totalAtt), ''),
            array('Regular Members', count($reList), pct(count($reList),$totalAtt), ''),
            array('Alumni', count($alList), pct(count($alList),$totalAtt), ''),
            array('First-Time Alumni', count($ftAlumni), '', ''),
            array('Souls Won', count($souls), '', ''),
            array('Total in Database', count($allMembers), '', ''),
        )
    );

    // 2. By Year
    $rows2 = array();
    $labels = array('1st Year'=>'1st Year','2nd Year'=>'2nd Year','3rd Year'=>'3rd Year',
        '4th Year'=>'4th Year','Postgrad'=>'Postgrad','Graduated'=>'Graduated',
        'N/A'=>'N/A',''=>'Not Specified');
    foreach ($yearOrder as $y) {
        $cnt = isset($yearAtt[$y]) ? (int)$yearAtt[$y] : 0;
        $dbCnt = isset($yearDB[$y]) ? (int)$yearDB[$y] : 0;
        $rows2[] = array(isset($labels[$y]) ? $labels[$y] : $y, $cnt,
            pct($cnt,$totalAtt), $dbCnt, $dbCnt > 0 ? pct($cnt,$dbCnt) : '—');
    }
    $rows2[] = array('TOTAL', $totalAtt, '100%', count($allMembers), '');
    $files['2_By_Academic_Year.csv'] = makeCSV(
        array('Academic Year','Attended','% of Session','Total in DB','% DB Attended'), $rows2);

    // 3. Campus
    $rows3 = array();
    foreach ($campusAtt as $campus => $d) {
        $dbCnt = isset($campusDB[$campus]) ? (int)$campusDB[$campus] : 0;
        $rows3[] = array($campus, $d['total'], $d['ft'], $d['re'], $d['al'],
            $d['online'], pct($d['total'],$totalAtt), $dbCnt);
    }
    foreach ($campusDB as $campus => $cnt) {
        if (!isset($campusAtt[$campus]))
            $rows3[] = array($campus, 0, 0, 0, 0, 0, '0%', $cnt);
    }
    $rows3[] = array('TOTAL', $totalAtt, count($ftList), count($reList),
        count($alList), count($onlineList), '100%', count($allMembers));
    $files['3_By_Campus.csv'] = makeCSV(
        array('Campus','Attended','First Timers','Regular','Alumni','Online','%','Total in DB'), $rows3);

    // 4. Alumni
    $rows4 = array(array('--- FIRST-TIME ALUMNI ('.count($ftAlumni).') ---','','','','','',''));
    $rows4[] = array('Name','Contact','Campus','Course','Sessions','Mode','Arrived');
    foreach ($ftAlumni as $a) $rows4[] = array($a['FullName'],$a['Contact'],$a['Campus']?:'—',
        $a['Course']?:'—',(int)$a['TotalSessions'],$a['AttendanceMode'],
        date('g:ia',strtotime($a['CheckInTime'])));
    $rows4[] = array('--- RETURNING ALUMNI ('.count($retAlumni).') ---','','','','','','');
    foreach ($retAlumni as $a) $rows4[] = array($a['FullName'],$a['Contact'],$a['Campus']?:'—',
        $a['Course']?:'—',(int)$a['TotalSessions'],$a['AttendanceMode'],
        date('g:ia',strtotime($a['CheckInTime'])));
    $files['4_Alumni_Report.csv'] = makeCSV(array(), $rows4);

    // 5. First Timers
    $rows5 = array();
    foreach ($ftList as $a) $rows5[] = array($a['FullName'],$a['Contact'],
        $a['Campus']?:'—',$a['Residence']?:'—',$a['Course']?:'—',
        $a['AcademicYear']?:'—',$a['Consent']?'Yes':'No',
        date('g:ia',strtotime($a['CheckInTime'])));
    $files['5_First_Timers.csv'] = makeCSV(
        array('Full Name','Contact','Campus','Residence','Course','Year','Consent','Arrived'), $rows5);

    // 6. All Attendees
    $rows6 = array(); $n = 1;
    foreach ($attendees as $a) $rows6[] = array($n++,$a['FullName'],$a['Status'],
        $a['Contact'],$a['AttendanceMode'],$a['Campus']?:'—',
        $a['Course']?:'—',$a['AcademicYear']?:'—',(int)$a['TotalSessions'],
        date('g:ia',strtotime($a['CheckInTime'])));
    $files['6_All_Attendees.csv'] = makeCSV(
        array('#','Name','Status','Contact','Mode','Campus','Course','Year','Sessions','Arrived'), $rows6);

    // 7. Souls Won
    $rows7 = array(); $n = 1;
    foreach ($souls as $s) $rows7[] = array($n++,$s['FullName'],$s['Contact']?:'—',
        $s['Campus']?:'—',$s['LeadBy']?:'—',$s['Notes']?:'',
        date('g:ia',strtotime($s['RegisteredOn'])));
    $files['7_Souls_Won.csv'] = makeCSV(
        array('#','Name','Contact','Campus','Led By','Notes','Time'), $rows7);

    // 8. Member Database
    $rows8 = array(); $n = 1;
    foreach ($allMembers as $m) $rows8[] = array($n++,$m['FullName'],$m['Status'],
        $m['Contact'],$m['Campus']?:'—',$m['Residence']?:'—',
        $m['Course']?:'—',$m['AcademicYear']?:'—',(int)$m['TotalSessions'],
        $m['Consent']?'Yes':'No',date('M j Y',strtotime($m['RegisteredOn'])));
    $files['8_Member_Database.csv'] = makeCSV(
        array('#','Name','Status','Contact','Campus','Residence','Course','Year','Sessions','Consent','Since'), $rows8);

    // Build ZIP
    $tmp = tempnam(sys_get_temp_dir(), 'mf_');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $fn => $content) {
        $zip->addFromString('ManifestFellowship_' . $date . '/' . $fn, $content);
    }
    $zip->close();

    ob_end_clean();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="ManifestFellowship_Report_' . $date . '.zip"');
    header('Content-Length: ' . filesize($tmp));
    header('Cache-Control: max-age=0');
    readfile($tmp);
    unlink($tmp);
    exit;
}

// ── REPORT SELECTION PAGE (no download param) ─────────────────────
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0">
<title>Reports — <?php echo e($display); ?></title>
<?php echo sharedCSS(); ?>
<style>
.hdr{background:linear-gradient(135deg,#63171b 0%,#9b2c2c 100%);
color:#fff;padding:16px 18px;display:flex;justify-content:space-between;
align-items:center;position:sticky;top:0;z-index:100;
box-shadow:0 4px 16px rgba(0,0,0,.25)}
.hdr-title{font-size:17px;font-weight:900}
.hdr-nav a{display:inline-block;color:rgba(255,255,255,.9);
text-decoration:none;font-size:12px;font-weight:700;
padding:7px 11px;background:rgba(255,255,255,.15);
border-radius:8px;margin-left:8px}
.report-hero{background:linear-gradient(135deg,#1a365d,#2a4a7f);
color:#fff;padding:24px 20px;text-align:center;margin-bottom:16px}
.report-hero h2{font-size:20px;font-weight:900;margin-bottom:4px}
.report-hero p{font-size:13px;opacity:.8}
.stats-mini{display:grid;grid-template-columns:repeat(3,1fr);
gap:10px;margin-bottom:16px}
.sm-card{background:#fff;border-radius:12px;padding:14px 10px;
text-align:center;box-shadow:0 2px 8px rgba(0,0,0,.07)}
.sm-card .n{font-size:26px;font-weight:900;color:#1a365d;line-height:1}
.sm-card .l{font-size:10px;font-weight:800;text-transform:uppercase;
letter-spacing:.07em;color:#a0aec0;margin-top:4px}
.dl-btn{display:flex;align-items:center;gap:12px;padding:14px 16px;
background:#fff;border-radius:12px;margin-bottom:10px;
box-shadow:0 2px 6px rgba(0,0,0,.07);text-decoration:none;
border-left:4px solid #e2e8f0;transition:all .15s}
.dl-btn:hover{box-shadow:0 4px 12px rgba(0,0,0,.1)}
.dl-btn.primary{border-left-color:#c9981a;background:linear-gradient(135deg,#fffbeb,#fff)}
.dl-btn .icon{font-size:24px;flex-shrink:0}
.dl-btn .body{flex:1;min-width:0}
.dl-btn .title{font-size:15px;font-weight:800;color:#1a202c;margin-bottom:2px}
.dl-btn .sub{font-size:12px;color:#718096}
.dl-btn .arr{font-size:18px;color:#a0aec0}
.section-lbl{font-size:11px;font-weight:800;text-transform:uppercase;
letter-spacing:.07em;color:#a0aec0;margin:14px 0 8px}
</style>
</head>
<body>

<header class="hdr">
    <div class="hdr-title">&#128196; Reports</div>
    <nav class="hdr-nav">
        <a href="admin.php">&#8592; Admin</a>
    </nav>
</header>

<div class="report-hero">
    <h2>&#128197; <?php echo e($display); ?></h2>
    <p>
        <?php echo $totalAtt; ?> attended &middot;
        <?php echo count($ftList); ?> first timers &middot;
        <?php echo count($alList); ?> alumni &middot;
        <?php echo count($onlineList); ?> online &middot;
        <?php echo count($souls); ?> souls won
    </p>
</div>

<div class="wrap">

    <!-- Quick stats -->
    <div class="stats-mini">
        <div class="sm-card">
            <div class="n"><?php echo $totalAtt; ?></div>
            <div class="l">Attended</div>
        </div>
        <div class="sm-card">
            <div class="n" style="color:#c53030"><?php echo count($ftList); ?></div>
            <div class="l">First Timers</div>
        </div>
        <div class="sm-card">
            <div class="n" style="color:#553c9a"><?php echo count($souls); ?></div>
            <div class="l">Souls Won</div>
        </div>
    </div>

    <!-- ZIP download -->
    <div class="section-lbl">&#11088; Full Report</div>
    <a href="report.php?date=<?php echo $date; ?>&sheet=zip"
       class="dl-btn primary">
        <span class="icon">&#128230;</span>
        <div class="body">
            <div class="title">Download All 8 Reports (ZIP)</div>
            <div class="sub">One ZIP containing all CSV files — opens in Excel, Google Sheets, Numbers</div>
        </div>
        <span class="arr">&#8595;</span>
    </a>

    <!-- Individual CSVs -->
    <div class="section-lbl">Individual Reports</div>

    <?php
    $sheets = array(
        array('summary',     '&#128202;', 'Summary', 'Top-line numbers, percentages, session overview'),
        array('firsttimers', '&#11088;',  'First Timers Pastoral List', 'Names and contacts for follow-up — ready to send to pastoral team'),
        array('souls',       '&#128591;', 'Souls Won', 'Record of everyone who gave their life to Christ'),
        array('attendees',   '&#128100;', 'All Attendees', 'Complete list colour-coded by status'),
        array('alumni',      '&#127891;', 'Alumni Report', 'First-time vs returning alumni breakdown'),
        array('year',        '&#127979;', 'By Academic Year', 'How many 1st, 2nd, 3rd year etc attended'),
        array('campus',      '&#127979;', 'By Campus / University', 'Attendance broken down by campus'),
        array('database',    '&#128190;', 'Full Member Database', 'Every registered member ever'),
    );
    foreach ($sheets as $s) { ?>
    <a href="report.php?date=<?php echo $date; ?>&sheet=<?php echo $s[0]; ?>"
       class="dl-btn">
        <span class="icon"><?php echo $s[1]; ?></span>
        <div class="body">
            <div class="title"><?php echo $s[2]; ?></div>
            <div class="sub"><?php echo $s[3]; ?></div>
        </div>
        <span class="arr">&#8595;</span>
    </a>
    <?php } ?>

</div>
</body>
</html>

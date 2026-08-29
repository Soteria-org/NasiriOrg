<?php
require_once 'config.php';

$today    = date('Y-m-d');
$viewDate = isset($_GET['date']) ? $_GET['date'] : $today;
$display  = date('l, F j Y', strtotime($viewDate));

$stmt = $pdo->prepare(
    "SELECT m.MemberID, m.FullName, m.Contact, m.Course, m.Campus,
            m.AcademicYear, m.Residence, m.Status,
            a.CheckInTime, a.AttendanceMode,
            (SELECT COUNT(*) FROM attendance a2
             WHERE a2.MemberID=m.MemberID) AS SessionCount
     FROM attendance a JOIN members m ON a.MemberID=m.MemberID
     WHERE a.SessionDate=?
     ORDER BY a.AttendanceMode ASC, a.CheckInTime DESC"
);
$stmt->execute(array($viewDate));
$all = $stmt->fetchAll();

$total  = count($all);
$ftList = array();
$alList = array();
$onlineList = array();
foreach ($all as $r) {
    if ($r['Status'] === 'First Timer')     $ftList[]     = $r;
    if ($r['Status'] === 'Alumni')          $alList[]     = $r;
    if ($r['AttendanceMode'] === 'online')  $onlineList[] = $r;
}
$inPersonCount = $total - count($onlineList);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0">
<title>Attendance Log</title>
<?php echo sharedCSS(); ?>
<style>
.hdr{background:linear-gradient(135deg,#1c4532 0%,#276749 100%);color:#fff;
padding:16px 18px;position:sticky;top:0;z-index:100;
box-shadow:0 4px 16px rgba(0,0,0,.2)}
.hdr-inner{display:flex;justify-content:space-between;align-items:flex-start}
.hdr-title{font-size:18px;font-weight:900}
.hdr-sub{font-size:11px;opacity:.75;margin-top:3px}
.hdr-nav a{display:inline-block;color:rgba(255,255,255,.9);
text-decoration:none;font-size:12px;font-weight:700;
padding:7px 11px;background:rgba(255,255,255,.15);
border-radius:8px;margin-left:8px}
.sgrid{display:grid;grid-template-columns:repeat(2,1fr);gap:10px;margin-bottom:16px}
.sgrid-3{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:0}
.sc{background:#fff;border-radius:12px;padding:14px 10px;
text-align:center;box-shadow:0 2px 8px rgba(0,0,0,.07)}
.sc .n{font-size:30px;font-weight:900;line-height:1}
.sc .n.green{color:#276749}.sc .n.red{color:#c53030}
.sc .n.purple{color:#6b46c1}.sc .n.blue{color:#2c5282}
.sc .n.gold{color:#b7791f}
.sc .l{font-size:10px;font-weight:800;text-transform:uppercase;
letter-spacing:.07em;color:#a0aec0;margin-top:4px}
.toolbar{background:#fff;border-radius:14px;padding:13px 16px;
margin-bottom:16px;box-shadow:0 2px 8px rgba(0,0,0,.07);
display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.toolbar label{font-size:11px;font-weight:800;text-transform:uppercase;
letter-spacing:.06em;color:#718096;white-space:nowrap}
.toolbar input[type=date]{flex:1;min-width:140px;padding:10px 12px;
border:2px solid #e2e8f0;border-radius:10px;font-size:14px;
outline:none;-webkit-appearance:none}
.toolbar input:focus{border-color:#276749}
.toolbar button{padding:10px 18px;
background:linear-gradient(135deg,#276749,#38a169);
color:#fff;border:none;border-radius:10px;font-size:14px;
font-weight:800;cursor:pointer}
.rfbtn{display:block;width:100%;padding:13px;
background:linear-gradient(135deg,#276749,#38a169);
color:#fff;border:none;border-radius:12px;font-size:15px;
font-weight:800;cursor:pointer;margin-bottom:16px}
.section{background:#fff;border-radius:14px;overflow:hidden;
margin-bottom:16px;box-shadow:0 2px 8px rgba(0,0,0,.07)}
.sec-hdr{padding:11px 16px;background:#f7fafc;
border-bottom:1px solid #e8edf3;font-size:11px;font-weight:800;
text-transform:uppercase;letter-spacing:.07em;color:#718096}
.arow{display:flex;align-items:center;gap:12px;
padding:13px 16px;border-bottom:1px solid #f0f4f8}
.arow:last-child{border-bottom:none}
.arow-body{flex:1;min-width:0}
.arow-name{font-weight:700;font-size:14px}
.arow-sub{font-size:12px;color:#718096;margin-top:2px;
white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.arow-right{display:flex;flex-direction:column;
align-items:flex-end;gap:4px;flex-shrink:0}
.arow-time{font-size:11px;color:#a0aec0;font-weight:600;white-space:nowrap}
.empty{text-align:center;padding:50px 20px}
.empty-icon{font-size:40px;margin-bottom:12px}
.empty strong{display:block;font-size:16px;color:#4a5568;margin-bottom:6px}
.empty p{font-size:13px;color:#a0aec0}
</style>
</head>
<body>

<header class="hdr">
    <div class="hdr-inner">
        <div>
            <div class="hdr-title">&#128203; Attendance Log</div>
            <div class="hdr-sub"><?php echo e($display); ?></div>
        </div>
        <nav class="hdr-nav">
            <a href="index.php">&#8592; Check-In</a>
            <a href="admin.php">&#128274;</a>
        </nav>
    </div>
</header>

<div class="wrap">

    <div class="sgrid" style="margin-bottom:10px">
        <div class="sc"><div class="n green"><?php echo $total; ?></div><div class="l">Total</div></div>
        <div class="sc"><div class="n red"><?php echo count($ftList); ?></div><div class="l">First Timers</div></div>
    </div>
    <div class="sgrid-3" style="margin-bottom:16px">
        <div class="sc"><div class="n purple"><?php echo count($alList); ?></div><div class="l">Alumni</div></div>
        <div class="sc"><div class="n gold"><?php echo $inPersonCount; ?></div><div class="l">In-Person</div></div>
        <div class="sc"><div class="n blue"><?php echo count($onlineList); ?></div><div class="l">Online</div></div>
    </div>

    <div class="toolbar">
        <label>Date</label>
        <input type="date" id="dp"
               value="<?php echo e($viewDate); ?>"
               max="<?php echo $today; ?>">
        <button onclick="go()">View</button>
    </div>

    <?php if ($viewDate === $today) { ?>
    <button class="rfbtn" onclick="location.reload()">
        &#8635;&nbsp; Refresh
    </button>
    <?php } ?>

    <?php if ($total === 0) { ?>
    <div class="section">
        <div class="empty">
            <div class="empty-icon">&#128197;</div>
            <strong>No check-ins for this date</strong>
            <p><?php echo ($viewDate === $today)
                ? 'Use the check-in screen to start logging.'
                : 'No session was recorded on this date.'; ?></p>
        </div>
    </div>

    <?php } else { ?>

    <?php if (count($ftList) > 0) { ?>
    <div class="section">
        <div class="sec-hdr">
            &#11088; First Timers &mdash; <?php echo count($ftList); ?>
        </div>
        <?php foreach ($ftList as $a) {
            $sub = e($a['Contact']);
            if ($a['Campus'])    $sub .= ' &middot; ' . e($a['Campus']);
            if ($a['Residence']) $sub .= ' &middot; ' . e($a['Residence']);
        ?>
        <div class="arow">
            <div class="avatar av-ft"><?php echo avLetter($a['FullName']); ?></div>
            <div class="arow-body">
                <div class="arow-name"><?php echo e($a['FullName']); ?></div>
                <div class="arow-sub"><?php echo $sub; ?></div>
            </div>
            <div class="arow-right">
                <span class="pill">&#128197; <?php echo (int)$a['SessionCount']; ?></span>
                <?php echo modeBadge($a['AttendanceMode']); ?>
                <span class="arow-time">
                    <?php echo date('g:ia', strtotime($a['CheckInTime'])); ?>
                </span>
            </div>
        </div>
        <?php } ?>
    </div>
    <?php } ?>

    <div class="section">
        <div class="sec-hdr">
            &#128100; All Attendees &mdash; <?php echo $total; ?>
        </div>
        <?php foreach ($all as $a) {
            $avCls = avClass($a['Status']);
            $sub   = $a['Course'] ? e($a['Course']) : 'No course';
            if ($a['AcademicYear']) $sub .= ' &middot; ' . e($a['AcademicYear']);
            if ($a['Campus'])       $sub .= ' &middot; ' . e($a['Campus']);
        ?>
        <div class="arow">
            <div class="avatar <?php echo $avCls; ?>">
                <?php echo avLetter($a['FullName']); ?>
            </div>
            <div class="arow-body">
                <div class="arow-name">
                    <?php echo e($a['FullName']); ?>
                    <?php echo statusBadge($a['Status']); ?>
                </div>
                <div class="arow-sub"><?php echo $sub; ?></div>
            </div>
            <div class="arow-right">
                <span class="pill">&#128197; <?php echo (int)$a['SessionCount']; ?></span>
                <?php echo modeBadge($a['AttendanceMode']); ?>
                <span class="arow-time">
                    <?php echo date('g:ia', strtotime($a['CheckInTime'])); ?>
                </span>
            </div>
        </div>
        <?php } ?>
    </div>

    <?php } ?>

</div>

<script>
function go() {
    var d = document.getElementById('dp').value;
    if (d) window.location.href = 'attendance.php?date=' + d;
}
</script>
</body>
</html>

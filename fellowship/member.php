<?php
ob_start();
session_start();
require_once 'config.php';

if (empty($_SESSION['fadmin'])) { header('Location: admin.php'); exit; }

$id = (int)(isset($_GET['id']) ? $_GET['id'] : 0);
if ($id <= 0) { header('Location: admin.php'); exit; }

$mSt = $pdo->prepare(
    "SELECT m.*,
            (SELECT COUNT(*) FROM attendance a WHERE a.MemberID=m.MemberID) AS SessionCount,
            (SELECT MIN(SessionDate) FROM attendance a WHERE a.MemberID=m.MemberID) AS FirstSession,
            (SELECT MAX(SessionDate) FROM attendance a WHERE a.MemberID=m.MemberID) AS LastSession
     FROM members m WHERE m.MemberID=?"
);
$mSt->execute(array($id));
$member = $mSt->fetch();
if (!$member) { header('Location: admin.php'); exit; }

// Attendance records for this member
$aSt = $pdo->prepare(
    "SELECT SessionDate, CheckInTime, AttendanceMode
     FROM attendance WHERE MemberID=? ORDER BY SessionDate DESC"
);
$aSt->execute(array($id));
$attended    = $aSt->fetchAll();
$attendedMap = array();
foreach ($attended as $a) { $attendedMap[$a['SessionDate']] = $a; }

// All declared sessions — MONDAY ONLY (DAYOFWEEK = 2)
$allSessions = $pdo->query(
    "SELECT SessionDate, Title FROM sessions
     WHERE DAYOFWEEK(SessionDate) = 2
     ORDER BY SessionDate DESC"
)->fetchAll();

$totalDeclared  = count($allSessions);
$attendedCount  = count($attended);
// Rate is based on declared Monday sessions
$rateBase       = $totalDeclared > 0 ? $totalDeclared : max($attendedCount, 1);
$attendanceRate = min(100, round(($attendedCount / $rateBase) * 100));

$flash = ''; $flashOK = true;
if (isset($_GET['ok']))  { $flash = e($_GET['ok']);  $flashOK = true; }
if (isset($_GET['err'])) { $flash = e($_GET['err']); $flashOK = false; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0">
<title><?php echo e($member['FullName']); ?> — Profile</title>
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
.hero{background:#fff;border-radius:16px;padding:28px 20px;
margin-bottom:16px;box-shadow:0 2px 10px rgba(0,0,0,.07);text-align:center}
.hero-av{width:84px;height:84px;border-radius:50%;display:flex;
align-items:center;justify-content:center;font-weight:900;
font-size:34px;color:#fff;margin:0 auto 14px}
.hero-name{font-size:22px;font-weight:900;color:#1a202c;margin-bottom:6px}
.hero-since{font-size:12px;color:#a0aec0;margin-top:8px}
.stats-4{display:grid;grid-template-columns:repeat(2,1fr);gap:10px;margin-bottom:16px}
.sb{background:#fff;border-radius:12px;padding:14px 10px;
text-align:center;box-shadow:0 2px 8px rgba(0,0,0,.07)}
.sb .n{font-size:22px;font-weight:900;line-height:1;color:#1a365d}
.sb .n.green{color:#276749}.sb .n.red{color:#c53030}
.sb .l{font-size:10px;font-weight:800;text-transform:uppercase;
letter-spacing:.07em;color:#a0aec0;margin-top:4px}
.rate-card{background:#fff;border-radius:14px;padding:16px 18px;
margin-bottom:16px;box-shadow:0 2px 8px rgba(0,0,0,.07)}
.rate-row{display:flex;justify-content:space-between;
align-items:center;margin-bottom:10px}
.rate-title{font-size:13px;font-weight:800;color:#1a202c}
<?php
$rateColor = $attendanceRate >= 75 ? '#276749' : ($attendanceRate >= 50 ? '#b7791f' : '#c53030');
$rateGrad  = $attendanceRate >= 75
    ? 'linear-gradient(90deg,#276749,#48bb78)'
    : ($attendanceRate >= 50
        ? 'linear-gradient(90deg,#b7791f,#f6ad55)'
        : 'linear-gradient(90deg,#c53030,#fc8181)');
?>
.rate-pct{font-size:20px;font-weight:900;color:<?php echo $rateColor; ?>}
.rate-bar{background:#edf2f7;border-radius:20px;height:12px;overflow:hidden}
.rate-fill{height:100%;border-radius:20px;
background:<?php echo $rateGrad; ?>;
width:<?php echo $attendanceRate; ?>%}
.detail-grid{display:grid;grid-template-columns:1fr 1fr;
gap:10px;margin-bottom:16px}
.di{background:#fff;border-radius:12px;padding:14px 16px;
box-shadow:0 2px 6px rgba(0,0,0,.06)}
.di .dk{font-size:10px;font-weight:800;text-transform:uppercase;
letter-spacing:.07em;color:#a0aec0;margin-bottom:5px}
.di .dv{font-size:15px;font-weight:700;color:#1a202c;word-break:break-word}
.di .dv.na{color:#cbd5e0;font-style:italic;font-weight:400}
.act-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px}
.hist-card{background:#fff;border-radius:14px;overflow:hidden;
box-shadow:0 2px 8px rgba(0,0,0,.07);margin-bottom:16px}
.hist-hdr{padding:13px 16px;background:#f7fafc;border-bottom:1px solid #e8edf3;
font-size:11px;font-weight:800;text-transform:uppercase;
letter-spacing:.07em;color:#718096}
.hr-row{display:flex;justify-content:space-between;
align-items:center;padding:13px 16px;border-bottom:1px solid #f0f4f8}
.hr-row:last-child{border-bottom:none}
.hr-row.missed{opacity:.45}
.hr-date{font-weight:700;font-size:14px}
.hr-day{font-size:12px;color:#718096;margin-top:1px}
.hr-right{display:flex;align-items:center;gap:8px}
.hr-time{font-size:12px;color:#a0aec0;font-weight:600}
.check-yes{color:#276749;font-size:18px;font-weight:900}
.check-no{color:#cbd5e0;font-size:18px}
</style>
</head>
<body>

<header class="hdr">
    <div class="hdr-title">&#128100; Member Profile</div>
    <nav class="hdr-nav">
        <a href="admin.php">&#8592; Admin</a>
        <a href="edit.php?id=<?php echo $id; ?>">&#9998; Edit</a>
    </nav>
</header>

<div class="wrap">

    <?php if ($flash !== '') { ?>
    <div class="flash <?php echo $flashOK ? 'ok' : 'err'; ?>">
        <span><?php echo $flashOK ? '&#10003;' : '&#9888;'; ?></span>
        <span><?php echo $flash; ?></span>
    </div>
    <?php } ?>

    <div class="hero">
        <div class="hero-av <?php echo avClass($member['Status']); ?>">
            <?php echo avLetter($member['FullName']); ?>
        </div>
        <div class="hero-name"><?php echo e($member['FullName']); ?></div>
        <?php echo statusBadge($member['Status']); ?>
        <div class="hero-since">
            Member since <?php echo date('F j, Y', strtotime($member['RegisteredOn'])); ?>
        </div>
    </div>

    <div class="stats-4">
        <div class="sb">
            <div class="n green"><?php echo $attendedCount; ?></div>
            <div class="l">Attended</div>
        </div>
        <div class="sb">
            <div class="n red"><?php echo max(0, $totalDeclared - $attendedCount); ?></div>
            <div class="l">Missed</div>
        </div>
        <div class="sb">
            <div class="n" style="font-size:13px;padding-top:4px">
                <?php echo $member['FirstSession']
                    ? date('M j Y', strtotime($member['FirstSession'])) : '—'; ?>
            </div>
            <div class="l">First Visit</div>
        </div>
        <div class="sb">
            <div class="n" style="font-size:13px;padding-top:4px">
                <?php echo $member['LastSession']
                    ? date('M j Y', strtotime($member['LastSession'])) : '—'; ?>
            </div>
            <div class="l">Last Visit</div>
        </div>
    </div>

    <?php if ($totalDeclared > 0) { ?>
    <div class="rate-card">
        <div class="rate-row">
            <span class="rate-title">&#128202; Attendance Rate (Monday sessions)</span>
            <span class="rate-pct"><?php echo $attendanceRate; ?>%</span>
        </div>
        <div class="rate-bar"><div class="rate-fill"></div></div>
        <div style="font-size:11px;color:#a0aec0;margin-top:8px">
            <?php echo $attendedCount; ?> of <?php echo $totalDeclared; ?> Monday sessions
        </div>
    </div>
    <?php } ?>

    <div class="detail-grid">
        <div class="di">
            <div class="dk">&#128222; Phone</div>
            <div class="dv"><?php echo e($member['Contact']); ?></div>
        </div>
        <div class="di">
            <div class="dk">&#127979; Campus</div>
            <div class="dv <?php echo $member['Campus'] ? '' : 'na'; ?>">
                <?php echo $member['Campus'] ? e($member['Campus']) : 'Not set'; ?>
            </div>
        </div>
        <div class="di">
            <div class="dk">&#127968; Residence</div>
            <div class="dv <?php echo $member['Residence'] ? '' : 'na'; ?>">
                <?php echo $member['Residence'] ? e($member['Residence']) : 'Not set'; ?>
            </div>
        </div>
        <div class="di">
            <div class="dk">&#128218; Course</div>
            <div class="dv <?php echo $member['Course'] ? '' : 'na'; ?>">
                <?php echo $member['Course'] ? e($member['Course']) : 'Not set'; ?>
            </div>
        </div>
        <div class="di">
            <div class="dk">&#127891; Year</div>
            <div class="dv <?php echo $member['AcademicYear'] ? '' : 'na'; ?>">
                <?php echo $member['AcademicYear'] ? e($member['AcademicYear']) : 'Not set'; ?>
            </div>
        </div>
        <div class="di">
            <div class="dk">&#9989; Consent</div>
            <div class="dv" style="color:<?php echo $member['Consent'] ? '#276749' : '#c53030'; ?>">
                <?php echo $member['Consent'] ? 'Given' : 'Not given'; ?>
            </div>
        </div>
    </div>

    <div class="act-grid">
        <a href="edit.php?id=<?php echo $id; ?>"
           class="btn btn-gold" style="text-align:center">
            &#9998;&nbsp; Edit
        </a>
        <a href="qr_view.php?id=<?php echo $id; ?>"
           class="btn btn-teal" style="text-align:center">
            &#128247;&nbsp; QR Code
        </a>
    </div>
    <form method="POST" action="admin.php" style="margin-bottom:16px"
          onsubmit="return confirm('Delete <?php echo e(addslashes($member['FullName'])); ?>?\n\nAll attendance records will also be removed.')">
        <input type="hidden" name="del" value="<?php echo $id; ?>">
        <button type="submit" class="btn btn-red btn-block">
            &#128465;&nbsp; Delete Member
        </button>
    </form>

    <!-- Session history — Mondays only -->
    <div class="hist-card">
        <div class="hist-hdr">
            &#128197; Monday Session History
            <?php if ($totalDeclared > 0) {
                echo '&mdash; ' . $attendedCount . ' / ' . $totalDeclared . ' sessions';
            } ?>
        </div>

        <?php if (empty($allSessions) && empty($attended)) { ?>
        <div class="empty" style="padding:30px">No Monday session records yet.</div>

        <?php } elseif (!empty($allSessions)) {
            foreach ($allSessions as $s) {
                $sd    = $s['SessionDate'];
                $wasIn = isset($attendedMap[$sd]);
                $rec   = $wasIn ? $attendedMap[$sd] : null;
            ?>
            <div class="hr-row <?php echo $wasIn ? '' : 'missed'; ?>">
                <div>
                    <div class="hr-date"><?php echo date('F j, Y', strtotime($sd)); ?></div>
                    <div class="hr-day">
                        <?php echo date('l', strtotime($sd)); ?>
                        <?php if ($s['Title']) echo ' &mdash; ' . e($s['Title']); ?>
                    </div>
                </div>
                <div class="hr-right">
                    <?php if ($wasIn && $rec) { ?>
                    <?php echo modeBadge($rec['AttendanceMode']); ?>
                    <span class="hr-time">
                        <?php echo date('g:ia', strtotime($rec['CheckInTime'])); ?>
                    </span>
                    <span class="check-yes">&#10003;</span>
                    <?php } else { ?>
                    <span class="hr-time" style="color:#a0aec0">Not attended</span>
                    <span class="check-no">&#10005;</span>
                    <?php } ?>
                </div>
            </div>
            <?php } ?>

        <?php } else {
            // No declared sessions — show attended sessions only, no missed
            foreach ($attended as $a) { ?>
            <div class="hr-row">
                <div>
                    <div class="hr-date">
                        <?php echo date('F j, Y', strtotime($a['SessionDate'])); ?>
                    </div>
                    <div class="hr-day">
                        <?php echo date('l', strtotime($a['SessionDate'])); ?>
                    </div>
                </div>
                <div class="hr-right">
                    <?php echo modeBadge($a['AttendanceMode']); ?>
                    <span class="hr-time">
                        <?php echo date('g:ia', strtotime($a['CheckInTime'])); ?>
                    </span>
                    <span class="check-yes">&#10003;</span>
                </div>
            </div>
            <?php } ?>
        <?php } ?>
    </div>

</div>
</body>
</html>

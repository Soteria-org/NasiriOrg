<?php
require_once 'config.php';

$token = isset($_GET['t']) ? trim($_GET['t']) : '';
$today = date('Y-m-d');

$status   = 'error';
$member   = null;
$upgraded = false;
$sessions = 0;
$message  = 'Invalid QR code.';
$needsVerification = false;

if ($token !== '') {
    $mSt = $pdo->prepare(
        "SELECT MemberID, FullName, Status, AcademicDataVerified FROM members WHERE qr_token = ?"
    );
    $mSt->execute(array($token));
    $member = $mSt->fetch();

    if (!$member) {
        $message = 'QR code not recognised. Please register at the desk.';
    } else {
        $chk = $pdo->prepare(
            "SELECT AttendanceID FROM attendance
             WHERE MemberID = ? AND SessionDate = ?"
        );
        $chk->execute(array($member['MemberID'], $today));

        if ($chk->fetch()) {
            $status  = 'already';
            $message = 'You&rsquo;re already checked in today!';
        } else {
            try {
                $ins = $pdo->prepare(
                    "INSERT INTO attendance (MemberID, SessionDate, AttendanceMode)
                     VALUES (?,?,?)"
                );
                $ins->execute(array($member['MemberID'], $today, 'in-person'));

                if ($member['Status'] === 'First Timer') {
                    $cnt = $pdo->prepare(
                        "SELECT COUNT(*) AS c FROM attendance WHERE MemberID = ?"
                    );
                    $cnt->execute(array($member['MemberID']));
                    $row = $cnt->fetch();
                    if ((int)$row['c'] >= 2) {
                        $pdo->prepare(
                            "UPDATE members SET Status = 'Regular' WHERE MemberID = ?"
                        )->execute(array($member['MemberID']));
                        $upgraded         = true;
                        $member['Status'] = 'Regular';
                    }
                }

                $cntSt = $pdo->prepare(
                    "SELECT COUNT(*) AS c FROM attendance WHERE MemberID = ?"
                );
                $cntSt->execute(array($member['MemberID']));
                $sessions = (int)$cntSt->fetch()['c'];

                $status  = 'success';
                $message = $upgraded
                    ? 'Checked in! Welcome back &mdash; you&rsquo;re now a Regular!'
                    : 'Successfully checked in!';
                $needsVerification = needsAcademicVerification($member);

            } catch (PDOException $ex) {
                $message = 'Check-in failed. Please check in at the desk.';
            }
        }
    }
}

$iconColor = $status === 'success' ? '#276749'
           : ($status === 'already' ? '#b7791f' : '#c53030');
$bgColor   = $status === 'success' ? '#c6f6d5'
           : ($status === 'already' ? '#fffbeb' : '#fed7d7');
$icon      = $status === 'success' ? '&#10003;'
           : ($status === 'already' ? '&#9888;' : '&#10005;');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0">
<title><?php echo $status === 'success' ? 'Checked In!' : ($status === 'already' ? 'Already In' : 'Error'); ?></title>
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;
background:<?php echo $status === 'success' ? '#1a365d' : '#f0f4f8'; ?>;
min-height:100vh;display:flex;align-items:center;
justify-content:center;padding:20px;overflow:hidden}
.card{background:#fff;border-radius:24px;padding:40px 28px;
max-width:380px;width:100%;text-align:center;
box-shadow:0 20px 60px rgba(0,0,0,.25);
border-top:6px solid <?php echo $iconColor; ?>;
position:relative;z-index:1}
.icon-circle{width:90px;height:90px;border-radius:50%;
background:<?php echo $bgColor; ?>;border:3px solid <?php echo $iconColor; ?>;
display:flex;align-items:center;justify-content:center;
font-size:40px;color:<?php echo $iconColor; ?>;
margin:0 auto 20px;font-weight:900;
animation:popIn .5s cubic-bezier(.34,1.56,.64,1)}
@keyframes popIn{from{transform:scale(0);opacity:0}to{transform:scale(1);opacity:1}}
.avatar{width:56px;height:56px;border-radius:50%;
display:flex;align-items:center;justify-content:center;
font-weight:900;font-size:22px;color:#fff;margin:0 auto 12px}
.av-ft{background:linear-gradient(135deg,#c53030,#e53e3e)}
.av-al{background:linear-gradient(135deg,#6b46c1,#9f7aea)}
.av-re{background:linear-gradient(135deg,#276749,#48bb78)}
.name{font-size:22px;font-weight:900;color:#1a202c;margin-bottom:6px}
.status-row{margin-bottom:16px}
.badge{display:inline-block;padding:3px 12px;border-radius:20px;
font-size:12px;font-weight:800}
.badge-ft{background:#fed7d7;color:#c53030}
.badge-al{background:#e9d8fd;color:#6b46c1}
.badge-re{background:#c6f6d5;color:#276749}
.message{font-size:15px;color:#4a5568;margin-bottom:16px;line-height:1.5}
.upgrade{background:linear-gradient(135deg,#c9981a,#f6ad55);
color:#1a202c;padding:10px 20px;border-radius:20px;
font-size:13px;font-weight:800;display:inline-block;margin-bottom:16px;
animation:slideUp .4s ease .3s both}
@keyframes slideUp{from{transform:translateY(12px);opacity:0}to{transform:translateY(0);opacity:1}}
.sessions{font-size:13px;color:#a0aec0;margin-bottom:20px;font-weight:600}
.datetime{font-size:12px;color:#a0aec0;margin-bottom:24px}
.btn-back{display:block;padding:14px;background:linear-gradient(135deg,#1a365d,#2c5282);
color:#fff;border:none;border-radius:12px;font-size:15px;font-weight:800;
cursor:pointer;text-decoration:none;text-align:center}
.confetti-container{position:fixed;top:0;left:0;right:0;
bottom:0;pointer-events:none;overflow:hidden;z-index:0}
.confetti-piece{position:absolute;top:-10px;
animation:fall linear forwards}
@keyframes fall{
    0%{transform:translateY(0) rotate(0deg);opacity:1}
    100%{transform:translateY(110vh) rotate(720deg);opacity:0}}
</style>
</head>
<body>

<?php if ($status === 'success') { ?>
<div class="confetti-container" id="cc"></div>
<?php } ?>

<div class="card">
    <div class="icon-circle"><?php echo $icon; ?></div>

    <?php if ($member && isset($member['FullName'])) {
        $avCls = isset($member['Status'])
            ? ($member['Status'] === 'First Timer' ? 'av-ft'
              : ($member['Status'] === 'Alumni' ? 'av-al' : 'av-re'))
            : 'av-re';
        $init = strtoupper(mb_substr($member['FullName'], 0, 1));
    ?>
    <div class="avatar <?php echo $avCls; ?>"><?php echo $init; ?></div>
    <div class="name"><?php echo e($member['FullName']); ?></div>
    <?php if (isset($member['Status'])) {
        $bCls = $member['Status'] === 'First Timer' ? 'badge-ft'
              : ($member['Status'] === 'Alumni' ? 'badge-al' : 'badge-re');
    ?>
    <div class="status-row">
        <span class="badge <?php echo $bCls; ?>"><?php echo e($member['Status']); ?></span>
    </div>
    <?php } ?>
    <?php } ?>

    <?php if ($upgraded) { ?>
    <div class="upgrade">&#11088; Upgraded to Regular Member!</div>
    <?php } ?>

    <div class="message"><?php echo $message; ?></div>

    <?php if ($status === 'success') { ?>
    <div class="sessions">
        Session <?php echo $sessions; ?> total attended
    </div>
    <div class="datetime">
        &#128197; <?php echo date('l, F j Y'); ?> &middot;
        &#128337; <?php echo date('g:ia'); ?>
    </div>
    <?php } ?>

    <a href="index.php" class="btn-back">Back to Check-In</a>
</div>

<?php if ($status === 'success' && $needsVerification) { echo academicVerifyModalHTML($pdo); } ?>

<?php if ($status === 'success') { ?>
<script>
(function() {
    var colours = ['#c9981a','#f6ad55','#48bb78','#4299e1','#9f7aea','#fc8181','#fff'];
    var cc = document.getElementById('cc');
    for (var i = 0; i < 90; i++) {
        (function() {
            var el = document.createElement('div');
            el.className = 'confetti-piece';
            el.style.left            = Math.random() * 100 + 'vw';
            el.style.background      = colours[Math.floor(Math.random() * colours.length)];
            el.style.width           = (Math.random() * 8 + 5) + 'px';
            el.style.height          = (Math.random() * 10 + 5) + 'px';
            el.style.borderRadius    = Math.random() > 0.5 ? '50%' : '2px';
            el.style.animationDuration = (Math.random() * 2 + 1.5) + 's';
            el.style.animationDelay  = (Math.random() * 1.2) + 's';
            cc.appendChild(el);
            setTimeout(function() { if (el.parentNode) el.parentNode.removeChild(el); }, 3500);
        })();
    }
}());
</script>
<?php if ($needsVerification) { ?>
<script>
setTimeout(function () { openAcademicVerify(<?php echo (int)$member['MemberID']; ?>); }, 3000);
</script>
<?php } ?>
<?php } ?>
</body>
</html>

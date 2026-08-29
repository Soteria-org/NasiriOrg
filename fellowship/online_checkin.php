<?php
require_once 'config.php';

$token = isset($_GET['t']) ? trim($_GET['t']) : '';
$today = date('Y-m-d');

// Validate token against open session
$sesStmt = $pdo->prepare(
    "SELECT * FROM sessions
     WHERE OnlineToken=? AND SessionDate=? AND IsOpen=1 LIMIT 1"
);
$sesStmt->execute(array($token, $today));
$session     = $sesStmt->fetch();
$tokenValid  = ($session !== false);

$done     = isset($_GET['done']) ? 1 : 0;
$doneName = isset($_GET['name']) ? e($_GET['name']) : '';
$doneUp   = isset($_GET['up'])   ? (int)$_GET['up'] : 0;
$doneMid  = isset($_GET['mid'])  ? (int)$_GET['mid'] : 0;
$doneAV   = isset($_GET['av'])   ? (int)$_GET['av']  : 0;

// Handle check-in submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tokenValid) {
    $memberID = (int)(isset($_POST['member_id']) ? $_POST['member_id'] : 0);
    if ($memberID > 0) {
        $chk = $pdo->prepare(
            "SELECT AttendanceID FROM attendance WHERE MemberID=? AND SessionDate=?"
        );
        $chk->execute(array($memberID, $today));
        if ($chk->fetch()) {
            header('Location: online_checkin.php?t=' . urlencode($token)
                . '&done=1&name=' . urlencode('You') . '&already=1');
            exit;
        }
        $pdo->prepare(
            "INSERT INTO attendance (MemberID,SessionDate,AttendanceMode)
             VALUES (?,?,'online')"
        )->execute(array($memberID, $today));

        // Auto-upgrade
        $mSt = $pdo->prepare("SELECT Status,FullName,AcademicDataVerified FROM members WHERE MemberID=?");
        $mSt->execute(array($memberID));
        $m = $mSt->fetch();
        $upgraded = false;
        if ($m && $m['Status'] === 'First Timer') {
            $cnt = $pdo->prepare("SELECT COUNT(*) AS c FROM attendance WHERE MemberID=?");
            $cnt->execute(array($memberID));
            if ((int)$cnt->fetch()['c'] >= 2) {
                $pdo->prepare("UPDATE members SET Status='Regular' WHERE MemberID=?")
                    ->execute(array($memberID));
                $upgraded = true;
            }
        }
        $name = $m ? $m['FullName'] : 'You';
        $needsVerification = $m ? needsAcademicVerification($m) : false;
        header('Location: online_checkin.php?t=' . urlencode($token)
            . '&done=1&name=' . urlencode($name)
            . '&up=' . ($upgraded ? 1 : 0)
            . '&mid=' . $memberID
            . '&av=' . ($needsVerification ? 1 : 0));
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0">
<title>Online Check-In — Manifest Fellowship</title>
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;
background:#f0f4f8;min-height:100vh;padding:16px}
.page-hdr{background:linear-gradient(135deg,#1a365d,#2a4a7f);
color:#fff;border-radius:16px;padding:24px 20px;
text-align:center;margin-bottom:16px}
.page-hdr h1{font-size:20px;font-weight:900;margin-bottom:4px}
.page-hdr p{font-size:13px;opacity:.8}
.card{background:#fff;border-radius:14px;padding:18px 20px;
margin-bottom:14px;box-shadow:0 2px 8px rgba(0,0,0,.07)}
.fg label{display:block;font-size:11px;font-weight:800;
text-transform:uppercase;letter-spacing:.07em;color:#718096;margin-bottom:7px}
.fg input{width:100%;padding:13px 14px;font-size:16px;
border:2px solid #e2e8f0;border-radius:10px;outline:none;
-webkit-appearance:none;transition:border-color .2s}
.fg input:focus{border-color:#c9981a}
.rr{display:flex;align-items:center;gap:12px;padding:13px;
border:1.5px solid #e8edf3;border-radius:12px;margin-bottom:8px;
cursor:pointer;background:#f8fafc}
.rr:active{background:#fffbeb;border-color:#f6e05e}
.av{width:38px;height:38px;border-radius:50%;
display:flex;align-items:center;justify-content:center;
font-weight:900;font-size:15px;color:#fff;flex-shrink:0}
.av-ft{background:linear-gradient(135deg,#c53030,#e53e3e)}
.av-al{background:linear-gradient(135deg,#6b46c1,#9f7aea)}
.av-re{background:linear-gradient(135deg,#276749,#48bb78)}
.rr-name{font-weight:700;font-size:14px;color:#1a202c}
.rr-sub{font-size:12px;color:#718096;margin-top:1px}
.badge{display:inline-block;padding:2px 8px;border-radius:20px;
font-size:10px;font-weight:800;margin-left:4px}
.badge-ft{background:#fed7d7;color:#c53030}
.badge-al{background:#e9d8fd;color:#6b46c1}
.badge-re{background:#c6f6d5;color:#276749}
/* Success */
.success-wrap{text-align:center;padding:40px 20px}
.success-circle{width:90px;height:90px;border-radius:50%;
background:#c6f6d5;border:3px solid #9ae6b4;
display:flex;align-items:center;justify-content:center;
font-size:40px;color:#276749;margin:0 auto 20px;
animation:pop .5s cubic-bezier(.34,1.56,.64,1)}
@keyframes pop{from{transform:scale(0)}to{transform:scale(1)}}
.success-name{font-size:26px;font-weight:900;color:#1a202c;margin-bottom:6px}
.success-sub{font-size:15px;color:#4a5568;margin-bottom:20px}
/* Invalid */
.invalid-wrap{text-align:center;padding:40px 20px}
</style>
</head>
<body>

<?php if ($done && $doneName !== '') { ?>
<div class="success-wrap">
    <div class="success-circle">&#127760;</div>
    <div class="success-name"><?php echo $doneName; ?></div>
    <div class="success-sub">
        Checked in online!<br>
        <?php echo date('l, F j Y'); ?> &middot; <?php echo date('g:ia'); ?>
    </div>
    <?php if ($doneUp) { ?>
    <div style="background:linear-gradient(135deg,#c9981a,#f6ad55);
        color:#1a202c;padding:10px 20px;border-radius:20px;
        font-size:14px;font-weight:800;display:inline-block;margin-bottom:16px">
        &#11088; Upgraded to Regular!
    </div>
    <?php } ?>
    <p style="font-size:13px;color:#a0aec0">You can close this page.</p>
</div>

<?php if ($doneAV && $doneMid > 0) { echo academicVerifyModalHTML($pdo); ?>
<script>
setTimeout(function () { openAcademicVerify(<?php echo (int)$doneMid; ?>); }, 1200);
</script>
<?php } ?>

<?php } elseif (!$tokenValid) { ?>
<div class="invalid-wrap">
    <div style="font-size:48px;margin-bottom:16px">&#9888;&#65039;</div>
    <h2 style="color:#c53030;margin-bottom:10px">Link Not Valid</h2>
    <p style="color:#718096;line-height:1.6;max-width:300px;margin:0 auto">
        This check-in link has expired or the session is not currently open.
        Ask the fellowship admin for the active link.
    </p>
</div>

<?php } else { ?>
<div class="page-hdr">
    <h1>&#127760; Online Check-In</h1>
    <p>Manifest Fellowship &mdash; <?php echo date('l, F j Y'); ?></p>
</div>

<div class="card">
    <p style="font-size:14px;color:#718096;margin-bottom:16px;line-height:1.6">
        Search for your name or phone number to record your attendance.
    </p>
    <div class="fg" style="margin-bottom:14px">
        <label>Your Name or Phone Number</label>
        <input type="search" id="onlineSearch"
               placeholder="Start typing&hellip;"
               autocomplete="off" autocorrect="off"
               autocapitalize="off" spellcheck="false">
    </div>
    <div id="onlineResults"></div>
</div>

<div class="card" style="text-align:center">
    <p style="font-size:13px;color:#718096;line-height:1.6">
        Not registered yet?<br>
        Come to the registration desk on your next in-person Monday.
    </p>
</div>

<script>
var timer;
document.getElementById('onlineSearch').addEventListener('input', function() {
    clearTimeout(timer);
    var q = this.value.trim();
    if (q.length < 2) { document.getElementById('onlineResults').innerHTML = ''; return; }
    timer = setTimeout(function() {
        fetch('search.php?q=' + encodeURIComponent(q))
            .then(function(r) { return r.json(); })
            .then(renderOnline);
    }, 300);
});

function renderOnline(data) {
    var div = document.getElementById('onlineResults');
    if (!data.length) {
        div.innerHTML = '<p style="text-align:center;color:#a0aec0;padding:14px;font-size:14px">No member found. Please register in person.</p>';
        return;
    }
    var html = '';
    data.forEach(function(m) {
        var avCls = m.Status === 'First Timer' ? 'av-ft' : (m.Status === 'Alumni' ? 'av-al' : 'av-re');
        var bCls  = m.Status === 'First Timer' ? 'badge-ft' : (m.Status === 'Alumni' ? 'badge-al' : 'badge-re');
        var warn  = m.AlreadyIn ? '<div style="font-size:11px;color:#b7791f;font-weight:700;margin-top:3px">&#9888; Already checked in today</div>' : '';
        html += '<form method="POST" style="margin-bottom:0">'
            + '<input type="hidden" name="member_id" value="' + m.MemberID + '">'
            + '<button type="submit" class="rr" style="width:100%;text-align:left;border:1.5px solid #e8edf3;background:#f8fafc"'
            + (m.AlreadyIn ? ' disabled style="opacity:.55;cursor:not-allowed;width:100%;text-align:left"' : '')
            + '>'
            + '<div class="av ' + avCls + '">' + esc(m.FullName.charAt(0).toUpperCase()) + '</div>'
            + '<div><div class="rr-name">' + esc(m.FullName) + '<span class="badge ' + bCls + '">' + esc(m.Status) + '</span></div>'
            + '<div class="rr-sub">' + esc(m.Contact) + '</div>' + warn + '</div>'
            + '</button></form>';
    });
    div.innerHTML = html;
}

function esc(s) {
    if (!s) return '';
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}
</script>
<?php } ?>
</body>
</html>

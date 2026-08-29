<?php
ob_start();
session_start();
require_once 'config.php';

if (empty($_SESSION['fadmin'])) {
    header('Location: admin.php');
    exit;
}

$id = (int)(isset($_GET['id']) ? $_GET['id'] : 0);
if ($id <= 0) { header('Location: admin.php'); exit; }

// Ensure token exists
$check = $pdo->prepare("SELECT qr_token FROM members WHERE MemberID = ?");
$check->execute(array($id));
$row = $check->fetch();
if (!$row) { header('Location: admin.php'); exit; }

if (!$row['qr_token']) {
    $token = generateToken();
    $pdo->prepare("UPDATE members SET qr_token = ? WHERE MemberID = ?")
        ->execute(array($token, $id));
} else {
    $token = $row['qr_token'];
}

$mSt = $pdo->prepare(
    "SELECT FullName, Status, Contact, Campus FROM members WHERE MemberID = ?"
);
$mSt->execute(array($id));
$member = $mSt->fetch();
if (!$member) { header('Location: admin.php'); exit; }

$checkinURL = baseURL() . '/qr_checkin.php?t=' . $token;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0">
<title>QR Code — <?php echo e($member['FullName']); ?></title>
<?php echo sharedCSS(); ?>
<style>
.hdr{background:linear-gradient(135deg,#234e52 0%,#2c7a7b 100%);color:#fff;
padding:16px 18px;display:flex;justify-content:space-between;align-items:center;
position:sticky;top:0;z-index:100;box-shadow:0 4px 16px rgba(0,0,0,.2)}
.hdr-title{font-size:17px;font-weight:900}
.hdr-nav a{display:inline-block;color:rgba(255,255,255,.9);text-decoration:none;
font-size:12px;font-weight:700;padding:7px 11px;
background:rgba(255,255,255,.15);border-radius:8px;margin-left:8px}
.qr-card{background:#fff;border-radius:20px;padding:32px 24px;
text-align:center;margin-bottom:16px;box-shadow:0 4px 20px rgba(0,0,0,.1)}
.member-info{margin-bottom:20px}
.member-name{font-size:22px;font-weight:900;color:#1a202c;margin-bottom:6px}
.member-sub{font-size:13px;color:#718096}
.qr-wrap{display:flex;justify-content:center;
min-height:240px;align-items:center;margin:16px 0}
.qr-hint{font-size:13px;color:#718096;line-height:1.6;margin-top:8px}
.instr{background:#fffbeb;border:1.5px solid #f6e05e;
border-radius:12px;padding:16px;margin-bottom:16px}
.instr h3{font-size:14px;font-weight:800;color:#b7791f;margin-bottom:10px}
.instr ol{padding-left:18px}
.instr li{font-size:13px;color:#744210;line-height:1.8}
@media print{
    .hdr,.hdr-nav,.no-print{display:none!important}
    body{background:#fff}
    .qr-card{box-shadow:none;border:1px solid #e2e8f0}
}
</style>
</head>
<body>

<header class="hdr">
    <div class="hdr-title">&#128247; QR Check-In Code</div>
    <nav class="hdr-nav">
        <a href="member.php?id=<?php echo $id; ?>">&#8592; Profile</a>
        <a href="admin.php">Admin</a>
    </nav>
</header>

<div class="wrap">

    <div class="qr-card">
        <div class="member-info">
            <div class="avatar <?php echo avClass($member['Status']); ?>"
                 style="width:56px;height:56px;font-size:22px;margin:0 auto 12px">
                <?php echo avLetter($member['FullName']); ?>
            </div>
            <div class="member-name"><?php echo e($member['FullName']); ?></div>
            <div class="member-sub">
                <?php echo statusBadge($member['Status']); ?>
                <?php if ($member['Contact']) echo ' &middot; ' . e($member['Contact']); ?>
            </div>
        </div>

        <div class="qr-wrap" id="qrwrap">
            <div id="qrcode"></div>
        </div>

        <div class="qr-hint">
            <strong style="color:#1a202c;display:block;margin-bottom:4px">
                &#128247; Ask them to screenshot this now
            </strong>
            They show this code on their phone every Monday.
            Team member scans it &rarr; checked in instantly.
        </div>
    </div>

    <div class="instr">
        <h3>&#128247; Two Ways to Scan This Code</h3>
        <p style="font-size:13px;color:#744210;margin-bottom:10px;font-weight:700">
            Option 1 &mdash; Native Camera App (works on all phones):
        </p>
        <ol>
            <li>Open the phone&rsquo;s camera app (no QR app needed)</li>
            <li>Point it at the QR code on screen</li>
            <li><strong>A notification banner appears at the top &mdash; tap it</strong></li>
            <li>Browser opens the green check-in page &rarr; done</li>
        </ol>
        <p style="font-size:13px;color:#744210;margin:10px 0;font-weight:700">
            Option 2 &mdash; In-Built Scanner (Android + laptop Chrome):
        </p>
        <ol>
            <li>Open <code style="font-size:12px;background:#f6e05e;padding:1px 5px;border-radius:4px">
                scanner.php</code> on the team member&rsquo;s device</li>
            <li>Allow camera when prompted</li>
            <li>Point at the QR code &rarr; instant check-in on screen</li>
        </ol>
    </div>

    <button class="btn btn-gray btn-block no-print" onclick="window.print()">
        &#128438; Print This Page
    </button>

</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
try {
    new QRCode(document.getElementById('qrcode'), {
        text:         <?php echo json_encode($checkinURL); ?>,
        width:        220,
        height:       220,
        colorDark:    '#1A202C',
        colorLight:   '#FFFFFF',
        correctLevel: QRCode.CorrectLevel.H
    });
} catch(e) {
    document.getElementById('qrcode').innerHTML =
        '<div style="padding:20px;font-size:13px;color:#c53030;max-width:220px">' +
        'QR library could not load. This page needs internet to generate QR codes.</div>';
}
</script>
</body>
</html>

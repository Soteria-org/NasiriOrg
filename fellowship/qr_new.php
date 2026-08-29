<?php
require_once 'config.php';

$id   = (int)(isset($_GET['id'])   ? $_GET['id']   : 0);
$name = isset($_GET['name']) ? e($_GET['name']) : 'New Member';

if ($id <= 0) {
    header('Location: index.php');
    exit;
}

$mSt = $pdo->prepare(
    "SELECT FullName, Status, Contact, Campus, qr_token FROM members WHERE MemberID = ?"
);
$mSt->execute(array($id));
$member = $mSt->fetch();
if (!$member) {
    header('Location: index.php');
    exit;
}

$token     = $member['qr_token'];
$checkinURL = baseURL() . '/qr_checkin.php?t=' . $token;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0">
<title>Welcome — <?php echo e($member['FullName']); ?></title>
<?php echo sharedCSS(); ?>
<style>
body{background:#1a365d}
.top-bar{padding:16px 18px;display:flex;align-items:center;gap:12px}
.top-bar a{color:rgba(255,255,255,.8);font-size:13px;font-weight:700;
text-decoration:none;background:rgba(255,255,255,.15);
padding:8px 14px;border-radius:10px}
.hero{text-align:center;padding:20px 24px 0;color:#fff}
.hero-circle{width:80px;height:80px;border-radius:50%;
background:linear-gradient(135deg,#c9981a,#f6ad55);
display:flex;align-items:center;justify-content:center;
font-size:36px;margin:0 auto 16px;
animation:popIn .5s cubic-bezier(.34,1.56,.64,1)}
@keyframes popIn{
    from{transform:scale(0);opacity:0}
    to{transform:scale(1);opacity:1}}
.hero-name{font-size:24px;font-weight:900;margin-bottom:6px}
.hero-sub{font-size:14px;opacity:.8;margin-bottom:4px}
.hero-status{font-size:13px;opacity:.65;margin-bottom:24px}
.qr-card{background:#fff;border-radius:20px;margin:0 16px 16px;
padding:24px;text-align:center;box-shadow:0 8px 40px rgba(0,0,0,.3)}
.qr-box{display:flex;justify-content:center;min-height:240px;
align-items:center;margin:16px 0 12px}
.qr-label{font-size:13px;color:#718096;line-height:1.6}
.qr-label strong{display:block;font-size:15px;color:#1a202c;margin-bottom:4px}
.action-row{display:grid;grid-template-columns:1fr 1fr;gap:10px;
margin:0 16px 20px}
.confetti-container{position:fixed;top:0;left:0;right:0;
bottom:0;pointer-events:none;overflow:hidden;z-index:0}
.confetti-piece{position:absolute;top:-10px;width:10px;height:10px;
border-radius:2px;animation:fall linear forwards}
@keyframes fall{
    0%{transform:translateY(0) rotate(0deg);opacity:1}
    100%{transform:translateY(110vh) rotate(720deg);opacity:0}}
</style>
</head>
<body>

<div class="confetti-container" id="cc"></div>

<div class="top-bar">
    <a href="index.php">&#8592; Back to Check-In</a>
</div>

<div class="hero" style="position:relative;z-index:1">
    <div class="hero-circle">&#10022;</div>
    <div class="hero-name">Welcome, <?php echo e($member['FullName']); ?>!</div>
    <div class="hero-sub">You&rsquo;ve been registered and checked in.</div>
    <div class="hero-status">
        <?php echo statusBadge($member['Status']); ?> &nbsp;
        <?php echo date('l, F j Y'); ?>
    </div>
</div>

<div class="qr-card" style="position:relative;z-index:1">
    <div class="qr-label">
        <strong>&#128247; Your QR Check-In Code</strong>
        Screenshot this now and save it to your camera roll.
        Next Monday, show this code — it checks you in instantly.
    </div>
    <div class="qr-box">
        <div id="qrcode"></div>
    </div>
    <div class="qr-label" style="font-size:11px;color:#a0aec0">
        This code is unique to you. Do not share it with others.
    </div>
</div>

<div class="action-row" style="position:relative;z-index:1">
    <a href="index.php" class="btn btn-navy" style="text-align:center">
        &#8592; Check-In Screen
    </a>
    <a href="qr_view.php?id=<?php echo $id; ?>" class="btn btn-teal"
       style="text-align:center">
        &#128247; View Full QR
    </a>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
// Generate QR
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
        '<div style="padding:20px;font-size:13px;color:#c53030">QR library failed. Check internet.</div>';
}

// Confetti celebration
(function() {
    var colours = ['#c9981a','#f6ad55','#48bb78','#4299e1','#9f7aea','#fc8181','#fff'];
    var cc = document.getElementById('cc');
    for (var i = 0; i < 100; i++) {
        (function() {
            var el = document.createElement('div');
            el.className = 'confetti-piece';
            el.style.left            = Math.random() * 100 + 'vw';
            el.style.background      = colours[Math.floor(Math.random() * colours.length)];
            el.style.width           = (Math.random() * 8 + 5) + 'px';
            el.style.height          = (Math.random() * 10 + 6) + 'px';
            el.style.borderRadius    = Math.random() > 0.5 ? '50%' : '2px';
            el.style.animationDuration = (Math.random() * 2 + 2) + 's';
            el.style.animationDelay  = (Math.random() * 1.5) + 's';
            cc.appendChild(el);
            setTimeout(function() { el.remove(); }, 4000);
        })();
    }
}());
</script>
</body>
</html>

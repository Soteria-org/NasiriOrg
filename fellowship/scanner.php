<?php
require_once 'config.php';

/* ── AJAX CHECK-IN ─────────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['token'])) {
    header('Content-Type: application/json; charset=utf-8');
    $raw   = trim($_POST['token']);
    $today = date('Y-m-d');
    $token = $raw;
    if (strpos($raw, '?') !== false || strpos($raw, '&') !== false) {
        preg_match('/[?&]t=([^&\s#]+)/', $raw, $m);
        if (!empty($m[1])) $token = urldecode($m[1]);
    }
    if ($token === '') {
        echo json_encode(array('status'=>'error','msg'=>'Empty token.')); exit;
    }
    $mSt = $pdo->prepare("SELECT MemberID,FullName,Status,AcademicDataVerified FROM members WHERE qr_token=?");
    $mSt->execute(array($token));
    $member = $mSt->fetch();
    if (!$member) {
        echo json_encode(array('status'=>'notfound',
            'msg'=>'QR code not recognised. Please register at the desk.'));
        exit;
    }
    $chk = $pdo->prepare(
        "SELECT AttendanceID FROM attendance WHERE MemberID=? AND SessionDate=?"
    );
    $chk->execute(array($member['MemberID'], $today));
    if ($chk->fetch()) {
        echo json_encode(array('status'=>'already','name'=>$member['FullName'])); exit;
    }
    try {
        $pdo->prepare(
            "INSERT INTO attendance (MemberID,SessionDate,AttendanceMode) VALUES(?,?,'in-person')"
        )->execute(array($member['MemberID'], $today));
        $upgraded = false;
        if ($member['Status'] === 'First Timer') {
            $cnt = $pdo->prepare("SELECT COUNT(*) AS c FROM attendance WHERE MemberID=?");
            $cnt->execute(array($member['MemberID']));
            if ((int)$cnt->fetch()['c'] >= 2) {
                $pdo->prepare("UPDATE members SET Status='Regular' WHERE MemberID=?")
                    ->execute(array($member['MemberID']));
                $upgraded = true; $member['Status'] = 'Regular';
            }
        }
        $sc = $pdo->prepare("SELECT COUNT(*) AS c FROM attendance WHERE MemberID=?");
        $sc->execute(array($member['MemberID']));
        echo json_encode(array(
            'status'=>'success','name'=>$member['FullName'],
            'memberStatus'=>$member['Status'],
            'sessions'=>(int)$sc->fetch()['c'],'upgraded'=>$upgraded,
            'memberId'=>$member['MemberID'],
            'needsVerification'=>needsAcademicVerification($member)
        ));
    } catch (PDOException $ex) {
        echo json_encode(array('status'=>'error','msg'=>'Check-in failed.'));
    }
    exit;
}

$today = date('Y-m-d');
$cnt   = $pdo->prepare("SELECT COUNT(*) AS c FROM attendance WHERE SessionDate=?");
$cnt->execute(array($today));
$todayCount = (int)$cnt->fetch()['c'];

$host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
$isLocalhost = ($host==='localhost' || $host==='127.0.0.1' || strpos($host,'localhost:')===0);
$isHTTPS     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0,user-scalable=no">
<title>QR Scanner — Manifest Fellowship</title>
<?php echo sharedCSS(); ?>
<style>
body{background:#0f172a;color:#fff;min-height:100vh}
.hdr{background:rgba(15,23,42,.97);color:#fff;padding:14px 18px;
position:sticky;top:0;z-index:400;
border-bottom:1px solid rgba(255,255,255,.08);
display:flex;justify-content:space-between;align-items:center}
.hdr-title{font-size:17px;font-weight:900}
.hdr-nav a{display:inline-block;color:rgba(255,255,255,.8);text-decoration:none;
font-size:12px;font-weight:700;padding:7px 11px;
background:rgba(255,255,255,.1);border-radius:8px;margin-left:8px}
.count-pill{background:rgba(201,152,26,.15);border:1px solid rgba(201,152,26,.3);
border-radius:20px;padding:6px 14px;font-size:13px;font-weight:800;color:#c9981a}

/* Camera viewport */
.camwrap{position:relative;width:100%;max-width:480px;margin:0 auto;
background:#000;overflow:hidden;aspect-ratio:1}
video{width:100%;height:100%;object-fit:cover;display:block;background:#000}
canvas{display:none}
.loader{position:absolute;inset:0;background:#0f172a;
display:flex;flex-direction:column;align-items:center;
justify-content:center;gap:14px;color:rgba(255,255,255,.6);font-size:13px}
.loader.off{display:none}
.spin{width:36px;height:36px;border:3px solid rgba(201,152,26,.2);
border-top-color:#c9981a;border-radius:50%;animation:sp .8s linear infinite}
@keyframes sp{to{transform:rotate(360deg)}}
/* Aim frame corners */
.aim{position:absolute;inset:0;pointer-events:none}
.aim-dark{position:absolute;inset:0;
background:radial-gradient(ellipse 62% 62% at 50% 50%,
transparent 60%,rgba(0,0,0,.55) 61%)}
.aimbox{position:absolute;top:50%;left:50%;
transform:translate(-50%,-50%);width:62%;height:62%}
.e1,.e2,.e3,.e4{position:absolute;width:26px;height:26px;
border-color:#c9981a;border-style:solid}
.e1{top:0;left:0;border-width:4px 0 0 4px;border-radius:3px 0 0 0}
.e2{top:0;right:0;border-width:4px 4px 0 0;border-radius:0 3px 0 0}
.e3{bottom:0;left:0;border-width:0 0 4px 4px;border-radius:0 0 0 3px}
.e4{bottom:0;right:0;border-width:0 4px 4px 0;border-radius:0 0 3px 0}
.scanline{position:absolute;left:0;right:0;height:2px;
background:linear-gradient(90deg,transparent,#c9981a,transparent);
animation:sl 2s linear infinite}
@keyframes sl{
0%{top:0;opacity:1}50%{top:100%;opacity:1}
51%{top:100%;opacity:0}52%{top:0;opacity:0}
53%{top:0;opacity:1}100%{top:100%;opacity:1}}

/* Status bar */
.statusbar{background:rgba(255,255,255,.05);border-bottom:1px solid rgba(255,255,255,.06);
padding:10px 16px;display:flex;align-items:center;gap:10px;
font-size:13px;color:rgba(255,255,255,.6);max-width:480px;margin:0 auto}
.dot{width:8px;height:8px;border-radius:50%;background:#48bb78;flex-shrink:0}
.dot.yellow{background:#c9981a} .dot.red{background:#c53030}

/* Camera selector */
.camsel{display:none;padding:8px 0 0;max-width:480px;margin:0 auto}
.camsel select{width:100%;padding:9px 12px;background:rgba(255,255,255,.07);
border:1px solid rgba(255,255,255,.14);border-radius:10px;
color:#fff;font-size:14px;outline:none;-webkit-appearance:none;font-family:inherit}

/* Mobile capture card */
.capcard{background:rgba(255,255,255,.05);border:1.5px solid rgba(255,255,255,.1);
border-radius:16px;padding:28px 22px;text-align:center;margin:14px}
.capcard h2{font-size:20px;font-weight:900;color:#fff;margin-bottom:8px}
.capcard p{font-size:14px;color:rgba(255,255,255,.6);line-height:1.7;margin-bottom:22px}
#fileInput{position:absolute;opacity:0;width:1px;height:1px;overflow:hidden}
.capbtn{width:100%;padding:18px;
background:linear-gradient(135deg,#c9981a,#f6ad55);
color:#1a202c;border:none;border-radius:14px;
font-size:17px;font-weight:800;cursor:pointer;
font-family:inherit;
box-shadow:0 4px 20px rgba(201,152,26,.4);
-webkit-tap-highlight-color:transparent}
.capbtn:active{opacity:.9}
.capproc{display:none;margin-top:16px;
background:rgba(201,152,26,.1);border:1px solid rgba(201,152,26,.3);
border-radius:10px;padding:14px;text-align:center;
font-size:13px;color:rgba(255,255,255,.7)}

/* Result overlay */
.overlay{position:fixed;inset:0;z-index:9999;
display:flex;flex-direction:column;align-items:center;justify-content:center;
padding:28px;text-align:center;
opacity:0;pointer-events:none;transition:opacity .2s}
.overlay.show{opacity:1;pointer-events:auto}
.overlay.ok{background:rgba(22,72,50,.97)}
.overlay.warn{background:rgba(92,61,15,.97)}
.overlay.bad{background:rgba(100,24,24,.97)}
.ocirc{width:96px;height:96px;border-radius:50%;
display:flex;align-items:center;justify-content:center;font-size:44px;
margin:0 auto 20px;
transform:scale(0);transition:transform .4s cubic-bezier(.34,1.56,.64,1)}
.overlay.show .ocirc{transform:scale(1)}
.overlay.ok   .ocirc{background:rgba(72,187,120,.25);border:3px solid #48bb78}
.overlay.warn .ocirc{background:rgba(246,173,85,.2);border:3px solid #f6ad55}
.overlay.bad  .ocirc{background:rgba(245,101,101,.2);border:3px solid #fc8181}
.oname{font-size:28px;font-weight:900;color:#fff;margin-bottom:8px;
opacity:0;transform:translateY(14px);transition:all .35s ease .15s}
.overlay.show .oname{opacity:1;transform:translateY(0)}
.omsg{font-size:16px;color:rgba(255,255,255,.8);margin-bottom:6px;white-space:pre-line;
opacity:0;transform:translateY(12px);transition:all .35s ease .22s}
.overlay.show .omsg{opacity:1;transform:translateY(0)}
.osess{font-size:13px;font-weight:700;color:#c9981a;
opacity:0;transform:translateY(10px);transition:all .35s ease .3s}
.overlay.show .osess{opacity:1;transform:translateY(0)}
.oupg{display:none;margin-top:14px;
background:linear-gradient(135deg,#c9981a,#f6ad55);
color:#1a202c;padding:8px 20px;border-radius:20px;font-size:14px;font-weight:800;
opacity:0;transform:translateY(10px);transition:all .35s ease .3s}
.overlay.show .oupg{opacity:1;transform:translateY(0)}
.ohint{position:absolute;bottom:30px;font-size:13px;color:rgba(255,255,255,.35);
opacity:0;transition:opacity .4s ease .5s}
.overlay.show .ohint{opacity:1}

/* Confetti */
.cfw{position:fixed;inset:0;pointer-events:none;overflow:hidden;z-index:10000}
.cp{position:absolute;top:-12px;border-radius:2px;animation:cpf linear forwards}
@keyframes cpf{0%{transform:translateY(0) rotate(0deg);opacity:1}
100%{transform:translateY(110vh) rotate(720deg);opacity:0}}

/* Manual entry */
.manwrap{padding:10px 14px 14px;max-width:480px;margin:0 auto}
.mantog{width:100%;padding:11px 14px;background:rgba(255,255,255,.06);
border:1px solid rgba(255,255,255,.12);border-radius:10px;
color:rgba(255,255,255,.6);font-size:13px;cursor:pointer;
font-family:inherit;font-weight:600;text-align:left;
-webkit-tap-highlight-color:transparent}
.manbox{display:none;background:rgba(255,255,255,.04);border-radius:12px;
padding:14px;border:1px solid rgba(255,255,255,.1);margin-top:8px}
.manbox.open{display:block}
.manbox p{font-size:12px;color:rgba(255,255,255,.4);margin-bottom:10px;line-height:1.6}
.manbox input{width:100%;padding:12px 14px;font-size:15px;
background:rgba(255,255,255,.09);border:1px solid rgba(255,255,255,.15);
border-radius:10px;color:#fff;outline:none;font-family:inherit;margin-bottom:10px}
.manbox input::placeholder{color:rgba(255,255,255,.35)}
.manbox button{width:100%;padding:13px;
background:linear-gradient(135deg,#c9981a,#f6ad55);
color:#1a202c;border:none;border-radius:10px;
font-size:15px;font-weight:800;cursor:pointer;font-family:inherit}

/* Recent */
.rechdr{font-size:10px;font-weight:800;text-transform:uppercase;
letter-spacing:.08em;color:rgba(255,255,255,.3);
padding:10px 14px 6px;max-width:480px;margin:0 auto}
.rrow{display:flex;align-items:center;gap:10px;padding:10px 14px;
border-bottom:1px solid rgba(255,255,255,.05);
max-width:480px;margin:0 auto}
.rrow:last-child{border-bottom:none}
.rav{width:32px;height:32px;border-radius:50%;display:flex;
align-items:center;justify-content:center;
font-weight:900;font-size:13px;flex-shrink:0;color:#fff}
.av-ft{background:linear-gradient(135deg,#c53030,#e53e3e)}
.av-al{background:linear-gradient(135deg,#6b46c1,#9f7aea)}
.av-re{background:linear-gradient(135deg,#276749,#48bb78)}
.rname{flex:1;font-size:13px;font-weight:700;color:#fff}
.rbadge{font-size:10px;padding:2px 7px;border-radius:12px;margin-left:4px;font-weight:700}
.badge-ft{background:#fed7d7;color:#c53030}
.badge-al{background:#e9d8fd;color:#6b46c1}
.badge-re{background:#c6f6d5;color:#276749}
.rtime{font-size:11px;color:rgba(255,255,255,.4)}
</style>
</head>
<body>

<div class="cfw" id="cfw"></div>
<div class="overlay" id="overlay" onclick="dismiss()">
    <div class="ocirc" id="ocirc"></div>
    <div class="oname"  id="oname"></div>
    <div class="omsg"   id="omsg"></div>
    <div class="osess"  id="osess"></div>
    <div class="oupg"   id="oupg">&#11088; Upgraded to Regular!</div>
    <div class="ohint">Tap anywhere to scan next person</div>
</div>

<header class="hdr">
    <div class="hdr-title">&#128247; QR Scanner</div>
    <div style="display:flex;align-items:center;gap:8px">
        <div class="count-pill">&#128197; <span id="countNum"><?php echo $todayCount; ?></span> today</div>
        <nav class="hdr-nav" style="margin:0"><a href="index.php">&#8592; Back</a></nav>
    </div>
</header>

<!-- desktop: live video, mobile: file capture — JS decides which to show -->
<div id="desktopSection" style="display:none">
    <div class="camwrap" id="camwrap">
        <video id="video" autoplay playsinline muted></video>
        <canvas id="canvas"></canvas>
        <div class="loader" id="loader"><div class="spin"></div><span>Starting camera&hellip;</span></div>
        <div class="aim">
            <div class="aim-dark"></div>
            <div class="aimbox">
                <div class="e1"></div><div class="e2"></div>
                <div class="e3"></div><div class="e4"></div>
                <div class="scanline"></div>
            </div>
        </div>
    </div>
    <div class="camsel" id="camselWrap">
        <select id="camSel" onchange="switchCam()"></select>
    </div>
</div>

<div id="mobileSection" style="display:none">
    <div class="capcard">
        <div style="font-size:52px;margin-bottom:14px">&#128247;</div>
        <h2>Scan QR Code</h2>
        <p>Tap the button. Point your camera at the member&rsquo;s QR code. Take a photo. Done.</p>
        <input type="file" id="fileInput" accept="image/*" capture="environment">
        <button class="capbtn" onclick="document.getElementById('fileInput').click()">
            &#128247;&nbsp; Open Camera &amp; Scan
        </button>
        <div class="capproc" id="capproc"><div class="spin" style="margin:0 auto 8px"></div>Decoding&hellip;</div>
    </div>
</div>

<!-- Status bar — shows below whichever mode is active -->
<div class="statusbar" id="statusbar">
    <div class="dot" id="statusdot"></div>
    <span id="statustxt">Initialising&hellip;</span>
</div>

<div class="camsel" style="display:none"></div>

<div class="manwrap">
    <button class="mantog" onclick="toggleManual()">&#9997;&#65039;&nbsp; Enter token manually</button>
    <div class="manbox" id="manbox">
        <p>Paste the member QR link or just the token after <code style="color:rgba(255,255,255,.7);background:rgba(255,255,255,.1);padding:1px 5px;border-radius:4px">?t=</code></p>
        <input type="text" id="manInput" placeholder="Paste here&hellip;"
               autocomplete="off" autocorrect="off" autocapitalize="off">
        <button onclick="doManual()">&#10003;&nbsp; Check In</button>
    </div>
</div>

<div id="rechdr" class="rechdr" style="display:none">Recent scans</div>
<div id="reclist"></div>

<!-- jsQR from CDN — used if BarcodeDetector is absent -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/jsqr/1.4.0/jsQR.min.js"
        onload="window._jsqrOK=true" onerror="window._jsqrOK=false"></script>

<script>
// ================================================================
// ENTRY POINT — async so we can await BarcodeDetector init
// ================================================================
(async function() {

    var detector = null;   // BarcodeDetector instance
    var useJsqr  = false;  // fallback to jsQR canvas decoding
    var stream   = null;
    var scanInterval = null;
    var cooldown = false;
    var lastToken= '';
    var camDevices = [];

    /* ── STATUS UI ─────────────────────────────────────────────── */
    function setStatus(msg, color) {
        var dot = document.getElementById('statusdot');
        var txt = document.getElementById('statustxt');
        if (txt) txt.innerHTML = msg;
        if (dot) {
            dot.className = 'dot';
            if (color) dot.className += ' ' + color;
        }
    }

    /* ── STEP 1: Initialise decoder ──────────────────────────────
       Wait until BarcodeDetector is ready (or confirm unavailable)
       before touching the camera at all.                          */
    setStatus('Checking scanner support&hellip;', 'yellow');

    if ('BarcodeDetector' in window) {
        try {
            var formats = await BarcodeDetector.getSupportedFormats();
            if (formats.indexOf('qr_code') >= 0) {
                detector = new BarcodeDetector({ formats: ['qr_code'] });
                setStatus('&#128994; Native QR scanner ready', '');
            } else {
                setStatus('BarcodeDetector present but QR not in supported formats', 'yellow');
            }
        } catch(e) {
            setStatus('BarcodeDetector init failed: ' + e.message, 'yellow');
        }
    }

    if (!detector) {
        // Wait briefly for jsQR CDN to finish loading
        await new Promise(function(resolve) { setTimeout(resolve, 800); });
        if (window._jsqrOK && typeof jsQR === 'function') {
            useJsqr = true;
            setStatus('&#128994; jsQR scanner ready', '');
        } else {
            setStatus('&#128308; No scanner available — use manual entry below', 'red');
        }
    }

    /* ── STEP 2: Choose mode ─────────────────────────────────────
       Secure context = localhost or HTTPS → continuous video scan
       Insecure (HTTP + IP) → file capture                        */
    var secure = (typeof window.isSecureContext !== 'undefined')
        ? window.isSecureContext
        : (location.hostname === 'localhost' || location.hostname === '127.0.0.1'
           || location.protocol === 'https:');

    var hasGetUserMedia = !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia);

    if (secure && hasGetUserMedia) {
        document.getElementById('desktopSection').style.display = 'block';
        await startDesktop();
    } else {
        document.getElementById('mobileSection').style.display = 'block';
        startMobile();
    }

    /* ════════════════════════════════════════════════════════════
       DESKTOP — continuous video scan
       ════════════════════════════════════════════════════════════ */
    async function startDesktop() {
        var video  = document.getElementById('video');
        var canvas = document.getElementById('canvas');
        var ctx    = canvas.getContext('2d');
        var loader = document.getElementById('loader');

        setStatus('Opening camera&hellip;', 'yellow');

        try {
            stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: 'environment' } }
            });
        } catch(e) {
            if (e.name === 'NotAllowedError') {
                setStatus('&#128308; Camera permission denied — click the camera icon in Chrome address bar → Allow → refresh', 'red');
            } else if (e.name === 'NotFoundError') {
                setStatus('&#128308; No camera found. Use manual entry.', 'red');
            } else {
                setStatus('&#128308; Camera error: ' + e.name + ' — use manual entry', 'red');
            }
            return;
        }

        // Show camera section, force reflow, then attach
        var camwrap = document.getElementById('camwrap');
        camwrap.style.display = 'block';
        void camwrap.getBoundingClientRect();  // force layout paint

        video.srcObject = stream;

        // Wait for video to be actually playing before starting scan
        await new Promise(function(resolve, reject) {
            video.onloadedmetadata = function() {
                video.play().then(resolve).catch(function() {
                    video.muted = true;
                    video.play().then(resolve).catch(reject);
                });
            };
            setTimeout(resolve, 5000); // safety timeout
        });

        // Hide loader
        if (loader) loader.className = 'loader off';

        // Populate camera switcher
        try {
            var list = await navigator.mediaDevices.enumerateDevices();
            camDevices = list.filter(function(d) { return d.kind === 'videoinput'; });
            if (camDevices.length > 1) {
                var sel  = document.getElementById('camSel');
                var wrap = document.getElementById('camselWrap');
                var activeId = stream.getVideoTracks()[0].getSettings().deviceId;
                camDevices.forEach(function(d, i) {
                    var opt = document.createElement('option');
                    opt.value = i;
                    opt.textContent = d.label || ('Camera ' + (i+1));
                    if (d.deviceId === activeId) opt.selected = true;
                    sel.appendChild(opt);
                });
                wrap.style.display = 'block';
            }
        } catch(e) {}

        if (!detector && !useJsqr) {
            setStatus('&#128308; Camera live but no QR decoder available. Use manual entry.', 'red');
            return;
        }

        var method = detector ? 'BarcodeDetector' : 'jsQR';
        setStatus('&#128994; Scanning with ' + method + ' — point camera at QR code', '');

        // ── SCAN LOOP via setInterval (reliable, not rAF) ──────
        scanInterval = setInterval(async function() {
            if (cooldown) return;
            if (video.readyState < 2) return;
            var w = video.videoWidth, h = video.videoHeight;
            if (w === 0 || h === 0) return;

            var raw = null;

            if (detector) {
                try {
                    var codes = await detector.detect(video);
                    if (codes.length > 0) raw = codes[0].rawValue;
                } catch(e) {}
            } else {
                // jsQR via canvas
                canvas.width  = w;
                canvas.height = h;
                ctx.drawImage(video, 0, 0, w, h);
                try {
                    var imgData = ctx.getImageData(0, 0, w, h);
                    var result  = jsQR(imgData.data, imgData.width, imgData.height,
                        { inversionAttempts: 'attemptBoth' });
                    if (result) raw = result.data;
                } catch(e) {}
            }

            if (raw) {
                var token = extractToken(raw);
                if (token && token !== lastToken) {
                    lastToken = token;
                    processToken(token);
                }
            }
        }, 200); // run every 200ms
    }

    window.switchCam = async function() {
        var idx = parseInt(document.getElementById('camSel').value, 10);
        if (scanInterval) { clearInterval(scanInterval); scanInterval = null; }
        if (stream) { stream.getTracks().forEach(function(t){t.stop();}); stream=null; }
        if (camDevices[idx]) {
            try {
                stream = await navigator.mediaDevices.getUserMedia({
                    video: { deviceId: { exact: camDevices[idx].deviceId } }
                });
                var video = document.getElementById('video');
                video.srcObject = stream;
                await video.play();
                await startDesktop();
            } catch(e) {}
        }
    };

    /* ════════════════════════════════════════════════════════════
       MOBILE — file capture scan
       ════════════════════════════════════════════════════════════ */
    function startMobile() {
        var inp   = document.getElementById('fileInput');
        var proc  = document.getElementById('capproc');
        var canvas = document.getElementById('canvas');
        var ctx    = canvas.getContext('2d');

        if (!detector && !useJsqr) {
            setStatus('&#128308; No QR decoder available. Use manual entry below.', 'red');
        } else {
            var method = detector ? 'BarcodeDetector' : 'jsQR';
            setStatus('&#128994; ' + method + ' ready — tap the button to scan', '');
        }

        inp.addEventListener('change', async function() {
            var file = inp.files[0];
            inp.value = ''; // reset so same photo can retrigger
            if (!file) return;

            proc.style.display = 'block';

            try {
                // Draw image to canvas
                var url = URL.createObjectURL(file);
                var img = await new Promise(function(resolve, reject) {
                    var i = new Image();
                    i.onload  = function() { resolve(i); };
                    i.onerror = reject;
                    i.src = url;
                });

                canvas.width  = img.naturalWidth  || img.width;
                canvas.height = img.naturalHeight || img.height;
                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                URL.revokeObjectURL(url);

                var raw = null;

                if (detector) {
                    // Try detecting from the img element directly
                    try {
                        var codes = await detector.detect(img);
                        if (codes.length > 0) raw = codes[0].rawValue;
                    } catch(e) {}

                    // If img element failed, try canvas
                    if (!raw) {
                        try {
                            var codes2 = await detector.detect(canvas);
                            if (codes2.length > 0) raw = codes2[0].rawValue;
                        } catch(e) {}
                    }
                }

                if (!raw && useJsqr) {
                    try {
                        var id = ctx.getImageData(0, 0, canvas.width, canvas.height);
                        var r  = jsQR(id.data, id.width, id.height,
                            { inversionAttempts: 'attemptBoth' });
                        if (r) raw = r.data;
                    } catch(e) {}
                }

                proc.style.display = 'none';

                if (raw) {
                    var token = extractToken(raw);
                    if (token) {
                        processToken(token);
                    } else {
                        showOverlay('bad','&#10005;','Not a Fellowship QR',
                            'That QR code is not from this system.\nAsk the member to show their check-in QR code.',0,false);
                    }
                } else {
                    showOverlay('bad','&#10005;','No QR Found',
                        'Could not read a QR code from the photo.\nMake sure the QR fills the frame and try again in good lighting.',0,false);
                }
            } catch(err) {
                proc.style.display = 'none';
                showOverlay('bad','&#10005;','Error',
                    'Failed to process image: ' + err.message,0,false);
            }
        });
    }

    /* ════════════════════════════════════════════════════════════
       SHARED — TOKEN EXTRACTION + CHECK-IN
       ════════════════════════════════════════════════════════════ */
    function extractToken(raw) {
        if (!raw) return null;
        var m = raw.match(/[?&]t=([^&\s#]+)/);
        if (m) return decodeURIComponent(m[1]);
        if (/^[a-f0-9]{32,64}$/i.test(raw.trim())) return raw.trim();
        return null;
    }

    function processToken(token) {
        cooldown = true;
        setStatus('&#9889; Checking in&hellip;', 'yellow');

        fetch('scanner.php', {
            method : 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body   : 'token=' + encodeURIComponent(token)
        })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (d.status === 'success') {
                showOverlay('ok','&#10003;', d.name,
                    'Checked in!', d.sessions, d.upgraded);
                addRecent(d.name, d.memberStatus, d.upgraded);
                bumpCount(); vibrate(200); confetti();
                resetAfter(3200);
                if (d.needsVerification) {
                    setTimeout(function () { openAcademicVerify(d.memberId); }, 3400);
                }
            } else if (d.status === 'already') {
                showOverlay('warn','&#9888;', d.name||'Already In',
                    'Already checked in today.', 0, false);
                vibrate(100); resetAfter(2500);
            } else if (d.status === 'notfound') {
                showOverlay('bad','&#10067;', 'Not Registered',
                    'QR code not recognised.\nAsk them to register at the desk.',0,false);
                vibrate(50); resetAfter(3000);
            } else {
                showOverlay('bad','&#10005;','Error', d.msg||'Something went wrong.',0,false);
                resetAfter(2500);
            }
        })
        .catch(function() {
            showOverlay('bad','&#10005;','Network Error',
                'Cannot reach server. Check XAMPP is running.',0,false);
            resetAfter(3000);
        });
    }

    function resetAfter(ms) {
        setTimeout(function() {
            cooldown = false; lastToken = '';
            var method = detector ? 'BarcodeDetector' : (useJsqr ? 'jsQR' : 'none');
            setStatus('&#128994; ' + (method !== 'none' ? method + ' — point camera at QR code' : 'Use manual entry below'), '');
        }, ms);
    }

    /* ── UI HELPERS ──────────────────────────────────────────── */
    function showOverlay(type, icon, name, msg, sessions, upgraded) {
        var ov = document.getElementById('overlay');
        ov.className = 'overlay'; void ov.offsetWidth; // force reset
        document.getElementById('ocirc').innerHTML  = icon;
        document.getElementById('oname').textContent = name;
        document.getElementById('omsg').textContent  = msg;
        document.getElementById('osess').textContent =
            sessions > 0 ? 'Session ' + sessions + ' \u2014 ' + timeNow() : '';
        document.getElementById('oupg').style.display = upgraded ? 'inline-block' : 'none';
        ov.className = 'overlay ' + type + ' show';
        clearTimeout(window._ovT);
        window._ovT = setTimeout(dismiss, sessions > 0 ? 3200 : 2500);
    }

    window.dismiss = function() {
        document.getElementById('overlay').className = 'overlay';
        document.getElementById('cfw').innerHTML = '';
    };

    function addRecent(name, status, upgraded) {
        document.getElementById('rechdr').style.display = 'block';
        var ds    = upgraded ? 'Regular' : status;
        var avCls = ds==='First Timer'?'av-ft':(ds==='Alumni'?'av-al':'av-re');
        var bCls  = ds==='First Timer'?'badge-ft':(ds==='Alumni'?'badge-al':'badge-re');
        var row   = document.createElement('div');
        row.className = 'rrow';
        row.innerHTML = '<div class="rav '+avCls+'">'+x(name.charAt(0).toUpperCase())+'</div>'
            +'<div class="rname">'+x(name)+'<span class="rbadge '+bCls+'">'+x(ds)+'</span>'
            +(upgraded?'<span class="rbadge badge-re" style="background:linear-gradient(135deg,#c9981a,#f6ad55);color:#1a202c">&#8593;</span>':'')
            +'</div><div class="rtime">'+timeNow()+'</div>';
        var list = document.getElementById('reclist');
        if (list.firstChild) list.insertBefore(row, list.firstChild);
        else list.appendChild(row);
        while (list.children.length > 8) list.removeChild(list.lastChild);
    }

    function bumpCount() {
        var el = document.getElementById('countNum');
        if (el) el.textContent = (parseInt(el.textContent,10)||0)+1;
    }
    function vibrate(ms) { if (navigator.vibrate) navigator.vibrate(ms); }
    function timeNow() {
        return new Date().toLocaleTimeString([],{hour:'2-digit',minute:'2-digit'});
    }
    function confetti() {
        var w = document.getElementById('cfw'); w.innerHTML='';
        var c = ['#c9981a','#f6ad55','#48bb78','#4299e1','#9f7aea','#fc8181'];
        for (var i=0;i<60;i++) {(function(){
            var e=document.createElement('div'); e.className='cp';
            e.style.left=Math.random()*100+'vw';
            e.style.background=c[Math.floor(Math.random()*c.length)];
            e.style.width=(Math.random()*8+5)+'px';
            e.style.height=(Math.random()*10+5)+'px';
            e.style.borderRadius=Math.random()>.5?'50%':'2px';
            e.style.animationDuration=(Math.random()*1.5+1.5)+'s';
            e.style.animationDelay=(Math.random()*.6)+'s';
            w.appendChild(e);
            setTimeout(function(){if(e.parentNode)e.parentNode.removeChild(e);},3000);
        })();}
    }
    function x(s) {
        return s?String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'):'';
    }

})(); // end async IIFE

/* ── MANUAL ENTRY (outside async IIFE so onclick can reach it) ── */
window.toggleManual = function() {
    var b = document.getElementById('manbox');
    b.className = b.className.indexOf('open')>=0 ? 'manbox' : 'manbox open';
};
window.doManual = function() {
    var raw = document.getElementById('manInput').value.trim();
    var m   = raw.match(/[?&]t=([^&\s#]+)/);
    var token = m ? decodeURIComponent(m[1])
                  : (/^[a-f0-9]{32,64}$/i.test(raw) ? raw : null);
    if (!token) { alert('Please paste the full QR link or token first.'); return; }
    document.getElementById('manInput').value = '';
    // Trigger via fetch directly
    fetch('scanner.php', {
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body:'token='+encodeURIComponent(token)
    }).then(function(r){return r.json();}).then(function(d){
        // Reuse overlay — fire custom event
        var ev = new CustomEvent('scanResult', {detail:d});
        document.dispatchEvent(ev);
    }).catch(function(){
        alert('Network error. Check XAMPP is running.');
    });
};

// Listen for manual entry results
document.addEventListener('scanResult', function(e) {
    var d = e.detail;
    var ov = document.getElementById('overlay');
    var type, icon, name, msg, sessions, upgraded;
    if (d.status === 'success') {
        type='ok'; icon='&#10003;'; name=d.name; msg='Checked in!';
        sessions=d.sessions; upgraded=d.upgraded;
        var el=document.getElementById('countNum');
        if(el)el.textContent=(parseInt(el.textContent,10)||0)+1;
        if(navigator.vibrate)navigator.vibrate(200);
        // confetti via cfw
        var w=document.getElementById('cfw'); w.innerHTML='';
        var c=['#c9981a','#f6ad55','#48bb78','#4299e1','#9f7aea','#fc8181'];
        for(var i=0;i<60;i++){(function(){
            var el2=document.createElement('div');el2.className='cp';
            el2.style.left=Math.random()*100+'vw';
            el2.style.background=c[Math.floor(Math.random()*c.length)];
            el2.style.width=(Math.random()*8+5)+'px';
            el2.style.height=(Math.random()*10+5)+'px';
            el2.style.borderRadius=Math.random()>.5?'50%':'2px';
            el2.style.animationDuration=(Math.random()*1.5+1.5)+'s';
            el2.style.animationDelay=(Math.random()*.6)+'s';
            w.appendChild(el2);
            setTimeout(function(){if(el2.parentNode)el2.parentNode.removeChild(el2);},3000);
        })();}
    } else if (d.status === 'already') {
        type='warn'; icon='&#9888;'; name=d.name||'Already In';
        msg='Already checked in today.'; sessions=0; upgraded=false;
    } else if (d.status === 'notfound') {
        type='bad'; icon='&#10067;'; name='Not Registered';
        msg='QR code not recognised.\nAsk them to register at the desk.';
        sessions=0; upgraded=false;
    } else {
        type='bad'; icon='&#10005;'; name='Error';
        msg=d.msg||'Something went wrong.'; sessions=0; upgraded=false;
    }
    ov.className='overlay'; void ov.offsetWidth;
    document.getElementById('ocirc').innerHTML=icon;
    document.getElementById('oname').textContent=name;
    document.getElementById('omsg').textContent=msg;
    document.getElementById('osess').textContent=
        sessions>0?'Session '+sessions+' \u2014 '+new Date().toLocaleTimeString([],{hour:'2-digit',minute:'2-digit'}):'';
    document.getElementById('oupg').style.display=upgraded?'inline-block':'none';
    ov.className='overlay '+type+' show';
    clearTimeout(window._ovT2);
    window._ovT2=setTimeout(function(){
        document.getElementById('overlay').className='overlay';
        document.getElementById('cfw').innerHTML='';
    }, sessions>0?3200:2500);
    if (d.status === 'success' && d.needsVerification) {
        setTimeout(function () { openAcademicVerify(d.memberId); }, 3400);
    }
});
</script>
<?php echo academicVerifyModalHTML($pdo); ?>

</body>
</html>

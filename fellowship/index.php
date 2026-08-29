<?php
require_once 'config.php';
$today   = date('Y-m-d');
$session = getTodaySession($pdo);

$cntStmt = $pdo->prepare(
    "SELECT COUNT(*) AS total,
            SUM(CASE WHEN m.Status='First Timer' THEN 1 ELSE 0 END) AS ft,
            SUM(CASE WHEN m.Status='Alumni'      THEN 1 ELSE 0 END) AS al,
            SUM(CASE WHEN a.AttendanceMode='online' THEN 1 ELSE 0 END) AS online_cnt
     FROM attendance a JOIN members m ON a.MemberID=m.MemberID
     WHERE a.SessionDate=?"
);
$cntStmt->execute(array($today));
$counts = $cntStmt->fetch();

$flash   = '';
$flashOK = true;
if (isset($_GET['ok']))  { $flash = e($_GET['ok']);  $flashOK = true;  }
if (isset($_GET['err'])) { $flash = e($_GET['err']); $flashOK = false; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0,user-scalable=no">
<title>Manifest Fellowship</title>
<?php echo sharedCSS(); ?>
<style>
.hdr{background:linear-gradient(135deg,#1a365d 0%,#2a4a7f 100%);color:#fff;
padding:16px 18px;position:sticky;top:0;z-index:200;
box-shadow:0 4px 16px rgba(0,0,0,.25)}
.hdr-inner{display:flex;justify-content:space-between;align-items:center}
.hdr-brand{font-size:19px;font-weight:900;letter-spacing:-.3px}
.hdr-date{font-size:11px;opacity:.7;margin-top:2px}
.hdr-nav a{display:inline-block;color:rgba(255,255,255,.9);text-decoration:none;
font-size:11px;font-weight:700;padding:6px 10px;
background:rgba(255,255,255,.15);border-radius:8px;margin-left:6px}
.cbar{display:flex;background:#fff;border-bottom:1px solid #e2e8f0;
box-shadow:0 2px 8px rgba(0,0,0,.06)}
.ci{flex:1;text-align:center;padding:14px 6px;border-right:1px solid #f0f4f8}
.ci:last-child{border-right:none}
.cn{font-size:32px;font-weight:900;line-height:1;color:#1a365d}
.cn.red{color:#c53030}.cn.purple{color:#6b46c1}.cn.blue{color:#2c5282}
.cl{font-size:9px;font-weight:800;text-transform:uppercase;
letter-spacing:.08em;color:#a0aec0;margin-top:4px}
.sess-banner{padding:10px 16px;font-size:13px;font-weight:700;
display:flex;align-items:center;justify-content:space-between;gap:8px}
.sess-banner.open{background:#c6f6d5;color:#22543d;border-bottom:1px solid #9ae6b4}
.sess-banner.closed{background:#fffbeb;color:#744210;border-bottom:1px solid #f6e05e}
.sess-banner.none{background:#fed7d7;color:#742a2a;border-bottom:1px solid #feb2b2}
.sess-banner a{color:inherit;font-weight:800;text-decoration:underline}
/* QR button */
.qr-btn{display:flex;align-items:center;gap:14px;
background:linear-gradient(135deg,#1a365d,#2a4a7f);
border-radius:16px;padding:17px 20px;margin-bottom:14px;
text-decoration:none;box-shadow:0 4px 14px rgba(26,54,93,.3);
-webkit-tap-highlight-color:transparent}
.qr-btn:active{opacity:.9;transform:scale(.98)}
.qr-btn-icon{font-size:30px;flex-shrink:0}
.qr-btn-body{flex:1}
.qr-btn-title{font-size:17px;font-weight:900;color:#fff;margin-bottom:2px}
.qr-btn-sub{font-size:12px;color:rgba(255,255,255,.7)}
.qr-btn-arr{font-size:26px;color:rgba(255,255,255,.4);flex-shrink:0}
.or-divider{display:flex;align-items:center;gap:10px;margin-bottom:14px}
.or-line{flex:1;height:1px;background:#e2e8f0}
.or-text{font-size:11px;font-weight:700;color:#a0aec0;
text-transform:uppercase;letter-spacing:.06em;white-space:nowrap}
/* Search */
.si-wrap{position:relative}
.si-icon{position:absolute;left:14px;top:50%;transform:translateY(-50%);
font-size:17px;pointer-events:none}
.si{width:100%;padding:14px 14px 14px 44px;font-size:17px;
border:2px solid #e2e8f0;border-radius:12px;outline:none;
background:#f7fafc;-webkit-appearance:none;transition:border-color .2s}
.si:focus{border-color:#c9981a;background:#fff;
box-shadow:0 0 0 3px rgba(201,152,26,.12)}
.spinner{text-align:center;padding:16px;color:#a0aec0;font-size:13px;display:none}
.no-res{text-align:center;padding:20px;color:#718096}
.no-res strong{display:block;font-size:15px;color:#4a5568;margin-bottom:4px}
.rc{display:flex;align-items:center;gap:12px;padding:14px;
border:1.5px solid #e8edf3;border-radius:12px;margin-bottom:8px;
cursor:pointer;background:#f8fafc;transition:all .15s;
-webkit-tap-highlight-color:transparent;-webkit-user-select:none;user-select:none}
.rc:active{background:#fffbeb;border-color:#f6e05e;transform:scale(.99)}
.rc.already{border-color:#f6e05e;background:#fffff0}
.rc-body{flex:1;min-width:0}
.rc-name{font-weight:700;font-size:15px;white-space:nowrap;
overflow:hidden;text-overflow:ellipsis}
.rc-sub{font-size:12px;color:#718096;margin-top:2px}
.rc-warn{font-size:11px;color:#b7791f;font-weight:700;margin-top:3px}
.rc-right{display:flex;flex-direction:column;align-items:flex-end;
gap:4px;flex-shrink:0}
.form-wrap{display:none}
.form-wrap.open{display:block}
.form-card{background:#fff;border-radius:16px;padding:22px 20px;
box-shadow:0 2px 10px rgba(0,0,0,.07);border:2px solid #feebc8}
.form-head{font-size:18px;font-weight:900;color:#1a365d;
margin-bottom:18px;padding-bottom:14px;border-bottom:2px solid #edf2f7}
.consent-row{display:flex;align-items:flex-start;gap:12px;padding:14px;
background:#f0fff4;border:2px solid #9ae6b4;border-radius:12px;cursor:pointer}
.consent-row input[type=checkbox]{width:22px;height:22px;flex-shrink:0;
accent-color:#276749;margin-top:1px}
.consent-txt{font-size:13px;color:#2d3748;line-height:1.55}

/* ── CELEBRATION OVERLAY ── */
.cel-overlay{position:fixed;inset:0;background:rgba(15,23,42,.96);
z-index:9999;display:flex;flex-direction:column;
align-items:center;justify-content:center;
text-align:center;padding:30px;
opacity:0;pointer-events:none;transition:opacity .3s}
.cel-overlay.show{opacity:1;pointer-events:auto}
.cel-circle{width:100px;height:100px;border-radius:50%;
background:linear-gradient(135deg,#c9981a,#f6ad55);
display:flex;align-items:center;justify-content:center;
font-size:44px;margin:0 auto 20px;
transform:scale(0);transition:transform .5s cubic-bezier(.34,1.56,.64,1)}
.cel-overlay.show .cel-circle{transform:scale(1)}
.cel-name{font-size:30px;font-weight:900;color:#fff;
margin-bottom:8px;
transform:translateY(20px);opacity:0;
transition:all .4s ease .2s}
.cel-overlay.show .cel-name{transform:translateY(0);opacity:1}
.cel-sub{font-size:16px;color:rgba(255,255,255,.8);margin-bottom:6px;
transform:translateY(20px);opacity:0;transition:all .4s ease .3s}
.cel-overlay.show .cel-sub{transform:translateY(0);opacity:1}
.cel-sessions{font-size:13px;color:#c9981a;font-weight:700;
margin-bottom:24px;
transform:translateY(20px);opacity:0;transition:all .4s ease .4s}
.cel-overlay.show .cel-sessions{transform:translateY(0);opacity:1}
.cel-upgrade{background:linear-gradient(135deg,#c9981a,#f6ad55);
color:#1a202c;padding:10px 20px;border-radius:20px;
font-size:14px;font-weight:800;margin-bottom:16px;
transform:translateY(20px);opacity:0;transition:all .4s ease .35s}
.cel-overlay.show .cel-upgrade{transform:translateY(0);opacity:1}
.cel-hint{font-size:13px;color:rgba(255,255,255,.4);
transform:translateY(10px);opacity:0;transition:all .4s ease .6s}
.cel-overlay.show .cel-hint{transform:translateY(0);opacity:1}
/* Confetti */
.confetti-wrap{position:fixed;inset:0;pointer-events:none;
overflow:hidden;z-index:10000}
.cp{position:absolute;top:-12px;border-radius:2px;
animation:fall linear forwards}
@keyframes fall{0%{transform:translateY(0) rotate(0deg);opacity:1}
100%{transform:translateY(110vh) rotate(720deg);opacity:0}}
</style>
</head>
<body>

<!-- CELEBRATION OVERLAY (no redirect — fires in place) -->
<div class="confetti-wrap" id="confettiWrap"></div>
<div class="cel-overlay" id="celOverlay" onclick="dismissCel()">
    <div class="cel-circle" id="celCircle">&#10003;</div>
    <div class="cel-name"  id="celName"></div>
    <div class="cel-sub"   id="celSub"></div>
    <div class="cel-upgrade" id="celUpgrade" style="display:none">
        &#11088; Upgraded to Regular!
    </div>
    <div class="cel-sessions" id="celSessions"></div>
    <div class="cel-hint">Tap anywhere to continue</div>
</div>

<header class="hdr">
    <div class="hdr-inner">
        <div>
            <div class="hdr-brand">&#10022; Manifest Fellowship</div>
            <div class="hdr-date"><?php echo date('l, F j Y'); ?></div>
        </div>
        <nav class="hdr-nav">
            <a href="attendance.php">&#128203;</a>
            <a href="souls.php">&#128591;</a>
            <a href="admin.php">&#128274;</a>
        </nav>
    </div>
</header>

<!-- Session banner -->
<?php if (!$session) { ?>
<div class="sess-banner none">
    <span>&#9888; No session open today.</span>
    <a href="admin.php">Open Session &#8250;</a>
</div>
<?php } elseif ($session['IsOpen']) { ?>
<div class="sess-banner open">
    <span>&#9679; Session open &mdash;
        <?php echo $session['Title'] ? e($session['Title']) : 'Monday Fellowship'; ?>
    </span>
</div>
<?php } else { ?>
<div class="sess-banner closed">
    <span>&#9744; Session closed &mdash; check-ins still record</span>
</div>
<?php } ?>

<!-- Counters -->
<div class="cbar">
    <div class="ci"><div class="cn" id="cntTotal"><?php echo (int)$counts['total']; ?></div><div class="cl">Today</div></div>
    <div class="ci"><div class="cn red" id="cntFT"><?php echo (int)$counts['ft']; ?></div><div class="cl">First Timers</div></div>
    <div class="ci"><div class="cn purple" id="cntAL"><?php echo (int)$counts['al']; ?></div><div class="cl">Alumni</div></div>
    <div class="ci"><div class="cn blue" id="cntON"><?php echo (int)$counts['online_cnt']; ?></div><div class="cl">Online</div></div>
</div>

<div class="wrap">

    <?php if ($flash !== '') { ?>
    <div class="flash <?php echo $flashOK ? 'ok' : 'err'; ?>">
        <span><?php echo $flashOK ? '&#10003;' : '&#9888;'; ?></span>
        <span><?php echo $flash; ?></span>
    </div>
    <?php } ?>

    <!-- QR Scanner shortcut -->
    <a href="scanner.php" class="qr-btn">
        <span class="qr-btn-icon">&#128247;</span>
        <div class="qr-btn-body">
            <div class="qr-btn-title">Scan QR Code</div>
            <div class="qr-btn-sub">Fastest check-in &mdash; uses device camera</div>
        </div>
        <span class="qr-btn-arr">&#8250;</span>
    </a>

    <div class="or-divider">
        <div class="or-line"></div>
        <span class="or-text">or search manually</span>
        <div class="or-line"></div>
    </div>

    <!-- Search -->
    <div class="card">
        <div class="card-title">&#128269; Search by Name or Phone</div>
        <div class="si-wrap">
            <span class="si-icon">&#128269;</span>
            <input type="search" id="searchBox" class="si"
                   placeholder="Start typing a name or number..."
                   autocomplete="off" autocorrect="off"
                   autocapitalize="off" spellcheck="false">
        </div>
        <div class="spinner" id="spinner">Searching&hellip;</div>
        <div id="results"></div>
        <button class="btn btn-navy btn-block" id="newBtn"
                style="display:none;margin-top:12px" onclick="openForm()">
            + Register New Member
        </button>
    </div>

    <!-- Registration Form -->
    <div class="form-wrap" id="formWrap">
        <div class="form-card">
            <div class="form-head">&#128100; New Member Registration</div>
            <form method="POST" action="register.php" id="regForm">
                <div class="fg">
                    <label>Full Name *</label>
                    <input type="text" name="fullname" id="f_name" required
                           placeholder="e.g. Kwame Asante"
                           autocomplete="off" autocorrect="off">
                </div>
                <div class="fg">
                    <label>Phone Number *</label>
                    <input type="tel" name="contact" id="f_contact" required
                           placeholder="e.g. 0241234567" autocomplete="off">
                </div>
                <div class="fg">
                    <label>Campus</label>
                    <?php echo renderCampusField($pdo, 'reg', ''); ?>
                </div>
                <div class="fg">
                    <label>Residence / Hall</label>
                    <input type="text" name="residence"
                           placeholder="e.g. Commonwealth Hall, Off-Campus"
                           autocomplete="off">
                </div>
                <div class="fg">
                    <label>Course / Programme</label>
                    <input type="text" name="course"
                           placeholder="e.g. Computer Science, Nursing"
                           autocomplete="off" autocorrect="off">
                </div>
                <div class="fg-row">
                    <div class="fg">
                        <label>Academic Year</label>
                        <select name="academic_year">
                            <option value="">-- Select --</option>
                            <option>1st Year</option><option>2nd Year</option>
                            <option>3rd Year</option><option>4th Year</option>
                            <option>Postgrad</option><option>Graduated</option>
                            <option>N/A</option>
                        </select>
                    </div>
                    <div class="fg">
                        <label>Program Length (yrs)</label>
                        <input type="number" name="program_length" min="1" max="8" value="3">
                    </div>
                </div>
                <div class="fg">
                    <label>Status *</label>
                    <select name="status" required>
                        <option value="First Timer">First Timer</option>
                        <option value="Regular" selected>Regular</option>
                        <option value="Alumni">Alumni</option>
                    </select>
                </div>
                <div class="fg">
                    <label>Consent</label>
                    <label class="consent-row">
                        <input type="checkbox" name="consent" value="1">
                        <span class="consent-txt">
                            <strong>I give my consent</strong> for Manifest Fellowship
                            to store my information and contact me about fellowship
                            activities and follow-ups.
                        </span>
                    </label>
                </div>
                <hr class="sep">
                <button type="submit" class="btn btn-green btn-block">
                    &#10003;&nbsp; Register &amp; Check In
                </button>
                <button type="button" class="btn btn-gray btn-block"
                        style="margin-top:10px" onclick="closeForm()">
                    Cancel
                </button>
            </form>
        </div>
    </div>

</div>

<?php echo campusFieldScript(); ?>
<?php echo academicVerifyModalHTML($pdo); ?>

<script>
(function () {
    var box    = document.getElementById('searchBox');
    var res    = document.getElementById('results');
    var spin   = document.getElementById('spinner');
    var newBtn = document.getElementById('newBtn');
    var timer  = null;

    // ── SEARCH ───────────────────────────────────────────────────
    box.addEventListener('input', function () {
        clearTimeout(timer);
        var q = box.value.trim();
        res.innerHTML = '';
        newBtn.style.display = 'none';
        spin.style.display   = 'none';
        if (q.length < 2) return;
        spin.style.display = 'block';
        timer = setTimeout(function () {
            fetch('search.php?q=' + encodeURIComponent(q))
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    spin.style.display = 'none';
                    render(data, q);
                })
                .catch(function () {
                    spin.style.display = 'none';
                    res.innerHTML = '<div class="no-res"><strong>Search error</strong>Check XAMPP is running.</div>';
                });
        }, 280);
    });

    function render(data, q) {
        newBtn.style.display = 'block';
        if (data.length === 0) {
            res.innerHTML = '<div class="no-res"><strong>No member found for &ldquo;'
                + esc(q) + '&rdquo;</strong>Tap the button below to register them.</div>';
            return;
        }
        var html = '';
        for (var i = 0; i < data.length; i++) {
            var m = data[i];
            var badge = m.Status === 'First Timer'
                ? '<span class="badge badge-ft">First Timer</span>'
                : (m.Status === 'Alumni'
                    ? '<span class="badge badge-al">Alumni</span>'
                    : '<span class="badge badge-re">Regular</span>');
            var avCls = m.Status === 'First Timer' ? 'av-ft'
                : (m.Status === 'Alumni' ? 'av-al' : 'av-re');
            var sub = esc(m.Contact);
            if (m.Course)  sub += ' &middot; ' + esc(m.Course);
            if (m.Campus)  sub += ' &middot; ' + esc(m.Campus);
            var warn = m.AlreadyIn
                ? '<div class="rc-warn">&#9888; Already checked in today</div>' : '';
            html += '<div class="rc' + (m.AlreadyIn ? ' already' : '') + '"'
                + ' onclick="tap(' + m.MemberID + ',\'' + esc(m.FullName)
                + '\',' + (m.AlreadyIn ? 1 : 0) + ',\'' + esc(m.Status) + '\')">'
                + '<div class="avatar ' + avCls + '">'
                + esc(m.FullName.charAt(0).toUpperCase()) + '</div>'
                + '<div class="rc-body">'
                + '<div class="rc-name">' + esc(m.FullName) + badge + '</div>'
                + '<div class="rc-sub">' + sub + '</div>'
                + warn + '</div>'
                + '<div class="rc-right">'
                + '<span class="pill">&#128197; ' + m.SessionCount + '</span>'
                + '<span style="font-size:20px;color:#cbd5e0">&#8250;</span>'
                + '</div></div>';
        }
        res.innerHTML = html;
    }

    // ── CHECK IN (no redirect — celebration fires here) ───────────
    window.tap = function (id, name, already, status) {
        if (already) { alert(name + ' is already checked in today.'); return; }
        if (!confirm('Check in ' + name + '?')) return;
        fetch('checkin.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'id=' + id + '&mode=in-person'
        })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            if (d.ok) {
                // Clear search
                box.value = '';
                res.innerHTML = '';
                newBtn.style.display = 'none';
                // Update counters
                bumpCounter('cntTotal');
                if (d.upgraded || status === 'Regular' || status === 'Alumni') {
                    // no FT bump
                } else if (status === 'First Timer') {
                    bumpCounter('cntFT');
                }
                if (status === 'Alumni') bumpCounter('cntAL');
                // Show celebration
                showCelebration(d.name, d.sessions, d.upgraded, 'in-person');
                // One-time academic data follow-up (never blocks check-in)
                if (d.needsVerification) {
                    setTimeout(function () { openAcademicVerify(d.memberId); }, 3000);
                }
            } else {
                alert(d.msg || 'Could not check in. Try again.');
            }
        })
        .catch(function () {
            alert('Network error. Check XAMPP is running.');
        });
    };

    // ── CELEBRATION ───────────────────────────────────────────────
    window.showCelebration = function(name, sessions, upgraded, mode) {
        document.getElementById('celName').textContent = name;
        document.getElementById('celSub').textContent =
            mode === 'online' ? '&#127760; Checked in Online!' : 'Checked In!';
        document.getElementById('celSessions').textContent =
            'Session ' + sessions + ' \u2014 ' + new Date().toLocaleDateString('en-GB', {
                weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'
            });
        var upEl = document.getElementById('celUpgrade');
        if (upgraded) { upEl.style.display = 'block'; }
        else           { upEl.style.display = 'none'; }

        // Show overlay
        var ov = document.getElementById('celOverlay');
        ov.className = 'cel-overlay show';

        // Confetti
        launchConfetti();

        // Auto-dismiss after 2.8s
        clearTimeout(window._celTimer);
        window._celTimer = setTimeout(dismissCel, 2800);
    };

    window.dismissCel = function() {
        document.getElementById('celOverlay').className = 'cel-overlay';
        var wrap = document.getElementById('confettiWrap');
        wrap.innerHTML = '';
    };

    function launchConfetti() {
        var wrap    = document.getElementById('confettiWrap');
        wrap.innerHTML = '';
        var colours = ['#c9981a','#f6ad55','#48bb78','#4299e1','#9f7aea','#fc8181','#fff'];
        for (var i = 0; i < 80; i++) {
            (function() {
                var el = document.createElement('div');
                el.className = 'cp';
                el.style.left     = Math.random() * 100 + 'vw';
                el.style.background = colours[Math.floor(Math.random() * colours.length)];
                el.style.width    = (Math.random() * 8 + 5) + 'px';
                el.style.height   = (Math.random() * 10 + 5) + 'px';
                el.style.borderRadius = Math.random() > 0.5 ? '50%' : '2px';
                el.style.animationDuration = (Math.random() * 1.5 + 1.5) + 's';
                el.style.animationDelay    = (Math.random() * 0.8) + 's';
                wrap.appendChild(el);
                setTimeout(function() { if (el.parentNode) el.parentNode.removeChild(el); }, 3000);
            })();
        }
    }

    function bumpCounter(id) {
        var el = document.getElementById(id);
        if (el) el.textContent = (parseInt(el.textContent, 10) || 0) + 1;
    }

    // ── FORM ──────────────────────────────────────────────────────
    window.openForm = function () {
        var q = box.value.trim();
        document.getElementById('formWrap').className = 'form-wrap open';
        if (/^[0-9+]/.test(q)) {
            document.getElementById('f_contact').value = q;
            document.getElementById('f_name').focus();
        } else {
            document.getElementById('f_name').value = q;
            document.getElementById('f_name').focus();
        }
        document.getElementById('formWrap')
            .scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    window.closeForm = function () {
        document.getElementById('formWrap').className = 'form-wrap';
        document.getElementById('regForm').reset();
    };

    function esc(s) {
        if (!s) return '';
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;')
            .replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
    }
}());
</script>
</body>
</html>

<?php
ob_start();
session_start();
require_once 'config.php';

if (!isset($_SESSION['login_attempts'])) {
    $_SESSION['login_attempts'] = 0;
    $_SESSION['lockout_until']  = 0;
}
$now      = time();
$locked   = ($now < (int)$_SESSION['lockout_until']);
$lockMins = $locked ? ceil(($_SESSION['lockout_until'] - $now) / 60) : 0;

function getFingerprint() {
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
    $ip = isset($_SERVER['REMOTE_ADDR'])     ? $_SERVER['REMOTE_ADDR']     : '';
    return hash('sha256', $ua . $ip);
}

if (isset($_GET['logout'])) {
    session_unset(); session_destroy();
    header('Location: admin.php'); exit;
}

$timedOut = false; $hijacked = false;
if (!empty($_SESSION['fadmin'])) {
    $idleLimit    = 30 * 60;
    $lastActivity = isset($_SESSION['last_activity']) ? (int)$_SESSION['last_activity'] : 0;
    if (($now - $lastActivity) > $idleLimit) {
        session_unset(); session_destroy(); session_start(); $timedOut = true;
    } elseif (isset($_SESSION['fingerprint']) && $_SESSION['fingerprint'] !== getFingerprint()) {
        session_unset(); session_destroy(); session_start(); $hijacked = true;
    } else {
        $_SESSION['last_activity'] = $now;
    }
}

$isAdmin = !empty($_SESSION['fadmin']);
$storedHash    = getSetting($pdo, 'admin_password_hash');
$passwordIsSet = ($storedHash !== null && $storedHash !== '');

// First-time setup
$setupError = '';
if (!$passwordIsSet && isset($_POST['setup_password'])) {
    $pw1 = isset($_POST['pw1']) ? $_POST['pw1'] : '';
    $pw2 = isset($_POST['pw2']) ? $_POST['pw2'] : '';
    if (strlen($pw1) < 6) {
        $setupError = 'Password must be at least 6 characters.';
    } elseif ($pw1 !== $pw2) {
        $setupError = 'Passwords do not match.';
    } else {
        $hash = password_hash($pw1, PASSWORD_BCRYPT);
        setSetting($pdo, 'admin_password_hash', $hash);
        $storedHash = $hash; $passwordIsSet = true;
        $_SESSION['fadmin']         = true;
        $_SESSION['login_attempts'] = 0;
        $_SESSION['lockout_until']  = 0;
        $_SESSION['fingerprint']    = getFingerprint();
        $_SESSION['last_activity']  = $now;
        session_regenerate_id(true);
        $isAdmin = true;
    }
}

// Login
$loginErr = '';
if ($passwordIsSet && !$isAdmin && isset($_POST['password']) && !$locked) {
    if (password_verify($_POST['password'], $storedHash)) {
        $_SESSION['fadmin']         = true;
        $_SESSION['login_attempts'] = 0;
        $_SESSION['lockout_until']  = 0;
        $_SESSION['fingerprint']    = getFingerprint();
        $_SESSION['last_activity']  = $now;
        session_regenerate_id(true);
        $isAdmin = true;
    } else {
        $_SESSION['login_attempts']++;
        if ($_SESSION['login_attempts'] >= 5) {
            $_SESSION['lockout_until'] = $now + (10 * 60);
            $loginErr = 'Too many failed attempts. Locked for 10 minutes.';
        } else {
            $rem = 5 - (int)$_SESSION['login_attempts'];
            $loginErr = 'Incorrect password. ' . $rem . ' attempt' . ($rem === 1 ? '' : 's') . ' remaining.';
        }
    }
}

// Change password
$pwMsg = ''; $pwErr = '';
if ($isAdmin && isset($_POST['change_password'])) {
    $curr = isset($_POST['curr_pw']) ? $_POST['curr_pw'] : '';
    $new1 = isset($_POST['new_pw1']) ? $_POST['new_pw1'] : '';
    $new2 = isset($_POST['new_pw2']) ? $_POST['new_pw2'] : '';
    if (!password_verify($curr, $storedHash)) {
        $pwErr = 'Current password is incorrect.';
    } elseif (strlen($new1) < 6) {
        $pwErr = 'New password must be at least 6 characters.';
    } elseif ($new1 !== $new2) {
        $pwErr = 'New passwords do not match.';
    } else {
        $newHash = password_hash($new1, PASSWORD_BCRYPT);
        setSetting($pdo, 'admin_password_hash', $newHash);
        $storedHash = $newHash;
        $pwMsg = 'Password changed successfully!';
    }
}

// Delete member
if ($isAdmin && isset($_POST['del'])) {
    $pdo->prepare("DELETE FROM members WHERE MemberID=?")
        ->execute(array((int)$_POST['del']));
    header('Location: admin.php?msg=deleted'); exit;
}

// ── SESSION MANAGEMENT ──────────────────────────────────────────
$sessionMsg = '';
$today = date('Y-m-d');

if ($isAdmin && isset($_POST['open_session'])) {
    $title = trim(isset($_POST['session_title']) ? $_POST['session_title'] : '');
    $onlineToken = generateToken();
    $existing = getTodaySession($pdo);
    if (!$existing) {
        $pdo->prepare(
            "INSERT INTO sessions (SessionDate, Title, IsOpen, OnlineToken)
             VALUES (?,?,1,?)"
        )->execute(array($today, $title, $onlineToken));
        $sessionMsg = 'Session opened for today!';
    } else {
        // Reopen if closed
        $pdo->prepare(
            "UPDATE sessions SET IsOpen=1, ClosedAt=NULL WHERE SessionDate=?"
        )->execute(array($today));
        $sessionMsg = 'Session reopened.';
    }
}

if ($isAdmin && isset($_POST['close_session'])) {
    $pdo->prepare(
        "UPDATE sessions SET IsOpen=0, ClosedAt=NOW() WHERE SessionDate=?"
    )->execute(array($today));
    $sessionMsg = 'Session closed.';
}

// CSV exports
if ($isAdmin && isset($_GET['export'])) {
    $type = $_GET['export'];
    $date = isset($_GET['date']) ? $_GET['date'] : $today;
    header('Content-Type: text/csv; charset=utf-8');

    if ($type === 'all') {
        header('Content-Disposition: attachment; filename="all_members_' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output','w'); fwrite($out,"\xEF\xBB\xBF");
        fputcsv($out,array('ID','Name','Contact','Campus','Residence','Course','Year','Status','Sessions','Consent','Registered'));
        $rows = $pdo->query("SELECT m.MemberID,m.FullName,m.Contact,m.Campus,m.Residence,m.Course,m.AcademicYear,m.Status,(SELECT COUNT(*) FROM attendance a WHERE a.MemberID=m.MemberID),CASE m.Consent WHEN 1 THEN 'Yes' ELSE 'No' END,m.RegisteredOn FROM members m ORDER BY m.FullName");
        while ($r = $rows->fetch(PDO::FETCH_NUM)) fputcsv($out,$r);
        fclose($out); exit;
    }
    if ($type === 'ft') {
        header('Content-Disposition: attachment; filename="first_timers_' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output','w'); fwrite($out,"\xEF\xBB\xBF");
        fputcsv($out,array('Name','Contact','Campus','Residence','Course','Registered'));
        $rows = $pdo->query("SELECT FullName,Contact,Campus,Residence,Course,RegisteredOn FROM members WHERE Status='First Timer' ORDER BY RegisteredOn DESC");
        while ($r = $rows->fetch(PDO::FETCH_NUM)) fputcsv($out,$r);
        fclose($out); exit;
    }
    if ($type === 'session') {
        header('Content-Disposition: attachment; filename="attendance_' . $date . '.csv"');
        $out = fopen('php://output','w'); fwrite($out,"\xEF\xBB\xBF");
        fputcsv($out,array('Name','Contact','Status','Mode','Campus','Course','Year','Residence','Check-In'));
        $stmt = $pdo->prepare("SELECT m.FullName,m.Contact,m.Status,a.AttendanceMode,m.Campus,m.Course,m.AcademicYear,m.Residence,a.CheckInTime FROM attendance a JOIN members m ON a.MemberID=m.MemberID WHERE a.SessionDate=? ORDER BY a.CheckInTime");
        $stmt->execute(array($date));
        while ($r = $stmt->fetch(PDO::FETCH_NUM)) fputcsv($out,$r);
        fclose($out); exit;
    }
    if ($type === 'souls') {
        header('Content-Disposition: attachment; filename="souls_won_' . $date . '.csv"');
        $out = fopen('php://output','w'); fwrite($out,"\xEF\xBB\xBF");
        fputcsv($out,array('Name','Contact','Campus','Led By','Notes','Date','Time'));
        $stmt = $pdo->prepare("SELECT FullName,Contact,Campus,LeadBy,Notes,SessionDate,RegisteredOn FROM souls_won WHERE SessionDate=? ORDER BY RegisteredOn");
        $stmt->execute(array($date));
        while ($r = $stmt->fetch(PDO::FETCH_NUM)) fputcsv($out,$r);
        fclose($out); exit;
    }
}

// Stats
if ($isAdmin) {
    $totalM   = (int)$pdo->query("SELECT COUNT(*) FROM members")->fetchColumn();
    $totalFT  = (int)$pdo->query("SELECT COUNT(*) FROM members WHERE Status='First Timer'")->fetchColumn();
    $totalAL  = (int)$pdo->query("SELECT COUNT(*) FROM members WHERE Status='Alumni'")->fetchColumn();
    $totalRE  = (int)$pdo->query("SELECT COUNT(*) FROM members WHERE Status='Regular'")->fetchColumn();
    $totalS   = (int)$pdo->query("SELECT COUNT(*) FROM sessions")->fetchColumn();
    $totalSW  = (int)$pdo->query("SELECT COUNT(*) FROM souls_won")->fetchColumn();

    $todaySession   = getTodaySession($pdo);
    $todaySoulsStmt = $pdo->prepare("SELECT * FROM souls_won WHERE SessionDate=? ORDER BY RegisteredOn");
    $todaySoulsStmt->execute(array($today));
    $todaySouls     = $todaySoulsStmt->fetchAll();

    $history = $pdo->query(
        "SELECT s.SessionDate, s.Title, s.IsOpen,
                COUNT(a.AttendanceID) AS total,
                SUM(CASE WHEN m.Status='First Timer' THEN 1 ELSE 0 END) AS ft,
                SUM(CASE WHEN m.Status='Alumni' THEN 1 ELSE 0 END) AS al,
                SUM(CASE WHEN a.AttendanceMode='online' THEN 1 ELSE 0 END) AS online_cnt,
                (SELECT COUNT(*) FROM souls_won sw WHERE sw.SessionDate=s.SessionDate) AS souls
         FROM sessions s
         LEFT JOIN attendance a ON a.SessionDate=s.SessionDate
         LEFT JOIN members m ON a.MemberID=m.MemberID
         GROUP BY s.SessionDate, s.Title, s.IsOpen
         ORDER BY s.SessionDate DESC LIMIT 10"
    )->fetchAll();

    $memberSearch = isset($_GET['ms']) ? trim($_GET['ms']) : '';
    if ($memberSearch !== '') {
        $ml  = '%' . $memberSearch . '%';
        $mSt = $pdo->prepare(
            "SELECT m.MemberID,m.FullName,m.Contact,m.Campus,m.Status,m.RegisteredOn,
                    (SELECT COUNT(*) FROM attendance a WHERE a.MemberID=m.MemberID) AS SessionCount
             FROM members m WHERE m.FullName LIKE ? OR m.Contact LIKE ? OR m.Campus LIKE ?
             ORDER BY m.FullName LIMIT 50"
        );
        $mSt->execute(array($ml,$ml,$ml));
    } else {
        $mSt = $pdo->query(
            "SELECT m.MemberID,m.FullName,m.Contact,m.Campus,m.Status,m.RegisteredOn,
                    (SELECT COUNT(*) FROM attendance a WHERE a.MemberID=m.MemberID) AS SessionCount
             FROM members m ORDER BY m.RegisteredOn DESC LIMIT 50"
        );
    }
    $members = $mSt->fetchAll();

    // Members still needing the one-time academic-data verification
    $totalUnverified = (int)$pdo->query(
        "SELECT COUNT(*) FROM members WHERE AcademicDataVerified = 0"
    )->fetchColumn();
    $unverifiedMembers = $pdo->query(
        "SELECT MemberID, FullName, Contact, Campus, Status, RegisteredOn
         FROM members WHERE AcademicDataVerified = 0
         ORDER BY RegisteredOn ASC LIMIT 50"
    )->fetchAll();

    // Build online check-in URL if session has token
    $onlineURL = '';
    if ($todaySession && $todaySession['OnlineToken']) {
        $onlineURL = baseURL() . '/online_checkin.php?t=' . $todaySession['OnlineToken'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0">
<title>Admin — Manifest Fellowship</title>
<?php echo sharedCSS(); ?>
<style>
.hdr{background:linear-gradient(135deg,#63171b 0%,#9b2c2c 100%);
color:#fff;padding:16px 18px;display:flex;justify-content:space-between;
align-items:center;position:sticky;top:0;z-index:100;
box-shadow:0 4px 16px rgba(0,0,0,.25)}
.hdr-title{font-size:18px;font-weight:900}
.hdr-right{display:flex;align-items:center;gap:10px}
.hdr-nav a{display:inline-block;color:rgba(255,255,255,.9);
text-decoration:none;font-size:12px;font-weight:700;
padding:7px 11px;background:rgba(255,255,255,.15);
border-radius:8px;margin-left:8px}
.timer-pill{background:rgba(255,255,255,.15);border-radius:20px;
padding:5px 12px;font-size:11px;font-weight:700;
color:rgba(255,255,255,.9);display:flex;align-items:center;gap:5px}
.timer-pill span{color:#fefcbf}
/* Auth */
.auth-bg{min-height:calc(100vh - 62px);display:flex;
align-items:center;justify-content:center;padding:24px}
.auth-card{background:#fff;border-radius:20px;padding:36px 28px;
width:100%;max-width:380px;box-shadow:0 8px 40px rgba(0,0,0,.14);
text-align:center}
.auth-icon{font-size:52px;margin-bottom:14px}
.auth-card h2{font-size:22px;font-weight:900;color:#742a2a;margin-bottom:6px}
.auth-card p{font-size:13px;color:#718096;margin-bottom:24px;line-height:1.55}
.auth-input{width:100%;padding:14px;border:2px solid #e2e8f0;
border-radius:12px;font-size:16px;outline:none;text-align:center;
margin-bottom:12px;-webkit-appearance:none}
.auth-input:focus{border-color:#742a2a}
.auth-input:disabled{background:#f7fafc;opacity:.6}
.btn-auth{width:100%;padding:15px;
background:linear-gradient(135deg,#63171b,#9b2c2c);
color:#fff;border:none;border-radius:12px;
font-size:16px;font-weight:800;cursor:pointer;margin-top:4px}
.btn-auth:disabled{opacity:.5;cursor:not-allowed}
.pw-lbl{display:block;text-align:left;font-size:11px;font-weight:800;
text-transform:uppercase;letter-spacing:.07em;color:#718096;
margin-bottom:6px;margin-top:4px}
/* Stats */
.sgrid{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px}
.sc{background:#fff;border-radius:14px;padding:18px 10px;
text-align:center;box-shadow:0 2px 8px rgba(0,0,0,.07);
position:relative;overflow:hidden}
.sc::before{content:'';position:absolute;top:0;left:0;right:0;height:4px}
.sc.c1::before{background:linear-gradient(90deg,#742a2a,#c53030)}
.sc.c2::before{background:linear-gradient(90deg,#c53030,#e53e3e)}
.sc.c3::before{background:linear-gradient(90deg,#6b46c1,#9f7aea)}
.sc.c4::before{background:linear-gradient(90deg,#276749,#48bb78)}
.sc.c5::before{background:linear-gradient(90deg,#2c5282,#4299e1)}
.sc.c6::before{background:linear-gradient(90deg,#322659,#553c9a)}
.sc .n{font-size:32px;font-weight:900;line-height:1;color:#1a202c}
.sc .l{font-size:10px;font-weight:800;text-transform:uppercase;
letter-spacing:.08em;color:#a0aec0;margin-top:5px}
/* Session panel */
.sess-panel{border-radius:14px;padding:18px;margin-bottom:16px;
box-shadow:0 2px 8px rgba(0,0,0,.07)}
.sess-panel.open{background:linear-gradient(135deg,#c6f6d5,#e6fffa);
border:1.5px solid #9ae6b4}
.sess-panel.closed{background:linear-gradient(135deg,#fffbeb,#fff);
border:1.5px solid #f6e05e}
.sess-panel.none{background:#fff;border:1.5px solid #e2e8f0}
.sess-title{font-size:15px;font-weight:800;color:#1a202c;margin-bottom:4px}
.sess-sub{font-size:13px;color:#718096;margin-bottom:14px}
.sess-form input[type=text]{width:100%;padding:11px 14px;font-size:14px;
border:2px solid #e2e8f0;border-radius:10px;outline:none;
margin-bottom:10px;-webkit-appearance:none}
.sess-form input:focus{border-color:#276749}
/* Online URL box */
.url-box{background:#1a202c;color:#68d391;padding:12px 14px;
border-radius:10px;font-family:monospace;font-size:11px;
word-break:break-all;margin:10px 0;cursor:pointer;
user-select:all;-webkit-user-select:all}
/* Exports */
.ebtn{display:block;padding:13px 16px;border-radius:12px;
font-weight:800;font-size:14px;text-align:center;
text-decoration:none;color:#fff;margin-bottom:10px;
border:none;cursor:pointer}
.eb-blue{background:linear-gradient(135deg,#2c5282,#4299e1)}
.eb-green{background:linear-gradient(135deg,#276749,#48bb78)}
.eb-purple{background:linear-gradient(135deg,#553c9a,#9f7aea)}
.eb-gold{background:linear-gradient(135deg,#b7791f,#c9981a)}
.eb-teal{background:linear-gradient(135deg,#234e52,#2c7a7b)}
.date-pick{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:10px}
.date-pick input[type=date]{flex:1;min-width:140px;padding:11px 12px;
border:2px solid #e2e8f0;border-radius:10px;font-size:14px;
outline:none;-webkit-appearance:none}
/* PBI */
.pbi{background:linear-gradient(135deg,#ebf8ff,#e6fffa);
border:1.5px solid #90cdf4;border-radius:14px;padding:18px;margin-bottom:16px}
.pbi-title{font-size:14px;font-weight:800;color:#2c5282;margin-bottom:10px}
.pbi-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.pbi-item{background:rgba(255,255,255,.7);border-radius:10px;padding:10px 12px}
.pbi-key{font-size:10px;font-weight:800;text-transform:uppercase;
letter-spacing:.06em;color:#718096;margin-bottom:3px}
.pbi-val{font-size:14px;font-weight:800;color:#1a202c}
/* History */
.hrow{display:flex;justify-content:space-between;align-items:flex-start;
padding:13px 0;border-bottom:1px solid #f0f4f8}
.hrow:last-child{border-bottom:none}
.hrow-date{font-weight:700;font-size:13px}
.hrow-stats{font-size:11px;color:#718096;margin-top:3px}
.hrow-stats .hl{color:#c53030;font-weight:700}
.hrow-stats .ho{color:#2c5282;font-weight:700}
.hrow-stats .hs{color:#553c9a;font-weight:700}
.hrow-right{display:flex;gap:5px;flex-shrink:0;align-items:center;margin-left:8px}
.hrow-xlsx{font-size:11px;font-weight:700;color:#276749;
text-decoration:none;padding:4px 9px;background:#f0fff4;
border-radius:8px;border:1px solid #9ae6b4;white-space:nowrap}
.hrow-csv{font-size:11px;font-weight:700;color:#553c9a;
text-decoration:none;padding:4px 9px;background:#faf5ff;
border-radius:8px;border:1px solid #d6bcfa;white-space:nowrap}
.open-dot{width:8px;height:8px;border-radius:50%;
background:#276749;display:inline-block;margin-right:4px}
/* Members */
.ms-form{display:flex;gap:8px;margin-bottom:14px}
.ms-form input{flex:1;padding:12px 14px;font-size:15px;
border:2px solid #e2e8f0;border-radius:10px;
outline:none;-webkit-appearance:none}
.ms-form input:focus{border-color:#c9981a}
.ms-form button{padding:12px 16px;
background:linear-gradient(135deg,#b7791f,#c9981a);
color:#fff;border:none;border-radius:10px;
font-weight:800;font-size:14px;cursor:pointer;white-space:nowrap}
.mrow{display:flex;align-items:center;gap:12px;padding:12px 16px;
border-bottom:1px solid #f0f4f8;cursor:pointer;
text-decoration:none;transition:background .1s}
.mrow:hover{background:#fafafa}
.mrow:last-child{border-bottom:none}
.mrow-body{flex:1;min-width:0}
.mrow-name{font-weight:700;font-size:14px;color:#1a202c}
.mrow-sub{font-size:12px;color:#718096;margin-top:2px}
.mrow-right{display:flex;flex-direction:column;
align-items:flex-end;gap:4px;flex-shrink:0}
/* Souls widget */
.soul-mini{display:flex;align-items:center;gap:10px;
padding:10px 16px;border-bottom:1px solid #f0f4f8}
.soul-mini:last-child{border-bottom:none}
.soul-mini-av{width:32px;height:32px;border-radius:50%;
background:linear-gradient(135deg,#322659,#9f7aea);
color:#fff;display:flex;align-items:center;
justify-content:center;font-weight:900;font-size:13px;flex-shrink:0}
.soul-mini-body{flex:1;min-width:0}
.soul-mini-name{font-weight:700;font-size:13px}
.soul-mini-sub{font-size:11px;color:#718096;margin-top:1px}
/* PW section */
.pw-section{background:#fff;border-radius:14px;padding:20px;
margin-bottom:16px;box-shadow:0 2px 8px rgba(0,0,0,.07);
border-top:4px solid #c9981a}
.pw-section h3{font-size:14px;font-weight:800;color:#1a365d;margin-bottom:16px}
.pw-section input[type=password]{width:100%;padding:12px 14px;
font-size:15px;border:2px solid #e2e8f0;border-radius:10px;
outline:none;margin-bottom:10px;-webkit-appearance:none}
.pw-section input:focus{border-color:#c9981a}
.flash-bar{background:#c6f6d5;color:#22543d;border:1px solid #9ae6b4;
border-radius:12px;padding:13px 16px;margin-bottom:16px;
font-size:14px;font-weight:700;display:flex;align-items:center;gap:8px}
</style>
</head>
<body>

<header class="hdr">
    <div class="hdr-title">&#128274; Admin Panel</div>
    <div class="hdr-right">
        <?php if ($isAdmin) { ?>
        <div class="timer-pill">&#9201; <span id="td">30:00</span></div>
        <?php } ?>
        <nav class="hdr-nav">
            <a href="index.php">&#8592; Check-In</a>
            <a href="attendance.php">&#128203;</a>
            <a href="souls.php">&#128591;</a>
            <?php if ($isAdmin) echo '<a href="admin.php?logout=1">Logout</a>'; ?>
        </nav>
    </div>
</header>

<?php if (!$passwordIsSet) { ?>
<div class="auth-bg">
    <div class="auth-card">
        <div class="auth-icon">&#128273;</div>
        <h2>Create Admin Password</h2>
        <p>First time setup. Create your password — you can change it anytime from inside the panel.</p>
        <?php if ($setupError !== '') { ?>
        <div class="flash err" style="text-align:left">&#9888; <?php echo e($setupError); ?></div>
        <?php } ?>
        <form method="POST" autocomplete="off">
            <label class="pw-lbl">New Password (min 6 characters)</label>
            <input type="password" class="auth-input" name="pw1"
                   placeholder="Enter new password" autofocus>
            <label class="pw-lbl">Confirm Password</label>
            <input type="password" class="auth-input" name="pw2"
                   placeholder="Repeat password">
            <input type="hidden" name="setup_password" value="1">
            <button type="submit" class="btn-auth">
                Create Password &amp; Enter
            </button>
        </form>
    </div>
</div>

<?php } elseif (!$isAdmin) { ?>
<div class="auth-bg">
    <div class="auth-card">
        <div class="auth-icon">&#128274;</div>
        <h2>Admin Access</h2>
        <p>Restricted to Manifest Fellowship administrators.</p>
        <?php if ($timedOut) { ?>
        <div class="flash info" style="text-align:left">&#9201; Session expired after 30 minutes.</div>
        <?php } ?>
        <?php if ($hijacked) { ?>
        <div class="flash err" style="text-align:left">&#9888; Session invalidated. Please log in again.</div>
        <?php } ?>
        <?php if ($locked) { ?>
        <div class="flash err" style="text-align:left">&#128274; Locked for <?php echo $lockMins; ?> more minute<?php echo $lockMins === 1 ? '' : 's'; ?>.</div>
        <?php } elseif ($loginErr !== '') { ?>
        <div class="flash err" style="text-align:left">&#9888; <?php echo e($loginErr); ?></div>
        <?php } ?>
        <form method="POST" autocomplete="off">
            <input type="password" class="auth-input" name="password"
                   placeholder="&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;"
                   autofocus <?php if ($locked) echo 'disabled'; ?>>
            <button type="submit" class="btn-auth"
                    <?php if ($locked) echo 'disabled'; ?>>
                <?php echo $locked ? '&#128274; Account Locked' : 'Enter Admin Panel'; ?>
            </button>
        </form>
    </div>
</div>

<?php } else { ?>

<div class="wrap">

    <?php if (isset($_GET['msg'])) {
        $msgs = array('deleted' => 'Member deleted successfully.');
        if (isset($msgs[$_GET['msg']])) { ?>
    <div class="flash-bar">&#10003; <?php echo e($msgs[$_GET['msg']]); ?></div>
    <?php } } ?>

    <?php if ($pwMsg !== '') { ?>
    <div class="flash ok">&#10003; <?php echo e($pwMsg); ?></div>
    <?php } ?>

    <?php if ($sessionMsg !== '') { ?>
    <div class="flash ok">&#10003; <?php echo e($sessionMsg); ?></div>
    <?php } ?>

    <!-- Stats -->
    <div class="sgrid">
        <div class="sc c1"><div class="n"><?php echo $totalM; ?></div><div class="l">Members</div></div>
        <div class="sc c2"><div class="n"><?php echo $totalFT; ?></div><div class="l">First Timers</div></div>
        <div class="sc c3"><div class="n"><?php echo $totalAL; ?></div><div class="l">Alumni</div></div>
        <div class="sc c4"><div class="n"><?php echo $totalRE; ?></div><div class="l">Regulars</div></div>
        <div class="sc c5"><div class="n"><?php echo $totalS; ?></div><div class="l">Sessions</div></div>
        <div class="sc c6"><div class="n"><?php echo $totalSW; ?></div><div class="l">Souls Won</div></div>
    </div>

    <!-- Session Management -->
    <?php
    $sessCls = 'none';
    if ($todaySession && $todaySession['IsOpen'])  $sessCls = 'open';
    elseif ($todaySession && !$todaySession['IsOpen']) $sessCls = 'closed';
    ?>
    <div class="sess-panel <?php echo $sessCls; ?>">
        <?php if (!$todaySession) { ?>
            <div class="sess-title">&#128197; No Session Open Today</div>
            <div class="sess-sub">
                Open a session to start recording attendance and enable online check-in.
            </div>
            <form method="POST" class="sess-form">
                <input type="hidden" name="open_session" value="1">
                <input type="text" name="session_title"
                       placeholder="Session title (optional) e.g. Monday Fellowship, Special Service">
                <button type="submit" class="btn btn-green btn-block">
                    &#9654;&nbsp; Open Today&rsquo;s Session
                </button>
            </form>

        <?php } elseif ($todaySession['IsOpen']) { ?>
            <div class="sess-title">
                <span class="open-dot"></span>
                Session Open &mdash;
                <?php echo $todaySession['Title'] ? e($todaySession['Title']) : 'Monday Fellowship'; ?>
            </div>
            <div class="sess-sub">
                Started <?php echo date('g:ia', strtotime($todaySession['OpenedAt'])); ?>
            </div>

            <?php if ($onlineURL !== '') { ?>
            <div style="font-size:12px;font-weight:800;color:#2c5282;margin-bottom:6px">
                &#127760; Online Check-In Link (post in Google Meet chat):
            </div>
            <div class="url-box" onclick="copyURL(this)"
                 title="Tap to copy"><?php echo e($onlineURL); ?></div>
            <div style="font-size:11px;color:#718096;margin-bottom:12px">
                Tap the link above to copy it.
                Link expires when you close the session.
            </div>
            <?php } ?>

            <form method="POST">
                <input type="hidden" name="close_session" value="1">
                <button type="submit" class="btn btn-gray btn-block"
                        onclick="return confirm('Close today\'s session?')">
                    &#9724;&nbsp; Close Session
                </button>
            </form>

        <?php } else { ?>
            <div class="sess-title">
                &#9744; Session Closed &mdash;
                <?php echo $todaySession['Title'] ? e($todaySession['Title']) : 'Monday Fellowship'; ?>
            </div>
            <div class="sess-sub">Check-ins are still recorded but online link is disabled.</div>
            <form method="POST">
                <input type="hidden" name="open_session" value="1">
                <input type="hidden" name="session_title"
                       value="<?php echo e($todaySession['Title']); ?>">
                <button type="submit" class="btn btn-green btn-block">
                    &#9654;&nbsp; Reopen Session
                </button>
            </form>
        <?php } ?>
    </div>

    <!-- Reports — date + ZIP only -->
    <div class="card" style="border-top:4px solid #c9981a">
        <div class="card-title">&#128196; Download Reports</div>
        <p style="font-size:13px;color:#718096;margin-bottom:14px;line-height:1.6">
            Downloads a ZIP file containing all 8 CSV reports for the selected date —
            Summary, By Year, By Campus, Alumni, First Timers, All Attendees, Souls Won,
            and the full Member Database.
        </p>
        <div class="date-pick">
            <input type="date" id="rptDate"
                   value="<?php echo $today; ?>" max="<?php echo $today; ?>">
            <a href="#" class="ebtn eb-gold" style="flex:1;margin:0;text-align:center"
               onclick="goReport();return false;">
                &#128230;&nbsp; Download All Reports (ZIP)
            </a>
        </div>
    </div>

    <!-- Power BI -->
    <div class="pbi">
        <div class="pbi-title">&#128202; Power BI Connection Details</div>
        <div class="pbi-grid">
            <div class="pbi-item">
                <div class="pbi-key">Host</div>
                <div class="pbi-val">localhost</div>
            </div>
            <div class="pbi-item">
                <div class="pbi-key">Database</div>
                <div class="pbi-val">fellowship_db</div>
            </div>
            <div class="pbi-item">
                <div class="pbi-key">Username</div>
                <div class="pbi-val">root</div>
            </div>
            <div class="pbi-item">
                <div class="pbi-key">Password</div>
                <div class="pbi-val" style="color:#a0aec0;font-style:italic">
                    leave empty
                </div>
            </div>
        </div>
    </div>

    <!-- Session History -->
    <div class="card">
        <div class="card-title">&#128197; Session History (Last 10)</div>
        <?php if (empty($history)) { ?>
        <div class="empty">No sessions recorded yet.</div>
        <?php } else {
            foreach ($history as $h) {
                $df = date('D, M j Y', strtotime($h['SessionDate']));
        ?>
        <div class="hrow">
            <div style="flex:1;min-width:0">
                <div class="hrow-date">
                    <?php if ($h['IsOpen']) echo '<span class="open-dot"></span>'; ?>
                    <?php echo $df; ?>
                    <?php if ($h['Title']) echo ' &mdash; ' . e($h['Title']); ?>
                </div>
                <div class="hrow-stats">
                    <?php echo (int)$h['total']; ?> attended &middot;
                    <span class="hl"><?php echo (int)$h['ft']; ?> new</span> &middot;
                    <?php echo (int)$h['al']; ?> alumni &middot;
                    <span class="ho"><?php echo (int)$h['online_cnt']; ?> online</span>
                    <?php if ((int)$h['souls'] > 0) {
                        echo ' &middot; <span class="hs">' . (int)$h['souls'] . ' souls</span>';
                    } ?>
                </div>
            </div>
            <div class="hrow-right">
                <a href="report.php?date=<?php echo $h['SessionDate']; ?>&sheet=zip"
                   class="hrow-xlsx">&#128230; ZIP</a>
            </div>
        </div>
        <?php } } ?>
    </div>

    <!-- Souls Won Today -->
    <div class="card" style="border-top:4px solid #9f7aea">
        <div class="card-title">&#128591; Souls Won Today (<?php echo count($todaySouls); ?>)</div>
        <?php if (empty($todaySouls)) { ?>
        <p style="font-size:13px;color:#718096;margin-bottom:12px">
            Record souls won during today&rsquo;s session.
        </p>
        <?php } else {
            foreach ($todaySouls as $s) {
                $sub = array();
                if ($s['Campus']) $sub[] = e($s['Campus']);
                if ($s['LeadBy']) $sub[] = 'Led by: ' . e($s['LeadBy']);
        ?>
        <div class="soul-mini">
            <div class="soul-mini-av">
                <?php echo strtoupper(mb_substr($s['FullName'],0,1)); ?>
            </div>
            <div class="soul-mini-body">
                <div class="soul-mini-name"><?php echo e($s['FullName']); ?></div>
                <?php if (!empty($sub)) { ?>
                <div class="soul-mini-sub"><?php echo implode(' &middot; ', $sub); ?></div>
                <?php } ?>
            </div>
            <span style="font-size:11px;color:#a0aec0;white-space:nowrap">
                <?php echo date('g:ia', strtotime($s['RegisteredOn'])); ?>
            </span>
        </div>
        <?php } } ?>
        <a href="souls.php" class="btn btn-purple btn-block"
           style="margin-top:12px;font-size:13px;padding:11px">
            Open Souls Screen &#8250;
        </a>
    </div>

    <!-- Terms & Trajectory -->
    <div class="card" style="border-top:4px solid #2c5282">
        <div class="card-title">&#128200; Terms &amp; Trajectory</div>
        <p style="font-size:13px;color:#718096;margin-bottom:14px;line-height:1.6">
            Snapshot member counts by campus and year against a labelled term,
            then view how the fellowship is trending across terms over time.
        </p>
        <a href="terms.php" class="btn btn-blue btn-block" style="margin-bottom:8px">
            &#128203;&nbsp; Manage Terms &amp; Snapshots
        </a>
        <a href="report_trajectory.php" class="btn btn-navy btn-block">
            &#128202;&nbsp; View Trajectory Report
        </a>
    </div>

    <!-- Academic Data Verification stragglers -->
    <div class="card" style="border-top:4px solid #b7791f">
        <div class="card-title">
            &#127891; Needs Academic Data Verification (<?php echo $totalUnverified; ?>)
        </div>
        <?php if (empty($unverifiedMembers)) { ?>
        <div class="empty">
            <div class="empty-icon">&#127881;</div>
            <strong>All caught up!</strong>
            Every member's academic data has been verified.
        </div>
        <?php } else { ?>
        <p style="font-size:13px;color:#718096;margin-bottom:12px;line-height:1.6">
            These members skipped (or haven't yet seen) the post-check-in academic
            data prompt. Open a profile and save it to mark them verified.
        </p>
        <div style="border-radius:12px;overflow:hidden;border:1px solid #e8edf3">
            <?php foreach ($unverifiedMembers as $m) {
                $sub = e($m['Contact']);
                if ($m['Campus']) $sub .= ' &middot; ' . e($m['Campus']);
            ?>
            <a href="edit.php?id=<?php echo (int)$m['MemberID']; ?>" class="mrow">
                <div class="avatar <?php echo avClass($m['Status']); ?>">
                    <?php echo avLetter($m['FullName']); ?>
                </div>
                <div class="mrow-body">
                    <div class="mrow-name"><?php echo e($m['FullName']); ?></div>
                    <div class="mrow-sub"><?php echo $sub; ?></div>
                </div>
                <div class="mrow-right">
                    <span style="font-size:18px;color:#cbd5e0">&#8250;</span>
                </div>
            </a>
            <?php } ?>
        </div>
        <?php if (count($unverifiedMembers) >= 50) { ?>
        <div style="text-align:center;font-size:13px;color:#a0aec0;margin-top:12px">
            Showing oldest 50 stragglers first.
        </div>
        <?php } ?>
        <?php } ?>
    </div>

    <!-- Members List -->
    <div class="card">
        <div class="card-title">
            &#128100; Members (<?php echo $totalM; ?> total)
        </div>
        <form method="GET" class="ms-form">
            <input type="text" name="ms"
                   placeholder="Search name, number or campus&hellip;"
                   value="<?php echo e($memberSearch); ?>"
                   autocomplete="off">
            <button type="submit">Search</button>
        </form>
        <?php if (empty($members)) { ?>
        <div class="empty">No members found.</div>
        <?php } else { ?>
        <div style="border-radius:12px;overflow:hidden;border:1px solid #e8edf3">
            <?php foreach ($members as $m) {
                $sub = e($m['Contact']);
                if ($m['Campus']) $sub .= ' &middot; ' . e($m['Campus']);
            ?>
            <a href="member.php?id=<?php echo (int)$m['MemberID']; ?>" class="mrow">
                <div class="avatar <?php echo avClass($m['Status']); ?>">
                    <?php echo avLetter($m['FullName']); ?>
                </div>
                <div class="mrow-body">
                    <div class="mrow-name">
                        <?php echo e($m['FullName']); ?>
                        <?php echo statusBadge($m['Status']); ?>
                    </div>
                    <div class="mrow-sub"><?php echo $sub; ?></div>
                </div>
                <div class="mrow-right">
                    <span class="pill">&#128197; <?php echo (int)$m['SessionCount']; ?></span>
                    <span style="font-size:18px;color:#cbd5e0">&#8250;</span>
                </div>
            </a>
            <?php } ?>
        </div>
        <?php if (count($members) >= 50) { ?>
        <div style="text-align:center;font-size:13px;color:#a0aec0;margin-top:12px">
            Showing first 50. Search to narrow down.
        </div>
        <?php } ?>
        <?php } ?>
    </div>

    <!-- Change Password -->
    <div class="pw-section">
        <h3>&#128273; Change Admin Password</h3>
        <?php if ($pwErr !== '') { ?>
        <div class="flash err" style="margin-bottom:14px">
            &#9888; <?php echo e($pwErr); ?>
        </div>
        <?php } ?>
        <form method="POST" autocomplete="off">
            <input type="hidden" name="change_password" value="1">
            <label class="pw-lbl"
                   style="font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.07em;color:#718096;display:block;margin-bottom:6px">
                Current Password
            </label>
            <input type="password" name="curr_pw"
                   placeholder="Enter current password">
            <label class="pw-lbl"
                   style="font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.07em;color:#718096;display:block;margin-bottom:6px">
                New Password (min 6 chars)
            </label>
            <input type="password" name="new_pw1"
                   placeholder="Enter new password">
            <label class="pw-lbl"
                   style="font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.07em;color:#718096;display:block;margin-bottom:6px">
                Confirm New Password
            </label>
            <input type="password" name="new_pw2"
                   placeholder="Repeat new password">
            <button type="submit" class="btn btn-gold btn-block"
                    style="margin-top:14px">
                &#128273;&nbsp; Update Password
            </button>
        </form>
    </div>

</div>

<script>
(function() {
    var secs = 30 * 60;
    var td   = document.getElementById('td');
    if (!td) return;
    var t = setInterval(function() {
        secs--;
        if (secs <= 0) {
            clearInterval(t);
            window.location.href = 'admin.php';
            return;
        }
        var m = Math.floor(secs/60), s = secs%60;
        td.textContent = (m<10?'0':'')+m+':'+(s<10?'0':'')+s;
        if (secs < 300) td.style.color = '#fc8181';
    }, 1000);
}());

function goReport() {
    var d = document.getElementById('rptDate').value;
    if (!d) { alert('Please pick a date first.'); return; }
    window.location.href = 'report.php?date=' + d + '&sheet=zip';
}

function copyURL(el) {
    var text = el.textContent || el.innerText;
    if (navigator.clipboard) {
        navigator.clipboard.writeText(text).then(function() {
            el.style.background = '#276749';
            el.style.color = '#c6f6d5';
            setTimeout(function() {
                el.style.background = '#1a202c';
                el.style.color = '#68d391';
            }, 1500);
        });
    } else {
        var ta = document.createElement('textarea');
        ta.value = text;
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        document.body.removeChild(ta);
    }
}
</script>

<?php } ?>
</body>
</html>

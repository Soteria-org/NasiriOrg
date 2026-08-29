<?php
// ================================================================
// MANIFEST FELLOWSHIP — config.php v6
// ================================================================

// IMPORTANT: never commit real credentials here. This file is tracked in git.
// Fill these in locally on the actual server only (InfinityFree control panel
// gives you the exact host/db/user; the password is the one you set there),
// and keep that edited copy OUT of any commit (see .gitignore note in setup.html).
$DB_HOST = getenv('FELLOWSHIP_DB_HOST') ?: 'sql100.infinityfree.com';
$DB_NAME = getenv('FELLOWSHIP_DB_NAME') ?: 'REPLACE_WITH_YOUR_DB_NAME';
$DB_USER = getenv('FELLOWSHIP_DB_USER') ?: 'REPLACE_WITH_YOUR_DB_USER';
$DB_PASS = getenv('FELLOWSHIP_DB_PASS') ?: 'REPLACE_WITH_YOUR_DB_PASSWORD';

try {
    $pdo = new PDO(
        'mysql:host=' . $DB_HOST . ';dbname=' . $DB_NAME . ';charset=utf8mb4',
        $DB_USER,
        $DB_PASS
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die('
<!DOCTYPE html><html><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Connection Error</title>
<style>
body{font-family:sans-serif;background:#fff5f5;min-height:100vh;
display:flex;align-items:center;justify-content:center;padding:20px}
.b{background:#fff;border-radius:16px;padding:40px;max-width:480px;
text-align:center;box-shadow:0 8px 30px rgba(0,0,0,.1)}
h2{color:#c53030;margin-bottom:12px}
p{color:#718096;line-height:1.6;margin-bottom:8px}
.c{background:#f7fafc;border-radius:8px;padding:12px;
font-family:monospace;font-size:12px;color:#4a5568;margin-top:16px;word-break:break-all}
</style></head><body><div class="b">
<div style="font-size:48px;margin-bottom:16px">&#9888;&#65039;</div>
<h2>Cannot Connect to Database</h2>
<p>Make sure XAMPP is running and both <strong>Apache</strong>
and <strong>MySQL</strong> are started.</p>
<p>Then refresh this page.</p>
<div class="c">' . htmlspecialchars($e->getMessage()) . '</div>
</div></body></html>');
}

// ── AUTO-GENERATE QR TOKENS FOR ANY MEMBERS MISSING ONE ──────────
// Runs silently on every page load, costs nothing if all tokens exist
try {
    $missingCount = (int)$pdo->query(
        "SELECT COUNT(*) FROM members WHERE qr_token IS NULL OR qr_token = ''"
    )->fetchColumn();

    if ($missingCount > 0) {
        $rows = $pdo->query(
            "SELECT MemberID, RegisteredOn FROM members
             WHERE qr_token IS NULL OR qr_token = ''"
        )->fetchAll();

        $updStmt = $pdo->prepare(
            "UPDATE members SET qr_token = ? WHERE MemberID = ?"
        );
        foreach ($rows as $row) {
            $token = generateTokenRaw($row['MemberID'], $row['RegisteredOn']);
            $updStmt->execute(array($token, $row['MemberID']));
        }
    }
} catch (Exception $ex) {
    // Silently skip — table may not have column yet (fresh install)
}

// ── HELPERS ──────────────────────────────────────────────────────

function e($str) {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

function generateTokenRaw($id, $registeredOn) {
    if (function_exists('openssl_random_pseudo_bytes')) {
        return bin2hex(openssl_random_pseudo_bytes(24));
    }
    return md5($id . $registeredOn . mt_rand() . microtime());
}

function generateToken() {
    if (function_exists('openssl_random_pseudo_bytes')) {
        return bin2hex(openssl_random_pseudo_bytes(24));
    }
    return md5(uniqid(mt_rand(), true));
}

function getSetting($pdo, $key) {
    $s = $pdo->prepare("SELECT SettingValue FROM settings WHERE SettingKey = ?");
    $s->execute(array($key));
    $r = $s->fetch();
    return $r ? $r['SettingValue'] : null;
}

function setSetting($pdo, $key, $value) {
    $s = $pdo->prepare(
        "INSERT INTO settings (SettingKey, SettingValue) VALUES (?,?)
         ON DUPLICATE KEY UPDATE SettingValue = VALUES(SettingValue)"
    );
    $s->execute(array($key, $value));
}

// Get today's open session, or null
function getOpenSession($pdo) {
    $today = date('Y-m-d');
    $s = $pdo->prepare(
        "SELECT * FROM sessions WHERE SessionDate = ? AND IsOpen = 1 LIMIT 1"
    );
    $s->execute(array($today));
    return $s->fetch();
}

// Get any session for today (open or closed)
function getTodaySession($pdo) {
    $today = date('Y-m-d');
    $s = $pdo->prepare(
        "SELECT * FROM sessions WHERE SessionDate = ? LIMIT 1"
    );
    $s->execute(array($today));
    return $s->fetch();
}

// Build the base URL for this installation
function baseURL() {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host     = $_SERVER['HTTP_HOST'];
    $path     = dirname(str_replace('\\', '/', $_SERVER['SCRIPT_NAME']));
    $path     = rtrim($path, '/');
    return $protocol . '://' . $host . $path;
}

function statusBadge($status) {
    if ($status === 'First Timer') return '<span class="badge badge-ft">First Timer</span>';
    if ($status === 'Alumni')      return '<span class="badge badge-al">Alumni</span>';
    return '<span class="badge badge-re">Regular</span>';
}

function avClass($status) {
    if ($status === 'First Timer') return 'av-ft';
    if ($status === 'Alumni')      return 'av-al';
    return 'av-re';
}

function avLetter($name) {
    return $name ? strtoupper(mb_substr($name, 0, 1)) : '?';
}

function modeBadge($mode) {
    if ($mode === 'online') {
        return '<span class="mode-badge mode-online">&#127760; Online</span>';
    }
    return '<span class="mode-badge mode-inperson">&#127960;&#65039; In-Person</span>';
}

// ── ACADEMIC DATA VERIFICATION + CAMPUS DROPDOWN ──────────────────
// See MANIFEST_FELLOWSHIP_SYSTEM.md Section 9.2 and the "AcademicDataVerified"
// data-correction update. Campus is now a controlled list (campuses table)
// with a free-text "Other" escape hatch, rather than free text everywhere.

function getCampuses($pdo) {
    try {
        return $pdo->query(
            "SELECT CampusName FROM campuses WHERE IsActive = 1 ORDER BY SortOrder, CampusName"
        )->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $ex) {
        return array();
    }
}

// Renders a <select> + "Other" text fallback. $idPrefix must be unique per
// form on the page (e.g. "reg", "edit", "av") so multiple copies can coexist.
function renderCampusField($pdo, $idPrefix, $currentValue) {
    $campuses = getCampuses($pdo);
    $currentValue = trim($currentValue);
    $isKnown = in_array($currentValue, $campuses, true);
    $selectId = $idPrefix . '_campus_select';
    $otherId  = $idPrefix . '_campus_other';

    $html  = '<select name="campus_select" id="' . e($selectId) . '" data-other-target="' . e($otherId) . '">';
    $html .= '<option value="">-- Select Campus --</option>';
    foreach ($campuses as $c) {
        $sel = ($c === $currentValue) ? ' selected' : '';
        $html .= '<option value="' . e($c) . '"' . $sel . '>' . e($c) . '</option>';
    }
    $otherSel = ($currentValue !== '' && !$isKnown) ? ' selected' : '';
    $html .= '<option value="__other__"' . $otherSel . '>Other (please specify)</option>';
    $html .= '</select>';
    $otherDisplay = ($currentValue !== '' && !$isKnown) ? 'block' : 'none';
    $html .= '<input type="text" name="campus_other" id="' . e($otherId) . '"'
        . ' class="campus-other-input" placeholder="Type your campus name"'
        . ' style="margin-top:8px;display:' . $otherDisplay . '"'
        . ' value="' . e(!$isKnown ? $currentValue : '') . '" autocomplete="off">';
    return $html;
}

// One shared <script> block, safe to include multiple times per page (guarded).
function campusFieldScript() {
    return '
<script>
if (!window.__campusFieldInit) {
window.__campusFieldInit = true;
document.addEventListener("change", function (e) {
    var el = e.target;
    if (!el || !el.matches || !el.matches("select[data-other-target]")) return;
    var other = document.getElementById(el.getAttribute("data-other-target"));
    if (!other) return;
    other.style.display = (el.value === "__other__") ? "block" : "none";
    if (el.value !== "__other__") other.value = "";
});
}
</script>';
}

// Resolves the posted campus_select/campus_other pair down to one string.
function resolveCampusPost() {
    $select = isset($_POST['campus_select']) ? trim($_POST['campus_select']) : '';
    if ($select === '__other__') {
        return trim(isset($_POST['campus_other']) ? $_POST['campus_other'] : '');
    }
    return $select;
}

function needsAcademicVerification($member) {
    return empty($member['AcademicDataVerified']);
}

// Shared modal markup + JS for the post-checkin academic-data follow-up.
// Include once per page; call openAcademicVerify(memberId) to show it.
function academicVerifyModalHTML($pdo) {
    $campusField = renderCampusField($pdo, 'av', '');
    ob_start();
    ?>
<style>
.av-overlay{position:fixed;inset:0;background:rgba(15,23,42,.7);
z-index:9500;display:none;align-items:center;justify-content:center;padding:16px}
.av-overlay.show{display:flex}
.av-card{background:#fff;border-radius:18px;padding:24px 20px;max-width:400px;
width:100%;max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.3)}
.av-title{font-size:17px;font-weight:900;color:#1a365d;margin-bottom:4px}
.av-sub{font-size:12px;color:#718096;margin-bottom:16px;line-height:1.5}
.av-err{display:none;background:#fed7d7;color:#742a2a;border:1px solid #feb2b2;
border-radius:10px;padding:10px 12px;font-size:12px;font-weight:700;margin-bottom:12px}
</style>
<div class="av-overlay" id="avOverlay">
    <div class="av-card">
        <div class="av-title">&#127891; Quick Academic Update</div>
        <div class="av-sub">Help us keep your program info current &mdash; takes 15 seconds. You're checked in either way.</div>
        <div class="av-err" id="avErr"></div>
        <input type="hidden" id="av_member_id" value="">
        <div class="fg-row">
            <div class="fg">
                <label>Current Year</label>
                <select id="av_year">
                    <option value="">-- Select --</option>
                    <option value="1">1st Year</option>
                    <option value="2">2nd Year</option>
                    <option value="3">3rd Year</option>
                    <option value="4">4th Year</option>
                    <option value="5">5th Year</option>
                    <option value="6">6th Year</option>
                </select>
            </div>
            <div class="fg">
                <label>Semester</label>
                <select id="av_semester">
                    <option value="">-- Select --</option>
                    <option value="1">Semester 1</option>
                    <option value="2">Semester 2</option>
                </select>
            </div>
        </div>
        <div class="fg">
            <label>Program / Course</label>
            <input type="text" id="av_program" placeholder="e.g. Computer Science" autocomplete="off">
        </div>
        <div class="fg">
            <label>Program Length (years)</label>
            <input type="number" id="av_program_length" min="1" max="8" value="3">
        </div>
        <div class="fg">
            <label>Campus</label>
            <?php echo $campusField; ?>
        </div>
        <button type="button" class="btn btn-gold btn-block" id="avSaveBtn" onclick="submitAcademicVerify()">
            &#10003;&nbsp; Save
        </button>
        <button type="button" class="btn btn-gray btn-block" style="margin-top:10px" onclick="skipAcademicVerify()">
            Later
        </button>
    </div>
</div>
<?php echo campusFieldScript(); ?>
<script>
window.openAcademicVerify = function (memberId) {
    document.getElementById('av_member_id').value = memberId;
    document.getElementById('avErr').style.display = 'none';
    document.getElementById('avOverlay').className = 'av-overlay show';
};
window.skipAcademicVerify = function () {
    document.getElementById('avOverlay').className = 'av-overlay';
};
window.submitAcademicVerify = function () {
    var memberId = document.getElementById('av_member_id').value;
    var campusSelect = document.getElementById('av_campus_select').value;
    var campusOther  = document.getElementById('av_campus_other').value;
    var body = 'member_id=' + encodeURIComponent(memberId)
        + '&current_year=' + encodeURIComponent(document.getElementById('av_year').value)
        + '&current_semester=' + encodeURIComponent(document.getElementById('av_semester').value)
        + '&program=' + encodeURIComponent(document.getElementById('av_program').value)
        + '&program_length=' + encodeURIComponent(document.getElementById('av_program_length').value)
        + '&campus_select=' + encodeURIComponent(campusSelect)
        + '&campus_other=' + encodeURIComponent(campusOther);
    var btn = document.getElementById('avSaveBtn');
    btn.disabled = true;
    fetch('verify_academic_submit.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body
    }).then(function (r) { return r.json(); })
    .then(function (d) {
        btn.disabled = false;
        if (d.ok) {
            document.getElementById('avOverlay').className = 'av-overlay';
        } else {
            var err = document.getElementById('avErr');
            err.textContent = d.msg || 'Could not save. Please try again or tap Later.';
            err.style.display = 'block';
        }
    }).catch(function () {
        btn.disabled = false;
        var err = document.getElementById('avErr');
        err.textContent = 'Network error. Please try again or tap Later.';
        err.style.display = 'block';
    });
};
</script>
    <?php
    return ob_get_clean();
}

// Shared CSS for all pages
function sharedCSS() {
    return '
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html{-webkit-text-size-adjust:100%}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;
background:#f0f4f8;color:#1a202c;min-height:100vh}
.badge{display:inline-block;padding:2px 9px;border-radius:20px;
font-size:11px;font-weight:800;margin-left:5px;vertical-align:middle}
.badge-ft{background:#fed7d7;color:#c53030}
.badge-al{background:#e9d8fd;color:#6b46c1}
.badge-re{background:#c6f6d5;color:#276749}
.mode-badge{display:inline-block;padding:2px 8px;border-radius:20px;
font-size:10px;font-weight:700;margin-left:4px;vertical-align:middle}
.mode-online{background:#ebf8ff;color:#2c5282}
.mode-inperson{background:#f0fff4;color:#276749}
.avatar{width:40px;height:40px;border-radius:50%;display:flex;
align-items:center;justify-content:center;font-weight:900;
font-size:16px;flex-shrink:0;color:#fff}
.av-ft{background:linear-gradient(135deg,#c53030,#e53e3e)}
.av-al{background:linear-gradient(135deg,#6b46c1,#9f7aea)}
.av-re{background:linear-gradient(135deg,#276749,#48bb78)}
.pill{display:inline-flex;align-items:center;gap:3px;background:#fffbeb;
border:1px solid #f6e05e;border-radius:20px;padding:2px 9px;
font-size:11px;font-weight:800;color:#b7791f;white-space:nowrap}
.wrap{padding:16px;max-width:680px;margin:0 auto}
.card{background:#fff;border-radius:14px;padding:20px;
margin-bottom:16px;box-shadow:0 2px 8px rgba(0,0,0,.07)}
.card-title{font-size:11px;font-weight:800;text-transform:uppercase;
letter-spacing:.08em;color:#a0aec0;margin-bottom:14px}
.fg{margin-bottom:14px}
.fg label{display:block;font-size:11px;font-weight:800;text-transform:uppercase;
letter-spacing:.07em;color:#718096;margin-bottom:7px}
.fg input,.fg select,.fg textarea{width:100%;padding:13px 14px;font-size:16px;
border:2px solid #e2e8f0;border-radius:10px;outline:none;background:#fff;
color:#1a202c;-webkit-appearance:none;appearance:none;transition:border-color .2s}
.fg input:focus,.fg select:focus,.fg textarea:focus{
border-color:#c9981a;box-shadow:0 0 0 3px rgba(201,152,26,.12)}
.fg select{background-image:url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'10\' height=\'6\' viewBox=\'0 0 10 6\'%3E%3Cpath fill=\'%23718096\' d=\'M0 0l5 6 5-6z\'/%3E%3C/svg%3E");
background-repeat:no-repeat;background-position:right 14px center;padding-right:36px}
.fg textarea{resize:vertical;min-height:80px}
.fg-row{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.note{font-size:12px;color:#a0aec0;margin-top:5px;font-style:italic}
.btn{display:inline-block;padding:13px 20px;border:none;border-radius:10px;
font-size:14px;font-weight:800;cursor:pointer;text-align:center;
text-decoration:none;transition:opacity .15s,transform .1s;
-webkit-tap-highlight-color:transparent}
.btn:active{opacity:.85;transform:scale(.98)}
.btn-block{display:block;width:100%}
.btn-navy{background:linear-gradient(135deg,#1a365d,#2c5282);color:#fff}
.btn-green{background:linear-gradient(135deg,#276749,#38a169);color:#fff}
.btn-gold{background:linear-gradient(135deg,#b7791f,#c9981a);color:#fff}
.btn-red{background:linear-gradient(135deg,#9b2c2c,#c53030);color:#fff}
.btn-purple{background:linear-gradient(135deg,#553c9a,#9f7aea);color:#fff}
.btn-teal{background:linear-gradient(135deg,#234e52,#2c7a7b);color:#fff}
.btn-blue{background:linear-gradient(135deg,#2c5282,#4299e1);color:#fff}
.btn-gray{background:#edf2f7;color:#4a5568}
.flash{display:flex;align-items:center;gap:10px;padding:13px 16px;
border-radius:12px;margin-bottom:16px;font-size:14px;font-weight:600}
.flash.ok{background:#c6f6d5;color:#22543d;border:1px solid #9ae6b4}
.flash.err{background:#fed7d7;color:#742a2a;border:1px solid #feb2b2}
.flash.info{background:#ebf8ff;color:#2c5282;border:1px solid #90cdf4}
.flash.warn{background:#fffbeb;color:#744210;border:1px solid #f6e05e}
.sep{border:none;border-top:2px solid #edf2f7;margin:18px 0}
.empty{text-align:center;padding:40px 20px;color:#a0aec0}
.empty-icon{font-size:36px;margin-bottom:10px}
.empty strong{display:block;font-size:15px;color:#718096;margin-bottom:6px}
</style>';
}

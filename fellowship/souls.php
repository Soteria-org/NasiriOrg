<?php
// Buffer everything so stray PHP notices never corrupt the JSON response
ob_start();
session_start();
require_once 'config.php';

$today   = date('Y-m-d');
$flash   = '';
$flashOK = true;
$isAdmin = !empty($_SESSION['fadmin']);

// ── MEMBER LOOKUP AJAX ────────────────────────────────────────────
if (isset($_GET['lookup'])) {
    ob_end_clean(); // discard any buffered output before JSON
    header('Content-Type: application/json; charset=utf-8');
    $q = trim(isset($_GET['q']) ? $_GET['q'] : '');
    if (strlen($q) < 2) { echo '[]'; exit; }
    $like = '%' . $q . '%';
    try {
        $stmt = $pdo->prepare(
            "SELECT m.MemberID, m.FullName, m.Contact, m.Campus, m.Status,
                    (SELECT COUNT(*) FROM attendance a
                     WHERE a.MemberID=m.MemberID AND a.SessionDate=?) AS CheckedInToday
             FROM members m
             WHERE m.FullName LIKE ? OR m.Contact LIKE ?
             ORDER BY m.FullName LIMIT 6"
        );
        $stmt->execute(array($today, $like, $like));
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        // Ensure CheckedInToday is an integer for JS
        foreach ($rows as &$r) {
            $r['CheckedInToday'] = (int)$r['CheckedInToday'];
        }
        unset($r);
        echo json_encode($rows);
    } catch (Exception $e) {
        echo json_encode(array());
    }
    exit;
}

// ── SAVE SOUL ─────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_soul'])) {
    $fullname = trim(isset($_POST['fullname'])  ? $_POST['fullname']  : '');
    $contact  = preg_replace('/[^0-9+]/', '', isset($_POST['contact']) ? $_POST['contact'] : '');
    $campus   = trim(isset($_POST['campus'])    ? $_POST['campus']    : '');
    $leadBy   = trim(isset($_POST['lead_by'])   ? $_POST['lead_by']   : '');
    $notes    = trim(isset($_POST['notes'])     ? $_POST['notes']     : '');
    $email    = trim(isset($_POST['email'])     ? $_POST['email']     : '');
    $memberID = (int)(isset($_POST['member_id']) ? $_POST['member_id'] : 0);

    if ($fullname === '' || strlen($fullname) < 2) {
        $flash = 'Please enter a valid full name.'; $flashOK = false;
    } else {
        $pdo->prepare(
            "INSERT INTO souls_won (FullName, Contact, Campus, SessionDate, LeadBy, Notes)
             VALUES (?,?,?,?,?,?)"
        )->execute(array($fullname, $contact, $campus, $today, $leadBy, $notes));

        // Email — only works if php.ini sendmail is configured on Windows
        // See setup.html for SMTP configuration instructions
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $displayDate = date('l, F j Y');
            $subject = 'Your New Beginning — Manifest Fellowship, ' . $displayDate;
            $body    = "Dear " . $fullname . ",\r\n\r\n"
                . "Today, " . $displayDate . ", you made one of the most important "
                . "decisions of your life. You gave your life to Christ at "
                . "Manifest Fellowship.\r\n\r\n"
                . "This email is a permanent record of that moment.\r\n\r\n"
                . "Date:     " . $displayDate . "\r\n"
                . "Location: Manifest Fellowship\r\n";
            if ($leadBy) $body .= "Led by:   " . $leadBy . "\r\n";
            if ($notes)  $body .= "Notes:    " . $notes  . "\r\n";
            $body .= "\r\nWe are so glad you are here. You are now part of this family.\r\n\r\n"
                . "With love,\r\nManifest Fellowship";
            $headers = "From: Manifest Fellowship <noreply@manifestfellowship.com>\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n";
            @mail($email, $subject, $body, $headers);
        }

        // Personalised flash message
        if ($memberID > 0) {
            $mSt = $pdo->prepare(
                "SELECT FullName, Status,
                        (SELECT COUNT(*) FROM attendance a WHERE a.MemberID=m.MemberID) AS Sessions,
                        (SELECT COUNT(*) FROM attendance a WHERE a.MemberID=m.MemberID
                         AND a.SessionDate=?) AS CheckedInToday
                 FROM members m WHERE m.MemberID=?"
            );
            $mSt->execute(array($today, $memberID));
            $mRow = $mSt->fetch();
            if ($mRow) {
                $sessWord = (int)$mRow['Sessions'] !== 1 ? 'sessions' : 'session';
                if ((int)$mRow['CheckedInToday'] > 0) {
                    $flash = 'Praise God! <strong>' . e($fullname) . '</strong> is here today '
                        . '— ' . (int)$mRow['Sessions'] . ' ' . $sessWord . ' with us '
                        . '— and has just given their life to Christ! '
                        . 'Heaven is rejoicing! &#128591;';
                } else {
                    $flash = 'Praise God! <strong>' . e($fullname) . '</strong> — a '
                        . e($mRow['Status']) . ' in our fellowship — '
                        . 'has given their life to Christ! &#128591;';
                }
            } else {
                $flash = e($fullname) . ' has been recorded. Praise God! &#128591;';
            }
        } else {
            $flash = e($fullname) . ' has been recorded. Praise God! &#128591;';
        }
        $flashOK = true;
    }
}

// ── DELETE ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['del_soul']) && $isAdmin) {
    $pdo->prepare("DELETE FROM souls_won WHERE SoulID=?")
        ->execute(array((int)$_POST['del_soul']));
    $flash = 'Record deleted.'; $flashOK = true;
}

$soulsStmt = $pdo->prepare(
    "SELECT * FROM souls_won WHERE SessionDate=? ORDER BY RegisteredOn ASC"
);
$soulsStmt->execute(array($today));
$souls = $soulsStmt->fetchAll();
$count = count($souls);
ob_end_flush(); // done buffering — flush the HTML page
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0,user-scalable=no">
<title>Souls Won — Manifest Fellowship</title>
<?php echo sharedCSS(); ?>
<style>
.hdr{background:linear-gradient(135deg,#322659 0%,#553c9a 100%);
color:#fff;padding:16px 18px;position:sticky;top:0;z-index:100;
box-shadow:0 4px 16px rgba(0,0,0,.2)}
.hdr-inner{display:flex;justify-content:space-between;align-items:center}
.hdr-title{font-size:18px;font-weight:900}
.hdr-sub{font-size:11px;opacity:.75;margin-top:3px}
.hdr-nav a{display:inline-block;color:rgba(255,255,255,.9);text-decoration:none;
font-size:12px;font-weight:700;padding:7px 11px;
background:rgba(255,255,255,.15);border-radius:8px;margin-left:8px}
.hero-count{background:linear-gradient(135deg,#322659,#553c9a);
color:#fff;padding:28px 20px;text-align:center}
.hero-num{font-size:64px;font-weight:900;line-height:1;
animation:pop .5s cubic-bezier(.34,1.56,.64,1)}
@keyframes pop{from{transform:scale(.8);opacity:0}to{transform:scale(1);opacity:1}}
.hero-lbl{font-size:14px;opacity:.85;margin-top:6px;font-weight:600}
.form-card{background:#fff;border-radius:16px;padding:22px 20px;
box-shadow:0 2px 10px rgba(0,0,0,.07);border:2px solid #d6bcfa;margin-bottom:16px}
.form-head{font-size:18px;font-weight:900;color:#322659;
margin-bottom:18px;padding-bottom:14px;border-bottom:2px solid #edf2f7}
/* Member search */
.search-lbl{font-size:11px;font-weight:800;text-transform:uppercase;
letter-spacing:.07em;color:#718096;margin-bottom:7px;display:block}
.msearch-wrap{position:relative;margin-bottom:14px}
.msearch{width:100%;padding:13px 14px;font-size:16px;
border:2px solid #e2e8f0;border-radius:10px;outline:none;
background:#fff;-webkit-appearance:none;transition:border-color .2s}
.msearch:focus{border-color:#553c9a}
.mresults{position:absolute;left:0;right:0;top:calc(100% + 4px);
background:#fff;border-radius:12px;border:1.5px solid #e8edf3;
box-shadow:0 8px 24px rgba(0,0,0,.12);z-index:60;
max-height:260px;overflow-y:auto;display:none}
.mresults.open{display:block}
.mri{display:flex;align-items:center;gap:10px;padding:12px 14px;
cursor:pointer;border-bottom:1px solid #f0f4f8;transition:background .1s;
-webkit-tap-highlight-color:transparent}
.mri:last-child{border-bottom:none}
.mri:hover,.mri:active{background:#faf5ff}
.mri-av{width:36px;height:36px;border-radius:50%;display:flex;
align-items:center;justify-content:center;font-weight:900;
font-size:15px;flex-shrink:0;color:#fff}
.av-ft{background:linear-gradient(135deg,#c53030,#e53e3e)}
.av-al{background:linear-gradient(135deg,#6b46c1,#9f7aea)}
.av-re{background:linear-gradient(135deg,#276749,#48bb78)}
.mri-name{font-weight:700;font-size:14px;color:#1a202c}
.mri-sub{font-size:12px;color:#718096;margin-top:1px}
.mri-badge{display:inline-block;padding:2px 7px;border-radius:12px;
font-size:10px;font-weight:800;margin-left:4px}
.badge-ft{background:#fed7d7;color:#c53030}
.badge-al{background:#e9d8fd;color:#6b46c1}
.badge-re{background:#c6f6d5;color:#276749}
.sel-card{background:linear-gradient(135deg,#faf5ff,#ede9fe);
border:1.5px solid #d6bcfa;border-radius:12px;
padding:12px 14px;margin-bottom:14px;
display:none;align-items:center;gap:10px}
.sel-card.show{display:flex}
.sel-name{font-weight:700;font-size:15px;color:#322659}
.sel-sub{font-size:12px;color:#718096;margin-top:2px}
.sel-checkin{display:inline-block;margin-top:4px;background:#c6f6d5;
color:#276749;padding:2px 9px;border-radius:10px;font-size:11px;font-weight:700}
.sel-clear{background:none;border:none;color:#a0aec0;
font-size:22px;cursor:pointer;margin-left:auto;padding:0;flex-shrink:0}
/* Email note */
.email-note{font-size:11px;color:#a0aec0;margin-top:4px;line-height:1.5}
/* List */
.section{background:#fff;border-radius:14px;overflow:hidden;
margin-bottom:16px;box-shadow:0 2px 8px rgba(0,0,0,.07)}
.sec-hdr{padding:13px 16px;background:#f7fafc;
border-bottom:1px solid #e8edf3;font-size:12px;font-weight:800;
text-transform:uppercase;letter-spacing:.07em;color:#718096}
.soul-row{display:flex;align-items:flex-start;gap:12px;
padding:14px 16px;border-bottom:1px solid #f0f4f8}
.soul-row:last-child{border-bottom:none}
.soul-av{width:44px;height:44px;border-radius:50%;
background:linear-gradient(135deg,#322659,#9f7aea);color:#fff;
display:flex;align-items:center;justify-content:center;
font-weight:900;font-size:18px;flex-shrink:0}
.soul-body{flex:1;min-width:0}
.soul-name{font-weight:700;font-size:15px;color:#1a202c}
.soul-sub{font-size:12px;color:#718096;margin-top:2px}
.soul-note{font-size:12px;color:#553c9a;margin-top:4px;font-style:italic}
.soul-time{font-size:11px;color:#a0aec0;font-weight:600;white-space:nowrap}
.del-btn{padding:5px 10px;background:#fff5f5;color:#c53030;
border:1.5px solid #fed7d7;border-radius:8px;
font-size:11px;font-weight:800;cursor:pointer}
</style>
</head>
<body>

<header class="hdr">
    <div class="hdr-inner">
        <div>
            <div class="hdr-title">&#128591; Souls Won</div>
            <div class="hdr-sub"><?php echo date('l, F j Y'); ?></div>
        </div>
        <nav class="hdr-nav">
            <a href="index.php">&#8592; Check-In</a>
            <?php if ($isAdmin) echo '<a href="admin.php">&#128274;</a>'; ?>
        </nav>
    </div>
</header>

<div class="hero-count">
    <div class="hero-num"><?php echo $count; ?></div>
    <div class="hero-lbl">Soul<?php echo $count !== 1 ? 's' : ''; ?> recorded today</div>
</div>

<div class="wrap" style="margin-top:16px">

    <?php if ($flash !== '') { ?>
    <div class="flash <?php echo $flashOK ? 'ok' : 'err'; ?>"
         style="align-items:flex-start;font-size:15px;line-height:1.6">
        <span style="flex-shrink:0;font-size:20px">
            <?php echo $flashOK ? '&#128591;' : '&#9888;'; ?>
        </span>
        <span><?php echo $flash; ?></span>
    </div>
    <?php } ?>

    <div class="form-card">
        <div class="form-head">&#10010; Record a Soul Won</div>
        <form method="POST" id="soulForm">
            <input type="hidden" name="save_soul" value="1">
            <input type="hidden" name="member_id" id="hidMemberID" value="0">

            <!-- Member search -->
            <div class="msearch-wrap">
                <span class="search-lbl">Already in our database? Search first (optional)</span>
                <input type="text" class="msearch" id="memberSearch"
                       placeholder="Search name or phone to pre-fill..."
                       autocomplete="off" autocorrect="off"
                       autocapitalize="off" spellcheck="false">
                <div class="mresults" id="memberResults"></div>
            </div>

            <!-- Selected member pill -->
            <div class="sel-card" id="selCard">
                <div class="mri-av av-re" id="selAv">?</div>
                <div style="flex:1;min-width:0">
                    <div class="sel-name" id="selName"></div>
                    <div class="sel-sub"  id="selSub"></div>
                    <span class="sel-checkin" id="selCheckin" style="display:none">
                        &#10003; Checked in today — they are here!
                    </span>
                </div>
                <button type="button" class="sel-clear" onclick="clearMember()">&#10005;</button>
            </div>

            <div class="fg">
                <label>Full Name *</label>
                <input type="text" name="fullname" id="soulName" required
                       placeholder="e.g. Abena Mensah"
                       autocomplete="off" autocorrect="off">
            </div>

            <div class="fg-row">
                <div class="fg">
                    <label>Phone (optional)</label>
                    <input type="tel" name="contact" id="soulContact"
                           placeholder="0241234567" autocomplete="off">
                </div>
                <div class="fg">
                    <label>Campus (optional)</label>
                    <input type="text" name="campus" id="soulCampus"
                           placeholder="e.g. Main Campus" autocomplete="off">
                </div>
            </div>

            <div class="fg">
                <label>Email — sends a personal salvation record (optional)</label>
                <input type="email" name="email"
                       placeholder="e.g. abena@email.com" autocomplete="off">
                <div class="email-note">
                    &#9432; Email delivery requires SMTP configuration in php.ini on Windows.
                    The salvation record is always saved in the database regardless.
                </div>
            </div>

            <div class="fg">
                <label>Led to Christ by</label>
                <input type="text" name="lead_by"
                       placeholder="Team member's name" autocomplete="off">
            </div>

            <div class="fg">
                <label>Notes (optional)</label>
                <textarea name="notes" placeholder="Any additional notes&hellip;"></textarea>
            </div>

            <hr class="sep">
            <button type="submit" class="btn btn-purple btn-block">
                &#128591;&nbsp; Record Soul Won
            </button>
        </form>
    </div>

    <!-- Today's list -->
    <div class="section">
        <div class="sec-hdr">&#10022; Today &mdash; <?php echo $count; ?></div>
        <?php if ($count === 0) { ?>
        <div class="empty" style="padding:40px 20px">
            <div class="empty-icon">&#128591;</div>
            <strong>No souls recorded yet today</strong>
            <p>Use the form above when someone gives their life to Christ.</p>
        </div>
        <?php } else {
            $num = 1;
            foreach ($souls as $s) {
                $sub = array();
                if ($s['Contact']) $sub[] = e($s['Contact']);
                if ($s['Campus'])  $sub[] = e($s['Campus']);
                if ($s['LeadBy'])  $sub[] = 'Led by: ' . e($s['LeadBy']);
        ?>
        <div class="soul-row">
            <div class="soul-av"><?php echo $num; ?></div>
            <div class="soul-body">
                <div class="soul-name"><?php echo e($s['FullName']); ?></div>
                <?php if (!empty($sub)) { ?>
                <div class="soul-sub"><?php echo implode(' &middot; ', $sub); ?></div>
                <?php } ?>
                <?php if ($s['Notes']) { ?>
                <div class="soul-note">&ldquo;<?php echo e($s['Notes']); ?>&rdquo;</div>
                <?php } ?>
            </div>
            <div style="display:flex;flex-direction:column;
                        align-items:flex-end;gap:6px;flex-shrink:0">
                <span class="soul-time">
                    <?php echo date('g:ia', strtotime($s['RegisteredOn'])); ?>
                </span>
                <?php if ($isAdmin) { ?>
                <form method="POST" onsubmit="return confirm('Delete this record?')">
                    <input type="hidden" name="del_soul"
                           value="<?php echo (int)$s['SoulID']; ?>">
                    <button type="submit" class="del-btn">&#128465;</button>
                </form>
                <?php } ?>
            </div>
        </div>
        <?php $num++; } } ?>
    </div>

</div>

<script>
(function() {
    var searchInput = document.getElementById('memberSearch');
    var resultsDiv  = document.getElementById('memberResults');
    var selCard     = document.getElementById('selCard');
    var hidID       = document.getElementById('hidMemberID');
    var soulName    = document.getElementById('soulName');
    var soulContact = document.getElementById('soulContact');
    var soulCampus  = document.getElementById('soulCampus');
    var selAv       = document.getElementById('selAv');
    var selNameEl   = document.getElementById('selName');
    var selSubEl    = document.getElementById('selSub');
    var selCheckin  = document.getElementById('selCheckin');
    var timer;

    // Input listener
    searchInput.addEventListener('input', function() {
        clearTimeout(timer);
        var q = this.value.trim();
        if (q.length < 2) { closeResults(); return; }
        timer = setTimeout(function() {
            fetch('souls.php?lookup=1&q=' + encodeURIComponent(q))
                .then(function(r) {
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    return r.json();
                })
                .then(function(data) {
                    if (Array.isArray(data)) renderResults(data);
                    else closeResults();
                })
                .catch(function(err) {
                    closeResults();
                });
        }, 300);
    });

    // Close results when clicking elsewhere
    document.addEventListener('click', function(e) {
        if (!resultsDiv.contains(e.target) && e.target !== searchInput) {
            closeResults();
        }
    });

    function renderResults(data) {
        if (data.length === 0) {
            resultsDiv.innerHTML = '<div style="padding:14px;font-size:13px;color:#718096;text-align:center">No member found</div>';
            resultsDiv.className = 'mresults open';
            return;
        }
        var html = '';
        for (var i = 0; i < data.length; i++) {
            var m = data[i];
            var avCls = m.Status === 'First Timer' ? 'av-ft'
                      : (m.Status === 'Alumni' ? 'av-al' : 'av-re');
            var bCls  = m.Status === 'First Timer' ? 'badge-ft'
                      : (m.Status === 'Alumni' ? 'badge-al' : 'badge-re');
            var checkedTag = m.CheckedInToday > 0
                ? '<div style="display:inline-block;margin-top:3px;background:#c6f6d5;color:#276749;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:700">&#10003; Checked in today</div>'
                : '';

            // Use data attributes to avoid inline JS quoting issues
            html += '<div class="mri" '
                + 'data-id="'      + m.MemberID + '" '
                + 'data-name="'    + esc(m.FullName) + '" '
                + 'data-contact="' + esc(m.Contact || '') + '" '
                + 'data-campus="'  + esc(m.Campus  || '') + '" '
                + 'data-status="'  + esc(m.Status) + '" '
                + 'data-in="'      + m.CheckedInToday + '">'
                + '<div class="mri-av ' + avCls + '">'
                + esc(m.FullName.charAt(0).toUpperCase()) + '</div>'
                + '<div style="flex:1;min-width:0">'
                + '<div class="mri-name">' + esc(m.FullName)
                + '<span class="mri-badge ' + bCls + '">' + esc(m.Status) + '</span></div>'
                + '<div class="mri-sub">' + esc(m.Contact || '')
                + (m.Campus ? ' &middot; ' + esc(m.Campus) : '') + '</div>'
                + checkedTag
                + '</div></div>';
        }
        resultsDiv.innerHTML = html;
        resultsDiv.className = 'mresults open';

        // Attach click handlers via event delegation on each item
        var items = resultsDiv.querySelectorAll('.mri');
        for (var j = 0; j < items.length; j++) {
            items[j].addEventListener('click', function() {
                var el = this;
                selectMember(
                    el.getAttribute('data-id'),
                    el.getAttribute('data-name'),
                    el.getAttribute('data-contact'),
                    el.getAttribute('data-campus'),
                    el.getAttribute('data-status'),
                    el.getAttribute('data-in')
                );
            });
        }
    }

    function selectMember(id, name, contact, campus, status, checkedIn) {
        hidID.value        = id;
        soulName.value     = name;
        soulContact.value  = contact || '';
        soulCampus.value   = campus  || '';

        var avCls = status === 'First Timer' ? 'av-ft'
                  : (status === 'Alumni' ? 'av-al' : 'av-re');
        selAv.className = 'mri-av ' + avCls;
        selAv.textContent = name ? name.charAt(0).toUpperCase() : '?';
        selNameEl.textContent = name;

        var sub = '';
        if (contact) sub += contact;
        if (campus)  sub += (sub ? ' · ' : '') + campus;
        sub += (sub ? ' · ' : '') + status;
        selSubEl.textContent = sub;

        if (parseInt(checkedIn, 10) > 0) {
            selCheckin.style.display = 'inline-block';
        } else {
            selCheckin.style.display = 'none';
        }

        selCard.className = 'sel-card show';
        searchInput.value = '';
        closeResults();
        // Focus next field
        document.getElementById('soulName').focus();
    }

    window.clearMember = function() {
        hidID.value        = 0;
        soulName.value     = '';
        soulContact.value  = '';
        soulCampus.value   = '';
        selCard.className  = 'sel-card';
        selCheckin.style.display = 'none';
    };

    function closeResults() {
        resultsDiv.className = 'mresults';
        resultsDiv.innerHTML = '';
    }

    function esc(s) {
        if (!s) return '';
        return String(s)
            .replace(/&/g,'&amp;').replace(/</g,'&lt;')
            .replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
    }
}());
</script>
</body>
</html>

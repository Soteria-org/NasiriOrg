<?php
session_start();
require_once 'config.php';

if (empty($_SESSION['fadmin'])) {
    header('Location: admin.php');
    exit;
}

$msg = '';
$err = '';

// Create a new term (or reuse an existing one with the same label)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_term'])) {
    $label = trim(isset($_POST['term_label']) ? $_POST['term_label'] : '');
    if ($label === '') {
        $err = 'Please enter a term label, e.g. "2025/2026 — Semester 1".';
    } else {
        $pdo->prepare("INSERT IGNORE INTO terms (TermLabel) VALUES (?)")->execute(array($label));
        $msg = 'Term ready. Take a snapshot below whenever you want a data point for it.';
    }
}

// Capture (or refresh) a snapshot for a term — replaces any prior
// snapshot rows for that term so each term shows one current picture.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['snapshot_term'])) {
    $termId = (int)$_POST['snapshot_term'];
    $tSt = $pdo->prepare("SELECT TermID, TermLabel FROM terms WHERE TermID = ?");
    $tSt->execute(array($termId));
    $term = $tSt->fetch();
    if (!$term) {
        $err = 'Term not found.';
    } else {
        try {
            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM term_snapshots WHERE TermID = ?")->execute(array($termId));

            $rows = $pdo->query(
                "SELECT
                    CASE WHEN Campus = '' OR Campus IS NULL THEN 'Unspecified' ELSE Campus END AS Campus,
                    CurrentYearNum,
                    COUNT(*) AS MemberCount
                 FROM members
                 GROUP BY Campus, CurrentYearNum"
            )->fetchAll();

            $ins = $pdo->prepare(
                "INSERT INTO term_snapshots (TermID, Campus, CurrentYearNum, MemberCount)
                 VALUES (?,?,?,?)"
            );
            foreach ($rows as $r) {
                $ins->execute(array($termId, $r['Campus'], $r['CurrentYearNum'], (int)$r['MemberCount']));
            }
            $pdo->commit();
            $msg = 'Snapshot captured for "' . $term['TermLabel'] . '".';
        } catch (PDOException $ex) {
            $pdo->rollBack();
            $err = 'Could not capture snapshot. Please try again.';
        }
    }
}

$terms = $pdo->query(
    "SELECT t.TermID, t.TermLabel, t.CreatedAt,
            (SELECT COUNT(*) FROM term_snapshots ts WHERE ts.TermID = t.TermID) AS RowCount,
            (SELECT COALESCE(SUM(MemberCount),0) FROM term_snapshots ts WHERE ts.TermID = t.TermID) AS TotalMembers,
            (SELECT MAX(SnapshotAt) FROM term_snapshots ts WHERE ts.TermID = t.TermID) AS LastSnapshotAt
     FROM terms t ORDER BY t.CreatedAt ASC"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0">
<title>Terms &amp; Snapshots — Manifest Fellowship</title>
<?php echo sharedCSS(); ?>
<style>
.hdr{background:linear-gradient(135deg,#1a365d,#2a4a7f);color:#fff;padding:16px 18px;
display:flex;justify-content:space-between;align-items:center;position:sticky;top:0;z-index:100;
box-shadow:0 4px 16px rgba(0,0,0,.25)}
.hdr-title{font-size:17px;font-weight:900}
.hdr-nav a{display:inline-block;color:rgba(255,255,255,.9);text-decoration:none;
font-size:12px;font-weight:700;padding:7px 11px;background:rgba(255,255,255,.15);
border-radius:8px;margin-left:8px}
.trow{display:flex;justify-content:space-between;align-items:center;
padding:14px 0;border-bottom:1px solid #f0f4f8;gap:12px}
.trow:last-child{border-bottom:none}
.trow-label{font-weight:800;font-size:14px;color:#1a202c}
.trow-sub{font-size:12px;color:#718096;margin-top:3px}
.trow-btn{flex-shrink:0;padding:9px 14px;font-size:12px;font-weight:800;
border-radius:9px;border:none;cursor:pointer;background:linear-gradient(135deg,#2c5282,#4299e1);
color:#fff;white-space:nowrap}
</style>
</head>
<body>

<header class="hdr">
    <div class="hdr-title">&#128203; Terms &amp; Snapshots</div>
    <nav class="hdr-nav">
        <a href="admin.php">&#8592; Admin</a>
        <a href="report_trajectory.php">&#128202; Trajectory</a>
    </nav>
</header>

<div class="wrap">

    <?php if ($msg !== '') { ?><div class="flash ok">&#10003; <?php echo e($msg); ?></div><?php } ?>
    <?php if ($err !== '') { ?><div class="flash err">&#9888; <?php echo e($err); ?></div><?php } ?>

    <div class="card">
        <div class="card-title">&#10133; New Term</div>
        <p style="font-size:13px;color:#718096;margin-bottom:14px;line-height:1.6">
            Give this term a label, e.g. <strong>2025/2026 &mdash; Semester 1</strong>.
            This is deliberately lightweight &mdash; it does not auto-promote anyone's
            year or semester, it just labels a point in time to snapshot against.
        </p>
        <form method="POST" class="sess-form">
            <input type="hidden" name="create_term" value="1">
            <div class="fg">
                <input type="text" name="term_label" placeholder="e.g. 2025/2026 — Semester 1" required
                       style="width:100%;padding:13px 14px;font-size:15px;border:2px solid #e2e8f0;
                       border-radius:10px;outline:none">
            </div>
            <button type="submit" class="btn btn-navy btn-block">Create / Reuse Term</button>
        </form>
    </div>

    <div class="card">
        <div class="card-title">&#128202; Terms (<?php echo count($terms); ?>)</div>
        <?php if (empty($terms)) { ?>
        <div class="empty">
            <div class="empty-icon">&#128203;</div>
            <strong>No terms yet</strong>
            Create one above, then capture a snapshot to give the trajectory report its first data point.
        </div>
        <?php } else { foreach ($terms as $t) { ?>
        <div class="trow">
            <div style="flex:1;min-width:0">
                <div class="trow-label"><?php echo e($t['TermLabel']); ?></div>
                <div class="trow-sub">
                    <?php if ($t['LastSnapshotAt']) { ?>
                        <?php echo (int)$t['TotalMembers']; ?> members captured &middot;
                        last snapshot <?php echo date('M j, Y g:ia', strtotime($t['LastSnapshotAt'])); ?>
                    <?php } else { ?>
                        No snapshot captured yet
                    <?php } ?>
                </div>
            </div>
            <form method="POST" onsubmit="return confirm('Capture a fresh snapshot for &quot;<?php echo e($t['TermLabel']); ?>&quot; using today&rsquo;s member data? This replaces any previous snapshot for this term.');">
                <input type="hidden" name="snapshot_term" value="<?php echo (int)$t['TermID']; ?>">
                <button type="submit" class="trow-btn">
                    &#128248;&nbsp; <?php echo $t['LastSnapshotAt'] ? 'Refresh Snapshot' : 'Take Snapshot'; ?>
                </button>
            </form>
        </div>
        <?php } } ?>
    </div>

</div>
</body>
</html>

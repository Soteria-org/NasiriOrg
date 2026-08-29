<?php
session_start();
require_once 'config.php';

if (empty($_SESSION['fadmin'])) {
    header('Location: admin.php');
    exit;
}

$terms = $pdo->query(
    "SELECT TermID, TermLabel, CreatedAt FROM terms ORDER BY CreatedAt ASC"
)->fetchAll();

$snapshots = $pdo->query(
    "SELECT TermID, Campus, CurrentYearNum, MemberCount FROM term_snapshots"
)->fetchAll();

$termIndex = array(); // TermID => 0-based position
foreach ($terms as $i => $t) { $termIndex[$t['TermID']] = $i; }
$termCount  = count($terms);
$termLabels = array();
foreach ($terms as $t) { $termLabels[] = $t['TermLabel']; }

// By campus: campus => [value at each term index]
$byCampus = array();
// By year: "1st Year".."6th Year"/"Unknown" => [value at each term index]
$byYear = array();
$yearNames = array(1=>'1st Year',2=>'2nd Year',3=>'3rd Year',4=>'4th Year',5=>'5th Year',6=>'6th Year');

foreach ($snapshots as $s) {
    if (!isset($termIndex[$s['TermID']])) continue;
    $idx = $termIndex[$s['TermID']];

    $campus = $s['Campus'] !== '' ? $s['Campus'] : 'Unspecified';
    if (!isset($byCampus[$campus])) $byCampus[$campus] = array_fill(0, $termCount, 0);
    $byCampus[$campus][$idx] += (int)$s['MemberCount'];

    $yLabel = isset($yearNames[(int)$s['CurrentYearNum']]) ? $yearNames[(int)$s['CurrentYearNum']] : 'Unknown';
    if (!isset($byYear[$yLabel])) $byYear[$yLabel] = array_fill(0, $termCount, 0);
    $byYear[$yLabel][$idx] += (int)$s['MemberCount'];
}

// Order year series naturally, "Unknown" last
$yearOrder = array('1st Year','2nd Year','3rd Year','4th Year','5th Year','6th Year','Unknown');
$byYearOrdered = array();
foreach ($yearOrder as $y) { if (isset($byYear[$y])) $byYearOrdered[$y] = $byYear[$y]; }

// Keep the campuses with the most current members near the top of the legend
uasort($byCampus, function ($a, $b) { return end($b) <=> end($a); });

$palette = array('#1a365d','#c9981a','#276749','#9f7aea','#c53030','#2c5282',
                  '#b7791f','#553c9a','#38a169','#e53e3e','#234e52','#805ad5',
                  '#dd6b20','#3182ce','#718096');

function renderTrendSVG($seriesMap, $termLabels, $yAxisLabel) {
    $termCount = count($termLabels);
    if ($termCount === 0 || empty($seriesMap)) {
        return '<div class="empty"><div class="empty-icon">&#128202;</div>'
            . '<strong>Not enough data yet</strong>Capture at least one term snapshot on the Terms page.</div>';
    }

    $w = 720; $h = 320; $padL = 40; $padR = 16; $padT = 16; $padB = $termCount > 1 ? 56 : 40;
    $plotW = $w - $padL - $padR; $plotH = $h - $padT - $padB;

    $max = 1;
    foreach ($seriesMap as $vals) { foreach ($vals as $v) { if ($v > $max) $max = $v; } }
    $niceMax = ceil($max / 5) * 5; if ($niceMax < 1) $niceMax = 5;

    $xStep = $termCount > 1 ? $plotW / ($termCount - 1) : 0;

    $svg  = '<svg viewBox="0 0 ' . $w . ' ' . $h . '" style="width:100%;height:auto;font-family:inherit">';

    // Gridlines + y labels
    for ($g = 0; $g <= 5; $g++) {
        $val = $niceMax * $g / 5;
        $y = $padT + $plotH - ($plotH * $g / 5);
        $svg .= '<line x1="' . $padL . '" y1="' . $y . '" x2="' . ($w - $padR) . '" y2="' . $y
            . '" stroke="#edf2f7" stroke-width="1"/>';
        $svg .= '<text x="' . ($padL - 8) . '" y="' . ($y + 4) . '" font-size="10" fill="#a0aec0" text-anchor="end">'
            . (int)round($val) . '</text>';
    }

    // X labels
    foreach ($termLabels as $i => $label) {
        $x = $padL + ($xStep * $i);
        $short = strlen($label) > 14 ? mb_substr($label, 0, 13) . '…' : $label;
        $svg .= '<text x="' . $x . '" y="' . ($h - padBLabelY($padB)) . '" font-size="10" fill="#718096"'
            . ' text-anchor="middle" transform="rotate(0 ' . $x . ' ' . ($h - padBLabelY($padB)) . ')">'
            . htmlspecialchars($short) . '</text>';
    }

    $colors = array('#1a365d','#c9981a','#276749','#9f7aea','#c53030','#2c5282',
                     '#b7791f','#553c9a','#38a169','#e53e3e','#234e52','#805ad5',
                     '#dd6b20','#3182ce','#718096');
    $ci = 0;
    $legend = '';
    foreach ($seriesMap as $name => $vals) {
        $color = $colors[$ci % count($colors)];
        $ci++;
        $points = array();
        foreach ($vals as $i => $v) {
            $x = $padL + ($xStep * $i);
            $y = $padT + $plotH - ($plotH * min($v, $niceMax) / $niceMax);
            $points[] = $x . ',' . $y;
        }
        if ($termCount === 1) {
            $x = $padL; $y = $padT + $plotH - ($plotH * min($vals[0], $niceMax) / $niceMax);
            $svg .= '<circle cx="' . $x . '" cy="' . $y . '" r="4" fill="' . $color . '"/>';
        } else {
            $svg .= '<polyline points="' . implode(' ', $points) . '" fill="none" stroke="' . $color
                . '" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>';
            foreach ($vals as $i => $v) {
                $x = $padL + ($xStep * $i);
                $y = $padT + $plotH - ($plotH * min($v, $niceMax) / $niceMax);
                $svg .= '<circle cx="' . $x . '" cy="' . $y . '" r="3" fill="' . $color . '"/>';
            }
        }
        $legend .= '<span style="display:inline-flex;align-items:center;gap:5px;margin:3px 10px 3px 0;font-size:12px;color:#4a5568">'
            . '<span style="width:10px;height:10px;border-radius:50%;background:' . $color . ';display:inline-block"></span>'
            . htmlspecialchars($name) . '</span>';
    }

    $svg .= '</svg>';
    return $svg . '<div style="margin-top:10px">' . $legend . '</div>';
}

function padBLabelY($padB) { return max(10, $padB - 40); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0">
<title>Trajectory Report — Manifest Fellowship</title>
<?php echo sharedCSS(); ?>
<style>
.hdr{background:linear-gradient(135deg,#1a365d,#2a4a7f);color:#fff;padding:16px 18px;
display:flex;justify-content:space-between;align-items:center;position:sticky;top:0;z-index:100;
box-shadow:0 4px 16px rgba(0,0,0,.25)}
.hdr-title{font-size:17px;font-weight:900}
.hdr-nav a{display:inline-block;color:rgba(255,255,255,.9);text-decoration:none;
font-size:12px;font-weight:700;padding:7px 11px;background:rgba(255,255,255,.15);
border-radius:8px;margin-left:8px}
</style>
</head>
<body>

<header class="hdr">
    <div class="hdr-title">&#128202; Fellowship Trajectory</div>
    <nav class="hdr-nav">
        <a href="admin.php">&#8592; Admin</a>
        <a href="terms.php">&#128203; Terms</a>
    </nav>
</header>

<div class="wrap">

    <?php if ($termCount === 0) { ?>
    <div class="card">
        <div class="empty">
            <div class="empty-icon">&#128202;</div>
            <strong>No terms yet</strong>
            Go to <a href="terms.php">Terms &amp; Snapshots</a> to create a term and capture your first snapshot.
        </div>
    </div>
    <?php } else { ?>

    <div class="card" style="border-top:4px solid #1a365d">
        <div class="card-title">&#127968; Total Members Per Campus, Across Terms</div>
        <?php echo renderTrendSVG($byCampus, $termLabels, 'Members'); ?>
    </div>

    <div class="card" style="border-top:4px solid #c9981a">
        <div class="card-title">&#127891; Total Members Per Year, Across Terms</div>
        <p style="font-size:12px;color:#a0aec0;margin-bottom:10px">
            "Unknown" is members whose academic data isn't verified yet &mdash;
            it shrinks as more members go through the post-check-in prompt.
        </p>
        <?php echo renderTrendSVG($byYearOrdered, $termLabels, 'Members'); ?>
    </div>

    <div class="card">
        <div class="card-title">&#128203; Terms Included</div>
        <?php foreach ($terms as $t) { ?>
        <div class="hrow">
            <div class="hrow-date"><?php echo e($t['TermLabel']); ?></div>
            <div style="font-size:11px;color:#a0aec0"><?php echo date('M j, Y', strtotime($t['CreatedAt'])); ?></div>
        </div>
        <?php } ?>
    </div>

    <?php } ?>

</div>
</body>
</html>

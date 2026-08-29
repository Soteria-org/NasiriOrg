<?php
ob_start();
session_start();
require_once 'config.php';

if (empty($_SESSION['fadmin'])) {
    header('Location: admin.php');
    exit;
}

$id = (int)(isset($_GET['id']) ? $_GET['id'] : (isset($_POST['id']) ? $_POST['id'] : 0));
if ($id <= 0) { header('Location: admin.php'); exit; }

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save'])) {
    $fullname  = trim(isset($_POST['fullname'])      ? $_POST['fullname']      : '');
    $contact   = preg_replace('/[^0-9+]/', '', isset($_POST['contact']) ? $_POST['contact'] : '');
    $campus    = resolveCampusPost();
    $residence = trim(isset($_POST['residence'])     ? $_POST['residence']     : '');
    $course    = trim(isset($_POST['course'])        ? $_POST['course']        : '');
    $acYear    = trim(isset($_POST['academic_year']) ? $_POST['academic_year'] : '');
    $status    = trim(isset($_POST['status'])        ? $_POST['status']        : 'Regular');
    $consent   = isset($_POST['consent'])            ? 1 : 0;
    $curYear   = isset($_POST['current_year'])     ? (int)$_POST['current_year']     : 0;
    $curSem    = isset($_POST['current_semester']) ? (int)$_POST['current_semester'] : 0;
    $progLen   = isset($_POST['program_length'])   ? (int)$_POST['program_length']   : 0;

    $curYear = ($curYear >= 1 && $curYear <= 6) ? $curYear : null;
    $curSem  = ($curSem === 1 || $curSem === 2) ? $curSem : null;
    $progLen = ($progLen >= 1 && $progLen <= 8) ? $progLen : null;

    $allowed = array('First Timer','Regular','Alumni');
    if (!in_array($status, $allowed)) { $status = 'Regular'; }

    if ($fullname === '' || strlen($fullname) < 2) {
        $error = 'Please enter a valid full name.';
    } elseif (strlen($contact) < 10) {
        $error = 'Phone number must be at least 10 digits.';
    } else {
        $dup = $pdo->prepare(
            "SELECT MemberID FROM members WHERE Contact = ? AND MemberID != ?"
        );
        $dup->execute(array($contact, $id));
        if ($dup->fetch()) {
            $error = 'That phone number is already registered to another member.';
        } else {
            // An admin explicitly reviewing and saving this member's
            // record counts as verifying their academic data.
            $pdo->prepare(
                "UPDATE members
                 SET FullName=?,Contact=?,Campus=?,Residence=?,
                     Course=?,AcademicYear=?,Status=?,Consent=?,
                     CurrentYearNum=?,CurrentSemesterNum=?,ProgramLengthYears=?,
                     AcademicDataVerified=1
                 WHERE MemberID=?"
            )->execute(array($fullname,$contact,$campus,$residence,$course,$acYear,$status,$consent,
                $curYear,$curSem,$progLen,$id));
            header('Location: member.php?id=' . $id . '&ok=' . urlencode('Details updated successfully.'));
            exit;
        }
    }
}

$mSt = $pdo->prepare("SELECT * FROM members WHERE MemberID = ?");
$mSt->execute(array($id));
$member = $mSt->fetch();
if (!$member) { header('Location: admin.php'); exit; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,maximum-scale=1.0">
<title>Edit — <?php echo e($member['FullName']); ?></title>
<?php echo sharedCSS(); ?>
<style>
.hdr{background:linear-gradient(135deg,#63171b 0%,#9b2c2c 100%);
color:#fff;padding:16px 18px;display:flex;justify-content:space-between;
align-items:center;position:sticky;top:0;z-index:100;
box-shadow:0 4px 16px rgba(0,0,0,.25)}
.hdr-title{font-size:17px;font-weight:900}
.hdr-nav a{display:inline-block;color:rgba(255,255,255,.9);
text-decoration:none;font-size:12px;font-weight:700;
padding:7px 11px;background:rgba(255,255,255,.15);
border-radius:8px;margin-left:8px}
.edit-card{background:#fff;border-radius:16px;padding:22px 20px;
box-shadow:0 2px 10px rgba(0,0,0,.07);border-top:4px solid #c9981a}
.edit-head{font-size:18px;font-weight:900;color:#1a365d;
margin-bottom:18px;padding-bottom:14px;border-bottom:2px solid #edf2f7;
display:flex;align-items:center;gap:10px}
.consent-row{display:flex;align-items:flex-start;gap:12px;
padding:14px;background:#f0fff4;border:2px solid #9ae6b4;
border-radius:12px;cursor:pointer}
.consent-row input[type=checkbox]{width:22px;height:22px;flex-shrink:0;
accent-color:#276749;margin-top:1px}
.consent-txt{font-size:13px;color:#2d3748;line-height:1.55}
</style>
</head>
<body>

<header class="hdr">
    <div class="hdr-title">&#9998; Edit Member</div>
    <nav class="hdr-nav">
        <a href="member.php?id=<?php echo $id; ?>">&#8592; Profile</a>
        <a href="admin.php">Admin</a>
    </nav>
</header>

<div class="wrap">

    <?php if ($error !== '') { ?>
    <div class="flash err">&#9888; <?php echo e($error); ?></div>
    <?php } ?>

    <div class="edit-card">
        <div class="edit-head">
            <div class="avatar <?php echo avClass($member['Status']); ?>">
                <?php echo avLetter($member['FullName']); ?>
            </div>
            Editing <?php echo e($member['FullName']); ?>
        </div>

        <?php if (empty($member['AcademicDataVerified'])) { ?>
        <div class="flash warn" style="margin-bottom:14px">
            &#9888; Academic data not yet verified for this member. Saving this form will mark it verified.
        </div>
        <?php } else { ?>
        <div class="flash ok" style="margin-bottom:14px">&#10003; Academic data verified.</div>
        <?php } ?>

        <form method="POST">
            <input type="hidden" name="id"   value="<?php echo $id; ?>">
            <input type="hidden" name="save" value="1">

            <div class="fg">
                <label>Full Name *</label>
                <input type="text" name="fullname" required
                       value="<?php echo e($member['FullName']); ?>"
                       autocomplete="off" autocorrect="off">
            </div>

            <div class="fg">
                <label>Phone Number *</label>
                <input type="tel" name="contact" required
                       value="<?php echo e($member['Contact']); ?>"
                       autocomplete="off">
                <div class="note">Changing the number updates their identity. Double-check before saving.</div>
            </div>

            <div class="fg">
                <label>Campus</label>
                <?php echo renderCampusField($pdo, 'edit', $member['Campus']); ?>
            </div>

            <div class="fg">
                <label>Residence / Hall</label>
                <input type="text" name="residence"
                       value="<?php echo e($member['Residence']); ?>"
                       placeholder="e.g. Commonwealth Hall" autocomplete="off">
            </div>

            <div class="fg">
                <label>Course / Programme</label>
                <input type="text" name="course"
                       value="<?php echo e($member['Course']); ?>"
                       placeholder="e.g. Computer Science"
                       autocomplete="off" autocorrect="off">
            </div>

            <div class="fg-row">
                <div class="fg">
                    <label>Academic Year</label>
                    <select name="academic_year">
                        <option value="">-- Select --</option>
                        <?php
                        $years = array('1st Year','2nd Year','3rd Year','4th Year','Postgrad','Graduated','N/A');
                        foreach ($years as $y) {
                            $sel = ($member['AcademicYear'] === $y) ? ' selected' : '';
                            echo '<option value="' . e($y) . '"' . $sel . '>' . e($y) . '</option>';
                        }
                        ?>
                    </select>
                </div>
                <div class="fg">
                    <label>Status *</label>
                    <select name="status" required>
                        <?php
                        foreach (array('First Timer','Regular','Alumni') as $s) {
                            $sel = ($member['Status'] === $s) ? ' selected' : '';
                            echo '<option value="' . e($s) . '"' . $sel . '>' . e($s) . '</option>';
                        }
                        ?>
                    </select>
                </div>
            </div>

            <div class="fg-row">
                <div class="fg">
                    <label>Current Year</label>
                    <select name="current_year">
                        <option value="">-- Unknown --</option>
                        <?php
                        for ($y = 1; $y <= 6; $y++) {
                            $sel = ((int)$member['CurrentYearNum'] === $y) ? ' selected' : '';
                            echo '<option value="' . $y . '"' . $sel . '>' . $y . (($y===1)?'st':(($y===2)?'nd':(($y===3)?'rd':'th'))) . ' Year</option>';
                        }
                        ?>
                    </select>
                </div>
                <div class="fg">
                    <label>Semester</label>
                    <select name="current_semester">
                        <option value="">-- Unknown --</option>
                        <option value="1" <?php echo ((int)$member['CurrentSemesterNum'] === 1) ? 'selected' : ''; ?>>Semester 1</option>
                        <option value="2" <?php echo ((int)$member['CurrentSemesterNum'] === 2) ? 'selected' : ''; ?>>Semester 2</option>
                    </select>
                </div>
            </div>

            <div class="fg">
                <label>Program Length (years)</label>
                <input type="number" name="program_length" min="1" max="8"
                       value="<?php echo $member['ProgramLengthYears'] ? (int)$member['ProgramLengthYears'] : 3; ?>">
            </div>

            <div class="fg">
                <label>Consent</label>
                <label class="consent-row">
                    <input type="checkbox" name="consent" value="1"
                           <?php echo $member['Consent'] ? 'checked' : ''; ?>>
                    <span class="consent-txt">
                        <strong>Consent given</strong> — member has agreed to
                        have their information stored and to be contacted
                        by Manifest Fellowship.
                    </span>
                </label>
            </div>

            <hr class="sep">
            <button type="submit" class="btn btn-gold btn-block">
                &#10003;&nbsp; Save Changes
            </button>
            <a href="member.php?id=<?php echo $id; ?>"
               class="btn btn-gray btn-block" style="margin-top:10px">Cancel</a>
        </form>
    </div>

</div>
<?php echo campusFieldScript(); ?>
</body>
</html>

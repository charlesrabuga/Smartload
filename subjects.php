<?php
require_once 'Config.php';
require_once 'includes/Functions.php';

$pageTitle  = 'Assignments';
$activePage = 'assignments';

// Binago: academicYear -> yearLevel para mag-match sa database format mo
$semester  = $_GET['semester'] ?? $_POST['semester'] ?? '1st Semester';
$yearLevel = $_GET['year_level'] ?? $_POST['year_level'] ?? '1st Year'; 

$flashMsg = $err = '';
$algoResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $semester  = $_POST['semester'] ?? $semester;
    $yearLevel = $_POST['year_level'] ?? $yearLevel;

    if ($action === 'auto_assign') {
        $teachers = getAllTeachers('active');
        $subjects = getAllSubjects('active');
        if (empty($teachers)) {
            $err = 'No active teachers found. Please add teachers before running auto-assignment.';
        } elseif (empty($subjects)) {
            $err = 'No active subjects found. Please add subjects before running auto-assignment.';
        } else {
            // Siguraduhing ang function na ito sa Functions.php ay tumatanggap ng yearLevel
            $algoResult = runAutoAssignment($semester, $yearLevel);
            flash('success', "Auto-assignment complete: {$algoResult['assigned']} assigned, {$algoResult['overloads']} overloads, {$algoResult['unmatched']} unmatched.");
            redirect("assignments.php?semester=".urlencode($semester)."&year_level=".urlencode($yearLevel)."&result=1");
        }
    }

    if ($action === 'override') {
        $assignId = (int)($_POST['assignment_id'] ?? 0);
        $teacherId = (int)($_POST['teacher_id'] ?? 0);
        $reason    = trim($_POST['override_reason'] ?? 'Manual assignment by Program Chair');
        if ($assignId && $teacherId) {
            manualOverride($assignId, $teacherId, $reason);
            flash('success', 'Assignment overridden successfully.');
        }
        redirect("assignments.php?semester=".urlencode($semester)."&year_level=".urlencode($yearLevel));
    }

    if ($action === 'drop') {
        $id = (int)($_POST['assignment_id'] ?? 0);
        if ($id) { dropAssignment($id); flash('success', 'Assignment dropped.'); }
        redirect("assignments.php?semester=".urlencode($semester)."&year_level=".urlencode($yearLevel));
    }

    if ($action === 'clear_auto') {
        $conn = getDB();
        // Database check: Siguraduhing 'year_level' ang column name sa assignments table mo
        $stmt = $conn->prepare("DELETE FROM assignments WHERE semester=? AND year_level=? AND assignment_type='auto'");
        $stmt->bind_param("ss", $semester, $yearLevel);
        $stmt->execute();
        flash('success', 'Auto-assignments cleared.');
        redirect("assignments.php?semester=".urlencode($semester)."&year_level=".urlencode($yearLevel));
    }
}

$flashMsg    = flash('success');
// Kunin ang assignments base sa Semester at Year Level
$assignments = getAssignments($semester, $yearLevel);
$unmatched   = getUnassignedSubjects($semester, $yearLevel);
$allTeachers = getAllTeachers('active');
$stats       = getDashboardStats($semester, $yearLevel);

// filter by type
$typeFilter = $_GET['type'] ?? '';
$filtered = $assignments;
if ($typeFilter === 'auto')     $filtered = array_filter($assignments, fn($a) => $a['assignment_type'] === 'auto');
if ($typeFilter === 'manual')   $filtered = array_filter($assignments, fn($a) => $a['assignment_type'] === 'manual');
if ($typeFilter === 'overload') $filtered = array_filter($assignments, fn($a) => ($a['is_overload'] ?? 0) == 1);

require_once 'includes/header.php';
?>

<div class="page-header">
  <div class="page-header-left">
    <h1 class="page-title">Assignments</h1>
    <p class="page-subtitle">Teacher–subject matching for <?= escape($semester) ?>, <?= escape($yearLevel) ?></p>
  </div>
  <div class="page-header-right no-print">
    <form method="POST" style="display:inline;">
      <input type="hidden" name="action" value="clear_auto">
      <input type="hidden" name="semester" value="<?=escape($semester)?>">
      <input type="hidden" name="year_level" value="<?=escape($yearLevel)?>">
      <button type="button" class="btn btn-outline btn-sm"
        onclick="if(confirm('Clear all auto-assignments for this period?')) this.form.submit()">
        Clear Auto
      </button>
    </form>
    <form method="POST" style="display:inline;">
      <input type="hidden" name="action" value="auto_assign">
      <input type="hidden" name="semester" value="<?=escape($semester)?>">
      <input type="hidden" name="year_level" value="<?=escape($yearLevel)?>">
      <button type="submit" class="btn btn-primary">
        Run Auto-Assignment
      </button>
    </form>
  </div>
</div>

<?php if ($flashMsg): ?>
<div class="alert alert-success" data-autohide>
  <?= escape($flashMsg) ?>
</div>
<?php endif; ?>

<?php if ($err): ?>
<div class="alert alert-error">
  <?= escape($err) ?>
</div>
<?php endif; ?>

<form method="GET" id="periodForm" class="period-bar no-print">
  <label>Semester:</label>
  <select name="semester" onchange="this.form.submit()">
    <?php foreach (SEMESTERS as $s): ?>
    <option value="<?=escape($s)?>" <?=$semester===$s?'selected':''?>><?=escape($s)?></option>
    <?php endforeach; ?>
  </select>

  <label>Year Level:</label>
  <select name="year_level" onchange="this.form.submit()">
    <?php 
    $levels = ['1st Year', '2nd Year', '3rd Year', '4th Year'];
    foreach ($levels as $level) {
        $selected = ($yearLevel === $level) ? 'selected' : '';
        echo "<option value=\"$level\" $selected>$level</option>";
    }
    ?>
  </select>
</form>

<div class="stat-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:16px;">
  <div class="stat-card green" style="padding:14px 16px;">
    <div class="stat-value" style="font-size:1.8rem;"><?= $stats['total_assigned'] ?? 0 ?></div>
    <div class="stat-label">Assigned</div>
  </div>
  <div class="stat-card red" style="padding:14px 16px;">
    <div class="stat-value" style="font-size:1.8rem;"><?= $stats['unassigned'] ?? 0 ?></div>
    <div class="stat-label">Unassigned</div>
  </div>
  <div class="stat-card yellow" style="padding:14px 16px;">
    <div class="stat-value" style="font-size:1.8rem;"><?= $stats['total_overloads'] ?? 0 ?></div>
    <div class="stat-label">Overloads</div>
  </div>
  <div class="stat-card blue" style="padding:14px 16px;">
    <div class="stat-value" style="font-size:1.8rem;"><?= $stats['manual_count'] ?? 0 ?></div>
    <div class="stat-label">Manual</div>
  </div>
</div>

<div class="tab-bar no-print">
  <a href="?semester=<?=urlencode($semester)?>&year_level=<?=urlencode($yearLevel)?>" class="tab-item <?= $typeFilter===''?'active':'' ?>">All (<?= count($assignments) ?>)</a>
  <a href="?semester=<?=urlencode($semester)?>&year_level=<?=urlencode($yearLevel)?>&type=auto" class="tab-item <?= $typeFilter==='auto'?'active':'' ?>">Auto-Matched</a>
  <a href="?semester=<?=urlencode($semester)?>&year_level=<?=urlencode($yearLevel)?>&type=manual" class="tab-item <?= $typeFilter==='manual'?'active':'' ?>">Manual Override</a>
</div>

<div class="card">
  <div class="card-body no-pad">
    <div class="table-wrapper">
      <table id="mainTable">
        <thead>
          <tr>
            <th>#</th>
            <th>Subject</th>
            <th>Area</th>
            <th>Teacher Assigned</th>
            <th>Type</th>
            <th>Units</th>
            <th class="no-print">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php $i=1; foreach ($filtered as $a): ?>
          <tr>
            <td><?= $i++ ?></td>
            <td>
              <strong><?= escape($a['subject_code']) ?></strong><br>
              <small><?= escape($a['subject_name']) ?></small>
            </td>
            <td><?= escape($a['subject_area']) ?></td>
            <td>
              <?= $a['teacher_name'] ? "<strong>".escape($a['teacher_name'])."</strong>" : "<span class='badge badge-red'>Unassigned</span>" ?>
            </td>
            <td>
                <span class="badge <?= $a['assignment_type']==='manual'?'badge-blue':'badge-gray' ?>">
                    <?= ucfirst($a['assignment_type']) ?>
                </span>
            </td>
            <td><?= $a['units'] ?></td>
            <td class="no-print">
                <button class="btn btn-outline btn-sm" onclick="openOverrideModal(<?=$a['id']?>, '<?=escape($a['subject_name'])?>', <?=$a['teacher_id']??0?>)">Override</button>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($filtered)): ?>
          <tr><td colspan="7" class="text-center">No data found for <?=escape($yearLevel)?>.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once 'includes/Footer.php'; ?>
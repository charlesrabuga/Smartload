<?php
require_once 'Config.php';
require_once 'includes/Functions.php';
$pageTitle  = 'Assignments';
$activePage = 'assignments';

$semester     = $_GET['semester'] ?? $_POST['semester'] ?? '1st Semester';
$academicYear = $_GET['year']     ?? $_POST['year']     ?? getCurrentYear();

$flashMsg = $err = '';
$algoResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $semester     = $_POST['semester'] ?? $semester;
    $academicYear = $_POST['year']     ?? $academicYear;

    if ($action === 'auto_assign') {
        $teachers = getAllTeachers('active');
        $subjects = getAllSubjects('active');
        if (empty($teachers)) {
            $err = 'No active teachers found. Please add teachers before running auto-assignment.';
        } elseif (empty($subjects)) {
            $err = 'No active subjects found. Please add subjects before running auto-assignment.';
        } else {
            $algoResult = runAutoAssignment($semester, $academicYear);
            flash('success', "Auto-assignment complete: {$algoResult['assigned']} assigned, {$algoResult['overloads']} overloads, {$algoResult['unmatched']} unmatched.");
            redirect("assignments.php?semester=".urlencode($semester)."&year=".urlencode($academicYear)."&result=1");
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
        redirect("assignments.php?semester=".urlencode($semester)."&year=".urlencode($academicYear));
    }

    if ($action === 'drop') {
        $id = (int)($_POST['assignment_id'] ?? 0);
        if ($id) { dropAssignment($id); flash('success', 'Assignment dropped.'); }
        redirect("assignments.php?semester=".urlencode($semester)."&year=".urlencode($academicYear));
    }

    if ($action === 'clear_auto') {
        $conn = getDB();
        $stmt = $conn->prepare("DELETE FROM assignments WHERE semester=? AND academic_year=? AND assignment_type='auto'");
        $stmt->bind_param("ss", $semester, $academicYear);
        $stmt->execute();
        flash('success', 'Auto-assignments cleared.');
        redirect("assignments.php?semester=".urlencode($semester)."&year=".urlencode($academicYear));
    }
}

$flashMsg   = flash('success');
$assignments = getAssignments($semester, $academicYear);
$unmatched   = getUnassignedSubjects($semester, $academicYear);
$allTeachers = getAllTeachers('active');
$stats = getDashboardStats($semester, $academicYear);

// filter by type
$typeFilter = $_GET['type'] ?? '';
$filtered = $assignments;
if ($typeFilter === 'auto')   $filtered = array_filter($assignments, fn($a) => $a['assignment_type'] === 'auto');
if ($typeFilter === 'manual') $filtered = array_filter($assignments, fn($a) => $a['assignment_type'] === 'manual');
if ($typeFilter === 'overload') $filtered = array_filter($assignments, fn($a) => $a['is_overload'] == 1);

require_once 'includes/header.php';
?>

<div class="page-header">
  <div class="page-header-left">
    <h1 class="page-title">Assignments</h1>
    <p class="page-subtitle">Teacher–subject matching for <?= escape($semester) ?>, A.Y. <?= escape($academicYear) ?></p>
  </div>
  <div class="page-header-right no-print">
    <form method="POST" style="display:inline;">
      <input type="hidden" name="action" value="clear_auto">
      <input type="hidden" name="semester" value="<?=escape($semester)?>">
      <input type="hidden" name="year" value="<?=escape($academicYear)?>">
      <button type="button" class="btn btn-outline btn-sm"
        onclick="if(confirm('Clear all auto-assignments for this period?')) this.form.submit()">
        Clear Auto
      </button>
    </form>
    <form method="POST" style="display:inline;">
      <input type="hidden" name="action" value="auto_assign">
      <input type="hidden" name="semester" value="<?=escape($semester)?>">
      <input type="hidden" name="year" value="<?=escape($academicYear)?>">
      <button type="submit" class="btn btn-primary">
        <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M11.49 3.17c-.38-1.56-2.6-1.56-2.98 0a1.532 1.532 0 01-2.286.948c-1.372-.836-2.942.734-2.106 2.106.54.886.061 2.042-.947 2.287-1.561.379-1.561 2.6 0 2.978a1.532 1.532 0 01.947 2.287c-.836 1.372.734 2.942 2.106 2.106a1.532 1.532 0 012.287.947c.379 1.561 2.6 1.561 2.978 0a1.533 1.533 0 012.287-.947c1.372.836 2.942-.734 2.106-2.106a1.533 1.533 0 01.947-2.287c1.561-.379 1.561-2.6 0-2.978a1.532 1.532 0 01-.947-2.287c.836-1.372-.734-2.942-2.106-2.106a1.532 1.532 0 01-2.287-.947zM10 13a3 3 0 100-6 3 3 0 000 6z" clip-rule="evenodd"/></svg>
        Run Auto-Assignment
      </button>
    </form>
  </div>
</div>

<?php if ($flashMsg): ?>
<div class="alert alert-success" data-autohide>
  <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
  <?= escape($flashMsg) ?>
</div>
<?php endif; ?>
<?php if ($err): ?>
<div class="alert alert-error">
  <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/></svg>
  <?= escape($err) ?>
</div>
<?php endif; ?>

<!-- Period Selector -->
<form method="GET" id="periodForm" class="period-bar no-print">
  <label>Semester:</label>
  <select name="semester">
    <?php foreach (SEMESTERS as $s): ?>
    <option value="<?=escape($s)?>" <?=$semester===$s?'selected':''?>><?=escape($s)?></option>
    <?php endforeach; ?>
  </select>
  <label>A.Y.:</label>
  <select name="year">
    <?php $cy = (int)date('Y');
    for ($y = $cy-1; $y <= $cy+1; $y++) {
        $val = "$y-".($y+1);
        echo "<option value=\"$val\" ".($academicYear===$val?'selected':'').">$val</option>";
    } ?>
  </select>
</form>

<!-- Mini stats -->
<div class="stat-grid" style="grid-template-columns:repeat(4,1fr);margin-bottom:16px;">
  <div class="stat-card green" style="padding:14px 16px;">
    <div class="stat-value" style="font-size:1.8rem;"><?= $stats['total_assigned'] ?></div>
    <div class="stat-label">Assigned</div>
  </div>
  <div class="stat-card red" style="padding:14px 16px;">
    <div class="stat-value" style="font-size:1.8rem;"><?= $stats['unassigned'] ?></div>
    <div class="stat-label">Unassigned</div>
  </div>
  <div class="stat-card yellow" style="padding:14px 16px;">
    <div class="stat-value" style="font-size:1.8rem;"><?= $stats['total_overloads'] ?></div>
    <div class="stat-label">Overloads</div>
  </div>
  <div class="stat-card blue" style="padding:14px 16px;">
    <div class="stat-value" style="font-size:1.8rem;"><?= $stats['manual_count'] ?></div>
    <div class="stat-label">Manual</div>
  </div>
</div>

<!-- Tabs -->
<div class="tab-bar no-print">
  <a href="?semester=<?=urlencode($semester)?>&year=<?=urlencode($academicYear)?>" class="tab-item <?= $typeFilter===''?'active':'' ?>">All (<?= count($assignments) ?>)</a>
  <a href="?semester=<?=urlencode($semester)?>&year=<?=urlencode($academicYear)?>&type=auto" class="tab-item <?= $typeFilter==='auto'?'active':'' ?>">
    Auto-Matched
  </a>
  <a href="?semester=<?=urlencode($semester)?>&year=<?=urlencode($academicYear)?>&type=manual" class="tab-item <?= $typeFilter==='manual'?'active':'' ?>">
    Manual Override
  </a>
  <a href="?semester=<?=urlencode($semester)?>&year=<?=urlencode($academicYear)?>&type=overload" class="tab-item <?= $typeFilter==='overload'?'active':'' ?>" style="color:var(--red)">
    ⚠ Overloads (<?= $stats['total_overloads'] ?>)
  </a>
</div>

<!-- Filter + Export -->
<div class="filter-bar no-print">
  <input type="search" id="searchInput" placeholder="Search…" style="flex:1;max-width:280px;">
  <button class="btn btn-ghost btn-sm" onclick="exportTableCSV('mainTable','grc-assignments-<?=escape($semester)?>-<?=escape($academicYear)?>.csv')">
    <svg viewBox="0 0 20 20" fill="currentColor" width="14" height="14"><path fill-rule="evenodd" d="M3 17a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm3.293-7.707a1 1 0 011.414 0L9 10.586V3a1 1 0 112 0v7.586l1.293-1.293a1 1 0 111.414 1.414l-3 3a1 1 0 01-1.414 0l-3-3a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
    Export CSV
  </button>
  <a href="reports.php?semester=<?=urlencode($semester)?>&year=<?=urlencode($academicYear)?>" class="btn btn-outline btn-sm">
    View Full Report →
  </a>
</div>

<div class="card">
  <div class="card-body no-pad">
    <div class="table-wrapper">
      <table id="mainTable">
        <thead>
          <tr>
            <th>#</th>
            <th>Subject</th>
            <th>Subject Area</th>
            <th>Teacher Assigned</th>
            <th>Department</th>
            <th>Type</th>
            <th>Rationale</th>
            <th>Units</th>
            <th>Load Status</th>
            <th class="no-print" style="width:100px">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php $i=1; foreach ($filtered as $a): ?>
          <tr>
            <td class="text-muted" style="font-size:.8rem;"><?= $i++ ?></td>
            <td>
              <span class="td-code"><?= escape($a['subject_code']) ?></span><br>
              <span class="text-sm"><?= escape($a['subject_name']) ?></span>
            </td>
            <td><span class="badge badge-blue" style="font-size:.68rem;"><?= escape($a['subject_area']) ?></span></td>
            <td>
              <?php if ($a['teacher_name']): ?>
                <strong><?= escape($a['teacher_name']) ?></strong><br>
                <span class="text-muted"><?= escape($a['employee_id']) ?></span>
              <?php else: ?>
                <span class="badge badge-red">Unassigned</span>
              <?php endif; ?>
            </td>
            <td class="text-muted"><?= escape($a['department'] ?? '—') ?></td>
            <td>
              <?php if ($a['assignment_type'] === 'manual'): ?>
                <span class="badge badge-blue">Manual</span>
              <?php else: ?>
                <span class="badge badge-gray">Auto</span>
              <?php endif; ?>
            </td>
            <td>
              <?php
              $rationale = $a['rationale'] ?? '';
              $rClass = '';
              if (stripos($rationale, 'Expertise') !== false) $rClass = 'expertise';
              elseif (stripos($rationale, 'Manual') !== false) $rClass = 'manual';
              else $rClass = 'availability';
              ?>
              <span class="rationale-chip <?=$rClass?>" title="<?=escape($rationale)?>">
                <?= mb_strimwidth(escape($rationale), 0, 38, '…') ?>
              </span>
            </td>
            <td><strong><?= $a['units'] ?></strong></td>
            <td>
              <?php if ($a['is_overload']): ?>
                <span class="overload-flag">⚠ Overload</span>
              <?php else: ?>
                <span class="badge badge-green">Normal</span>
              <?php endif; ?>
            </td>
            <td class="no-print">
              <div class="btn-group">
                <button class="btn btn-outline btn-sm"
                  onclick="openOverrideModal(<?=$a['id']?>, '<?=escape($a['subject_name'])?>',<?=$a['teacher_id']??0?>)">
                  Override
                </button>
                <form method="POST" style="display:inline;">
                  <input type="hidden" name="action" value="drop">
                  <input type="hidden" name="assignment_id" value="<?=$a['id']?>">
                  <input type="hidden" name="semester" value="<?=escape($semester)?>">
                  <input type="hidden" name="year" value="<?=escape($academicYear)?>">
                  <button type="button" class="btn btn-danger btn-sm"
                    onclick="if(confirm('Drop this assignment?')) this.form.submit()">✕</button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($filtered)): ?>
          <tr>
            <td colspan="10">
              <div class="empty-state">
                <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5 4a3 3 0 00-3 3v6a3 3 0 003 3h10a3 3 0 003-3V7a3 3 0 00-3-3H5zm-1 9v-1h5v2H5a1 1 0 01-1-1zm7 1h4a1 1 0 001-1v-1h-5v2zm0-4h5V8h-5v2zM9 8H4v2h5V8z" clip-rule="evenodd"/></svg>
                <div class="empty-state-title">No assignments found</div>
                <div class="empty-state-sub">Click "Run Auto-Assignment" to generate the schedule</div>
              </div>
            </td>
          </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Unmatched subjects -->
<?php if (!empty($unmatched)): ?>
<div class="card" style="border-color:var(--red-border);">
  <div class="card-header" style="background:var(--red-light);">
    <span class="card-title" style="color:var(--red);">⚠ Unassigned Subjects (<?= count($unmatched) ?>)</span>
    <span class="text-muted text-sm">These subjects have no teacher assigned — please override manually.</span>
  </div>
  <div class="card-body no-pad">
    <div class="table-wrapper">
      <table>
        <thead><tr><th>Code</th><th>Name</th><th>Area</th><th>Units</th><th>Year</th><th class="no-print">Assign</th></tr></thead>
        <tbody>
          <?php foreach ($unmatched as $u): ?>
          <tr>
            <td class="td-code"><?= escape($u['subject_code']) ?></td>
            <td><?= escape($u['subject_name']) ?></td>
            <td><span class="badge badge-blue"><?= escape($u['subject_area']) ?></span></td>
            <td><?= $u['units'] ?></td>
            <td><?= escape($u['year_level']) ?></td>
            <td class="no-print">
              <button class="btn btn-primary btn-sm"
                onclick="openAssignNewModal(<?=$u['id']?>,'<?=escape($u['subject_name'])?>')">
                Assign Teacher
              </button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- OVERRIDE MODAL -->
<div class="modal-backdrop" id="overrideModal">
  <div class="modal" style="max-width:480px;">
    <div class="modal-header">
      <span class="modal-title">Manual Override</span>
      <button class="modal-close" onclick="closeModal('overrideModal')">
        <svg viewBox="0 0 20 20" fill="currentColor" width="20" height="20"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
      </button>
    </div>
    <form method="POST">
      <div class="modal-body">
        <input type="hidden" name="action" value="override">
        <input type="hidden" name="semester" value="<?=escape($semester)?>">
        <input type="hidden" name="year" value="<?=escape($academicYear)?>">
        <input type="hidden" name="assignment_id" id="ov_assignId">

        <div style="background:var(--surface);border-radius:var(--radius-sm);padding:12px;margin-bottom:16px;">
          <span class="text-muted" style="font-size:.78rem;display:block;margin-bottom:3px;">Overriding subject:</span>
          <strong id="ov_subjectName" style="font-size:.92rem;"></strong>
        </div>

        <div class="form-group" style="margin-bottom:14px;">
          <label>Assign To Teacher *</label>
          <select name="teacher_id" id="ov_teacher" required>
            <option value="">Select teacher…</option>
            <?php foreach ($allTeachers as $t):
              $load = getTeacherLoad($t['id'], $semester, $academicYear);
              $remaining = $t['max_units'] - $load;
            ?>
            <option value="<?=$t['id']?>"
                    data-load="<?=$load?>" data-max="<?=$t['max_units']?>"
                    <?= $remaining <= 0 ? 'style="color:var(--red)"' : '' ?>>
              <?= escape($t['full_name']) ?> (<?=$load?>/<?=$t['max_units']?> units<?=$remaining<0?' — OVERLOAD':''?>)
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div id="ov_loadWarning" class="alert alert-warning" style="display:none;margin-bottom:14px;">
          <svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>
          <span id="ov_loadWarningText">This teacher is near or over their maximum load.</span>
        </div>
        <div class="form-group">
          <label>Override Reason</label>
          <textarea name="override_reason" id="ov_reason" rows="2"
                    placeholder="e.g. Only available expert for this subject"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" onclick="closeModal('overrideModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Apply Override</button>
      </div>
    </form>
  </div>
</div>

<!-- ASSIGN NEW MODAL -->
<div class="modal-backdrop" id="assignNewModal">
  <div class="modal" style="max-width:480px;">
    <div class="modal-header">
      <span class="modal-title">Assign Teacher</span>
      <button class="modal-close" onclick="closeModal('assignNewModal')">
        <svg viewBox="0 0 20 20" fill="currentColor" width="20" height="20"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
      </button>
    </div>
    <form method="POST" action="assignments.php">
      <div class="modal-body">
        <input type="hidden" name="action" value="override">
        <input type="hidden" name="semester" value="<?=escape($semester)?>">
        <input type="hidden" name="year" value="<?=escape($academicYear)?>">
        <input type="hidden" name="assignment_id" id="an_assignId">

        <div style="background:var(--surface);border-radius:var(--radius-sm);padding:12px;margin-bottom:16px;">
          <span class="text-muted" style="font-size:.78rem;display:block;margin-bottom:3px;">Assigning subject:</span>
          <strong id="an_subjectName" style="font-size:.92rem;"></strong>
        </div>

        <div class="form-group" style="margin-bottom:14px;">
          <label>Assign To Teacher *</label>
          <select name="teacher_id" required>
            <option value="">Select teacher…</option>
            <?php foreach ($allTeachers as $t):
              $load = getTeacherLoad($t['id'], $semester, $academicYear);
            ?>
            <option value="<?=$t['id']?>">
              <?= escape($t['full_name']) ?> (<?=$load?>/<?=$t['max_units']?> units)
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Reason</label>
          <textarea name="override_reason" rows="2" placeholder="Assignment reason…"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" onclick="closeModal('assignNewModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Assign</button>
      </div>
    </form>
  </div>
</div>

<script>
function openOverrideModal(assignId, subjectName, currentTeacherId) {
  document.getElementById('ov_assignId').value = assignId;
  document.getElementById('ov_subjectName').textContent = subjectName;
  if (currentTeacherId) document.getElementById('ov_teacher').value = currentTeacherId;
  openModal('overrideModal');
}
function openAssignNewModal(subjectId, subjectName) {
  // Create a new assignment entry by inserting unmatched as placeholder
  document.getElementById('an_subjectName').textContent = subjectName;
  // We need an assignment_id; for unmatched we insert a pending one via PHP
  // For simplicity, use subject_id passed as negative to indicate new
  document.getElementById('an_assignId').value = 'new_' + subjectId;
  openModal('assignNewModal');
}
document.getElementById('ov_teacher')?.addEventListener('change', function() {
  const opt = this.options[this.selectedIndex];
  const load = parseInt(opt.dataset.load || 0);
  const max  = parseInt(opt.dataset.max || 21);
  const warn = document.getElementById('ov_loadWarning');
  const warnText = document.getElementById('ov_loadWarningText');
  if (load >= max * 0.9) {
    warn.style.display = 'flex';
    warnText.textContent = load >= max
      ? `Warning: This teacher is already at maximum load (${load}/${max} units).`
      : `Note: This teacher is near max load (${load}/${max} units).`;
  } else {
    warn.style.display = 'none';
  }
});
</script>

<?php require_once 'includes/Footer.php'; ?>
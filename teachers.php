<?php
require_once 'Config.php';
require_once 'includes/Functions.php';
$pageTitle  = 'Faculty Management';
$activePage = 'teachers';

$conn = getDB();
$msg = $err = '';

// ── HANDLE ACTIONS ────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 1. CLEAR ALL FACULTY (Double Verification handled by JS)
    if ($action === 'clear_all_faculty') {
        if ($conn->query("DELETE FROM teachers")) {
            flash('success', "All faculty records have been successfully cleared.");
        }
        redirect('teachers.php');
    }

    // 2. SAVE/EDIT TEACHER
    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        
        $data = [
            'employee_id'     => trim($_POST['employee_id']),
            'full_name'       => trim($_POST['full_name']),
            'email'           => trim($_POST['email']),
            'expertise_areas' => trim($_POST['expertise_areas']),
            'available_days'  => trim($_POST['available_days']),
            'available_start' => $_POST['available_start'],
            'available_end'   => $_POST['available_end'],
            'qualification'   => trim($_POST['qualification']),
            'max_units'       => 24,
            'department'      => 'General Education',
            'employment_type' => 'Full-time',
            'status'          => 'active'
        ];

        if (saveTeacher($data, $id)) {
            flash('success', 'Teacher profile updated successfully.');
            redirect('teachers.php');
        }
    }

    // 3. BULK IMPORT CSV (Mapping to 3 Availability Columns)
    if ($action === 'import') {
        $rawData = $_POST['import_data'] ?? '';
        if ($rawData) {
            $rows = json_decode($rawData, true) ?? [];
            $imported = 0;
            foreach ($rows as $row) {
                $stmt = $conn->prepare("INSERT INTO teachers 
                (employee_id, full_name, email, expertise_areas, available_days, available_start, available_end, qualification, status, max_units, department, employment_type) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', 24, 'General Education', 'Full-time')");
                
                // Gawing JSON array ang string mula sa CSV (e.g., "Java, PHP" -> ["Java","PHP"])
              $exp_json = json_encode(array_map('trim', explode(',', $row['expertise_areas'])));

              $stmt->bind_param("ssssssss", 
                  $row['employee_id'], 
                  $row['full_name'], 
                  $row['email'], 
                  $exp_json, // <--- Ito ang binago natin
                  $row['days'], 
                  $row['start'], 
                  $row['end'], 
                  $row['qualification']
              );
                
                if ($stmt->execute()) $imported++;
            }
            flash('success', "Import complete: $imported records processed.");
        }
        redirect('teachers.php');
    }
}

$teachers = getAllTeachers();
$flashMsg = flash('success');
require_once 'includes/Header.php';
?>

<div class="page-header">
    <div class="page-header-left">
        <h1 class="page-title">Faculty Directory</h1>
        <p class="page-subtitle"><?= count($teachers) ?> teachers registered</p>
    </div>
    <div class="page-header-right">
        <input type="text" id="teacherSearch" placeholder="Search faculty..." class="form-control" style="max-width: 200px; display:inline-block; margin-right:10px;" onkeyup="filterTable()">
        
        <form method="POST" style="display:inline-block;" onsubmit="return confirmClearFaculty()">
            <input type="hidden" name="action" value="clear_all_faculty">
            <button type="submit" class="btn btn-outline" style="color:#ef4444; border-color:#ef4444; font-weight:600;">
                Clear Faculty List
            </button>
        </form>

        <button class="btn btn-primary" onclick="openModal('importModal')">Import CSV</button>
    </div>
</div>

<?php if ($flashMsg): ?><div class="alert alert-success"><?= escape($flashMsg) ?></div><?php endif; ?>

<div class="card">
    <div class="table-wrapper">
        <table id="mainTable">
            <thead>
                <tr>
                    <th>Employee ID</th>
                    <th>Name & Email</th>
                    <th>Expertise</th>
                    <th>Availability</th>
                    <th>Qualification</th>
                    <th style="width: 50px;">Edit</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($teachers as $t): ?>
                <tr>
                    <td class="td-code"><?= escape($t['employee_id']) ?></td>
                    <td><strong><?= escape($t['full_name']) ?></strong><br><small><?= escape($t['email']) ?></small></td>
                    <td><?= escape($t['expertise_areas']) ?></td>
                    <td>
                        <div class="badge badge-blue">📅 <?= escape($t['available_days']) ?></div><br>
                        <small>⏰ <?= date('g:i A', strtotime($t['available_start'])) ?> - <?= date('g:i A', strtotime($t['available_end'])) ?></small>
                    </td>
                    <td><?= escape($t['qualification']) ?></td>
                    <td>
                        <button class="btn btn-ghost btn-sm" onclick='editTeacher(<?= json_encode($t) ?>)'>Edit</button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="importModal">
    <div class="modal" style="max-width: 500px;">
        <div class="modal-header">
            <span class="modal-title">Import Teachers via CSV</span>
            <button class="modal-close" onclick="closeModal('importModal')">&times;</button>
        </div>
        <div class="modal-body">
            <input type="file" id="csvFile" accept=".csv" class="form-control" onchange="handleFile(this)">
            <p style="margin-top:10px;"><small class="text-muted">Format: ID, Name, Email, Expertise, Days, Start, End, Degree</small></p>
            
            <form method="POST" id="importForm">
                <input type="hidden" name="action" value="import">
                <input type="hidden" name="import_data" id="importData">
            </form>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-primary" id="confirmBtn" disabled onclick="document.getElementById('importForm').submit()">Confirm Import</button>
        </div>
    </div>
</div>

<div class="modal-backdrop" id="editModal">
    <div class="modal" style="max-width: 450px;">
        <div class="modal-header">
            <span class="modal-title">Edit Teacher</span>
            <button class="modal-close" onclick="closeModal('editModal')">&times;</button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" id="edit_id">
                
                <div class="form-group mb-12">
                    <label>Employee ID</label>
                    <input type="text" name="employee_id" id="edit_eid" class="form-control" required>
                </div>
                <div class="form-group mb-12">
                    <label>Full Name</label>
                    <input type="text" name="full_name" id="edit_name" class="form-control" required>
                </div>
                <div class="form-group mb-12">
                    <label>Email</label>
                    <input type="email" name="email" id="edit_email" class="form-control">
                </div>
                <div class="form-group mb-12">
                    <label>Available Days</label>
                    <input type="text" name="available_days" id="edit_days" class="form-control" placeholder="e.g. Mon,Tue,Wed">
                </div>
                <div style="display:flex; gap:10px;">
                    <div class="form-group mb-12" style="flex:1">
                        <label>Start Time</label>
                        <input type="time" name="available_start" id="edit_start" class="form-control">
                    </div>
                    <div class="form-group mb-12" style="flex:1">
                        <label>End Time</label>
                        <input type="time" name="available_end" id="edit_end" class="form-control">
                    </div>
                </div>
                <div class="form-group mb-12">
                    <label>Expertise</label>
                    <input type="text" name="expertise_areas" id="edit_exp" class="form-control">
                </div>
                <div class="form-group">
                    <label>Qualification</label>
                    <input type="text" name="qualification" id="edit_degree" class="form-control">
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-primary">Update Faculty</button>
            </div>
        </form>
    </div>
</div>

<script>
function handleFile(input) {
    const file = input.files[0];
    const reader = new FileReader();
    reader.onload = function(e) {
        const text = e.target.result;
        const rows = text.split('\n').filter(r => r.trim() !== '');
        const data = [];
        
        // Mas matalinong parser para sa CSV na may quotes
        const regex = /,(?=(?:(?:[^"]*"){2})*[^"]*$)/;

        rows.slice(1).forEach((row, index) => {
            // Hatiin ang row gamit ang regex (iniiwasan ang comma sa loob ng quotes)
            let cols = row.split(regex).map(c => c.trim().replace(/^"|"$/g, ''));
            
            if (cols.length >= 7) { 
                data.push({ 
                    employee_id:     cols[0], 
                    full_name:       cols[1], 
                    email:           cols[2], 
                    expertise_areas: cols[3],
                    days:            cols[4], 
                    start:           cols[5], 
                    end:             cols[6], 
                    qualification:   cols[7] || ''
                });
            } else {
                console.warn(`Row ${index + 2} skipped: Kulang ang columns (Found ${cols.length}, expected 8)`);
            }
        });

        if (data.length > 0) {
            document.getElementById('importData').value = JSON.stringify(data);
            document.getElementById('confirmBtn').disabled = false;
            alert(data.length + " rows are ready. Click 'Confirm Import' to save.");
        } else {
            alert("Error: Walang valid na data. Siguraduhing may 8 columns ang CSV mo.");
        }
    };
    reader.readAsText(file);
}
function editTeacher(t) {
    document.getElementById('edit_id').value = t.id;
    document.getElementById('edit_eid').value = t.employee_id;
    document.getElementById('edit_name').value = t.full_name;
    document.getElementById('edit_email').value = t.email;
    document.getElementById('edit_days').value = t.available_days;
    document.getElementById('edit_start').value = t.available_start;
    document.getElementById('edit_end').value = t.available_end;
    document.getElementById('edit_exp').value = t.expertise_areas;
    document.getElementById('edit_degree').value = t.qualification;
    openModal('editModal');
}

function confirmClearFaculty() {
    return confirm("⚠️ WARNING: This will delete ALL faculty records. Are you sure?") && 
           confirm("FINAL CHECK: This action cannot be undone. Proceed?");
}

function filterTable() {
    const q = document.getElementById("teacherSearch").value.toUpperCase();
    document.querySelectorAll("#mainTable tbody tr").forEach(tr => {
        tr.style.display = tr.innerText.toUpperCase().includes(q) ? "" : "none";
    });
}

function openModal(id) { document.getElementById(id).style.display = 'flex'; }
function closeModal(id) { document.getElementById(id).style.display = 'none'; }
</script>
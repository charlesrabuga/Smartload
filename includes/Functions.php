<?php
require_once __DIR__ . '/../Config.php';

// ─── AUTH ────────────────────────────────────────────────────────────────────
function requireAuth(): void {
    if (empty($_SESSION['user_id'])) {
        redirect('../index.php');
    }
}

function login(string $username, string $password): bool {
    $conn = getDB();
    $stmt = $conn->prepare("SELECT id, password_hash, full_name, role FROM users WHERE username=? AND is_active=1");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row && password_verify($password, $row['password_hash'])) {
        $_SESSION['user_id']   = $row['id'];
        $_SESSION['user_name'] = $row['full_name'];
        $_SESSION['user_role'] = $row['role'];
        $conn->query("UPDATE users SET last_login=NOW() WHERE id={$row['id']}");
        logAudit('LOGIN', 'users', $row['id'], 'Successful login');
        return true;
    }
    return false;
}

// ─── TEACHERS ────────────────────────────────────────────────────────────────
function getAllTeachers(string $status = ''): array {
    $conn = getDB();
    $where = $status ? "WHERE status='".escape($status)."'" : '';
    $res = $conn->query("SELECT * FROM teachers $where ORDER BY full_name");
    return $res->fetch_all(MYSQLI_ASSOC);
}

function getTeacherById(int $id): ?array {
    $conn = getDB();
    $stmt = $conn->prepare("SELECT * FROM teachers WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

// FIXED: Pinalitan ang $academicYear ng $yearLevel para sa consistency
function getTeacherLoad(int $teacherId, string $semester, string $yearLevel): int {
    $conn = getDB();
    $stmt = $conn->prepare(
        "SELECT COALESCE(SUM(s.units),0) as total FROM assignments a 
         JOIN subjects s ON a.subject_id=s.id 
         WHERE a.teacher_id=? AND a.semester=? AND a.year_level=? AND a.status='active'"
    );
    $stmt->bind_param("iss", $teacherId, $semester, $yearLevel);
    $stmt->execute();
    return (int)$stmt->get_result()->fetch_assoc()['total'];
}

function saveTeacher(array $data, int $id = 0): bool {
    $conn = getDB();
    $expertise = json_encode(array_values(array_filter(array_map('trim', explode(',', $data['expertise_areas'])))));
    
    if ($id > 0) {
        $stmt = $conn->prepare("UPDATE teachers SET employee_id=?, full_name=?, email=?, department=?, expertise_areas=?, max_units=?, available_days=?, qualification=?, employment_type=?, status=? WHERE id=?");
        $stmt->bind_param("sssssissssi", $data['employee_id'], $data['full_name'], $data['email'], $data['department'], $expertise, $data['max_units'], $data['available_days'], $data['qualification'], $data['employment_type'], $data['status'], $id);
    } else {
        $stmt = $conn->prepare("INSERT INTO teachers (employee_id, full_name, email, department, expertise_areas, max_units, available_days, qualification, employment_type, status) VALUES (?,?,?,?,?,?,?,?,?,?)");
        $stmt->bind_param("sssssissss", $data['employee_id'], $data['full_name'], $data['email'], $data['department'], $expertise, $data['max_units'], $data['available_days'], $data['qualification'], $data['employment_type'], $data['status']);
    }
    return $stmt->execute();
}

// ─── SUBJECTS ────────────────────────────────────────────────────────────────
function getAllSubjects(string $status = ''): array {
    $conn = getDB();
    $where = $status ? "WHERE status='".escape($status)."'" : '';
    $res = $conn->query("SELECT * FROM subjects $where ORDER BY year_level, semester, subject_code");
    return $res->fetch_all(MYSQLI_ASSOC);
}

function getSubjectById(int $id): ?array {
    $conn = getDB();
    $stmt = $conn->prepare("SELECT * FROM subjects WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

function saveSubject(array $data, int $id = 0): bool {
    $conn = getDB();
    if ($id > 0) {
        $stmt = $conn->prepare("UPDATE subjects SET subject_code=?, subject_name=?, units=?, lec_hours=?, lab_hours=?, subject_area=?, year_level=?, semester=?, prerequisites=?, description=?, program=?, status=? WHERE id=?");
        $stmt->bind_param("ssiidsssssssi", $data['subject_code'], $data['subject_name'], $data['units'], $data['lec_hours'], $data['lab_hours'], $data['subject_area'], $data['year_level'], $data['semester'], $data['prerequisites'], $data['description'], $data['program'], $data['status'], $id);
    } else {
        $stmt = $conn->prepare("INSERT INTO subjects (subject_code, subject_name, units, lec_hours, lab_hours, subject_area, year_level, semester, prerequisites, description, program, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
        $stmt->bind_param("ssiidsssssss", $data['subject_code'], $data['subject_name'], $data['units'], $data['lec_hours'], $data['lab_hours'], $data['subject_area'], $data['year_level'], $data['semester'], $data['prerequisites'], $data['description'], $data['program'], $data['status']);
    }
    return $stmt->execute();
}

// ─── ASSIGNMENTS (FIXED YEAR_LEVEL) ──────────────────────────────────────────

function getAssignments(string $semester, string $yearLevel): array {
    $conn = getDB();
    $stmt = $conn->prepare(
        "SELECT a.*, t.full_name as teacher_name, t.employee_id, t.department,
                s.subject_code, s.subject_name, s.units, s.subject_area, s.year_level, 
                u.full_name as override_user
         FROM assignments a
         LEFT JOIN teachers t ON a.teacher_id=t.id
         JOIN subjects s ON a.subject_id=s.id
         LEFT JOIN users u ON a.override_by=u.id
         WHERE a.semester=? AND a.year_level=? AND a.status='active'
         ORDER BY t.full_name, s.subject_code"
    );
    $stmt->bind_param("ss", $semester, $yearLevel);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function getUnassignedSubjects(string $semester, string $yearLevel): array {
    $conn = getDB();
    $stmt = $conn->prepare(
        "SELECT s.* FROM subjects s 
         WHERE s.status='active' AND s.semester=? AND s.year_level=? 
         AND s.id NOT IN (
             SELECT subject_id FROM assignments WHERE semester=? AND year_level=? AND status='active'
         ) ORDER BY s.subject_code"
    );
    $stmt->bind_param("ssss", $semester, $yearLevel, $semester, $yearLevel);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function manualOverride(int $assignmentId, int $teacherId, string $reason): bool {
    $conn = getDB();
    $userId = $_SESSION['user_id'] ?? 0;
    $stmt = $conn->prepare(
        "UPDATE assignments SET teacher_id=?, assignment_type='manual', override_by=?, override_reason=?, override_at=NOW(),
         rationale=CONCAT('Manual Override: ',?), updated_at=NOW() WHERE id=?"
    );
    $stmt->bind_param("iiisi", $teacherId, $userId, $reason, $reason, $assignmentId);
    $ok = $stmt->execute();
    if ($ok) {
        $row = $conn->query("SELECT semester, year_level FROM assignments WHERE id=$assignmentId")->fetch_assoc();
        $load = getTeacherLoad($teacherId, $row['semester'], $row['year_level']);
        $teacher = getTeacherById($teacherId);
        $overload = ($load > ($teacher['max_units'] ?? 21)) ? 1 : 0;
        $conn->query("UPDATE assignments SET is_overload=$overload WHERE id=$assignmentId");
    }
    return $ok;
}

// ─── AUTO-ASSIGNMENT ALGORITHM (ENHANCED) ────────────────────────────────────

function runAutoAssignment(string $semester, string $yearLevel): array {
    $conn = getDB();
    $stmt = $conn->prepare("DELETE FROM assignments WHERE semester=? AND year_level=? AND assignment_type='auto'");
    $stmt->bind_param("ss", $semester, $yearLevel);
    $stmt->execute();
    
    $stmt = $conn->prepare("SELECT * FROM subjects WHERE status='active' AND semester=? AND year_level=? ORDER BY units DESC");
    $stmt->bind_param("ss", $semester, $yearLevel);
    $stmt->execute();
    $subjects = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $teachers = $conn->query("SELECT * FROM teachers WHERE status='active'")->fetch_all(MYSQLI_ASSOC);
    $results = ['assigned' => 0, 'overloads' => 0, 'unmatched' => 0];
    
    $loadMap = [];
    foreach ($teachers as $t) {
        $loadMap[$t['id']] = getTeacherLoad($t['id'], $semester, $yearLevel);
    }
    
    foreach ($subjects as $subject) {
        $candidates = [];
        foreach ($teachers as $teacher) {
            // 1. Check Schedule Conflict
            $stmtConf = $conn->prepare("SELECT COUNT(*) as conflicts FROM assignments a JOIN subjects s ON a.subject_id=s.id 
                                       WHERE a.teacher_id=? AND a.semester=? AND a.year_level=? AND a.status='active' 
                                       AND s.days=? AND ((s.start_time < ? AND s.end_time > ?) OR (? < s.end_time AND ? > s.start_time))");
            $stmtConf->bind_param("isssssss", $teacher['id'], $semester, $yearLevel, $subject['days'], $subject['end_time'], $subject['start_time'], $subject['start_time'], $subject['end_time']);
            $stmtConf->execute();
            if ($stmtConf->get_result()->fetch_assoc()['conflicts'] > 0) continue;

            // 2. Scoring (Expertise priority)
            $expertise = json_decode($teacher['expertise_areas'], true) ?? [];
            $score = 1; $reason = "General Assignment";
            foreach ($expertise as $exp) {
                if (strtolower(trim($exp)) === strtolower(trim($subject['subject_area']))) {
                    $score = 10; $reason = "Expertise Match: $exp"; break;
                }
            }
            
            $candidates[] = [
                'id' => $teacher['id'],
                'score' => $score,
                'remaining' => $teacher['max_units'] - ($loadMap[$teacher['id']] ?? 0),
                'max' => $teacher['max_units'],
                'reason' => $reason
            ];
        }
        
        if (empty($candidates)) { $results['unmatched']++; continue; }
        
        usort($candidates, function ($a, $b) {
            if ($b['score'] !== $a['score']) return $b['score'] - $a['score'];
            return $b['remaining'] - $a['remaining'];
        });
        
        $best = $candidates[0];
        $isOverload = (($loadMap[$best['id']] + $subject['units']) > $best['max']) ? 1 : 0;
        
        $stmtIns = $conn->prepare("INSERT INTO assignments (teacher_id, subject_id, semester, year_level, assignment_type, match_score, rationale, is_overload, status) VALUES (?, ?, ?, ?, 'auto', ?, ?, ?, 'active')");
        $stmtIns->bind_param("iissisi", $best['id'], $subject['id'], $semester, $yearLevel, $best['score'], $best['reason'], $isOverload);
        $stmtIns->execute();
        
        $loadMap[$best['id']] += $subject['units'];
        $results['assigned']++;
        if ($isOverload) $results['overloads']++;
    }
    return $results;
}

// ─── DASHBOARD STATS (FIXED) ─────────────────────────────────────────────────

function getDashboardStats(string $semester, string $yearLevel): array {
    $conn = getDB();
    $s = $conn->real_escape_string($semester);
    $y = $conn->real_escape_string($yearLevel);
    
    return [
        'total_teachers' => (int)$conn->query("SELECT COUNT(*) c FROM teachers WHERE status='active'")->fetch_assoc()['c'],
        'total_subjects' => (int)$conn->query("SELECT COUNT(*) c FROM subjects WHERE status='active' AND semester='$s' AND year_level='$y'")->fetch_assoc()['c'],
        'total_assigned' => (int)$conn->query("SELECT COUNT(*) c FROM assignments WHERE semester='$s' AND year_level='$y' AND status='active'")->fetch_assoc()['c'],
        'total_overloads'=> (int)$conn->query("SELECT COUNT(*) c FROM assignments WHERE semester='$s' AND year_level='$y' AND status='active' AND is_overload=1")->fetch_assoc()['c'],
        'unassigned'     => (int)$conn->query("SELECT COUNT(*) c FROM subjects WHERE status='active' AND semester='$s' AND year_level='$y' AND id NOT IN (SELECT subject_id FROM assignments WHERE semester='$s' AND year_level='$y' AND status='active')")->fetch_assoc()['c'],
        'manual_count'   => (int)$conn->query("SELECT COUNT(*) c FROM assignments WHERE semester='$s' AND year_level='$y' AND assignment_type='manual' AND status='active'")->fetch_assoc()['c'],
    ];
}
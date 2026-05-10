<?php
// ফাইল: Result_system/mark_entry_subject.php
session_start();
error_reporting(0);

if(!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
include 'header_teacher.php'; 
include 'db_config.php';

if(file_exists('log_function.php')) {
    include 'log_function.php';
} elseif(file_exists('log_helper.php')) {
    include 'log_helper.php';
}

$login_id = $_SESSION['user_id'];
$login_name = $_SESSION['username'];
$user_type = $_SESSION['user_type'] ?? 'teacher';

// ২. আইডি হান্টিং লজিক
$all_possible_ids = [];
$all_possible_ids[] = $login_id;
$all_possible_ids[] = $login_name;

try {
    $stmt = $pdo_att->prepare("SELECT id FROM teachers WHERE name = ?");
    $stmt->execute([$login_name]);
    while($row = $stmt->fetch()) { $all_possible_ids[] = $row['id']; }
} catch(Exception $e) {}

try {
    $stmt = $pdo_result->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->execute([$login_name]);
    while($row = $stmt->fetch()) { $all_possible_ids[] = $row['id']; }
} catch(Exception $e) {}

$all_possible_ids = array_unique($all_possible_ids);

// ৩. ডাটা লোড
$assigned_data = [];
$found_count = 0;
try {
    if ($user_type == 'admin') {
        $sql = "SELECT st.class_name, st.section_name, st.subject_id, s.subject_name 
                FROM school_result_db.subject_teachers st
                JOIN school_result_db.subjects s ON st.subject_id = s.id";
        $stmt = $pdo_result->query($sql);
    } else {
        $placeholders = implode(',', array_fill(0, count($all_possible_ids), '?'));
        $sql = "SELECT st.class_name, st.section_name, st.subject_id, s.subject_name 
                FROM school_result_db.subject_teachers st
                JOIN school_result_db.subjects s ON st.subject_id = s.id
                WHERE st.teacher_id IN ($placeholders)";
        $stmt = $pdo_result->prepare($sql);
        $stmt->execute(array_values($all_possible_ids));
    }
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $found_count = count($rows);
    foreach($rows as $row) {
        $assigned_data[$row['class_name']][$row['section_name']][] = [
            'id' => $row['subject_id'], 'name' => $row['subject_name']
        ];
    }
} catch (Exception $e) {}

// =================== 🔴 DEADLINE & LOCK CHECK (Section Wise for ST) ===================
if(isset($_POST['search']) || isset($_POST['save_marks'])) {
    $chk_exam = $_POST['exam_id'];
    $chk_class = $_POST['class_name'];
    $chk_section = $_POST['section_name'];
    $current_time = date('Y-m-d H:i:s');

    $stmt_dl = $pdo_result->prepare("SELECT * FROM exam_deadlines WHERE exam_id=? AND class_name=? AND section_name=?");
    $stmt_dl->execute([$chk_exam, $chk_class, $chk_section]);
    $deadline = $stmt_dl->fetch();

    if($deadline) {
        // ১. সময় শেষ কিনা
        if($current_time > $deadline['last_date']) {
            echo "<div class='container mt-5'><div class='alert alert-warning text-center shadow p-5 border border-danger'>
                  <h2 class='display-4 text-danger'><i class='fas fa-clock'></i> সময় শেষ!</h2>
                  <p class='lead'>এই সেকশনের ({$chk_section}) মার্ক এন্ট্রির সময়সীমা পার হয়ে গেছে।</p>
                  <h5 class='bg-white d-inline-block px-3 py-1 rounded'>Last Date: ".date('d-M-Y h:i A', strtotime($deadline['last_date']))."</h5>
                  <br><br><a href='index.php' class='btn btn-dark'>ড্যাশবোর্ড</a>
                  </div></div>";
            include 'footer_teacher.php'; exit;
        }

        // ২. সাবজেক্ট টিচার লক কিনা (st_status)
        if($deadline['st_status'] == 'closed') {
            echo "<div class='container mt-5'><div class='alert alert-danger text-center shadow p-5'>
                  <h2 class='display-4'><i class='fas fa-user-lock'></i> অ্যাক্সেস বন্ধ!</h2>
                  <p class='lead'>এডমিন এই সেকশনের (Class $chk_class - Section $chk_section) জন্য <br><b>Subject Teacher</b> প্যানেল লক করে রেখেছেন।</p>
                  <a href='index.php' class='btn btn-dark'>ড্যাশবোর্ড</a>
                  </div></div>";
            include 'footer_teacher.php'; exit;
        }
    }
}
// =================== END CHECK ===================

// ৪. সার্চ লজিক
$students = [];
$msg = "";
if(isset($_POST['search'])) {
    $sql = "SELECT s.id, s.name, s.roll_number, m.mcq_mark, m.written_mark, m.practical_mark, m.total_mark 
            FROM attendance.students s 
            LEFT JOIN school_result_db.marks m ON s.id = m.student_id AND m.exam_id = ? AND m.subject_id = ?
            WHERE s.class = ? AND s.section = ? ORDER BY s.roll_number ASC";
    $stmt = $pdo_att->prepare($sql);
    $stmt->execute([$_POST['exam_id'], $_POST['subject_id'], $_POST['class_name'], $_POST['section_name']]);
    $students = $stmt->fetchAll();
    if(!$students) $msg = "<div class='alert alert-warning'>কোনো ছাত্র পাওয়া যায়নি!</div>";
}

// ৫. সেভ লজিক
if(isset($_POST['save_marks'])) {
    $c=0;
    $change_logs = []; 

    foreach($_POST['student_ids'] as $sid) {
        $m_new = (strtoupper(trim($_POST['mcq'][$sid] ?? ''))=='A') ? -1 : ($_POST['mcq'][$sid] ?? 0);
        $w_new = (strtoupper(trim($_POST['written'][$sid] ?? ''))=='A') ? -1 : ($_POST['written'][$sid] ?? 0);
        $p_new = (strtoupper(trim($_POST['practical'][$sid] ?? ''))=='A') ? -1 : ($_POST['practical'][$sid] ?? 0);
        
        $m_new = ($m_new === '') ? 0 : $m_new;
        $w_new = ($w_new === '') ? 0 : $w_new;
        $p_new = ($p_new === '') ? 0 : $p_new;

        $t = ($m_new<0?0:$m_new) + ($w_new<0?0:$w_new) + ($p_new<0?0:$p_new);
        $gp=0;$gl='F'; 
        if($t>=33){$gp=1;$gl='D';} if($t>=40){$gp=2;$gl='C';} if($t>=50){$gp=3;$gl='B';} 
        if($t>=60){$gp=3.5;$gl='A-';} if($t>=70){$gp=4;$gl='A';} if($t>=80){$gp=5;$gl='A+';}

        $old_sql = "SELECT mcq_mark, written_mark, practical_mark FROM school_result_db.marks 
                    WHERE exam_id=? AND student_id=? AND subject_id=?";
        $stmt_old = $pdo_result->prepare($old_sql);
        $stmt_old->execute([$_POST['exam_id'], $sid, $_POST['subject_id']]);
        $old_data = $stmt_old->fetch(PDO::FETCH_ASSOC);

        $diff_msg = [];
        $roll = $_POST['roll'][$sid] ?? $sid;
        
        $m_old = $old_data ? $old_data['mcq_mark'] : 0;
        $w_old = $old_data ? $old_data['written_mark'] : 0;
        $p_old = $old_data ? $old_data['practical_mark'] : 0;

        if($m_new != $m_old) $diff_msg[] = "MCQ: $m_old->$m_new";
        if($w_new != $w_old) $diff_msg[] = "Wr: $w_old->$w_new";
        if($p_new != $p_old) $diff_msg[] = "Pr: $p_old->$p_new";

        if(!empty($diff_msg)) {
            $change_logs[] = "Roll $roll (" . implode(', ', $diff_msg) . ")";
        }

        $pdo_result->prepare("INSERT INTO school_result_db.marks (exam_id, student_id, class_name, subject_id, mcq_mark, written_mark, practical_mark, total_mark, grade_point, letter_grade) VALUES (?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE mcq_mark=?, written_mark=?, practical_mark=?, total_mark=?, grade_point=?, letter_grade=?")
        ->execute([$_POST['exam_id'], $sid, $_POST['class_name'], $_POST['subject_id'], $m_new, $w_new, $p_new, $t, $gp, $gl, $m_new, $w_new, $p_new, $t, $gp, $gl]);
        $c++;
    }

    if(!empty($change_logs)) {
        $log_str = "Update in Class {$_POST['class_name']} ({$_POST['section_name']}). Changes: " . implode(' | ', $change_logs);
        
        if(function_exists('saveLog')) {
            saveLog($pdo_result, 'Update Marks', $log_str);
        } else {
            $ip = $_SERVER['REMOTE_ADDR'];
            $pdo_result->prepare("INSERT INTO activity_logs (user_id, username, role, action, details, ip_address) VALUES (?, ?, ?, 'Update Marks', ?, ?)")
            ->execute([$login_id, $login_name, $user_type, $log_str, $ip]);
        }
    }
    
    $msg = "<div class='alert alert-success'>$c জন ছাত্রের মার্কস সেভ হয়েছে!</div>";
}
?>

<div class="container mt-4">
    <?php if($found_count == 0): ?>
    <div class="alert alert-danger shadow">
        <strong>⚠️ সতর্কতা:</strong> আপনার আইডিতে কোনো সাবজেক্ট বা ক্লাস অ্যাসাইন করা নেই।
    </div>
    <?php endif; ?>

    <h3 class="text-primary border-bottom pb-2">বিষয়ভিত্তিক মার্ক এন্ট্রি</h3>
    <?php echo $msg; ?>
    
    <div class="card shadow bg-light">
        <div class="card-body">
            <form method="POST">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label>পরীক্ষা</label>
                        <select name="exam_id" class="form-control" required>
                            <option value="">Select Exam</option>
                            <?php 
                            $exs = $pdo_result->query("SELECT * FROM school_result_db.exams ORDER BY id DESC")->fetchAll();
                            foreach($exs as $e) echo "<option value='{$e['id']}'>{$e['exam_name']}</option>"; 
                            ?>
                        </select>
                    </div>
                    <div class="col-md-3"><label>ক্লাস</label><select name="class_name" id="dd_class" class="form-control" required><option value="">Select Class</option></select></div>
                    <div class="col-md-3"><label>সেকশন</label><select name="section_name" id="dd_section" class="form-control" required><option value="">Select Section</option></select></div>
                    <div class="col-md-3"><label>বিষয়</label><select name="subject_id" id="dd_subject" class="form-control" required><option value="">Select Subject</option></select></div>
                    <div class="col-12"><button type="submit" name="search" class="btn btn-primary w-100">লোড করুন</button></div>
                </div>
            </form>
        </div>
    </div>
    
    <?php if(!empty($students)): ?>
    <form method="POST">
        <input type="hidden" name="exam_id" value="<?=$_POST['exam_id']?>">
        <input type="hidden" name="class_name" value="<?=$_POST['class_name']?>">
        <input type="hidden" name="section_name" value="<?=$_POST['section_name']?>">
        <input type="hidden" name="subject_id" value="<?=$_POST['subject_id']?>">
        
        <div class="table-responsive card mt-2">
            <table class="table table-bordered text-center mb-0">
                <thead class="bg-light"><tr><th>Name</th><th>MCQ</th><th>Written</th><th>Prac</th><th>Total</th></tr></thead>
                <tbody>
                <?php foreach($students as $s): ?>
                    <tr>
                        <td class="text-start">
                            <input type="hidden" name="student_ids[]" value="<?=$s['id']?>">
                            <input type="hidden" name="roll[<?=$s['id']?>]" value="<?=$s['roll_number']?>"> <b><?=$s['name']?></b><br><small>Roll: <?=$s['roll_number']?></small>
                        </td>
                        <td><input type="text" name="mcq[<?=$s['id']?>]" class="form-control text-center" value="<?=($s['mcq_mark']==-1?'A':$s['mcq_mark'])?>"></td>
                        <td><input type="text" name="written[<?=$s['id']?>]" class="form-control text-center" value="<?=($s['written_mark']==-1?'A':$s['written_mark'])?>"></td>
                        <td><input type="text" name="practical[<?=$s['id']?>]" class="form-control text-center" value="<?=($s['practical_mark']==-1?'A':$s['practical_mark'])?>"></td>
                        <td class="fw-bold"><?=$s['total_mark']?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="mt-2"><button type="submit" name="save_marks" class="btn btn-success w-100">Save Marks</button></div>
    </form>
    <?php endif; ?>
</div>

<script>
var dbData = <?php echo json_encode($assigned_data); ?>;
var cDD = document.getElementById('dd_class');
var sDD = document.getElementById('dd_section');
var subDD = document.getElementById('dd_subject');

window.onload = function() {
    if(Object.keys(dbData).length === 0) { console.log("No Data Found."); }
    for(var c in dbData) { 
        var o = document.createElement('option'); 
        o.value = c; o.text = c; 
        cDD.add(o); 
    }
};

cDD.addEventListener('change', function(){
    sDD.innerHTML = '<option value="">Select Section</option>'; 
    subDD.innerHTML = '<option value="">Select Subject</option>';
    if(dbData[this.value]) { 
        for(var s in dbData[this.value]) { 
            var o = document.createElement('option'); 
            o.value = s; o.text = s; 
            sDD.add(o); 
        } 
    }
});

sDD.addEventListener('change', function(){
    subDD.innerHTML = '<option value="">Select Subject</option>';
    var c = cDD.value;
    var s = this.value;
    if(dbData[c] && dbData[c][s]) { 
        dbData[c][s].forEach(function(sb){ 
            var o = document.createElement('option'); 
            o.value = sb.id; o.text = sb.name; 
            subDD.add(o); 
        }); 
    }
});
</script>
<?php include 'footer_teacher.php'; ?>
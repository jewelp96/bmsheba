<?php
// ফাইল: Result_system/mark_entry_class_teacher.php
session_start();
error_reporting(0);

if(!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
include 'header_teacher.php'; 
include 'db_config.php';

// ১. লগ ফাংশন ইনক্লুড
if(file_exists('log_function.php')) {
    include 'log_function.php';
} elseif(file_exists('log_helper.php')) {
    include 'log_helper.php';
}

$my_id = $_SESSION['user_id'];       
$my_name = $_SESSION['username'];    
$user_type = $_SESSION['user_type'] ?? 'teacher';

// ২. ক্লাস লোড
$ct_data = [];
try {
    if ($user_type == 'admin') {
        $sql = "SELECT DISTINCT class_name, section_name FROM school_result_db.class_teachers";
        $stmt = $pdo_result->query($sql);
    } else {
        $sql = "SELECT DISTINCT class_name, section_name FROM school_result_db.class_teachers 
                WHERE teacher_id = ? OR teacher_id = ?";
        $stmt = $pdo_result->prepare($sql);
        $stmt->execute([$my_id, $my_name]);
    }
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $ct_data[$row['class_name']][] = $row['section_name'];
    }
} catch (Exception $e) {}

// =================== 🔴 DEADLINE & LOCK CHECK (Section Wise for CT) ===================
if(isset($_POST['search']) || isset($_POST['save_marks'])) {
    $chk_exam = $_POST['exam_id'];
    $chk_class = $_POST['class_name'];
    $chk_section = $_POST['section_name'];
    $current_time = date('Y-m-d H:i:s');

    // নির্দিষ্ট সেকশনের ডেডলাইন চেক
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

        // ২. ক্লাস টিচার লক কিনা (ct_status)
        if($deadline['ct_status'] == 'closed') {
            echo "<div class='container mt-5'><div class='alert alert-danger text-center shadow p-5'>
                  <h2 class='display-4'><i class='fas fa-user-lock'></i> অ্যাক্সেস বন্ধ!</h2>
                  <p class='lead'>এডমিন এই সেকশনের (Class $chk_class - Section $chk_section) জন্য <br><b>Class Teacher</b> প্যানেল লক করে রেখেছেন।</p>
                  <a href='index.php' class='btn btn-dark'>ড্যাশবোর্ড</a>
                  </div></div>";
            include 'footer_teacher.php'; exit;
        }
    }
}
// =================== END CHECK ===================

// ৩. সার্চ লজিক
$students = [];
$msg = "";
if(isset($_POST['search'])) {
    $sql = "SELECT s.id, s.name, s.roll_number, 
            m.mcq_mark, m.written_mark, m.practical_mark, m.total_mark 
            FROM attendance.students s 
            LEFT JOIN school_result_db.marks m ON s.id = m.student_id 
            AND m.exam_id = ? AND m.subject_id = ?
            WHERE s.class = ? AND s.section = ? ORDER BY s.roll_number ASC";
    
    $stmt = $pdo_att->prepare($sql);
    $stmt->execute([$_POST['exam_id'], $_POST['subject_id'], $_POST['class_name'], $_POST['section_name']]);
    $students = $stmt->fetchAll();
    
    if(!$students) $msg = "<div class='alert alert-warning'>কোনো ছাত্র পাওয়া যায়নি!</div>";
}

// ৪. সাবজেক্ট লোড
$all_subjects = [];
$sub_sql = $pdo_result->query("SELECT id, subject_name, class_name FROM school_result_db.subjects ORDER BY id ASC");
while($row = $sub_sql->fetch(PDO::FETCH_ASSOC)) {
    $all_subjects[$row['class_name']][] = [
        'id' => $row['id'],
        'name' => $row['subject_name']
    ];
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
        if($t>=80){$gp=5;$gl='A+';} elseif($t>=70){$gp=4;$gl='A';} elseif($t>=60){$gp=3.5;$gl='A-';}
        elseif($t>=50){$gp=3;$gl='B';} elseif($t>=40){$gp=2;$gl='C';} elseif($t>=33){$gp=1;$gl='D';}

        // লগ লজিক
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
        $log_str = "CT Update in Class {$_POST['class_name']} ({$_POST['section_name']}). Changes: " . implode(' | ', $change_logs);
        if(function_exists('saveLog')) {
            saveLog($pdo_result, 'Update Marks', $log_str);
        } else {
            $ip = $_SERVER['REMOTE_ADDR'];
            $pdo_result->prepare("INSERT INTO activity_logs (user_id, username, role, action, details, ip_address) VALUES (?, ?, ?, 'Update Marks', ?, ?)")
            ->execute([$my_id, $my_name, $user_type, $log_str, $ip]);
        }
    }

    $msg = "<div class='alert alert-success'>$c জন ছাত্রের মার্কস আপডেট হয়েছে!</div>";
}

function showMark($val) {
    if($val == -1) return 'A';
    if($val == 0 || $val == 0.00 || $val == '') return ''; 
    return $val;
}
?>

<div class="container mt-4">
    <h3 class="text-success border-bottom pb-2">শ্রেণি শিক্ষকের প্যানেল</h3>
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
                    <div class="col-md-3"><label>ক্লাস</label><select name="class_name" id="ct_class" class="form-control" required><option value="">Select Class</option></select></div>
                    <div class="col-md-3"><label>সেকশন</label><select name="section_name" id="ct_section" class="form-control" required><option value="">Select Class First</option></select></div>
                    <div class="col-md-3"><label style="color:red; font-weight:bold;">বিষয় (ID সহ)</label><select name="subject_id" id="ct_subject" class="form-control" required><option value="">Select Class First</option></select></div>
                    <div class="col-12"><button type="submit" name="search" class="btn btn-success w-100">ডাটা লোড করুন</button></div>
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
            
            <div class="table-responsive card mt-4 shadow border-0">
                <div class="card-header bg-white"><h6 class="m-0 fw-bold text-success">মার্কস এন্ট্রি (০ এর বদলে ফাঁকা ঘর)</h6></div>
                <table class="table table-bordered text-center mb-0 align-middle">
                    <thead class="bg-light"><tr><th width="30%">Name</th><th>MCQ</th><th>Written</th><th>Practical</th><th>Total</th></tr></thead>
                    <tbody>
                    <?php foreach($students as $s): ?>
                        <tr>
                            <td class="text-start ps-3">
                                <input type="hidden" name="student_ids[]" value="<?=$s['id']?>">
                                <input type="hidden" name="roll[<?=$s['id']?>]" value="<?=$s['roll_number']?>"> <b><?=$s['name']?></b><br><small class="text-muted">Roll: <?=$s['roll_number']?></small>
                            </td>
                            <td><input type="text" name="mcq[<?=$s['id']?>]" class="form-control text-center fw-bold" placeholder="-" value="<?= showMark($s['mcq_mark']) ?>"></td>
                            <td><input type="text" name="written[<?=$s['id']?>]" class="form-control text-center fw-bold" placeholder="-" value="<?= showMark($s['written_mark']) ?>"></td>
                            <td><input type="text" name="practical[<?=$s['id']?>]" class="form-control text-center fw-bold" placeholder="-" value="<?= showMark($s['practical_mark']) ?>"></td>
                            <td class="fw-bold text-primary"><?= ($s['total_mark'] == 0 ? '-' : $s['total_mark']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <div class="card-footer bg-white p-3"><button type="submit" name="save_marks" class="btn btn-success w-100 fw-bold">Update Marks</button></div>
            </div>
        </form>
    <?php endif; ?>
</div>

<script>
var ctData = <?php echo json_encode($ct_data); ?>;
var allSubjects = <?php echo json_encode($all_subjects); ?>;
var c=document.getElementById('ct_class'), s=document.getElementById('ct_section'), sub=document.getElementById('ct_subject');

window.onload=function(){ for(var k in ctData){ var o=document.createElement('option'); o.value=k; o.text=k; c.add(o); } };
c.addEventListener('change',function(){
    s.innerHTML='<option value="">Select Section</option>'; sub.innerHTML='<option value="">Select Subject</option>';
    if(ctData[this.value]) { ctData[this.value].forEach(function(x){ var o=document.createElement('option'); o.value=x; o.text=x; s.add(o); }); }
    if(allSubjects[this.value]) { allSubjects[this.value].forEach(function(x){ var o=document.createElement('option'); o.value=x.id; o.text=x.name+" (ID: "+x.id+")"; sub.add(o); }); }
});
</script>
<?php include 'footer_teacher.php'; ?>
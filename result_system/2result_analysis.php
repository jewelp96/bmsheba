<?php
// ফাইল: Result_system/result_analysis.php
session_start();
include 'db_config.php';

// ১. সিকিউরিটি চেক
$allowed_roles = ['admin', 'teacher', 'class_teacher'];
$user_type = $_SESSION['user_type'] ?? ''; 
$user_id = $_SESSION['user_id'] ?? 0;
$username = $_SESSION['username'] ?? '';

if(!isset($_SESSION['user_id']) || !in_array($user_type, $allowed_roles)) {
    die("<div class='alert alert-danger text-center mt-5'>
            <h3>Access Denied!</h3>
            <p>User Type: $user_type</p>
         </div>");
}

// হেডার ইনক্লুড
if($user_type == 'admin') { 
    include 'header.php'; 
} else { 
    include 'header_teacher.php'; 
}

// --- টিচার রেস্ট্রিকশন লজিক ---
$assigned_class = '';
$assigned_section = '';
$is_teacher = ($user_type == 'teacher' || $user_type == 'class_teacher');

if($is_teacher) {
    // ১. প্রথমে ID দিয়ে 'class_teachers' টেবিলে খোঁজা
    $stmt_t = $pdo_result->prepare("SELECT * FROM class_teachers WHERE teacher_id = ?");
    $stmt_t->execute([$user_id]);
    $teacher_info = $stmt_t->fetch();

    // ২. যদি ID দিয়ে না পায়, তবে Username দিয়ে খোঁজা
    if(!$teacher_info && !empty($username)) {
        $stmt_t = $pdo_result->prepare("SELECT * FROM class_teachers WHERE teacher_id = ?");
        $stmt_t->execute([$username]);
        $teacher_info = $stmt_t->fetch();
    }

    // ৩. ব্যাকআপ টেবিল চেক
    if(!$teacher_info) {
        $stmt_backup = $pdo_result->prepare("SELECT * FROM class_teacher_assign WHERE teacher_id = ?");
        $stmt_backup->execute([$user_id]);
        $teacher_info = $stmt_backup->fetch();
    }

    if($teacher_info) {
        $assigned_class = $teacher_info['class'] ?? $teacher_info['class_name'] ?? '';
        $assigned_section = $teacher_info['section'] ?? $teacher_info['sec'] ?? $teacher_info['section_name'] ?? '';
    } 

    if(empty($assigned_class)) {
        echo "<div class='alert alert-warning text-center mt-3 no-print'>
                <h4>⚠️ ক্লাস পাওয়া যায়নি!</h4>
                <p>আপনার প্রোফাইলে কোনো ক্লাস অ্যাসাইন করা নেই। এডমিনের সাথে যোগাযোগ করুন।</p>
              </div>";
    }
}

// --- ইনপুট রিসিভ ---
$exam_id = $_GET['exam_id'] ?? '';
$prev_exam_id = $_GET['prev_exam_id'] ?? ''; // ২য় এক্সাম (Combined এর জন্য)
$result_mode = $_GET['result_mode'] ?? 'single'; // Single বা Combined
$selected_criteria = $_GET['criteria'] ?? []; 

// ক্লাস ও সেকশন সেট করা
if($is_teacher) {
    $class_name = $assigned_class;
    $section_name = $assigned_section;
} else {
    $class_name = $_GET['class_name'] ?? '';
    $section_name = $_GET['section_name'] ?? '';
}

// --- হেল্পার ফাংশন ---
function isSubjectPassed($wr, $wr_pass, $mcq, $mcq_pass, $prac, $prac_pass) {
    if($wr < 0 || $mcq < 0 || $prac < 0) return false; // Absent
    
    $wr = (float)$wr; $mcq = (float)$mcq; $prac = (float)$prac;
    
    if($wr_pass > 0 && $wr < $wr_pass) return false;
    if($mcq_pass > 0 && $mcq < $mcq_pass) return false;
    if($prac_pass > 0 && $prac < $prac_pass) return false;
    
    return true;
}

function getMarkVal($val) {
    return ($val == -1 || $val == '') ? 0 : $val;
}

// --- প্রসেসিং ---
$analysis_data = [];
for($i=0; $i<=15; $i++) $analysis_data[$i] = []; 
$exam_info_str = "";

if($exam_id && $class_name && $section_name) {
    // এক্সাম নাম
    $stmt_ex = $pdo_result->prepare("SELECT exam_name FROM exams WHERE id=?");
    $stmt_ex->execute([$exam_id]);
    $ex1 = $stmt_ex->fetch();
    $exam_info_str = $ex1['exam_name'];

    if($result_mode == 'combined' && $prev_exam_id) {
        $stmt_ex->execute([$prev_exam_id]);
        $ex2 = $stmt_ex->fetch();
        $exam_info_str .= " + " . $ex2['exam_name'] . " (Avg)";
    }

    $stmt_stu = $pdo_att->prepare("SELECT * FROM students WHERE class=? AND section=? ORDER BY roll_number ASC");
    $stmt_stu->execute([$class_name, $section_name]);
    $students = $stmt_stu->fetchAll();

    $stmt_sub = $pdo_result->prepare("SELECT * FROM subjects WHERE class_name=?");
    $stmt_sub->execute([$class_name]);
    $subjects = $stmt_sub->fetchAll();

    foreach($students as $stu) {
        $fail_count = 0;
        $failed_subjects = [];

        foreach($subjects as $sub) {
            // মার্ক ১
            $stmt_m = $pdo_result->prepare("SELECT * FROM marks WHERE student_id=? AND subject_id=? AND exam_id=?");
            $stmt_m->execute([$stu['id'], $sub['id'], $exam_id]);
            $m1 = $stmt_m->fetch();

            $wr_final = 0; $mcq_final = 0; $prac_final = 0;
            $is_absent = false;

            if($result_mode == 'combined') {
                // মার্ক ২ (Combined)
                $stmt_m->execute([$stu['id'], $sub['id'], $prev_exam_id]);
                $m2 = $stmt_m->fetch();

                if($m1 && $m2) {
                    $wr_final = (getMarkVal($m1['written_mark']) + getMarkVal($m2['written_mark'])) / 2;
                    $mcq_final = (getMarkVal($m1['mcq_mark']) + getMarkVal($m2['mcq_mark'])) / 2;
                    $prac_final = (getMarkVal($m1['practical_mark']) + getMarkVal($m2['practical_mark'])) / 2;
                } elseif($m1) {
                    $wr_final = getMarkVal($m1['written_mark']);
                    $mcq_final = getMarkVal($m1['mcq_mark']);
                    $prac_final = getMarkVal($m1['practical_mark']);
                } else {
                    $is_absent = true;
                }
            } else {
                // Single Exam
                if($m1) {
                    $wr_final = $m1['written_mark'];
                    $mcq_final = $m1['mcq_mark'];
                    $prac_final = $m1['practical_mark'];
                } else {
                    $is_absent = true;
                }
            }

            if(!$is_absent) {
                // রাউন্ড করা (পয়েন্ট সমস্যা এড়াতে)
                $pass = isSubjectPassed(round($wr_final), $sub['wr_pass'], round($mcq_final), $sub['mcq_pass'], round($prac_final), $sub['prac_pass']);
                if(!$pass) { $fail_count++; $failed_subjects[] = $sub['subject_name']; }
            } else {
                $fail_count++; $failed_subjects[] = $sub['subject_name']."(A)";
            }
        }

        $stu_info = [
            'name' => $stu['name'], 'roll' => $stu['roll_number'], 'id' => $stu['id'],
            'list' => implode(", ", $failed_subjects)
        ];

        if(isset($analysis_data[$fail_count])) {
            $analysis_data[$fail_count][] = $stu_info;
        } else {
            $analysis_data[10][] = $stu_info; 
        }
    }
}
?>

<style>
    .criteria-box { background: #f8f9fa; border: 1px solid #ddd; padding: 15px; border-radius: 5px; }
    .form-check-label { font-weight: bold; cursor: pointer; }
    @media print {
        .no-print { display: none !important; }
        .page-break { page-break-before: always; }
        .print-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .print-table th, .print-table td { border: 1px solid black; padding: 5px; text-align: center; }
        body { background: white; }
    }
    .fail-card { margin-bottom: 30px; border: 1px solid #ccc; }
    .fail-header { padding: 10px; font-weight: bold; color: white; text-align: center; }
    .bg-pass { background: #198754; } 
    .bg-fail { background: #dc3545; }
    .bg-warn { background: #ffc107; color: black; }
</style>

<div class="container mt-4 mb-5">
    
    <div class="card shadow-sm border-0 no-print mb-4">
        <div class="card-header bg-dark text-white">
            <h5 class="m-0"><i class="fas fa-filter"></i> ফেইল লিস্ট জেনারেটর (Fail List Filter)</h5>
        </div>
        <div class="card-body">
            <form method="GET" action="">
                <div class="row g-3">
                    
                    <div class="col-md-3">
                        <label class="fw-bold text-danger">রেজাল্ট মোড</label>
                        <select name="result_mode" class="form-control border-danger" onchange="this.form.submit()">
                            <option value="single" <?= ($result_mode == 'single') ? 'selected' : '' ?>>Single Exam</option>
                            <option value="combined" <?= ($result_mode == 'combined') ? 'selected' : '' ?>>Combined (Grand Final)</option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="fw-bold">পরীক্ষা (Latest)</label>
                        <select name="exam_id" class="form-control" required>
                            <option value="">Select Exam</option>
                            <?php
                            $exams = $pdo_result->query("SELECT * FROM exams ORDER BY id DESC")->fetchAll();
                            foreach($exams as $ex) echo "<option value='{$ex['id']}' ".($exam_id==$ex['id']?'selected':'').">{$ex['exam_name']}</option>";
                            ?>
                        </select>
                    </div>

                    <?php if($result_mode == 'combined'): ?>
                    <div class="col-md-3">
                        <label class="fw-bold text-primary">পূর্ববর্তী পরীক্ষা (Previous)</label>
                        <select name="prev_exam_id" class="form-control" required>
                            <option value="">Select Previous Exam</option>
                            <?php foreach($exams as $ex) echo "<option value='{$ex['id']}' ".($prev_exam_id==$ex['id']?'selected':'').">{$ex['exam_name']}</option>"; ?>
                        </select>
                    </div>
                    <?php endif; ?>

                    <div class="col-md-2">
                        <label>ক্লাস</label>
                        <?php if($is_teacher): ?>
                            <input type="text" class="form-control bg-light" value="<?= $assigned_class ?>" readonly>
                            <input type="hidden" name="class_name" value="<?= $assigned_class ?>">
                        <?php else: ?>
                            <select name="class_name" id="class_select" class="form-control" required>
                                <option value="">Class</option>
                                <?php
                                $cl = $pdo_att->query("SELECT DISTINCT class FROM students ORDER BY class ASC")->fetchAll();
                                foreach($cl as $c) echo "<option value='{$c['class']}' ".($class_name==$c['class']?'selected':'').">{$c['class']}</option>";
                                ?>
                            </select>
                        <?php endif; ?>
                    </div>

                    <div class="col-md-2">
                        <label>সেকশন</label>
                        <?php if($is_teacher): ?>
                            <input type="text" class="form-control bg-light" value="<?= $assigned_section ?>" readonly>
                            <input type="hidden" name="section_name" value="<?= $assigned_section ?>">
                        <?php else: ?>
                            <select name="section_name" id="section_select" class="form-control" required>
                                <option value="<?= $section_name ?>"><?= $section_name ? $section_name : 'Sec' ?></option>
                            </select>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="row mt-3">
                    <div class="col-12">
                         <div class="criteria-box">
                            <label class="mb-2 text-danger fw-bold">কোন কোন লিস্ট দেখতে চান? (টিক দিন)</label> <br>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="criteria[]" value="0" id="c0" <?= (in_array('0', $selected_criteria))?'checked':'' ?>>
                                <label class="form-check-label text-success" for="c0">✅ All Pass</label>
                            </div>
                            <?php for($i=1; $i<=10; $i++): ?>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="criteria[]" value="<?= $i ?>" id="c<?= $i ?>" <?= (in_array($i, $selected_criteria))?'checked':'' ?>>
                                <label class="form-check-label" for="c<?= $i ?>"><?= $i ?> Fail</label>
                            </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                    <div class="col-12 mt-3 text-center">
                        <button type="submit" class="btn btn-primary fw-bold px-5">🔍 লিস্ট তৈরি করুন</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <?php if($exam_id && !empty($selected_criteria)): ?>
        
        <div class="no-print text-center mb-4">
            <button onclick="window.print()" class="btn btn-warning fw-bold px-4 shadow">
                <i class="fas fa-print"></i> প্রিন্ট করুন
            </button>
        </div>

        <?php 
        $has_data = false;
        foreach($selected_criteria as $index => $fail_qty): 
            if(!isset($analysis_data[$fail_qty]) || count($analysis_data[$fail_qty]) == 0) continue;
            $has_data = true;
            $bg = ($fail_qty == 0) ? 'bg-pass' : (($fail_qty <= 2) ? 'bg-warn' : 'bg-fail');
            $title = ($fail_qty == 0) ? "🎉 সব বিষয়ে কৃতকার্য" : "⚠️ {$fail_qty} বিষয়ে অকৃতকার্য";
        ?>
            <div class="<?= ($index > 0) ? 'page-break' : '' ?>"></div>
            <div class="fail-card">
                <div class="fail-header <?= $bg ?>">
                    <h3 class="m-0"><?= $title ?></h3>
                    <small><?= $exam_info_str ?> | Class: <?= $class_name ?> (<?= $section_name ?>) | Total: <?= count($analysis_data[$fail_qty]) ?></small>
                </div>
                <div class="p-3">
                    <table class="table table-bordered table-striped text-center print-table">
                        <thead><tr><th>Roll</th><th>Name</th><th>ID</th><th>Details</th></tr></thead>
                        <tbody>
                            <?php foreach($analysis_data[$fail_qty] as $s): ?>
                                <tr>
                                    <td><?= $s['roll'] ?></td>
                                    <td class="text-start ps-3 fw-bold"><?= $s['name'] ?></td>
                                    <td><?= $s['id'] ?></td>
                                    <td class="<?= ($fail_qty==0)?'text-success fw-bold':'text-danger text-start ps-2' ?>">
                                        <?= ($fail_qty==0) ? 'Passed' : $s['list'] ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                     <div class="row mt-5 pt-4 d-none d-print-flex">
                        <div class="col-4 text-center"><span style="border-top:1px solid black;">Class Teacher</span></div>
                        <div class="col-4 text-center"><span style="border-top:1px solid black;">Exam Controller</span></div>
                        <div class="col-4 text-center"><span style="border-top:1px solid black;">Headmaster</span></div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if(!$has_data): ?><div class="alert alert-info text-center">No Data Found.</div><?php endif; ?>
    <?php endif; ?>
</div>

<?php if(!$is_teacher): ?>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(document).ready(function() {
    $('#class_select').change(function() {
        var class_name = $(this).val();
        $.ajax({ url: "get_dropdown_data.php", method: "POST", data: {action: 'get_sections', class_name: class_name}, success: function(data) { $('#section_select').html(data); } });
    });
});
</script>
<?php endif; ?>

<?php if($user_type == 'admin') { include 'footer.php'; } else { include 'footer_teacher.php'; } ?>
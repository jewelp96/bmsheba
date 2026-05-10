<?php
// ফাইল: Result_system/set_optional_subject.php
session_start();

// লগইন চেক
if(!isset($_SESSION['user_id'])) { 
    echo "<script>alert('Please Login First!'); window.location.href='../login.php';</script>";
    exit;
}

include 'header.php'; 
include 'db_config.php';

$host_name = $_SERVER['HTTP_HOST'];
$is_localhost = ($host_name == 'localhost' || $host_name == '127.0.0.1');
$message = "";

// ডাটাবেস নাম
$db_res = $is_localhost ? 'school_result_db' : 'mytkxyz1_school_result_db';
$db_att = $is_localhost ? 'attendance' : 'mytkxyz1_attendance';

// কানেকশন চেক
global $pdo_att;
if(!isset($pdo_att)) {
    try {
        $db_pass_temp = $is_localhost ? '' : 'আপনার_লাইভ_পাসওয়ার্ড'; 
        $pdo_att = new PDO("mysql:host=localhost;dbname=$db_att;charset=utf8mb4", "root", $db_pass_temp); 
        $pdo_att->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    } catch(PDOException $e) {
        if(isset($pdo_result)) { $pdo_att = $pdo_result; }
    }
}

// ১. সেকশন লোড করার লজিক (AJAX বা পেজ রিফ্রেশ ছাড়া সরাসরি ডাটাবেস থেকে)
// আমরা প্রথমে সব সেকশন লোড করে জাভাস্ক্রিপ্ট দিয়ে ফিল্টার করবো।
$all_sections = [];
try {
    $stmt = $pdo_att->query("SELECT DISTINCT class, section FROM students WHERE class IN ('9', '10') ORDER BY section ASC");
    while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $all_sections[$row['class']][] = $row['section'];
    }
} catch(Exception $e) {}

// ২. সেভ করার লজিক
if(isset($_POST['save_optional'])) {
    $updates = 0;
    if(isset($_POST['opt_sub'])){
        foreach($_POST['opt_sub'] as $student_id => $subject_id) {
            if($subject_id != "") {
                $sql = "UPDATE $db_att.students SET optional_subject_id = ? WHERE id = ?";
                $stmt = $pdo_att->prepare($sql);
                $stmt->execute([$subject_id, $student_id]);
                $updates++;
            }
        }
        $message = "<div class='alert alert-success shadow'>✅ সফলভাবে $updates জন ছাত্রের অপশনাল বিষয় আপডেট করা হয়েছে!</div>";
    }
}

// ইনপুট রিসিভ
$class_name = $_POST['class_name'] ?? '';
$section_name = $_POST['section_name'] ?? '';

?>

<div class="container mt-4 mb-5">
    <div class="card shadow border-0">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <h5 class="m-0"><i class="fas fa-book-reader"></i> অপশনাল সাবজেক্ট সেটআপ (Class 9-10)</h5>
            <a href="index.php" class="btn btn-sm btn-light text-primary fw-bold">ড্যাশবোর্ড</a>
        </div>
        <div class="card-body bg-light">
            <?php echo $message; ?>
            
            <form method="POST" class="row g-3 mb-4 p-3 bg-white border rounded shadow-sm">
                
                <div class="col-md-4">
                    <label class="form-label fw-bold small text-muted">ক্লাস সিলেক্ট করুন</label>
                    <select name="class_name" id="class_select" class="form-control" required>
                        <option value="">বাছুন...</option>
                        <option value="9" <?= $class_name=='9'?'selected':'' ?>>Class 9</option>
                        <option value="10" <?= $class_name=='10'?'selected':'' ?>>Class 10</option>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label fw-bold small text-muted">সেকশন নাম</label>
                    <select name="section_name" id="section_select" class="form-control" required>
                        <option value="">আগে ক্লাস সিলেক্ট করুন</option>
                        <?php if($section_name): ?>
                            <option value="<?= $section_name ?>" selected><?= $section_name ?></option>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="col-md-4 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100 fw-bold"><i class="fas fa-search"></i> ছাত্র লোড করুন</button>
                </div>
            </form>

            <?php if($class_name && $section_name): 
                // সাবজেক্ট লিস্ট আনা
                $sub_sql = "SELECT * FROM $db_res.subjects WHERE class_name LIKE ?";
                $stmt_sub = $pdo_result->prepare($sub_sql);
                $stmt_sub->execute(["%$class_name%"]); 
                $subjects = $stmt_sub->fetchAll();

                // ছাত্র লোড করা
                $stu_sql = "SELECT * FROM $db_att.students WHERE class = ? AND section = ? ORDER BY roll_number ASC";
                $stmt_stu = $pdo_att->prepare($stu_sql);
                $stmt_stu->execute([$class_name, $section_name]);
                $students = $stmt_stu->fetchAll();
            ?>
            
            <?php if(count($students) > 0): ?>
                <form method="POST">
                    <input type="hidden" name="class_name" value="<?= $class_name ?>">
                    <input type="hidden" name="section_name" value="<?= $section_name ?>">
                    
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover bg-white">
                            <thead class="table-dark text-center">
                                <tr>
                                    <th width="10%">রোল</th>
                                    <th width="30%">নাম ও আইডি</th>
                                    <th width="20%">বর্তমান অপশনাল</th>
                                    <th width="40%">অপশনাল পরিবর্তন করুন</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($students as $stu): ?>
                                <tr>
                                    <td class="text-center fw-bold"><?= $stu['roll_number'] ?></td>
                                    <td>
                                        <div class="fw-bold text-dark"><?= $stu['name'] ?></div>
                                        <div class="small text-muted">ID: <?= $stu['id'] ?></div>
                                    </td>
                                    <td class="text-center">
                                        <?php 
                                            $found = false;
                                            if(isset($stu['optional_subject_id']) && $stu['optional_subject_id'] > 0) {
                                                foreach($subjects as $s) {
                                                    if($s['id'] == $stu['optional_subject_id']) {
                                                        echo "<span class='badge bg-success'>".$s['subject_name']."</span>";
                                                        $found = true;
                                                        break;
                                                    }
                                                }
                                            }
                                            if(!$found) echo "<span class='badge bg-secondary'>সেট করা নেই</span>";
                                        ?>
                                    </td>
                                    <td>
                                        <select name="opt_sub[<?= $stu['id'] ?>]" class="form-control form-select-sm border-primary">
                                            <option value="">অপশনাল বাছুন...</option>
                                            <?php foreach($subjects as $sub): 
                                                $selected = (isset($stu['optional_subject_id']) && $stu['optional_subject_id'] == $sub['id']) ? 'selected' : '';
                                                echo "<option value='{$sub['id']}' $selected>{$sub['subject_name']}</option>";
                                            endforeach; ?>
                                        </select>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="text-center mt-4">
                        <button type="submit" name="save_optional" class="btn btn-success btn-lg px-5 shadow rounded-pill">
                            <i class="fas fa-save"></i> সব পরিবর্তন সংরক্ষণ করুন
                        </button>
                    </div>
                </form>
            <?php else: ?>
                <div class="alert alert-warning text-center p-4">
                    <h4>⚠️ কোনো ছাত্র পাওয়া যায়নি!</h4>
                    <p>ক্লাস বা সেকশন সঠিক কিনা চেক করুন।</p>
                </div>
            <?php endif; ?>

            <?php endif; ?>
        </div>
    </div>
</div>

<script>
    // পিএইচপি থেকে ডাটা জাভাস্ক্রিপ্টে নেওয়া
    var sectionData = <?php echo json_encode($all_sections); ?>;
    var classSelect = document.getElementById('class_select');
    var sectionSelect = document.getElementById('section_select');

    classSelect.addEventListener('change', function() {
        var selectedClass = this.value;
        sectionSelect.innerHTML = '<option value="">সেকশন বাছুন...</option>';

        if(selectedClass && sectionData[selectedClass]) {
            sectionData[selectedClass].forEach(function(sec) {
                var option = document.createElement('option');
                option.value = sec;
                option.text = sec;
                sectionSelect.add(option);
            });
        } else {
            sectionSelect.innerHTML = '<option value="">কোনো সেকশন পাওয়া যায়নি</option>';
        }
    });
</script>

<?php include 'footer.php'; ?>
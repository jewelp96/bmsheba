<?php
// ফাইল: Result_system/print_merit_list_ct.php
session_start();
if(!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
include 'header_teacher.php'; 
include 'db_config.php';

// ১. ক্লাস টিচারের তথ্য
$my_id = $_SESSION['user_id'];
$my_name = $_SESSION['username'];

// ২. অটোমেটিক ডিটেকশন: শিক্ষকের ক্লাস ও সেকশন বের করা
$assigned_class = '';
$assigned_section = '';
$found = false;

try {
    // class_teachers টেবিল থেকে তথ্য আনা হচ্ছে
    $sql = "SELECT * FROM class_teachers WHERE teacher_id = ? OR teacher_id = ? LIMIT 1";
    $stmt = $pdo_result->prepare($sql);
    $stmt->execute([$my_id, $my_name]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if($row) {
        $assigned_class = $row['class_name'];
        $assigned_section = $row['section_name'];
        $found = true;
    }
} catch(Exception $e) {}

// ৩. এক্সাম লিস্ট লোড
$exams = $pdo_result->query("SELECT * FROM exams ORDER BY id DESC")->fetchAll();
?>

<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card shadow border-0">
                <div class="card-header bg-primary text-white text-center py-3">
                    <h4 class="m-0"><i class="fas fa-trophy"></i> মেধা তালিকা প্রিন্ট প্যানেল</h4>
                    <small>শ্রেণি শিক্ষকের ড্যাশবোর্ড</small>
                </div>
                <div class="card-body p-4">
                    
                    <?php if(!$found): ?>
                        <div class="alert alert-danger text-center shadow-sm">
                            <h4><i class="fas fa-exclamation-circle"></i> এক্সেস ডিনাইড</h4>
                            <p>আপনি কোনো ক্লাসের "শ্রেণি শিক্ষক" হিসেবে নিযুক্ত নন।</p>
                        </div>
                    <?php else: ?>

                        <div class="text-center mb-4">
                            <h5 class="text-dark fw-bold">স্বাগতম, <?php echo $my_name; ?>!</h5>
                            <div class="badge bg-info text-dark fs-6 p-2">
                                আপনার ক্লাস: <?php echo $assigned_class; ?> | সেকশন: <?php echo $assigned_section; ?>
                            </div>
                        </div>

                        <form action="class_merit_list.php" method="POST" target="_blank">
                            
                            <input type="hidden" name="class" value="<?php echo $assigned_class; ?>">
                            <input type="hidden" name="section" value="<?php echo $assigned_section; ?>">

                            <div class="mb-3">
                                <label class="form-label fw-bold">ফলাফলের ধরন</label>
                                <select name="result_type" id="res_type" class="form-control form-select" onchange="toggleHalf()">
                                    <option value="single">Single Exam</option>
                                    <option value="grand_final">Grand Final (Average)</option>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label fw-bold">বর্তমান পরীক্ষা</label>
                                <select name="exam_id" class="form-control form-select" required>
                                    <option value="">Select Exam</option>
                                    <?php foreach($exams as $e) echo "<option value='{$e['id']}'>{$e['exam_name']} ({$e['session_year']})</option>"; ?>
                                </select>
                            </div>

                            <div class="mb-4" id="prev_exam_div" style="display:none;">
                                <label class="form-label fw-bold text-danger">পূর্বের পরীক্ষা (For Average)</label>
                                <select name="prev_exam_id" id="prev_exam_select" class="form-control form-select">
                                    <option value="">Select Previous Exam</option>
                                    <?php foreach($exams as $e) echo "<option value='{$e['id']}'>{$e['exam_name']}</option>"; ?>
                                </select>
                            </div>

                            <div class="d-grid">
                                <button type="submit" name="show_list" class="btn btn-primary fw-bold py-2">
                                    <i class="fas fa-list-ol"></i> মেধা তালিকা তৈরি করুন
                                </button>
                            </div>
                        </form>

                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function toggleHalf() {
    var type = document.getElementById('res_type').value;
    var div = document.getElementById('prev_exam_div');
    var sel = document.getElementById('prev_exam_select');
    
    if(type === 'grand_final') {
        div.style.display = 'block';
        sel.setAttribute('required', 'required');
    } else {
        div.style.display = 'none';
        sel.removeAttribute('required');
    }
}
</script>

<?php include 'footer_teacher.php'; ?>
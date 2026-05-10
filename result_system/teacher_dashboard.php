<?php
// ফাইল: Result_system/teacher_dashboard.php
session_start();
if(!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
// অ্যাডমিন ভুল করে এখানে আসলে ফেরত পাঠাবে
if(isset($_SESSION['user_type']) && $_SESSION['user_type'] == 'admin') { header("Location: admin_dashboard.php"); exit; }

include 'header_teacher.php'; 
include 'db_config.php'; // ডাটাবেস কানেকশন

$username = $_SESSION['username'];
$my_id = $_SESSION['user_id'];

// ======================================================
// 📊 পরিসংখ্যান লজিক (সঠিক সেকশন ফিল্টার সহ)
// ======================================================
$ct_class = '';
$ct_section = '';
$is_ct = false;
$total_students = 0;
$total_examinees = 0;
$total_pass = 0;
$total_fail = 0;
$exam_name = "N/A";

try {
    // ১. ক্লাস টিচার কিনা চেক করা
    $sql_ct = "SELECT * FROM class_teachers WHERE teacher_id = ? OR teacher_id = ? LIMIT 1";
    $stmt_ct = $pdo_result->prepare($sql_ct);
    $stmt_ct->execute([$my_id, $username]);
    $ct_row = $stmt_ct->fetch(PDO::FETCH_ASSOC);

    if($ct_row) {
        $ct_class = $ct_row['class_name'];
        $ct_section = $ct_row['section_name'];
        $is_ct = true;

        // ২. মোট ছাত্র সংখ্যা (Students টেবিল থেকে) - এটা ঠিক ছিল
        $stmt_st = $pdo_att->prepare("SELECT COUNT(*) FROM attendance.students WHERE class = ? AND section = ?");
        $stmt_st->execute([$ct_class, $ct_section]);
        $total_students = $stmt_st->fetchColumn();

        // ৩. সর্বশেষ পরীক্ষার তথ্য
        $latest_exam = $pdo_result->query("SELECT id, exam_name FROM school_result_db.exams ORDER BY id DESC LIMIT 1")->fetch();
        
        if($latest_exam) {
            $exam_id = $latest_exam['id'];
            $exam_name = $latest_exam['exam_name'];

            // 🔴 ফিক্স: মার্কস গোনার সময় স্টুডেন্ট টেবিলের সাথে জয়েন করে সেকশন চেক করা হচ্ছে
            
            // ৪. পরীক্ষার্থী সংখ্যা (Attendance table এর সাথে জয়েন করে সেকশন নিশ্চিত করা হচ্ছে)
            $sql_att = "SELECT COUNT(DISTINCT m.student_id) 
                        FROM school_result_db.marks m
                        JOIN attendance.students s ON m.student_id = s.id
                        WHERE m.exam_id = ? AND s.class = ? AND s.section = ?";
            
            $stmt_att = $pdo_result->prepare($sql_att);
            $stmt_att->execute([$exam_id, $ct_class, $ct_section]);
            $total_examinees = $stmt_att->fetchColumn();

            // ৫. ফেল সংখ্যা (যাদের অন্তত ১টি বিষয়ে 'F' আছে এবং এই সেকশনের ছাত্র)
            $sql_fail = "SELECT COUNT(DISTINCT m.student_id) 
                         FROM school_result_db.marks m
                         JOIN attendance.students s ON m.student_id = s.id
                         WHERE m.exam_id = ? AND s.class = ? AND s.section = ? AND m.letter_grade = 'F'";
            
            $stmt_fail = $pdo_result->prepare($sql_fail);
            $stmt_fail->execute([$exam_id, $ct_class, $ct_section]);
            $total_fail = $stmt_fail->fetchColumn();

            // ৬. পাস সংখ্যা (মোট পরীক্ষার্থী - মোট ফেল)
            $total_pass = $total_examinees - $total_fail;
        }
    }
} catch(Exception $e) {
    // এরর হ্যান্ডলিং (প্রয়োজনে)
}
?>

<div class="container mt-5">
    <div class="alert alert-success shadow d-flex justify-content-between align-items-center mb-4">
        <h4><i class="fas fa-chalkboard-teacher"></i> শিক্ষক ড্যাশবোর্ড</h4>
        <div>
            <span class="me-3">স্বাগতম, <b><?php echo $username; ?></b></span>
            <a href="logout.php" class="btn btn-danger btn-sm">লগআউট</a>
        </div>
    </div>

    <?php if($is_ct): ?>
    <div class="row g-3 mb-4">
        <div class="col-12">
            <h6 class="text-secondary border-bottom pb-2">
                <i class="fas fa-chart-pie"></i> আপনার ক্লাসের সারাংশ 
                <span class="badge bg-primary ms-2">Class: <?php echo $ct_class; ?> | Sec: <?php echo $ct_section; ?></span>
            </h6>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0 h-100 bg-primary text-white">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-uppercase small mb-1">মোট ছাত্র</h6>
                        <h3 class="m-0 fw-bold"><?php echo $total_students; ?></h3>
                    </div>
                    <i class="fas fa-users fa-2x opacity-50"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0 h-100 bg-info text-white">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-uppercase small mb-1">পরীক্ষার্থী (<?php echo $exam_name; ?>)</h6>
                        <h3 class="m-0 fw-bold"><?php echo $total_examinees; ?></h3>
                    </div>
                    <i class="fas fa-pen-alt fa-2x opacity-50"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0 h-100 bg-success text-white">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-uppercase small mb-1">পাস করেছে (সব বিষয়ে)</h6>
                        <h3 class="m-0 fw-bold"><?php echo $total_pass; ?></h3>
                    </div>
                    <i class="fas fa-check-circle fa-2x opacity-50"></i>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm border-0 h-100 bg-danger text-white">
                <div class="card-body d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="text-uppercase small mb-1">ফেল করেছে</h6>
                        <h3 class="m-0 fw-bold"><?php echo $total_fail; ?></h3>
                    </div>
                    <i class="fas fa-times-circle fa-2x opacity-50"></i>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-md-4">
            <a href="mark_entry_class_teacher.php" class="text-decoration-none">
                <div class="card shadow border-0 h-100 py-4 bg-success text-white text-center hover-scale">
                    <div class="card-body">
                        <i class="fas fa-user-tie fa-3x mb-3"></i>
                        <h5 class="fw-bold">শ্রেণি শিক্ষকের প্যানেল</h5>
                        <p class="small">আপনার ক্লাসের সকল বিষয়ের নম্বর এন্ট্রি ও এডিট করুন</p>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-md-4">
            <a href="mark_entry_subject.php" class="text-decoration-none">
                <div class="card shadow border-0 h-100 py-4 bg-primary text-white text-center hover-scale">
                    <div class="card-body">
                        <i class="fas fa-book-open fa-3x mb-3"></i>
                        <h5 class="fw-bold">বিষয়ভিত্তিক প্যানেল</h5>
                        <p class="small">শুধুমাত্র আপনার নির্ধারিত বিষয়ের নম্বর এন্ট্রি দিন</p>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-md-4">
            <a href="print_marksheet_ct.php" class="text-decoration-none">
                <div class="card shadow border-0 h-100 py-4 bg-info text-white text-center hover-scale">
                    <div class="card-body">
                        <i class="fas fa-file-alt fa-3x mb-3"></i>
                        <h5 class="fw-bold">মার্কশিট প্রিন্ট</h5>
                        <p class="small">ছাত্রদের ব্যক্তিগত মার্কশিট জেনারেট করুন</p>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-md-6">
            <a href="print_tabulation_ct.php" class="text-decoration-none">
                <div class="card shadow border-0 h-100 py-4 bg-warning text-dark text-center hover-scale">
                    <div class="card-body">
                        <i class="fas fa-table fa-3x mb-3"></i>
                        <h5 class="fw-bold">ট্যাবুলেশন শিট (Tabulation)</h5>
                        <p class="small">সম্পূর্ণ ক্লাসের ফলাফলের একনজরে তালিকা</p>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-md-6">
            <a href="print_merit_list_ct.php" class="text-decoration-none">
                <div class="card shadow border-0 h-100 py-4 bg-danger text-white text-center hover-scale">
                    <div class="card-body">
                        <i class="fas fa-trophy fa-3x mb-3"></i>
                        <h5 class="fw-bold">মেধা তালিকা (Merit List)</h5>
                        <p class="small">জিপিএ এবং নম্বরের ভিত্তিতে র‍্যাঙ্কিং দেখুন</p>
                    </div>
                </div>
            </a>
        </div>
    </div>
</div>

<style>
    .hover-scale { transition: transform 0.3s, box-shadow 0.3s; }
    .hover-scale:hover { transform: translateY(-5px); box-shadow: 0 10px 20px rgba(0,0,0,0.2) !important; }
</style>

<?php include 'footer_teacher.php'; ?>
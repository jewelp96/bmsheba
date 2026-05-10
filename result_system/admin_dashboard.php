<?php
// ফাইল: Result_system/index.php
session_start();

// 🔒 সিকিউরিটি চেক (লগইন করা না থাকলে লগইন পেজে পাঠাবে)
if(!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

include 'header.php'; 
include 'db_config.php';

// ইউজারের রোল (Role) নেওয়া
$user_type = $_SESSION['user_type'] ?? 'teacher';

// পরিসংখ্যান (Stats)
try {
    $total_exams = $pdo_result->query("SELECT COUNT(*) FROM exams")->fetchColumn();
    $total_subjects = $pdo_result->query("SELECT COUNT(*) FROM subjects")->fetchColumn();
    $total_marks_entry = $pdo_result->query("SELECT COUNT(DISTINCT student_id) FROM marks")->fetchColumn();
} catch(PDOException $e) {
    $total_exams = $total_subjects = $total_marks_entry = 0;
}
?>

<style>
    .dashboard-card { border: none; border-radius: 15px; transition: all 0.3s ease; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.1); height: 100%; cursor: pointer; }
    .dashboard-card:hover { transform: translateY(-5px); box-shadow: 0 10px 20px rgba(0,0,0,0.15); }
    .card-icon { font-size: 2.5rem; margin-bottom: 15px; opacity: 0.8; }
    .stat-card { border-left: 5px solid; }
    
    /* কাস্টম কালার */
    .bg-gradient-primary-custom { background: linear-gradient(45deg, #4e73df, #224abe); color: white; }
    .bg-gradient-success-custom { background: linear-gradient(45deg, #1cc88a, #13855c); color: white; }
    .bg-gradient-info-custom { background: linear-gradient(45deg, #36b9cc, #258391); color: white; }
    .bg-gradient-warning-custom { background: linear-gradient(45deg, #f6c23e, #dda20a); color: white; }
    .bg-gradient-purple-custom { background: linear-gradient(45deg, #6f42c1, #5a32a3); color: white; }
    .bg-gradient-danger-custom { background: linear-gradient(45deg, #e74a3b, #c0392b); color: white; }
    .bg-gradient-dark-custom { background: linear-gradient(45deg, #5a5c69, #373840); color: white; }
</style>

<div class="container-fluid px-4 mt-4 mb-5">
    
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="text-gray-800 fw-bold"><i class="fas fa-tachometer-alt text-primary"></i> রেজাল্ট ড্যাশবোর্ড</h3>
            <p class="text-muted mb-0">স্বাগতম, <strong><?php echo $_SESSION['username']; ?></strong> (<?php echo ucfirst($user_type); ?>)</p>
        </div>
        <div>
            <span class="badge bg-secondary p-2 me-2"><?php echo date('d M, Y'); ?></span>
            <a href="logout.php" class="btn btn-danger btn-sm shadow-sm"><i class="fas fa-sign-out-alt"></i> লগআউট</a>
        </div>
    </div>

    <div class="row g-3 mb-5">
        <div class="col-md-4 col-xl-3">
            <div class="card stat-card shadow h-100 py-2" style="border-left-color: #4e73df;">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs fw-bold text-primary text-uppercase mb-1">মোট পরীক্ষা</div>
                            <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $total_exams; ?></div>
                        </div>
                        <div class="col-auto"><i class="fas fa-clipboard-list fa-2x text-gray-300"></i></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4 col-xl-3">
            <div class="card stat-card shadow h-100 py-2" style="border-left-color: #1cc88a;">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs fw-bold text-success text-uppercase mb-1">মোট বিষয়</div>
                            <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $total_subjects; ?></div>
                        </div>
                        <div class="col-auto"><i class="fas fa-book fa-2x text-gray-300"></i></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4 col-xl-3">
            <div class="card stat-card shadow h-100 py-2" style="border-left-color: #36b9cc;">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs fw-bold text-info text-uppercase mb-1">মার্ক এন্ট্রি (ছাত্র)</div>
                            <div class="h5 mb-0 fw-bold text-gray-800"><?php echo $total_marks_entry; ?></div>
                        </div>
                        <div class="col-auto"><i class="fas fa-users fa-2x text-gray-300"></i></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <h5 class="mb-3 text-gray-800 border-bottom pb-2">কুইক অ্যাকশন মেনু</h5>
    
    <div class="row g-4">
        
        <div class="col-6 col-md-4 col-lg-3">
            <a href="mark_entry.php" class="text-decoration-none">
                <div class="card dashboard-card bg-gradient-primary-custom text-center py-4">
                    <div class="card-body">
                        <i class="fas fa-pen-alt card-icon"></i>
                        <h5 class="card-title fw-bold">Marks Entry</h5>
                        <small>Input Your Number</small>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <a href="print_tabulation_admin.php" class="text-decoration-none">
                <div class="card dashboard-card bg-gradient-success-custom text-center py-4">
                    <div class="card-body">
                        <i class="fas fa-table card-icon"></i>
                        <h5 class="card-title fw-bold">Result Sheet</h5>
                        <small>Result sheet of entire class</small>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <a href="print_marksheet.php" class="text-decoration-none">
                <div class="card dashboard-card bg-gradient-info-custom text-center py-4">
                    <div class="card-body">
                        <i class="fas fa-print card-icon"></i>
                        <h5 class="card-title fw-bold">Marksheet</h5>
                        <small>Individual Marks Sheet</small>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-6 col-md-4 col-lg-3">
            <a href="class_merit_list.php" class="text-decoration-none">
                <div class="card dashboard-card bg-gradient-danger-custom text-center py-4">
                    <div class="card-body">
                        <i class="fas fa-trophy card-icon"></i>
                        <h5 class="card-title fw-bold">Merit List</h5>
                        <small>Show Merit List</small>
                    </div>
                </div>
            </a>
        </div>

        <?php if($user_type == 'admin'): ?>
            
            <div class="col-6 col-md-4 col-lg-3">
                <a href="exam_setup.php" class="text-decoration-none">
                    <div class="card dashboard-card bg-gradient-warning-custom text-center py-4">
                        <div class="card-body">
                            <i class="fas fa-edit card-icon"></i>
                            <h5 class="card-title fw-bold text-white">Examination Setup</h5>
                            <small class="text-white">Make new exam</small>
                        </div>
                    </div>
                </a>
            </div>

            <div class="col-6 col-md-4 col-lg-3">
                <a href="subject_setup.php" class="text-decoration-none">
                    <div class="card dashboard-card bg-gradient-dark-custom text-center py-4">
                        <div class="card-body">
                            <i class="fas fa-book card-icon"></i>
                            <h5 class="card-title fw-bold">Subject Setup</h5>
                            <small>Add New Subject</small>
                        </div>
                    </div>
                </a>
            </div>

            <div class="col-6 col-md-4 col-lg-3">
                <a href="grade_setup.php" class="text-decoration-none">
                    <div class="card dashboard-card bg-gradient-warning-custom text-center py-4">
                        <div class="card-body">
                            <i class="fas fa-star card-icon"></i>
                            <h5 class="card-title fw-bold text-white">Grade point Setup</h5>
                            <small class="text-white">Set Grade Point</small>
                        </div>
                    </div>
                </a>
            </div>

            <div class="col-6 col-md-4 col-lg-3">
                <a href="assign_teacher.php" class="text-decoration-none">
                    <div class="card dashboard-card bg-gradient-purple-custom text-center py-4">
                        <div class="card-body">
                            <i class="fas fa-chalkboard-teacher card-icon"></i>
                            <h5 class="card-title fw-bold">Subject</h5>
                            <small>class/sub distribution</small>
                        </div>
                    </div>
                </a>
            </div>

            <div class="col-6 col-md-4 col-lg-3">
                <a href="manage_teachers.php" class="text-decoration-none">
                    <div class="card dashboard-card bg-gradient-primary-custom text-center py-4">
                        <div class="card-body">
                            <i class="fas fa-user-plus card-icon"></i>
                            <h5 class="card-title fw-bold">Add User</h5>
                            <small>Add New Teacher</small>
                        </div>
                    </div>
                </a>
            </div>

            <div class="col-6 col-md-4 col-lg-3">
                <a href="result_analysis.php" class="text-decoration-none">
                    <div class="card dashboard-card bg-gradient-danger-custom text-center py-4">
                        <div class="card-body">
                            <i class="fas fa-chart-line card-icon"></i>
                            <h5 class="card-title fw-bold">Result Analysis</h5>
                            <small>Analysis and Migration</small>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg-3">
                <a href="set_optional_subject.php" class="text-decoration-none">
                    <div class="card dashboard-card bg-gradient-danger-custom text-center py-4">
                        <div class="card-body">
                            <i class="fas fa-chart-line card-icon"></i>
                            <h5 class="card-title fw-bold">ADD 4th Subject</h5>
                            <small>Add 4th Subject</small>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-md-4 col-lg-3">
                <a href="result_control.php" class="text-decoration-none">
                    <div class="card dashboard-card bg-gradient-danger-custom text-center py-4">
                        <div class="card-body">
                            <i class="fas fa-chart-line card-icon"></i>
                            <h5 class="card-title fw-bold">Result Control</h5>
                            <small>Controlling of result</small>
                        </div>
                    </div>
                </a>
            </div>
            <a href="admin_activity_logs.php" class="nav-link">অ্যাক্টিভিটি লগ</a>

        <?php endif; ?>
        </div>
</div>

<?php include 'footer.php'; ?>
<?php
// ফাইল: Result_system/result_control.php
session_start();

// সিকিউরিটি চেক
if(!isset($_SESSION['user_id']) || (isset($_SESSION['user_type']) && $_SESSION['user_type'] != 'admin')) { 
    header("Location: index.php"); 
    exit; 
}

require_once 'db_config.php';
include 'header.php'; 

$message = "";
$edit_data = null; 

// ==========================================
// ১. ডিলিট লজিক
// ==========================================
if(isset($_GET['delete_id'])) {
    $del_id = $_GET['delete_id'];
    try {
        $stmt = $pdo_result->prepare("DELETE FROM exam_deadlines WHERE id=?");
        $stmt->execute([$del_id]);
        $message = "<div class='alert alert-danger shadow-sm border-0'>সফলভাবে রুলটি মুছে ফেলা হয়েছে!</div>";
    } catch(Exception $e) {
        $message = "<div class='alert alert-warning'>Error: " . $e->getMessage() . "</div>";
    }
}

// ==========================================
// ২. এডিট ডাটা লোড
// ==========================================
if(isset($_GET['edit_id'])) {
    $id = $_GET['edit_id'];
    try {
        $stmt = $pdo_result->prepare("SELECT * FROM exam_deadlines WHERE id=?");
        $stmt->execute([$id]);
        $edit_data = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch(Exception $e) { }
}

// ==========================================
// ৩. সেভ বা আপডেট লজিক
// ==========================================
if(isset($_POST['set_deadline'])) {
    $exam_id = $_POST['exam_id'];
    $class_name = $_POST['class_name'];
    $section_name = $_POST['section_name']; // ইনপুট ফিল্ডের নাম ঠিক থাকবে
    $last_date = $_POST['last_date'];
    
    $ct_status = $_POST['ct_status'] ?? 'closed'; 
    $st_status = $_POST['st_status'] ?? 'closed';
    $update_id = $_POST['update_id'] ?? '';

    // ডাটাবেসে কলামের নাম চেক করে সেভ করা হবে
    // আমরা ধরে নিচ্ছি আপনার টেবিলে কলামের নাম 'section_name' আছে। 
    // যদি 'section' হয় তবে SQL পরিবর্তন করতে হবে। তবে নিচের কোডটি স্ট্যান্ডার্ড 'section_name' ব্যবহার করছে।
    
    if(!empty($update_id)) {
        // --- আপডেট ---
        try {
            $sql = "UPDATE exam_deadlines SET exam_id=?, class_name=?, section_name=?, last_date=?, ct_status=?, st_status=? WHERE id=?";
            $stmt = $pdo_result->prepare($sql);
            $stmt->execute([$exam_id, $class_name, $section_name, $last_date, $ct_status, $st_status, $update_id]);
            
            $message = "<div class='alert alert-info shadow-sm border-0'>আপডেট সফল হয়েছে!</div>";
            echo "<script>setTimeout(function(){ window.location.href='result_control.php'; }, 2000);</script>"; 
        } catch(Exception $e) {
            $message = "<div class='alert alert-danger'>আপডেট এরর: " . $e->getMessage() . "</div>";
        }
    } else {
        // --- নতুন ইনসার্ট ---
        try {
            $check = $pdo_result->prepare("SELECT * FROM exam_deadlines WHERE exam_id=? AND class_name=? AND section_name=?");
            $check->execute([$exam_id, $class_name, $section_name]);

            if($check->rowCount() > 0) {
                $sql = "UPDATE exam_deadlines SET last_date=?, ct_status=?, st_status=? WHERE exam_id=? AND class_name=? AND section_name=?";
                $stmt = $pdo_result->prepare($sql);
                $stmt->execute([$last_date, $ct_status, $st_status, $exam_id, $class_name, $section_name]);
                $message = "<div class='alert alert-primary shadow-sm border-0'>বিদ্যমান রুল আপডেট করা হয়েছে!</div>";
            } else {
                $sql = "INSERT INTO exam_deadlines (exam_id, class_name, section_name, last_date, ct_status, st_status) VALUES (?, ?, ?, ?, ?, ?)";
                $stmt = $pdo_result->prepare($sql);
                $stmt->execute([$exam_id, $class_name, $section_name, $last_date, $ct_status, $st_status]);
                $message = "<div class='alert alert-success shadow-sm border-0'>নতুন ডেডলাইন সেট করা হয়েছে!</div>";
            }
        } catch(Exception $e) {
            $message = "<div class='alert alert-danger'>সেভ এরর: " . $e->getMessage() . "</div>";
        }
    }
}
?>

<div class="container mt-4 mb-5">
    <div class="card shadow border-0 mb-4">
        <div class="card-header bg-danger text-white d-flex justify-content-between align-items-center">
            <h5 class="m-0"><i class="fas fa-user-lock"></i> সেকশন ওয়াইজ মার্ক কন্ট্রোল</h5>
            <a href="index.php" class="btn btn-light btn-sm fw-bold">ড্যাশবোর্ড</a>
        </div>
        <div class="card-body bg-light">
            <?php echo $message; ?>
            
            <form method="POST" class="row g-3 border p-4 bg-white rounded shadow-sm">
                <input type="hidden" name="update_id" value="<?php echo $edit_data['id'] ?? ''; ?>">

                <div class="col-md-3">
                    <label class="fw-bold small">পরীক্ষা</label>
                    <select name="exam_id" class="form-control" required>
                        <option value="">Select Exam</option>
                        <?php
                        try {
                            $exams = $pdo_result->query("SELECT * FROM exams ORDER BY id DESC")->fetchAll();
                            foreach($exams as $ex) {
                                $sel = ($edit_data && $edit_data['exam_id'] == $ex['id']) ? 'selected' : '';
                                echo "<option value='{$ex['id']}' $sel>{$ex['exam_name']}</option>";
                            }
                        } catch(Exception $e) {}
                        ?>
                    </select>
                </div>
                
                <div class="col-md-2">
                    <label class="fw-bold small">ক্লাস</label>
                    <select name="class_name" id="ctrl_class" class="form-control" required>
                        <option value="">Class</option>
                        <?php
                        try {
                            $classes = $pdo_att->query("SELECT DISTINCT class FROM students ORDER BY class ASC")->fetchAll();
                            foreach($classes as $c) {
                                $sel = ($edit_data && $edit_data['class_name'] == $c['class']) ? 'selected' : '';
                                echo "<option value='{$c['class']}' $sel>{$c['class']}</option>";
                            }
                        } catch(Exception $e) {}
                        ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="fw-bold small">সেকশন</label>
                    <?php 
                        $sec_val = $edit_data['section_name'] ?? $edit_data['section'] ?? ''; 
                    ?>
                    <select name="section_name" id="ctrl_section" class="form-control" required>
                        <option value="<?php echo $sec_val; ?>">
                            <?php echo $sec_val ?: 'Select Class First'; ?>
                        </option>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="fw-bold small text-danger">শেষ সময় (Deadline)</label>
                    <?php 
                        $date_val = '';
                        if($edit_data && !empty($edit_data['last_date'])) {
                            $date_val = date('Y-m-d\TH:i', strtotime($edit_data['last_date']));
                        }
                    ?>
                    <input type="datetime-local" name="last_date" class="form-control" value="<?php echo $date_val; ?>" required>
                </div>

                <div class="col-md-2">
                    <div class="row">
                        <div class="col-12 mb-2">
                            <label class="fw-bold small text-primary d-block">Class Teacher</label>
                            <select name="ct_status" class="form-control form-control-sm fw-bold text-primary">
                                <option value="open" <?php echo ($edit_data && ($edit_data['ct_status'] ?? '')=='open')?'selected':''; ?>>✅ Open</option>
                                <option value="closed" <?php echo ($edit_data && ($edit_data['ct_status'] ?? '')=='closed')?'selected':''; ?>>❌ Locked</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="fw-bold small text-success d-block">Subject Teacher</label>
                            <select name="st_status" class="form-control form-control-sm fw-bold text-success">
                                <option value="open" <?php echo ($edit_data && ($edit_data['st_status'] ?? '')=='open')?'selected':''; ?>>✅ Open</option>
                                <option value="closed" <?php echo ($edit_data && ($edit_data['st_status'] ?? '')=='closed')?'selected':''; ?>>❌ Locked</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="col-12 text-center mt-4 pt-3 border-top">
                    <button type="submit" name="set_deadline" class="btn <?php echo $edit_data ? 'btn-warning' : 'btn-danger'; ?> px-5 fw-bold shadow">
                        <i class="fas fa-save"></i> <?php echo $edit_data ? 'আপডেট করুন' : 'সেভ করুন'; ?>
                    </button>
                    <?php if($edit_data): ?>
                        <a href="result_control.php" class="btn btn-secondary fw-bold ms-2 shadow">বাতিল</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow border-0">
        <div class="card-header bg-dark text-white">
            <h6 class="m-0"><i class="fas fa-list"></i> বর্তমান লক তালিকা</h6>
        </div>
        <div class="card-body p-0 table-responsive">
            <table class="table table-bordered table-striped text-center m-0 align-middle">
                <thead class="bg-light">
                    <tr>
                        <th>পরীক্ষা</th>
                        <th>ক্লাস</th>
                        <th>সেকশন</th>
                        <th>শেষ সময়</th>
                        <th>CT Status</th>
                        <th>ST Status</th>
                        <th>অ্যাকশন</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    try {
                        $sql = "SELECT ed.*, e.exam_name 
                                FROM exam_deadlines ed 
                                JOIN exams e ON ed.exam_id = e.id 
                                ORDER BY ed.id DESC";
                        $deadlines = $pdo_result->query($sql)->fetchAll();
                        $current_time = date('Y-m-d H:i:s');

                        if(count($deadlines) > 0) {
                            foreach($deadlines as $row) {
                                $is_expired = ($current_time > $row['last_date']);
                                $show_time = date('d-M-Y h:i A', strtotime($row['last_date']));
                                $time_badge = $is_expired ? '<br><span class="badge bg-warning text-dark mt-1">Time Over</span>' : '';

                                // ✅ HERE IS THE FIX: Safe Check for Section Name
                                // যদি section_name না পায়, তবে section খুঁজবে, তাও না পেলে ফাঁকা রাখবে
                                $section_display = $row['section_name'] ?? $row['section'] ?? 'N/A';

                                $ct_st = $row['ct_status'] ?? 'closed';
                                $st_st = $row['st_status'] ?? 'closed';

                                $ct_badge = ($ct_st == 'open' && !$is_expired) ? '<span class="badge bg-primary">✅ Active</span>' : '<span class="badge bg-secondary">🔒 Locked</span>';
                                $st_badge = ($st_st == 'open' && !$is_expired) ? '<span class="badge bg-success">✅ Active</span>' : '<span class="badge bg-secondary">🔒 Locked</span>';

                                echo "<tr>
                                    <td>{$row['exam_name']}</td>
                                    <td>{$row['class_name']}</td>
                                    <td class='fw-bold text-danger'>{$section_display}</td>
                                    <td class='fw-bold'>$show_time $time_badge</td>
                                    <td>$ct_badge</td>
                                    <td>$st_badge</td>
                                    <td>
                                        <a href='result_control.php?edit_id={$row['id']}' class='btn btn-sm btn-info text-white mb-1'><i class='fas fa-edit'></i></a>
                                        <a href='result_control.php?delete_id={$row['id']}' class='btn btn-sm btn-danger mb-1' onclick='return confirm(\"মুছে ফেলবেন?\")'><i class='fas fa-trash'></i></a>
                                    </td>
                                </tr>";
                            }
                        } else {
                            echo "<tr><td colspan='7' class='text-muted p-4'>কোনো ডেডলাইন সেট করা নেই।</td></tr>";
                        }
                    } catch(Exception $e) {
                         echo "<tr><td colspan='7' class='text-danger p-4'>Error: " . $e->getMessage() . "</td></tr>";
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(document).ready(function() {
    $('#ctrl_class').change(function() {
        var class_name = $(this).val();
        $.ajax({
            url: "get_dropdown_data.php",
            method: "POST",
            data: {action: 'get_sections', class_name: class_name},
            success: function(data) {
                $('#ctrl_section').html(data);
            }
        });
    });
});
</script>

<?php include 'footer.php'; ?>
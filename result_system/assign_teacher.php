<?php
// ফাইল: Result_system/assign_teacher.php
session_start();
include 'header.php'; 
include 'db_config.php';

$message = "";
$edit_data = null;
$edit_type = "";

// ১. ডিলিট লজিক
if(isset($_GET['delete_id'])) {
    $id = $_GET['delete_id'];
    $type = $_GET['type'];
    try {
        if($type == 'class') {
            $pdo_result->prepare("DELETE FROM class_teachers WHERE id=?")->execute([$id]);
        } else {
            $pdo_result->prepare("DELETE FROM subject_teachers WHERE id=?")->execute([$id]);
        }
        echo "<script>window.location.href='assign_teacher.php';</script>";
    } catch(PDOException $e) {
        $message = "<div class='alert alert-danger'>Delete Failed!</div>";
    }
}

// ২. এডিট ডাটা লোড
if(isset($_GET['edit_id'])) {
    $id = $_GET['edit_id'];
    $edit_type = $_GET['type'];
    if($edit_type == 'class') {
        $stmt = $pdo_result->prepare("SELECT * FROM class_teachers WHERE id=?");
    } else {
        $stmt = $pdo_result->prepare("SELECT * FROM subject_teachers WHERE id=?");
    }
    $stmt->execute([$id]);
    $edit_data = $stmt->fetch();
}

// ৩. সেভ লজিক
if(isset($_POST['save_assignment'])) {
    try {
        $assign_type = $_POST['assign_type'];
        $tid = $_POST['teacher_id']; // এখানে এখন সঠিক ইউজার আইডি (যেমন 4) আসবে
        $cls = $_POST['class_name'];
        $sec = $_POST['section_name'];
        $sub = $_POST['subject_id'] ?? null;
        $update_id = $_POST['update_id'];

        if($assign_type == 'subject' && empty($sub)) throw new Exception("Subject is required!");

        if(!empty($update_id)) {
            if($assign_type == 'class') {
                $sql = "UPDATE class_teachers SET teacher_id=?, class_name=?, section_name=? WHERE id=?";
                $stmt = $pdo_result->prepare($sql);
                $stmt->execute([$tid, $cls, $sec, $update_id]);
            } else {
                $sql = "UPDATE subject_teachers SET teacher_id=?, class_name=?, section_name=?, subject_id=? WHERE id=?";
                $stmt = $pdo_result->prepare($sql);
                $stmt->execute([$tid, $cls, $sec, $sub, $update_id]);
            }
            $message = "<div class='alert alert-success'>Updated Successfully!</div>";
        } else {
            if($assign_type == 'class') {
                $sql = "INSERT INTO class_teachers (teacher_id, class_name, section_name) VALUES (?, ?, ?)";
                $stmt = $pdo_result->prepare($sql);
                $stmt->execute([$tid, $cls, $sec]);
            } else {
                $sql = "INSERT INTO subject_teachers (teacher_id, class_name, section_name, subject_id) VALUES (?, ?, ?, ?)";
                $stmt = $pdo_result->prepare($sql);
                $stmt->execute([$tid, $cls, $sec, $sub]);
            }
            $message = "<div class='alert alert-success'>Assigned Successfully!</div>";
        }
        echo "<script>setTimeout(() => window.location.href='assign_teacher.php', 1000);</script>";
    } catch(Exception $e) {
        $message = "<div class='alert alert-danger'>" . $e->getMessage() . "</div>";
    }
}

// ৪. টিচার লিস্ট লোড (CORRECTED SOURCE)
// আমরা এখন 'attendance.teachers' থেকে না এনে 'school_result_db.users' থেকে আনব
// যাতে আইডি লগইনের সাথে মিলে যায়।
$teachers = [];
try {
    // শুধুমাত্র যারা টিচার রোল বা টাইপ, তাদের আনছি
    $stmt = $pdo_result->query("SELECT id, username FROM users WHERE role = 'teacher' OR user_type = 'teacher' ORDER BY username ASC");
    $teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(Exception $e) {
    // যদি রোল কলাম না থাকে তবে সব ইউজার আনবে (ব্যাকআপ)
    $teachers = $pdo_result->query("SELECT id, username FROM users ORDER BY username ASC")->fetchAll(PDO::FETCH_ASSOC);
}

// ম্যাপ (আইডি টু নেম)
$t_map = [];
foreach($teachers as $t) { $t_map[$t['id']] = $t['username']; }
?>

<div class="container mt-4 mb-5">
    <h3 class="text-gray-800 mb-4">শিক্ষক নিয়োগ প্যানেল (সঠিক আইডি মোড)</h3>
    <?php echo $message; ?>
    
    <div class="card shadow">
        <div class="card-body bg-light">
            <form method="POST">
                <input type="hidden" name="update_id" value="<?php echo $edit_data['id'] ?? ''; ?>">
                
                <div class="mb-3">
                    <label>নিয়োগের ধরন</label>
                    <select name="assign_type" id="at" class="form-control" onchange="toggleS()">
                        <option value="subject" <?php echo ($edit_type=='subject')?'selected':''; ?>>Subject Teacher</option>
                        <option value="class" <?php echo ($edit_type=='class')?'selected':''; ?>>Class Teacher</option>
                    </select>
                </div>

                <div class="mb-3">
                    <label>শিক্ষক নির্বাচন (Login ID সহ)</label>
                    <select name="teacher_id" class="form-control" required>
                        <option value="">Select Teacher</option>
                        <?php 
                        $sel_tid = $edit_data['teacher_id'] ?? '';
                        foreach($teachers as $t) {
                            $sel = ($t['id'] == $sel_tid) ? 'selected' : '';
                            // এখানে আমরা নিশ্চিত করছি যে আইডিটি ইউজার টেবিলের আইডি
                            echo "<option value='{$t['id']}' $sel>{$t['username']} (Login ID: {$t['id']})</option>"; 
                        } 
                        ?>
                    </select>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label>ক্লাস</label>
                        <select name="class_name" class="form-control" required>
                            <option value="">Select Class</option>
                            <?php
                            $cls = $pdo_att->query("SELECT DISTINCT class FROM students ORDER BY class ASC")->fetchAll();
                            foreach($cls as $c) {
                                $s = ($edit_data['class_name']??'')==$c['class']?'selected':'';
                                echo "<option value='{$c['class']}' $s>{$c['class']}</option>";
                            }
                            ?>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label>সেকশন</label>
                        <select name="section_name" class="form-control" required>
                            <option value="">Select Section</option>
                            <?php
                            $sec = $pdo_att->query("SELECT DISTINCT section FROM students ORDER BY section ASC")->fetchAll();
                            foreach($sec as $sc) {
                                $s = ($edit_data['section_name']??'')==$sc['section']?'selected':'';
                                echo "<option value='{$sc['section']}' $s>{$sc['section']}</option>";
                            }
                            ?>
                        </select>
                    </div>
                </div>

                <div class="mb-3" id="sub_div">
                    <label>বিষয়</label>
                    <select name="subject_id" class="form-control">
                        <option value="">Select Subject</option>
                        <?php
                        $subs = $pdo_result->query("SELECT * FROM subjects ORDER BY class_name ASC")->fetchAll();
                        foreach($subs as $sb) {
                            $s = ($edit_data['subject_id']??'')==$sb['id']?'selected':'';
                            echo "<option value='{$sb['id']}' $s>{$sb['subject_name']} (Class {$sb['class_name']})</option>";
                        }
                        ?>
                    </select>
                </div>

                <button type="submit" name="save_assignment" class="btn btn-primary w-100">Save</button>
            </form>
        </div>
    </div>

    <div class="card mt-4 shadow">
        <div class="card-header">অ্যাসাইন করা শিক্ষকদের তালিকা</div>
        <div class="card-body table-responsive">
            <table class="table table-bordered text-center">
                <thead><tr><th>Type</th><th>Teacher (Login ID)</th><th>Class</th><th>Sec</th><th>Sub</th><th>Action</th></tr></thead>
                <tbody>
                    <?php
                    // ক্লাস টিচার
                    $ct = $pdo_result->query("SELECT * FROM class_teachers ORDER BY id DESC")->fetchAll();
                    foreach($ct as $c) {
                        $n = $t_map[$c['teacher_id']] ?? 'Unknown ID: '.$c['teacher_id'];
                        echo "<tr><td><span class='badge bg-success'>CT</span></td><td>$n</td><td>{$c['class_name']}</td><td>{$c['section_name']}</td><td>-</td>
                        <td><a href='assign_teacher.php?delete_id={$c['id']}&type=class' class='btn btn-sm btn-danger'>X</a></td></tr>";
                    }
                    // সাবজেক্ট টিচার
                    $st = $pdo_result->query("SELECT st.*, s.subject_name FROM subject_teachers st JOIN subjects s ON st.subject_id=s.id ORDER BY st.id DESC")->fetchAll();
                    foreach($st as $s) {
                        $n = $t_map[$s['teacher_id']] ?? 'Unknown ID: '.$s['teacher_id'];
                        echo "<tr><td><span class='badge bg-primary'>ST</span></td><td>$n</td><td>{$s['class_name']}</td><td>{$s['section_name']}</td><td>{$s['subject_name']}</td>
                        <td><a href='assign_teacher.php?delete_id={$s['id']}&type=subject' class='btn btn-sm btn-danger'>X</a></td></tr>";
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function toggleS(){
    var t=document.getElementById('at').value;
    document.getElementById('sub_div').style.display = (t=='class')?'none':'block';
}
window.onload=toggleS;
</script>
<?php include 'footer.php'; ?>
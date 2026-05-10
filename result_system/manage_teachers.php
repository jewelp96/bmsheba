<?php
// ফাইল: Result_system/manage_teachers.php
session_start();

// ========================================================
// 🔒 সিকিউরিটি চেক (লগইন ছাড়া প্রবেশ নিষেধ)
// ========================================================
if (!isset($_SESSION['user_id'])) {
    // যদি লগইন না করা থাকে, লগইন পেজে পাঠিয়ে দেবে
    header("Location: login.php");
    exit;
}

// শুধু এডমিন এই পেজ দেখতে পারবে (টিচাররা পারবে না)
if ($_SESSION['user_type'] !== 'admin') {
    echo "<div style='color:red; text-align:center; margin-top:50px; font-size:20px;'>
            🚫 Access Denied! You do not have permission to view this page.
          </div>";
    exit;
}
// ========================================================

include 'header.php'; 
include 'db_config.php'; 

// ========================================================
// 🔴 অটোমেটিক ডাটাবেস নাম ডিটেকশন (Localhost vs Live)
// ========================================================
$host_name = $_SERVER['HTTP_HOST'];
$is_localhost = ($host_name == 'localhost' || $host_name == '127.0.0.1');
$db_res = $is_localhost ? 'school_result_db' : 'mytkxyz1_school_result_db';
// ========================================================

$message = "";

// ১. টিচার অ্যাড বা এডিট করার লজিক
if (isset($_POST['save_teacher'])) {
    $id = $_POST['teacher_id'];
    $full_name = trim($_POST['full_name']);
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);
    $role = 'teacher'; 
    $status = 1; // Default Active

    try {
        if (empty($id)) {
            // নতুন টিচার অ্যাড
            $check = $pdo_result->prepare("SELECT * FROM $db_res.users WHERE username = ?");
            $check->execute([$username]);
            if ($check->rowCount() > 0) {
                $message = "<div class='alert alert-danger'>এই ইউজারনেমটি ইতিমধ্যে ব্যবহার করা হয়েছে!</div>";
            } else {
                $sql = "INSERT INTO $db_res.users (full_name, username, password, role, status) VALUES (?, ?, ?, ?, ?)";
                $stmt = $pdo_result->prepare($sql);
                $stmt->execute([$full_name, $username, $password, $role, $status]);
                $message = "<div class='alert alert-success'>সফলভাবে নতুন টিচার যুক্ত করা হয়েছে!</div>";
            }
        } else {
            // টিচার আপডেট (এডিট)
            $sql = "UPDATE $db_res.users SET full_name=?, username=?, password=? WHERE id=?";
            $stmt = $pdo_result->prepare($sql);
            $stmt->execute([$full_name, $username, $password, $id]);
            $message = "<div class='alert alert-success'>টিচারের তথ্য আপডেট করা হয়েছে!</div>";
        }
    } catch (PDOException $e) {
        $message = "<div class='alert alert-danger'>Error: " . $e->getMessage() . "</div>";
    }
}

// ২. ডিলিট করার লজিক
if (isset($_GET['delete_id'])) {
    $del_id = $_GET['delete_id'];
    try {
        $stmt = $pdo_result->prepare("DELETE FROM $db_res.users WHERE id = ?");
        $stmt->execute([$del_id]);
        $message = "<div class='alert alert-warning'>টিচারকে ডিলিট করা হয়েছে!</div>";
    } catch (PDOException $e) {
        $message = "<div class='alert alert-danger'>Error: " . $e->getMessage() . "</div>";
    }
}

// ৩. স্ট্যাটাস পরিবর্তন (Active/Inactive)
if (isset($_GET['status_id']) && isset($_GET['val'])) {
    $sid = $_GET['status_id'];
    $val = $_GET['val'];
    try {
        $stmt = $pdo_result->prepare("UPDATE $db_res.users SET status = ? WHERE id = ?");
        $stmt->execute([$val, $sid]);
        $message = "<div class='alert alert-info'>স্ট্যাটাস পরিবর্তন করা হয়েছে!</div>";
    } catch (PDOException $e) {
        $message = "<div class='alert alert-danger'>Error: " . $e->getMessage() . "</div>";
    }
}

// ৪. টিচার লিস্ট আনা
$teachers = [];
try {
    $stmt = $pdo_result->query("SELECT * FROM $db_res.users WHERE role = 'teacher' ORDER BY id DESC");
    $teachers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>

<div class="container mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="text-primary"><i class="fas fa-chalkboard-teacher"></i> টিচার ম্যানেজমেন্ট</h3>
        <button class="btn btn-primary fw-bold" data-bs-toggle="modal" data-bs-target="#teacherModal" onclick="clearForm()">
            <i class="fas fa-plus-circle"></i> নতুন টিচার
        </button>
    </div>

    <?= $message ?>

    <div class="card shadow border-0">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover table-bordered align-middle text-center">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>নাম (Full Name)</th>
                            <th>ইউজারনেম</th>
                            <th>পাসওয়ার্ড</th>
                            <th>স্ট্যাটাস</th>
                            <th>অ্যাকশন</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($teachers)): ?>
                            <tr><td colspan="6" class="text-danger fw-bold">কোনো টিচার পাওয়া যায়নি!</td></tr>
                        <?php else: ?>
                            <?php foreach ($teachers as $t): ?>
                            <tr>
                                <td><?= $t['id'] ?></td>
                                <td class="fw-bold text-start ps-3"><?= htmlspecialchars($t['full_name'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($t['username']) ?></td>
                                <td><?= htmlspecialchars($t['password']) ?></td>
                                <td>
                                    <?php if ($t['status'] == 1): ?>
                                        <a href="?status_id=<?= $t['id'] ?>&val=0" class="badge bg-success text-decoration-none">Active</a>
                                    <?php else: ?>
                                        <a href="?status_id=<?= $t['id'] ?>&val=1" class="badge bg-secondary text-decoration-none">Inactive</a>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <button class="btn btn-sm btn-info text-white" 
                                            onclick="editTeacher(<?= $t['id'] ?>, '<?= $t['full_name'] ?>', '<?= $t['username'] ?>', '<?= $t['password'] ?>')">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    
                                    <a href="?delete_id=<?= $t['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('আপনি কি নিশ্চিত এই টিচারকে ডিলিট করতে চান?');">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="teacherModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="modalTitle">নতুন টিচার যুক্ত করুন</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="teacher_id" id="teacher_id">
                
                <div class="mb-3">
                    <label class="form-label fw-bold">পুরো নাম (Full Name)</label>
                    <input type="text" name="full_name" id="full_name" class="form-control" required placeholder="Ex: Md. Rahim Islam">
                </div>
                
                <div class="mb-3">
                    <label class="form-label fw-bold">ইউজারনেম (Login ID)</label>
                    <input type="text" name="username" id="username" class="form-control" required placeholder="Ex: rahim123">
                </div>
                
                <div class="mb-3">
                    <label class="form-label fw-bold">পাসওয়ার্ড</label>
                    <input type="text" name="password" id="password" class="form-control" required placeholder="Ex: 123456">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">বন্ধ করুন</button>
                <button type="submit" name="save_teacher" class="btn btn-success fw-bold">সেভ করুন</button>
            </div>
        </form>
    </div>
</div>

<script>
    function editTeacher(id, name, user, pass) {
        document.getElementById('teacher_id').value = id;
        document.getElementById('full_name').value = name;
        document.getElementById('username').value = user;
        document.getElementById('password').value = pass;
        
        document.getElementById('modalTitle').innerText = "টিচারের তথ্য আপডেট করুন";
        new bootstrap.Modal(document.getElementById('teacherModal')).show();
    }

    function clearForm() {
        document.getElementById('teacher_id').value = "";
        document.getElementById('full_name').value = "";
        document.getElementById('username').value = "";
        document.getElementById('password').value = "";
        document.getElementById('modalTitle').innerText = "নতুন টিচার যুক্ত করুন";
    }
</script>

<?php include 'footer.php'; ?>
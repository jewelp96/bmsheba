<?php
// ফাইল: Result_system/login.php
session_start();
include 'db_config.php';

// ১. লগ ফাংশন ফাইল ইনক্লুড করা (যদি থাকে)
if(file_exists('log_function.php')) {
    include 'log_function.php';
} elseif(file_exists('log_helper.php')) {
    include 'log_helper.php';
}

$message = "";

if(isset($_POST['login'])) {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);

    try {
        // ২. ইউজার চেক করা
        $stmt = $pdo_result->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if($user) {
            // ৩. একাউন্ট Active আছে কিনা চেক করা
            if($user['status'] == 1) {
                
                // ৪. পাসওয়ার্ড চেক
                if($password == $user['password']) {
                    
                    // ৫. সেশন সেট করা
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['full_name'] = $user['full_name']; 
                    $_SESSION['user_type'] = $user['role']; 
                    $_SESSION['teacher_id'] = isset($user['teacher_id']) ? $user['teacher_id'] : 0;

                    // ✅ ৬. লগইন সফল হওয়ার সাথে সাথে লগ সেভ করা (নতুন অংশ)
                    if(function_exists('saveLog')) {
                        saveLog($pdo_result, 'Login', 'User Logged In Successfully');
                    } else {
                        // ব্যাকআপ লগিং (যদি ফাংশন ফাইল না পায়)
                        $ip = $_SERVER['REMOTE_ADDR'];
                        $log_sql = "INSERT INTO activity_logs (user_id, username, role, action, details, ip_address) 
                                    VALUES (?, ?, ?, 'Login', 'User Logged In Successfully', ?)";
                        $stmt_log = $pdo_result->prepare($log_sql);
                        $stmt_log->execute([$user['id'], $user['username'], $user['role'], $ip]);
                    }

                    // ৭. ড্যাশবোর্ডে রিডাইরেক্ট (রোল অনুযায়ী)
                    if($user['role'] == 'admin') {
                        header("Location: index.php"); // বা admin_dashboard.php
                    } else {
                        header("Location: teacher_dashboard.php"); // টিচারদের জন্য সরাসরি তাদের ড্যাশবোর্ডে
                    }
                    exit;

                } else {
                    $message = "<div class='alert alert-danger'>পাসওয়ার্ড ভুল হয়েছে!</div>";
                }
                
            } else {
                $message = "<div class='alert alert-warning'>আপনার অ্যাকাউন্টটি নিষ্ক্রিয় (Inactive) করা হয়েছে। এডমিনের সাথে যোগাযোগ করুন।</div>";
            }
            
        } else {
            $message = "<div class='alert alert-danger'>ইউজারনেম পাওয়া যায়নি!</div>";
        }
    } catch(PDOException $e) {
        $message = "Error: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - School Result System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        body { background-color: #f0f2f5; display: flex; align-items: center; justify-content: center; height: 100vh; font-family: 'Segoe UI', sans-serif; }
        .login-card { width: 100%; max-width: 400px; border-radius: 15px; border: none; overflow: hidden; }
        .login-header { background: #4e73df; color: white; text-align: center; padding: 30px 20px; }
        .login-header h4 { font-weight: 700; margin-bottom: 5px; }
        .form-control:focus { box-shadow: none; border-color: #4e73df; }
        .btn-primary { background: #4e73df; border: none; padding: 10px; font-size: 16px; transition: 0.3s; }
        .btn-primary:hover { background: #2e59d9; }
    </style>
</head>
<body>

<div class="card shadow-lg login-card">
    <div class="login-header">
        <h4><i class="fas fa-user-graduate me-2"></i>লগইন প্যানেল</h4>
        <small class="opacity-75">রেজাল্ট ম্যানেজমেন্ট সিস্টেম</small>
    </div>
    <div class="card-body p-4">
        <?php echo $message; ?>
        <form method="POST">
            <div class="mb-3">
                <label class="form-label fw-bold text-secondary">ইউজারনেম</label>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0"><i class="fas fa-user text-muted"></i></span>
                    <input type="text" name="username" class="form-control border-start-0 ps-0" placeholder="Enter Username" required>
                </div>
            </div>
            <div class="mb-4">
                <label class="form-label fw-bold text-secondary">পাসওয়ার্ড</label>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0"><i class="fas fa-lock text-muted"></i></span>
                    <input type="password" name="password" class="form-control border-start-0 ps-0" placeholder="Enter Password" required>
                </div>
            </div>
            <div class="d-grid">
                <button type="submit" name="login" class="btn btn-primary fw-bold shadow-sm">
                    <i class="fas fa-sign-in-alt me-2"></i> লগইন করুন
                </button>
            </div>
        </form>
    </div>
    <div class="card-footer text-center bg-white border-0 pb-4">
        <small class="text-muted fw-semibold">Developed by Yusuf Abdullah Harun</small>
    </div>
</div>

</body>
</html>
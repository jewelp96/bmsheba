<?php
// ফাইল: Result_system/manage_notices.php
session_start();
if(!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'admin') { header("Location: index.php"); exit; }
include 'header.php'; 
include 'db_config.php';

// ১. নোটিশ ডিলিট
if(isset($_GET['del'])) {
    $stmt = $pdo_result->prepare("DELETE FROM result_notices WHERE id=?");
    $stmt->execute([$_GET['del']]);
    echo "<script>alert('নোটিশ মুছে ফেলা হয়েছে!'); window.location='manage_notices.php';</script>";
}

// ২. নোটিশ সেভ
if(isset($_POST['add_notice'])) {
    $title = $_POST['title'];
    $text = $_POST['notice_text'];
    $stmt = $pdo_result->prepare("INSERT INTO result_notices (title, notice_text) VALUES (?, ?)");
    $stmt->execute([$title, $text]);
    echo "<div class='alert alert-success'>নোটিশ প্রকাশিত হয়েছে!</div>";
}
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-md-5">
            <div class="card shadow">
                <div class="card-header bg-primary text-white">নতুন নোটিশ লিখুন</div>
                <div class="card-body">
                    <form method="POST">
                        <div class="mb-3">
                            <label>নোটিশের শিরোনাম</label>
                            <input type="text" name="title" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label>বিস্তারিত</label>
                            <textarea name="notice_text" class="form-control" rows="4" required></textarea>
                        </div>
                        <button type="submit" name="add_notice" class="btn btn-success w-100">প্রকাশ করুন</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-md-7">
            <div class="card shadow">
                <div class="card-header bg-dark text-white">প্রকাশিত নোটিশসমূহ</div>
                <div class="card-body p-0">
                    <table class="table table-bordered m-0">
                        <thead><tr><th>তারিখ</th><th>শিরোনাম</th><th>অ্যাকশন</th></tr></thead>
                        <tbody>
                            <?php
                            $notices = $pdo_result->query("SELECT * FROM result_notices ORDER BY id DESC")->fetchAll();
                            foreach($notices as $n) {
                                echo "<tr>
                                    <td>".date('d-M-Y', strtotime($n['publish_date']))."</td>
                                    <td>{$n['title']}</td>
                                    <td><a href='manage_notices.php?del={$n['id']}' class='btn btn-danger btn-sm' onclick='return confirm(\"মুছে ফেলতে চান?\")'>Delete</a></td>
                                </tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php include 'footer.php'; ?>
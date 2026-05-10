<?php
// ফাইল: Result_system/view_result.php
session_start();

// 🔒 লগইন চেক
if(!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

include 'header.php'; 
include 'db_config.php';

$host_name = $_SERVER['HTTP_HOST'];
$is_localhost = ($host_name == 'localhost' || $host_name == '127.0.0.1');
$db_res = $is_localhost ? 'school_result_db' : 'mytkxyz1_school_result_db';
$db_att = $is_localhost ? 'attendance' : 'mytkxyz1_attendance';

$exam_id = $class_name = $section_name = "";
$result_type = "single";
$students = [];
$subjects = [];
$marks_array = [];

if(isset($_POST['search'])) {
    
    $req_class = $_POST['class_name'];
    $req_section = $_POST['section_name'];

    // 🛡️ সিকিউরিটি চেক
    if(isset($_SESSION['user_type']) && $_SESSION['user_type'] != 'admin') { 
        $teacher_id = $_SESSION['user_id'];
        $teacher_name = $_SESSION['username'];
        
        $chk_sql = "SELECT * FROM class_teachers WHERE (teacher_id = ? OR teacher_id = ?) AND class_name = ? AND section_name = ?";
        $chk_stmt = $pdo_result->prepare($chk_sql);
        $chk_stmt->execute([$teacher_id, $teacher_name, $req_class, $req_section]);

        if($chk_stmt->rowCount() == 0) {
            echo "<div class='container mt-5'><div class='alert alert-danger text-center'>
                <h3><i class='fas fa-lock'></i> অ্যাক্সেস ডিনাইড!</h3>
                <p>দুঃখিত! আপনি <b>ক্লাস $req_class (সেকশন: $req_section)</b> এর শ্রেণি শিক্ষক নন।</p>
                <a href='index.php' class='btn btn-dark'>ড্যাশবোর্ডে ফিরে যান</a>
            </div></div>";
            exit;
        }
    }

    $exam_id = $_POST['exam_id'];
    $prev_exam_id = $_POST['prev_exam_id'] ?? null;
    $result_type = $_POST['result_type'];
    $class_name = $req_class;
    $section_name = $req_section;

    // ১. সাবজেক্ট আনা
    $sub_sql = "SELECT * FROM $db_res.subjects WHERE class_name = :cls ORDER BY id ASC";
    $stmt = $pdo_result->prepare($sub_sql);
    $stmt->execute([':cls' => $class_name]);
    $subjects = $stmt->fetchAll();

    // ২. স্টুডেন্ট আনা
    $stu_sql = "SELECT id, name, section, roll_number FROM $db_att.students 
                WHERE class = :cls AND section = :sec ORDER BY roll_number ASC";
    $stmt = $pdo_result->prepare($stu_sql);
    $stmt->execute([':cls' => $class_name, ':sec' => $section_name]);
    $students = $stmt->fetchAll();

    // ৩. মার্ক আনা
    if($result_type == 'grand_final' && !empty($prev_exam_id)) {
        $mark_sql = "SELECT * FROM $db_res.marks WHERE exam_id IN (:eid1, :eid2) AND class_name = :cls";
        $stmt = $pdo_result->prepare($mark_sql);
        $stmt->execute([':eid1' => $exam_id, ':eid2' => $prev_exam_id, ':cls' => $class_name]);
    } else {
        $mark_sql = "SELECT * FROM $db_res.marks WHERE exam_id = :eid AND class_name = :cls";
        $stmt = $pdo_result->prepare($mark_sql);
        $stmt->execute([':eid' => $exam_id, ':cls' => $class_name]);
    }
    
    $all_marks = $stmt->fetchAll();

    foreach($all_marks as $m) {
        $sid = $m['student_id'];
        $subid = $m['subject_id'];

        if(!isset($marks_array[$sid][$subid])) {
            $marks_array[$sid][$subid] = ['cq' => 0, 'mcq' => 0, 'prac' => 0, 'total' => 0];
        }
        
        $marks_array[$sid][$subid]['cq'] += ($m['written_mark'] ?? 0);
        $marks_array[$sid][$subid]['mcq'] += ($m['mcq_mark'] ?? 0);
        $marks_array[$sid][$subid]['prac'] += ($m['practical_mark'] ?? 0);
        $marks_array[$sid][$subid]['total'] += $m['total_mark'];
    }
}

function getGradeFromScore($obtained, $full_mark, $pdo) {
    if($full_mark <= 0) return ['grade' => 'N/A', 'point' => 0.00];
    $pct = round(($obtained / $full_mark) * 100);
    $stmt = $pdo->prepare("SELECT * FROM grading_system WHERE :p BETWEEN min_mark AND max_mark LIMIT 1");
    $stmt->execute([':p' => $pct]);
    $res = $stmt->fetch();
    if($res) return ['grade' => $res['letter_grade'], 'point' => $res['grade_point']];
    return ['grade' => 'F', 'point' => 0.00];
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Tabulation Sheet</title>
    <style>
        body { background: white; font-family: 'Times New Roman', sans-serif; padding: 20px; }
        .table-responsive { overflow-x: auto; }
        .table-bordered th, .table-bordered td { border: 1px solid #000 !important; vertical-align: middle; text-align: center; padding: 3px; font-size: 11px; }
        .head-dark { background-color: #f2f2f2; font-weight: bold; }
        
        @media print {
            .no-print { display: none !important; }
            @page { size: legal landscape; margin: 5mm; }
            body { padding: 0; font-size: 10px; }
            .table-bordered th, .table-bordered td { font-size: 9px !important; padding: 2px !important; }
            .card { border: none !important; box-shadow: none !important; }
        }
    </style>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>

<div class="container-fluid">
    <?php if(!empty($students)): ?>
    
    <div class="text-end mb-2 no-print">
        <button onclick="window.print()" class="btn btn-success fw-bold"><i class="fas fa-print"></i> প্রিন্ট করুন</button>
    </div>

    <div class="text-center mb-3">
        <h3 class="m-0 fw-bold text-uppercase">BM UNION SCHOOL & COLLEGE</h3>
        <p class="m-0 fw-bold small">Bandar, Narayanganj</p>
        <h6 class="mt-1 text-decoration-underline fw-bold">TABULATION SHEET (<?php echo ucfirst(str_replace('_', ' ', $result_type)); ?>)</h6>
        <p class="m-0 small"><strong>Class:</strong> <?php echo $class_name; ?> | <strong>Section:</strong> <?php echo $section_name; ?></p>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-sm mb-0">
            <thead class="head-dark">
                <tr>
                    <th rowspan="2" style="width: 120px;">Student Info</th>
                    <?php foreach($subjects as $sub): 
                        $display_full = ($result_type == 'grand_final') ? $sub['full_mark'] * 2 : $sub['full_mark'];
                        
                        $is_junior = ($class_name == 6 || $class_name == 7 || $class_name == 8);
                        $is_ict = (stripos($sub['subject_name'], 'ICT') !== false);
                        $show_practical = !$is_junior || $is_ict;
                        $colspan = $show_practical ? 5 : 4;
                    ?>
                        <th colspan="<?php echo $colspan; ?>" class="text-uppercase" style="border-bottom: 2px solid #000;">
                            <?php echo substr($sub['subject_name'], 0, 10); ?> 
                            <br> <span class="fw-normal" style="font-size: 9px;">(FM: <?php echo $display_full; ?>)</span>
                        </th>
                    <?php endforeach; ?>
                    
                    <th rowspan="2" style="background-color: #eee;">Total</th>
                    <th rowspan="2">GPA</th>
                    <th rowspan="2">Gd</th>
                </tr>
                <tr>
                    <?php foreach($subjects as $sub): 
                        $is_junior = ($class_name == 6 || $class_name == 7 || $class_name == 8);
                        $is_ict = (stripos($sub['subject_name'], 'ICT') !== false);
                        $show_practical = !$is_junior || $is_ict;
                    ?>
                        <th>CQ</th>
                        <th>MCQ</th>
                        <?php if($show_practical): ?>
                            <th>P</th>
                        <?php endif; ?>
                        <th style="background-color: #ddd;">T</th>
                        <th style="background-color: #d1ecf1;">Av</th>
                    <?php endforeach; ?>
                </tr>
            </thead>

            <tbody>
                <?php foreach($students as $stu): ?>
                <?php 
                    $sid = $stu['id'];
                    $grand_total_marks = 0; 
                    $total_gp = 0; 
                    $subject_count = 0; 
                    $is_overall_fail = false;
                    $divisor = ($result_type == 'grand_final') ? 2 : 1;
                ?>
                <tr>
                    <td class="text-start ps-1">
                        <div class="fw-bold"><?php echo $stu['name']; ?></div>
                        <div class="text-muted" style="font-size: 10px;">Rl: <?php echo $stu['roll_number']; ?></div>
                    </td>

                    <?php foreach($subjects as $sub): ?>
                        <?php 
                            $sub_id = $sub['id'];
                            $is_junior = ($class_name == 6 || $class_name == 7 || $class_name == 8);
                            $is_ict = (stripos($sub['subject_name'], 'ICT') !== false);
                            $show_practical = !$is_junior || $is_ict;

                            if(isset($marks_array[$sid][$sub_id])) {
                                $m = $marks_array[$sid][$sub_id];
                                $cq = $m['cq']; $mcq = $m['mcq']; $prac = $m['prac'];
                                $obtained = $m['total']; 
                                $sub_avg = $obtained / $divisor;
                                $full_mark = ($result_type == 'grand_final') ? ($sub['full_mark'] * 2) : $sub['full_mark'];
                                
                                $grade_info = getGradeFromScore($obtained, $full_mark, $pdo_result);
                                $lg = $grade_info['grade']; $gp = $grade_info['point'];
                                $fail_style = ($lg == 'F') ? 'color: red; font-weight: bold;' : '';

                                echo "<td>". ($cq > 0 ? $cq : '-') ."</td>";
                                echo "<td>". ($mcq > 0 ? $mcq : '-') ."</td>";
                                if($show_practical) echo "<td>". ($prac > 0 ? $prac : '-') ."</td>";
                                
                                echo "<td style='background: #f9f9f9; font-weight: bold; $fail_style'>$obtained</td>";
                                echo "<td style='background: #e3f2fd;'>" . number_format($sub_avg, 0) . "</td>";

                                $grand_total_marks += $obtained; 
                                $total_gp += $gp; 
                                $subject_count++;
                                if($lg == 'F') $is_overall_fail = true;
                            } else {
                                echo "<td>-</td><td>-</td>";
                                if($show_practical) echo "<td>-</td>";
                                echo "<td>-</td><td>-</td>";
                            }
                        ?>
                    <?php endforeach; ?>

                    <?php 
                        $final_gpa = ($subject_count > 0) ? $total_gp / $subject_count : 0;
                        $final_grade = '';
                        if($is_overall_fail) { $final_gpa = 0.00; $final_grade = 'F'; } 
                        else {
                            if($final_gpa >= 5) $final_grade = 'A+'; elseif($final_gpa >= 4) $final_grade = 'A';
                            elseif($final_gpa >= 3.5) $final_grade = 'A-'; elseif($final_gpa >= 3) $final_grade = 'B';
                            elseif($final_gpa >= 2) $final_grade = 'C'; elseif($final_gpa >= 1) $final_grade = 'D'; else $final_grade = 'F';
                        }
                        
                        // 🟢 পরিবর্তন: টোটাল মার্ককে Divisor দিয়ে ভাগ করে দেখানো হচ্ছে
                        $display_total = $grand_total_marks / $divisor;
                    ?>
                    <td class="fw-bold" style="background: #eee;"><?php echo number_format($display_total, 0); ?></td>
                    <td class="fw-bold"><?php echo number_format($final_gpa, 2); ?></td>
                    <td class="fw-bold" style="<?php echo ($final_grade == 'F') ? 'color:red;' : 'color:green;'; ?>">
                        <?php echo $final_grade; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    
    <div class="mt-4 no-print text-center text-muted small">
        <p>কম্পিউটার জেনারেটেড রিপোর্ট | স্বাক্ষর অপ্রয়োজনীয়</p>
    </div>

    <?php else: ?>
        <div class="alert alert-warning text-center mt-5">
            <h4>কোনো ফলাফল পাওয়া যায়নি!</h4>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
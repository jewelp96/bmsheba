<?php
// ফাইল: Result_system/view_marksheet_print_junior.php
session_start();
error_reporting(0);
include 'db_config.php';

$host_name = $_SERVER['HTTP_HOST'];
$is_localhost = ($host_name == 'localhost' || $host_name == '127.0.0.1');
$db_res = $is_localhost ? 'school_result_db' : 'mytkxyz1_school_result_db';
$db_att = $is_localhost ? 'attendance' : 'mytkxyz1_attendance';

// --- ইনপুট রিসিভ ---
$class_name = trim($_REQUEST['class'] ?? $_REQUEST['class_name'] ?? '');
$section_name = trim($_REQUEST['section'] ?? $_REQUEST['section_name'] ?? '');
$exam_id = $_REQUEST['exam_id'] ?? '';
$prev_exam_id = $_REQUEST['prev_exam_id'] ?? ''; 
$roll_number = trim($_REQUEST['roll_number'] ?? ''); 
$result_type = $_REQUEST['result_type'] ?? 'single';

if(empty($class_name) || empty($section_name) || empty($exam_id)) {
    die("<h3 style='color:red; text-align:center; margin-top:50px;'>Error: Missing required parameters!</h3>");
}

// --- হেল্পার ফাংশন ---
function showMark($val) {
    if($val == -1 || $val == '-1') return '<span style="color:red; font-weight:bold;">A</span>';
    if($val === 0 || $val === '0' || $val === '') return '-';
    return round($val);
}

function getVal($val) { 
    return ($val == -1 || $val == '') ? 0 : $val; 
}

function getGrade($mark, $full) {
    if ($full <= 0) return 'F';
    $percent = ($mark / $full) * 100;
    if ($percent >= 80) return 'A+'; elseif ($percent >= 70) return 'A'; elseif ($percent >= 60) return 'A-';
    elseif ($percent >= 50) return 'B'; elseif ($percent >= 40) return 'C'; elseif ($percent >= 33) return 'D';
    else return 'F';
}

function getGP($mark, $full) {
    if ($full <= 0) return 0;
    $percent = ($mark / $full) * 100;
    if ($percent >= 80) return 5.00; elseif ($percent >= 70) return 4.00; elseif ($percent >= 60) return 3.50;
    elseif ($percent >= 50) return 3.00; elseif ($percent >= 40) return 2.00; elseif ($percent >= 33) return 1.00;
    else return 0.00;
}

function getAttendance($pdo, $db_att, $sid, $cls) {
    $y = date('Y');
    try {
        $t = $pdo->prepare("SELECT COUNT(DISTINCT attendance_date) FROM $db_att.attendance WHERE class=? AND YEAR(attendance_date)=?");
        $t->execute([$cls, $y]); 
        $p = $pdo->prepare("SELECT COUNT(*) FROM $db_att.attendance WHERE student_id=? AND (status='Present' OR status='Late') AND YEAR(attendance_date)=?");
        $p->execute([$sid, $y]);
        return ['total'=>$t->fetchColumn(), 'present'=>$p->fetchColumn()];
    } catch(Exception $e) { return ['total'=>0, 'present'=>0]; }
}

// --- ডাটা ফেচিং ---
$sql = "SELECT * FROM $db_att.students WHERE TRIM(class) = ? AND TRIM(section) = ?";
$params = [$class_name, $section_name];
if(!empty($roll_number)) { $sql .= " AND roll_number = ?"; $params[] = $roll_number; }
$sql .= " ORDER BY roll_number ASC";
$stmt = $pdo_att->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

if(empty($students)) die("<h2 style='text-align:center; color:red;'>No Student Found!</h2>");

$stmt_sub = $pdo_result->prepare("SELECT * FROM $db_res.subjects WHERE class_name = ? ORDER BY id ASC");
$stmt_sub->execute([$class_name]);
$subjects = $stmt_sub->fetchAll(PDO::FETCH_ASSOC);

// সর্টিং
usort($subjects, function($a, $b) {
    $priority = ['bangla1'=>1, 'bangla'=>1, 'bangla2'=>2, 'english1'=>3, 'english'=>3, 'english2'=>4, 'math'=>5, 'ict'=>6, 'religion'=>7, 'science'=>8, 'bgs'=>9];
    $name_a = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $a['subject_name']));
    $name_b = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $b['subject_name']));
    $pos_a = 50; foreach($priority as $k=>$v) { if(strpos($name_a, $k)!==false){$pos_a=$v; break;} }
    $pos_b = 50; foreach($priority as $k=>$v) { if(strpos($name_b, $k)!==false){$pos_b=$v; break;} }
    return ($pos_a == $pos_b) ? strcmp($name_a, $name_b) : ($pos_a < $pos_b ? -1 : 1);
});

// মার্ক আনার ফাংশন
function getRawMarks($pdo, $db, $sid, $sub_id, $eid) {
    if(empty($eid)) return ['wr'=>0, 'mcq'=>0, 'prac'=>0, 'total'=>0, 'exists'=>false];
    $q = $pdo->prepare("SELECT * FROM $db.marks WHERE student_id=? AND subject_id=? AND exam_id=?");
    $q->execute([$sid, $sub_id, $eid]);
    $m = $q->fetch(PDO::FETCH_ASSOC);
    if(!$m) return ['wr'=>0, 'mcq'=>0, 'prac'=>0, 'total'=>0, 'exists'=>false];

    $wr = isset($m['written_mark']) ? $m['written_mark'] : 0;
    $mcq = isset($m['mcq_mark']) ? $m['mcq_mark'] : 0;
    $prac = isset($m['practical_mark']) ? $m['practical_mark'] : 0;
    $wr_v = ($wr==-1) ? 0 : $wr;
    $mcq_v = ($mcq==-1) ? 0 : $mcq;
    $prac_v = ($prac==-1) ? 0 : $prac;
    
    return ['wr'=>$wr, 'mcq'=>$mcq, 'prac'=>$prac, 'total'=>($wr_v+$mcq_v+$prac_v), 'exists'=>true];
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Result Sheet</title>
    <style>
        body { background: #525659; font-family: 'Times New Roman', serif; margin: 0; padding: 20px; }
        
        /* 🔴 1. বর্ডার এবং প্যাডিং অ্যাডজাস্টমেন্ট (আরো কমানো হয়েছে) */
        .page-container { 
            width: 210mm; 
            min-height: 297mm; 
            padding: 4mm; /* আগে 5mm ছিল, এখন 4mm */
            margin: auto; 
            background: white; 
            border: 3px double #000; /* সুন্দর ৩ লাইনের বর্ডার */
            box-sizing: border-box; 
            display: flex; 
            flex-direction: column; 
            justify-content: space-between; 
        }
        
        @media print {
            @page { size: A4 portrait; margin: 0; } 
            body { background: white; margin: 0; padding: 0; } 
            .no-print { display: none; }
            .page-container { 
                width: 100%; 
                height: 100vh; 
                border: 3px double black !important; 
                margin: 0; 
                padding: 4mm; 
                page-break-after: always; 
            }
        }
        
        table { width: 100%; border-collapse: collapse; }
        .header-table td { border: none; vertical-align: middle; }
        
        /* হেডার */
        h1 { font-size: 26px; margin: 0; font-weight: 900; text-transform: uppercase; }
        h4 { font-size: 16px; margin: 2px 0; }
        .badge { border: 2px solid black; padding: 3px 15px; font-weight: bold; font-size: 13px; display: inline-block; margin-top: 2px; border-radius: 5px; }
        
        /* ইনফো বক্স */
        .info-box { margin-bottom: 5px; }
        .info-box td { font-size: 14px; font-weight: 600; padding: 3px; }
        
        /* 🔴 2. টেবিল ফন্ট এবং স্পেস বাড়ানো */
        .marks-table { margin-top: 5px; font-size: 16px; text-align: center; } 
        .marks-table th { border: 1px solid #000; padding: 6px 2px; background: white; color: black; font-weight: bold; }
        /* প্যাডিং 8px করা হয়েছে যাতে রো বড় দেখায় */
        .marks-table td { border: 1px solid #000; padding: 8px 2px; font-weight: 500; }
        
        .gf-header th { font-size: 12px; text-align: center; padding: 4px; }
        
        /* সিগনেচার */
        .signatures { display: flex; justify-content: space-between; margin-top: 5px; margin-bottom: 2px; }
        .signatures div { width: 25%; text-align: center; border-top: 1px solid #000; font-weight: bold; font-size: 13px; padding-top: 5px; background: white; }
        
        .footer { text-align: center; font-size: 10px; margin-top: 2px; }
        .merged-cell { vertical-align: middle !important; background-color: #fff; } 
        .text-start { text-align: left !important; padding-left: 8px !important; }
    </style>
</head>
<body>

<div class="no-print" style="text-align: center; margin-bottom: 20px;">
    <button onclick="window.print()" style="background: #ffc107; padding: 10px 20px; font-weight: bold; cursor: pointer;">Print All</button>
</div>

<?php foreach($students as $student): 
    $att = getAttendance($pdo_att, $db_att, $student['id'], $student['class']);
    $q_ex = $pdo_result->prepare("SELECT exam_name, session_year FROM $db_res.exams WHERE id=?");
    $q_ex->execute([$exam_id]);
    $ex_info = $q_ex->fetch();
    $exam_title = ($result_type == 'grand_final') ? "GRAND FINAL RESULT - ".$ex_info['session_year'] : strtoupper($ex_info['exam_name'])." - ".$ex_info['session_year'];

    $rows = []; $total_obt = 0; $gpa_sum = 0; $sub_count = 0; $is_fail = false; $processed = [];

    foreach($subjects as $sub) {
        if(in_array($sub['id'], $processed)) continue;

        $m_curr = getRawMarks($pdo_result, $db_res, $student['id'], $sub['id'], $exam_id);
        $m_prev = getRawMarks($pdo_result, $db_res, $student['id'], $sub['id'], $prev_exam_id);

        if($result_type == 'grand_final') {
            $avg_wr = ($m_curr['exists'] && $m_prev['exists']) ? (getVal($m_curr['wr']) + getVal($m_prev['wr'])) / 2 : getVal($m_curr['wr']);
            $avg_mcq = ($m_curr['exists'] && $m_prev['exists']) ? (getVal($m_curr['mcq']) + getVal($m_prev['mcq'])) / 2 : getVal($m_curr['mcq']);
            $avg_prac = ($m_curr['exists'] && $m_prev['exists']) ? (getVal($m_curr['prac']) + getVal($m_prev['prac'])) / 2 : getVal($m_curr['prac']);
            $final_total = round($avg_wr + $avg_mcq + $avg_prac);
        } else {
            $final_total = $m_curr['total'];
        }

        $is_merged = false; $partner = null;
        $clean_name = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $sub['subject_name']));
        
        if(strpos($clean_name, 'bangla1st') !== false || strpos($clean_name, 'english1st') !== false) {
            $target = str_replace('1st', '2nd', $clean_name);
            foreach($subjects as $s2) {
                if(strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $s2['subject_name'])) == $target) {
                    $m2_curr = getRawMarks($pdo_result, $db_res, $student['id'], $s2['id'], $exam_id);
                    $m2_prev = getRawMarks($pdo_result, $db_res, $student['id'], $s2['id'], $prev_exam_id);
                    
                    if($result_type == 'grand_final') {
                        $avg_wr2 = ($m2_curr['exists'] && $m2_prev['exists']) ? (getVal($m2_curr['wr']) + getVal($m2_prev['wr'])) / 2 : getVal($m2_curr['wr']);
                        $avg_mcq2 = ($m2_curr['exists'] && $m2_prev['exists']) ? (getVal($m2_curr['mcq']) + getVal($m2_prev['mcq'])) / 2 : getVal($m2_curr['mcq']);
                        $avg_prac2 = ($m2_curr['exists'] && $m2_prev['exists']) ? (getVal($m2_curr['prac']) + getVal($m2_prev['prac'])) / 2 : getVal($m2_curr['prac']);
                        $final_total2 = round($avg_wr2 + $avg_mcq2 + $avg_prac2);
                    } else {
                        $final_total2 = $m2_curr['total'];
                    }

                    $partner = [
                        'name'=>$s2['subject_name'], 'fm'=>$s2['full_mark'], 
                        'curr'=>$m2_curr, 'prev'=>$m2_prev, 'total'=>$final_total2,
                        'avg_wr'=>round($avg_wr2), 'avg_mcq'=>round($avg_mcq2)
                    ];
                    $processed[] = $s2['id'];
                    $is_merged = true; break;
                }
            }
        }
        $processed[] = $sub['id'];

        if($is_merged && $partner) {
            $comb_total = $final_total + $partner['total'];
            $comb_full = $sub['full_mark'] + $partner['fm'];
            $gp = getGP($comb_total, $comb_full);
            $lg = getGrade($comb_total, $comb_full);
            if($gp == 0) $is_fail = true;
            $total_obt += $comb_total; $gpa_sum += $gp; $sub_count++;
            
            $rows[] = [
                'name'=>$sub['subject_name'], 'fm'=>$sub['full_mark'],
                'curr'=>$m_curr, 'prev'=>$m_prev, 'total'=>$final_total,
                'avg_wr'=>round($avg_wr), 'avg_mcq'=>round($avg_mcq),
                'partner'=>$partner, 'is_merged'=>true, 'gp'=>$gp, 'lg'=>$lg
            ];
        } else {
            $gp = getGP($final_total, $sub['full_mark']);
            $lg = ($gp==0) ? 'F' : getGrade($final_total, $sub['full_mark']);
            if($gp == 0) $is_fail = true;
            $total_obt += $final_total; $gpa_sum += $gp; $sub_count++;
            
            $rows[] = [
                'name'=>$sub['subject_name'], 'fm'=>$sub['full_mark'],
                'curr'=>$m_curr, 'prev'=>$m_prev, 'total'=>$final_total,
                'avg_wr'=>round($avg_wr), 'avg_mcq'=>round($avg_mcq),
                'is_merged'=>false, 'gp'=>$gp, 'lg'=>$lg
            ];
        }
    }

    $final_gpa = ($sub_count > 0 && !$is_fail) ? ($gpa_sum / $sub_count) : 0;
    if($final_gpa > 5) $final_gpa = 5;
    $final_lg = $is_fail ? 'F' : getGrade($final_gpa*100, 500);
?>

<div class="page-container">
    <div>
        <table class="header-table">
            <tr>
                <td width="15%" align="center"><img src="../assets/logo.png" height="55"></td>
                <td width="85%" align="center">
                    <h1>BM UNION SCHOOL & COLLEGE</h1>
                    <p style="margin:0; font-weight:bold; font-size:12px;">Bandar, Narayanganj</p>
                    <h4 style="text-decoration: underline; margin: 3px;">ACADEMIC TRANSCRIPT</h4>
                    <div class="badge"><?= $exam_title ?></div>
                </td>
            </tr>
        </table>

        <table class="info-box">
            <tr>
                <td width="15%">Name:</td> <td width="40%"><?= $student['name'] ?></td>
                <td width="15%" align="right">Roll No:</td> 
                <td width="15%" style="border:1px solid #000; text-align:center;"><b><?= $student['roll_number'] ?></b></td>
            </tr>
            <tr>
                <td>ID:</td> <td><?= $student['id'] ?></td>
                <td align="right">Class:</td> <td align="center"><?= $student['class'] ?> (<?= $student['section'] ?>)</td>
            </tr>
            <tr>
                <td>Days:</td> <td><?= $att['total'] ?></td>
                <td align="right">Present:</td> <td align="center"><?= $att['present'] ?></td>
            </tr>
        </table>

        <table class="marks-table">
            <thead>
                <?php if($result_type == 'grand_final'): ?>
                <tr class="gf-header">
                    <th rowspan="2" width="20%">Subject</th> <th rowspan="2" width="5%">FM</th>
                    <th colspan="2">Half Yearly</th> <th colspan="2">Annual</th> <th colspan="2">Average</th>
                    <th rowspan="2" width="6%">Total</th> <th rowspan="2" width="5%">LG</th> <th rowspan="2" width="5%">GP</th>
                </tr>
                <tr class="gf-header">
                    <th>WR</th><th>MCQ</th> <th>WR</th><th>MCQ</th> <th>WR</th><th>MCQ</th>
                </tr>
                <?php else: ?>
                <tr>
                    <th width="30%">Subject</th> <th>FM</th> <th>CQ</th> <th>MCQ</th> <th>Prac</th> <th>Total</th> <th>LG</th> <th>GP</th>
                </tr>
                <?php endif; ?>
            </thead>
            <tbody>
                <?php foreach($rows as $r): ?>
                    <?php if($result_type == 'grand_final'): ?>
                        <tr>
                            <td class="text-start"><?= $r['name'] ?></td> <td><?= $r['fm'] ?></td>
                            <td><?= showMark($r['prev']['wr']) ?></td> <td><?= showMark($r['prev']['mcq']) ?></td>
                            <td><?= showMark($r['curr']['wr']) ?></td> <td><?= showMark($r['curr']['mcq']) ?></td>
                            <td><b><?= $r['avg_wr'] ?></b></td> <td><b><?= $r['avg_mcq'] ?></b></td>
                            <td><b><?= $r['total'] ?></b></td>
                            <?php if($r['is_merged']): ?>
                                <td rowspan="2" class="merged-cell"><b><?= $r['lg'] ?></b></td>
                                <td rowspan="2" class="merged-cell"><b><?= number_format($r['gp'], 2) ?></b></td>
                            <?php else: ?>
                                <td><b><?= $r['lg'] ?></b></td> <td><b><?= number_format($r['gp'], 2) ?></b></td>
                            <?php endif; ?>
                        </tr>
                        <?php if($r['is_merged']): ?>
                        <tr>
                            <td class="text-start"><?= $r['partner']['name'] ?></td> <td><?= $r['partner']['fm'] ?></td>
                            <td><?= showMark($r['partner']['prev']['wr']) ?></td> <td><?= showMark($r['partner']['prev']['mcq']) ?></td>
                            <td><?= showMark($r['partner']['curr']['wr']) ?></td> <td><?= showMark($r['partner']['curr']['mcq']) ?></td>
                            <td><b><?= $r['partner']['avg_wr'] ?></b></td> <td><b><?= $r['partner']['avg_mcq'] ?></b></td>
                            <td><b><?= $r['partner']['total'] ?></b></td>
                        </tr>
                        <?php endif; ?>
                    <?php else: ?>
                        <tr>
                            <td class="text-start"><?= $r['name'] ?></td> <td><?= $r['fm'] ?></td>
                            <td><?= showMark($r['curr']['wr']) ?></td> <td><?= showMark($r['curr']['mcq']) ?></td> <td><?= showMark($r['curr']['prac']) ?></td>
                            <td><b><?= $r['total'] ?></b></td>
                            <?php if($r['is_merged']): ?>
                                <td rowspan="2" class="merged-cell"><b><?= $r['lg'] ?></b></td>
                                <td rowspan="2" class="merged-cell"><b><?= number_format($r['gp'], 2) ?></b></td>
                            <?php else: ?>
                                <td><b><?= $r['lg'] ?></b></td> <td><b><?= number_format($r['gp'], 2) ?></b></td>
                            <?php endif; ?>
                        </tr>
                        <?php if($r['is_merged']): ?>
                        <tr>
                            <td class="text-start"><?= $r['partner']['name'] ?></td> <td><?= $r['partner']['fm'] ?></td>
                            <td><?= showMark($r['partner']['curr']['wr']) ?></td> <td><?= showMark($r['partner']['curr']['mcq']) ?></td> <td><?= showMark($r['partner']['curr']['prac']) ?></td>
                            <td><b><?= $r['partner']['total'] ?></b></td>
                        </tr>
                        <?php endif; ?>
                    <?php endif; ?>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr style="background:#f0f0f0;">
                    <td colspan="<?= ($result_type=='grand_final') ? 8 : 5 ?>" align="right" style="padding-right:10px;"><b>TOTAL RESULT:</b></td>
                    <td align="center"><b><?= $total_obt ?></b></td>
                    <td align="center"><b><?= $final_lg ?></b></td>
                    <td align="center"><b><?= number_format($final_gpa, 2) ?></b></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <div>
        <div class="signatures">
            <div>Class Teacher</div>
            <div>Guardian</div>
            <div>Headmaster</div>
        </div>
        <div class="footer">Generated on: <?= date('d-M-Y h:i A') ?> | BM Union School IT</div>
    </div>
</div>
<?php endforeach; ?>
<script>window.onload=function(){setTimeout(function(){window.print()},1000);}</script>
</body>
</html>
<?php
session_start();
require_once '../config.php';

/*
|--------------------------------------------------------------------------
| Admin Check
|--------------------------------------------------------------------------
*/
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    die("Access denied. Admin only.");
}

/*
|--------------------------------------------------------------------------
| PDO Detect
|--------------------------------------------------------------------------
*/
if (isset($pdo) && $pdo instanceof PDO) {
    $db = $pdo;
} elseif (isset($conn) && $conn instanceof PDO) {
    $db = $conn;
} else {
    die("Database connection (PDO) not found. Check config.php");
}

$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/
function h($str)
{
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

function buildQueryString($overrides = [])
{
    $params = $_GET;
    foreach ($overrides as $k => $v) {
        $params[$k] = $v;
    }
    return http_build_query($params);
}

function getDateRange($year, $month = '', $specificDate = '', $quick = '')
{
    $today = date('Y-m-d');

    if ($quick === 'today') {
        return [$today, $today];
    }

    if ($quick === 'this_month') {
        $start = date('Y-m-01');
        $end = date('Y-m-t');
        return [$start, $end];
    }

    if (!empty($specificDate)) {
        return [$specificDate, $specificDate];
    }

    if (!empty($year) && !empty($month)) {
        $start = sprintf('%04d-%02d-01', (int)$year, (int)$month);
        $end = date('Y-m-t', strtotime($start));
        return [$start, $end];
    }

    $currentYear = !empty($year) ? (int)$year : (int)date('Y');
    return [$currentYear . '-01-01', $currentYear . '-12-31'];
}

function generateDates($startDate, $endDate, $onlyWorkingDays = false)
{
    /*
    |--------------------------------------------------------------------------
    | Bangladesh স্কুলে অনেকে Friday off রাখে
    | যদি Saturday off হয়, তাহলে array এ 6 add করবে
    | PHP day index: 0=Sun, 5=Fri, 6=Sat
    |--------------------------------------------------------------------------
    */
    $weeklyOffDays = [5]; // Friday বাদ
    $holidayDates = [
        // '2026-03-26',
        // '2026-12-16',
    ];

    $dates = [];
    $start = new DateTime($startDate);
    $end = new DateTime($endDate);
    $end->modify('+1 day');

    $period = new DatePeriod($start, new DateInterval('P1D'), $end);

    foreach ($period as $dt) {
        $dateStr = $dt->format('Y-m-d');
        $dayNum = (int)$dt->format('w');

        if ($onlyWorkingDays) {
            if (in_array($dayNum, $weeklyOffDays, true)) {
                continue;
            }
            if (in_array($dateStr, $holidayDates, true)) {
                continue;
            }
        }

        $dates[] = $dateStr;
    }

    return $dates;
}

/*
|--------------------------------------------------------------------------
| Filters
|--------------------------------------------------------------------------
*/
$selectedYear        = isset($_GET['year']) ? trim($_GET['year']) : date('Y');
$selectedMonth       = isset($_GET['month']) ? trim($_GET['month']) : '';
$selectedDate        = isset($_GET['date']) ? trim($_GET['date']) : '';
$selectedTeacherId   = isset($_GET['teacher_id']) ? trim($_GET['teacher_id']) : '';
$selectedClass       = isset($_GET['class']) ? trim($_GET['class']) : '';
$selectedSection     = isset($_GET['section']) ? trim($_GET['section']) : '';
$selectedSession     = isset($_GET['session']) ? trim($_GET['session']) : 'all';
$quickFilter         = isset($_GET['quick']) ? trim($_GET['quick']) : '';
$onlyWorkingDays     = isset($_GET['working_days']) ? 1 : 0;
$exportCsv           = isset($_GET['export']) && $_GET['export'] === 'csv';

list($startDate, $endDate) = getDateRange($selectedYear, $selectedMonth, $selectedDate, $quickFilter);

/*
|--------------------------------------------------------------------------
| Teacher list
|--------------------------------------------------------------------------
*/
$teachersStmt = $db->query("
    SELECT id, username
    FROM users
    WHERE role = 'teacher'
    ORDER BY username ASC
");
$teachers = $teachersStmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Class / Section lists
|--------------------------------------------------------------------------
*/
$classStmt = $db->query("
    SELECT DISTINCT class
    FROM students
    ORDER BY CAST(class AS UNSIGNED), class
");
$classes = $classStmt->fetchAll(PDO::FETCH_COLUMN);

$sectionStmt = $db->query("
    SELECT DISTINCT section
    FROM students
    WHERE section IS NOT NULL AND section != ''
    ORDER BY section ASC
");
$sections = $sectionStmt->fetchAll(PDO::FETCH_COLUMN);

/*
|--------------------------------------------------------------------------
| Combo list: teacher + class + section
|--------------------------------------------------------------------------
| attendance table এ section নাই, তাই students থেকে নিচ্ছি
|--------------------------------------------------------------------------
*/
$comboSql = "
    SELECT DISTINCT
        a.teacher_id,
        u.username AS teacher_name,
        a.class,
        COALESCE(s.section, '') AS section
    FROM attendance a
    INNER JOIN users u ON u.id = a.teacher_id
    INNER JOIN students s ON s.id = a.student_id
    WHERE u.role = 'teacher'
";
$comboParams = [];

if ($selectedTeacherId !== '') {
    $comboSql .= " AND a.teacher_id = :teacher_id ";
    $comboParams[':teacher_id'] = $selectedTeacherId;
}
if ($selectedClass !== '') {
    $comboSql .= " AND a.class = :class ";
    $comboParams[':class'] = $selectedClass;
}
if ($selectedSection !== '') {
    $comboSql .= " AND s.section = :section ";
    $comboParams[':section'] = $selectedSection;
}
$comboSql .= " ORDER BY a.class ASC, s.section ASC, u.username ASC ";

$comboStmt = $db->prepare($comboSql);
$comboStmt->execute($comboParams);
$combos = $comboStmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Attendance submitted map
|--------------------------------------------------------------------------
*/
$attendanceSql = "
    SELECT DISTINCT
        a.teacher_id,
        a.class,
        COALESCE(s.section, '') AS section,
        a.attendance_date,
        a.attendance_session
    FROM attendance a
    INNER JOIN students s ON s.id = a.student_id
    WHERE a.attendance_date BETWEEN :start_date AND :end_date
";
$attendanceParams = [
    ':start_date' => $startDate,
    ':end_date'   => $endDate,
];

if ($selectedTeacherId !== '') {
    $attendanceSql .= " AND a.teacher_id = :teacher_id ";
    $attendanceParams[':teacher_id'] = $selectedTeacherId;
}
if ($selectedClass !== '') {
    $attendanceSql .= " AND a.class = :class ";
    $attendanceParams[':class'] = $selectedClass;
}
if ($selectedSection !== '') {
    $attendanceSql .= " AND s.section = :section ";
    $attendanceParams[':section'] = $selectedSection;
}
if ($selectedSession !== '' && $selectedSession !== 'all') {
    $attendanceSql .= " AND a.attendance_session = :attendance_session ";
    $attendanceParams[':attendance_session'] = $selectedSession;
}

$attendanceStmt = $db->prepare($attendanceSql);
$attendanceStmt->execute($attendanceParams);
$attendanceRows = $attendanceStmt->fetchAll(PDO::FETCH_ASSOC);

$attendanceMap = [];
foreach ($attendanceRows as $row) {
    $k = $row['teacher_id'] . '|' . $row['class'] . '|' . $row['section'] . '|' . $row['attendance_date'];
    $attendanceMap[$k] = true;
}

/*
|--------------------------------------------------------------------------
| Missing logic
|--------------------------------------------------------------------------
*/
$allDates = generateDates($startDate, $endDate, (bool)$onlyWorkingDays);

$missingRows = [];
$summary = [];
$missingDatesUnique = [];
$teachersMissingUnique = [];
$classSectionMissingUnique = [];

foreach ($combos as $combo) {
    $teacherId   = $combo['teacher_id'];
    $teacherName = $combo['teacher_name'];
    $class       = $combo['class'];
    $section     = $combo['section'];

    $summaryKey = $teacherId . '|' . $class . '|' . $section;

    if (!isset($summary[$summaryKey])) {
        $summary[$summaryKey] = [
            'teacher_id'    => $teacherId,
            'teacher_name'  => $teacherName,
            'class'         => $class,
            'section'       => $section,
            'missing_count' => 0,
            'missing_dates' => [],
        ];
    }

    foreach ($allDates as $date) {
        $key = $teacherId . '|' . $class . '|' . $section . '|' . $date;

        if (!isset($attendanceMap[$key])) {
            $missingRows[] = [
                'missing_date' => $date,
                'teacher_id'   => $teacherId,
                'teacher_name' => $teacherName,
                'class'        => $class,
                'section'      => $section,
                'session'      => ($selectedSession === 'all' ? 'all' : $selectedSession),
                'month_name'   => date('F Y', strtotime($date)),
                'day_name'     => date('l', strtotime($date)),
            ];

            $summary[$summaryKey]['missing_count']++;
            $summary[$summaryKey]['missing_dates'][] = $date;

            $missingDatesUnique[$date] = true;
            $teachersMissingUnique[$teacherId] = true;
            $classSectionMissingUnique[$class . '|' . $section] = true;
        }
    }
}

$summary = array_values($summary);

usort($missingRows, function ($a, $b) {
    $cmp = strcmp($a['missing_date'], $b['missing_date']);
    if ($cmp !== 0) return $cmp;
    return strcmp($a['teacher_name'], $b['teacher_name']);
});

usort($summary, function ($a, $b) {
    if ($b['missing_count'] == $a['missing_count']) {
        return strcmp($a['teacher_name'], $b['teacher_name']);
    }
    return $b['missing_count'] <=> $a['missing_count'];
});

/*
|--------------------------------------------------------------------------
| CSV Export
|--------------------------------------------------------------------------
*/
if ($exportCsv) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=missing_attendance_report_' . date('Ymd_His') . '.csv');

    $output = fopen('php://output', 'w');
    fputcsv($output, ['Date', 'Day', 'Month', 'Teacher', 'Class', 'Section', 'Session']);

    foreach ($missingRows as $row) {
        fputcsv($output, [
            $row['missing_date'],
            $row['day_name'],
            $row['month_name'],
            $row['teacher_name'],
            $row['class'],
            $row['section'],
            $row['session']
        ]);
    }

    fclose($output);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Missing Attendance Report</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body{
            font-family: Arial, sans-serif;
            background:#f4f6f9;
            margin:0;
            padding:20px;
            color:#222;
        }
        .container{
            max-width:1450px;
            margin:0 auto;
        }
        .card{
            background:#fff;
            border-radius:10px;
            box-shadow:0 2px 10px rgba(0,0,0,.08);
            padding:20px;
            margin-bottom:20px;
        }
        h1,h2,h3{margin-top:0}
        .filter-grid{
            display:grid;
            grid-template-columns:repeat(auto-fit,minmax(170px,1fr));
            gap:12px;
        }
        label{
            display:block;
            margin-bottom:6px;
            font-weight:bold;
            font-size:14px;
        }
        input,select,button{
            width:100%;
            padding:10px;
            border:1px solid #ccc;
            border-radius:6px;
            box-sizing:border-box;
            font-size:14px;
        }
        .checkbox-wrap{
            display:flex;
            align-items:center;
            gap:8px;
            margin-top:24px;
        }
        .checkbox-wrap input{
            width:auto;
        }
        .btn-row{
            display:flex;
            gap:10px;
            flex-wrap:wrap;
            margin-top:14px;
        }
        .btn{
            width:auto;
            background:#007bff;
            color:#fff;
            border:none;
            cursor:pointer;
            padding:10px 18px;
            text-decoration:none;
            border-radius:6px;
            display:inline-block;
        }
        .btn-secondary{
            background:#6c757d;
        }
        .btn-success{
            background:#28a745;
        }
        .btn-warning{
            background:#fd7e14;
        }
        .quick-links{
            display:flex;
            gap:10px;
            flex-wrap:wrap;
            margin-top:12px;
        }
        .quick-links a{
            text-decoration:none;
            background:#e9ecef;
            color:#222;
            padding:8px 12px;
            border-radius:6px;
            font-size:14px;
        }
        .stats{
            display:grid;
            grid-template-columns:repeat(auto-fit,minmax(220px,1fr));
            gap:12px;
        }
        .stat-box{
            background:#f8f9fa;
            border-left:4px solid #007bff;
            padding:15px;
            border-radius:8px;
        }
        .stat-box h3{
            margin:0 0 6px;
            font-size:15px;
        }
        .stat-box p{
            margin:0;
            font-size:22px;
            font-weight:bold;
        }
        table{
            width:100%;
            border-collapse:collapse;
            margin-top:12px;
        }
        th,td{
            border:1px solid #ddd;
            padding:10px;
            font-size:14px;
            text-align:left;
            vertical-align:top;
        }
        th{
            background:#f1f3f5;
        }
        tr:nth-child(even){
            background:#fafafa;
        }
        .badge{
            display:inline-block;
            padding:4px 8px;
            background:#dc3545;
            color:#fff;
            border-radius:12px;
            font-size:12px;
        }
        .muted{
            color:#666;
            font-size:13px;
        }
        .empty{
            padding:15px;
            background:#e9f7ef;
            color:#155724;
            border-radius:8px;
        }
        .print-only{display:none}
        @media print{
            .no-print{display:none !important}
            .print-only{display:block}
            body{background:#fff;padding:0}
            .card{box-shadow:none;border:1px solid #ddd}
        }
    </style>
</head>
<body>
<div class="container">

    <div class="card no-print">
        <h1>Missing Attendance Report</h1>
        <p class="muted">
            শুধু যেসব teacher / class / section নির্বাচিত তারিখে attendance দেয় নাই, শুধু তাদের list দেখাবে।
        </p>

        <form method="GET">
            <div class="filter-grid">
                <div>
                    <label>Year</label>
                    <input type="number" name="year" value="<?php echo h($selectedYear); ?>" min="2020" max="2100">
                </div>

                <div>
                    <label>Month</label>
                    <select name="month">
                        <option value="">All Months</option>
                        <?php for ($m=1; $m<=12; $m++): ?>
                            <option value="<?php echo $m; ?>" <?php echo ((string)$selectedMonth === (string)$m) ? 'selected' : ''; ?>>
                                <?php echo date('F', mktime(0,0,0,$m,1)); ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                </div>

                <div>
                    <label>Specific Date</label>
                    <input type="date" name="date" value="<?php echo h($selectedDate); ?>">
                </div>

                <div>
                    <label>Teacher</label>
                    <select name="teacher_id">
                        <option value="">All Teachers</option>
                        <?php foreach ($teachers as $teacher): ?>
                            <option value="<?php echo h($teacher['id']); ?>" <?php echo ((string)$selectedTeacherId === (string)$teacher['id']) ? 'selected' : ''; ?>>
                                <?php echo h($teacher['username']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Class</label>
                    <select name="class">
                        <option value="">All Classes</option>
                        <?php foreach ($classes as $class): ?>
                            <option value="<?php echo h($class); ?>" <?php echo ((string)$selectedClass === (string)$class) ? 'selected' : ''; ?>>
                                <?php echo h($class); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Section</label>
                    <select name="section">
                        <option value="">All Sections</option>
                        <?php foreach ($sections as $section): ?>
                            <option value="<?php echo h($section); ?>" <?php echo ((string)$selectedSection === (string)$section) ? 'selected' : ''; ?>>
                                <?php echo h($section); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label>Session</label>
                    <select name="session">
                        <option value="all" <?php echo ($selectedSession === 'all') ? 'selected' : ''; ?>>Both / Any Missing</option>
                        <option value="morning" <?php echo ($selectedSession === 'morning') ? 'selected' : ''; ?>>Morning</option>
                        <option value="after_tiffin" <?php echo ($selectedSession === 'after_tiffin') ? 'selected' : ''; ?>>After Tiffin</option>
                    </select>
                </div>

                <div class="checkbox-wrap">
                    <input type="checkbox" name="working_days" value="1" <?php echo $onlyWorkingDays ? 'checked' : ''; ?>>
                    <label style="margin:0;">Only Working Days</label>
                </div>
            </div>

            <div class="btn-row">
                <button type="submit" class="btn">Show Report</button>
                <a class="btn btn-secondary" href="admin_missing_attendance_report.php">Reset</a>
                <a class="btn btn-success" href="?<?php echo h(buildQueryString(['export' => 'csv'])); ?>">Excel Export</a>
                <button type="button" class="btn btn-warning" onclick="window.print()">Print</button>
            </div>

            <div class="quick-links">
                <a href="?<?php echo h(buildQueryString(['quick' => 'today', 'date' => '', 'month' => '', 'year' => date('Y')])); ?>">Today</a>
                <a href="?<?php echo h(buildQueryString(['quick' => 'this_month', 'date' => '', 'month' => '', 'year' => date('Y')])); ?>">This Month</a>
                <a href="?<?php echo h(buildQueryString(['quick' => '', 'date' => date('Y-m-d'), 'month' => '', 'year' => date('Y')])); ?>">Specific Today Date</a>
            </div>
        </form>
    </div>

    <div class="card print-only">
        <h2>Missing Attendance Report</h2>
        <p>
            Date Range: <?php echo h($startDate . ' to ' . $endDate); ?><br>
            Session: <?php echo h($selectedSession); ?><br>
            Working Days Only: <?php echo $onlyWorkingDays ? 'Yes' : 'No'; ?>
        </p>
    </div>

    <div class="card">
        <h2>Dashboard Count</h2>
        <div class="stats">
            <div class="stat-box">
                <h3>Date Range</h3>
                <p style="font-size:16px;"><?php echo h($startDate . ' to ' . $endDate); ?></p>
            </div>
            <div class="stat-box">
                <h3>Total Missing Rows</h3>
                <p><?php echo count($missingRows); ?></p>
            </div>
            <div class="stat-box">
                <h3>Missing Dates</h3>
                <p><?php echo count($missingDatesUnique); ?></p>
            </div>
            <div class="stat-box">
                <h3>Teachers Missing</h3>
                <p><?php echo count($teachersMissingUnique); ?></p>
            </div>
            <div class="stat-box">
                <h3>Class/Section Missing</h3>
                <p><?php echo count($classSectionMissingUnique); ?></p>
            </div>
        </div>
    </div>

    <div class="card">
        <h2>Summary</h2>

        <?php
        $hasSummary = false;
        foreach ($summary as $item) {
            if ($item['missing_count'] > 0) {
                $hasSummary = true;
                break;
            }
        }
        ?>

        <?php if (!$hasSummary): ?>
            <div class="empty">এই filter অনুযায়ী কোনো missing attendance পাওয়া যায়নি।</div>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Teacher</th>
                        <th>Class</th>
                        <th>Section</th>
                        <th>Missing Count</th>
                        <th>Missing Dates</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $sl = 1;
                foreach ($summary as $item):
                    if ($item['missing_count'] <= 0) continue;
                ?>
                    <tr>
                        <td><?php echo $sl++; ?></td>
                        <td><?php echo h($item['teacher_name']); ?></td>
                        <td><?php echo h($item['class']); ?></td>
                        <td><?php echo h($item['section']); ?></td>
                        <td><span class="badge"><?php echo h($item['missing_count']); ?> day(s)</span></td>
                        <td><?php echo h(implode(', ', $item['missing_dates'])); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2>Only Missing List</h2>
        <p class="muted">
            এখানে শুধু ওই দিন/সময়ে যারা attendance দেয় নাই, শুধু তাদের list দেখানো হচ্ছে।
        </p>

        <?php if (empty($missingRows)): ?>
            <div class="empty">কোনো missing detail পাওয়া যায়নি।</div>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Date</th>
                        <th>Day</th>
                        <th>Month</th>
                        <th>Teacher</th>
                        <th>Class</th>
                        <th>Section</th>
                        <th>Session</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($missingRows as $i => $row): ?>
                    <tr>
                        <td><?php echo $i + 1; ?></td>
                        <td><?php echo h($row['missing_date']); ?></td>
                        <td><?php echo h($row['day_name']); ?></td>
                        <td><?php echo h($row['month_name']); ?></td>
                        <td><?php echo h($row['teacher_name']); ?></td>
                        <td><?php echo h($row['class']); ?></td>
                        <td><?php echo h($row['section']); ?></td>
                        <td><?php echo h($row['session']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

</div>
</body>
</html>
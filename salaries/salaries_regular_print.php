<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/salaries_common.php';

$errors = [];
$employees = [];

function calcSalaryRow(array $employee): array
{
    $dailySalary          = (float)($employee['daily_salary'] ?? 100);
    $overtimeHourlyRate   = (float)($employee['overtime_hourly_rate'] ?? 10);
    $workingHours         = (float)($employee['working_hours'] ?? 8);
    $attendanceDays       = (float)($employee['attendance_days'] ?? 0);
    $paidLeaveDays        = (float)($employee['paid_leave_days'] ?? 0);
    $totalOvertime        = (float)($employee['total_overtime'] ?? 0);
    $totalLateHours       = (float)($employee['total_late_hours'] ?? 0);
    $totalDeductedHours   = (float)($employee['total_deducted_hours'] ?? 0);
    $totalBonuses         = (float)($employee['total_bonuses'] ?? 0);
    $totalDeductions      = (float)($employee['total_deductions'] ?? 0);

    $basicSalary               = $dailySalary * $attendanceDays;
    $overtimeSalary            = (($employee['employee_type'] ?? 'regular') === 'production') ? 0 : ($totalOvertime * $overtimeHourlyRate);
    $hourlyRate                = $dailySalary / ($workingHours > 0 ? $workingHours : 8);
    $lateDeduction             = $totalLateHours * $hourlyRate;
    $deductionRequestDeduction = $totalDeductedHours * $hourlyRate;
    $netSalary                 = $basicSalary + $overtimeSalary + $totalBonuses - $totalDeductions - $lateDeduction - $deductionRequestDeduction;

    return compact(
        'dailySalary','overtimeHourlyRate','workingHours',
        'attendanceDays','paidLeaveDays','totalOvertime','totalLateHours',
        'totalDeductedHours','totalBonuses','totalDeductions',
        'basicSalary','overtimeSalary','hourlyRate',
        'lateDeduction','deductionRequestDeduction','netSalary'
    ) + [
        'daily_salary'                 => $dailySalary,
        'overtime_hourly_rate'         => $overtimeHourlyRate,
        'working_hours'                => $workingHours,
        'attendance_days'              => $attendanceDays,
        'paid_leave_days'              => $paidLeaveDays,
        'total_overtime'               => $totalOvertime,
        'total_late_hours'             => $totalLateHours,
        'total_deducted_hours'         => $totalDeductedHours,
        'total_bonuses'                => $totalBonuses,
        'total_deductions'             => $totalDeductions,
        'basic_salary'                 => $basicSalary,
        'overtime_salary'              => $overtimeSalary,
        'hourly_rate'                  => $hourlyRate,
        'late_deduction'               => $lateDeduction,
        'deduction_request_deduction'  => $deductionRequestDeduction,
        'net_salary'                   => $netSalary,
    ];
}

function renderSection(string $title, string $gender, array $emps, string $totalId, float $initTotal): void
{
    $iconClass = $gender === 'male' ? 'fas fa-mars' : 'fas fa-venus';
    $badgeId   = $gender . 'CountBadge';
    $printCountId = $gender . 'PrintCount';
    ?>
    <div class="sal-section" data-gender="<?= $gender ?>">

        <div class="sal-section-head">
            <div class="sal-section-head-left">
                <span class="sal-icon <?= $gender ?>"><i class="<?= $iconClass ?>"></i></span>
                <div>
                    <h2><?= htmlspecialchars($title) ?> <span class="sal-count" id="<?= $badgeId ?>"><?= count($emps) ?></span></h2>
                    <p class="no-print">يمكنك استبعاد أي موظف قبل اعتماد النسخة النهائية للطباعة</p>
                </div>
            </div>
            <div class="sal-print-summary print-only">
                عدد الموظفين: <span id="<?= $printCountId ?>" class="font-mono sal-print-count"><?= count($emps) ?></span>
            </div>
            <span class="sal-active-badge no-print">نشط في الكشف الحالي</span>
        </div>

        <div class="sal-table-wrap">
            <table class="sal-table">
                <thead>
                    <tr>
                        <th class="c-act no-print">إجراء</th>
                        <th class="c-seq">م</th>
                        <th class="c-name">اسم الموظف</th>
                        <th class="c-num">أيام العمل</th>
                        <th class="c-num">إجازات مدفوعة</th>
                        <th class="c-num">الراتب الأساسي</th>
                        <th class="c-num">الأوفرتايم</th>
                        <th class="c-num">المكافآت</th>
                        <th class="c-num">الخصومات</th>
                        <th class="c-num">خصم التأخير</th>
                        <th class="c-num">خصم الاستئذان</th>
                        <th class="c-net">صافي المرتب</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($emps)): ?>
                    <tr><td colspan="12" class="sal-empty">لا توجد بيانات متاحة لهذا القسم في الفترة المحددة</td></tr>
                <?php else: ?>
                    <?php foreach ($emps as $emp): ?>
                        <?php
                        $c   = $emp['calc'];
                        $id  = (int)($emp['id'] ?? 0);
                        $zero= ((float)$c['attendance_days'] === 0.0);
                        ?>
                        <tr class="sal-row<?= $zero ? ' excluded' : '' ?>"
                            data-gender="<?= $gender ?>"
                            data-net="<?= (float)$c['net_salary'] ?>"
                            data-days="<?= (float)$c['attendance_days'] ?>">

                            <td class="c-act no-print">
                                <button type="button"
                                        class="btn-excl<?= $zero ? ' excl-on' : '' ?>"
                                        onclick="toggleRow(this)"
                                        title="<?= $zero ? 'إعادة الإدراج' : 'استبعاد الموظف' ?>">
                                    <?= $zero ? 'مستبعد' : 'استبعاد' ?>
                                </button>
                            </td>
                            <td class="c-seq font-mono row-sequence">-</td>
                            <td class="c-name"><?= htmlspecialchars($emp['name'] ?? '') ?></td>
                            <td class="c-num font-mono"><?= number_format($c['attendance_days'], 0) ?></td>
                            <td class="c-num font-mono"><?= number_format($c['paid_leave_days'], 0) ?></td>
                            <td class="c-num font-mono"><?= number_format($c['basic_salary'], 2) ?></td>
                            <td class="c-num font-mono g"><?= number_format($c['overtime_salary'], 2) ?></td>
                            <td class="c-num font-mono g"><?= number_format($c['total_bonuses'], 2) ?></td>
                            <td class="c-num font-mono r"><?= number_format($c['total_deductions'], 2) ?></td>
                            <td class="c-num font-mono r"><?= number_format($c['late_deduction'], 2) ?></td>
                            <td class="c-num font-mono r"><?= number_format($c['deduction_request_deduction'], 2) ?></td>
                            <td class="c-net font-mono"><?= number_format($c['net_salary'], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="sal-total">
            <span>إجمالي صافي قيم كشف <?= htmlspecialchars($title) ?>:</span>
            <strong><span id="<?= $totalId ?>"><?= number_format($initTotal, 2) ?></span> <em class="currency">جنيه مصري</em></strong>
        </div>
    </div>
    <?php
}

/* ── DB Processing ── */
try {
    salaryEnsureTables($db);

    $start_date = $_GET['start_date'] ?? date('Y-m-01');
    $end_date   = $_GET['end_date']   ?? date('Y-m-t', strtotime($start_date));
    $search     = trim($_GET['search'] ?? '');

    $start_date = date('Y-m-d', strtotime($start_date));
    $end_date   = date('Y-m-d', strtotime($end_date));
    if (strtotime($end_date) < strtotime($start_date)) $end_date = $start_date;

    $start_datetime = $start_date . ' 00:00:00';
    $end_datetime   = $end_date   . ' 23:59:59';

    $factory_name = function_exists('getFactoryName') ? getFactoryName() : '';
    $factory_logo = function_exists('getFactoryLogo') ? getFactoryLogo() : '';

    $hasSalaryTransactions = salaryTableExists($db, 'salary_transactions');
    $hasDeductionRequests  = salaryTableExists($db, 'deduction_requests');

    $selectBonuses       = $hasSalaryTransactions ? "COALESCE(bonuses.total_bonuses,0)"           : "0";
    $selectDeductions    = $hasSalaryTransactions ? "COALESCE(deductions.total_deductions,0)"      : "0";
    $selectDeductedHours = $hasDeductionRequests  ? "COALESCE(deduction_summary.total_deducted_hours,0)" : "0";

    $params = [$start_datetime, $end_datetime];

    $joinAttendanceSummary = "LEFT JOIN (
        SELECT a.employee_id,
               COUNT(DISTINCT DATE(a.date)) as attendance_days,
               COUNT(DISTINCT CASE WHEN COALESCE(a.attendance_type,'present')='paid_leave' THEN DATE(a.date) END) as paid_leave_days,
               COALESCE(SUM(CASE WHEN COALESCE(a.attendance_type,'present')='paid_leave' THEN 0 ELSE a.overtime_hours END),0) as total_overtime,
               COALESCE(SUM(CASE WHEN COALESCE(a.attendance_type,'present')='paid_leave' THEN 0 ELSE a.late_hours END),0) as total_late_hours
        FROM attendance a WHERE a.date BETWEEN ? AND ?
        GROUP BY a.employee_id
    ) attendance_summary ON e.id = attendance_summary.employee_id";

    $joinBonuses = $joinDeductions = $joinDeductionRequests = '';

    if ($hasSalaryTransactions) {
        $joinBonuses = "LEFT JOIN (SELECT employee_id,SUM(amount) as total_bonuses FROM salary_transactions WHERE type='bonus' AND date BETWEEN ? AND ? GROUP BY employee_id) bonuses ON e.id=bonuses.employee_id";
        $params[] = $start_date; $params[] = $end_date;
        $joinDeductions = "LEFT JOIN (SELECT employee_id,SUM(amount) as total_deductions FROM salary_transactions WHERE type='deduction' AND date BETWEEN ? AND ? GROUP BY employee_id) deductions ON e.id=deductions.employee_id";
        $params[] = $start_date; $params[] = $end_date;
    }

    if ($hasDeductionRequests) {
        $joinDeductionRequests = "LEFT JOIN (
            SELECT a.employee_id, COALESCE(SUM(COALESCE(dr_by_day.day_deducted_hours,0)),0) as total_deducted_hours
            FROM attendance a
            LEFT JOIN (SELECT employee_id,date,SUM(deducted_hours) as day_deducted_hours FROM deduction_requests GROUP BY employee_id,date) dr_by_day
                ON a.employee_id=dr_by_day.employee_id AND DATE(a.date)=DATE(dr_by_day.date)
            WHERE a.date BETWEEN ? AND ? AND COALESCE(a.attendance_type,'present')<>'paid_leave'
            GROUP BY a.employee_id
        ) deduction_summary ON e.id=deduction_summary.employee_id";
        $params[] = $start_datetime; $params[] = $end_datetime;
    }

    $searchCond = '';
    if ($search !== '') {
        $searchCond = " AND (e.name LIKE ? OR CAST(e.id AS CHAR) LIKE ?)";
        $params[] = "%$search%"; $params[] = "%$search%";
    }

    $stmt = $db->prepare("SELECT e.id,e.name,e.gender,
        COALESCE(e.daily_salary,100) as daily_salary,
        COALESCE(e.overtime_hourly_rate,10) as overtime_hourly_rate,
        COALESCE(e.working_hours,8) as working_hours,
        COALESCE(e.employee_type,'regular') as employee_type,
        COALESCE(attendance_summary.attendance_days,0) as attendance_days,
        COALESCE(attendance_summary.paid_leave_days,0) as paid_leave_days,
        COALESCE(attendance_summary.total_overtime,0) as total_overtime,
        COALESCE(attendance_summary.total_late_hours,0) as total_late_hours,
        $selectDeductedHours as total_deducted_hours,
        $selectBonuses as total_bonuses,
        $selectDeductions as total_deductions
    FROM employees e
    $joinAttendanceSummary $joinBonuses $joinDeductions $joinDeductionRequests
    WHERE e.is_deleted=0 AND COALESCE(e.salary_type,'regular')='regular'
    $searchCond ORDER BY e.name");
    $stmt->execute($params);
    $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($employees as &$emp) $emp['calc'] = calcSalaryRow($emp);
    unset($emp);

} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ: ".$e->getMessage()."\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء تحميل البيانات المجمعة للرواتب.';
}

$male   = array_values(array_filter($employees, fn($e) => ($e['gender'] ?? 'male') === 'male'));
$female = array_values(array_filter($employees, fn($e) => ($e['gender'] ?? 'male') === 'female'));

$maleTotal = $femaleTotal = 0;
foreach ($male   as $e) { if ((float)($e['calc']['attendance_days']??0)>0) $maleTotal   += (float)($e['calc']['net_salary']??0); }
foreach ($female as $e) { if ((float)($e['calc']['attendance_days']??0)>0) $femaleTotal += (float)($e['calc']['net_salary']??0); }
?>

<div class="sal-page print-landscape">
<div class="sal-shell">

<?php if (!empty($errors)): ?>
    <p class="sal-err"><?= htmlspecialchars($errors[0]) ?></p>
<?php else: ?>

<div class="sal-header">
    <?php
    $meta = [
        'الفترة' => "من {$start_date} إلى {$end_date}",
        'إجمالي القوى العاملة' => (count($male) + count($female)) . ' موظف وموظفة',
        'تاريخ الإصدار' => date('Y-m-d')
    ];
    echo renderPrintDocumentHeader(
        'كشف رواتب العاملين الشامل (رواتب عادية)',
        $meta,
        'بيان استحقاقات الرواتب، الأوفرتايم، المكافآت، والاستقطاعات',
        ['logo_url' => getFactoryLogoUrl($ASSET_BASE ?? '')]
    );
    ?>
    <div class="sal-info-bar no-print">
        <i class="fas fa-info-circle"></i>
        <span>الموظفون الذين تبلغ أيام عملهم الفعلي (0) تم استبعادهم تلقائياً من عمليات الحساب الإجمالية، يمكنك إعادة إدراجهم يدوياً.</span>
    </div>
</div>

<div class="sal-cards no-print">
    <div class="sal-card male">
        <div class="sal-card-label">الموظفون الذكور (نشط)</div>
        <div class="sal-card-val font-mono" id="maleCountSummary"><?= count($male) ?></div>
        <div class="sal-card-sub">صافي المستحق: <span class="font-mono" id="maleTotalSummary"><?= number_format($maleTotal,2) ?></span> ج.م</div>
    </div>
    <div class="sal-card female">
        <div class="sal-card-label">الموظفات الإناث (نشط)</div>
        <div class="sal-card-val font-mono" id="femaleCountSummary"><?= count($female) ?></div>
        <div class="sal-card-sub">صافي المستحق: <span class="font-mono" id="femaleTotalSummary"><?= number_format($femaleTotal,2) ?></span> ج.م</div>
    </div>
    <div class="sal-card grand">
        <div class="sal-card-label">إجمالي القوى العاملة المدرجة</div>
        <div class="sal-card-val font-mono" id="grandCountSummary"><?= count($male)+count($female) ?></div>
        <div class="sal-card-sub">مجموع الرواتب: <span class="font-mono" id="grandTotalSummary"><?= number_format($maleTotal+$femaleTotal,2) ?></span> ج.م</div>
    </div>
    <div class="sal-card excl">
        <div class="sal-card-label">المستبعدين من التقرير الحالي</div>
        <div class="sal-card-val font-mono" id="excludedCountSummary">0</div>
        <div class="sal-card-sub">تم حجبهم من الطباعة وصافي الصرف</div>
    </div>
</div>

<div class="sal-toolbar no-print">
    <button type="button" onclick="clearExclusions()" class="btn btn-outline"><i class="fas fa-undo"></i> إلغاء الاستبعادات</button>
    <button type="button" onclick="window.print()" class="btn btn-dark"><i class="fas fa-print"></i> إصدار وطباعة المستند (Landscape)</button>
    <a class="btn btn-gray" href="salaries_regular.php?start_date=<?= urlencode($start_date) ?>&end_date=<?= urlencode($end_date) ?>&search=<?= urlencode($search) ?>">
        <i class="fas fa-arrow-right"></i> لوحة الإدارة العامة
    </a>
</div>

<div class="sal-content">
    <?php renderSection('كشف رواتب الموظفين (الرجال)',   'male',   $male,   'maleSectionTotal',   $maleTotal); ?>
    <hr class="sal-divider no-print">
    <?php renderSection('كشف رواتب الموظفات (السيدات)', 'female', $female, 'femaleSectionTotal', $femaleTotal); ?>

    <div class="sal-final" role="status">
        <div class="fl">إجمالي صافي المبالغ النقدية المستحقة للصرف النهائي</div>
        <div class="fa">
            <span class="font-mono" id="grandFinalAmount"><?= number_format($maleTotal+$femaleTotal,2) ?></span>
            <span class="fc">جنيه مصري لا غير</span>
        </div>
    </div>

    <div class="print-signatures-block" style="margin-top: 32px;">
        <div class="print-sig-col">
            <div class="sig-title">إعداد الكشف</div>
            <div class="sig-line"></div>
        </div>
        <div class="print-sig-col">
            <div class="sig-title">المراجع المالي</div>
            <div class="sig-line"></div>
        </div>
        <div class="print-sig-col">
            <div class="sig-title">اعتماد المدير العام</div>
            <div class="sig-line"></div>
        </div>
    </div>
</div>

<?php endif; ?>
</div></div>

<script src="<?php echo $ASSET_BASE; ?>js/salaries_regular_print.js"></script>
<script src="<?php echo $ASSET_BASE; ?>assets/js/core/print-system.js?v=<?php echo time(); ?>"></script>
</body>
</html>
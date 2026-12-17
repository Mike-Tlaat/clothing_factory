<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
    $employee_id = $_GET['employee_id'] ?? '';
    $start_date = $_GET['start_date'] ?? '';
    $end_date = $_GET['end_date'] ?? '';
    $report = [];
    $bonuses = [];
    $deductions = [];
    $factory_name = getFactoryName();
    $factory_logo = getFactoryLogo();

    if ($employee_id && $start_date && $end_date) {
        $stmt = $db->prepare("
            SELECT
                e.name,
                e.daily_salary,
                e.overtime_hourly_rate,
                e.working_hours,
                e.is_deleted,
                CASE
                    WHEN a.id IS NULL THEN 0
                    ELSE e.transport_amount
                END AS transport_amount,
                c.date,
                CASE WHEN a.id IS NULL THEN NULL ELSE a.check_in END AS check_in,
                CASE WHEN a.id IS NULL THEN NULL ELSE a.check_out END AS check_out,
                CASE WHEN a.id IS NULL THEN 0 ELSE a.overtime_hours END AS overtime_hours,
                CASE WHEN a.id IS NULL THEN 0 ELSE a.late_hours END AS late_hours,
                CASE
                    WHEN a.id IS NOT NULL THEN COALESCE(a.attendance_type, 'present')
                    WHEN c.is_friday = 1 THEN 'leave'
                    ELSE 'absent'
                END AS attendance_type,
                CASE WHEN a.id IS NULL THEN 0 ELSE COALESCE(dr.deducted_hours, 0) END AS deducted_hours
            FROM calendar c
            JOIN employees e ON e.id = ?
            LEFT JOIN attendance a ON a.employee_id = e.id AND DATE(a.date) = c.date
            LEFT JOIN (
                SELECT employee_id, date, SUM(deducted_hours) as deducted_hours
                FROM deduction_requests
                GROUP BY employee_id, date
            ) dr ON dr.employee_id = e.id AND dr.date = c.date
            WHERE c.date BETWEEN ? AND ?
              AND COALESCE(e.salary_type, 'regular') = 'regular'
            ORDER BY c.date
        ");
        $stmt->execute([$employee_id, $start_date, $end_date]);
        $report = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $db->prepare("
            SELECT type, amount, date, notes
            FROM salary_transactions
            WHERE employee_id = ? AND date BETWEEN ? AND ?
            ORDER BY date DESC
        ");
        $stmt->execute([$employee_id, $start_date, $end_date]);
        $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $bonuses = array_filter($transactions, fn($t) => $t['type'] == 'bonus');
        $deductions = array_filter($transactions, fn($t) => $t['type'] == 'deduction');

        $total_days = count(array_filter($report, fn($row) => !in_array(($row['attendance_type'] ?? 'present'), ['absent', 'leave'], true)));
        $date1 = new DateTime($start_date);
        $date2 = new DateTime($end_date);
        $interval = $date1->diff($date2);
        $total_possible_days = $interval->days + 1;
        $absent_days = $total_possible_days - $total_days;

        $daily_salary = $report[0]['daily_salary'] ?? 100;
        $overtime_hourly_rate = $report[0]['overtime_hourly_rate'] ?? 10;
        $working_hours = $report[0]['working_hours'] ?? 8;
        $transport_amount = $report[0]['transport_amount'] ?? 0;
        $basic_salary = $total_days * $daily_salary;
        $total_overtime_hours = array_sum(array_column($report, 'overtime_hours'));
        $overtime_salary = $total_overtime_hours * $overtime_hourly_rate;
        $total_bonuses = array_sum(array_column($bonuses, 'amount'));
        $total_deductions = array_sum(array_column($deductions, 'amount'));
        $total_late_hours = array_sum(array_column($report, 'late_hours'));
        $total_deducted_hours = array_sum(array_column($report, 'deducted_hours'));
        $total_transport = array_sum(array_column($report, 'transport_amount'));
        $hourly_rate = $daily_salary / $working_hours;
        $late_deduction = $total_late_hours * $hourly_rate;
        $deduction_request_deduction = $total_deducted_hours * $hourly_rate;
        $net_salary = $basic_salary + $overtime_salary + $total_bonuses + $total_transport - $total_deductions - $late_deduction - $deduction_request_deduction;

        $night = $overtime_salary;
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في reports_print.php: " . $e->getMessage() . " | Employee ID: $employee_id | Start Date: $start_date | End Date: $end_date\n", FILE_APPEND);
    $error = $e->getMessage();
}
?>

<style>
/* تكبير الفاتورة ككل بنسبة 5% */
.report-print-container {
    max-width: 945px !important;
}
.report-sheet-card {
    zoom: 1.05;
    font-size: 1.04rem;
}

/* إظهار اسم العامل في الأعلى وفي المنتصف بشكل كبير وواضح */
.print-header-employee-hero {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    margin: 8px auto 10px auto;
    padding: 6px 26px;
    background: #f8fafc;
    border: 2px solid #0284c7;
    border-radius: 9px;
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.05);
    text-align: center;
}
.print-header-employee-hero .emp-hero-label {
    font-size: 1.15rem;
    font-weight: 700;
    color: #475569;
}
.print-header-employee-hero .emp-hero-name {
    font-size: 1.65rem;
    font-weight: 900;
    color: #0f172a;
    letter-spacing: -0.3px;
}

/* تكبير جدول تفصيل المستحقات والإجماليات */
.summary-calc-section .summary-calc-title {
    font-size: 1.25rem;
    font-weight: 800;
    margin: 0 0 10px 0;
    color: #0f172a;
}
.summary-calc-table {
    font-size: 1.08rem !important;
    border: 1.5px solid #cbd5e1;
    margin-bottom: 12px !important;
}
.summary-calc-table td {
    padding: 12px 18px !important;
    font-size: 1.06rem !important;
    line-height: 1.5;
}
.summary-calc-table td.font-mono {
    font-size: 1.15rem !important;
}
.summary-calc-section .net-salary {
    padding: 14px 22px !important;
    font-size: 1.15rem !important;
}
.summary-calc-section .net-salary .amount {
    font-size: 1.6rem !important;
    font-weight: 900;
}

@media print {
    .report-sheet-card {
        zoom: 1.05;
    }
    .print-header-employee-hero {
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 10px !important;
        margin: 5px auto 8px auto !important;
        padding: 4px 18px !important;
        background: #f8fafc !important;
        border: 2px solid #000000 !important;
        border-radius: 6px !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .print-header-employee-hero .emp-hero-label {
        font-size: 11pt !important;
        font-weight: 700 !important;
        color: #334155 !important;
    }
    .print-header-employee-hero .emp-hero-name {
        font-size: 16pt !important;
        font-weight: 900 !important;
        color: #000000 !important;
    }
    .summary-calc-section .summary-calc-title {
        font-size: 12pt !important;
        font-weight: 800 !important;
        margin-bottom: 6px !important;
    }
    body[data-print-orientation="portrait"] .summary-calc-table,
    .summary-calc-table {
        font-size: 10.5pt !important;
        border: 1.5px solid #000000 !important;
    }
    body[data-print-orientation="portrait"] .summary-calc-table td,
    .summary-calc-table td {
        padding: 7px 12px !important;
        font-size: 10.5pt !important;
        border: 1px solid #475569 !important;
    }
    .summary-calc-table td.font-mono {
        font-size: 11pt !important;
        font-weight: 800 !important;
    }
    .summary-calc-section .net-salary {
        padding: 9px 14px !important;
        font-size: 11pt !important;
        border: 2px solid #000000 !important;
    }
    .summary-calc-section .net-salary .amount {
        font-size: 14pt !important;
        font-weight: 900 !important;
    }
}
</style>

<main class="settings-container print-portrait report-print-container" style="max-width: 945px; margin: 0 auto; padding: 22px 16px;">
<?php if (isset($error)): ?>
    <div class="alert alert-danger no-print"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?></div>
<?php elseif ($report): ?>
    <div class="no-print" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; gap: 10px; flex-wrap: wrap;">
        <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-print"></i> طباعة التقرير</button>
        <a href="reports_index.php" class="btn btn-secondary"><i class="fas fa-arrow-right"></i> رجوع للتقارير</a>
    </div>

    <div class="card p-3 report-sheet-card" style="background:#fff; border:1px solid #cbd5e1;">
        <?php
        $empName = $report[0]['name'] . ($report[0]['is_deleted'] ? ' [محذوف]' : '');
        $metaItems = [
            '<i class="fas fa-calendar-alt"></i> الفترة من: <strong>' . htmlspecialchars($start_date) . '</strong> إلى: <strong>' . htmlspecialchars($end_date) . '</strong>',
            '<i class="fas fa-calendar-check"></i> أيام العمل: <strong>' . format_number($total_days) . ' يوم</strong>'
        ];
        renderPrintDocumentHeader("تقرير مستحقات العامل (كشف القبض)", $metaItems, "", [
            'icon' => '',
            'employee_name' => $empName
        ]);
        ?>

        <h3 style="margin: 12px 0 6px;"><i class="fas fa-clipboard-list text-primary"></i> سجل الحضور وساعات العمل</h3>
        <table class="data-table">
            <thead>
                <tr>
                    <th>التاريخ</th>
                    <th>الحالة</th>
                    <th>حضور</th>
                    <th>انصراف</th>
                    <th class="font-mono">أوفرتايم (س)</th>
                    <th class="font-mono">تأخير (س)</th>
                    <th class="font-mono">استئذان (س)</th>
                    <th class="font-mono">مواصلات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($report as $record): ?>
                <tr>
                    <?php $attendance_type = $record['attendance_type'] ?? 'present'; ?>
                    <td><?php echo htmlspecialchars($record['date']); ?></td>
                    <?php if ($attendance_type === 'leave' || $attendance_type === 'absent'): ?>
                        <td colspan="7" style="text-align:center; font-weight:bold; color: #475569;">
                            <?php echo $attendance_type === 'leave' ? 'إجازة' : 'غياب'; ?>
                        </td>
                    <?php else: ?>
                        <td>حضور</td>
                        <td><?php echo !empty($record['check_in']) ? date('h:i A', strtotime($record['check_in'])) : '-'; ?></td>
                        <td><?php echo !empty($record['check_out']) ? date('h:i A', strtotime($record['check_out'])) : '-'; ?></td>
                        <td class="font-mono"><?php echo format_number($record['overtime_hours']); ?></td>
                        <td class="font-mono"><?php echo format_number($record['late_hours']); ?></td>
                        <td class="font-mono"><?php echo format_number($record['deducted_hours']); ?></td>
                        <td class="font-mono"><?php echo format_number($record['transport_amount']); ?></td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php if (!empty($bonuses)): ?>
        <h3 style="margin: 14px 0 6px;"><i class="fas fa-plus-circle text-success"></i> سجل المكافآت والبونص</h3>
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 140px;">التاريخ</th>
                    <th style="width: 130px;" class="font-mono">المبلغ (ج.م)</th>
                    <th>الملاحظات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($bonuses as $bonus): ?>
                <tr>
                    <td><?php echo htmlspecialchars($bonus['date']); ?></td>
                    <td class="font-mono" style="font-weight:700; color:#16a34a;"><?php echo format_number($bonus['amount']); ?></td>
                    <td><?php echo htmlspecialchars($bonus['notes'] ?: '-'); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <?php if (!empty($deductions)): ?>
        <h3 style="margin: 14px 0 6px;"><i class="fas fa-minus-circle text-danger"></i> سجل الخصومات</h3>
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 140px;">التاريخ</th>
                    <th style="width: 130px;" class="font-mono">المبلغ (ج.م)</th>
                    <th>الملاحظات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($deductions as $deduction): ?>
                <tr>
                    <td><?php echo htmlspecialchars($deduction['date']); ?></td>
                    <td class="font-mono" style="font-weight:700; color:#dc2626;"><?php echo format_number($deduction['amount']); ?></td>
                    <td><?php echo htmlspecialchars($deduction['notes'] ?: '-'); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <div class="print-section summary-calc-section" style="margin-top: 16px; break-inside: avoid;">
            <h3 class="summary-calc-title"><i class="fas fa-calculator text-primary"></i> تفصيل المستحقات والإجماليات</h3>
            <table class="data-table summary-calc-table">
                <tbody>
                    <tr>
                        <td style="width:65%;">إجمالي الراتب الأساسي (<?php echo format_number($total_days); ?> يوم × <?php echo format_number($daily_salary); ?> ج.م):</td>
                        <td class="font-mono" style="font-weight:700;"><?php echo format_number($basic_salary); ?> ج.م</td>
                    </tr>
                    <?php if ($total_overtime_hours > 0): ?>
                    <tr>
                        <td>قيمة الأوفرتايم (<?php echo format_number($total_overtime_hours); ?> ساعة × <?php echo format_number($overtime_hourly_rate); ?> ج.م):</td>
                        <td class="font-mono" style="color:#16a34a; font-weight:700;">+ <?php echo format_number($overtime_salary); ?> ج.م</td>
                    </tr>
                    <?php endif; ?>
                    <?php if ($total_bonuses > 0): ?>
                    <tr>
                        <td>إجمالي المكافآت والبونص:</td>
                        <td class="font-mono" style="color:#16a34a; font-weight:700;">+ <?php echo format_number($total_bonuses); ?> ج.م</td>
                    </tr>
                    <?php endif; ?>
                    <?php if ($total_transport > 0): ?>
                    <tr>
                        <td>إجمالي بدل المواصلات:</td>
                        <td class="font-mono" style="color:#16a34a; font-weight:700;">+ <?php echo format_number($total_transport); ?> ج.م</td>
                    </tr>
                    <?php endif; ?>
                    <?php if ($late_deduction > 0): ?>
                    <tr>
                        <td>خصم ساعات التأخير أو الانصراف المبكر (<?php echo format_number($total_late_hours); ?> ساعة):</td>
                        <td class="font-mono" style="color:#dc2626; font-weight:700;">- <?php echo format_number($late_deduction); ?> ج.م</td>
                    </tr>
                    <?php endif; ?>
                    <?php if ($deduction_request_deduction > 0): ?>
                    <tr>
                        <td>خصم ساعات الاستئذان المعتمدة (<?php echo format_number($total_deducted_hours); ?> ساعة):</td>
                        <td class="font-mono" style="color:#dc2626; font-weight:700;">- <?php echo format_number($deduction_request_deduction); ?> ج.م</td>
                    </tr>
                    <?php endif; ?>
                    <?php if ($total_deductions > 0): ?>
                    <tr>
                        <td>إجمالي الخصومات الإدارية:</td>
                        <td class="font-mono" style="color:#dc2626; font-weight:700;">- <?php echo format_number($total_deductions); ?> ج.م</td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <div class="net-salary" role="status" aria-label="إجمالي الراتب الصافي النهائي">
                <span><i class="fas fa-wallet" aria-hidden="true"></i> إجمالي الراتب الصافي النهائي المستحق للصرف:</span>
                <div>
                    <span class="amount font-mono" style="font-size: 1.3rem;"><?php echo htmlspecialchars(format_number($net_salary)); ?></span>
                    <span style="margin-right: 4px;">جنيه مصري</span>
                </div>
            </div>
        </div>

        <div style="margin-top: 24px; display: flex; justify-content: space-between; font-size: 8.5pt; color: #475569; border-top: 1px dashed #94a3b8; padding-top: 10px; break-inside: avoid;">
            <div>توقيع الموظف / المستلم: ___________________</div>
            <div>توقيع الحسابات / الإدارة: ___________________</div>
        </div>
    </div>
<?php else: ?>
    <div class="alert alert-info"><i class="fas fa-info-circle"></i> لا توجد بيانات متاحة لهذا العامل في الفترة المحددة.</div>
<?php endif; ?>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
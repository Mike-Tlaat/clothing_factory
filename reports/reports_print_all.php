<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
    $start_date = $_POST['start_date'] ?? date('Y-m-01');
    $end_date = $_POST['end_date'] ?? date('Y-m-d');
    $employee_ids = $_POST['employee_ids'] ?? [];
    $print_orientation = in_array($_POST['print_orientation'] ?? '', ['portrait', 'landscape']) ? $_POST['print_orientation'] : 'portrait';
    $factory_name = getFactoryName();
    $factory_logo = getFactoryLogo();
    $factory_logo_url = getFactoryLogoUrl();

    $employees = $db->query("SELECT e.id, e.name, COALESCE(e.gender, 'male') AS gender
                             FROM employees e
                             WHERE e.is_deleted = 0 AND COALESCE(e.salary_type, 'regular') = 'regular'")->fetchAll(PDO::FETCH_ASSOC);
    $maleEmployees = array_values(array_filter($employees, fn($e) => ($e['gender'] ?? 'male') === 'male'));
    $femaleEmployees = array_values(array_filter($employees, fn($e) => ($e['gender'] ?? 'male') === 'female'));
    $daysOfWeekAr = [
        'Sunday' => 'الأحد',
        'Monday' => 'الإثنين',
        'Tuesday' => 'الثلاثاء',
        'Wednesday' => 'الأربعاء',
        'Thursday' => 'الخميس',
        'Friday' => 'الجمعة',
        'Saturday' => 'السبت'
    ];
    $reports = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($employee_ids) && $start_date && $end_date) {
        foreach ($employee_ids as $employee_id) {
            $stmt = $db->prepare("
                SELECT
                    e.name,
                    e.gender,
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

            if ($total_days > 0) {
                $reports[$employee_id] = [
                    'report' => $report,
                    'bonuses' => $bonuses,
                    'deductions' => $deductions,
                    'total_days' => $total_days,
                    'daily_salary' => $daily_salary,
                    'overtime_hourly_rate' => $overtime_hourly_rate,
                    'working_hours' => $working_hours,
                    'basic_salary' => $basic_salary,
                    'total_overtime_hours' => $total_overtime_hours,
                    'overtime_salary' => $overtime_salary,
                    'total_bonuses' => $total_bonuses,
                    'total_deductions' => $total_deductions,
                    'total_late_hours' => $total_late_hours,
                    'late_deduction' => $late_deduction,
                    'total_deducted_hours' => $total_deducted_hours,
                    'deduction_request_deduction' => $deduction_request_deduction,
                    'total_transport' => $total_transport,
                    'net_salary' => $net_salary,
                ];
            }
        }
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في reports_print_all.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}
?>

<style>
/* ضبط الحاوية والعرض */
.report-print-container {
    max-width: 1040px !important;
    width: 100% !important;
    margin: 0 auto !important;
    box-sizing: border-box !important;
}
.report-sheet-card {
    font-size: 0.92rem;
}

/* ==========================================================================
   تصميم شاشة اختيار وتحديد العمال (قبل الطباعة)
   ========================================================================== */
.selection-screen {
    display: flex;
    flex-direction: column;
    gap: 18px;
    margin-bottom: 25px;
}
.selection-header-card {
    background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);
    color: #ffffff;
    border-radius: 12px;
    padding: 20px 24px;
    box-shadow: 0 4px 12px rgba(2, 132, 199, 0.18);
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 14px;
}
.selection-header-card h1 {
    font-size: 1.35rem;
    font-weight: 800;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 10px;
    color: #ffffff !important;
}
.selection-header-card p {
    margin: 4px 0 0 0;
    font-size: 0.9rem;
    color: #e0f2fe;
}
.selection-header-stats {
    background: rgba(255, 255, 255, 0.2);
    backdrop-filter: blur(6px);
    border: 1px solid rgba(255, 255, 255, 0.35);
    padding: 7px 16px;
    border-radius: 25px;
    font-weight: 700;
    font-size: 0.92rem;
    display: flex;
    align-items: center;
    gap: 8px;
}

/* كروت الشاشة */
.selection-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 20px 22px;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.03);
}
.selection-card-title {
    font-size: 1.05rem;
    font-weight: 800;
    color: #0f172a;
    margin: 0 0 16px 0;
    display: flex;
    align-items: center;
    gap: 10px;
}

/* شبكة التواريخ */
.selection-dates-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}
@media (max-width: 640px) {
    .selection-dates-grid {
        grid-template-columns: 1fr;
    }
}
.selection-field-group {
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.selection-field-group label {
    font-size: 0.92rem;
    font-weight: 700;
    color: #334155;
    display: flex;
    align-items: center;
    gap: 8px;
}
.selection-field-group input[type="date"] {
    width: 100%;
    padding: 9px 12px;
    border: 1.5px solid #cbd5e1;
    border-radius: 8px;
    font-size: 0.96rem;
    color: #0f172a;
    background: #f8fafc;
    transition: all 0.2s ease;
}
.selection-field-group input[type="date"]:focus {
    border-color: #0284c7;
    background: #ffffff;
    outline: none;
    box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.15);
}

/* شريط الأدوات والبحث السريع */
.selection-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 18px;
    padding-bottom: 14px;
    border-bottom: 1.5px solid #f1f5f9;
}
.selection-search-wrap {
    position: relative;
    flex: 1;
    min-width: 230px;
    max-width: 360px;
}
.selection-search-wrap i {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    pointer-events: none;
    font-size: 0.92rem;
}
.selection-search-input {
    width: 100%;
    padding: 8px 34px 8px 12px;
    border: 1.5px solid #cbd5e1;
    border-radius: 8px;
    font-size: 0.9rem;
    background: #f8fafc;
    transition: all 0.2s ease;
}
.selection-search-input:focus {
    border-color: #0284c7;
    background: #ffffff;
    outline: none;
    box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.15);
}
.selection-action-btns {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.btn-select-pill {
    padding: 7px 13px;
    border-radius: 7px;
    font-size: 0.86rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #334155;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.btn-select-pill:hover {
    background: #f1f5f9;
    border-color: #94a3b8;
    color: #0f172a;
}
.btn-select-pill.active-all {
    background: #eff6ff;
    border-color: #93c5fd;
    color: #1d4ed8;
}
.btn-select-pill.active-male {
    background: #f0fdf4;
    border-color: #86efac;
    color: #15803d;
}
.btn-select-pill.active-female {
    background: #fdf2f8;
    border-color: #f9a8d4;
    color: #be185d;
}
.selection-counter-badge {
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    color: #166534;
    padding: 5px 14px;
    border-radius: 20px;
    font-size: 0.86rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

/* مجموعات العمال (ذكور وإناث) */
.gender-group-section {
    margin-bottom: 20px;
}
.gender-group-section:last-child {
    margin-bottom: 0;
}
.gender-group-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 7px 12px;
    background: #f8fafc;
    border-radius: 8px;
    margin-bottom: 10px;
    border-right: 4px solid #94a3b8;
}
.gender-group-section.male-group .gender-group-header {
    border-right-color: #0284c7;
    background: #f0f9ff;
}
.gender-group-section.female-group .gender-group-header {
    border-right-color: #ec4899;
    background: #fdf2f8;
}
.gender-title-wrap {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.95rem;
    font-weight: 800;
    color: #0f172a;
}
.gender-badge {
    font-size: 0.76rem;
    font-weight: 700;
    padding: 2px 7px;
    border-radius: 10px;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    color: #475569;
}
.btn-group-toggle {
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    padding: 3px 9px;
    font-size: 0.78rem;
    font-weight: 700;
    color: #475569;
    cursor: pointer;
    transition: all 0.15s ease;
}
.btn-group-toggle:hover {
    border-color: #0284c7;
    color: #0284c7;
    background: #f0f9ff;
}

/* شبكة كروت العمال */
.emp-chips-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(175px, 1fr));
    gap: 8px;
}
.emp-chip {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 7px 11px;
    background: #ffffff;
    border: 1.5px solid #e2e8f0;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.15s ease-in-out;
    user-select: none;
    font-size: 0.9rem;
    font-weight: 600;
    color: #1e293b;
}
.emp-chip:hover {
    border-color: #0284c7;
    background: #f0f9ff;
    transform: translateY(-1px);
    box-shadow: 0 2px 4px rgba(2, 132, 199, 0.08);
}
.emp-chip.selected {
    border-color: #0284c7;
    background: #e0f2fe;
    color: #0369a1;
    font-weight: 700;
    box-shadow: 0 0 0 1px #0284c7;
}
.emp-chip input[type="checkbox"] {
    width: 16px;
    height: 16px;
    cursor: pointer;
    accent-color: #0284c7;
    margin: 0;
    flex-shrink: 0;
}
.emp-chip .emp-name {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* الشريط السفلي وزر الإرسال */
.selection-footer-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 14px;
    padding: 16px 20px;
    background: #f8fafc;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    margin-top: 18px;
}
.selection-summary-text {
    font-size: 0.92rem;
    font-weight: 700;
    color: #334155;
    display: flex;
    align-items: center;
    gap: 8px;
}
.selection-submit-btn {
    padding: 11px 28px;
    font-size: 1rem;
    font-weight: 800;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    gap: 10px;
    background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);
    color: #ffffff !important;
    border: none;
    cursor: pointer;
    box-shadow: 0 4px 12px rgba(2, 132, 199, 0.25);
    transition: all 0.2s ease;
}
.selection-submit-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(2, 132, 199, 0.35);
    background: linear-gradient(135deg, #0369a1 0%, #075985 100%);
}
.selection-submit-btn .count-badge {
    background: rgba(255, 255, 255, 0.25);
    padding: 2px 7px;
    border-radius: 10px;
    font-size: 0.82rem;
    font-weight: 800;
}

/* ==========================================================================
   تصميم فاتورة كشف القبض (مكبر بنسبة 8%)
   ========================================================================== */
.landscape-report-sheet {
    background: #ffffff;
    border: 2px solid #0f3b6c;
    border-radius: 8px;
    padding: 16px 20px;
    margin-bottom: 24px;
    color: #0f172a;
    font-size: 0.95rem;
    box-shadow: 0 4px 16px rgba(15, 59, 108, 0.08);
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
    overflow: hidden;
}

/* الترويسة الرئيسية */
.landscape-top-header {
    text-align: center;
    margin-bottom: 9px;
}
.landscape-header-inner {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 16px;
    margin-bottom: 6px;
}
.landscape-header-brand {
    flex-shrink: 0;
}
.landscape-brand-logo {
    display: block;
    max-height: 56px;
    max-width: 140px;
    width: auto;
    height: auto;
    object-fit: contain;
    margin: 0 auto;
}
.landscape-header-titles {
    text-align: center;
}
.landscape-factory-title {
    font-size: 1.95rem;
    font-weight: 900;
    color: #0f3b6c;
    margin: 0;
    line-height: 1.2;
}
.landscape-report-title {
    font-size: 1.35rem;
    font-weight: 800;
    color: #0f3b6c;
    margin: 2px 0 6px 0;
}
.landscape-hero-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 5px 32px;
    border: 1.5px solid #0f3b6c;
    border-radius: 8px;
    background: #f8fafc;
    margin: 0 auto;
}
.landscape-hero-badge .hero-label {
    font-size: 1.14rem;
    font-weight: 700;
    color: #475569;
}
.landscape-hero-badge .hero-name {
    font-size: 1.57rem;
    font-weight: 900;
    color: #0f3b6c;
}

/* شريط البيانات والتواريخ */
.landscape-meta-strip {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
    border: 1.5px solid #0f3b6c;
    border-radius: 6px;
    padding: 6px 16px;
    margin-bottom: 10px;
    background: #ffffff;
    font-size: 0.95rem;
    font-weight: 700;
    color: #0f172a;
    width: 100%;
    box-sizing: border-box;
}
.landscape-meta-strip .meta-item {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.landscape-meta-strip .meta-sep {
    color: #94a3b8;
    font-weight: 400;
}

/* شريط عناوين الجداول (خلفية فاتحة أنيقة مع نص داكن واضح جداً يمنع الاختفاء في الطباعة) */
.landscape-bar-title {
    background: #eef5ff;
    color: #0f3b6c;
    border: 1.5px solid #0f3b6c;
    border-bottom: none;
    font-size: 1rem;
    font-weight: 800;
    padding: 5px 12px;
    border-radius: 4px 4px 0 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-top: 6px;
    width: 100%;
    box-sizing: border-box;
}
.landscape-bar-title span,
.landscape-bar-title i,
.landscape-bar-title * {
    color: #0f3b6c;
}
.landscape-bar-title.green-bar {
    background: #f0fdf4;
    border-color: #166534;
}
.landscape-bar-title.green-bar span,
.landscape-bar-title.green-bar i,
.landscape-bar-title.green-bar * {
    color: #166534;
}
.landscape-bar-title.red-bar {
    background: #fef2f2;
    border-color: #991b1b;
}
.landscape-bar-title.red-bar span,
.landscape-bar-title.red-bar i,
.landscape-bar-title.red-bar * {
    color: #991b1b;
}
.header-bullet {
    display: inline-block;
    width: 9px;
    height: 9px;
    margin-left: 6px;
    border-radius: 2px;
}
.header-bullet.green { background: #16a34a; }
.header-bullet.red { background: #dc2626; }

/* الجداول في التصميم العرضي */
.landscape-table {
    width: 100%;
    table-layout: fixed;
    border-collapse: collapse;
    border: 1.5px solid #0f3b6c;
    margin-bottom: 8px;
    font-size: 0.88rem;
    text-align: center;
    box-sizing: border-box;
}
.landscape-table th {
    background: #f8fafc;
    color: #0f3b6c;
    font-weight: 800;
    padding: 5px 3px;
    border: 1px solid #94a3b8;
    line-height: 1.25;
    overflow: hidden;
    text-overflow: ellipsis;
    box-sizing: border-box;
}
.landscape-table td {
    padding: 3.5px 3px;
    border: 1px solid #cbd5e1;
    color: #0f172a;
    line-height: 1.25;
    overflow: hidden;
    text-overflow: ellipsis;
    box-sizing: border-box;
}
.landscape-table tbody tr:nth-child(even) {
    background: #f8fafc;
}
.date-day-badge {
    display: inline-block;
    padding: 1px 6px;
    font-size: 0.8rem;
    font-weight: 700;
    color: #0f3b6c;
    background: #eef5ff;
    border: 1px solid #c7ddfc;
    border-radius: 4px;
    margin-top: 2px;
    line-height: 1.2;
}

/* قسم الجداول الجانبية (المكافآت والخصومات) */
.landscape-twin-tables {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    margin-bottom: 8px;
    width: 100%;
    box-sizing: border-box;
}
.landscape-twin-tables > div {
    min-width: 0;
    overflow: hidden;
    box-sizing: border-box;
}
.landscape-twin-tables table.landscape-table {
    width: 100%;
    table-layout: fixed;
    box-sizing: border-box;
}

/* جدول الإجماليات الأفقي */
.landscape-summary-table {
    width: 100%;
    table-layout: fixed;
    border-collapse: collapse;
    border: 1.5px solid #0f3b6c;
    margin-bottom: 8px;
    text-align: center;
    box-sizing: border-box;
}
.landscape-summary-table th {
    background: #f1f5f9;
    color: #0f3b6c;
    font-size: 0.92rem;
    font-weight: 800;
    padding: 5px 4px;
    border: 1px solid #94a3b8;
    overflow: hidden;
    box-sizing: border-box;
}
.landscape-summary-table td {
    padding: 6px 4px;
    font-size: 1.12rem;
    font-weight: 800;
    border: 1px solid #94a3b8;
    background: #ffffff;
    overflow: hidden;
    box-sizing: border-box;
}

/* بنر صافي المستحق النهائي */
.landscape-net-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 8px 22px;
    background: #f0f7ff;
    border: 2px solid #0f3b6c;
    border-radius: 6px;
    margin-bottom: 8px;
    width: 100%;
}
.landscape-net-banner .net-title {
    font-size: 1.25rem;
    font-weight: 800;
    color: #0f3b6c;
}
.landscape-net-banner .net-amount-wrap {
    display: inline-flex;
    align-items: baseline;
    gap: 8px;
}
.landscape-net-banner .net-amount {
    font-size: 1.84rem;
    font-weight: 900;
    color: #0f3b6c;
}
.landscape-net-banner .net-currency {
    font-size: 1.14rem;
    font-weight: 700;
    color: #334155;
}

/* التوقيعات */
.landscape-signatures-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 8px 14px 0 14px;
    font-size: 0.95rem;
    color: #334155;
    font-weight: 600;
}

/* منع طباعة أي صفحات فارغة أو موازنة دوبلكس نهائياً */
.print-duplex-blank-page,
.sara-print-duplex-notice {
    display: none !important;
    height: 0 !important;
    min-height: 0 !important;
    max-height: 0 !important;
    margin: 0 !important;
    padding: 0 !important;
    border: none !important;
    visibility: hidden !important;
    overflow: hidden !important;
    page-break-before: auto !important;
    page-break-after: auto !important;
    break-before: auto !important;
    break-after: auto !important;
}

/* ضبط الحاوية وعرض الشاشة (دائماً معروض بورتريه فخم ومتناسق) */
.report-print-container {
    max-width: 960px !important;
    margin: 0 auto !important;
    padding: 18px 16px;
}

/* شريط أدوات الطباعة المباشرة */
.print-toolbar-wrap {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 22px;
    padding: 12px 20px;
    background: #ffffff;
    border: 1.5px solid #cbd5e1;
    border-radius: 10px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
}
.print-toolbar-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    align-items: center;
}
/* إخفاء إشعار الدوبلكس لضمان عدم ظهوره نهائياً */
.sara-print-duplex-notice {
    display: none !important;
}

/* تنسيق وضبط عرض الورقة البورتريه على الشاشة */
.landscape-report-sheet {
    background: #ffffff;
    border: 1.5px solid #0f3b6c;
    border-radius: 8px;
    padding: 20px 24px;
    margin-bottom: 28px;
    color: #0f172a;
    font-size: 1rem;
    box-shadow: 0 4px 16px rgba(15, 59, 108, 0.08);
}
.print-portrait .landscape-top-header {
    margin-bottom: 8px;
}
.print-portrait .landscape-factory-title {
    font-size: 1.95rem;
    font-weight: 900;
    color: #0f3b6c;
}
.print-portrait .landscape-report-title {
    font-size: 1.35rem;
    font-weight: 800;
    color: #0f3b6c;
    margin: 2px 0 6px 0;
}
.print-portrait .landscape-hero-badge {
    padding: 5px 32px;
    border: 1.5px solid #0f3b6c;
    border-radius: 8px;
    background: #f8fafc;
}
.print-portrait .landscape-hero-badge .hero-label {
    font-size: 1.14rem;
    font-weight: 700;
    color: #475569;
}
.print-portrait .landscape-hero-badge .hero-name {
    font-size: 1.57rem;
    font-weight: 900;
    color: #0f3b6c;
}
.print-portrait .landscape-meta-strip {
    padding: 6px 18px;
    font-size: 1rem;
    font-weight: 700;
    margin-bottom: 10px;
    border: 1.5px solid #0f3b6c;
    border-radius: 6px;
}
.print-portrait .landscape-table th {
    font-size: 0.92rem;
    padding: 5px 6px;
    font-weight: 800;
}
.print-portrait .landscape-table td {
    font-size: 0.94rem;
    padding: 4px 6px;
}
.print-portrait .landscape-twin-tables {
    gap: 12px;
    margin-bottom: 8px;
}
.print-portrait .landscape-summary-table th {
    font-size: 0.95rem;
    padding: 6px 8px;
    font-weight: 800;
}
.print-portrait .landscape-summary-table td {
    font-size: 1.14rem;
    font-weight: 800;
    padding: 7px 9px;
}
.print-portrait .landscape-net-banner {
    padding: 10px 24px;
    margin-bottom: 8px;
    border: 2px solid #0f3b6c;
    border-radius: 6px;
}
.print-portrait .landscape-net-banner .net-title {
    font-size: 1.25rem;
    font-weight: 800;
    color: #0f3b6c;
}
.print-portrait .landscape-net-banner .net-amount {
    font-size: 1.84rem;
    font-weight: 900;
    color: #0f3b6c;
}
.print-portrait .landscape-signatures-row {
    font-size: 0.95rem;
    font-weight: 700;
    padding: 6px 8px 0 8px;
}

/* ==========================================================================
   قواعد الطباعة A4 المتقنة (Landscape & Portrait) - مكبرة بنسبة 8%
   ========================================================================== */
@media print {
    @page {
        margin: 4mm 6mm !important;
    }
    html, body {
        background: #ffffff !important;
        font-size: 9.2pt !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
    }
    .report-print-container {
        max-width: 100% !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
    }
    body[data-print-group="male"] .report-group:not([data-group="male"]),
    body[data-print-group="female"] .report-group:not([data-group="female"]) {
        display: none !important;
    }

    .landscape-report-sheet,
    .employee-report {
        zoom: 1 !important;
        transform: none !important;
        page-break-before: auto !important;
        break-before: auto !important;
        page-break-after: page !important;
        break-after: page !important;
        page-break-inside: avoid !important;
        break-inside: avoid !important;
        margin: 0 !important;
        padding: 3.5mm 5mm !important;
        border: 1.5px solid #0f3b6c !important;
        border-radius: 4px !important;
        box-shadow: none !important;
        box-sizing: border-box !important;
        width: 100% !important;
        background: #ffffff !important;
    }
    .report-group:last-child .employee-report:last-child,
    .employee-report:last-of-type {
        page-break-after: auto !important;
        break-after: auto !important;
    }

    .landscape-header-inner {
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 12px !important;
        margin-bottom: 2px !important;
    }
    .landscape-header-brand {
        flex-shrink: 0 !important;
    }
    .landscape-brand-logo {
        display: block !important;
        max-height: 48px !important;
        max-width: 120px !important;
        width: auto !important;
        height: auto !important;
        object-fit: contain !important;
        margin: 0 auto !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .landscape-header-titles {
        text-align: center !important;
    }
    .landscape-factory-title {
        font-size: 17.3pt !important;
        line-height: 1.1 !important;
        color: #0f3b6c !important;
    }
    .landscape-report-title {
        font-size: 12.4pt !important;
        margin: 1px 0 3px 0 !important;
        color: #0f3b6c !important;
    }
    .landscape-hero-badge {
        padding: 2.5px 24px !important;
        border: 1.5px solid #0f3b6c !important;
        background: #f8fafc !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .landscape-hero-badge .hero-label {
        font-size: 10.3pt !important;
        color: #334155 !important;
    }
    .landscape-hero-badge .hero-name {
        font-size: 14pt !important;
        color: #0f3b6c !important;
    }

    .landscape-meta-strip {
        padding: 3.5px 12px !important;
        margin-bottom: 4px !important;
        font-size: 8.65pt !important;
        border: 1.2px solid #0f3b6c !important;
    }

    .landscape-bar-title {
        background: #f1f5f9 !important;
        color: #0f3b6c !important;
        border: 1.5px solid #0f3b6c !important;
        border-bottom: none !important;
        font-size: 9.5pt !important;
        font-weight: 900 !important;
        padding: 3.5px 10px !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .landscape-bar-title span,
    .landscape-bar-title i,
    .landscape-bar-title * {
        color: #0f3b6c !important;
    }
    .landscape-bar-title.green-bar {
        background: #f0fdf4 !important;
        border-color: #166534 !important;
    }
    .landscape-bar-title.green-bar span,
    .landscape-bar-title.green-bar i,
    .landscape-bar-title.green-bar * {
        color: #166534 !important;
    }
    .landscape-bar-title.red-bar {
        background: #fef2f2 !important;
        border-color: #991b1b !important;
    }
    .landscape-bar-title.red-bar span,
    .landscape-bar-title.red-bar i,
    .landscape-bar-title.red-bar * {
        color: #991b1b !important;
    }

    .landscape-table {
        width: 100% !important;
        table-layout: fixed !important;
        box-sizing: border-box !important;
        margin-bottom: 4px !important;
        font-size: 8.45pt !important;
        border: 1.2px solid #0f3b6c !important;
    }
    .landscape-table th {
        padding: 2.5px 3.5px !important;
        font-size: 8.2pt !important;
        border: 1px solid #94a3b8 !important;
        background: #f1f5f9 !important;
        overflow: hidden !important;
        box-sizing: border-box !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .landscape-table td {
        padding: 2.5px 3.5px !important;
        font-size: 8.2pt !important;
        border: 1px solid #cbd5e1 !important;
        line-height: 1.2 !important;
        overflow: hidden !important;
        box-sizing: border-box !important;
    }
    .date-day-badge {
        font-size: 7.2pt !important;
        padding: 0 4px !important;
        border: 0.8px solid #cbd5e1 !important;
        background: #f1f5f9 !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    .landscape-twin-tables {
        display: grid !important;
        grid-template-columns: 1fr 1fr !important;
        gap: 9px !important;
        margin-bottom: 4px !important;
        width: 100% !important;
        box-sizing: border-box !important;
    }
    .landscape-twin-tables > div {
        min-width: 0 !important;
        overflow: hidden !important;
        box-sizing: border-box !important;
    }

    .landscape-summary-table {
        width: 100% !important;
        table-layout: fixed !important;
        box-sizing: border-box !important;
        margin-bottom: 4px !important;
        border: 1.2px solid #0f3b6c !important;
    }
    .landscape-summary-table th {
        padding: 3px 4px !important;
        font-size: 8.4pt !important;
        background: #f1f5f9 !important;
        overflow: hidden !important;
        box-sizing: border-box !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .landscape-summary-table td {
        padding: 3.5px 6px !important;
        font-size: 10pt !important;
        font-weight: 800 !important;
        overflow: hidden !important;
        box-sizing: border-box !important;
    }

    .landscape-net-banner {
        padding: 5px 16px !important;
        border: 1.5px solid #0f3b6c !important;
        margin-bottom: 4px !important;
        background: #f0f7ff !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .landscape-net-banner .net-title {
        font-size: 10.8pt !important;
    }
    .landscape-net-banner .net-amount {
        font-size: 15.2pt !important;
    }
    .landscape-net-banner .net-currency {
        font-size: 10.3pt !important;
    }

    .landscape-signatures-row {
        padding: 3.5px 7px 0 7px !important;
        font-size: 8.45pt !important;
    }

    /* مواءمة خاصة بوضع Portrait في الطباعة (مكبرة بنسبة 8%) */
    body[data-print-orientation="portrait"] {
        font-size: 8.1pt !important;
    }
    body[data-print-orientation="portrait"] .landscape-report-sheet,
    body[data-print-orientation="portrait"] .employee-report {
        padding: 3.5mm 4.5mm !important;
    }
    body[data-print-orientation="portrait"] .landscape-factory-title {
        font-size: 15.1pt !important;
    }
    body[data-print-orientation="portrait"] .landscape-report-title {
        font-size: 11.35pt !important;
    }
    body[data-print-orientation="portrait"] .landscape-hero-badge {
        padding: 2.5px 16px !important;
    }
    body[data-print-orientation="portrait"] .landscape-hero-badge .hero-name {
        font-size: 12.4pt !important;
    }
    body[data-print-orientation="portrait"] .landscape-meta-strip {
        padding: 3px 8px !important;
        font-size: 7.8pt !important;
    }
    body[data-print-orientation="portrait"] .landscape-table {
        font-size: 7.35pt !important;
    }
    body[data-print-orientation="portrait"] .landscape-table th {
        padding: 1.8px 2.5px !important;
        font-size: 7.35pt !important;
    }
    body[data-print-orientation="portrait"] .landscape-table td {
        padding: 1.8px 2.5px !important;
        font-size: 7.35pt !important;
        line-height: 1.15 !important;
    }
    body[data-print-orientation="portrait"] .date-day-badge {
        font-size: 6.8pt !important;
        padding: 0 3px !important;
    }
    body[data-print-orientation="portrait"] .landscape-twin-tables {
        gap: 7px !important;
    }
    body[data-print-orientation="portrait"] .landscape-summary-table th {
        font-size: 7.6pt !important;
        padding: 2px 3px !important;
    }
    body[data-print-orientation="portrait"] .landscape-summary-table td {
        font-size: 8.65pt !important;
        padding: 2.5px 4px !important;
    }
    body[data-print-orientation="portrait"] .landscape-net-banner {
        padding: 3.5px 12px !important;
    }
    body[data-print-orientation="portrait"] .landscape-net-banner .net-title {
        font-size: 9.2pt !important;
    }
    body[data-print-orientation="portrait"] .landscape-net-banner .net-amount {
        font-size: 13pt !important;
    }
    body[data-print-orientation="portrait"] .landscape-signatures-row {
        font-size: 7.6pt !important;
    }
}
</style>

<main class="settings-container print-portrait report-print-container" id="reportPrintContainer" style="max-width: 1040px; margin: 0 auto; padding: 16px; box-sizing: border-box;">
<?php if (isset($error)): ?>
        <p class="error"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?></p>
    <?php elseif (empty($employee_ids)): ?>
        <div class="selection-screen">
            <!-- كارت الترويسة -->
            <div class="selection-header-card">
                <div>
                    <h1><i class="fas fa-file-invoice-dollar"></i> طباعة كشوفات قبض العمال</h1>
                    <p>حدد الفترة الزمنية المطلوبة واختر العمال لطباعة كشوفات الرواتب المجمعة</p>
                </div>
                <div class="selection-header-stats">
                    <i class="fas fa-users"></i> إجمالي العمال المتاحين: <strong><?php echo count($employees); ?></strong>
                </div>
            </div>

            <form method="POST" id="workerSelectionForm">
                <input type="hidden" name="print_orientation" value="portrait">
                <!-- كارت تحديد الفترة -->
                <div class="selection-card">
                    <h3 class="selection-card-title"><i class="fas fa-calendar-alt text-primary"></i> الفترة الزمنية للتقرير</h3>
                    <div class="selection-dates-grid">
                        <div class="selection-field-group">
                            <label for="start_date"><i class="fas fa-calendar-day"></i> من تاريخ:</label>
                            <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>" required>
                        </div>
                        <div class="selection-field-group">
                            <label for="end_date"><i class="fas fa-calendar-check"></i> إلى تاريخ:</label>
                            <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>" required>
                        </div>
                    </div>
                </div>

                <!-- كارت اختيار العمال -->
                <div class="selection-card" style="margin-top: 18px;">
                    <div class="selection-card-title" style="justify-content: space-between; flex-wrap: wrap; gap: 10px;">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <i class="fas fa-user-check text-primary"></i>
                            <span>تحديد العمال للطباعة</span>
                        </div>
                        <div class="selection-counter-badge" id="selectionCounterBadge">
                            <i class="fas fa-check-double"></i> تم تحديد <strong id="selectedCount">0</strong> من <span id="totalCount"><?php echo count($employees); ?></span> عامل
                        </div>
                    </div>

                    <!-- شريط البحث والأزرار السريعة -->
                    <div class="selection-toolbar">
                        <div class="selection-search-wrap">
                            <i class="fas fa-search"></i>
                            <input type="text" id="workerSearchInput" class="selection-search-input" placeholder="بحث سريع باسم العامل...">
                        </div>
                        <div class="selection-action-btns">
                            <button type="button" id="selectAllBtn" class="btn-select-pill active-all">
                                <i class="fas fa-check-square"></i> تحديد الكل
                            </button>
                            <button type="button" id="selectMaleBtn" class="btn-select-pill active-male">
                                <i class="fas fa-male"></i> تحديد كل الذكور (<?php echo count($maleEmployees); ?>)
                            </button>
                            <button type="button" id="selectFemaleBtn" class="btn-select-pill active-female">
                                <i class="fas fa-female"></i> تحديد كل الإناث (<?php echo count($femaleEmployees); ?>)
                            </button>
                            <button type="button" id="deselectAllBtn" class="btn-select-pill">
                                <i class="fas fa-times-circle"></i> إلغاء التحديد
                            </button>
                        </div>
                    </div>

                    <!-- مجموعة الذكور -->
                    <?php if (!empty($maleEmployees)): ?>
                    <div class="gender-group-section male-group" id="maleGroupSection">
                        <div class="gender-group-header">
                            <div class="gender-title-wrap">
                                <i class="fas fa-male text-primary" style="font-size: 1.25rem;"></i>
                                <span>العمال الذكور</span>
                                <span class="gender-badge"><?php echo count($maleEmployees); ?></span>
                            </div>
                            <button type="button" class="btn-group-toggle" data-gender-target="male">
                                <i class="fas fa-check"></i> تحديد / إلغاء
                            </button>
                        </div>
                        <div class="emp-chips-grid">
                            <?php foreach ($maleEmployees as $employee): ?>
                                <label class="emp-chip" data-name="<?php echo htmlspecialchars(mb_strtolower($employee['name'])); ?>" data-gender="male">
                                    <input type="checkbox" data-gender="male" name="employee_ids[]" value="<?php echo $employee['id']; ?>" class="emp-checkbox">
                                    <span class="emp-name"><?php echo htmlspecialchars($employee['name']); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- مجموعة الإناث -->
                    <?php if (!empty($femaleEmployees)): ?>
                    <div class="gender-group-section female-group" id="femaleGroupSection">
                        <div class="gender-group-header">
                            <div class="gender-title-wrap">
                                <i class="fas fa-female text-danger" style="font-size: 1.25rem;"></i>
                                <span>العاملات الإناث</span>
                                <span class="gender-badge"><?php echo count($femaleEmployees); ?></span>
                            </div>
                            <button type="button" class="btn-group-toggle" data-gender-target="female">
                                <i class="fas fa-check"></i> تحديد / إلغاء
                            </button>
                        </div>
                        <div class="emp-chips-grid">
                            <?php foreach ($femaleEmployees as $employee): ?>
                                <label class="emp-chip" data-name="<?php echo htmlspecialchars(mb_strtolower($employee['name'])); ?>" data-gender="female">
                                    <input type="checkbox" data-gender="female" name="employee_ids[]" value="<?php echo $employee['id']; ?>" class="emp-checkbox">
                                    <span class="emp-name"><?php echo htmlspecialchars($employee['name']); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- رسالة عدم وجود نتائج في البحث -->
                    <div id="noSearchResults" style="display: none; text-align: center; padding: 25px; color: #64748b; font-weight: 700;">
                        <i class="fas fa-search" style="font-size: 1.6rem; margin-bottom: 8px; display: block; color: #94a3b8;"></i>
                        لا يوجد عمال يطابقون نص البحث
                    </div>
                </div>

                <!-- الشريط السفلي لتأكيد الطباعة -->
                <div class="selection-footer-bar">
                    <div class="selection-summary-text">
                        <i class="fas fa-info-circle text-primary" style="font-size: 1.15rem;"></i>
                        <span>اختر العمال المطلوبين ثم اضغط للانتقال إلى شاشة الطباعة</span>
                    </div>
                    <button type="submit" id="submitSelectionBtn" class="selection-submit-btn">
                        <i class="fas fa-print"></i>
                        <span>عرض وطباعة الكشوفات</span>
                        <span class="count-badge" id="btnCountBadge">0</span>
                    </button>
                </div>
            </form>
        </div>
    <?php else: ?>
        <?php
            $groupedReports = ['male' => [], 'female' => []];
            foreach ($reports as $data) {
                if (!empty($data['report'])) {
                    $gender = $data['report'][0]['gender'] ?? 'male';
                    if (!isset($groupedReports[$gender])) {
                        $gender = 'male';
                    }
                    $groupedReports[$gender][] = $data;
                }
            }
            $groupTitles = ['male' => 'تقارير الذكور', 'female' => 'تقارير الإناث'];
        ?>

        <div class="print-toolbar-wrap no-print">
            <div class="print-toolbar-actions">
                <button type="button" onclick="openPrintSettings()" class="btn btn-primary" style="padding: 10px 28px; font-size: 1.05rem; font-weight: 800; border-radius: 8px; display: inline-flex; align-items: center; gap: 8px;">
                    <i class="fas fa-print"></i> طباعة
                </button>
                <a href="reports_print_all.php" class="btn btn-secondary">
                    <i class="fas fa-undo"></i> إعادة اختيار العمال
                </a>
            </div>
        </div>

        <?php foreach (['male', 'female'] as $groupKey): ?>
            <?php if (!empty($groupedReports[$groupKey])): ?>
                <div class="report-group" data-group="<?php echo $groupKey; ?>">
                    <h2 class="report-group-title no-print" style="margin: 20px 0 10px; border-bottom: 2px solid var(--border-color); padding-bottom: 6px;">
                        <i class="fas fa-users"></i> <?php echo $groupTitles[$groupKey]; ?> (عدد: <?php echo count($groupedReports[$groupKey]); ?>)
                    </h2>
                    <?php foreach ($groupedReports[$groupKey] as $data): ?>
                        <?php
                        $empName = $data['report'][0]['name'] . ($data['report'][0]['is_deleted'] ? ' [محذوف]' : '');
                        $todayDayAr = $daysOfWeekAr[date('l')] ?? date('l');
                        ?>
                        <section class="print-report employee-report print-batch-unit landscape-report-sheet" data-unit-name="<?php echo htmlspecialchars($empName); ?>">
                            <!-- الترويسة الرئيسية -->
                            <div class="landscape-top-header">
                                <div class="landscape-header-inner">
                                    <?php if (!empty($factory_logo_url)): ?>
                                        <div class="landscape-header-brand">
                                            <img src="<?php echo htmlspecialchars($factory_logo_url); ?>" alt="شعار المصنع" class="print-brand-logo landscape-brand-logo" onerror="this.style.display='none';">
                                        </div>
                                    <?php endif; ?>
                                    <div class="landscape-header-titles">
                                        <h1 class="landscape-factory-title"><?php echo htmlspecialchars($factory_name ?: 'سارة تك'); ?></h1>
                                        <div class="landscape-report-title">تقرير مستحقات العامل (كشف القبض)</div>
                                    </div>
                                </div>
                                <div class="landscape-hero-badge">
                                    <span class="hero-label">العامل:</span>
                                    <span class="hero-name"><?php echo htmlspecialchars($empName); ?></span>
                                </div>
                            </div>

                            <!-- شريط البيانات والتواريخ -->
                            <div class="landscape-meta-strip">
                                <div class="meta-item">
                                    <i class="fas fa-calendar-alt text-primary"></i> الفترة من: <strong><?php echo htmlspecialchars($start_date); ?></strong> إلى: <strong><?php echo htmlspecialchars($end_date); ?></strong>
                                </div>
                                <span class="meta-sep">|</span>
                                <div class="meta-item">
                                    <i class="fas fa-calendar-day text-primary"></i> المحاسب / تاريخ اليوم: <strong><?php echo date('Y-m-d'); ?> (<?php echo $todayDayAr; ?>)</strong>
                                </div>
                                <span class="meta-sep">|</span>
                                <div class="meta-item">
                                    <i class="fas fa-calendar-check text-primary"></i> عدد أيام العمل: <strong><?php echo format_number($data['total_days']); ?> يوم</strong>
                                </div>
                            </div>

                            <!-- سجل الحضور وساعات العمل -->
                            <div class="landscape-bar-title">
                                <span><i class="fas fa-clipboard-list"></i> سجل الحضور وساعات العمل</span>
                            </div>
                            <table class="landscape-table">
                                <thead>
                                    <tr>
                                        <th style="width: 16%;">التاريخ</th>
                                        <th style="width: 9%;">الحالة</th>
                                        <th style="width: 12.5%;">حضور</th>
                                        <th style="width: 12.5%;">انصراف</th>
                                        <th style="width: 13%;" class="font-mono">أوفرتايم (س)</th>
                                        <th style="width: 12%;" class="font-mono">تأخير (س)</th>
                                        <th style="width: 12%;" class="font-mono">استئذان (س)</th>
                                        <th style="width: 13%;" class="font-mono">مواصلات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($data['report'] as $record): ?>
                                    <?php
                                        $attendance_type = $record['attendance_type'] ?? 'present';
                                        $recordDayEn = date('l', strtotime($record['date']));
                                        $recordDayAr = $daysOfWeekAr[$recordDayEn] ?? $recordDayEn;
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="font-mono" style="font-weight: 700;"><?php echo htmlspecialchars($record['date']); ?></div>
                                            <span class="date-day-badge"><?php echo $recordDayAr; ?></span>
                                        </td>
                                        <?php if ($attendance_type === 'leave' || $attendance_type === 'absent'): ?>
                                            <td colspan="7" style="text-align:center; font-weight:bold; color: <?php echo $attendance_type === 'leave' ? '#475569' : '#dc2626'; ?>; background: <?php echo $attendance_type === 'leave' ? '#f8fafc' : '#fef2f2'; ?>;">
                                                <?php echo $attendance_type === 'leave' ? 'إجازة' : 'غياب'; ?>
                                            </td>
                                        <?php else: ?>
                                            <td style="font-weight:bold; color: #16a34a;">حضور</td>
                                            <td class="font-mono"><?php echo !empty($record['check_in']) ? date('h:i A', strtotime($record['check_in'])) : '-'; ?></td>
                                            <td class="font-mono"><?php echo !empty($record['check_out']) ? date('h:i A', strtotime($record['check_out'])) : '-'; ?></td>
                                            <td class="font-mono <?php echo $record['overtime_hours'] > 0 ? 'text-success font-bold' : ''; ?>"><?php echo format_number($record['overtime_hours']); ?></td>
                                            <td class="font-mono <?php echo $record['late_hours'] > 0 ? 'text-danger font-bold' : ''; ?>"><?php echo format_number($record['late_hours']); ?></td>
                                            <td class="font-mono <?php echo $record['deducted_hours'] > 0 ? 'text-danger font-bold' : ''; ?>"><?php echo format_number($record['deducted_hours']); ?></td>
                                            <td class="font-mono"><?php echo format_number($record['transport_amount']); ?></td>
                                        <?php endif; ?>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>

                            <!-- سجل المكافآت وسجل الخصومات جنباً إلى جنب -->
                            <div class="landscape-twin-tables">
                                <!-- سجل المكافآت والبونص -->
                                <div>
                                    <div class="landscape-bar-title green-bar">
                                        <span><span class="header-bullet green"></span> سجل المكافآت والبونص</span>
                                    </div>
                                    <table class="landscape-table" style="margin-bottom: 0;">
                                        <thead>
                                            <tr>
                                                <th style="width: 28%;">التاريخ</th>
                                                <th style="width: 28%;" class="font-mono">المبلغ (ج.م)</th>
                                                <th style="width: 44%;">الملاحظات</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (!empty($data['bonuses'])): ?>
                                                <?php foreach ($data['bonuses'] as $bonus): ?>
                                                <?php
                                                    $bonusDayEn = date('l', strtotime($bonus['date']));
                                                    $bonusDayAr = $daysOfWeekAr[$bonusDayEn] ?? $bonusDayEn;
                                                ?>
                                                <tr>
                                                    <td>
                                                        <div class="font-mono" style="font-weight: 700;"><?php echo htmlspecialchars($bonus['date']); ?></div>
                                                        <span class="date-day-badge"><?php echo $bonusDayAr; ?></span>
                                                    </td>
                                                    <td class="font-mono font-bold text-success">+ <?php echo format_number($bonus['amount']); ?></td>
                                                    <td><?php echo htmlspecialchars($bonus['notes'] ?: '-'); ?></td>
                                                </tr>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <tr><td colspan="3" style="color: #94a3b8; padding: 4px;">لا توجد مكافآت</td></tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- سجل الخصومات -->
                                <div>
                                    <div class="landscape-bar-title red-bar">
                                        <span><span class="header-bullet red"></span> سجل الخصومات</span>
                                    </div>
                                    <table class="landscape-table" style="margin-bottom: 0;">
                                        <thead>
                                            <tr>
                                                <th style="width: 28%;">التاريخ</th>
                                                <th style="width: 28%;" class="font-mono">المبلغ (ج.م)</th>
                                                <th style="width: 44%;">الملاحظات</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (!empty($data['deductions'])): ?>
                                                <?php foreach ($data['deductions'] as $deduction): ?>
                                                <?php
                                                    $deductionDayEn = date('l', strtotime($deduction['date']));
                                                    $deductionDayAr = $daysOfWeekAr[$deductionDayEn] ?? $deductionDayEn;
                                                ?>
                                                <tr>
                                                    <td>
                                                        <div class="font-mono" style="font-weight: 700;"><?php echo htmlspecialchars($deduction['date']); ?></div>
                                                        <span class="date-day-badge"><?php echo $deductionDayAr; ?></span>
                                                    </td>
                                                    <td class="font-mono font-bold text-danger">- <?php echo format_number($deduction['amount']); ?></td>
                                                    <td><?php echo htmlspecialchars($deduction['notes'] ?: '-'); ?></td>
                                                </tr>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <tr><td colspan="3" style="color: #94a3b8; padding: 4px;">لا توجد خصومات</td></tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- تفصيل المستحقات والإجماليات (جدول أفقي) -->
                            <div class="landscape-bar-title" style="margin-top: 6px;">
                                <span><i class="fas fa-calculator"></i> تفصيل المستحقات والإجماليات</span>
                            </div>
                            <table class="landscape-summary-table">
                                <thead>
                                    <tr>
                                        <th style="width: 20%;">
                                            <div>إجمالي الراتب الأساسي</div>
                                            <small style="font-weight: 600; color: #64748b; font-size: 0.82rem; display: block; margin-top: 2px;">
                                                (<?php echo format_number($data['total_days']); ?> يوم × <?php echo format_number($data['daily_salary']); ?> ج.م)
                                            </small>
                                        </th>
                                        <th style="width: 20%;">
                                            <div>قيمة الأوفرتايم</div>
                                            <?php if ($data['total_overtime_hours'] > 0): ?>
                                            <small style="font-weight: 600; color: #64748b; font-size: 0.82rem; display: block; margin-top: 2px;">
                                                (<?php echo format_number($data['total_overtime_hours']); ?> ساعة × <?php echo format_number($data['overtime_hourly_rate']); ?> ج.م)
                                            </small>
                                            <?php endif; ?>
                                        </th>
                                        <th style="width: 20%;">إجمالي الخصومات والتأخير</th>
                                        <th style="width: 20%;">إجمالي المكافآت والبونص</th>
                                        <th style="width: 20%;">إجمالي بدل المواصلات</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td class="font-mono">
                                            <?php echo format_number($data['basic_salary']); ?> <small style="font-size:0.8rem;">ج.م</small>
                                        </td>
                                        <td class="font-mono text-success">
                                            + <?php echo format_number($data['overtime_salary']); ?> <small style="font-size:0.8rem;">ج.م</small>
                                        </td>
                                        <td class="font-mono text-danger">
                                            - <?php echo format_number($data['total_deductions'] + $data['late_deduction'] + $data['deduction_request_deduction']); ?> <small style="font-size:0.8rem;">ج.م</small>
                                        </td>
                                        <td class="font-mono text-success">
                                            + <?php echo format_number($data['total_bonuses']); ?> <small style="font-size:0.8rem;">ج.م</small>
                                        </td>
                                        <td class="font-mono text-success">
                                            + <?php echo format_number($data['total_transport']); ?> <small style="font-size:0.8rem;">ج.م</small>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>

                            <!-- صافي المستحق النهائي للعامل -->
                            <div class="landscape-net-banner">
                                <div class="net-title"><i class="fas fa-wallet" aria-hidden="true"></i> إجمالي الراتب الصافي النهائي المستحق للصرف:</div>
                                <div class="net-amount-wrap font-mono">
                                    <span class="net-amount"><?php echo htmlspecialchars(format_number($data['net_salary'])); ?></span>
                                    <span class="net-currency">جنيه مصري</span>
                                </div>
                            </div>

                            <!-- التوقيعات -->
                            <div class="landscape-signatures-row">
                                <div>توقيع الموظف / المستلم: ___________________</div>
                                <div>توقيع الحسابات / الإدارة: ___________________</div>
                            </div>
                        </section>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>
</main>

<script src="<?php echo $ASSET_BASE; ?>js/reports_print_all.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>
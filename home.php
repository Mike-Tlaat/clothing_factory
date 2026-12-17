<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';

// =========================================================================
// 1. إدارة خيار الفترة الزمنية والاحتفاظ بالاختيار دائماً
// =========================================================================
$allowed_periods = ['today', 'week', 'month'];

if (isset($_GET['period']) && in_array($_GET['period'], $allowed_periods)) {
    $period = $_GET['period'];
    $_SESSION['home_period'] = $period;
    setcookie('saratex_home_period', $period, time() + (86400 * 365), '/');
} elseif (isset($_SESSION['home_period']) && in_array($_SESSION['home_period'], $allowed_periods)) {
    $period = $_SESSION['home_period'];
} elseif (isset($_COOKIE['saratex_home_period']) && in_array($_COOKIE['saratex_home_period'], $allowed_periods)) {
    $period = $_COOKIE['saratex_home_period'];
    $_SESSION['home_period'] = $period;
} else {
    $period = 'today'; // الافتراضي: اليوم كما طلب المستخدم
    $_SESSION['home_period'] = 'today';
}

// حساب التواريخ طبقاً للفترة المختارة
$today_str = date('Y-m-d');
$today_start = $today_str . ' 00:00:00';
$today_end = $today_str . ' 23:59:59';

if ($period === 'today') {
    $period_label = "اليوم";
    $period_sublabel = "عن تعاملات اليوم (" . date('d/m/Y') . ")";
    $filter_start_datetime = $today_start;
    $filter_end_datetime = $today_end;
    $filter_start_date = $today_str;
    $filter_end_date = $today_str;
} elseif ($period === 'week') {
    $period_label = "هذا الأسبوع";
    // في مصر يبدأ أسبوع العمل عادة من السبت
    $day_of_week = (int)date('w'); // 0=أحد ... 6=سبت
    $days_since_sat = ($day_of_week + 1) % 7;
    $week_start_str = date('Y-m-d', strtotime("-$days_since_sat days"));
    $period_sublabel = "الأسبوع الحالي (من السبت " . date('d/m', strtotime($week_start_str)) . " حتى اليوم)";
    $filter_start_datetime = $week_start_str . ' 00:00:00';
    $filter_end_datetime = $today_end;
    $filter_start_date = $week_start_str;
    $filter_end_date = $today_str;
} else { // month
    $period_label = "هذا الشهر";
    $month_start_str = date('Y-m-01');
    $month_end_str = date('Y-m-t');
    $period_sublabel = "شهر " . date('m/Y') . " كامل";
    $filter_start_datetime = $month_start_str . ' 00:00:00';
    $filter_end_datetime = $month_end_str . ' 23:59:59';
    $filter_start_date = $month_start_str;
    $filter_end_date = $month_end_str;
}

// التواريخ والأسماء العربية
$arabic_months = [
    1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل',
    5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس',
    9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر'
];
$arabic_days = [
    'Sunday' => 'الأحد', 'Monday' => 'الاثنين', 'Tuesday' => 'الثلاثاء',
    'Wednesday' => 'الأربعاء', 'Thursday' => 'الخميس', 'Friday' => 'الجمعة',
    'Saturday' => 'السبت'
];
$current_day_ar = $arabic_days[date('l')] ?? date('l');
$current_month_name = $arabic_months[(int)date('n')] ?? date('F');
$current_date_formatted = $current_day_ar . '، ' . date('j') . ' ' . $current_month_name . ' ' . date('Y');

// تحية زمنية
$hour = (int)date('G');
if ($hour >= 4 && $hour < 12) {
    $greeting = "صباح الخير والبركة";
    $greeting_icon = "fa-sun";
} elseif ($hour >= 12 && $hour < 17) {
    $greeting = "طاب يومكم بالخير والنشاط";
    $greeting_icon = "fa-cloud-sun";
} else {
    $greeting = "مساء الخير والازدهار";
    $greeting_icon = "fa-moon";
}

$db_error = null;

try {
    // =========================================================================
    // 2. المؤشرات المالية للفترة المختارة
    // =========================================================================
    // المصروفات (خزينة - باستثناء مصاريف الكاش التي تدفع بمحافظ خارجية)
    $stmt_exp = $db->prepare("SELECT COALESCE(SUM(amount), 0) FROM daily_expenses WHERE date BETWEEN ? AND ? AND description NOT LIKE 'مصاريف الكاش:%'");
    $stmt_exp->execute([$filter_start_datetime, $filter_end_datetime]);
    $expenses_period = (float)$stmt_exp->fetchColumn();

    $stmt_exp_count = $db->prepare("SELECT COUNT(*) FROM daily_expenses WHERE date BETWEEN ? AND ? AND description NOT LIKE 'مصاريف الكاش:%'");
    $stmt_exp_count->execute([$filter_start_datetime, $filter_end_datetime]);
    $expenses_count = (int)$stmt_exp_count->fetchColumn();

    // مصاريف الكاش (المحفظة - للعلم فقط ولا تخصم من الخزينة)
    $stmt_cash_exp = $db->prepare("SELECT COALESCE(SUM(amount), 0) FROM daily_expenses WHERE date BETWEEN ? AND ? AND description LIKE 'مصاريف الكاش:%'");
    $stmt_cash_exp->execute([$filter_start_datetime, $filter_end_datetime]);
    $cash_expenses_period = (float)$stmt_cash_exp->fetchColumn();

    // الإيرادات والمقبوضات
    $stmt_inc = $db->prepare("SELECT COALESCE(SUM(amount), 0) FROM daily_income WHERE date BETWEEN ? AND ?");
    $stmt_inc->execute([$filter_start_datetime, $filter_end_datetime]);
    $income_period = (float)$stmt_inc->fetchColumn();

    $stmt_inc_count = $db->prepare("SELECT COUNT(*) FROM daily_income WHERE date BETWEEN ? AND ?");
    $stmt_inc_count->execute([$filter_start_datetime, $filter_end_datetime]);
    $income_count = (int)$stmt_inc_count->fetchColumn();

    // صافي التدفق المالي للفترة (وارد الخزينة - منصرف الخزينة الفعلي)
    $net_cash_flow = $income_period - $expenses_period;

    // المبيعات (فواتير عادية + خاصة للفترة)
    $stmt_sales_reg = $db->prepare("SELECT COALESCE(SUM(grand_total), 0) as total, COUNT(*) as cnt FROM client_invoices WHERE sale_date BETWEEN ? AND ?");
    $stmt_sales_reg->execute([$filter_start_date, $filter_end_date]);
    $reg_sales_data = $stmt_sales_reg->fetch(PDO::FETCH_ASSOC);

    $stmt_sales_spec = $db->prepare("SELECT COALESCE(SUM(grand_total), 0) as total, COUNT(*) as cnt FROM special_invoices WHERE sale_date BETWEEN ? AND ?");
    $stmt_sales_spec->execute([$filter_start_date, $filter_end_date]);
    $spec_sales_data = $stmt_sales_spec->fetch(PDO::FETCH_ASSOC);

    $sales_period = (float)($reg_sales_data['total'] + $spec_sales_data['total']);
    $invoices_period_count = (int)($reg_sales_data['cnt'] + $spec_sales_data['cnt']);

    // =========================================================================
    // 3. شؤون العاملين والحضور (الحضور دائماً يومي كما طلب المستخدم)
    // =========================================================================
    $employees_total = (int)$db->query("SELECT COUNT(*) FROM employees WHERE is_deleted = 0")->fetchColumn();
    $employees_regular = (int)$db->query("SELECT COUNT(*) FROM employees WHERE is_deleted = 0 AND employee_type = 'regular'")->fetchColumn();
    $employees_production = (int)$db->query("SELECT COUNT(*) FROM employees WHERE is_deleted = 0 AND employee_type = 'production'")->fetchColumn();

    // استعلام الحضور لليوم حصراً (اليوم فقط بغض النظر عن الفترة المختارة)
    $stmt_att_pres = $db->prepare("SELECT COUNT(DISTINCT employee_id) FROM attendance WHERE date = ? AND attendance_type = 'present'");
    $stmt_att_pres->execute([$today_str]);
    $attendance_present_today = (int)$stmt_att_pres->fetchColumn();

    $stmt_att_leave = $db->prepare("SELECT COUNT(DISTINCT employee_id) FROM attendance WHERE date = ? AND attendance_type = 'paid_leave'");
    $stmt_att_leave->execute([$today_str]);
    $attendance_leave_today = (int)$stmt_att_leave->fetchColumn();

    $attendance_rate = $employees_total > 0 ? round(($attendance_present_today / $employees_total) * 100, 1) : 0;

    // سُلف وحسابات العاملين القائمة (مطابقة تماماً لصفحة سُلف العاملين - استبعاد المحذوفين وتفصيل لنا وعلينا)
    $advances_summary = $db->query("
        SELECT 
            COALESCE(SUM(CASE WHEN b.bal > 0 THEN b.bal ELSE 0 END), 0) AS total_on_employees,
            COALESCE(SUM(CASE WHEN b.bal < 0 THEN -b.bal ELSE 0 END), 0) AS total_to_employees,
            COUNT(CASE WHEN b.bal > 0 THEN 1 END) AS count_on_employees,
            COUNT(CASE WHEN b.bal < 0 THEN 1 END) AS count_to_employees
        FROM (
            SELECT 
                e.id,
                COALESCE(SUM(CASE WHEN ea.type = 'repay' THEN -ea.amount ELSE ea.amount END), 0) AS bal
            FROM employees e
            LEFT JOIN employee_advances ea ON e.id = ea.employee_id
            WHERE e.is_deleted = 0
            GROUP BY e.id
        ) b
    ")->fetch(PDO::FETCH_ASSOC);

    $advances_total_pending      = (float)($advances_summary['total_on_employees'] ?? 0);
    $advances_total_owed         = (float)($advances_summary['total_to_employees'] ?? 0);
    $advances_employees_count    = (int)($advances_summary['count_on_employees'] ?? 0);
    $advances_to_employees_count = (int)($advances_summary['count_to_employees'] ?? 0);

    // =========================================================================
    // 4. ورش ومصانع التشغيل والموردين
    // =========================================================================
    $factories_count = (int)$db->query("SELECT COUNT(*) FROM factories")->fetchColumn();
    
    // إنتاج الورش المسلم خلال الفترة المختارة
    $stmt_outputs = $db->prepare("SELECT COALESCE(SUM(quantity), 0) FROM factory_outputs WHERE date BETWEEN ? AND ?");
    $stmt_outputs->execute([$filter_start_date, $filter_end_date]);
    $outputs_period = (int)$stmt_outputs->fetchColumn();

    // صافي أرصدة المصانع الإجمالية
    $factory_net_balance = (float)$db->query("
        SELECT COALESCE(SUM(CASE WHEN type = 'deposit' THEN amount ELSE -amount END), 0)
        FROM factory_cash_advances
    ")->fetchColumn();

    // صافي أرصدة الموردين الإجمالية
    $supplier_net_balance = (float)$db->query("
        SELECT COALESCE(SUM(CASE WHEN type = 'deposit' THEN amount ELSE -amount END), 0)
        FROM supplier_child_advances
    ")->fetchColumn();

    // =========================================================================
    // 5. المخزون والمنتجات الجاهزة
    // =========================================================================
    $products_count = (int)$db->query("SELECT COUNT(*) FROM products WHERE is_deleted = 0")->fetchColumn();
    $products_stock_total = (int)$db->query("SELECT COALESCE(SUM(quantity), 0) FROM products WHERE is_deleted = 0")->fetchColumn();

    $top_products = $db->query("
        SELECT id, name, product_code, quantity 
        FROM products 
        WHERE is_deleted = 0 
        ORDER BY quantity ASC 
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);

    // =========================================================================
    // 6. أحدث فواتير المبيعات الصادرة (مفصولة لتجنب خطأ Collation)
    // =========================================================================
    $regular_invoices = $db->query("
        SELECT id, client_name, grand_total, sale_date, 'regular' as inv_type, 'sales/sold_products_print_single.php?id=' as link_prefix
        FROM client_invoices
        ORDER BY id DESC LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $special_invoices = $db->query("
        SELECT si.id, COALESCE(sc.name, 'عميل خاص') as client_name, si.grand_total, si.sale_date, 'special' as inv_type, 'sales/sold_products_private_print_single.php?id=' as link_prefix
        FROM special_invoices si
        LEFT JOIN special_clients sc ON si.client_id = sc.id
        ORDER BY si.id DESC LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $recent_invoices = array_merge($regular_invoices, $special_invoices);
    usort($recent_invoices, function($a, $b) {
        $date_cmp = strcmp($b['sale_date'] ?? '', $a['sale_date'] ?? '');
        if ($date_cmp !== 0) return $date_cmp;
        return ((int)($b['id'] ?? 0)) - ((int)($a['id'] ?? 0));
    });
    $recent_invoices = array_slice($recent_invoices, 0, 6);

    // =========================================================================
    // 7. أحدث حركات الصرف المسجلة
    // =========================================================================
    $recent_expenses = $db->query("
        SELECT id, description, amount, date 
        FROM daily_expenses 
        ORDER BY date DESC, id DESC 
        LIMIT 6
    ")->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $db_error = $e->getMessage();
}

require_once __DIR__ . '/header.php';
?>

<style>
/* ==========================================================================
   تصميم لوحة التحكم التنفيذية المطورة - Executive Dashboard V2
   ========================================================================== */
.home-dashboard {
    width: 100%;
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    gap: var(--space-5, 20px);
}

/* بطاقة الترحيب العلوية */
.welcome-hero {
    background: linear-gradient(135deg, var(--bg-surface) 0%, rgba(2, 132, 199, 0.08) 100%);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg, 14px);
    padding: 20px 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    box-shadow: var(--shadow-sm);
    position: relative;
    overflow: hidden;
}

[data-mode="dark"] .welcome-hero {
    background: linear-gradient(135deg, var(--bg-surface) 0%, rgba(30, 58, 138, 0.2) 100%);
}

.welcome-hero::before {
    content: '';
    position: absolute;
    top: 0;
    right: 0;
    width: 5px;
    height: 100%;
    background: var(--primary);
    border-top-right-radius: 14px;
    border-bottom-right-radius: 14px;
}

.welcome-info {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.welcome-greeting {
    font-size: 1.65rem;
    font-weight: 800;
    color: var(--text-primary);
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0;
}

.welcome-greeting i {
    color: var(--primary);
}

.welcome-meta {
    font-size: 0.92rem;
    color: var(--text-muted);
    display: flex;
    align-items: center;
    gap: 14px;
    flex-wrap: wrap;
}

.welcome-meta span {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.live-indicator {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: rgba(16, 185, 129, 0.12);
    color: var(--success, #10b981);
    font-size: 0.8rem;
    font-weight: 700;
    padding: 3px 10px;
    border-radius: 20px;
    border: 1px solid rgba(16, 185, 129, 0.25);
}

.live-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background-color: var(--success, #10b981);
    animation: pulse-dot 1.8s infinite;
}

@keyframes pulse-dot {
    0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
    70% { transform: scale(1); box-shadow: 0 0 0 6px rgba(16, 185, 129, 0); }
    100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
}

/* شريط التحكم بالفترة الزمنية الدائمة */
.timeframe-control-bar {
    background-color: var(--bg-surface);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg, 12px);
    padding: 12px 18px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    box-shadow: var(--shadow-xs);
}

.timeframe-title-group {
    display: flex;
    align-items: center;
    gap: 10px;
}

.timeframe-title-group i {
    font-size: 1.25rem;
    color: var(--primary);
}

.timeframe-title-main {
    font-size: 0.96rem;
    font-weight: 800;
    color: var(--text-primary);
}

.timeframe-title-sub {
    font-size: 0.8rem;
    color: var(--text-muted);
}

.timeframe-pills {
    display: flex;
    align-items: center;
    gap: 6px;
    background: var(--bg-subtle, rgba(0,0,0,0.03));
    padding: 4px;
    border-radius: 10px;
    border: 1px solid var(--border-color-subtle, rgba(0,0,0,0.06));
}

.timeframe-pill-btn {
    padding: 7px 18px;
    border-radius: 8px;
    font-size: 0.86rem;
    font-weight: 700;
    text-decoration: none;
    color: var(--text-muted);
    transition: all 0.2s ease;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    border: none;
    background: transparent;
    cursor: pointer;
}

.timeframe-pill-btn:hover {
    color: var(--text-primary);
    background: rgba(0,0,0,0.04);
}

.timeframe-pill-btn.active {
    background: var(--primary);
    color: #ffffff !important;
    box-shadow: 0 2px 8px rgba(2, 132, 199, 0.35);
}

/* شبكة الكروت التوضيحية */
.dashboard-kpi-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 16px;
}

.executive-kpi-card {
    background-color: var(--bg-surface);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg, 12px);
    padding: 18px 20px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    box-shadow: var(--shadow-xs);
    transition: transform 0.2s, box-shadow 0.2s;
    position: relative;
}

.executive-kpi-card:hover {
    transform: translateY(-3px);
    box-shadow: var(--shadow-md);
}

.kpi-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 12px;
}

.kpi-title-block {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.kpi-title {
    font-size: 0.92rem;
    font-weight: 800;
    color: var(--text-primary);
}

/* شارات الملكية المالية والذمة (لينا ولا عليهم) */
.ownership-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 0.74rem;
    font-weight: 800;
    padding: 2px 8px;
    border-radius: 6px;
    width: fit-content;
}

.ownership-for-us {
    background: rgba(16, 185, 129, 0.14);
    color: #059669;
    border: 1px solid rgba(16, 185, 129, 0.3);
}

[data-mode="dark"] .ownership-for-us {
    color: #34d399;
}

.ownership-on-us {
    background: rgba(239, 68, 68, 0.14);
    color: #dc2626;
    border: 1px solid rgba(239, 68, 68, 0.3);
}

[data-mode="dark"] .ownership-on-us {
    color: #f87171;
}

.ownership-on-them {
    background: rgba(245, 158, 11, 0.14);
    color: #d97706;
    border: 1px solid rgba(245, 158, 11, 0.3);
}

[data-mode="dark"] .ownership-on-them {
    color: #fbbf24;
}

.ownership-neutral {
    background: rgba(99, 102, 241, 0.12);
    color: #4f46e5;
    border: 1px solid rgba(99, 102, 241, 0.25);
}

[data-mode="dark"] .ownership-neutral {
    color: #818cf8;
}

.kpi-icon-box {
    width: 48px;
    height: 48px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.35rem;
    flex-shrink: 0;
}

.kpi-main-val {
    font-size: 1.7rem;
    font-weight: 800;
    color: var(--text-primary);
    font-variant-numeric: tabular-nums lining-nums;
    line-height: 1.2;
    margin-bottom: 8px;
}

.kpi-main-val small {
    font-size: 0.85rem;
    font-weight: 600;
    color: var(--text-muted);
    margin-right: 4px;
}


.kpi-footer-metrics {
    font-size: 0.76rem;
    color: var(--text-muted);
    display: flex;
    align-items: center;
    gap: 8px;
    margin-top: 6px;
    padding-top: 6px;
    border-top: 1px dashed var(--border-color-subtle, rgba(0,0,0,0.08));
    flex-wrap: wrap;
}

/* أيقونات الكروت */
.kpi-income .kpi-icon-box { background: rgba(16, 185, 129, 0.12); color: #10b981; }
.kpi-expense .kpi-icon-box { background: rgba(239, 68, 68, 0.12); color: #ef4444; }
.kpi-sales .kpi-icon-box { background: rgba(59, 130, 246, 0.12); color: #3b82f6; }
.kpi-flow .kpi-icon-box { background: rgba(139, 92, 246, 0.12); color: #8b5cf6; }
.kpi-workers .kpi-icon-box { background: rgba(245, 158, 11, 0.12); color: #f59e0b; }
.kpi-factory .kpi-icon-box { background: rgba(20, 184, 166, 0.12); color: #14b8a6; }
.kpi-debts .kpi-icon-box { background: rgba(225, 29, 72, 0.12); color: #e11d48; }

/* شريط الإجراءات السريعة */
.quick-ops-card {
    background-color: var(--bg-surface);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg, 12px);
    padding: 16px 20px;
    box-shadow: var(--shadow-xs);
}

.quick-ops-title {
    font-size: 0.95rem;
    font-weight: 800;
    color: var(--text-primary);
    margin-bottom: 12px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.quick-ops-title i {
    color: var(--primary);
}

.quick-ops-buttons {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.quick-op-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 16px;
    font-size: 0.86rem;
    font-weight: 700;
    border-radius: 8px;
    background: var(--bg-surface);
    border: 1px solid var(--border-color);
    color: var(--text-primary);
    text-decoration: none;
    transition: all 0.2s;
    box-shadow: var(--shadow-xs);
}

.quick-op-btn:hover {
    background: var(--primary);
    color: #ffffff;
    border-color: var(--primary);
    transform: translateY(-2px);
    box-shadow: var(--shadow-sm);
}

.quick-op-btn i {
    font-size: 1rem;
    color: var(--primary);
    transition: color 0.2s;
}

.quick-op-btn:hover i {
    color: #ffffff;
}

/* جداول العمليات الأخيرة */
.split-dashboard-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(460px, 1fr));
    gap: 20px;
}

@media (max-width: 992px) {
    .split-dashboard-row {
        grid-template-columns: 1fr;
    }
}

.panel-card {
    background-color: var(--bg-surface);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg, 12px);
    padding: 20px;
    display: flex;
    flex-direction: column;
    box-shadow: var(--shadow-xs);
}

.panel-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
    padding-bottom: 12px;
    border-bottom: 1px solid var(--border-color-subtle, rgba(0,0,0,0.06));
}

.panel-title {
    font-size: 1.05rem;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
    display: flex;
    align-items: center;
    gap: 8px;
}

.panel-title i {
    color: var(--primary);
}

.panel-action-link {
    font-size: 0.82rem;
    font-weight: 700;
    color: var(--primary);
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.dashboard-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    margin: 0;
}

.dashboard-table th {
    background: var(--bg-subtle, rgba(0,0,0,0.02));
    color: var(--text-muted);
    font-size: 0.8rem;
    font-weight: 700;
    padding: 10px 12px;
    text-align: right;
    border-bottom: 1px solid var(--border-color);
}

.dashboard-table td {
    padding: 12px;
    font-size: 0.88rem;
    color: var(--text-primary);
    border-bottom: 1px solid var(--border-color-subtle, rgba(0,0,0,0.05));
    vertical-align: middle;
}

.dashboard-table tr:last-child td {
    border-bottom: none;
}

.dashboard-table tr:hover td {
    background: var(--bg-subtle, rgba(0,0,0,0.02));
}

.badge-invoice-type {
    font-size: 0.72rem;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: 6px;
}

.badge-invoice-regular {
    background: rgba(2, 132, 199, 0.12);
    color: var(--primary, #0284c7);
}

.badge-invoice-special {
    background: rgba(139, 92, 246, 0.12);
    color: #7c3aed;
}

.table-amount-badge {
    font-weight: 800;
    font-variant-numeric: tabular-nums;
    color: var(--text-primary);
}

.attendance-progress-box {
    margin-top: 10px;
    background: var(--bg-subtle, rgba(0,0,0,0.03));
    border-radius: 8px;
    padding: 10px 14px;
    border: 1px solid var(--border-color-subtle, rgba(0,0,0,0.06));
}

.attendance-progress-header {
    display: flex;
    justify-content: space-between;
    font-size: 0.78rem;
    font-weight: 700;
    color: var(--text-muted);
    margin-bottom: 6px;
}

.attendance-progress-bar-bg {
    width: 100%;
    height: 8px;
    background: var(--border-color);
    border-radius: 6px;
    overflow: hidden;
}

.attendance-progress-bar-fill {
    height: 100%;
    background: linear-gradient(90deg, #10b981, #059669);
    border-radius: 6px;
    transition: width 0.5s ease-in-out;
}
</style>

<main class="settings-container">
    <div class="home-dashboard">

        <!-- بطاقة الترحيب العلوية -->
        <div class="welcome-hero">
            <div class="welcome-info">
                <h1 class="welcome-greeting">
                    <i class="fas <?php echo $greeting_icon; ?>"></i>
                    <span><?php echo $greeting; ?></span>
                </h1>
                <div class="welcome-meta">
                    <span><i class="fas fa-industry"></i> <?php echo htmlspecialchars(getFactoryName()); ?></span>
                    <span><i class="fas fa-calendar-alt"></i> <?php echo $current_date_formatted; ?></span>
                    <span class="live-indicator"><span class="live-dot"></span> مؤشرات النظام الحية</span>
                </div>
            </div>
            <div class="welcome-actions" style="display: flex; gap: 10px; flex-wrap: wrap;">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('appBarHelpBtn')?.click();" style="display: inline-flex; align-items: center; gap: 8px;" title="فتح دليل وشرح المؤشرات من الآب بار">
                    <i class="fas fa-question-circle" style="color: var(--primary);"></i>
                    <span>شرح المؤشرات (F1)</span>
                </button>
                <a href="<?php echo $ASSET_BASE; ?>reports/overall_summary.php" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 8px;">
                    <i class="fas fa-chart-line"></i>
                    <span>الملخص الشامل والتقارير</span>
                </a>
            </div>
        </div>

        <!-- شريط التحكم بالفترة الزمنية (اليوم / هذا الأسبوع / هذا الشهر) مع حفظ الاختيار الدائم -->
        <div class="timeframe-control-bar">
            <div class="timeframe-title-group">
                <i class="fas fa-sliders-h"></i>
                <div>
                    <div class="timeframe-title-main">عرض الإحصائيات حسب: <strong><?php echo $period_label; ?></strong></div>
                    <div class="timeframe-title-sub"><?php echo $period_sublabel; ?> (اختيارك يظل ثابتاً تلقائياً دائماً حتى تغييره)</div>
                </div>
            </div>
            <div class="timeframe-pills">
                <a href="home.php?period=today" class="timeframe-pill-btn <?php echo ($period === 'today') ? 'active' : ''; ?>" onclick="saveTimeframeChoice('today')">
                    <i class="fas fa-calendar-day"></i>
                    <span>اليوم</span>
                </a>
                <a href="home.php?period=week" class="timeframe-pill-btn <?php echo ($period === 'week') ? 'active' : ''; ?>" onclick="saveTimeframeChoice('week')">
                    <i class="fas fa-calendar-week"></i>
                    <span>هذا الأسبوع</span>
                </a>
                <a href="home.php?period=month" class="timeframe-pill-btn <?php echo ($period === 'month') ? 'active' : ''; ?>" onclick="saveTimeframeChoice('month')">
                    <i class="fas fa-calendar-alt"></i>
                    <span>هذا الشهر</span>
                </a>
            </div>
        </div>

        <?php if (!empty($db_error)): ?>
            <div class="alert alert-danger" style="display: flex; align-items: center; gap: 10px;">
                <i class="fas fa-exclamation-triangle"></i>
                <div>
                    <strong>تنبيه في استرجاع بعض البيانات:</strong>
                    <p style="margin: 0;"><?php echo htmlspecialchars($db_error); ?></p>
                </div>
            </div>
        <?php endif; ?>

        <!-- المستوى الأول: المؤشرات المالية الأساسية مع شرح الذمة المالية (لنا / علينا) -->
        <div>
            <div class="section-title" style="margin-bottom: 12px; display: flex; align-items: center; gap: 8px; font-weight: 800; font-size: 1rem; color: var(--text-primary);">
                <i class="fas fa-coins" style="color: var(--primary);"></i>
                <span>التدفقات المالية والسيولة (فترة العرض: <?php echo $period_label; ?>)</span>
            </div>
            <div class="dashboard-kpi-grid">
                
                <!-- صافي السيولة النقدية -->
                <div class="executive-kpi-card kpi-flow">
                    <div class="kpi-header">
                        <div class="kpi-title-block">
                            <div class="kpi-title">صافي السيولة النقدية</div>
                            <span class="ownership-badge <?php echo $net_cash_flow >= 0 ? 'ownership-for-us' : 'ownership-on-us'; ?>">
                                <i class="fas <?php echo $net_cash_flow >= 0 ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                                <?php echo $net_cash_flow >= 0 ? 'لنا (فائض خزينة متاح)' : 'عجز سيولة نقدية'; ?>
                            </span>
                        </div>
                        <div class="kpi-icon-box">
                            <i class="fas fa-wallet"></i>
                        </div>
                    </div>
                    <div class="kpi-body">
                        <div class="kpi-main-val" style="color: <?php echo $net_cash_flow >= 0 ? 'var(--success, #10b981)' : 'var(--danger, #ef4444)'; ?>;">
                            <?php echo number_format($net_cash_flow, 2); ?> <small>ج.م</small>
                        </div>
                        <div class="kpi-footer-metrics">
                            <span><i class="fas fa-arrow-down" style="color: #10b981;"></i> مقبوض: <?php echo number_format($income_period, 2); ?> ج.م</span>
                            <span>|</span>
                            <span><i class="fas fa-arrow-up" style="color: #ef4444;"></i> منصرف: <?php echo number_format($expenses_period, 2); ?> ج.م</span>
                        </div>
                    </div>
                </div>

                <!-- إجمالي المبيعات والفواتير -->
                <div class="executive-kpi-card kpi-sales">
                    <div class="kpi-header">
                        <div class="kpi-title-block">
                            <div class="kpi-title">إجمالي مبيعات البضاعة</div>
                            <span class="ownership-badge ownership-for-us">
                                <i class="fas fa-file-invoice"></i> لنا (قيمة بضاعة مباعة)
                            </span>
                        </div>
                        <div class="kpi-icon-box">
                            <i class="fas fa-file-invoice-dollar"></i>
                        </div>
                    </div>
                    <div class="kpi-body">
                        <div class="kpi-main-val" style="color: #0284c7;">
                            <?php echo number_format($sales_period, 2); ?> <small>ج.م</small>
                        </div>
                        <div class="kpi-footer-metrics">
                            <span><i class="fas fa-hashtag"></i> عدد الفواتير الصادرة: <strong><?php echo $invoices_period_count; ?> فاتورة</strong> خلال <?php echo $period_label; ?></span>
                        </div>
                    </div>
                </div>

                <!-- المصروفات التشغيلية -->
                <div class="executive-kpi-card kpi-expense">
                    <div class="kpi-header">
                        <div class="kpi-title-block">
                            <div class="kpi-title">المصروفات اليومية والتشغيلية</div>
                            <span class="ownership-badge ownership-on-us">
                                <i class="fas fa-arrow-circle-up"></i> علينا (تكاليف خرجت من المصنع)
                            </span>
                        </div>
                        <div class="kpi-icon-box">
                            <i class="fas fa-money-bill-wave"></i>
                        </div>
                    </div>
                    <div class="kpi-body">
                        <div class="kpi-main-val" style="color: var(--danger, #ef4444);">
                            <?php echo number_format($expenses_period, 2); ?> <small>ج.م</small>
                        </div>
                        <div class="kpi-footer-metrics">
                            <span><i class="fas fa-receipt"></i> تم تسجيل <strong><?php echo $expenses_count; ?> حركة صرف</strong> خلال <?php echo $period_label; ?></span>
                            <?php if ($cash_expenses_period > 0): ?>
                                <span>|</span>
                                <span><i class="fas fa-wallet" style="color: #f59e0b;"></i> كاش محفظة: <strong><?php echo number_format($cash_expenses_period, 2); ?> ج.م</strong> (للعلم)</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- المقبوضات والتوريدات النقدية -->
                <div class="executive-kpi-card kpi-income">
                    <div class="kpi-header">
                        <div class="kpi-title-block">
                            <div class="kpi-title">المقبوضات والإيرادات</div>
                            <span class="ownership-badge ownership-for-us">
                                <i class="fas fa-arrow-circle-down"></i> لنا (أموال دخلت الخزينة)
                            </span>
                        </div>
                        <div class="kpi-icon-box">
                            <i class="fas fa-hand-holding-usd"></i>
                        </div>
                    </div>
                    <div class="kpi-body">
                        <div class="kpi-main-val" style="color: var(--success, #10b981);">
                            <?php echo number_format($income_period, 2); ?> <small>ج.م</small>
                        </div>
                        <div class="kpi-footer-metrics">
                            <span><i class="fas fa-coins"></i> تم تسجيل <strong><?php echo $income_count; ?> حركة إيراد</strong> خلال <?php echo $period_label; ?></span>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        <!-- المستوى الثاني: الأداء التشغيلي والعمالة وحسابات الورش والموردين -->
        <div>
            <div class="section-title" style="margin-bottom: 12px; display: flex; align-items: center; gap: 8px; font-weight: 800; font-size: 1rem; color: var(--text-primary);">
                <i class="fas fa-cogs" style="color: var(--primary);"></i>
                <span>قوة العمل، الالتزامات، والورش الشريكة</span>
            </div>
            <div class="dashboard-kpi-grid">

                <!-- شؤون العاملين والحضور (ثابت يومياً كما طلب المستخدم) -->
                <div class="executive-kpi-card kpi-workers">
                    <div class="kpi-header">
                        <div class="kpi-title-block">
                            <div class="kpi-title">قوة العمل والحضور اليومي</div>
                            <span class="ownership-badge ownership-neutral">
                                <i class="fas fa-user-clock"></i> ثابت يومياً (بصمة اليوم)
                            </span>
                        </div>
                        <div class="kpi-icon-box">
                            <i class="fas fa-users"></i>
                        </div>
                    </div>
                    <div class="kpi-body">
                        <div class="kpi-main-val">
                            <?php echo number_format($employees_total); ?> <small>عامل مسجل</small>
                        </div>
                        <div class="attendance-progress-box">
                            <div class="attendance-progress-header">
                                <span>حاضر اليوم: <strong><?php echo $attendance_present_today; ?> عامل</strong> | إجازة مدفوعة: <?php echo $attendance_leave_today; ?></span>
                                <span><?php echo $attendance_rate; ?>%</span>
                            </div>
                            <div class="attendance-progress-bar-bg">
                                <div class="attendance-progress-bar-fill" style="width: <?php echo min(100, $attendance_rate); ?>%;"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- سُلف العاملين القائمة -->
                <div class="executive-kpi-card kpi-advances">
                    <div class="kpi-header">
                        <div class="kpi-title-block">
                            <div class="kpi-title">سُلف وحسابات العاملين</div>
                            <span class="ownership-badge ownership-neutral">
                                <i class="fas fa-hand-holding-usd"></i> أرصدة السُلف القائمة
                            </span>
                        </div>
                        <div class="kpi-icon-box" style="background: rgba(245, 158, 11, 0.12); color: #d97706;">
                            <i class="fas fa-hand-holding-usd"></i>
                        </div>
                    </div>
                    <div class="kpi-body">
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 8px;">
                            <div style="background: rgba(239, 68, 68, 0.06); padding: 8px 10px; border-radius: 8px; border: 1px solid rgba(239, 68, 68, 0.15);">
                                <div style="font-size: 0.75rem; color: #dc2626; font-weight: 700; margin-bottom: 2px;">
                                    <i class="fas fa-arrow-up"></i> لنا (على العمال)
                                </div>
                                <div style="font-size: 1.15rem; font-weight: 800; color: #dc2626; font-variant-numeric: tabular-nums;">
                                    <?php echo number_format($advances_total_pending, 2); ?> <small style="font-size: 0.7rem; font-weight: 600;">ج.م</small>
                                </div>
                                <div style="font-size: 0.7rem; color: var(--text-muted); margin-top: 2px;">
                                    <strong><?php echo $advances_employees_count; ?></strong> عامل عليهم سُلف
                                </div>
                            </div>
                            <div style="background: rgba(16, 185, 129, 0.06); padding: 8px 10px; border-radius: 8px; border: 1px solid rgba(16, 185, 129, 0.15);">
                                <div style="font-size: 0.75rem; color: #059669; font-weight: 700; margin-bottom: 2px;">
                                    <i class="fas fa-arrow-down"></i> علينا (للعمال)
                                </div>
                                <div style="font-size: 1.15rem; font-weight: 800; color: #059669; font-variant-numeric: tabular-nums;">
                                    <?php echo number_format($advances_total_owed, 2); ?> <small style="font-size: 0.7rem; font-weight: 600;">ج.م</small>
                                </div>
                                <div style="font-size: 0.7rem; color: var(--text-muted); margin-top: 2px;">
                                    <strong><?php echo $advances_to_employees_count; ?></strong> عامل لهم رصيد
                                </div>
                            </div>
                        </div>
                        <div class="kpi-footer-metrics" style="justify-content: space-between;">
                            <span>
                                <i class="fas fa-balance-scale"></i> الصافي: 
                                <strong style="color: <?php echo ($advances_total_pending - $advances_total_owed) >= 0 ? '#d97706' : '#059669'; ?>;">
                                    <?php echo number_format($advances_total_pending - $advances_total_owed, 2); ?> ج.م
                                </strong>
                            </span>
                            <a href="<?php echo $ASSET_BASE; ?>employees/employee_advances.php" style="color: var(--primary); text-decoration: none; font-weight: 700; display: inline-flex; align-items: center; gap: 4px;">
                                التفاصيل <i class="fas fa-arrow-left" style="font-size: 0.75rem;"></i>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- حسابات ورش ومصانع التشغيل -->
                <div class="executive-kpi-card kpi-factory">
                    <div class="kpi-header">
                        <div class="kpi-title-block">
                            <div class="kpi-title">ورش ومصانع التشغيل</div>
                            <span class="ownership-badge <?php echo $factory_net_balance >= 0 ? 'ownership-on-us' : 'ownership-for-us'; ?>">
                                <i class="fas fa-industry"></i>
                                <?php echo $factory_net_balance >= 0 ? 'علينا لهم (مستحق للمصانع)' : 'لنا  (سُلف زائدة)'; ?>
                            </span>
                        </div>
                        <div class="kpi-icon-box">
                            <i class="fas fa-industry"></i>
                        </div>
                    </div>
                    <div class="kpi-body">
                        <div class="kpi-main-val">
                            <?php echo number_format($factories_count); ?> <small>ورشة ومصنع</small>
                        </div>
                        <div class="kpi-footer-metrics">
                            <span><i class="fas fa-box-check"></i> إنتاج مستلم خلال <?php echo $period_label; ?>: <strong><?php echo number_format($outputs_period); ?> قطعة</strong></span>
                        </div>
                    </div>
                </div>

                <!-- كشوف وحسابات الموردين -->
                <div class="executive-kpi-card kpi-debts">
                    <div class="kpi-header">
                        <div class="kpi-title-block">
                            <div class="kpi-title">كشوف حسابات الموردين</div>
                            <span class="ownership-badge <?php echo $supplier_net_balance >= 0 ? 'ownership-for-us' : 'ownership-on-us'; ?>">
                                <i class="fas fa-truck-loading"></i>
                                <?php echo $supplier_net_balance >= 0 ? 'لنا  (إيداعات )' : 'علينا لهم (ديون للموردين)'; ?>
                            </span>
                        </div>
                        <div class="kpi-icon-box">
                            <i class="fas fa-truck-loading"></i>
                        </div>
                    </div>
                    <div class="kpi-body">
                        <div class="kpi-main-val" style="color: <?php echo $supplier_net_balance >= 0 ? 'var(--text-primary)' : 'var(--danger, #ef4444)'; ?>;">
                            <?php echo number_format(abs($supplier_net_balance), 2); ?> <small>ج.م</small>
                        </div>
                        <div class="kpi-footer-metrics">
                            <span><i class="fas fa-balance-scale"></i> توازن كشوف سُلف الموردين</span>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        <!-- شريط الإجراءات السريعة (مركز العمليات اليومية) -->
        <div class="quick-ops-card">
            <div class="quick-ops-title">
                <i class="fas fa-bolt"></i>
                <span>العمليات اليومية السريعة (روابط مباشرة)</span>
            </div>
            <div class="quick-ops-buttons">
                <a href="<?php echo $ASSET_BASE; ?>sales/sold_products_add.php" class="quick-op-btn">
                    <i class="fas fa-file-circle-plus"></i>
                    <span>فاتورة بيع جديدة</span>
                </a>
                <a href="<?php echo $ASSET_BASE; ?>sales/sold_products_private_add.php" class="quick-op-btn">
                    <i class="fas fa-file-invoice"></i>
                    <span>فاتورة عميل خاص</span>
                </a>
                <a href="<?php echo $ASSET_BASE; ?>expenses/daily_expenses_add.php" class="quick-op-btn">
                    <i class="fas fa-money-bill-transfer"></i>
                    <span>تسجيل مصروف</span>
                </a>
                <a href="<?php echo $ASSET_BASE; ?>expenses/daily_income_add.php" class="quick-op-btn">
                    <i class="fas fa-hand-holding-dollar"></i>
                    <span>تسجيل إيراد</span>
                </a>
                <a href="<?php echo $ASSET_BASE; ?>attendance/attendance_add.php" class="quick-op-btn">
                    <i class="fas fa-user-clock"></i>
                    <span>تسجيل الحضور</span>
                </a>
                <a href="<?php echo $ASSET_BASE; ?>factory/factory_outputs_add.php" class="quick-op-btn">
                    <i class="fas fa-truck-ramp-box"></i>
                    <span>استلام إنتاج ورشة</span>
                </a>
                <a href="<?php echo $ASSET_BASE; ?>employees/employee_advances.php" class="quick-op-btn">
                    <i class="fas fa-hand-holding-usd"></i>
                    <span>سُلف العاملين</span>
                </a>
                <a href="<?php echo $ASSET_BASE; ?>suppliers/debts_and_receivables.php" class="quick-op-btn">
                    <i class="fas fa-scale-balanced"></i>
                    <span>الديون والمستحقات</span>
                </a>
            </div>
        </div>

        <!-- المستوى الثالث: جداول العمليات الأخيرة الحية -->
        <div class="split-dashboard-row">
            
            <!-- أحدث فواتير المبيعات الصادرة -->
            <div class="panel-card">
                <div class="panel-header">
                    <h3 class="panel-title">
                        <i class="fas fa-file-invoice-dollar"></i>
                        <span>أحدث فواتير المبيعات الصادرة</span>
                    </h3>
                    <a href="<?php echo $ASSET_BASE; ?>sales/sold_products_index.php" class="panel-action-link">
                        <span>عرض الكل</span>
                        <i class="fas fa-arrow-left"></i>
                    </a>
                </div>
                <div style="overflow-x: auto;">
                    <?php if (!empty($recent_invoices)): ?>
                        <table class="dashboard-table">
                            <thead>
                                <tr>
                                    <th>رقم الفاتورة</th>
                                    <th>العميل</th>
                                    <th>التاريخ</th>
                                    <th>الإجمالي الصافي</th>
                                    <th style="text-align: center;">إجراء</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_invoices as $inv): ?>
                                    <tr>
                                        <td>
                                            <span class="badge-invoice-type <?php echo $inv['inv_type'] === 'special' ? 'badge-invoice-special' : 'badge-invoice-regular'; ?>">
                                                #<?php echo $inv['id']; ?> (<?php echo $inv['inv_type'] === 'special' ? 'خاص' : 'عادي'; ?>)
                                            </span>
                                        </td>
                                        <td style="font-weight: 700;"><?php echo htmlspecialchars($inv['client_name'] ?: 'عميل نقدي'); ?></td>
                                        <td style="color: var(--text-muted); font-size: 0.8rem;"><?php echo htmlspecialchars($inv['sale_date']); ?></td>
                                        <td class="table-amount-badge"><?php echo number_format($inv['grand_total'], 2); ?> ج.م</td>
                                        <td style="text-align: center;">
                                            <a href="<?php echo $ASSET_BASE . $inv['link_prefix'] . urlencode($inv['id']); ?>" class="btn btn-sm btn-secondary" title="معاينة الفاتورة" target="_blank" style="padding: 3px 8px; font-size: 0.75rem;">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div style="text-align: center; padding: 30px; color: var(--text-muted);">
                            <i class="fas fa-folder-open" style="font-size: 2rem; margin-bottom: 8px; opacity: 0.5;"></i>
                            <p style="margin: 0;">لا توجد فواتير مبيعات مسجلة حتى الآن.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- أحدث المصروفات اليومية المسجلة -->
            <div class="panel-card">
                <div class="panel-header">
                    <h3 class="panel-title">
                        <i class="fas fa-receipt"></i>
                        <span>أحدث حركات المصروفات المسجلة</span>
                    </h3>
                    <a href="<?php echo $ASSET_BASE; ?>expenses/daily_expenses_index.php" class="panel-action-link">
                        <span>عرض اليومية</span>
                        <i class="fas fa-arrow-left"></i>
                    </a>
                </div>
                <div style="overflow-x: auto;">
                    <?php if (!empty($recent_expenses)): ?>
                        <table class="dashboard-table">
                            <thead>
                                <tr>
                                    <th>البند / البيان</th>
                                    <th>التاريخ والوقت</th>
                                    <th>المبلغ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_expenses as $exp): ?>
                                    <tr>
                                        <td style="font-weight: 600;">
                                            <i class="fas fa-arrow-circle-down" style="color: var(--danger, #ef4444); margin-left: 6px; font-size: 0.8rem;"></i>
                                            <?php echo htmlspecialchars($exp['description']); ?>
                                        </td>
                                        <td style="color: var(--text-muted); font-size: 0.8rem;">
                                            <?php echo date('Y-m-d H:i', strtotime($exp['date'])); ?>
                                        </td>
                                        <td class="table-amount-badge" style="color: var(--danger, #ef4444);">
                                            <?php echo number_format($exp['amount'], 2); ?> ج.م
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div style="text-align: center; padding: 30px; color: var(--text-muted);">
                            <i class="fas fa-folder-open" style="font-size: 2rem; margin-bottom: 8px; opacity: 0.5;"></i>
                            <p style="margin: 0;">لا توجد مصروفات مسجلة مؤخراً.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>

        <!-- المستوى الرابع: نظرة على مخزون المنتجات الجاهزة -->
        <div class="panel-card">
            <div class="panel-header">
                <div>
                    <h3 class="panel-title">
                        <i class="fas fa-tshirt"></i>
                        <span>حالة المنتجات الجاهزة بالمخزن (<?php echo $products_count; ?> صنف مسجل)</span>
                    </h3>
                    <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 4px;">
                        إجمالي عدد القطع الجاهزة بالمخزن: <strong><?php echo number_format($products_stock_total); ?> قطعة</strong>
                    </div>
                </div>
                <a href="<?php echo $ASSET_BASE; ?>sales/products_index.php" class="panel-action-link">
                    <span>إدارة المنتجات</span>
                    <i class="fas fa-arrow-left"></i>
                </a>
            </div>
            <div style="overflow-x: auto;">
                <?php if (!empty($top_products)): ?>
                    <table class="dashboard-table">
                        <thead>
                            <tr>
                                <th>كود المنتج</th>
                                <th>اسم المنتج</th>
                                <th>الكمية المتاحة بالمخزن</th>
                                <th>حالة المخزون</th>
                                <th style="text-align: center;">إجراء</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($top_products as $prod): ?>
                                <tr>
                                    <td>
                                        <span class="badge" style="background: var(--bg-subtle, #f1f5f9); color: var(--text-muted); border: 1px solid var(--border-color);">
                                            #<?php echo htmlspecialchars($prod['product_code'] ?: $prod['id']); ?>
                                        </span>
                                    </td>
                                    <td style="font-weight: 700;"><?php echo htmlspecialchars($prod['name']); ?></td>
                                    <td class="table-amount-badge"><?php echo number_format($prod['quantity']); ?> قطعة</td>
                                    <td>
                                        <?php if ($prod['quantity'] <= 0): ?>
                                            <span class="badge badge-danger" style="background: rgba(239, 68, 68, 0.15); color: #ef4444;">نفد المخزون</span>
                                        <?php elseif ($prod['quantity'] < 10000): ?>
                                            <span class="badge badge-warning" style="background: rgba(245, 158, 11, 0.15); color: #f59e0b;">مخزون محدود</span>
                                        <?php else: ?>
                                            <span class="badge badge-success" style="background: rgba(16, 185, 129, 0.15); color: #10b981;">متوفر بكثرة</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: center;">
                                        <a href="<?php echo $ASSET_BASE; ?>sales/products_edit.php?id=<?php echo urlencode($prod['id']); ?>" class="btn btn-sm btn-secondary" title="تعديل المنتج" style="padding: 3px 8px; font-size: 0.75rem;">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <div style="text-align: center; padding: 30px; color: var(--text-muted);">
                        <i class="fas fa-boxes" style="font-size: 2rem; margin-bottom: 8px; opacity: 0.5;"></i>
                        <p style="margin: 0;">لا توجد منتجات مسجلة في المخزن.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </div>
</main>

<script>
// حفظ خيار الفترة الزمنية في localStorage لمزيد من الثبات والتوافق
function saveTimeframeChoice(period) {
    try {
        localStorage.setItem('saratex_home_period', period);
    } catch (e) {}
}

// إذا كان لدى المستخدم خيار محفوظ في localStorage ولم يتم تمريره في الـ URL، نتأكد من التزامن
(function () {
    try {
        var currentParam = new URLSearchParams(window.location.search).get('period');
        var savedPeriod = localStorage.getItem('saratex_home_period');
        if (!currentParam && savedPeriod && (savedPeriod === 'week' || savedPeriod === 'month')) {
            window.location.replace('home.php?period=' + encodeURIComponent(savedPeriod));
        }
    } catch (e) {}
})();
</script>

<?php require_once __DIR__ . '/footer.php'; ?>

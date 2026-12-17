<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/salaries_common.php';

salaryEnsureTables($db);

$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t', strtotime($start_date));
$start_date = date('Y-m-d', strtotime($start_date));
$end_date = date('Y-m-d', strtotime($end_date));
if (strtotime($end_date) < strtotime($start_date)) {
    $end_date = $start_date;
}

try {
    // Quick statistics for the hub
    $regular_count = (int)$db->query("SELECT COUNT(*) FROM employees WHERE is_deleted = 0 AND COALESCE(salary_type, 'regular') = 'regular'")->fetchColumn();
    $fixed_count = (int)$db->query("SELECT COUNT(*) FROM fixed_salary_employees WHERE is_active = 1")->fetchColumn();
    $advances_total = (float)$db->query("SELECT COALESCE(SUM(CASE WHEN type = 'repay' THEN -amount ELSE amount END), 0) FROM employee_advances")->fetchColumn();
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في إحصائيات salaries_index: " . $e->getMessage() . "\n", FILE_APPEND);
    $regular_count = 0;
    $fixed_count = 0;
    $advances_total = 0;
}
?>

<main class="settings-container">
    <div class="page-header">
        <div>
            <h1 class="page-title"><i class="fas fa-wallet"></i> منظومة الرواتب والأجور</h1>
            <p class="page-subtitle">إدارة ومتابعة الرواتب العادية والثابتة، واحتساب الأيام والأوفرتايم والمكافآت والخصومات.</p>
        </div>
        <div class="top-actions">
            <a href="../employees/employees_index.php" class="btn btn-secondary">
                <i class="fas fa-users"></i> <span>إدارة العاملين</span>
            </a>
            <a href="../employees/employee_advances.php" class="btn btn-secondary">
                <i class="fas fa-hand-holding-usd"></i> <span>سُلف العاملين</span>
            </a>
        </div>
    </div>

    <!-- Quick Date Period Toolbar -->
    <div class="toolbar-card">
        <form method="GET" style="display: flex; gap: var(--space-3); flex-wrap: wrap; align-items: flex-end; width: 100%;">
            <div class="form-group" style="margin: 0; min-width: 170px;">
                <label for="start_date"><i class="fas fa-calendar-alt"></i> من تاريخ:</label>
                <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>" required>
            </div>
            <div class="form-group" style="margin: 0; min-width: 170px;">
                <label for="end_date"><i class="fas fa-calendar-alt"></i> إلى تاريخ:</label>
                <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>" required>
            </div>
            <button type="submit" class="btn btn-primary" style="height: 42px;">
                <i class="fas fa-sync-alt"></i> <span>تحديث الفترة المحددة</span>
            </button>
            <div style="margin-right: auto; font-size: var(--font-size-xs); color: var(--text-muted); align-self: center;">
                الفترة النشطة تنتقل تلقائياً لجميع شاشات الرواتب
            </div>
        </form>
    </div>

    <!-- Summary KPI Cards -->
    <div class="stats-grid mb-5">
        <div class="stat-card">
            <div class="stat-icon info">
                <i class="fas fa-user-clock"></i>
            </div>
            <div class="info">
                <p>موظفو الرواتب العادية</p>
                <h3><?php echo number_format($regular_count); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">عامل</span></h3>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon success">
                <i class="fas fa-user-tie"></i>
            </div>
            <div class="info">
                <p>موظفو الرواتب الثابتة</p>
                <h3><?php echo number_format($fixed_count); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">موظف</span></h3>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon warning">
                <i class="fas fa-hand-holding-usd"></i>
            </div>
            <div class="info">
                <p>إجمالي سُلف العمال المستحقة</p>
                <h3><?php echo number_format($advances_total, 2); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">ج.م</span></h3>
            </div>
        </div>
    </div>

    <!-- Navigation Modules Grid -->
    <div class="grid-2 mb-6">
        <!-- Module 1: Regular Salaries -->
        <div class="portal-card">
            <div>
                <div class="portal-card-header">
                    <div class="portal-card-icon portal-icon-primary">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <div>
                        <h2 class="portal-card-title">الرواتب العادية</h2>
                        <p class="portal-card-desc">
                            كشف الرواتب المحسوبة باليومية وساعات الحضور والأوفرتايم، مع فصل جداول الذكور والإناث وإمكانية استخراج تقارير الطباعة.
                        </p>
                    </div>
                </div>
            </div>
            <div style="display: flex; gap: var(--space-2); margin-top: var(--space-3);">
                <a href="salaries_regular.php?start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>" class="btn btn-primary" style="flex: 1;">
                    <i class="fas fa-folder-open"></i> <span>فتح الرواتب العادية</span>
                </a>
                <a href="salaries_regular_print.php?start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>" class="btn btn-secondary" target="_blank" title="طباعة كشف الرواتب العادية">
                    <i class="fas fa-print"></i>
                </a>
            </div>
        </div>

        <!-- Module 2: Fixed Salaries -->
        <div class="portal-card">
            <div>
                <div class="portal-card-header">
                    <div class="portal-card-icon portal-icon-success">
                        <i class="fas fa-money-check"></i>
                    </div>
                    <div>
                        <h2 class="portal-card-title">الرواتب الثابتة</h2>
                        <p class="portal-card-desc">
                            إدارة الموظفين ذوي المرتبات الثابتة، والتقسيم حسب دورات القبض (شهري، أسبوعي، بالمدة)، مع تسجيل المكافآت والخصومات الدورية.
                        </p>
                    </div>
                </div>
            </div>
            <div style="display: flex; gap: var(--space-2); margin-top: var(--space-3);">
                <a href="salaries_fixed.php?start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>" class="btn btn-primary" style="flex: 1;">
                    <i class="fas fa-folder-open"></i> <span>فتح الرواتب الثابتة</span>
                </a>
                <a href="salaries_fixed.php?start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>#fixed-summary" class="btn btn-secondary" title="الجدول المختصر">
                    <i class="fas fa-table"></i> <span>الجدول المختصر</span>
                </a>
            </div>
        </div>

        <!-- Module 3: Aggregates & Totals -->
        <div class="portal-card">
            <div>
                <div class="portal-card-header">
                    <div class="portal-card-icon portal-icon-warning">
                        <i class="fas fa-calculator"></i>
                    </div>
                    <div>
                        <h2 class="portal-card-title">إجماليات الرواتب الشاملة</h2>
                        <p class="portal-card-desc">
                            لوحة مجمعة لإجماليات الأجور والبدلات والاستقطاعات للرواتب العادية والثابتة، وحساب صافي مسحوبات الخزينة بدقة.
                        </p>
                    </div>
                </div>
            </div>
            <div style="margin-top: var(--space-3);">
                <a href="salaries_totals.php?start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>" class="btn btn-primary w-100">
                    <i class="fas fa-chart-pie"></i> <span>عرض الإجماليات والتحليلات</span>
                </a>
            </div>
        </div>

        <!-- Module 4: Payout Reports -->
        <div class="portal-card">
            <div>
                <div class="portal-card-header">
                    <div class="portal-card-icon portal-icon-purple">
                        <i class="fas fa-file-invoice-dollar"></i>
                    </div>
                    <div>
                        <h2 class="portal-card-title">تقارير وكشوفات وقت القبض</h2>
                        <p class="portal-card-desc">
                            كشوفات تسليم المرتبات الرسمية جاهزة للطباعة والتوقيعات الورقية للعمال والموظفين، مع بيان تفاصيل الأجور والصافي.
                        </p>
                    </div>
                </div>
            </div>
            <div style="display: flex; gap: var(--space-2); margin-top: var(--space-3);">
                <a href="../reports/reports_index.php" class="btn btn-secondary" style="flex: 1;">
                    <i class="fas fa-file-alt"></i> <span>تقارير الرواتب العادية</span>
                </a>
                <a href="../reports/reports_fixed_index.php" class="btn btn-secondary" style="flex: 1;">
                    <i class="fas fa-file-invoice"></i> <span>تقارير الرواتب الثابتة</span>
                </a>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
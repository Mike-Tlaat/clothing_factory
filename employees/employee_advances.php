<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
    // جلب بيانات العمال مع نوع العامل وإجمالي السُلف بحركة استعلام واحدة دقيقة
    $stmt = $db->query("
        SELECT e.id, e.name, e.employee_type, e.gender,
               COALESCE(SUM(CASE WHEN ea.type = 'repay' THEN -ea.amount ELSE ea.amount END), 0) AS total
        FROM employees e
        LEFT JOIN employee_advances ea ON e.id = ea.employee_id
        WHERE e.is_deleted = 0
        GROUP BY e.id, e.name, e.employee_type, e.gender
        ORDER BY e.id ASC
    ");
    $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $employee_totals = [];
    $total_outstanding_advances = 0; // لينا (على العمال)
    $employees_with_debt = 0;
    $total_owed_to_employees = 0;   // علينا (للعمال)
    $employees_with_credit = 0;

    foreach ($employees as $employee) {
        $tot = (float)$employee['total'];
        $employee_totals[$employee['id']] = $tot;
        if ($tot > 0) {
            $total_outstanding_advances += $tot;
            $employees_with_debt++;
        } elseif ($tot < 0) {
            $total_owed_to_employees += abs($tot);
            $employees_with_credit++;
        }
    }
    $net_advances_balance = $total_outstanding_advances - $total_owed_to_employees;
} catch (PDOException $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب بيانات العمال أو إجمالي السُلف: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = "خطأ في جلب البيانات.";
    $total_outstanding_advances = 0;
    $employees_with_debt = 0;
    $total_owed_to_employees = 0;
    $employees_with_credit = 0;
    $net_advances_balance = 0;
}
?>

<main class="settings-container">
    <div class="page-header">
        <div>
            <h1 class="page-title"><i class="fas fa-hand-holding-usd"></i> سُلف العاملين (الحسابات النقدية)</h1>
            <p class="page-subtitle">متابعة أرصدة السُلف المستحقة على العمال، ومستحقات العمال لدينا، وسجلات الاستلام والرد والتسويات.</p>
        </div>
        <div class="top-actions">
            <a href="employees_index.php" class="btn btn-secondary">
                <i class="fas fa-users"></i> <span>قائمة العاملين</span>
            </a>
            <div style="display: inline-flex; gap: 6px; flex-wrap: wrap;">
                <a href="production_advances.php" class="btn btn-secondary" target="_blank" title="طباعة سُلف عمال الإنتاج">
                    <i class="fas fa-print"></i> <span>سُلف الإنتاج</span>
                </a>
                <a href="regular_advances.php" class="btn btn-secondary" target="_blank" title="طباعة سُلف العمال العاديين">
                    <i class="fas fa-print"></i> <span>سُلف العاديين</span>
                </a>
                <a href="male_advances.php" class="btn btn-secondary" target="_blank" title="طباعة سُلف الذكور">
                    <i class="fas fa-mars"></i> <span>سُلف الذكور</span>
                </a>
                <a href="female_advances.php" class="btn btn-secondary" target="_blank" title="طباعة سُلف الإناث">
                    <i class="fas fa-venus"></i> <span>سُلف الإناث</span>
                </a>
            </div>
        </div>
    </div>
    
    <?php if (isset($error)): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-circle"></i>
            <div><?php echo htmlspecialchars($error); ?></div>
        </div>
    <?php endif; ?>

    <!-- Summary KPI Cards -->
    <div class="stats-grid mb-5" style="grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));">
        <div class="stat-card">
            <div class="stat-icon danger">
                <i class="fas fa-arrow-circle-up"></i>
            </div>
            <div class="info">
                <p>سُلف مستحقة على العمال (لنا)</p>
                <h3 style="color: var(--danger);"><?php echo number_format($total_outstanding_advances, 2); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">ج.م</span></h3>
                <small style="color: var(--text-muted); font-size: 0.8rem;">على <strong><?php echo number_format($employees_with_debt); ?></strong> عامل</small>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon warning">
                <i class="fas fa-arrow-circle-down"></i>
            </div>
            <div class="info">
                <p>مبالغ مستحقة للعمال (علينا)</p>
                <h3 style="color: #d97706;"><?php echo number_format($total_owed_to_employees, 2); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">ج.م</span></h3>
                <small style="color: var(--text-muted); font-size: 0.8rem;">لصالح <strong><?php echo number_format($employees_with_credit); ?></strong> عامل</small>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon info">
                <i class="fas fa-balance-scale"></i>
            </div>
            <div class="info">
                <p>صافي رصيد السُلف</p>
                <h3 style="color: <?php echo $net_advances_balance >= 0 ? 'var(--primary)' : 'var(--danger)'; ?>;"><?php echo number_format(abs($net_advances_balance), 2); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">ج.م</span></h3>
                <small style="color: var(--text-muted); font-size: 0.8rem;"><?php echo $net_advances_balance >= 0 ? 'صافي لصالح المصنع (لنا)' : 'صافي لصالح العمال (علينا)'; ?></small>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon success">
                <i class="fas fa-users"></i>
            </div>
            <div class="info">
                <p>إجمالي العمال بالمنظومة</p>
                <h3><?php echo count($employees); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">عامل</span></h3>
                <small style="color: var(--text-muted); font-size: 0.8rem;">جميع العمال النشطين</small>
            </div>
        </div>
    </div>

    <!-- Quick Search Toolbar -->
    <div class="toolbar-card">
        <div class="search-box">
            <i class="fas fa-search"></i>
            <input type="text" id="searchInput" placeholder="ابحث السريع باسم العامل أو نوعه أو جنسه..." onkeyup="filterTable()">
        </div>
        <div style="font-size: var(--font-size-sm); color: var(--text-muted); font-weight: 600;">
            <i class="fas fa-info-circle"></i> يمكنك النقر على "عرض / إضافة سُلفة" لإدارة كشف الحساب
        </div>
    </div>

    <!-- Advances Table Card -->
    <div class="card table-card" style="padding: 0; overflow: hidden;">
        <div class="table-wrap">
            <table class="table-striped" id="employeesTable">
                <thead>
                    <tr>
                        <th style="width: 90px;"><i class="fas fa-list-ol"></i> كود العامل</th>
                        <th><i class="fas fa-user"></i> اسم العامل</th>
                        <th style="width: 130px;"><i class="fas fa-briefcase"></i> نوع العامل</th>
                        <th style="width: 110px;"><i class="fas fa-venus-mars"></i> الجنس</th>
                        <th><i class="fas fa-wallet"></i> الرصيد</th>
                        <th style="width: 170px;"><i class="fas fa-cogs"></i> الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($employees)): ?>
                        <?php foreach ($employees as $employee):
                            $bal = (float)($employee_totals[$employee['id']] ?? 0);
                        ?>
                        <tr>
                            <td><span style="font-weight: 700; color: var(--primary);"><?php echo htmlspecialchars($employee['id']); ?></span></td>
                            <td style="text-align: right; font-weight: 700;"><?php echo htmlspecialchars($employee['name']); ?></td>
                            <td>
                                <?php if ($employee['employee_type'] === 'production'): ?>
                                    <span class="badge badge-production">إنتاج</span>
                                <?php else: ?>
                                    <span class="badge badge-regular">عادي</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($employee['gender'] === 'male'): ?>
                                    <span class="badge badge-male"><i class="fas fa-male"></i> ذكر</span>
                                <?php else: ?>
                                    <span class="badge badge-female"><i class="fas fa-female"></i> أنثى</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($bal > 0): ?>
                                    <span class="badge badge-take" style="font-weight: 800; font-size: 0.92rem;" title="مستحق على العامل">
                                        <i class="fas fa-arrow-up"></i> على العامل: <?php echo number_format($bal, 2); ?> ج.م
                                    </span>
                                <?php elseif ($bal < 0): ?>
                                    <span class="badge badge-repay" style="font-weight: 800; font-size: 0.92rem;" title="مستحق للعامل">
                                        <i class="fas fa-arrow-down"></i> للعامل: <?php echo number_format(abs($bal), 2); ?> ج.م
                                    </span>
                                <?php else: ?>
                                    <span style="color: var(--text-muted); font-weight: 600;">0.00 ج.م (خالص)</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="employee_advance_details.php?id=<?php echo urlencode($employee['id']); ?>" class="btn btn-sm btn-primary">
                                    <i class="fas fa-hand-holding-usd"></i> <span>عرض / إضافة سُلفة</span>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" style="padding: var(--space-6); color: var(--text-muted);">
                                لا توجد بيانات عمال مسجلة.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div style="padding: var(--space-3) var(--space-4); background-color: var(--bg-subtle); border-top: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: var(--space-2); font-size: var(--font-size-sm); color: var(--text-muted);">
            <div style="display: flex; gap: var(--space-4); flex-wrap: wrap;">
                <span><i class="fas fa-arrow-up" style="color: #ef4444;"></i> على العمال (لنا): <strong style="color: var(--text-default);"><?php echo number_format($total_outstanding_advances, 2); ?> ج.م</strong></span>
                <span><i class="fas fa-arrow-down" style="color: #10b981;"></i> للعمال (علينا): <strong style="color: var(--text-default);"><?php echo number_format($total_owed_to_employees, 2); ?> ج.م</strong></span>
                <span><i class="fas fa-balance-scale"></i> الصافي: <strong style="color: var(--primary);"><?php echo number_format($net_advances_balance, 2); ?> ج.م</strong></span>
            </div>
            <div><i class="fas fa-users"></i> إجمالي العمال: <strong style="color: var(--text-default);"><?php echo count($employees); ?></strong></div>
        </div>
    </div>
</main>

<script src="<?php echo $ASSET_BASE; ?>js/employee_advances.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>
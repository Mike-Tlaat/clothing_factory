<?php
require_once __DIR__ . '/../config.php';

$summary_start_date = $_GET['summary_start_date'] ?? $_GET['start_date'] ?? $_POST['summary_start_date'] ?? date('Y-m-01');
$summary_end_date = $_GET['summary_end_date'] ?? $_GET['end_date'] ?? $_POST['summary_end_date'] ?? date('Y-m-d');

$summary_start_datetime = $summary_start_date ? $summary_start_date . ' 00:00:00' : '';
$summary_end_datetime = $summary_end_date ? $summary_end_date . ' 23:59:59' : '';

$factories_net_total = 0;
$expenses_summary = 0;
$expenses_data = [];
$total_net = 0;
$errors = [];
$factory_name = getFactoryName();
$factory_logo = getFactoryLogo();

if ($summary_start_date && $summary_end_date) {
    try {
        $factories_stmt = $db->prepare("SELECT id FROM factories");
        $factories_stmt->execute();
        $factories = $factories_stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($factories)) {
            $errors[] = "لا توجد مصانع في قاعدة البيانات.";
        }

        $total_returns = 0;
        $total_advances = 0;
        $total_discounts = 0;
        $total_rewards = 0;
        foreach ($factories as $factory) {
            $returns_stmt = $db->prepare("SELECT SUM(quantity * price_per_unit) as total FROM factory_returns WHERE factory_id = ? AND date BETWEEN ? AND ?");
            $returns_stmt->execute([$factory['id'], $summary_start_datetime, $summary_end_datetime]);
            $returns_result = $returns_stmt->fetch(PDO::FETCH_ASSOC);
            $total_returns += ($returns_result['total'] ?? 0);

            $rewards_stmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) as total FROM factory_rewards WHERE factory_id = ? AND date BETWEEN ? AND ?");
            $rewards_stmt->execute([$factory['id'], $summary_start_datetime, $summary_end_datetime]);
            $rewards_result = $rewards_stmt->fetch(PDO::FETCH_ASSOC);
            $total_rewards += ($rewards_result['total'] ?? 0);

            $advances_stmt = $db->prepare("SELECT COALESCE(SUM(CASE WHEN type = 'thread' THEN thread_quantity * thread_price_per_kg ELSE 0 END), 0) + COALESCE(SUM(CASE WHEN type = 'cash' THEN cash_amount ELSE 0 END), 0) as total FROM factory_advances WHERE factory_id = ? AND date BETWEEN ? AND ?");
            $advances_stmt->execute([$factory['id'], $summary_start_datetime, $summary_end_datetime]);
            $advances_result = $advances_stmt->fetch(PDO::FETCH_ASSOC);
            $total_advances += ($advances_result['total'] ?? 0);

            $discounts_stmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) as total FROM factory_discounts WHERE factory_id = ? AND date BETWEEN ? AND ?");
            $discounts_stmt->execute([$factory['id'], $summary_start_datetime, $summary_end_datetime]);
            $discounts_result = $discounts_stmt->fetch(PDO::FETCH_ASSOC);
            $total_discounts += ($discounts_result['total'] ?? 0);
        }
        $factories_net_total = ($total_returns + $total_rewards) - ($total_advances + $total_discounts);

        $expenses_stmt = $db->prepare("SELECT DATE(date) as date, SUM(amount) as daily_total FROM daily_expenses WHERE date BETWEEN ? AND ? AND description NOT LIKE 'مصاريف الكاش:%' GROUP BY DATE(date) ORDER BY date");
        $expenses_stmt->execute([$summary_start_datetime, $summary_end_datetime]);
        $expenses_data = $expenses_stmt->fetchAll(PDO::FETCH_ASSOC);

        $total_expenses_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_expenses WHERE date BETWEEN ? AND ? AND description NOT LIKE 'مصاريف الكاش:%'");
        $total_expenses_stmt->execute([$summary_start_datetime, $summary_end_datetime]);
        $expenses_summary = $total_expenses_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

        $cash_expenses_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_expenses WHERE date BETWEEN ? AND ? AND description LIKE 'مصاريف الكاش:%'");
        $cash_expenses_stmt->execute([$summary_start_datetime, $summary_end_datetime]);
        $cash_expenses_summary = (float)($cash_expenses_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

        $total_net = $factories_net_total + $expenses_summary;
    } catch (PDOException $e) {
        $errors[] = "خطأ في جلب البيانات: " . $e->getMessage();
    }
}
require_once __DIR__ . '/../header.php';
?>

<main class="settings-container">
    <!-- Top Bar -->
    <div class="page-header no-print">
        <div>
            <h1 class="page-title"><i class="fas fa-chart-line"></i> <span>الملخص الشامل للإجماليات</span></h1>
            <p class="page-subtitle">
                الفترة من <strong><?php echo htmlspecialchars($summary_start_date); ?></strong> إلى <strong><?php echo htmlspecialchars($summary_end_date); ?></strong>
            </p>
        </div>
        <div class="top-actions">
            <a href="overall_summary_print.php?summary_start_date=<?php echo urlencode($summary_start_date); ?>&summary_end_date=<?php echo urlencode($summary_end_date); ?>" target="_blank" class="btn btn-primary">
                <i class="fas fa-file-invoice"></i> <span>تقرير الطباعة الرسمي</span>
            </a>
            <button onclick="window.print()" class="btn btn-secondary"><i class="fas fa-print"></i> <span>طباعة سريعة</span></button>
            <a href="overall_summary.php" class="btn btn-primary">
                <i class="fas fa-arrow-right"></i> <span>رجوع للاختيار</span>
            </a>
        </div>
    </div>

    <!-- Print Header -->
    <div class="print-header" style="text-align: center; margin-bottom: var(--space-4);">
        <?php if (!empty($factory_logo)): ?>
            <img src="<?php echo htmlspecialchars($factory_logo); ?>" class="print-logo" alt="شعار المصنع" style="max-height: 80px; margin-bottom: var(--space-2);">
        <?php endif; ?>
        <h3 style="white-space: pre-line; margin: 5px 0; color: var(--text-primary);"><?php echo nl2br(htmlspecialchars($factory_name)); ?></h3>
        <h4 style="color: var(--text-muted); margin: 10px 0;">الملخص الشامل من الفترة <?php echo htmlspecialchars($summary_start_date); ?> إلى <?php echo htmlspecialchars($summary_end_date); ?></h4>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger" style="margin-bottom: var(--space-4);">
            <i class="fas fa-exclamation-circle"></i>
            <div>
                <?php foreach ($errors as $error): ?>
                    <p style="margin: 0;"><?php echo htmlspecialchars($error); ?></p>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- KPI Grid -->
    <div class="stats-grid" style="margin-bottom: var(--space-6);">
        <div class="stat-card">
            <div class="stat-icon info">
                <i class="fas fa-warehouse"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">صافي المصانع</span>
                <span class="stat-value"><?php echo number_format($factories_net_total, 2); ?> <small>ج.م</small></span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon danger">
                <i class="fas fa-shopping-cart"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">إجمالي المصروفات اليومية (-)</span>
                <span class="stat-value" style="color: var(--danger);"><?php echo number_format($expenses_summary, 2); ?> <small>ج.م</small></span>
            </div>
        </div>

        <div class="stat-card highlight">
            <div class="stat-icon success">
                <i class="fas fa-balance-scale"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">الإجمالي الكلي</span>
                <span class="stat-value" style="color: var(--success);"><?php echo number_format($total_net, 2); ?> <small>ج.م</small></span>
            </div>
        </div>
    </div>

    <!-- Summary Table -->
    <div class="card" style="margin-bottom: var(--space-5);">
        <div class="card-header">
            <h2 class="card-title"><i class="fas fa-table"></i> كشف البيانات المالي</h2>
        </div>
        <div class="table-container">
            <table class="summary-table">
                <thead>
                    <tr>
                        <th><i class="fas fa-info-circle"></i> البند</th>
                        <th><i class="fas fa-coins"></i> المبلغ (جنيه)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><i class="fas fa-warehouse" style="color: var(--info, #3b82f6);"></i> صافي مستحقات المصانع</td>
                        <td style="font-weight: 700;"><?php echo number_format($factories_net_total, 2); ?> ج.م</td>
                    </tr>
                    <tr>
                        <td><i class="fas fa-shopping-cart" style="color: var(--danger);"></i> إجمالي المصروفات اليومية</td>
                        <td style="font-weight: 700; color: var(--danger);"><?php echo number_format($expenses_summary, 2); ?> ج.م</td>
                    </tr>
                    <tr style="background: rgba(16, 185, 129, 0.08);">
                        <td style="font-weight: 800; font-size: 1.15rem;"><i class="fas fa-balance-scale" style="color: var(--success);"></i> الإجمالي الكلي</td>
                        <td style="font-weight: 800; font-size: 1.25rem; color: var(--success);"><?php echo number_format($total_net, 2); ?> ج.م</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <h3 style="text-align: center; margin: 25px 0 10px 0; color: var(--primary-color);">اللهم زد وبارك ووسع بحلالك</h3>
    </div>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>

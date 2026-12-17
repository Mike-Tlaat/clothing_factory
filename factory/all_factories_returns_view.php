<?php
require_once __DIR__ . '/../config.php';

$summary_start_date = $_GET['summary_start_date'] ?? $_GET['start_date'] ?? $_POST['summary_start_date'] ?? date('Y-m-01');
$summary_end_date = $_GET['summary_end_date'] ?? $_GET['end_date'] ?? $_POST['summary_end_date'] ?? date('Y-m-d');
$sort_order = strtolower(trim($_GET['sort_order'] ?? $_POST['sort_order'] ?? 'desc'));

if (!in_array($sort_order, ['asc', 'desc'], true)) {
    $sort_order = 'desc';
}

$factories_summary = [];
$total_net = 0;
$total_discounts = 0;
$total_all_returns = 0;
$total_all_advances = 0;
$total_all_rewards = 0;

if ($summary_start_date && $summary_end_date) {
    try {
        $factories_stmt = $db->prepare("SELECT id, name FROM factories ORDER BY name");
        $factories_stmt->execute();
        $factories = $factories_stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($factories as $factory) {
            $returns_stmt = $db->prepare("
                SELECT COALESCE(SUM(quantity * price_per_unit), 0) as total
                FROM factory_returns
                WHERE factory_id = ? AND date BETWEEN ? AND ?
            ");
            $returns_stmt->execute([$factory['id'], $summary_start_date, $summary_end_date]);
            $total_returns = (float)($returns_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

            $rewards_stmt = $db->prepare("
                SELECT COALESCE(SUM(amount), 0) as total
                FROM factory_rewards
                WHERE factory_id = ? AND date BETWEEN ? AND ?
            ");
            $rewards_stmt->execute([$factory['id'], $summary_start_date, $summary_end_date]);
            $total_rewards_factory = (float)($rewards_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

            $advances_stmt = $db->prepare("
                SELECT
                    COALESCE(SUM(CASE WHEN type = 'thread' THEN thread_quantity * thread_price_per_kg ELSE 0 END), 0)
                    + COALESCE(SUM(CASE WHEN type = 'cash' THEN cash_amount ELSE 0 END), 0) as total
                FROM factory_advances
                WHERE factory_id = ? AND date BETWEEN ? AND ?
            ");
            $advances_stmt->execute([$factory['id'], $summary_start_date, $summary_end_date]);
            $total_advances = (float)($advances_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

            $discounts_stmt = $db->prepare("
                SELECT COALESCE(SUM(amount), 0) as total
                FROM factory_discounts
                WHERE factory_id = ? AND date BETWEEN ? AND ?
            ");
            $discounts_stmt->execute([$factory['id'], $summary_start_date, $summary_end_date]);
            $factory_discounts = (float)($discounts_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

            $net = ($total_returns + $total_rewards_factory) - ($total_advances + $factory_discounts);

            $factories_summary[] = [
                'id' => $factory['id'],
                'name' => $factory['name'],
                'total_returns' => $total_returns,
                'total_rewards' => $total_rewards_factory,
                'total_advances' => $total_advances,
                'total_discounts' => $factory_discounts,
                'net' => $net
            ];

            $total_net += $net;
            $total_discounts += $factory_discounts;
        }

        $total_all_returns = array_sum(array_column($factories_summary, 'total_returns'));
        $total_all_advances = array_sum(array_column($factories_summary, 'total_advances'));
        $total_all_rewards = array_sum(array_column($factories_summary, 'total_rewards'));

        usort($factories_summary, function ($a, $b) use ($sort_order) {
            $va = (float)($a['net'] ?? 0);
            $vb = (float)($b['net'] ?? 0);
            if ($va === $vb) {
                return strcmp((string)$a['name'], (string)$b['name']);
            }
            return $sort_order === 'asc' ? ($va <=> $vb) : ($vb <=> $va);
        });
    } catch (PDOException $e) {
        file_put_contents(__DIR__ . '/../debug.log', "خطأ في all_factories_returns_view.php: " . $e->getMessage() . "\n", FILE_APPEND);
    }
}

$print_url = 'factory_summary_print.php?' . http_build_query([
    'start_date' => $summary_start_date,
    'end_date' => $summary_end_date,
    'sort_order' => $sort_order
]);
require_once __DIR__ . '/../header.php';
?>

<main class="settings-container">
    <!-- Page Header & Action Bar -->
    <div class="page-header">
        <div>
            <h1 class="page-title">
                <i class="fas fa-chart-pie"></i> <span>كشف إجمالي الرجوع والملخص المالي لكل المصانع</span>
            </h1>
            <p class="page-subtitle">
                الفترة من <strong><?php echo htmlspecialchars($summary_start_date); ?></strong> إلى <strong><?php echo htmlspecialchars($summary_end_date); ?></strong>
            </p>
        </div>
        <div class="top-actions">
            <a href="<?php echo htmlspecialchars($print_url); ?>" class="btn btn-primary" target="_blank" rel="noopener">
                <i class="fas fa-print"></i> <span>طباعة التقرير</span>
            </a>
            <a href="all_factories_returns_summary.php" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> <span>رجوع لخيارات البحث</span>
            </a>
        </div>
    </div>

    <!-- Financial KPI Metric Cards -->
    <div class="stats-grid" style="margin-bottom: var(--space-6);">
        <div class="stat-card">
            <div class="stat-icon success">
                <i class="fas fa-undo"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">إجمالي الرجوع</span>
                <span class="stat-value"><?php echo number_format($total_all_returns ?? 0, 2); ?> <small>ج.م</small></span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon info">
                <i class="fas fa-hand-holding-usd"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">إجمالي السُلف</span>
                <span class="stat-value"><?php echo number_format($total_all_advances ?? 0, 2); ?> <small>ج.م</small></span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon danger">
                <i class="fas fa-cut"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">إجمالي الخصومات (-)</span>
                <span class="stat-value"><?php echo number_format($total_discounts, 2); ?> <small>ج.م</small></span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon warning">
                <i class="fas fa-gift"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">إجمالي المكافآت (+)</span>
                <span class="stat-value"><?php echo number_format($total_all_rewards ?? 0, 2); ?> <small>ج.م</small></span>
            </div>
        </div>

        <div class="stat-card highlight">
            <div class="stat-icon success">
                <i class="fas fa-coins"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">صافي المستحق الإجمالي</span>
                <span class="stat-value" style="color: var(--success);"><?php echo number_format($total_net, 2); ?> <small>ج.م</small></span>
            </div>
        </div>
    </div>

    <!-- Summary Table Card -->
    <div class="card" style="margin-bottom: var(--space-6);">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: var(--space-3);">
            <div>
                <h3 class="card-title">
                    <i class="fas fa-table"></i> بيان تفصيلي لكل مصنع
                </h3>
                <p class="card-desc" style="margin: 0;">
                    الفترة من <strong><?php echo htmlspecialchars($summary_start_date); ?></strong> إلى <strong><?php echo htmlspecialchars($summary_end_date); ?></strong>
                </p>
            </div>
            <span class="badge badge-primary">
                <?php echo count($factories_summary); ?> مصنع
            </span>
        </div>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th style="width: 50px; text-align: center;">#</th>
                        <th>المصنع</th>
                        <th>إجمالي الرجوع</th>
                        <th>إجمالي السُلف</th>
                        <th>إجمالي الخصومات</th>
                        <th>إجمالي المكافآت</th>
                        <th>صافي المستحق</th>
                        <th class="no-print" style="width: 120px;">الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($factories_summary)): ?>
                        <?php foreach ($factories_summary as $index => $summary): ?>
                            <tr>
                                <td style="text-align: center; color: var(--text-muted); font-size: 0.85rem;"><?php echo $index + 1; ?></td>
                                <td>
                                    <div style="font-weight: 700; color: var(--text-primary);"><?php echo htmlspecialchars($summary['name']); ?></div>
                                </td>
                                <td style="font-weight: 600; color: var(--success);">
                                    <?php echo number_format($summary['total_returns'], 2); ?>
                                </td>
                                <td style="color: var(--info);">
                                    <?php echo number_format($summary['total_advances'], 2); ?>
                                </td>
                                <td style="color: var(--danger);">
                                    <?php echo number_format($summary['total_discounts'], 2); ?>
                                </td>
                                <td style="color: var(--warning);">
                                    <?php echo number_format($summary['total_rewards'], 2); ?>
                                </td>
                                <td style="font-weight: 700; font-size: 1rem;">
                                    <?php if ($summary['net'] >= 0): ?>
                                        <span style="color: var(--success);"><?php echo number_format($summary['net'], 2); ?> ج.م</span>
                                    <?php else: ?>
                                        <span style="color: var(--danger);"><?php echo number_format($summary['net'], 2); ?> ج.م</span>
                                    <?php endif; ?>
                                </td>
                                <td class="no-print" style="text-align: center;">
                                    <a href="factory_returns.php?factory_id=<?php echo $summary['id']; ?>" class="btn btn-sm btn-secondary" title="عرض صفحة الرجوع للمصنع">
                                        <i class="fas fa-external-link-alt"></i> التفاصيل
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" style="text-align: center; padding: var(--space-6); color: var(--text-muted);">
                                <i class="fas fa-info-circle" style="font-size: 1.5rem; display: block; margin-bottom: 8px;"></i>
                                لا توجد بيانات مطابقة لهذه الفترة
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr class="summary-row">
                        <td colspan="2" style="text-align: right;">إجمالي كل المصانع</td>
                        <td style="color: var(--success);"><?php echo number_format($total_all_returns ?? 0, 2); ?></td>
                        <td style="color: var(--info);"><?php echo number_format($total_all_advances ?? 0, 2); ?></td>
                        <td style="color: var(--danger);"><?php echo number_format($total_discounts, 2); ?></td>
                        <td style="color: var(--warning);"><?php echo number_format($total_all_rewards ?? 0, 2); ?></td>
                        <td style="font-size: 1.1rem; color: var(--primary);"><?php echo number_format($total_net, 2); ?> ج.م</td>
                        <td class="no-print"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>

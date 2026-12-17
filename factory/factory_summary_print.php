<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
    $start_date = $_GET['start_date'] ?? '';
    $end_date = $_GET['end_date'] ?? '';
    $sort_order = strtolower(trim($_GET['sort_order'] ?? 'desc'));

    if (!in_array($sort_order, ['asc', 'desc'], true)) {
        $sort_order = 'desc';
    }

    if (!$start_date || !$end_date) {
        throw new Exception("التواريخ غير موجودة.");
    }

    $factory_name = getFactoryName();
    $factory_logo = getFactoryLogo();

    $factories_stmt = $db->prepare("SELECT id, name FROM factories ORDER BY name");
    $factories_stmt->execute();
    $factories = $factories_stmt->fetchAll(PDO::FETCH_ASSOC);

    $factories_summary = [];
    $total_returns_all = 0;
    $total_advances_all = 0;
    $total_discounts_all = 0;
    $total_rewards_all = 0;
    $total_net = 0;

    foreach ($factories as $factory) {
        $returns_stmt = $db->prepare("
            SELECT COALESCE(SUM(quantity * price_per_unit), 0) as total
            FROM factory_returns
            WHERE factory_id = ? AND date BETWEEN ? AND ?
        ");
        $returns_stmt->execute([$factory['id'], $start_date, $end_date]);
        $total_returns = (float)($returns_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

        $rewards_stmt = $db->prepare("
            SELECT COALESCE(SUM(amount), 0) as total
            FROM factory_rewards
            WHERE factory_id = ? AND date BETWEEN ? AND ?
        ");
        $rewards_stmt->execute([$factory['id'], $start_date, $end_date]);
        $total_rewards_factory = (float)($rewards_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

        $advances_stmt = $db->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN type = 'thread' THEN thread_quantity * thread_price_per_kg ELSE 0 END), 0)
                + COALESCE(SUM(CASE WHEN type = 'cash' THEN cash_amount ELSE 0 END), 0) as total
            FROM factory_advances
            WHERE factory_id = ? AND date BETWEEN ? AND ?
        ");
        $advances_stmt->execute([$factory['id'], $start_date, $end_date]);
        $total_advances = (float)($advances_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

        $discounts_stmt = $db->prepare("
            SELECT COALESCE(SUM(amount), 0) as total
            FROM factory_discounts
            WHERE factory_id = ? AND date BETWEEN ? AND ?
        ");
        $discounts_stmt->execute([$factory['id'], $start_date, $end_date]);
        $total_discounts_factory = (float)($discounts_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

        $net = ($total_returns + $total_rewards_factory) - ($total_advances + $total_discounts_factory);

        $factories_summary[] = [
            'name' => $factory['name'],
            'total_returns' => $total_returns,
            'total_advances' => $total_advances,
            'total_discounts' => $total_discounts_factory,
            'total_rewards' => $total_rewards_factory,
            'net' => $net
        ];

        $total_returns_all += $total_returns;
        $total_advances_all += $total_advances;
        $total_discounts_all += $total_discounts_factory;
        $total_rewards_all += $total_rewards_factory;
        $total_net += $net;
    }

    usort($factories_summary, function ($a, $b) use ($sort_order) {
        $va = (float)($a['net'] ?? 0);
        $vb = (float)($b['net'] ?? 0);
        if ($va === $vb) {
            return strcmp((string)$a['name'], (string)$b['name']);
        }
        return $sort_order === 'asc' ? ($va <=> $vb) : ($vb <=> $va);
    });
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في factory_summary_print.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}
?>

<div class="settings-container print-landscape" style="max-width: 1200px; margin: 0 auto; padding: var(--spacing-xl) var(--spacing-md);">

    <?php if (isset($error)): ?>
        <div class="alert alert-danger" style="margin-bottom: var(--spacing-lg); padding: var(--spacing-md); border-radius: var(--border-radius-md); background: rgba(239, 68, 68, 0.1); border: 1px solid #ef4444; color: #ef4444; display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-exclamation-circle"></i>
            <span><?php echo htmlspecialchars($error); ?></span>
        </div>
    <?php else: ?>

        <!-- Action Bar (Screen Only) -->
        <div class="no-print" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: var(--spacing-lg); flex-wrap: wrap; gap: 12px;">
            <a href="all_factories_returns_summary.php?start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>&sort_order=<?php echo urlencode($sort_order); ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> رجوع لملخص المصانع
            </a>
            <button onclick="window.print()" class="btn btn-primary">
                <i class="fas fa-print"></i> طباعة التقرير (Landscape)
            </button>
        </div>

        <!-- Print Header -->
        <?php
        $meta = [
            'الفترة' => "من {$start_date} إلى {$end_date}",
            'عدد المصانع' => count($factories_summary) . ' مصنع',
            'الترتيب' => $sort_order === 'asc' ? 'الصافي تصاعدياً' : 'الصافي تنازلياً',
            'تاريخ الإصدار' => date('Y-m-d')
        ];
        echo renderPrintDocumentHeader(
            'إجمالي الرجوع والمستحقات لكل المصانع',
            $meta,
            'تقرير مالي شامل يوضح حركات الرجوع والسُلف والخصومات والمكافآت وصافي المستحقات',
            ['logo_url' => getFactoryLogoUrl($ASSET_BASE ?? '')]
        );
        ?>

        <!-- KPIs Summary Bar -->
        <div class="print-kpi-grid" style="margin-bottom: var(--spacing-xl);">
            <div class="print-kpi-cell">
                <span class="label">إجمالي الرجوع</span>
                <span class="val text-brand"><?php echo number_format($total_returns_all, 2); ?> ج.م</span>
            </div>
            <div class="print-kpi-cell">
                <span class="label">إجمالي السُلف</span>
                <span class="val text-danger"><?php echo number_format($total_advances_all, 2); ?> ج.م</span>
            </div>
            <div class="print-kpi-cell">
                <span class="label">إجمالي الخصومات</span>
                <span class="val text-danger"><?php echo number_format($total_discounts_all, 2); ?> ج.م</span>
            </div>
            <div class="print-kpi-cell">
                <span class="label">إجمالي المكافآت</span>
                <span class="val text-success"><?php echo number_format($total_rewards_all, 2); ?> ج.م</span>
            </div>
            <div class="print-kpi-cell highlight">
                <span class="label">إجمالي الصافي العام</span>
                <span class="val"><?php echo number_format($total_net, 2); ?> ج.م</span>
            </div>
        </div>

        <!-- Summary Table Card -->
        <div class="card" style="margin-bottom: var(--spacing-xl); background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: var(--border-radius-lg, 12px); box-shadow: var(--shadow-sm); overflow: hidden;">
            <div class="card-header" style="padding: var(--spacing-md) var(--spacing-lg); background: var(--bg-subtle); border-bottom: 1px solid var(--border-color); display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-list-ol" style="color: var(--primary-color);"></i>
                <h3 style="margin: 0; font-size: 1.1rem; font-weight: 600; color: var(--text-color);">جدول تفصيل المصانع</h3>
            </div>
            <div class="table-container" style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; text-align: right;">
                    <thead>
                        <tr style="background: var(--bg-subtle); border-bottom: 2px solid var(--border-color);">
                            <th style="padding: 12px 14px; width: 60px; font-weight: 600; color: var(--text-muted);"><i class="fas fa-hashtag"></i> #</th>
                            <th style="padding: 12px 14px; font-weight: 600; color: var(--text-color);"><i class="fas fa-building"></i> اسم المصنع</th>
                            <th style="padding: 12px 14px; font-weight: 600; color: var(--text-color);"><i class="fas fa-undo"></i> إجمالي الرجوع</th>
                            <th style="padding: 12px 14px; font-weight: 600; color: var(--text-color);"><i class="fas fa-hand-holding-usd"></i> إجمالي السُلف</th>
                            <th style="padding: 12px 14px; font-weight: 600; color: var(--text-color);"><i class="fas fa-cut"></i> الخصومات</th>
                            <th style="padding: 12px 14px; font-weight: 600; color: var(--text-color);"><i class="fas fa-gift"></i> المكافآت</th>
                            <th style="padding: 12px 14px; font-weight: 700; color: var(--primary-color);"><i class="fas fa-wallet"></i> الصافي المستحق</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($factories_summary)): ?>
                            <?php foreach ($factories_summary as $index => $summary): ?>
                                <tr style="border-bottom: 1px solid var(--border-color);">
                                    <td style="padding: 12px 14px; color: var(--text-muted);"><?php echo $index + 1; ?></td>
                                    <td style="padding: 12px 14px; font-weight: 600; color: var(--text-color);"><?php echo htmlspecialchars($summary['name']); ?></td>
                                    <td style="padding: 12px 14px; font-family: monospace; font-weight: 600; color: #16a34a;"><?php echo number_format($summary['total_returns'], 2); ?> ج.م</td>
                                    <td style="padding: 12px 14px; font-family: monospace; color: #d97706;"><?php echo number_format($summary['total_advances'], 2); ?> ج.م</td>
                                    <td style="padding: 12px 14px; font-family: monospace; color: #dc2626;"><?php echo number_format($summary['total_discounts'], 2); ?> ج.م</td>
                                    <td style="padding: 12px 14px; font-family: monospace; color: #9333ea;"><?php echo number_format($summary['total_rewards'], 2); ?> ج.م</td>
                                    <td style="padding: 12px 14px; font-family: monospace; font-weight: 700; font-size: 1.05rem;">
                                        <span style="color: <?php echo $summary['net'] >= 0 ? 'var(--primary-color)' : '#dc2626'; ?>;">
                                            <?php echo number_format($summary['net'], 2); ?> ج.م
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" style="padding: 24px; text-align: center; color: var(--text-muted);">
                                    لا توجد بيانات مطابقة لهذه الفترة
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr style="background: var(--bg-subtle); font-weight: 700; border-top: 2px solid var(--border-color);">
                            <td colspan="2" style="padding: 14px; font-weight: 700; color: var(--text-color);">الإجمالي الكلي العام</td>
                            <td style="padding: 14px; font-family: monospace; color: #16a34a;"><?php echo number_format($total_returns_all, 2); ?> ج.م</td>
                            <td style="padding: 14px; font-family: monospace; color: #d97706;"><?php echo number_format($total_advances_all, 2); ?> ج.م</td>
                            <td style="padding: 14px; font-family: monospace; color: #dc2626;"><?php echo number_format($total_discounts_all, 2); ?> ج.م</td>
                            <td style="padding: 14px; font-family: monospace; color: #9333ea;"><?php echo number_format($total_rewards_all, 2); ?> ج.م</td>
                            <td style="padding: 14px; font-family: monospace; font-size: 1.15rem; color: var(--primary-color);"><?php echo number_format($total_net, 2); ?> ج.م</td>
                        </tr>
                    </tfoot>
                </table>
        <div class="print-signatures-block" style="margin-top: 32px;">
            <div class="print-sig-col">
                <div class="sig-title">إعداد ومراجعة الحسابات</div>
                <div class="sig-line"></div>
            </div>
            <div class="print-sig-col">
                <div class="sig-title">المراجع المالي العام</div>
                <div class="sig-line"></div>
            </div>
            <div class="print-sig-col">
                <div class="sig-title">اعتماد المدير العام</div>
                <div class="sig-line"></div>
            </div>
        </div>

        <script src="<?php echo $ASSET_BASE; ?>js/factory_summary_print.js"></script>
    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../footer.php'; ?>

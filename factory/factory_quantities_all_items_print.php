<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$factory_name = getFactoryName();
$factory_logo = getFactoryLogo();

$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$sort_order = strtolower(trim($_GET['sort_order'] ?? 'desc'));

if (!in_array($sort_order, ['asc', 'desc'], true)) {
    $sort_order = 'desc';
}

$error = null;
$groups_totals = [];

try {
    if (!$date_from || !$date_to) {
        throw new Exception('من فضلك اختر الفترة الزمنية (من تاريخ - إلى تاريخ).');
    }
    if ($date_from > $date_to) {
        throw new Exception('تاريخ (من) يجب أن يكون قبل تاريخ (إلى).');
    }

    $stmt = $db->prepare(
        "SELECT SUBSTRING_INDEX(TRIM(r.item_name), ' ', 1) AS group_name,
                                SUM(r.quantity) AS total_quantity,
                                SUM(r.quantity * r.price_per_unit) AS total_amount
         FROM factory_returns r
         WHERE r.item_name IS NOT NULL
           AND TRIM(r.item_name) <> ''
           AND r.date BETWEEN ? AND ?
         GROUP BY group_name
         ORDER BY group_name"
    );
    $stmt->execute([$date_from, $date_to]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {
        $groupName = trim((string)($row['group_name'] ?? ''));
        if ($groupName === '') continue;
        $groups_totals[$groupName] = [
            'qty' => (float)($row['total_quantity'] ?? 0),
            'amount' => (float)($row['total_amount'] ?? 0),
        ];
    }

    $grand_total_qty = 0.0;
    $grand_total_amount = 0.0;
    foreach ($groups_totals as $t) {
        $grand_total_qty += (float)($t['qty'] ?? 0);
        $grand_total_amount += (float)($t['amount'] ?? 0);
    }

    $orderedGroupNames = array_keys($groups_totals);
    usort($orderedGroupNames, function($a, $b) use ($groups_totals, $sort_order) {
        $va = (float)($groups_totals[$a]['amount'] ?? 0);
        $vb = (float)($groups_totals[$b]['amount'] ?? 0);
        if ($va === $vb) return strcmp($a, $b);
        return $sort_order === 'asc' ? ($va <=> $vb) : ($vb <=> $va);
    });
} catch (Exception $e) {
    $error = $e->getMessage();
}
?>

<div class="settings-container" style="max-width: 900px; margin: 0 auto; padding: var(--spacing-xl) var(--spacing-md);">

    <?php if ($error): ?>
        <div class="alert alert-danger" style="margin-bottom: var(--spacing-lg); padding: var(--spacing-md); border-radius: var(--border-radius-md); background: rgba(239, 68, 68, 0.1); border: 1px solid #ef4444; color: #ef4444; display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-exclamation-circle"></i>
            <span><?php echo htmlspecialchars($error); ?></span>
        </div>
    <?php else: ?>

        <!-- Action Bar (Screen Only) -->
        <div class="no-print" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: var(--spacing-lg); flex-wrap: wrap; gap: 12px;">
            <a href="factory_quantities_all_items.php?date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>&sort_order=<?php echo urlencode($sort_order); ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> رجوع لإجماليات الأصناف
            </a>
            <button onclick="window.print()" class="btn btn-primary">
                <i class="fas fa-print"></i> طباعة التقرير
            </button>
        </div>

        <!-- Print Header -->
        <?php
        $meta = [
            'الفترة' => "من {$date_from} إلى {$date_to}",
            'عدد المجموعات' => count($orderedGroupNames) . ' مجموعة',
            'الترتيب' => $sort_order === 'asc' ? 'تصاعدي حسب القيمة' : 'تنازلي حسب القيمة',
            'تاريخ الإصدار' => date('Y-m-d')
        ];
        echo renderPrintDocumentHeader(
            'إجمالي كميات وقيم الأصناف',
            $meta,
            'تحليل مالي وإحصائي لحركات وارد الأصناف مجمعة حسب تصنيف الصنف',
            ['logo_url' => getFactoryLogoUrl($ASSET_BASE ?? '')]
        );
        ?>

        <!-- KPI Summary Cards -->
        <div class="print-kpi-grid" style="margin-bottom: var(--spacing-xl);">
            <div class="print-kpi-cell">
                <span class="label">عدد مجموعات الأصناف</span>
                <span class="val text-brand"><?php echo count($orderedGroupNames); ?></span>
            </div>
            <div class="print-kpi-cell">
                <span class="label">إجمالي عدد القطع</span>
                <span class="val text-brand"><?php echo number_format($grand_total_qty, 0); ?> قطعة</span>
            </div>
            <div class="print-kpi-cell highlight">
                <span class="label">إجمالي القيمة المالية</span>
                <span class="val"><?php echo number_format($grand_total_amount, 2); ?> ج.م</span>
            </div>
        </div>

        <!-- Table Card -->
        <div class="card" style="margin-bottom: var(--spacing-xl); background: var(--card-bg, #fff); border: 1px solid var(--border-color, #e2e8f0); border-radius: var(--border-radius-lg, 12px); box-shadow: var(--shadow-sm); overflow: hidden;">
            <div class="card-header" style="padding: var(--spacing-md) var(--spacing-lg); background: var(--bg-subtle, #f8fafc); border-bottom: 1px solid var(--border-color, #e2e8f0); display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-table" style="color: var(--primary-color);"></i>
                <h3 style="margin: 0; font-size: 1.1rem; font-weight: 600; color: var(--text-color);">جدول إجماليات المجموعات</h3>
            </div>
            <div class="table-container" style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; text-align: right;">
                    <thead>
                        <tr style="background: var(--bg-subtle, #f8fafc); border-bottom: 2px solid var(--border-color, #e2e8f0);">
                            <th style="padding: 12px 16px; width: 60px; font-weight: 600; color: var(--text-muted);"><i class="fas fa-hashtag"></i> #</th>
                            <th style="padding: 12px 16px; font-weight: 600; color: var(--text-color);"><i class="fas fa-layer-group"></i> مجموعة الصنف (أول كلمة)</th>
                            <th style="padding: 12px 16px; font-weight: 600; color: var(--text-color);"><i class="fas fa-boxes"></i> الإجمالي (كمية)</th>
                            <th style="padding: 12px 16px; font-weight: 600; color: var(--text-color);"><i class="fas fa-money-bill-wave"></i> الإجمالي (جنيه)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($groups_totals)): ?>
                            <tr>
                                <td colspan="4" style="padding: 24px; text-align: center; color: var(--text-muted);">
                                    لا توجد بيانات للفترة المختارة
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($orderedGroupNames as $index => $group): ?>
                                <tr style="border-bottom: 1px solid var(--border-color, #e2e8f0);">
                                    <td style="padding: 12px 16px; color: var(--text-muted);"><?php echo $index + 1; ?></td>
                                    <td style="padding: 12px 16px; font-weight: 700; color: var(--text-color);">
                                        <span class="badge" style="padding: 4px 10px; border-radius: 6px; background: rgba(79, 70, 229, 0.1); color: var(--primary-color); font-size: 0.95rem;">
                                            <?php echo htmlspecialchars($group); ?>
                                        </span>
                                    </td>
                                    <td style="padding: 12px 16px; font-family: monospace; font-weight: 600; color: #2563eb;">
                                        <?php echo number_format((float)($groups_totals[$group]['qty'] ?? 0), 2); ?>
                                    </td>
                                    <td style="padding: 12px 16px; font-family: monospace; font-weight: 700; color: #16a34a; font-size: 1.05rem;">
                                        <?php echo number_format((float)($groups_totals[$group]['amount'] ?? 0), 2); ?> ج.م
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr style="background: var(--bg-subtle, #f8fafc); font-weight: 700; border-top: 2px solid var(--border-color, #e2e8f0);">
                            <td colspan="2" style="padding: 14px 16px; font-weight: 700; color: var(--text-color); font-size: 1.05rem;">إجمالي كل الإجماليات</td>
                            <td style="padding: 14px 16px; font-family: monospace; font-size: 1.15rem; color: #2563eb; font-weight: 800;">
                                <?php echo number_format((float)$grand_total_qty, 2); ?>
                            </td>
                            <td style="padding: 14px 16px; font-family: monospace; font-size: 1.2rem; color: #16a34a; font-weight: 800;">
                                <?php echo number_format((float)$grand_total_amount, 2); ?> ج.م
                            </td>
                        </tr>
                    </tfoot>
                </table>
        <div class="print-signatures-block" style="margin-top: 32px;">
            <div class="print-sig-col">
                <div class="sig-title">مسؤول مراقبة الإنتاج</div>
                <div class="sig-line"></div>
            </div>
            <div class="print-sig-col">
                <div class="sig-title">المحاسب المالي</div>
                <div class="sig-line"></div>
            </div>
            <div class="print-sig-col">
                <div class="sig-title">اعتماد المدير العام</div>
                <div class="sig-line"></div>
            </div>
        </div>

        <script src="<?php echo $ASSET_BASE; ?>js/factory_quantities_all_items_print.js"></script>
    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../footer.php'; ?>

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
$factories = [];
$results = null;
$title = 'كل الأصناف (تجميع حسب أول كلمة) لكل المصانع';

try {
    $stmt = $db->query("SELECT id, name FROM factories ORDER BY name");
    $factories = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$date_from || !$date_to) {
        throw new Exception('من فضلك اختر الفترة الزمنية (من تاريخ - إلى تاريخ).');
    }

    if ($date_from > $date_to) {
        throw new Exception('تاريخ (من) يجب أن يكون قبل تاريخ (إلى).');
    }

    $stmt = $db->prepare(
        "SELECT SUBSTRING_INDEX(TRIM(r.item_name), ' ', 1) AS group_name,
                r.factory_id,
                                SUM(r.quantity) AS total_quantity,
                                SUM(r.quantity * r.price_per_unit) AS total_amount
         FROM factory_returns r
         WHERE r.item_name IS NOT NULL
           AND TRIM(r.item_name) <> ''
           AND r.date BETWEEN ? AND ?
         GROUP BY group_name, r.factory_id
         ORDER BY group_name"
    );
    $stmt->execute([$date_from, $date_to]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $groups_map = [];
    $groups_totals = [];
    foreach ($rows as $row) {
        $groupName = trim((string)($row['group_name'] ?? ''));
        if ($groupName === '') {
            continue;
        }

        $factory_id = (int)$row['factory_id'];
        $qty = (float)$row['total_quantity'];

        $amount = (float)($row['total_amount'] ?? 0);

        if (!isset($groups_map[$groupName])) {
            $groups_map[$groupName] = [];
        }
        if (!isset($groups_map[$groupName][$factory_id])) {
            $groups_map[$groupName][$factory_id] = ['qty' => 0.0, 'amount' => 0.0];
        }
        $groups_map[$groupName][$factory_id]['qty'] += $qty;
        $groups_map[$groupName][$factory_id]['amount'] += $amount;

        if (!isset($groups_totals[$groupName])) {
            $groups_totals[$groupName] = ['qty' => 0.0, 'amount' => 0.0];
        }
        $groups_totals[$groupName]['qty'] += $qty;
        $groups_totals[$groupName]['amount'] += $amount;
    }

    $results = [
        'date_from' => $date_from,
        'date_to' => $date_to,
        'groups_map' => $groups_map,
        'groups_totals' => $groups_totals,
        'sort_order' => $sort_order,
    ];

    // حساب إجمالي كل الإجماليات (مجموع كل الأصناف)
    $grand_total_qty = 0.0;
    $grand_total_amount = 0.0;
    foreach ($groups_totals as $totals) {
        $grand_total_qty += (float)($totals['qty'] ?? 0);
        $grand_total_amount += (float)($totals['amount'] ?? 0);
    }
    $results['grand_total_all_groups_qty'] = $grand_total_qty;
    $results['grand_total_all_groups_amount'] = $grand_total_amount;

    $title = "كل الأصناف (تجميع حسب أول كلمة) لكل المصانع من {$date_from} إلى {$date_to}";
} catch (Exception $e) {
    $error = $e->getMessage();
}
?>

<div class="settings-container" style="max-width: 1400px; margin: 0 auto; padding: var(--spacing-xl) var(--spacing-md);">
    <!-- Print Header -->
    <img src="<?php echo htmlspecialchars($factory_logo); ?>" class="print-logo" alt="شعار المصنع">
    <h3 class="print-factory-name"><i class="fas fa-industry"></i> <?php echo nl2br(htmlspecialchars($factory_name)); ?></h3>

    <!-- Page Header -->
    <div class="page-header no-print" style="margin-bottom: var(--spacing-xl);">
        <div class="page-title-wrap">
            <h1 class="page-title" style="display: flex; align-items: center; gap: 10px; margin: 0 0 6px 0; font-size: 1.6rem; font-weight: 700; color: var(--text-color);">
                <i class="fas fa-layer-group" style="color: var(--primary-color);"></i> <?php echo htmlspecialchars($title); ?>
            </h1>
            <p class="page-subtitle" style="margin: 0; color: var(--text-muted); font-size: 0.95rem;">
                تجميع أصناف الرجوع لجميع المصانع حسب تصنيف أول كلمة مع بيان الكميات والقيمة الإجمالية
            </p>
        </div>
        <div class="top-actions" style="display: flex; gap: var(--spacing-sm); align-items: center; flex-wrap: wrap;">
            <a class="btn btn-primary" href="javascript:window.print()">
                <i class="fas fa-print"></i> طباعة الصفحة
            </a>
            <a class="btn btn-secondary" href="factory_quantities_all_items_print.php?date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>&sort_order=<?php echo urlencode($sort_order); ?>" target="_blank">
                <i class="fas fa-file-invoice"></i> طباعة الإجماليات
            </a>
            <a class="btn btn-secondary" href="factory_quantities_details.php?date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>&sort_order=<?php echo urlencode($sort_order); ?>">
                <i class="fas fa-search"></i> بحث صنف مفصل
            </a>
            <a class="btn btn-secondary" href="factories_index.php">
                <i class="fas fa-arrow-right"></i> دليل المصانع
            </a>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger" style="margin-bottom: var(--spacing-lg); padding: var(--spacing-md); border-radius: var(--border-radius-md); background: rgba(239, 68, 68, 0.1); border: 1px solid #ef4444; color: #ef4444; display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-exclamation-triangle"></i>
            <span><?php echo htmlspecialchars($error); ?></span>
        </div>
    <?php endif; ?>

    <!-- Filter Card -->
    <div class="card no-print" style="margin-bottom: var(--spacing-xl);">
        <div class="card-header" style="padding: var(--spacing-md) var(--spacing-lg); border-bottom: 1px solid var(--border-color); display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-calendar-alt" style="color: var(--primary-color);"></i>
            <h3 class="card-title" style="margin: 0; font-size: 1.1rem; font-weight: 600;">تحديد الفترة الزمنية وخيارات الترتيب (من جدول الرجوع)</h3>
        </div>
        <div class="card-body" style="padding: var(--spacing-lg);">
            <form method="get" action="factory_quantities_all_items.php">
                <div class="form-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: var(--spacing-md); align-items: end;">
                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="date_from" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-calendar-day" style="color: var(--primary-color);"></i> من تاريخ
                        </label>
                        <input id="date_from" type="date" name="date_from" value="<?php echo htmlspecialchars($date_from); ?>" required class="form-control">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="date_to" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-calendar-day" style="color: var(--primary-color);"></i> إلى تاريخ
                        </label>
                        <input id="date_to" type="date" name="date_to" value="<?php echo htmlspecialchars($date_to); ?>" required class="form-control">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="sort_order" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-sort-amount-down" style="color: var(--primary-color);"></i> ترتيب حسب القيمة المالية
                        </label>
                        <select id="sort_order" name="sort_order" class="form-control">
                            <option value="desc" <?php echo $sort_order === 'desc' ? 'selected' : ''; ?>>الأعلى قيمة أولاً</option>
                            <option value="asc" <?php echo $sort_order === 'asc' ? 'selected' : ''; ?>>الأقل قيمة أولاً</option>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <button type="submit" class="btn btn-primary" style="width: 100%; height: 42px;">
                            <i class="fas fa-search"></i> عرض التقرير
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <?php if (!$error && $results): ?>
        <?php if (empty($results['groups_map'])): ?>
            <div class="alert alert-info" style="padding: var(--spacing-xl); text-align: center; border-radius: var(--border-radius-md); background: rgba(59, 130, 246, 0.1); border: 1px solid #3b82f6; color: var(--primary-color);">
                <i class="fas fa-info-circle" style="font-size: 2rem; display: block; margin-bottom: var(--spacing-sm);"></i>
                <div style="font-weight: 600; font-size: 1.1rem;">لا توجد أصناف مسجلة داخل الفترة المختارة.</div>
            </div>
        <?php else: ?>
            <?php
                $orderedGroupNames = array_keys($results['groups_totals']);
                usort($orderedGroupNames, function($a, $b) use ($results, $sort_order) {
                    $va = (float)($results['groups_totals'][$a]['amount'] ?? 0);
                    $vb = (float)($results['groups_totals'][$b]['amount'] ?? 0);
                    if ($va === $vb) {
                        return strcmp($a, $b);
                    }
                    return $sort_order === 'asc' ? ($va <=> $vb) : ($vb <=> $va);
                });
            ?>

            <!-- High Level KPI Summary Cards -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: var(--spacing-md); margin-bottom: var(--spacing-xl);">
                <div class="card" style="padding: var(--spacing-lg); border-right: 4px solid var(--primary-color);">
                    <div style="font-size: 0.85rem; color: var(--text-muted); font-weight: 600; margin-bottom: 6px;">
                        <i class="fas fa-boxes" style="color: var(--primary-color);"></i> إجمالي عدد القطع
                    </div>
                    <div style="font-size: 1.6rem; font-weight: 800; font-family: monospace; color: var(--text-color);">
                        <?php echo number_format((float)($results['grand_total_all_groups_qty'] ?? 0)); ?> <span style="font-size: 0.9rem; font-weight: normal; color: var(--text-muted);">قطعة</span>
                    </div>
                </div>

                <div class="card" style="padding: var(--spacing-lg); border-right: 4px solid #10b981;">
                    <div style="font-size: 0.85rem; color: var(--text-muted); font-weight: 600; margin-bottom: 6px;">
                        <i class="fas fa-pound-sign" style="color: #10b981;"></i> إجمالي القيمة المالية
                    </div>
                    <div style="font-size: 1.6rem; font-weight: 800; font-family: monospace; color: #10b981;">
                        <?php echo number_format((float)($results['grand_total_all_groups_amount'] ?? 0), 2); ?> <span style="font-size: 0.9rem; font-weight: normal; color: var(--text-muted);">جنيه</span>
                    </div>
                </div>

                <div class="card" style="padding: var(--spacing-lg); border-right: 4px solid #8b5cf6;">
                    <div style="font-size: 0.85rem; color: var(--text-muted); font-weight: 600; margin-bottom: 6px;">
                        <i class="fas fa-tags" style="color: #8b5cf6;"></i> إجمالي مجموعات الأصناف
                    </div>
                    <div style="font-size: 1.6rem; font-weight: 800; font-family: monospace; color: var(--text-color);">
                        <?php echo count($orderedGroupNames); ?> <span style="font-size: 0.9rem; font-weight: normal; color: var(--text-muted);">مجموعة</span>
                    </div>
                </div>
            </div>

            <!-- Grand Totals Overview Table Card -->
            <div class="card" style="margin-bottom: var(--spacing-xl);">
                <div class="card-header" style="padding: var(--spacing-md) var(--spacing-lg); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: var(--spacing-sm);">
                    <div>
                        <h3 class="card-title" style="margin: 0; font-size: 1.15rem; font-weight: 600;">
                            <i class="fas fa-list-ol" style="color: var(--primary-color);"></i> إجمالي كل المصانع مجمعة حسب أول كلمة
                        </h3>
                        <p class="card-desc" style="margin: 4px 0 0 0; font-size: 0.85rem; color: var(--text-muted);">
                            ملخص إجمالي الكميات والقيم لكل تصنيف عبر كافة المصانع
                        </p>
                    </div>
                </div>
                <div class="table-container" style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse;">
                        <thead>
                            <tr>
                                <th style="width: 50px; text-align: center;">#</th>
                                <th>تصنيف الصنف (أول كلمة)</th>
                                <th style="text-align: right;">إجمالي الكمية (قطعة)</th>
                                <th style="text-align: right;">إجمالي القيمة (جنيه)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orderedGroupNames as $idx => $groupName): ?>
                                <tr>
                                    <td style="text-align: center; color: var(--text-muted); font-size: 0.85rem;"><?php echo $idx + 1; ?></td>
                                    <td>
                                        <div style="font-weight: 600; color: var(--text-color); display: flex; align-items: center; gap: 8px;">
                                            <i class="fas fa-tag" style="color: var(--primary-color); font-size: 0.8rem;"></i>
                                            <?php echo htmlspecialchars($groupName); ?>
                                        </div>
                                    </td>
                                    <td style="text-align: right; font-family: monospace; font-weight: 600;">
                                        <?php echo number_format((float)($results['groups_totals'][$groupName]['qty'] ?? 0)); ?>
                                    </td>
                                    <td style="text-align: right; font-family: monospace; font-weight: 700; color: #10b981;">
                                        <?php echo number_format((float)($results['groups_totals'][$groupName]['amount'] ?? 0), 2); ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr style="background: var(--bg-surface-elevated, var(--bg-surface)); font-weight: 700;">
                                <td colspan="2" style="text-align: right; padding: var(--spacing-md);">إجمالي كل المجموعات</td>
                                <td style="text-align: right; font-family: monospace; font-size: 1.05rem; padding: var(--spacing-md);"><?php echo number_format((float)($results['grand_total_all_groups_qty'] ?? 0)); ?></td>
                                <td style="text-align: right; font-family: monospace; font-size: 1.15rem; color: #10b981; padding: var(--spacing-md);"><?php echo number_format((float)($results['grand_total_all_groups_amount'] ?? 0), 2); ?> جنيه</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- Detailed Breakdowns per Group -->
            <div style="margin-bottom: var(--spacing-md);">
                <h3 style="font-size: 1.25rem; font-weight: 700; color: var(--text-color); margin: 0 0 6px 0; display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-sitemap" style="color: var(--primary-color);"></i> تفاصيل توزيع الكميات على المصانع لكل مجموعة
                </h3>
                <p style="margin: 0; color: var(--text-muted); font-size: 0.9rem;">
                    جدول تفصيلي لكل صنف يوضح نصيب كل مصنع من الكمية والقيمة المسجلة
                </p>
            </div>

            <div style="display: flex; flex-direction: column; gap: var(--spacing-lg);">
                <?php foreach ($orderedGroupNames as $groupName): ?>
                    <?php $qtyByFactory = $results['groups_map'][$groupName] ?? []; ?>
                    <div class="card">
                        <div class="card-header" style="padding: var(--spacing-md) var(--spacing-lg); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: var(--spacing-sm);">
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <div style="width: 36px; height: 36px; border-radius: 8px; background: rgba(var(--primary-rgb, 59, 130, 246), 0.1); display: flex; align-items: center; justify-content: center; color: var(--primary-color); font-size: 1.1rem;">
                                    <i class="fas fa-tshirt"></i>
                                </div>
                                <h3 class="card-title" style="margin: 0; font-size: 1.15rem; font-weight: 700;">
                                    <?php echo htmlspecialchars($groupName); ?>
                                </h3>
                            </div>
                            <div style="display: flex; gap: var(--spacing-sm); align-items: center;">
                                <span class="badge" style="background: rgba(59, 130, 246, 0.1); color: var(--primary-color); font-weight: 600; padding: 4px 10px; border-radius: 20px;">
                                    الكمية: <?php echo number_format((float)($results['groups_totals'][$groupName]['qty'] ?? 0)); ?>
                                </span>
                                <span class="badge" style="background: rgba(16, 185, 129, 0.1); color: #10b981; font-weight: 700; padding: 4px 10px; border-radius: 20px;">
                                    القيمة: <?php echo number_format((float)($results['groups_totals'][$groupName]['amount'] ?? 0), 2); ?> جنيه
                                </span>
                            </div>
                        </div>

                        <div class="table-container" style="overflow-x: auto;">
                            <table style="width: 100%; border-collapse: collapse;">
                                <thead>
                                    <tr>
                                        <th>المصنع</th>
                                        <th style="text-align: right;">الكمية خلال الفترة</th>
                                        <th style="text-align: right;">الإجمالي (جنيه)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                        $factoryRows = [];
                                        foreach ($factories as $factory) {
                                            $fid = (int)$factory['id'];
                                            $qty = (float)($qtyByFactory[$fid]['qty'] ?? 0);
                                            $amount = (float)($qtyByFactory[$fid]['amount'] ?? 0);
                                            if (abs($qty) < 0.0000001 && abs($amount) < 0.0000001) {
                                                continue;
                                            }
                                            $factoryRows[] = [
                                                'name' => (string)$factory['name'],
                                                'qty' => $qty,
                                                'amount' => $amount,
                                            ];
                                        }

                                        usort($factoryRows, function($a, $b) use ($sort_order) {
                                            if ($a['amount'] === $b['amount']) {
                                                return strcmp($a['name'], $b['name']);
                                            }
                                            return $sort_order === 'asc' ? ($a['amount'] <=> $b['amount']) : ($b['amount'] <=> $a['amount']);
                                        });

                                        $hasRows = !empty($factoryRows);
                                    ?>
                                    <?php foreach ($factoryRows as $fr): ?>
                                        <tr>
                                            <td style="font-weight: 600; color: var(--text-color);"><?php echo htmlspecialchars($fr['name']); ?></td>
                                            <td style="text-align: right; font-family: monospace; font-weight: 600;"><?php echo number_format((float)$fr['qty']); ?></td>
                                            <td style="text-align: right; font-family: monospace; font-weight: 700; color: #10b981;"><?php echo number_format((float)$fr['amount'], 2); ?></td>
                                        </tr>
                                    <?php endforeach; ?>

                                    <?php if (!$hasRows): ?>
                                        <tr>
                                            <td colspan="3" style="text-align: center; color: var(--text-muted); padding: var(--spacing-md);">لا توجد كميات مسجلة للمصانع خلال الفترة.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                                <tfoot>
                                    <tr style="background: var(--bg-surface-elevated, var(--bg-surface)); font-weight: 700;">
                                        <td style="text-align: right; padding: var(--spacing-sm) var(--spacing-md);">إجمالي كل المصانع لـ (<?php echo htmlspecialchars($groupName); ?>)</td>
                                        <td style="text-align: right; font-family: monospace; padding: var(--spacing-sm) var(--spacing-md);"><?php echo number_format((float)($results['groups_totals'][$groupName]['qty'] ?? 0)); ?></td>
                                        <td style="text-align: right; font-family: monospace; color: #10b981; padding: var(--spacing-sm) var(--spacing-md);"><?php echo number_format((float)($results['groups_totals'][$groupName]['amount'] ?? 0), 2); ?> جنيه</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../footer.php'; ?>

<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$factory_name = getFactoryName();
$factory_logo = getFactoryLogo();

$item_name = trim($_GET['item_name'] ?? '');
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$sort_order = strtolower(trim($_GET['sort_order'] ?? 'desc'));

if (!in_array($sort_order, ['asc', 'desc'], true)) {
    $sort_order = 'desc';
}

$error = null;
$results = null;
$factories = [];
$items = [];
$title = 'تفاصيل الكميات';

function escapeLike(string $value): string {
    return addcslashes($value, "\\%_");
}

try {
    $stmt = $db->query("SELECT id, name FROM factories ORDER BY name");
    $factories = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $db->query("SELECT DISTINCT item_name FROM factory_returns WHERE item_name IS NOT NULL AND item_name <> '' ORDER BY item_name");
    $items = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (isset($_GET['search'])) {
        if (!$date_from || !$date_to) {
            throw new Exception('من فضلك اختر الفترة الزمنية (من تاريخ - إلى تاريخ).');
        }

        if ($date_from > $date_to) {
            throw new Exception('تاريخ (من) يجب أن يكون قبل تاريخ (إلى).');
        }

        if ($item_name === '') {
            throw new Exception('من فضلك أدخل اسم الصنف / المنتج.');
        }

                $keyword = $item_name;
                $pattern = '%' . escapeLike($keyword) . '%';

                $orderDir = $sort_order === 'asc' ? 'ASC' : 'DESC';
                $stmt = $db->prepare(
                    "SELECT f.id AS factory_id,
                        f.name AS factory_name,
                        SUM(r.quantity) AS total_quantity,
                        SUM(r.quantity * r.price_per_unit) AS total_amount
                     FROM factories f
                     JOIN factory_returns r
                         ON r.factory_id = f.id
                     WHERE r.item_name LIKE ? ESCAPE '\\\\'
                         AND r.date BETWEEN ? AND ?
                     GROUP BY f.id, f.name
                     HAVING SUM(r.quantity) <> 0
                     ORDER BY total_amount $orderDir, f.name"
                );
                $stmt->execute([$pattern, $date_from, $date_to]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $grand_total = 0.0;
                $grand_total_amount = 0.0;
                foreach ($rows as $r) {
                        $grand_total += (float)($r['total_quantity'] ?? 0);
                    $grand_total_amount += (float)($r['total_amount'] ?? 0);
                }

        $results = [
            'type' => 'keyword',
            'keyword' => $keyword,
            'date_from' => $date_from,
            'date_to' => $date_to,
            'rows' => $rows,
            'grand_total' => $grand_total,
            'grand_total_amount' => $grand_total_amount,
            'sort_order' => $sort_order,
        ];

        $title = "تفاصيل الكميات (بحث بالكلمة: {$keyword}) من {$date_from} إلى {$date_to}";
    }
} catch (Exception $e) {
    $error = $e->getMessage();
}
?>

<div class="settings-container" style="max-width: 1200px; margin: 0 auto; padding: var(--spacing-xl) var(--spacing-md);">
    <!-- Print Header -->
    <img src="<?php echo htmlspecialchars($factory_logo); ?>" class="print-logo" alt="شعار المصنع">
    <h3 class="print-factory-name"><i class="fas fa-industry"></i> <?php echo nl2br(htmlspecialchars($factory_name)); ?></h3>

    <!-- Page Header -->
    <div class="page-header no-print" style="margin-bottom: var(--spacing-xl);">
        <div class="page-title-wrap">
            <h1 class="page-title" style="display: flex; align-items: center; gap: 10px; margin: 0 0 6px 0; font-size: 1.6rem; font-weight: 700; color: var(--text-color);">
                <i class="fas fa-search-dollar" style="color: var(--primary-color);"></i> <?php echo htmlspecialchars($title); ?>
            </h1>
            <p class="page-subtitle" style="margin: 0; color: var(--text-muted); font-size: 0.95rem;">
                بحث وتفصيل كميات وقيم صنف محدد في جدول الرجوع موزعة على جميع المصانع
            </p>
        </div>
        <div class="top-actions" style="display: flex; gap: var(--spacing-sm); align-items: center; flex-wrap: wrap;">
            <a class="btn btn-primary" href="javascript:window.print()">
                <i class="fas fa-print"></i> طباعة الصفحة
            </a>
            <a class="btn btn-secondary" href="factory_quantities_all_items.php?date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>&sort_order=<?php echo urlencode($sort_order); ?>">
                <i class="fas fa-layer-group"></i> كل الأصناف مجمعة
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

    <!-- Search Form Card -->
    <div class="card no-print" style="margin-bottom: var(--spacing-xl);">
        <div class="card-header" style="padding: var(--spacing-md) var(--spacing-lg); border-bottom: 1px solid var(--border-color); display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-search" style="color: var(--primary-color);"></i>
            <h3 class="card-title" style="margin: 0; font-size: 1.1rem; font-weight: 600;">بحث باسم الصنف / المنتج (من جدول الرجوع - لكل المصانع)</h3>
        </div>
        <div class="card-body" style="padding: var(--spacing-lg);">
            <form method="get" action="factory_quantities_details.php">
                <div class="form-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: var(--spacing-md); align-items: end;">
                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="item_name" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-box" style="color: var(--primary-color);"></i> اسم الصنف / المنتج
                        </label>
                        <input id="item_name" type="text" name="item_name" value="<?php echo htmlspecialchars($item_name); ?>" placeholder="اختر أو اكتب اسم الصنف" list="itemsList" required class="form-control">
                        <datalist id="itemsList">
                            <?php foreach ($items as $it): ?>
                                <option value="<?php echo htmlspecialchars($it); ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="search_date_from" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-calendar-day" style="color: var(--primary-color);"></i> من تاريخ
                        </label>
                        <input id="search_date_from" type="date" name="date_from" value="<?php echo htmlspecialchars($date_from); ?>" required class="form-control">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="search_date_to" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-calendar-day" style="color: var(--primary-color);"></i> إلى تاريخ
                        </label>
                        <input id="search_date_to" type="date" name="date_to" value="<?php echo htmlspecialchars($date_to); ?>" required class="form-control">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="sort_order" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-sort-amount-down" style="color: var(--primary-color);"></i> ترتيب حسب القيمة
                        </label>
                        <select id="sort_order" name="sort_order" class="form-control">
                            <option value="desc" <?php echo $sort_order === 'desc' ? 'selected' : ''; ?>>الأعلى قيمة أولاً</option>
                            <option value="asc" <?php echo $sort_order === 'asc' ? 'selected' : ''; ?>>الأقل قيمة أولاً</option>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <button type="submit" name="search" value="1" class="btn btn-primary" style="width: 100%; height: 42px;">
                            <i class="fas fa-search"></i> بحث وتفصيل
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <?php if (!$error && $results && $results['type'] === 'keyword'): ?>
        <?php if (empty($results['rows'])): ?>
            <div class="alert alert-info" style="padding: var(--spacing-xl); text-align: center; border-radius: var(--border-radius-md); background: rgba(59, 130, 246, 0.1); border: 1px solid #3b82f6; color: var(--primary-color);">
                <i class="fas fa-info-circle" style="font-size: 2rem; display: block; margin-bottom: var(--spacing-sm);"></i>
                <div style="font-weight: 600; font-size: 1.1rem;">لا توجد نتائج مطابقة للصنف "<?php echo htmlspecialchars($results['keyword']); ?>" خلال الفترة المحددة.</div>
            </div>
        <?php else: ?>
            <!-- KPI Summary Cards -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: var(--spacing-md); margin-bottom: var(--spacing-xl);">
                <div class="card" style="padding: var(--spacing-lg); border-right: 4px solid var(--primary-color);">
                    <div style="font-size: 0.85rem; color: var(--text-muted); font-weight: 600; margin-bottom: 6px;">
                        <i class="fas fa-tag" style="color: var(--primary-color);"></i> الصنف المبحوث عنه
                    </div>
                    <div style="font-size: 1.25rem; font-weight: 700; color: var(--text-color); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                        <?php echo htmlspecialchars($results['keyword']); ?>
                    </div>
                </div>

                <div class="card" style="padding: var(--spacing-lg); border-right: 4px solid #3b82f6;">
                    <div style="font-size: 0.85rem; color: var(--text-muted); font-weight: 600; margin-bottom: 6px;">
                        <i class="fas fa-boxes" style="color: #3b82f6;"></i> إجمالي الكمية المرجوعة
                    </div>
                    <div style="font-size: 1.5rem; font-weight: 800; font-family: monospace; color: var(--text-color);">
                        <?php echo number_format((float)$results['grand_total']); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">قطعة</span>
                    </div>
                </div>

                <div class="card" style="padding: var(--spacing-lg); border-right: 4px solid #10b981;">
                    <div style="font-size: 0.85rem; color: var(--text-muted); font-weight: 600; margin-bottom: 6px;">
                        <i class="fas fa-pound-sign" style="color: #10b981;"></i> إجمالي القيمة المستحقة
                    </div>
                    <div style="font-size: 1.5rem; font-weight: 800; font-family: monospace; color: #10b981;">
                        <?php echo number_format((float)$results['grand_total_amount'], 2); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">جنيه</span>
                    </div>
                </div>

                <div class="card" style="padding: var(--spacing-lg); border-right: 4px solid #8b5cf6;">
                    <div style="font-size: 0.85rem; color: var(--text-muted); font-weight: 600; margin-bottom: 6px;">
                        <i class="fas fa-industry" style="color: #8b5cf6;"></i> عدد المصانع المسجلة
                    </div>
                    <div style="font-size: 1.5rem; font-weight: 800; font-family: monospace; color: var(--text-color);">
                        <?php echo count($results['rows']); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">مصنع</span>
                    </div>
                </div>
            </div>

            <!-- Detailed Table Card -->
            <div class="card" style="margin-bottom: var(--spacing-xl);">
                <div class="card-header" style="padding: var(--spacing-md) var(--spacing-lg); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: var(--spacing-sm);">
                    <div>
                        <h3 class="card-title" style="margin: 0; font-size: 1.15rem; font-weight: 600;">
                            <i class="fas fa-list-ul" style="color: var(--primary-color);"></i> توزيع كميات "<?php echo htmlspecialchars($results['keyword']); ?>" على المصانع
                        </h3>
                        <p class="card-desc" style="margin: 4px 0 0 0; font-size: 0.85rem; color: var(--text-muted);">
                            الفترة من <span style="font-weight: 600; color: var(--text-color);"><?php echo htmlspecialchars($results['date_from']); ?></span> إلى <span style="font-weight: 600; color: var(--text-color);"><?php echo htmlspecialchars($results['date_to']); ?></span>
                        </p>
                    </div>
                </div>

                <div class="table-container" style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse;">
                        <thead>
                            <tr>
                                <th style="width: 50px; text-align: center;">#</th>
                                <th>اسم المصنع</th>
                                <th style="text-align: right;">الكمية المسجلة</th>
                                <th style="text-align: right;">إجمالي القيمة</th>
                                <th class="no-print" style="text-align: center; width: 120px;">الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($results['rows'] as $idx => $row): ?>
                                <tr>
                                    <td style="text-align: center; color: var(--text-muted); font-size: 0.85rem;"><?php echo $idx + 1; ?></td>
                                    <td style="font-weight: 600; color: var(--text-color);"><?php echo htmlspecialchars($row['factory_name']); ?></td>
                                    <td style="text-align: right; font-family: monospace; font-weight: 600;"><?php echo number_format((float)$row['total_quantity']); ?></td>
                                    <td style="text-align: right; font-family: monospace; font-weight: 700; color: #10b981;"><?php echo number_format((float)($row['total_amount'] ?? 0), 2); ?></td>
                                    <td class="no-print" style="text-align: center;">
                                        <a href="factory_returns.php?factory_id=<?php echo $row['factory_id']; ?>" class="btn btn-sm btn-secondary" title="عرض صفحة الرجوع للمصنع">
                                            <i class="fas fa-external-link-alt"></i> الرجوع
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr style="background: var(--bg-surface-elevated, var(--bg-surface)); font-weight: 700;">
                                <td colspan="2" style="text-align: right; padding: var(--spacing-md);">إجمالي كل المصانع</td>
                                <td style="text-align: right; font-family: monospace; font-size: 1.05rem; padding: var(--spacing-md);"><?php echo number_format((float)$results['grand_total']); ?></td>
                                <td style="text-align: right; font-family: monospace; font-size: 1.15rem; color: #10b981; padding: var(--spacing-md);"><?php echo number_format((float)($results['grand_total_amount'] ?? 0), 2); ?> جنيه</td>
                                <td class="no-print"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../footer.php'; ?>

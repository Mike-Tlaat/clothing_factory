<?php
require_once __DIR__ . '/../config.php';

$factory_id = intval($_GET['factory_id'] ?? $_POST['factory_id'] ?? 0);
$diff_start_date = $_GET['diff_start_date'] ?? $_GET['start_date'] ?? '';
$diff_end_date = $_GET['diff_end_date'] ?? $_GET['end_date'] ?? '';

$factory_stmt = $db->prepare("SELECT name FROM factories WHERE id = ?");
$factory_stmt->execute([$factory_id]);
$factory = $factory_stmt->fetch(PDO::FETCH_ASSOC);
if (!$factory) {
    header("Location: factories_index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_difference'])) {
    $difference_id = intval($_POST['difference_id'] ?? 0);
    $stmt = $db->prepare("DELETE FROM factory_differences WHERE id = ? AND factory_id = ?");
    $stmt->execute([$difference_id, $factory_id]);
    $redirect_url = "calculate_difference_form.php?factory_id=$factory_id";
    if ($diff_start_date && $diff_end_date) {
        $redirect_url .= "&diff_start_date=" . urlencode($diff_start_date) . "&diff_end_date=" . urlencode($diff_end_date);
    }
    header("Location: $redirect_url");
    exit;
}

// جلب الأصناف والعمليات
$items = [];
$differences = [];

try {
    if ($diff_start_date && $diff_end_date) {
        $stmt = $db->prepare("SELECT DISTINCT item_name, date FROM factory_outputs WHERE factory_id = ? AND date BETWEEN ? AND ? AND item_name IS NOT NULL AND item_name != '' ORDER BY date DESC");
        $stmt->execute([$factory_id, $diff_start_date, $diff_end_date]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $db->prepare("SELECT id, item_name, output_quantity, return_quantity, difference, output_date, date FROM factory_differences WHERE factory_id = ? AND date BETWEEN ? AND ? ORDER BY date DESC");
        $stmt->execute([$factory_id, $diff_start_date, $diff_end_date]);
        $differences = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        // افتراضيًا: جلب كافة أصناف الخروج والعمليات للمصنع حتى لا تكون الصفحة فارغة
        $stmt = $db->prepare("SELECT DISTINCT item_name, date FROM factory_outputs WHERE factory_id = ? AND item_name IS NOT NULL AND item_name != '' ORDER BY date DESC");
        $stmt->execute([$factory_id]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmt = $db->prepare("SELECT id, item_name, output_quantity, return_quantity, difference, output_date, date FROM factory_differences WHERE factory_id = ? ORDER BY date DESC");
        $stmt->execute([$factory_id]);
        $differences = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في calculate_difference_form.php: " . $e->getMessage() . "\n", FILE_APPEND);
}

require_once __DIR__ . '/../header.php';
?>

<main class="settings-container">
    <!-- Page Header -->
    <div class="page-header">
        <div>
            <h1 class="page-title">
                <i class="fas fa-calculator"></i> <span>حساب ومطابقة الفروق: <?php echo htmlspecialchars($factory['name']); ?></span>
            </h1>
            <p class="page-subtitle">
                مقارنة كميات خروج القماش والتصنيع مع كميات استلام المنتج التام وحساب العجز أو الفائض
            </p>
        </div>
        <div class="top-actions">
            <a href="factory_outputs.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                <i class="fas fa-sign-out-alt"></i> <span>سجل الخروج</span>
            </a>
            <a href="factory_returns.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                <i class="fas fa-undo"></i> <span>سجل الرجوع</span>
            </a>
            <a href="factory_details.php?id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> <span>ملف المصنع</span>
            </a>
        </div>
    </div>

    <!-- Filter Card -->
    <div class="card no-print" style="margin-bottom: var(--space-5);">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-filter"></i> تحديد الفترة الزمنية لعرض أصناف الخروج ومطابقة الفروق</h3>
        </div>
        <div class="card-body">
            <form method="GET" action="calculate_difference_form.php">
                <input type="hidden" name="factory_id" value="<?php echo (int)$factory_id; ?>">
                <div class="form-grid" style="align-items: flex-end;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="diff_start_date">
                            <i class="fas fa-calendar-alt"></i> من تاريخ
                        </label>
                        <input type="date" name="diff_start_date" id="diff_start_date" value="<?php echo htmlspecialchars($diff_start_date ?: date('Y-01-01')); ?>" class="form-control">
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="diff_end_date">
                            <i class="fas fa-calendar-alt"></i> إلى تاريخ
                        </label>
                        <input type="date" name="diff_end_date" id="diff_end_date" value="<?php echo htmlspecialchars($diff_end_date ?: date('Y-m-d')); ?>" class="form-control">
                    </div>

                    <div class="form-group" style="margin-bottom: 0; display: flex; gap: var(--space-2);">
                        <button type="submit" class="btn btn-primary" style="flex: 1; height: 42px;">
                            <i class="fas fa-filter"></i> <span>تصفية الفترة</span>
                        </button>
                        <a href="calculate_difference_view.php?factory_id=<?php echo $factory_id; ?>&diff_start_date=<?php echo urlencode($diff_start_date ?: date('Y-01-01')); ?>&diff_end_date=<?php echo urlencode($diff_end_date ?: date('Y-m-d')); ?>" class="btn btn-secondary" style="height: 42px; display: inline-flex; align-items: center; justify-content: center;" title="عرض في صفحة مستقلة للطباعة">
                            <i class="fas fa-external-link-alt"></i> <span>صفحة مستقلة</span>
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Item Selection Section -->
    <section class="content-section no-print" style="margin-bottom: var(--space-5);">
        <div class="section-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: var(--space-3); margin-bottom: var(--space-4);">
            <div>
                <h3 class="card-title" style="margin: 0;">
                    <i class="fas fa-box-open"></i> أصناف الخروج (اضغط على الصنف لحساب أو تعديل الفرق)
                </h3>
                <p class="card-desc" style="margin: 4px 0 0 0;">
                    اضغط على أي صنف تم خروجه لحساب كمية الرجوع وتحديد الفرق بدقة
                </p>
            </div>
            <div class="search-box no-print" style="max-width: 280px;">
                <input type="text" id="item-search" placeholder="تصفية أصناف الخروج...">
                <i class="fas fa-search"></i>
            </div>
        </div>
        <div>
            <div id="item-list" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: var(--space-3);">
                <?php if (!empty($items)): ?>
                    <?php foreach ($items as $item): ?>
                        <div class="stat-card" onclick="window.location.href='calculate_difference.php?factory_id=<?php echo $factory_id; ?>&item_name=<?php echo urlencode($item['item_name']); ?>&output_date=<?php echo $item['date']; ?>'"
                             style="cursor: pointer; display: flex; flex-direction: column; align-items: stretch; gap: var(--space-2); padding: var(--space-3) var(--space-4);">
                            <div style="display: flex; align-items: center; gap: var(--space-2); font-weight: 700; color: var(--text-primary);">
                                <i class="fas fa-box" style="color: var(--primary);"></i>
                                <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><?php echo htmlspecialchars($item['item_name']); ?></span>
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center; font-size: 0.8rem; color: var(--text-muted);">
                                <span><i class="fas fa-calendar-alt"></i> تاريخ الخروج:</span>
                                <span style="font-family: monospace; font-weight: 600;"><?php echo htmlspecialchars($item['date']); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="grid-column: 1 / -1; text-align: center; padding: var(--space-6); color: var(--text-muted);">
                        <i class="fas fa-box-open" style="font-size: 2rem; display: block; margin-bottom: 8px;"></i>
                        لا توجد أصناف خروج مسجلة للمصنع
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- Recorded Differences Table Card -->
    <div class="card" style="margin-bottom: var(--space-5);">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: var(--space-3);">
            <div>
                <h3 class="card-title">
                    <i class="fas fa-list-check"></i> سجل عمليات حساب الفرق المسجلة
                </h3>
                <p class="card-desc" style="margin: 0;">
                    سجل بكافة عمليات المطابقة والفرق المحسوب (عجز أو فائض)
                </p>
            </div>
            <div class="search-box no-print" style="max-width: 280px;">
                <input type="text" id="search-difference" placeholder="بحث في جدول العمليات...">
                <i class="fas fa-search"></i>
            </div>
        </div>

        <div class="table-container">
            <table id="difference-table">
                <thead>
                    <tr>
                        <th>اسم الصنف</th>
                        <th style="text-align: right;">عدد الخروج</th>
                        <th style="text-align: right;">عدد الرجوع</th>
                        <th style="text-align: right;">الفرق (العجز/الفائض)</th>
                        <th style="text-align: center;">تاريخ الخروج</th>
                        <th style="text-align: center;">تاريخ العملية</th>
                        <th class="no-print" style="text-align: center; width: 150px;">الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($differences)): ?>
                        <?php foreach ($differences as $diff): ?>
                            <tr class="difference-row">
                                <td style="font-weight: 600; color: var(--text-primary);">
                                    <?php echo htmlspecialchars($diff['item_name']); ?>
                                </td>
                                <td style="text-align: right; font-family: monospace; font-weight: 600; color: #3b82f6;">
                                    <?php echo number_format($diff['output_quantity']); ?>
                                </td>
                                <td style="text-align: right; font-family: monospace; font-weight: 600; color: #10b981;">
                                    <?php echo number_format($diff['return_quantity']); ?>
                                </td>
                                <td style="text-align: right; font-family: monospace; font-weight: 700;">
                                    <?php if ((float)$diff['difference'] > 0): ?>
                                        <span style="color: #ef4444;" title="متبقي لدى المصنع">+<?php echo number_format($diff['difference']); ?></span>
                                    <?php elseif ((float)$diff['difference'] < 0): ?>
                                        <span style="color: #8b5cf6;" title="فائض رجوع"><?php echo number_format($diff['difference']); ?></span>
                                    <?php else: ?>
                                        <span style="color: #10b981;" title="مطابق تمامًا">0 (مطابق)</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center; font-family: monospace; font-size: 0.85rem; color: var(--text-muted);">
                                    <?php echo htmlspecialchars($diff['output_date']); ?>
                                </td>
                                <td style="text-align: center; font-family: monospace; font-size: 0.85rem; color: var(--text-muted);">
                                    <?php echo htmlspecialchars($diff['date']); ?>
                                </td>
                                <td class="no-print" style="text-align: center;">
                                    <div class="small-action-buttons" style="display: flex; gap: var(--space-1); justify-content: center; align-items: center;">
                                        <a href="edit_difference.php?factory_id=<?php echo $factory_id; ?>&difference_id=<?php echo $diff['id']; ?>" class="btn btn-sm btn-secondary" title="تعديل">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <form method="POST" style="display: inline; margin: 0;" onsubmit="return confirm('هل أنت متأكد من حذف هذا السجل؟');">
                                            <input type="hidden" name="difference_id" value="<?php echo $diff['id']; ?>">
                                            <button type="submit" name="delete_difference" class="btn btn-sm btn-danger" title="حذف">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: var(--space-6); color: var(--text-muted);">
                                <i class="fas fa-calculator" style="font-size: 1.5rem; display: block; margin-bottom: 8px;"></i>
                                لا توجد عمليات حساب فرق مسجلة بعد لهذا المصنع
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<script src="<?php echo $ASSET_BASE; ?>js/calculate_difference_form.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>
<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$factory_id = intval($_GET['factory_id'] ?? 0);
$price_id = intval($_GET['price_id'] ?? 0);
$is_specific = ($factory_id > 0);
$factory_data = null;

try {
    if (!$price_id) {
        throw new Exception("بيانات غير مكتملة.");
    }

    if ($is_specific) {
        $factory_stmt = $db->prepare("SELECT id, name FROM factories WHERE id = ?");
        $factory_stmt->execute([$factory_id]);
        $factory_data = $factory_stmt->fetch(PDO::FETCH_ASSOC);
        if (!$factory_data) {
            throw new Exception("المصنع غير موجود.");
        }

        $stmt = $db->prepare("SELECT id, item_name, price_per_unit FROM factory_specific_item_prices WHERE id = ? AND factory_id = ?");
        $stmt->execute([$price_id, $factory_id]);
        $price = $stmt->fetch(PDO::FETCH_ASSOC);
    } else {
        $stmt = $db->prepare("SELECT id, item_name, price_per_unit FROM factory_item_prices WHERE id = ?");
        $stmt->execute([$price_id]);
        $price = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$price) {
        throw new Exception("السعر المطلوب غير موجود.");
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_price'])) {
        $item_name = trim($_POST['item_name'] ?? '');
        $price_per_unit = floatval($_POST['price_per_unit'] ?? 0);
        if ($item_name && $price_per_unit > 0) {
            if ($is_specific) {
                $stmt = $db->prepare("UPDATE factory_specific_item_prices SET item_name = ?, price_per_unit = ? WHERE id = ? AND factory_id = ?");
                $stmt->execute([$item_name, $price_per_unit, $price_id, $factory_id]);
            } else {
                $stmt = $db->prepare("UPDATE factory_item_prices SET item_name = ?, price_per_unit = ? WHERE id = ?");
                $stmt->execute([$item_name, $price_per_unit, $price_id]);
            }
            $redirect = $is_specific ? "factory_prices.php?factory_id=$factory_id" : "factory_prices.php";
            header("Location: $redirect");
            exit;
        }
        $error = "يرجى إدخال اسم الصنف وسعر صالح.";
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في factory_price_edit.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}
?>

<div class="settings-container" style="max-width: 750px; margin: 0 auto; padding: var(--spacing-xl) var(--spacing-md);">
    <!-- Page Header -->
    <div class="page-header" style="margin-bottom: var(--spacing-xl);">
        <div class="page-title-wrap">
            <h1 class="page-title" style="display: flex; align-items: center; gap: 10px; margin: 0 0 6px 0; font-size: 1.5rem; font-weight: 700; color: var(--text-color);">
                <i class="fas fa-edit" style="color: var(--primary-color);"></i>
                <?php if ($is_specific): ?>
                    تعديل سعر القطعة الخاص - <?php echo htmlspecialchars($factory_data['name']); ?>
                <?php else: ?>
                    تعديل سعر القطعة العام
                <?php endif; ?>
            </h1>
            <p class="page-subtitle" style="margin: 0; color: var(--text-muted); font-size: 0.95rem;">
                <?php if ($is_specific): ?>
                    تعديل سعر المصنعية للقطعة الخاصة بمصنع <?php echo htmlspecialchars($factory_data['name']); ?>
                <?php else: ?>
                    تعديل سعر المصنعية للقطعة في التسعيرة العامة المعتمدة
                <?php endif; ?>
            </p>
        </div>
        <div class="top-actions">
            <a href="factory_prices.php<?php echo $is_specific ? ('?factory_id=' . $factory_id) : ''; ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> رجوع لقائمة الأسعار
            </a>
        </div>
    </div>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger" style="margin-bottom: var(--spacing-lg); padding: var(--spacing-md); border-radius: var(--border-radius-md); background: rgba(239, 68, 68, 0.1); border: 1px solid #ef4444; color: #ef4444; display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-exclamation-triangle"></i>
            <span><?php echo htmlspecialchars($error); ?></span>
        </div>
    <?php else: ?>
        <div class="card" style="margin-bottom: var(--spacing-xl); background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 12px; box-shadow: var(--shadow-sm); overflow: hidden;">
            <div class="card-header" style="padding: 14px 20px; background: var(--bg-subtle); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
                <h3 class="card-title" style="margin: 0; font-size: 1.1rem; font-weight: 600;">
                    <i class="fas fa-tag" style="color: var(--primary-color);"></i> بيانات تسعيرة الصنف
                </h3>
                <span class="badge <?php echo $is_specific ? 'badge-warning' : 'badge-primary'; ?>" style="padding: 4px 10px; border-radius: 6px; font-weight: 600;">
                    <?php echo $is_specific ? 'سعر خاص بالمصنع' : 'سعر عام'; ?>
                </span>
            </div>

            <div class="card-body" style="padding: 20px;">
                <form method="POST">
                    <div class="form-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: var(--spacing-lg);">
                        <div class="form-group" style="display: flex; flex-direction: column; gap: 6px; grid-column: 1 / -1;">
                            <label for="item_name" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                                <i class="fas fa-box" style="color: var(--primary-color);"></i> اسم الصنف / الموديل
                            </label>
                            <input type="text" name="item_name" id="item_name" value="<?php echo htmlspecialchars($price['item_name']); ?>" required class="form-control" style="width: 100%; height: 40px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); padding: 0 12px;">
                        </div>

                        <div class="form-group" style="display: flex; flex-direction: column; gap: 6px; grid-column: 1 / -1;">
                            <label for="price_per_unit" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                                <i class="fas fa-pound-sign" style="color: var(--success);"></i> سعر مصنعية القطعة (جنيه)
                            </label>
                            <input type="number" name="price_per_unit" id="price_per_unit" step="0.01" min="0" value="<?php echo number_format($price['price_per_unit'], 2, '.', ''); ?>" required class="form-control" style="width: 100%; height: 40px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); padding: 0 12px; font-family: monospace; font-size: 1.15rem; font-weight: 700;">
                        </div>
                    </div>

                    <div style="display: flex; gap: var(--spacing-md); justify-content: flex-end; margin-top: var(--spacing-xl); padding-top: var(--spacing-md); border-top: 1px solid var(--border-color);">
                        <a href="factory_prices.php<?php echo $is_specific ? ('?factory_id=' . $factory_id) : ''; ?>" class="btn btn-secondary">
                            <i class="fas fa-times"></i> إلغاء
                        </a>
                        <button type="submit" name="update_price" class="btn btn-primary" style="min-width: 140px;">
                            <i class="fas fa-save"></i> حفظ التعديلات
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../footer.php'; ?>

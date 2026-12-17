<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$factory_id = $_GET['factory_id'] ?? 0;
$item_name = $_GET['item_name'] ?? '';
$output_date = $_GET['output_date'] ?? '';

// التحقق من وجود المصنع
$factory = $db->prepare("SELECT name FROM factories WHERE id = ?");
$factory->execute([$factory_id]);
$factory = $factory->fetch(PDO::FETCH_ASSOC);
if (!$factory) {
    header("Location: factories_index.php");
    exit;
}

// جلب عدد الصنف وتاريخ الخروج والصورة من جدول factory_outputs
$stmt = $db->prepare("SELECT SUM(quantity) as total_quantity, date, image FROM factory_outputs WHERE factory_id = ? AND item_name = ? AND date = ?");
$stmt->execute([$factory_id, $item_name, $output_date]);
$output = $stmt->fetch(PDO::FETCH_ASSOC);
$output_quantity = $output['total_quantity'] ?? 0;
$output_date = $output['date'] ?? '';
$image = $output['image'] ?? '';

if (!$output_quantity) {
    header("Location: calculate_difference_form.php?factory_id=$factory_id");
    exit;
}

// التحقق مما إذا كان الصنف موجود مسبقًا في factory_differences
$stmt = $db->prepare("SELECT id, return_quantity, difference, date FROM factory_differences WHERE factory_id = ? AND item_name = ? AND output_date = ?");
$stmt->execute([$factory_id, $item_name, $output_date]);
$existing_diff = $stmt->fetch(PDO::FETCH_ASSOC);
$is_edit = $existing_diff !== false;
$return_quantity = $existing_diff ? $existing_diff['return_quantity'] : '';
$difference = $existing_diff ? $existing_diff['difference'] : ($return_quantity !== '' ? $output_quantity - $return_quantity : '');
$current_date = $existing_diff ? $existing_diff['date'] : date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_difference'])) {
    $return_quantity = $_POST['return_quantity'] ?? 0;
    $date = $_POST['date'] ?? $current_date;
    
    if ($return_quantity >= 0) {
        $difference = $output_quantity - $return_quantity;
        if ($is_edit) {
            // تعديل السجل الموجود
            $stmt = $db->prepare("UPDATE factory_differences SET return_quantity = ?, difference = ?, date = ? WHERE id = ?");
            $stmt->execute([$return_quantity, $difference, $date, $existing_diff['id']]);
        } else {
            // إضافة سجل جديد
            $stmt = $db->prepare("INSERT INTO factory_differences (factory_id, item_name, output_quantity, return_quantity, difference, output_date, date) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$factory_id, $item_name, $output_quantity, $return_quantity, $difference, $output_date, $date]);
        }
        header("Location: calculate_difference_form.php?factory_id=$factory_id");
        exit;
    }
}
?>

<div class="settings-container" style="max-width: 850px; margin: 0 auto; padding: var(--spacing-xl) var(--spacing-md);">
    <!-- Page Header -->
    <div class="page-header" style="margin-bottom: var(--spacing-xl);">
        <div class="page-title-wrap">
            <h1 class="page-title" style="display: flex; align-items: center; gap: 10px; margin: 0 0 6px 0; font-size: 1.5rem; font-weight: 700; color: var(--text-color);">
                <i class="fas fa-calculator" style="color: var(--primary-color);"></i> حساب الفرق: <?php echo htmlspecialchars($item_name); ?>
            </h1>
            <p class="page-subtitle" style="margin: 0; color: var(--text-muted); font-size: 0.95rem;">
                المصنع: <strong style="color: var(--text-color);"><?php echo htmlspecialchars($factory['name']); ?></strong> | خروج بتاريخ: <span style="font-family: monospace; font-weight: 600;"><?php echo htmlspecialchars($output_date); ?></span>
            </p>
        </div>
        <div class="top-actions">
            <a href="calculate_difference_form.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> رجوع لقائمة الفروق
            </a>
        </div>
    </div>

    <div class="card" style="margin-bottom: var(--spacing-xl);">
        <div class="card-header" style="padding: var(--spacing-md) var(--spacing-lg); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
            <h3 class="card-title" style="margin: 0; font-size: 1.15rem; font-weight: 600; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-balance-scale" style="color: var(--primary-color);"></i> <?php echo $is_edit ? 'تعديل مطابقة الفرق' : 'تسجيل مطابقة جديدة'; ?>
            </h3>
            <?php if ($is_edit): ?>
                <span class="badge" style="background: rgba(245, 158, 11, 0.1); color: #f59e0b; padding: 4px 10px; border-radius: 20px; font-weight: 600;">سجل موجود مسبقًا</span>
            <?php endif; ?>
        </div>

        <div class="card-body" style="padding: var(--spacing-xl);">
            <?php if ($image): ?>
                <div style="text-align: center; margin-bottom: var(--spacing-lg); padding: var(--spacing-md); background: var(--bg-subtle); border-radius: var(--border-radius-md); border: 1px solid var(--border-color);">
                    <div style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 8px;">صورة الصنف من أمر الخروج</div>
                    <img src="<?php echo $ASSET_BASE; ?>Uploads/<?php echo htmlspecialchars($image); ?>" alt="صورة الصنف" style="max-height: 180px; max-width: 100%; border-radius: 8px; box-shadow: var(--shadow-sm); object-fit: contain;">
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="form-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: var(--spacing-lg);">
                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-box" style="color: var(--primary-color);"></i> عدد الصنف من الخروج
                        </label>
                        <input type="number" name="output_quantity" value="<?php echo $output_quantity; ?>" readonly class="form-control" style="background: var(--bg-subtle); color: var(--text-primary); border: 1px solid var(--border-color); font-family: monospace; font-size: 1.1rem; font-weight: 700; cursor: not-allowed;">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="return_quantity" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-undo" style="color: #10b981;"></i> عدد الصنف الراجع
                        </label>
                        <input type="number" name="return_quantity" id="return_quantity" min="0" value="<?php echo htmlspecialchars($return_quantity); ?>" required oninput="calculateDifference()" class="form-control" style="font-family: monospace; font-size: 1.1rem; font-weight: 700;">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="difference" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-equals" style="color: var(--primary-color);"></i> الفرق الناتج (خروج - رجوع)
                        </label>
                        <input type="number" name="difference" id="difference" value="<?php echo $difference; ?>" readonly class="form-control" style="background: var(--bg-subtle); font-family: monospace; font-size: 1.1rem; font-weight: 800; color: var(--primary-color); border: 1px solid var(--border-color); cursor: not-allowed;">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-calendar-alt" style="color: var(--primary-color);"></i> تاريخ الخروج
                        </label>
                        <input type="date" name="output_date" value="<?php echo $output_date; ?>" readonly class="form-control" style="background: var(--bg-subtle); color: var(--text-primary); border: 1px solid var(--border-color); cursor: not-allowed;">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px; grid-column: 1 / -1;">
                        <label for="date" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-calendar-check" style="color: var(--primary-color);"></i> تاريخ تسجيل المطابقة
                        </label>
                        <input type="date" name="date" id="date" value="<?php echo $current_date; ?>" required class="form-control">
                    </div>
                </div>

                <div style="display: flex; gap: var(--spacing-md); justify-content: flex-end; margin-top: var(--spacing-xl); padding-top: var(--spacing-md); border-top: 1px solid var(--border-color);">
                    <a href="calculate_difference_form.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                        <i class="fas fa-times"></i> إلغاء
                    </a>
                    <button type="submit" name="save_difference" class="btn btn-primary" style="min-width: 140px;">
                        <i class="fas fa-save"></i> <?php echo $is_edit ? 'تحديث السجل' : 'حفظ المطابقة'; ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="<?php echo $ASSET_BASE; ?>js/calculate_difference.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>
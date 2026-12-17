<?php
   require_once __DIR__ . '/../header.php';
   require_once __DIR__ . '/../config.php';

   $factory_id = $_GET['factory_id'] ?? 0;
   $difference_id = $_GET['difference_id'] ?? 0;

   try {
       $factory = $db->prepare("SELECT name FROM factories WHERE id = ?");
       $factory->execute([$factory_id]);
       $factory = $factory->fetch(PDO::FETCH_ASSOC);
       if (!$factory) {
           header("Location: factories_index.php");
           exit;
       }

       $difference = $db->prepare("SELECT item_name, output_quantity, return_quantity, difference, output_date, date FROM factory_differences WHERE id = ? AND factory_id = ?");
       $difference->execute([$difference_id, $factory_id]);
       $difference = $difference->fetch(PDO::FETCH_ASSOC);
       if (!$difference) {
           header("Location: calculate_difference_form.php?factory_id=$factory_id");
           exit;
       }
   } catch (PDOException $e) {
       file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب بيانات المصنع أو الفرق: " . $e->getMessage() . "\n", FILE_APPEND);
       die("خطأ في جلب البيانات.");
   }

   $current_date = date('Y-m-d');

   if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_difference'])) {
       $item_name = $_POST['item_name'] ?? '';
       $output_quantity = $_POST['output_quantity'] ?? 0;
       $return_quantity = $_POST['return_quantity'] ?? 0;
       $output_date = $_POST['output_date'] ?? '';
       $date = $_POST['date'] ?? $current_date;
       $difference_value = $output_quantity - $return_quantity;

       try {
           if ($item_name && $output_quantity >= 0 && $return_quantity >= 0) {
               $stmt = $db->prepare("UPDATE factory_differences SET item_name = ?, output_quantity = ?, return_quantity = ?, difference = ?, output_date = ?, date = ? WHERE id = ? AND factory_id = ?");
               $stmt->execute([$item_name, $output_quantity, $return_quantity, $difference_value, $output_date, $date, $difference_id, $factory_id]);
               header("Location: calculate_difference_form.php?factory_id=$factory_id");
               exit;
           } else {
               $error = "يرجى إدخال اسم الصنف وكميات صالحة.";
           }
       } catch (PDOException $e) {
           file_put_contents(__DIR__ . '/../debug.log', "خطأ في تحديث الفرق: " . $e->getMessage() . "\n", FILE_APPEND);
           $error = "خطأ أثناء تحديث الفرق: " . $e->getMessage();
       }
   }
   ?>

<div class="settings-container" style="max-width: 850px; margin: 0 auto; padding: var(--spacing-xl) var(--spacing-md);">
    <!-- Page Header -->
    <div class="page-header" style="margin-bottom: var(--spacing-xl);">
        <div class="page-title-wrap">
            <h1 class="page-title" style="display: flex; align-items: center; gap: 10px; margin: 0 0 6px 0; font-size: 1.5rem; font-weight: 700; color: var(--text-color);">
                <i class="fas fa-balance-scale" style="color: var(--primary-color);"></i> تعديل حساب الفرق
            </h1>
            <p class="page-subtitle" style="margin: 0; color: var(--text-muted); font-size: 0.95rem;">
                المصنع: <strong style="color: var(--text-color);"><?php echo htmlspecialchars($factory['name']); ?></strong> | الصنف: <strong style="color: var(--primary-color);"><?php echo htmlspecialchars($difference['item_name']); ?></strong>
            </p>
        </div>
        <div class="top-actions">
            <a href="calculate_difference_form.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> رجوع لقائمة الفروق
            </a>
        </div>
    </div>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger" style="margin-bottom: var(--spacing-lg); padding: var(--spacing-md); border-radius: var(--border-radius-md); background: rgba(239, 68, 68, 0.1); border: 1px solid #ef4444; color: #ef4444; display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-exclamation-triangle"></i>
            <span><?php echo htmlspecialchars($error); ?></span>
        </div>
    <?php endif; ?>

    <div class="card" style="margin-bottom: var(--spacing-xl);">
        <div class="card-header" style="padding: var(--spacing-md) var(--spacing-lg); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
            <h3 class="card-title" style="margin: 0; font-size: 1.15rem; font-weight: 600;">
                <i class="fas fa-edit" style="color: var(--primary-color);"></i> تعديل بيانات المطابقة
            </h3>
        </div>

        <div class="card-body" style="padding: var(--spacing-xl);">
            <form method="POST">
                <div class="form-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: var(--spacing-lg);">
                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px; grid-column: 1 / -1;">
                        <label for="item_name" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-box" style="color: var(--primary-color);"></i> اسم الصنف
                        </label>
                        <input type="text" name="item_name" id="item_name" value="<?php echo htmlspecialchars($difference['item_name']); ?>" required class="form-control">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="output_quantity" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-arrow-up" style="color: #3b82f6;"></i> عدد الخروج
                        </label>
                        <input type="number" name="output_quantity" id="output_quantity" min="0" value="<?php echo $difference['output_quantity']; ?>" required class="form-control" style="font-family: monospace; font-size: 1.1rem; font-weight: 700;">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="return_quantity" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-arrow-down" style="color: #10b981;"></i> عدد الرجوع
                        </label>
                        <input type="number" name="return_quantity" id="return_quantity" min="0" value="<?php echo $difference['return_quantity']; ?>" required class="form-control" style="font-family: monospace; font-size: 1.1rem; font-weight: 700;">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="output_date" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-calendar-alt" style="color: var(--primary-color);"></i> تاريخ الخروج
                        </label>
                        <input type="date" name="output_date" id="output_date" value="<?php echo $difference['output_date']; ?>" required class="form-control">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="date" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-calendar-check" style="color: var(--primary-color);"></i> تاريخ تسجيل المطابقة
                        </label>
                        <input type="date" name="date" id="date" value="<?php echo $difference['date']; ?>" required class="form-control">
                    </div>

                    <!-- Live Difference Highlight Box -->
                    <div style="grid-column: 1 / -1; padding: var(--spacing-md); background: var(--bg-surface-elevated, var(--bg-surface)); border-radius: var(--border-radius-md); border: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
                        <span style="font-weight: 600; color: var(--text-color);">
                            <i class="fas fa-calculator" style="color: var(--primary-color);"></i> الفرق الناتج (خروج - رجوع):
                        </span>
                        <span id="difference-total" style="font-size: 1.35rem; font-weight: 800; font-family: monospace; color: var(--primary-color);">
                            <?php echo $difference['difference']; ?>
                        </span>
                    </div>
                </div>

                <div style="display: flex; gap: var(--spacing-md); justify-content: flex-end; margin-top: var(--spacing-xl); padding-top: var(--spacing-md); border-top: 1px solid var(--border-color);">
                    <a href="calculate_difference_form.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                        <i class="fas fa-times"></i> إلغاء
                    </a>
                    <button type="submit" name="update_difference" class="btn btn-primary" style="min-width: 140px;">
                        <i class="fas fa-save"></i> حفظ التعديلات
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="<?php echo $ASSET_BASE; ?>js/edit_difference.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>
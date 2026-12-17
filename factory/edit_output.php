<?php
   require_once __DIR__ . '/../header.php';
   require_once __DIR__ . '/../config.php';

   $factory_id = $_GET['factory_id'] ?? 0;
   $output_id = $_GET['output_id'] ?? 0;

   try {
       $factory = $db->prepare("SELECT name FROM factories WHERE id = ?");
       $factory->execute([$factory_id]);
       $factory = $factory->fetch(PDO::FETCH_ASSOC);
       if (!$factory) {
           header("Location: factories_index.php");
           exit;
       }

       $output = $db->prepare("SELECT item_name, quantity, date, image, material_type, material_other, material_unit, material_quantity, material_date FROM factory_outputs WHERE id = ? AND factory_id = ?");
       $output->execute([$output_id, $factory_id]);
       $output = $output->fetch(PDO::FETCH_ASSOC);
       if (!$output) {
           header("Location: factory_outputs.php?factory_id=$factory_id");
           exit;
       }
   } catch (PDOException $e) {
       file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب بيانات المصنع أو الصنف: " . $e->getMessage() . "\n", FILE_APPEND);
       die("خطأ في جلب البيانات.");
   }

   $current_date = date('Y-m-d');

   if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_output'])) {
       $item_name = $_POST['item_name'] ?? '';
       $quantity = $_POST['quantity'] ?? 0;
       $date = $_POST['date'] ?? $current_date;
       $material_type = $_POST['material_type'] ?? '';
       $material_other = $_POST['material_other'] ?? '';
       $material_unit = $_POST['material_unit'] ?? '';
       $material_quantity = $_POST['material_quantity'] ?? null;
       $material_date = $_POST['material_date'] ?? $current_date;
       $image = $output['image'];

       try {
           if (isset($_FILES['item_image']) && $_FILES['item_image']['error'] === UPLOAD_ERR_OK) {
               $max_size = 20 * 1024 * 1024; // 20 MB
               if ($_FILES['item_image']['size'] <= $max_size) {
                   $image_name = uniqid() . '_' . basename($_FILES['item_image']['name']);
                   $upload_path = __DIR__ . '/../Uploads/' . $image_name;
                   if (move_uploaded_file($_FILES['item_image']['tmp_name'], $upload_path)) {
                       if ($image && file_exists(__DIR__ . '/../Uploads/' . $image)) {
                           unlink(__DIR__ . '/../Uploads/' . $image);
                       }
                       $image = $image_name;
                   } else {
                       $error = "فشل في رفع الصورة.";
                   }
               } else {
                   $error = "حجم الصورة يتجاوز الحد الأقصى (20 ميجا).";
               }
           }

           if ($item_name && $quantity > 0 && !$error) {
               $stmt = $db->prepare("UPDATE factory_outputs SET item_name = ?, quantity = ?, date = ?, image = ?, material_type = ?, material_other = ?, material_unit = ?, material_quantity = ?, material_date = ? WHERE id = ? AND factory_id = ?");
               $stmt->execute([$item_name, $quantity, $date, $image, $material_type ?: null, $material_other ?: null, $material_unit ?: null, $material_quantity ?: null, $material_date ?: null, $output_id, $factory_id]);
               header("Location: factory_outputs.php?factory_id=$factory_id");
               exit;
           } else {
               $error = $error ?: "يرجى إدخال اسم الصنف وكمية صالحة.";
           }
       } catch (PDOException $e) {
           file_put_contents(__DIR__ . '/../debug.log', "خطأ في تحديث الصنف: " . $e->getMessage() . "\n", FILE_APPEND);
           $error = "خطأ أثناء تحديث الصنف: " . $e->getMessage();
       }
   }
   ?>

<div class="settings-container" style="max-width: 900px; margin: 0 auto; padding: var(--spacing-xl) var(--spacing-md);">
    <!-- Page Header -->
    <div class="page-header" style="margin-bottom: var(--spacing-xl);">
        <div class="page-title-wrap">
            <h1 class="page-title" style="display: flex; align-items: center; gap: 10px; margin: 0 0 6px 0; font-size: 1.5rem; font-weight: 700; color: var(--text-color);">
                <i class="fas fa-edit" style="color: var(--primary-color);"></i> تعديل صنف خروج
            </h1>
            <p class="page-subtitle" style="margin: 0; color: var(--text-muted); font-size: 0.95rem;">
                المصنع: <strong style="color: var(--text-color);"><?php echo htmlspecialchars($factory['name']); ?></strong> | الصنف: <strong style="color: var(--primary-color);"><?php echo htmlspecialchars($output['item_name']); ?></strong>
            </p>
        </div>
        <div class="top-actions">
            <a href="factory_outputs.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> رجوع لجدول الخروج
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
                <i class="fas fa-box" style="color: var(--primary-color);"></i> تفاصيل حركة الخروج
            </h3>
        </div>

        <div class="card-body" style="padding: var(--spacing-xl);">
            <form method="POST" enctype="multipart/form-data">
                <div class="form-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: var(--spacing-lg);">
                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px; grid-column: 1 / -1;">
                        <label for="item_name" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-box" style="color: var(--primary-color);"></i> اسم الصنف
                        </label>
                        <input type="text" name="item_name" id="item_name" value="<?php echo htmlspecialchars($output['item_name']); ?>" required class="form-control">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="quantity" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-list-ol" style="color: var(--primary-color);"></i> عدد القطع الخارجة
                        </label>
                        <input type="number" name="quantity" id="quantity" min="1" value="<?php echo $output['quantity']; ?>" required class="form-control" style="font-family: monospace; font-size: 1.1rem; font-weight: 700;">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="date" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-calendar-alt" style="color: var(--primary-color);"></i> تاريخ الخروج
                        </label>
                        <input type="date" name="date" id="date" value="<?php echo htmlspecialchars($output['date']); ?>" required class="form-control">
                    </div>

                    <!-- Image Section -->
                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px; grid-column: 1 / -1; padding: var(--spacing-md); background: var(--bg-surface-elevated, var(--bg-surface)); border-radius: var(--border-radius-md); border: 1px solid var(--border-color);">
                        <label for="item_image" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-image" style="color: var(--primary-color);"></i> صورة الصنف (اختياري - الحد الأقصى 20 ميجا)
                        </label>
                        <input type="file" name="item_image" id="item_image" accept="image/*" class="form-control">
                        <?php if ($output['image']): ?>
                            <div style="display: flex; align-items: center; gap: 12px; margin-top: 8px;">
                                <img src="<?php echo $ASSET_BASE; ?>Uploads/<?php echo htmlspecialchars($output['image']); ?>" alt="صورة الصنف" style="width: 70px; height: 70px; object-fit: cover; border-radius: 8px; border: 1px solid var(--border-color);">
                                <span style="font-size: 0.85rem; color: var(--text-muted);">توجد صورة محفوظة حالياً لهذا الصنف. رفع صورة جديدة سيستبدلها.</span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Materials Header -->
                    <div style="grid-column: 1 / -1; margin-top: var(--spacing-sm);">
                        <h4 style="font-size: 1rem; font-weight: 700; color: var(--text-color); margin: 0 0 4px 0; display: flex; align-items: center; gap: 8px;">
                            <i class="fas fa-boxes" style="color: var(--primary-color);"></i> بيانات الخامات المسلمة مع أمر الخروج (إن وجدت)
                        </h4>
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="material_type" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-cubes" style="color: var(--primary-color);"></i> نوع الخامة
                        </label>
                        <select name="material_type" id="material_type" onchange="toggleMaterialOther(this, 'material-other')" class="form-control">
                            <option value="" <?php echo !$output['material_type'] ? 'selected' : ''; ?>>لا يوجد</option>
                            <option value="استك" <?php echo $output['material_type'] === 'استك' ? 'selected' : ''; ?>>استك</option>
                            <option value="أخرى" <?php echo $output['material_type'] === 'أخرى' ? 'selected' : ''; ?>>أخرى</option>
                        </select>
                        <input type="text" id="material-other" name="material_other" placeholder="أدخل اسم الخامة بالتفصيل" value="<?php echo htmlspecialchars($output['material_other'] ?? ''); ?>" <?php echo $output['material_type'] === 'أخرى' ? '' : 'style="display: none;"'; ?> class="form-control" style="margin-top: 6px;">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="material_unit" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-ruler" style="color: var(--primary-color);"></i> وحدة القياس
                        </label>
                        <select name="material_unit" id="material_unit" class="form-control">
                            <option value="" <?php echo !$output['material_unit'] ? 'selected' : ''; ?>>لا يوجد</option>
                            <option value="كيلو" <?php echo $output['material_unit'] === 'كيلو' ? 'selected' : ''; ?>>كيلو</option>
                            <option value="شيكارة" <?php echo $output['material_unit'] === 'شيكارة' ? 'selected' : ''; ?>>شيكارة</option>
                        </select>
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="material_quantity" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-weight" style="color: var(--primary-color);"></i> كمية الخامة
                        </label>
                        <input type="number" name="material_quantity" id="material_quantity" step="0.01" min="0" value="<?php echo number_format($output['material_quantity'] ?? 0, 2, '.', ''); ?>" class="form-control" style="font-family: monospace;">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="material_date" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-calendar-alt" style="color: var(--primary-color);"></i> تاريخ تسليم الخامات
                        </label>
                        <input type="date" name="material_date" id="material_date" value="<?php echo htmlspecialchars($output['material_date'] ?? ''); ?>" class="form-control">
                    </div>
                </div>

                <div style="display: flex; gap: var(--spacing-md); justify-content: flex-end; margin-top: var(--spacing-xl); padding-top: var(--spacing-md); border-top: 1px solid var(--border-color);">
                    <a href="factory_outputs.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                        <i class="fas fa-times"></i> إلغاء
                    </a>
                    <button type="submit" name="update_output" class="btn btn-primary" style="min-width: 140px;">
                        <i class="fas fa-save"></i> حفظ التعديلات
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="<?php echo $ASSET_BASE; ?>js/edit_output.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>
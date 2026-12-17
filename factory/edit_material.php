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

       $output = $db->prepare("SELECT material_type, material_other, material_unit, material_quantity, material_date FROM factory_outputs WHERE id = ? AND factory_id = ?");
       $output->execute([$output_id, $factory_id]);
       $output = $output->fetch(PDO::FETCH_ASSOC);
       if (!$output) {
           header("Location: factory_outputs.php?factory_id=$factory_id");
           exit;
       }
   } catch (PDOException $e) {
       file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب بيانات المصنع أو الخامة: " . $e->getMessage() . "\n", FILE_APPEND);
       die("خطأ في جلب البيانات.");
   }

   $current_date = date('Y-m-d');

   if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_material'])) {
       $material_type = $_POST['material_type'] ?? '';
       $material_other = $_POST['material_other'] ?? '';
       $material_unit = $_POST['material_unit'] ?? '';
       $material_quantity = $_POST['material_quantity'] ?? null;
       $material_date = $_POST['material_date'] ?? $current_date;

       try {
           if ($material_type && $material_unit && $material_quantity > 0) {
               $stmt = $db->prepare("UPDATE factory_outputs SET material_type = ?, material_other = ?, material_unit = ?, material_quantity = ?, material_date = ? WHERE id = ? AND factory_id = ?");
               $stmt->execute([$material_type, $material_other, $material_unit, $material_quantity, $material_date, $output_id, $factory_id]);
               header("Location: factory_outputs.php?factory_id=$factory_id");
               exit;
           } else {
               $error = "يرجى إدخال نوع الخامة، وحدة الخامة، وكمية صالحة.";
           }
       } catch (PDOException $e) {
           file_put_contents(__DIR__ . '/../debug.log', "خطأ في تحديث الخامة: " . $e->getMessage() . "\n", FILE_APPEND);
           $error = "خطأ أثناء تحديث الخامة: " . $e->getMessage();
       }
   }
   ?>

<div class="settings-container" style="max-width: 800px; margin: 0 auto; padding: var(--spacing-xl) var(--spacing-md);">
    <!-- Page Header -->
    <div class="page-header" style="margin-bottom: var(--spacing-xl);">
        <div class="page-title-wrap">
            <h1 class="page-title" style="display: flex; align-items: center; gap: 10px; margin: 0 0 6px 0; font-size: 1.5rem; font-weight: 700; color: var(--text-color);">
                <i class="fas fa-boxes" style="color: var(--primary-color);"></i> تعديل الخامات المسلمة
            </h1>
            <p class="page-subtitle" style="margin: 0; color: var(--text-muted); font-size: 0.95rem;">
                المصنع: <strong style="color: var(--text-color);"><?php echo htmlspecialchars($factory['name']); ?></strong>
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
                <i class="fas fa-cubes" style="color: var(--primary-color);"></i> تفاصيل حركة الخامات
            </h3>
        </div>

        <div class="card-body" style="padding: var(--spacing-xl);">
            <form method="POST">
                <div class="form-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: var(--spacing-lg);">
                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px; grid-column: 1 / -1;">
                        <label for="material_type" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-box" style="color: var(--primary-color);"></i> نوع الخامة
                        </label>
                        <select name="material_type" id="material_type" onchange="toggleMaterialOther(this, 'material-other')" required class="form-control">
                            <option value="استك" <?php echo $output['material_type'] === 'استك' ? 'selected' : ''; ?>>استك</option>
                            <option value="أخرى" <?php echo $output['material_type'] === 'أخرى' ? 'selected' : ''; ?>>أخرى</option>
                        </select>
                        <input type="text" id="material-other" name="material_other" placeholder="أدخل اسم ونوع الخامة" value="<?php echo htmlspecialchars($output['material_other'] ?? ''); ?>" <?php echo $output['material_type'] === 'أخرى' ? '' : 'style="display: none;"'; ?> class="form-control" style="margin-top: 6px;">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="material_unit" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-ruler" style="color: var(--primary-color);"></i> وحدة القياس
                        </label>
                        <select name="material_unit" id="material_unit" required class="form-control">
                            <option value="كيلو" <?php echo $output['material_unit'] === 'كيلو' ? 'selected' : ''; ?>>كيلو</option>
                            <option value="شيكارة" <?php echo $output['material_unit'] === 'شيكارة' ? 'selected' : ''; ?>>شيكارة</option>
                        </select>
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="material_quantity" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-weight" style="color: var(--primary-color);"></i> عدد / وزن الخامات
                        </label>
                        <input type="number" name="material_quantity" id="material_quantity" step="0.01" min="0" value="<?php echo number_format($output['material_quantity'] ?? 0, 2, '.', ''); ?>" required class="form-control" style="font-family: monospace; font-size: 1.1rem; font-weight: 700;">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px; grid-column: 1 / -1;">
                        <label for="material_date" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-calendar-alt" style="color: var(--primary-color);"></i> تاريخ تسليم الخامات
                        </label>
                        <input type="date" name="material_date" id="material_date" value="<?php echo htmlspecialchars($output['material_date']); ?>" required class="form-control">
                    </div>
                </div>

                <div style="display: flex; gap: var(--spacing-md); justify-content: flex-end; margin-top: var(--spacing-xl); padding-top: var(--spacing-md); border-top: 1px solid var(--border-color);">
                    <a href="factory_outputs.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                        <i class="fas fa-times"></i> إلغاء
                    </a>
                    <button type="submit" name="update_material" class="btn btn-primary" style="min-width: 140px;">
                        <i class="fas fa-save"></i> حفظ التعديلات
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="<?php echo $ASSET_BASE; ?>js/edit_material.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>
<?php
   require_once __DIR__ . '/../header.php';
   require_once __DIR__ . '/../config.php';

   $factory_id = $_GET['factory_id'] ?? 0;
   $advance_id = $_GET['advance_id'] ?? 0;

   try {
       $factory = $db->prepare("SELECT name FROM factories WHERE id = ?");
       $factory->execute([$factory_id]);
       $factory = $factory->fetch(PDO::FETCH_ASSOC);
       if (!$factory) {
           header("Location: factories_index.php");
           exit;
       }

       $advance = $db->prepare("SELECT type, thread_color, thread_quantity, thread_price_per_kg, cash_amount, date FROM factory_advances WHERE id = ? AND factory_id = ?");
       $advance->execute([$advance_id, $factory_id]);
       $advance = $advance->fetch(PDO::FETCH_ASSOC);
       if (!$advance) {
           header("Location: factory_outputs.php?factory_id=$factory_id");
           exit;
       }
   } catch (PDOException $e) {
       file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب بيانات المصنع أو السُلفة: " . $e->getMessage() . "\n", FILE_APPEND);
       die("خطأ في جلب البيانات.");
   }

   $current_date = date('Y-m-d');

   if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_advance'])) {
       $type = $_POST['type'] ?? '';
       $date = $_POST['date'] ?? $current_date;
       $error = '';

       try {
           if ($type === 'thread') {
               $thread_color = $_POST['thread_color'] ?? '';
               $thread_quantity = $_POST['thread_quantity'] ?? 0;
               $thread_price_per_kg = $_POST['thread_price_per_kg'] ?? 0;
               if ($thread_color && isset(factoryMaterialKinds()[$thread_color]) && $thread_quantity > 0 && $thread_price_per_kg > 0) {
                   $stmt = $db->prepare("UPDATE factory_advances SET type = ?, thread_color = ?, thread_quantity = ?, thread_price_per_kg = ?, cash_amount = NULL, date = ? WHERE id = ? AND factory_id = ?");
                   $stmt->execute([$type, $thread_color, $thread_quantity, $thread_price_per_kg, $date, $advance_id, $factory_id]);
               } else {
                   $error = "يرجى إدخال لون الخيط، عدد الكيلو، وسعر الكيلو بشكل صحيح.";
               }
           } elseif ($type === 'cash') {
               $cash_amount = $_POST['cash_amount'] ?? 0;
               if ($cash_amount > 0) {
                   $stmt = $db->prepare("UPDATE factory_advances SET type = ?, thread_color = NULL, thread_quantity = NULL, thread_price_per_kg = NULL, cash_amount = ?, date = ? WHERE id = ? AND factory_id = ?");
                   $stmt->execute([$type, $cash_amount, $date, $advance_id, $factory_id]);
               } else {
                   $error = "يرجى إدخال مبلغ نقدي صالح.";
               }
           }

           if (!$error) {
               header("Location: factory_outputs.php?factory_id=$factory_id");
               exit;
           }
       } catch (PDOException $e) {
           file_put_contents(__DIR__ . '/../debug.log', "خطأ في تحديث السُلفة: " . $e->getMessage() . "\n", FILE_APPEND);
           $error = "خطأ أثناء تحديث السُلفة: " . $e->getMessage();
       }
   }
   ?>

<div class="settings-container" style="max-width: 850px; margin: 0 auto; padding: var(--spacing-xl) var(--spacing-md);">
    <!-- Page Header -->
    <div class="page-header" style="margin-bottom: var(--spacing-xl);">
        <div class="page-title-wrap">
            <h1 class="page-title" style="display: flex; align-items: center; gap: 10px; margin: 0 0 6px 0; font-size: 1.5rem; font-weight: 700; color: var(--text-color);">
                <i class="fas fa-edit" style="color: var(--primary-color);"></i> تعديل سُلفة (خامات / نقدية)
            </h1>
            <p class="page-subtitle" style="margin: 0; color: var(--text-muted); font-size: 0.95rem;">
                المصنع: <strong style="color: var(--text-color);"><?php echo htmlspecialchars($factory['name']); ?></strong>
            </p>
        </div>
        <div class="top-actions">
            <a href="factory_outputs.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> رجوع لجدول الخروج والسُلف
            </a>
        </div>
    </div>

    <?php if (isset($error) && $error): ?>
        <div class="alert alert-danger" style="margin-bottom: var(--spacing-lg); padding: var(--spacing-md); border-radius: var(--border-radius-md); background: rgba(239, 68, 68, 0.1); border: 1px solid #ef4444; color: #ef4444; display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-exclamation-triangle"></i>
            <span><?php echo htmlspecialchars($error); ?></span>
        </div>
    <?php endif; ?>

    <div class="card" style="margin-bottom: var(--spacing-xl);">
        <div class="card-header" style="padding: var(--spacing-md) var(--spacing-lg); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
            <h3 class="card-title" style="margin: 0; font-size: 1.15rem; font-weight: 600;">
                <i class="fas fa-hand-holding-usd" style="color: var(--primary-color);"></i> تفاصيل حركة السُلفة
            </h3>
        </div>

        <div class="card-body" style="padding: var(--spacing-xl);">
            <form method="POST">
                <div class="form-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: var(--spacing-lg);">
                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px; grid-column: 1 / -1;">
                        <label for="type" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-exchange-alt" style="color: var(--primary-color);"></i> نوع السُلفة
                        </label>
                        <select name="type" id="type" onchange="toggleAdvanceType(this)" class="form-control" style="font-weight: 600;">
                            <option value="thread" <?php echo $advance['type'] === 'thread' ? 'selected' : ''; ?>>خامات / خيط</option>
                            <option value="cash" <?php echo $advance['type'] === 'cash' ? 'selected' : ''; ?>>سُلفة نقدية</option>
                        </select>
                    </div>

                    <!-- Thread Fields Container -->
                    <div id="thread-fields" style="grid-column: 1 / -1; display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: var(--spacing-lg); padding: var(--spacing-md); background: var(--bg-surface-elevated, var(--bg-surface)); border-radius: var(--border-radius-md); border: 1px solid var(--border-color);">
                        <div class="form-group" style="display: flex; flex-direction: column; gap: 6px; grid-column: 1 / -1;">
                            <label for="thread_color" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                                <i class="fas fa-palette" style="color: var(--primary-color);"></i> لون أو صنف الخامة
                            </label>
                            <select name="thread_color" id="thread_color" class="form-control">
                                <option value="ألوان" <?php echo $advance['thread_color'] === 'ألوان' ? 'selected' : ''; ?>>ألوان</option>
                                <option value="أبيض وأسود" <?php echo $advance['thread_color'] === 'أبيض وأسود' ? 'selected' : ''; ?>>أبيض وأسود</option>
                                <option value="بكرات مغلفة (شركات)" <?php echo $advance['thread_color'] === 'بكرات مغلفة (شركات)' ? 'selected' : ''; ?>>بكرات مغلفة (شركات) — بالعدد</option>
                                <option value="استك" <?php echo $advance['thread_color'] === 'استك' ? 'selected' : ''; ?>>استك</option>
                            </select>
                        </div>

                        <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                            <label for="thread_quantity" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                                <i class="fas fa-weight" style="color: var(--primary-color);"></i> الكمية (كيلو أو عدد حسب الصنف)
                            </label>
                            <input type="number" name="thread_quantity" id="thread_quantity" step="0.01" min="0" value="<?php echo number_format($advance['thread_quantity'] ?? 0, 2, '.', ''); ?>" class="form-control" style="font-family: monospace; font-size: 1.1rem; font-weight: 700;">
                        </div>

                        <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                            <label for="thread_price_per_kg" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                                <i class="fas fa-pound-sign" style="color: var(--primary-color);"></i> السعر للوحدة / الكيلو (جنيه)
                            </label>
                            <input type="number" name="thread_price_per_kg" id="thread_price_per_kg" step="0.01" min="0" value="<?php echo number_format($advance['thread_price_per_kg'] ?? 0, 2, '.', ''); ?>" class="form-control" style="font-family: monospace; font-size: 1.1rem; font-weight: 700;">
                        </div>

                        <div style="grid-column: 1 / -1; padding: var(--spacing-sm) var(--spacing-md); background: rgba(59, 130, 246, 0.05); border-radius: var(--border-radius-sm); border: 1px dashed rgba(59, 130, 246, 0.3); display: flex; justify-content: space-between; align-items: center;">
                            <span style="font-weight: 600; color: var(--text-color); font-size: 0.9rem;">
                                <i class="fas fa-calculator" style="color: var(--primary-color);"></i> إجمالي قيمة خامات السُلفة:
                            </span>
                            <div style="display: flex; align-items: baseline; gap: 6px;">
                                <span id="thread-total" style="font-size: 1.35rem; font-weight: 800; font-family: monospace; color: var(--primary-color);">
                                    <?php echo number_format(($advance['thread_quantity'] ?? 0) * ($advance['thread_price_per_kg'] ?? 0), 2); ?>
                                </span>
                                <span style="font-size: 0.85rem; color: var(--text-muted);">جنيه</span>
                            </div>
                        </div>
                    </div>

                    <!-- Cash Fields Container -->
                    <div id="cash-fields" style="grid-column: 1 / -1; display: none;">
                        <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                            <label for="cash_amount" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                                <i class="fas fa-money-bill-wave" style="color: #10b981;"></i> المبلغ النقدي (جنيه)
                            </label>
                            <input type="number" name="cash_amount" id="cash_amount" step="0.01" min="0" value="<?php echo number_format($advance['cash_amount'] ?? 0, 2, '.', ''); ?>" class="form-control" style="font-family: monospace; font-size: 1.1rem; font-weight: 700;">
                        </div>
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px; grid-column: 1 / -1;">
                        <label for="date" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-calendar-alt" style="color: var(--primary-color);"></i> تاريخ السُلفة
                        </label>
                        <input type="date" name="date" id="date" value="<?php echo htmlspecialchars($advance['date']); ?>" required class="form-control">
                    </div>
                </div>

                <div style="display: flex; gap: var(--spacing-md); justify-content: flex-end; margin-top: var(--spacing-xl); padding-top: var(--spacing-md); border-top: 1px solid var(--border-color);">
                    <a href="factory_outputs.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                        <i class="fas fa-times"></i> إلغاء
                    </a>
                    <button type="submit" name="update_advance" class="btn btn-primary" style="min-width: 140px;">
                        <i class="fas fa-save"></i> حفظ التعديلات
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="<?php echo $ASSET_BASE; ?>js/edit_advance.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>
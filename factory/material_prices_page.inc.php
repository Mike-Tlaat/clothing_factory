<?php
/**
 * صفحة أسعار مشتركة (خيط / استك). تُستدعى من thread_prices.php و elastic_prices.php
 * تدعم التسعيرة العامة أو التسعيرة الخاصة بالمصنع مع أولوية الاستدعاء والاحتياطي.
 * المتغيرات المطلوبة قبل التضمين: $page_title, $page_icon, $price_items (label => item_key/unit), $back_url, $self, $factory_id, $general_url
 * واختيارياً: $specific_title, $general_title
 */
if (!isset($db) || !isset($price_items)) { http_response_code(403); exit; }

$message = '';
$error = '';
$factory_id = intval($factory_id ?? 0);
$is_specific = ($factory_id > 0);
$factory_data = null;

$spec_title_display = $specific_title ?? ('أسعار ' . $page_title . ' المصنع');
$gen_title_display = $general_title ?? ($page_title . ' العامة');

try {
    if ($is_specific) {
        $fac_stmt = $db->prepare("SELECT id, name, phone FROM factories WHERE id = ?");
        $fac_stmt->execute([$factory_id]);
        $factory_data = $fac_stmt->fetch(PDO::FETCH_ASSOC);
        if (!$factory_data) {
            throw new Exception("المصنع المطلوب غير موجود.");
        }
    }

    // إضافة أو تخصيص سعر لبند واحد (في الوضع الخاص)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['add_price']) || isset($_POST['save_custom_price'])) && $is_specific) {
        $item_key = trim($_POST['item_key'] ?? '');
        $price_val = floatval($_POST['price_per_unit'] ?? $_POST['price'] ?? 0);

        $valid_keys = array_column(array_values($price_items), 'key');
        if (!$item_key || !in_array($item_key, $valid_keys)) {
            throw new Exception("يرجى اختيار بند صالح من قائمة الخامات.");
        }
        if ($price_val < 0) {
            throw new Exception("سعر الخامة لا يمكن أن يكون أقل من الصفر.");
        }

        $stmt = $db->prepare("INSERT INTO factory_specific_material_prices (factory_id, item_key, price) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE price = VALUES(price), updated_at = NOW()");
        $stmt->execute([$factory_id, $item_key, round($price_val, 2)]);

        header("Location: " . $self . "saved=1");
        exit;
    }

    // حذف سعر خاص واستعادة العام (في الوضع الخاص)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['delete_price']) || isset($_POST['reset_item'])) && $is_specific) {
        $item_key = trim($_POST['item_key'] ?? '');
        if ($item_key) {
            $del_stmt = $db->prepare("DELETE FROM factory_specific_material_prices WHERE factory_id = ? AND item_key = ?");
            $del_stmt->execute([$factory_id, $item_key]);
            header("Location: " . $self . "reset=1");
            exit;
        }
    }

    // حفظ جميع الأسعار دفعة واحدة (في الوضع العام)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_prices'])) {
        $db->beginTransaction();
        if ($is_specific) {
            $stmt = $db->prepare("INSERT INTO factory_specific_material_prices (factory_id, item_key, price) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE price = VALUES(price), updated_at = NOW()");
            foreach ($price_items as $label => $meta) {
                $raw = $_POST['price'][$meta['key']] ?? null;
                if ($raw === null || $raw === '') continue;
                if (!is_numeric($raw) || floatval($raw) < 0) {
                    throw new Exception("قيمة السعر غير صحيحة: " . $label);
                }
                $stmt->execute([$factory_id, $meta['key'], round(floatval($raw), 2)]);
            }
        } else {
            $stmt = $db->prepare("UPDATE material_prices SET price = ? WHERE item_key = ?");
            foreach ($price_items as $label => $meta) {
                $raw = $_POST['price'][$meta['key']] ?? null;
                if ($raw === null || $raw === '') continue;
                if (!is_numeric($raw) || floatval($raw) < 0) {
                    throw new Exception("قيمة السعر غير صحيحة: " . $label);
                }
                $stmt->execute([round(floatval($raw), 2), $meta['key']]);
            }
        }
        $db->commit();
        header("Location: " . $self . "saved=1");
        exit;
    }

    // جلب الأسعار العامة كمرجع أساسي
    $general_prices = $db->query("SELECT item_key, price FROM material_prices")->fetchAll(PDO::FETCH_KEY_PAIR);
    $general_updated = $db->query("SELECT item_key, updated_at FROM material_prices")->fetchAll(PDO::FETCH_KEY_PAIR);

    // جلب الأسعار الخاصة بالمصنع إن وجدت
    $specific_rows = [];
    $custom_items_list = [];
    if ($is_specific) {
        $spec_stmt = $db->prepare("SELECT item_key, price, updated_at FROM factory_specific_material_prices WHERE factory_id = ?");
        $spec_stmt->execute([$factory_id]);
        $specific_rows = $spec_stmt->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);

        foreach ($price_items as $label => $meta) {
            $k = $meta['key'];
            if (isset($specific_rows[$k])) {
                $custom_items_list[] = [
                    'key' => $k,
                    'label' => $label,
                    'unit' => $meta['unit'],
                    'price' => floatval($specific_rows[$k]['price']),
                    'updated_at' => $specific_rows[$k]['updated_at'] ?? null
                ];
            }
        }
    }

} catch (Exception $e) {
    if ($db->inTransaction()) $db->rollBack();
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في material_prices_page: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}

if (!empty($_GET['saved'])) {
    $message = $is_specific
        ? 'تم حفظ التسعيرة الخاصة بهذا المصنع بنجاح. تسري هذه الأسعار بأولوية أولى عند صرف الخامات والسُلف.'
        : 'تم حفظ الأسعار العامة بنجاح. تسري على المصانع التي تعتمد على التسعيرة العامة تلقائياً.';
}
if (!empty($_GET['reset'])) {
    $message = 'تم حذف السعر الخاص بنجاح والاعتماد على السعر العام كبديل معتمد تلقائياً.';
}
?>

<main class="settings-container" style="max-width: 1250px; margin: 0 auto; padding: var(--spacing-xl) var(--spacing-md);">
    <?php if ($error): ?>
        <div class="alert alert-danger" style="margin-bottom: var(--space-4); display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-exclamation-circle"></i>
            <div><?php echo htmlspecialchars($error); ?></div>
        </div>
        <div style="margin-top: 15px;">
            <a href="<?php echo htmlspecialchars($back_url); ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> <span>رجوع</span>
            </a>
        </div>
    <?php else: ?>

        <!-- Page Header -->
        <div class="page-header" style="margin-bottom: var(--spacing-lg); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
            <div>
                <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px; flex-wrap: wrap;">
                    <h1 class="page-title" style="margin: 0; font-size: 1.55rem; font-weight: 800; color: var(--text-color); display: flex; align-items: center; gap: 10px;">
                        <i class="fas <?php echo $page_icon; ?>" style="color: var(--primary-color);"></i>
                        <?php if ($is_specific): ?>
                            كشف <?php echo htmlspecialchars($spec_title_display); ?> - <?php echo htmlspecialchars($factory_data['name']); ?>
                        <?php else: ?>
                            <?php echo htmlspecialchars($gen_title_display); ?>
                        <?php endif; ?>
                    </h1>
                    <?php if ($is_specific): ?>
                        <span class="badge badge-warning" style="padding: 5px 12px; border-radius: 20px; font-weight: 700; font-size: 0.85rem;">
                            <i class="fas fa-lock"></i> تسعيرة خاصة بهذا المصنع حصراً
                        </span>
                    <?php else: ?>
                        <span class="badge badge-primary" style="padding: 5px 12px; border-radius: 20px; font-weight: 700; font-size: 0.85rem;">
                            <i class="fas fa-globe"></i> تسعيرة عامة لجميع المصانع
                        </span>
                    <?php endif; ?>
                </div>
                <p class="page-subtitle" style="margin: 0; color: var(--text-muted); font-size: 0.92rem;">
                    <?php if ($is_specific): ?>
                        جدول <?php echo htmlspecialchars($spec_title_display); ?> المعتمد لـ <strong><?php echo htmlspecialchars($factory_data['name']); ?></strong>. تسري هذه الأسعار <strong>بأولوية أولى</strong> عند صرف الخامات، وإذا لم يتوفر بند هنا يؤخذ تلقائياً من الأسعار العامة.
                    <?php else: ?>
                        تحديد وتعديل <?php echo htmlspecialchars($gen_title_display); ?> المعتمدة لحساب سُلف ومستحقات التشغيل بالمصانع (تسري تلقائياً على كل المصانع التي لم يُحدد لها سعر خاص).
                    <?php endif; ?>
                </p>
            </div>
            <div class="top-actions" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                <?php if ($is_specific): ?>
                    <a href="<?php echo htmlspecialchars($back_url); ?>" class="btn btn-secondary" style="font-weight: 600;">
                        <i class="fas fa-arrow-right"></i> <span>مركز عمليات المصنع</span>
                    </a>
                    <a href="<?php echo htmlspecialchars($general_url); ?>" class="btn btn-secondary" title="عرض وتعديل كشف الأسعار العامة" style="font-weight: 600;">
                        <i class="fas fa-cubes"></i> <span>الأسعار العامة</span>
                    </a>
                <?php else: ?>
                    <a href="<?php echo htmlspecialchars($back_url); ?>" class="btn btn-secondary" style="font-weight: 600;">
                        <i class="fas fa-arrow-right"></i> <span>قائمة المصانع</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success" style="margin-bottom: var(--space-4); display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-check-circle"></i>
                <div><?php echo htmlspecialchars($message); ?></div>
            </div>
        <?php endif; ?>

        <?php if ($is_specific): ?>
            <!-- Priority explanation banner -->
            <div class="card" style="margin-bottom: var(--space-5); background: rgba(59, 130, 246, 0.05); border: 1px solid rgba(59, 130, 246, 0.25); border-radius: 10px; padding: 12px 18px;">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <i class="fas fa-info-circle text-primary" style="font-size: 1.3rem;"></i>
                    <div style="font-size: 0.9rem; color: var(--text-color); line-height: 1.5;">
                        <strong>نظام أولوية التسعير لهذا المصنع:</strong>
                        عند صرف خامات لـ <strong><?php echo htmlspecialchars($factory_data['name']); ?></strong>، يبحث النظام أولاً في قائمته الخاصة أدناه. فإذا وُجد البند اعتُمد سعره الخاص، وإن لم يُسجل هنا يتم استدعاء السعر من <strong>الأسعار العامة</strong> تلقائياً.
                    </div>
                </div>
            </div>

            <!-- Add / Customize Price Card -->
            <div class="card" id="custom-price-form-card" style="margin-bottom: var(--space-6); background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 12px; box-shadow: var(--shadow-sm); overflow: hidden;">
                <div class="card-header" style="padding: 14px 20px; background: var(--bg-subtle); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
                    <h2 class="card-title" style="margin: 0; font-size: 1.05rem; font-weight: 700; color: var(--text-color);">
                        <i class="fas fa-plus-circle" style="color: var(--primary-color);"></i>
                        إضافة أو تخصيص سعر خاص بـ (<?php echo htmlspecialchars($factory_data['name']); ?>)
                    </h2>
                    <span class="badge badge-warning" style="font-weight: 600; padding: 4px 10px; border-radius: 6px;">
                        <i class="fas fa-tag"></i> سعر خاص
                    </span>
                </div>
                <div class="card-body" style="padding: 18px 20px;">
                    <form method="POST">
                        <div class="form-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px;">
                            <div class="form-group" style="margin-bottom: 0;">
                                <label for="item_key" style="display: block; margin-bottom: 6px; font-weight: 600; font-size: 0.88rem; color: var(--text-color);">
                                    <i class="fas fa-box" style="color: var(--primary-color);"></i> اسم البند / الخامة
                                </label>
                                <select id="item_key" name="item_key" required
                                        style="width: 100%; height: 40px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); padding: 0 12px; font-weight: 600;">
                                    <option value="">-- اختر البند المطلوب تخصيصه --</option>
                                    <?php foreach ($price_items as $label => $meta): ?>
                                        <?php
                                            $k = $meta['key'];
                                            $gp = floatval($general_prices[$k] ?? 0);
                                            $unit_lbl = $meta['unit'] === 'piece' ? 'بالبكرة' : 'بالكيلو';
                                        ?>
                                        <option value="<?php echo htmlspecialchars($k); ?>"
                                                data-genprice="<?php echo $gp; ?>"
                                                data-unit="<?php echo $unit_lbl; ?>"
                                                data-label="<?php echo htmlspecialchars($label); ?>">
                                            <?php echo htmlspecialchars($label); ?> (<?php echo $unit_lbl; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group" style="margin-bottom: 0;">
                                <label for="price_per_unit" style="display: block; margin-bottom: 6px; font-weight: 600; font-size: 0.88rem; color: var(--text-color);">
                                    <i class="fas fa-money-bill-wave" style="color: #10b981;"></i> السعر الخاص المعتمد (جنيه)
                                </label>
                                <input type="number" id="price_per_unit" name="price_per_unit" step="0.01" min="0" placeholder="0.00" required
                                       style="width: 100%; height: 40px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); padding: 0 12px; font-weight: 700; font-family: monospace;">
                            </div>
                        </div>
                        <div style="margin-top: 16px; display: flex; justify-content: flex-end;">
                            <button type="submit" name="add_price" class="btn btn-primary" style="height: 40px; padding: 0 22px; font-weight: 600; display: inline-flex; align-items: center; gap: 8px;">
                                <i class="fas fa-save"></i> <span>حفظ التسعيرة</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Specific Prices List Card -->
            <div class="card" style="margin-bottom: var(--space-6); background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 12px; box-shadow: var(--shadow-sm); overflow: hidden;">
                <div class="card-header" style="padding: 14px 20px; background: var(--bg-subtle); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <h2 class="card-title" style="margin: 0; font-size: 1.1rem; font-weight: 700; color: var(--text-color);">
                            <i class="fas fa-list"></i>
                            جدول <?php echo htmlspecialchars($spec_title_display); ?> الخاصة بـ <?php echo htmlspecialchars($factory_data['name']); ?>
                        </h2>
                        <span class="badge badge-primary" style="font-weight: 700; padding: 4px 10px; border-radius: 6px;">
                            <?php echo count($custom_items_list); ?> أصناف مسجلة
                        </span>
                    </div>
                    <?php if (empty($custom_items_list)): ?>
                        <span class="badge badge-warning" style="padding: 4px 10px; border-radius: 6px; font-size: 0.85rem;">
                            <i class="fas fa-info-circle"></i> لا توجد أسعار خاصة، سيعتمد المصنع على الأسعار العامة تلقائياً
                        </span>
                    <?php endif; ?>
                </div>
                <div class="table-container" style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; text-align: right;">
                        <thead style="background: var(--primary); color: var(--primary-contrast);">
                            <tr>
                                <th style="width: 70px; text-align: center; padding: 12px; font-weight: 600; color: var(--primary-contrast);"><i class="fas fa-list-ol"></i> #</th>
                                <th style="padding: 12px 16px; font-weight: 600; color: var(--primary-contrast);"><i class="fas fa-box"></i> البند / الخامة</th>
                                <th style="width: 160px; text-align: center; padding: 12px 16px; font-weight: 600; color: var(--primary-contrast);"><i class="fas fa-ruler"></i> وحدة الحساب</th>
                                <th style="width: 180px; padding: 12px 16px; font-weight: 600; color: var(--primary-contrast);"><i class="fas fa-coins"></i> السعر الخاص المعتمد</th>
                                <th style="width: 160px; text-align: center; padding: 12px 16px; font-weight: 600; color: var(--primary-contrast);"><i class="fas fa-tag"></i> نوع التسعيرة</th>
                                <th style="width: 140px; text-align: center; padding: 12px 16px; font-weight: 600; color: var(--primary-contrast);"><i class="fas fa-cogs"></i> الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($custom_items_list)): ?>
                                <?php foreach ($custom_items_list as $index => $c_item): ?>
                                    <tr style="border-bottom: 1px solid var(--border-color);">
                                        <td style="text-align: center; font-weight: bold; padding: 12px; color: var(--text-muted);"><?php echo $index + 1; ?></td>
                                        <td style="font-weight: 700; color: var(--text-primary); padding: 12px 16px; font-size: 1.02rem;">
                                            <?php echo htmlspecialchars($c_item['label']); ?>
                                        </td>
                                        <td style="text-align: center; padding: 12px 16px;">
                                            <span class="badge" style="background: var(--bg-subtle); color: var(--text-muted); padding: 4px 10px; border-radius: 6px; font-weight: 600;">
                                                <?php echo $c_item['unit'] === 'piece' ? 'بالعدد (بكرة)' : 'بالكيلو (KG)'; ?>
                                            </span>
                                        </td>
                                        <td style="font-weight: 800; color: var(--success); font-size: 1.1rem; padding: 12px 16px; font-family: monospace;">
                                            <?php echo number_format($c_item['price'], 2); ?> ج.م
                                        </td>
                                        <td style="text-align: center; padding: 12px 16px;">
                                            <span class="badge badge-warning" style="padding: 4px 10px; border-radius: 6px; font-weight: 600; font-size: 0.82rem;">
                                                <i class="fas fa-star"></i> خاصة بالمصنع
                                            </span>
                                        </td>
                                        <td style="text-align: center; padding: 12px 16px;">
                                            <div style="display: flex; gap: 6px; justify-content: center; align-items: center;">
                                                <button type="button" class="btn btn-secondary btn-sm"
                                                        onclick="prefillCustomPrice('<?php echo htmlspecialchars($c_item['key']); ?>', <?php echo floatval($c_item['price']); ?>)"
                                                        title="تعديل السعر" style="padding: 5px 10px;">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <form method="POST" onsubmit="return confirm('هل أنت متأكد من حذف هذا السعر؟');" style="display: inline; margin: 0;">
                                                    <input type="hidden" name="item_key" value="<?php echo htmlspecialchars($c_item['key']); ?>">
                                                    <button type="submit" name="delete_price" class="btn btn-danger btn-sm" title="حذف والعودة للعام" style="padding: 5px 10px;">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 35px 20px;">
                                        <i class="fas fa-folder-open" style="font-size: 2rem; display: block; margin-bottom: 8px; opacity: 0.5;"></i>
                                        لم يتم تسجيل أي أسعار خاصة بهذا المصنع حتى الآن.<br>
                                        <span style="font-size: 0.88rem; color: var(--text-muted);">
                                            عند صرف الخامات لهذا المصنع، سيتم استخدام الأسعار العامة تلقائياً كبديل معتمد.
                                        </span>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Reference Table for General Prices -->
            <div class="card" style="margin-bottom: var(--space-6); background: var(--bg-surface); border: 1px dashed var(--border-color); border-radius: 12px; overflow: hidden;">
                <div class="card-header" style="padding: 12px 20px; background: var(--bg-subtle); border-bottom: 1px dashed var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <i class="fas fa-info-circle" style="color: var(--info);"></i>
                        <h3 style="margin: 0; font-size: 0.98rem; font-weight: 700; color: var(--text-color);">
                            قائمة الأسعار العامة المعتمدة (الاحتياطية التلقائية)
                        </h3>
                    </div>
                    <span class="badge" style="background: var(--info-light); color: var(--info); font-size: 0.8rem; padding: 4px 10px; border-radius: 6px;">
                        تُستخدم تلقائياً عند عدم وجود سعر خاص للبند
                    </span>
                </div>
                <div class="table-container" style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; text-align: right; font-size: 0.92rem;">
                        <thead style="background: var(--bg-subtle);">
                            <tr>
                                <th style="width: 60px; text-align: center; padding: 10px; color: var(--text-muted);">#</th>
                                <th style="padding: 10px 16px; color: var(--text-muted);">اسم الخامة في التسعيرة العامة</th>
                                <th style="padding: 10px 16px; color: var(--text-muted); text-align: center; width: 140px;">وحدة الحساب</th>
                                <th style="padding: 10px 16px; color: var(--text-muted); width: 160px;">السعر العام</th>
                                <th style="padding: 10px 16px; color: var(--text-muted); text-align: center; width: 160px;">الحالة لهذا المصنع</th>
                                <th style="text-align: center; padding: 10px 16px; color: var(--text-muted); width: 180px;">إجراء سريع</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $gen_idx = 0; ?>
                            <?php foreach ($price_items as $label => $meta): ?>
                                <?php
                                    $gen_idx++;
                                    $k = $meta['key'];
                                    $gen_p = floatval($general_prices[$k] ?? 0);
                                    $is_customized = isset($specific_rows[$k]);
                                    $custom_p = $is_customized ? floatval($specific_rows[$k]['price']) : null;
                                ?>
                                <tr style="border-bottom: 1px solid var(--border-color-subtle);">
                                    <td style="text-align: center; color: var(--text-muted); padding: 10px;"><?php echo $gen_idx; ?></td>
                                    <td style="padding: 10px 16px; font-weight: 600; color: var(--text-color);"><?php echo htmlspecialchars($label); ?></td>
                                    <td style="text-align: center; padding: 10px 16px;">
                                        <span class="badge" style="background: var(--bg-subtle); color: var(--text-muted); padding: 3px 8px; border-radius: 4px; font-size: 0.8rem;">
                                            <?php echo $meta['unit'] === 'piece' ? 'بكرة' : 'كجم'; ?>
                                        </span>
                                    </td>
                                    <td style="padding: 10px 16px; font-weight: 700; color: var(--text-muted); font-family: monospace;">
                                        <?php echo number_format($gen_p, 2); ?> ج.م
                                    </td>
                                    <td style="text-align: center; padding: 10px 16px;">
                                        <?php if ($is_customized): ?>
                                            <span class="badge badge-warning" style="padding: 3px 8px; border-radius: 4px; font-size: 0.8rem; font-weight: 600;">
                                                مخصص (<?php echo number_format($custom_p, 2); ?> ج.م)
                                            </span>
                                        <?php else: ?>
                                            <span class="badge badge-success" style="padding: 3px 8px; border-radius: 4px; font-size: 0.8rem; font-weight: 600;">
                                                يعتمد العام تلقائياً
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: center; padding: 10px 16px;">
                                        <button type="button" class="btn btn-secondary btn-sm"
                                                onclick="prefillCustomPrice('<?php echo htmlspecialchars($k); ?>', <?php echo $is_customized ? $custom_p : $gen_p; ?>)"
                                                style="padding: 4px 12px; font-size: 0.82rem; display: inline-flex; align-items: center; gap: 5px;">
                                            <i class="fas fa-copy"></i> تخصيص لهذا المصنع
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <script>
            function prefillCustomPrice(itemKey, price) {
                const select = document.getElementById('item_key');
                const priceInput = document.getElementById('price_per_unit');
                if (select) {
                    select.value = itemKey;
                }
                if (priceInput) {
                    priceInput.value = (price !== null && price !== undefined) ? Number(price).toFixed(2) : '';
                }
                const formCard = document.getElementById('custom-price-form-card') || select;
                if (formCard) {
                    formCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                if (priceInput) {
                    priceInput.focus();
                    priceInput.select();
                }
            }

            document.addEventListener('DOMContentLoaded', function() {
                const select = document.getElementById('item_key');
                const priceInput = document.getElementById('price_per_unit');
                if (select && priceInput) {
                    select.addEventListener('change', function() {
                        const opt = select.options[select.selectedIndex];
                        if (opt && opt.dataset.genprice && (!priceInput.value || priceInput.value == 0)) {
                            priceInput.value = Number(opt.dataset.genprice).toFixed(2);
                        }
                    });
                }
            });
            </script>

        <?php else: ?>
            <!-- Current General Prices Card -->
            <div class="card" style="margin-bottom: var(--space-6); background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 12px; box-shadow: var(--shadow-sm); overflow: hidden;">
                <div class="card-header" style="padding: 14px 20px; background: var(--bg-subtle); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <h2 class="card-title" style="margin: 0; font-size: 1.1rem; font-weight: 700; color: var(--text-color);">
                            <i class="fas fa-coins" style="color: var(--primary-color);"></i>
                            قائمة <?php echo htmlspecialchars($gen_title_display); ?> المعتمدة
                        </h2>
                    </div>
                    <span class="badge" style="background: rgba(79, 70, 229, 0.12); color: var(--primary-color); font-weight: 700; padding: 4px 10px; border-radius: 6px;">
                        <i class="fas fa-tags"></i> <?php echo count($price_items); ?> بنود خامات
                    </span>
                </div>
                <div class="table-container" style="overflow-x: auto; margin-bottom: 0;">
                    <table style="width: 100%; border-collapse: collapse; text-align: right;">
                        <thead style="background: var(--primary); color: var(--primary-contrast);">
                            <tr>
                                <th style="padding: 12px 16px; font-weight: 600; color: var(--primary-contrast);"><i class="fas fa-box"></i> البند / النوع</th>
                                <th style="width: 20%; padding: 12px 16px; font-weight: 600; color: var(--primary-contrast); text-align: center;"><i class="fas fa-ruler"></i> وحدة الحساب</th>
                                <th style="width: 25%; padding: 12px 16px; font-weight: 600; color: var(--primary-contrast);"><i class="fas fa-money-bill"></i> السعر العام المعتمد</th>
                                <th style="width: 30%; padding: 12px 16px; font-weight: 600; color: var(--primary-contrast);"><i class="fas fa-clock"></i> تاريخ آخر تحديث</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($price_items as $label => $meta): ?>
                                <?php
                                    $key = $meta['key'];
                                    $gen_price = floatval($general_prices[$key] ?? 0);
                                    $upd_date = $general_updated[$key] ?? '-';
                                ?>
                                <tr style="border-bottom: 1px solid var(--border-color);">
                                    <td style="font-weight: 700; color: var(--text-primary); padding: 12px 16px; font-size: 1.02rem;">
                                        <?php echo htmlspecialchars($label); ?>
                                    </td>
                                    <td style="text-align: center; padding: 12px 16px;">
                                        <span class="badge" style="background: var(--bg-subtle); color: var(--text-muted); padding: 4px 10px; border-radius: 6px; font-weight: 600;">
                                            <?php echo $meta['unit'] === 'piece' ? 'بالعدد (بكرة)' : 'بالكيلو (KG)'; ?>
                                        </span>
                                    </td>
                                    <td style="font-weight: 800; color: var(--success); font-size: 1.15rem; padding: 12px 16px; font-family: monospace;">
                                        <?php echo number_format($gen_price, 2); ?> ج.م
                                    </td>
                                    <td style="padding: 12px 16px; color: var(--text-muted);"><?php echo htmlspecialchars($upd_date); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Edit General Prices Card -->
            <div class="card" style="margin-bottom: var(--space-6); background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 12px; box-shadow: var(--shadow-sm); overflow: hidden;">
                <div class="card-header" style="padding: 14px 20px; background: var(--bg-subtle); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
                    <h2 class="card-title" style="margin: 0; font-size: 1.05rem; font-weight: 700; color: var(--text-color);">
                        <i class="fas fa-edit" style="color: var(--primary-color);"></i>
                        تعديل وحفظ <?php echo htmlspecialchars($gen_title_display); ?>
                    </h2>
                    <span class="badge" style="background: rgba(79, 70, 229, 0.12); color: var(--primary-color); font-weight: 600; padding: 4px 10px; border-radius: 6px;">
                        <i class="fas fa-pencil-alt"></i> تحديث التسعيرة
                    </span>
                </div>
                <div class="card-body" style="padding: 20px;">
                    <form method="POST">
                        <div class="form-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px;">
                            <?php foreach ($price_items as $label => $meta): ?>
                                <?php
                                    $key = $meta['key'];
                                    $gen_price = floatval($general_prices[$key] ?? 0);
                                ?>
                                <div class="form-group" style="margin-bottom: 0;">
                                    <label for="price_<?php echo htmlspecialchars($key); ?>" style="display: block; margin-bottom: 6px; font-weight: 600; font-size: 0.88rem; color: var(--text-color);">
                                        <i class="fas fa-tag" style="color: var(--primary-color);"></i>
                                        <?php echo htmlspecialchars($label); ?> — <?php echo $meta['unit'] === 'piece' ? 'سعر البكرة (جنيه)' : 'سعر الكيلو (جنيه)'; ?>
                                    </label>
                                    <input type="number" step="0.01" min="0" id="price_<?php echo htmlspecialchars($key); ?>" name="price[<?php echo htmlspecialchars($key); ?>]"
                                           value="<?php echo htmlspecialchars(number_format($gen_price, 2, '.', '')); ?>" required
                                           style="width: 100%; height: 40px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); padding: 0 12px; font-weight: 700; font-family: monospace;">
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div style="margin-top: 20px; display: flex; gap: 10px; justify-content: flex-end;">
                            <a href="<?php echo htmlspecialchars($back_url); ?>" class="btn btn-secondary">إلغاء</a>
                            <button type="submit" name="save_prices" class="btn btn-primary" style="height: 40px; padding: 0 22px; font-weight: 600; display: inline-flex; align-items: center; gap: 8px;">
                                <i class="fas fa-save"></i> <span>حفظ وتطبيق الأسعار</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

    <?php endif; ?>
</main>

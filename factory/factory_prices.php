<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
    $factory_id = intval($_GET['factory_id'] ?? 0);
    $factory_data = null;
    $is_specific = ($factory_id > 0);

    if ($is_specific) {
        $factory_stmt = $db->prepare("SELECT id, name, phone FROM factories WHERE id = ?");
        $factory_stmt->execute([$factory_id]);
        $factory_data = $factory_stmt->fetch(PDO::FETCH_ASSOC);
        if (!$factory_data) {
            throw new Exception("المصنع المطلوب غير موجود.");
        }
    }

    // إضافة سعر جديد
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_price'])) {
        $item_name = trim($_POST['item_name'] ?? '');
        $price_per_unit = floatval($_POST['price_per_unit'] ?? 0);

        if ($item_name && $price_per_unit > 0) {
            if ($is_specific) {
                // إدخال في جدول الأسعار الخاصة بالمصنع
                $stmt = $db->prepare("INSERT INTO factory_specific_item_prices (factory_id, item_name, price_per_unit) VALUES (?, ?, ?)");
                $stmt->execute([$factory_id, $item_name, $price_per_unit]);
            } else {
                // إدخال في جدول الأسعار العامة
                $stmt = $db->prepare("INSERT INTO factory_item_prices (item_name, price_per_unit) VALUES (?, ?)");
                $stmt->execute([$item_name, $price_per_unit]);
            }
        }
        $redirect = $is_specific ? "factory_prices.php?factory_id=$factory_id" : "factory_prices.php";
        header("Location: $redirect");
        exit;
    }

    // حذف سعر
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_price'])) {
        $price_id = intval($_POST['price_id'] ?? 0);
        if ($price_id) {
            if ($is_specific) {
                $stmt = $db->prepare("DELETE FROM factory_specific_item_prices WHERE id = ? AND factory_id = ?");
                $stmt->execute([$price_id, $factory_id]);
            } else {
                $stmt = $db->prepare("DELETE FROM factory_item_prices WHERE id = ?");
                $stmt->execute([$price_id]);
            }
        }
        $redirect = $is_specific ? "factory_prices.php?factory_id=$factory_id" : "factory_prices.php";
        header("Location: $redirect");
        exit;
    }

    // جلب قائمة الأسعار المعروضة
    if ($is_specific) {
        $stmt = $db->prepare("SELECT id, item_name, price_per_unit, updated_at FROM factory_specific_item_prices WHERE factory_id = ? ORDER BY item_name, id");
        $stmt->execute([$factory_id]);
        $prices = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // جلب الأسعار العامة للاطلاع والمقارنة السريعة
        $gen_stmt = $db->prepare("SELECT id, item_name, price_per_unit FROM factory_item_prices ORDER BY item_name, id");
        $gen_stmt->execute();
        $general_prices = $gen_stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $stmt = $db->prepare("SELECT id, item_name, price_per_unit, updated_at FROM factory_item_prices ORDER BY item_name, id");
        $stmt->execute();
        $prices = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $general_prices = [];
    }

} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في factory_prices.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}
?>

<main class="settings-container" style="max-width: 1250px; margin: 0 auto; padding: var(--spacing-xl) var(--spacing-md);">
    <?php if (isset($error)): ?>
        <div class="alert alert-danger" style="margin-bottom: var(--space-4);">
            <i class="fas fa-exclamation-circle"></i>
            <div><?php echo htmlspecialchars($error); ?></div>
        </div>
        <div style="margin-top: 15px;">
            <a href="factories_index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> <span>رجوع لقائمة المصانع</span>
            </a>
        </div>
    <?php else: ?>
        <!-- Page Header -->
        <div class="page-header" style="margin-bottom: var(--spacing-lg); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
            <div>
                <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px; flex-wrap: wrap;">
                    <h1 class="page-title" style="margin: 0; font-size: 1.55rem; font-weight: 800; color: var(--text-color); display: flex; align-items: center; gap: 10px;">
                        <i class="fas <?php echo $is_specific ? 'fa-list-alt' : 'fa-cubes'; ?>" style="color: var(--primary-color);"></i>
                        <?php if ($is_specific): ?>
                            كشف أسعار المصنعية (القطع) - <?php echo htmlspecialchars($factory_data['name']); ?>
                        <?php else: ?>
                            أسعار المصنعية العامة (القطع)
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
                        جدول أسعار المصنعية المعتمد لـ <strong><?php echo htmlspecialchars($factory_data['name']); ?></strong>. تسري هذه الأسعار <strong>بأولوية أولى</strong> عند تسجيل الرجوع، وإذا لم يتوفر صنف هنا يؤخذ تلقائياً من الأسعار العامة.
                    <?php else: ?>
                        تحديد وتعديل أسعار مصنعية تصنيع وتفصيل القطع الجاهزة العامة. تسري تلقائياً على كل المصانع التي لم يُحدد لها سعر خاص للصنف.
                    <?php endif; ?>
                </p>
            </div>
            <div class="top-actions" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                <?php if ($is_specific): ?>
                    <a href="factory_details.php?id=<?php echo $factory_id; ?>" class="btn btn-secondary" style="font-weight: 600;">
                        <i class="fas fa-arrow-right"></i> <span>مركز عمليات المصنع</span>
                    </a>
                    <a href="factory_prices.php" class="btn btn-secondary" title="عرض وتعديل كشف الأسعار العامة" style="font-weight: 600;">
                        <i class="fas fa-cubes"></i> <span>الأسعار العامة</span>
                    </a>
                <?php else: ?>
                    <a href="factories_index.php" class="btn btn-secondary" style="font-weight: 600;">
                        <i class="fas fa-arrow-right"></i> <span>قائمة المصانع</span>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($is_specific): ?>
            <!-- Priority explanation banner -->
            <div class="card" style="margin-bottom: var(--space-5); background: rgba(59, 130, 246, 0.05); border: 1px solid rgba(59, 130, 246, 0.25); border-radius: 10px; padding: 12px 18px;">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <i class="fas fa-info-circle text-primary" style="font-size: 1.3rem;"></i>
                    <div style="font-size: 0.9rem; color: var(--text-color); line-height: 1.5;">
                        <strong>نظام أولوية التسعير لهذا المصنع:</strong>
                        عند تسجيل وارد جاهز من <strong><?php echo htmlspecialchars($factory_data['name']); ?></strong>، يبحث النظام أولاً في قائمته الخاصة أدناه. فإذا وُجد الصنف اعتُمد سعره الخاص، وإن لم يُسجل هنا يتم استدعاء السعر من <strong>الأسعار العامة</strong> تلقائياً.
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Add Price Card -->
        <div class="card" style="margin-bottom: var(--space-6); background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 12px; box-shadow: var(--shadow-sm); overflow: hidden;">
            <div class="card-header" style="padding: 14px 20px; background: var(--bg-subtle); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
                <h2 class="card-title" style="margin: 0; font-size: 1.05rem; font-weight: 700; color: var(--text-color);">
                    <i class="fas fa-plus-circle" style="color: var(--primary-color);"></i>
                    <?php if ($is_specific): ?>
                        إضافة صنف وسعر مصنعية خاص بـ (<?php echo htmlspecialchars($factory_data['name']); ?>)
                    <?php else: ?>
                        إضافة صنف وسعر مصنعية عام جديد
                    <?php endif; ?>
                </h2>
                <span class="badge <?php echo $is_specific ? 'badge-warning' : 'badge-primary'; ?>" style="font-weight: 600; padding: 4px 10px; border-radius: 6px;">
                    <i class="fas fa-tag"></i> <?php echo $is_specific ? 'سعر خاص' : 'سعر عام'; ?>
                </span>
            </div>
            <div class="card-body" style="padding: 18px 20px;">
                <form method="POST">
                    <div class="form-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px;">
                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="item_name" style="display: block; margin-bottom: 6px; font-weight: 600; font-size: 0.88rem; color: var(--text-color);">
                                <i class="fas fa-box" style="color: var(--primary-color);"></i> اسم الصنف / الموديل
                            </label>
                            <input type="text" id="item_name" name="item_name" placeholder="مثال: بنطلون، بضي، عبايه..." required
                                   style="width: 100%; height: 40px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); padding: 0 12px;">
                        </div>
                        <div class="form-group" style="margin-bottom: 0;">
                            <label for="price_per_unit" style="display: block; margin-bottom: 6px; font-weight: 600; font-size: 0.88rem; color: var(--text-color);">
                                <i class="fas fa-money-bill-wave" style="color: #10b981;"></i> سعر مصنعية القطعة (جنيه)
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

        <!-- Prices List Card -->
        <div class="card" style="margin-bottom: var(--space-6); background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 12px; box-shadow: var(--shadow-sm); overflow: hidden;">
            <div class="card-header" style="padding: 14px 20px; background: var(--bg-subtle); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <h2 class="card-title" style="margin: 0; font-size: 1.1rem; font-weight: 700; color: var(--text-color);">
                        <i class="fas fa-list"></i>
                        <?php if ($is_specific): ?>
                            جدول أسعار المصنعية الخاصة بـ <?php echo htmlspecialchars($factory_data['name']); ?>
                        <?php else: ?>
                            جدول أسعار المصنعية العامة المعتمدة
                        <?php endif; ?>
                    </h2>
                    <span class="badge badge-primary" style="font-weight: 700; padding: 4px 10px; border-radius: 6px;">
                        <?php echo count($prices); ?> أصناف مسجلة
                    </span>
                </div>
                <?php if ($is_specific && empty($prices)): ?>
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
                            <th style="padding: 12px 16px; font-weight: 600; color: var(--primary-contrast);"><i class="fas fa-box"></i> اسم الصنف / الموديل</th>
                            <th style="width: 180px; padding: 12px 16px; font-weight: 600; color: var(--primary-contrast);"><i class="fas fa-coins"></i> سعر مصنعية القطعة</th>
                            <th style="width: 160px; text-align: center; padding: 12px 16px; font-weight: 600; color: var(--primary-contrast);"><i class="fas fa-tag"></i> نوع التسعيرة</th>
                            <th style="width: 140px; text-align: center; padding: 12px 16px; font-weight: 600; color: var(--primary-contrast);"><i class="fas fa-cogs"></i> الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($prices): ?>
                            <?php foreach ($prices as $index => $price): ?>
                                <tr style="border-bottom: 1px solid var(--border-color);">
                                    <td style="text-align: center; font-weight: bold; padding: 12px; color: var(--text-muted);"><?php echo $index + 1; ?></td>
                                    <td style="font-weight: 700; color: var(--text-primary); padding: 12px 16px; font-size: 1.02rem;">
                                        <?php echo htmlspecialchars($price['item_name']); ?>
                                    </td>
                                    <td style="font-weight: 800; color: var(--success); font-size: 1.1rem; padding: 12px 16px; font-family: monospace;">
                                        <?php echo number_format($price['price_per_unit'], 2); ?> ج.م
                                    </td>
                                    <td style="text-align: center; padding: 12px 16px;">
                                        <?php if ($is_specific): ?>
                                            <span class="badge badge-warning" style="padding: 4px 10px; border-radius: 6px; font-weight: 600; font-size: 0.82rem;">
                                                <i class="fas fa-star"></i> خاصة بالمصنع
                                            </span>
                                        <?php else: ?>
                                            <span class="badge badge-primary" style="padding: 4px 10px; border-radius: 6px; font-weight: 600; font-size: 0.82rem;">
                                                <i class="fas fa-globe"></i> عامة لكل المصانع
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="text-align: center; padding: 12px 16px;">
                                        <div style="display: flex; gap: 6px; justify-content: center; align-items: center;">
                                            <a href="factory_price_edit.php?<?php echo $is_specific ? ('factory_id=' . $factory_id . '&') : ''; ?>price_id=<?php echo $price['id']; ?>"
                                               class="btn btn-secondary btn-sm" title="تعديل السعر" style="padding: 5px 10px;">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <form method="POST" onsubmit="return confirm('هل أنت متأكد من حذف هذا السعر؟');" style="display: inline; margin: 0;">
                                                <input type="hidden" name="price_id" value="<?php echo $price['id']; ?>">
                                                <button type="submit" name="delete_price" class="btn btn-danger btn-sm" title="حذف" style="padding: 5px 10px;">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 35px 20px;">
                                    <i class="fas fa-folder-open" style="font-size: 2rem; display: block; margin-bottom: 8px; opacity: 0.5;"></i>
                                    <?php if ($is_specific): ?>
                                        لم يتم تسجيل أي أسعار خاصة بهذا المصنع حتى الآن.<br>
                                        <span style="font-size: 0.88rem; color: var(--text-muted);">
                                            عند تسجيل الرجوع لهذا المصنع، سيتم استخدام الأسعار العامة تلقائياً كبديل معتمد.
                                        </span>
                                    <?php else: ?>
                                        لا توجد أسعار عامة مسجلة حتى الآن.
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($is_specific && !empty($general_prices)): ?>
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
                        تُستخدم تلقائياً عند عدم وجود سعر خاص للصنف
                    </span>
                </div>
                <div class="table-container" style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; text-align: right; font-size: 0.92rem;">
                        <thead style="background: var(--bg-subtle);">
                            <tr>
                                <th style="width: 60px; text-align: center; padding: 10px; color: var(--text-muted);">#</th>
                                <th style="padding: 10px 16px; color: var(--text-muted);">اسم الصنف في التسعيرة العامة</th>
                                <th style="padding: 10px 16px; color: var(--text-muted);">السعر العام</th>
                                <th style="text-align: center; padding: 10px 16px; color: var(--text-muted); width: 180px;">إجراء سريع</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($general_prices as $idx => $gen_p): ?>
                                <tr style="border-bottom: 1px solid var(--border-color-subtle);">
                                    <td style="text-align: center; color: var(--text-muted); padding: 10px;"><?php echo $idx + 1; ?></td>
                                    <td style="padding: 10px 16px; font-weight: 600; color: var(--text-color);"><?php echo htmlspecialchars($gen_p['item_name']); ?></td>
                                    <td style="padding: 10px 16px; font-weight: 700; color: var(--text-muted); font-family: monospace;">
                                        <?php echo number_format($gen_p['price_per_unit'], 2); ?> ج.م
                                    </td>
                                    <td style="text-align: center; padding: 10px 16px;">
                                        <button type="button" class="btn btn-secondary btn-sm"
                                                onclick="prefillCustomPrice(<?php echo htmlspecialchars(json_encode($gen_p['item_name'])); ?>, <?php echo floatval($gen_p['price_per_unit']); ?>)"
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
            function prefillCustomPrice(itemName, price) {
                const nameInput = document.getElementById('item_name');
                const priceInput = document.getElementById('price_per_unit');
                if (nameInput) nameInput.value = itemName;
                if (priceInput) priceInput.value = price;
                nameInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                nameInput.focus();
            }
            </script>
        <?php endif; ?>

    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>

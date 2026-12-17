<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
    $factory_id = $_GET['factory_id'] ?? 0;
    if (!$factory_id) {
        throw new Exception("معرف المصنع غير موجود.");
    }

    $factory = $db->prepare("SELECT name FROM factories WHERE id = ?");
    $factory->execute([$factory_id]);
    $factory_data = $factory->fetch(PDO::FETCH_ASSOC);
    if (!$factory_data) {
        throw new Exception("المصنع غير موجود.");
    }

    $current_date = date('Y-m-d');
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_output'])) {
        $item_name = trim($_POST['item_name'] ?? '');
        $quantity = floatval($_POST['quantity'] ?? 0);
        $date = $_POST['date'] ?? $current_date;
        $image = null;
        if (isset($_FILES['item_image']) && $_FILES['item_image']['error'] === UPLOAD_ERR_OK) {
            $max_size = 20 * 1024 * 1024; // 20 MB
            if ($_FILES['item_image']['size'] <= $max_size) {
                $image_name = uniqid() . '_' . basename($_FILES['item_image']['name']);
                $upload_path = __DIR__ . '/../Uploads/' . $image_name;
                if (move_uploaded_file($_FILES['item_image']['tmp_name'], $upload_path)) {
                    $image = $image_name;
                }
            }
        }
        if ($item_name && $quantity > 0) {
            $check_stmt = $db->prepare("SELECT id, quantity FROM factory_outputs WHERE factory_id = ? AND item_name = ? AND date = ?");
            $check_stmt->execute([$factory_id, $item_name, $date]);
            $existing_output = $check_stmt->fetch(PDO::FETCH_ASSOC);
            if ($existing_output) {
                $new_quantity = $existing_output['quantity'] + $quantity;
                $update_stmt = $db->prepare("UPDATE factory_outputs SET quantity = ?, image = COALESCE(?, image) WHERE id = ?");
                $update_stmt->execute([$new_quantity, $image, $existing_output['id']]);
            } else {
                $stmt = $db->prepare("INSERT INTO factory_outputs (factory_id, item_name, quantity, date, image, material_type, material_other, material_unit, material_quantity, material_date) VALUES (?, ?, ?, ?, ?, NULL, NULL, NULL, NULL, NULL)");
                $stmt->execute([$factory_id, $item_name, $quantity, $date, $image]);
            }
        }
        header("Location: factory_outputs.php?factory_id=$factory_id");
        exit;
    }
    // ملاحظة: قسم "إضافة خامات فقط" أُزيل نهائيًا من شاشة الخروج بناءً على طلب صريح.
    // لا يوجد أي نقطة دخول جديدة تكتب material_type/material_other بعد الآن،
    // لكن السجلات القديمة (إن وجدت) تبقى كما هي في قاعدة البيانات ولا تُحذف تلقائيًا،
    // وتظل قابلة للعرض والطباعة والحذف اليدوي (عبر أداة حذف الفترة الموجودة أسفل الصفحة).
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_advance'])) {
        $type = trim($_POST['type'] ?? '');
        $date = $_POST['date'] ?? $current_date;
        $advance_error = '';
        if ($type === 'thread' || $type === 'elastic') {
            // الاستك يُخزَّن بنفس أعمدة الخيط (الكمية × السعر) حتى تظل كل الإجماليات الحالية صحيحة
            $kinds = factoryMaterialKinds();
            $thread_color = ($type === 'elastic') ? 'استك' : trim($_POST['thread_color'] ?? '');
            $thread_quantity = floatval($_POST['thread_quantity'] ?? 0);
            if (!isset($kinds[$thread_color]) || $kinds[$thread_color]['type'] !== ($type === 'elastic' ? 'elastic' : 'thread')) {
                $advance_error = 'الصنف المختار غير صحيح.';
            } elseif ($thread_quantity <= 0) {
                $advance_error = 'يرجى إدخال كمية صحيحة أكبر من صفر.';
            } elseif ($kinds[$thread_color]['unit'] === 'piece' && floor($thread_quantity) != $thread_quantity) {
                $advance_error = 'عدد البكرات يجب أن يكون رقمًا صحيحًا.';
            } else {
                // السعر يُقرأ دائمًا من قاعدة البيانات (أولوية: السعر الخاص بالمصنع، ثم السعر العام الاحتياطي)
                $prices = getMaterialPrices($db, $factory_id);
                $thread_price_per_kg = (float)($prices[$kinds[$thread_color]['key']] ?? 0);
                if ($thread_price_per_kg <= 0) {
                    $advance_error = 'لم يتم تحديد سعر لهذا الصنف. حدده أولًا من صفحة الأسعار.';
                }
            }
            if ($advance_error === '') {
                $stmt = $db->prepare("INSERT INTO factory_advances (factory_id, type, thread_color, thread_quantity, thread_price_per_kg, date) VALUES (?, 'thread', ?, ?, ?, ?)");
                $stmt->execute([$factory_id, $thread_color, $thread_quantity, $thread_price_per_kg, $date]);
            }
        } elseif ($type === 'cash') {
            $cash_amount = floatval($_POST['cash_amount'] ?? 0);
            if ($cash_amount <= 0) {
                $advance_error = 'يرجى إدخال مبلغ صحيح أكبر من صفر.';
            } else {
                $stmt = $db->prepare("INSERT INTO factory_advances (factory_id, type, cash_amount, date) VALUES (?, ?, ?, ?)");
                $stmt->execute([$factory_id, $type, $cash_amount, $date]);
            }
        }
        if ($advance_error !== '') {
            header("Location: factory_outputs.php?factory_id=$factory_id&adv_error=" . urlencode($advance_error));
            exit;
        }
        header("Location: factory_outputs.php?factory_id=$factory_id");
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_note'])) {
        $note = trim($_POST['note'] ?? '');
        $note_date = $_POST['note_date'] ?? null;
        if ($note) {
            $stmt = $db->prepare("INSERT INTO factory_notes (factory_id, note, date) VALUES (?, ?, ?)");
            $stmt->execute([$factory_id, $note, $note_date]);
        }
        header("Location: factory_outputs.php?factory_id=$factory_id");
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_operations'])) {
        $delete_start_date = $_POST['delete_start_date'] ?? '';
        $delete_end_date = $_POST['delete_end_date'] ?? '';
        if ($delete_start_date && $delete_end_date) {
            $stmt = $db->prepare("DELETE FROM factory_outputs WHERE factory_id = ? AND (date BETWEEN ? AND ? OR material_date BETWEEN ? AND ?)");
            $stmt->execute([$factory_id, $delete_start_date, $delete_end_date, $delete_start_date, $delete_end_date]);
            $stmt = $db->prepare("DELETE FROM factory_advances WHERE factory_id = ? AND date BETWEEN ? AND ?");
            $stmt->execute([$factory_id, $delete_start_date, $delete_end_date]);
            $stmt = $db->prepare("DELETE FROM factory_notes WHERE factory_id = ? AND (date BETWEEN ? AND ? OR date IS NULL)");
            $stmt->execute([$factory_id, $delete_start_date, $delete_end_date]);
        }
        header("Location: factory_outputs.php?factory_id=$factory_id");
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_output'])) {
        $output_id = $_POST['output_id'] ?? 0;
        $stmt = $db->prepare("DELETE FROM factory_outputs WHERE id = ? AND factory_id = ?");
        $stmt->execute([$output_id, $factory_id]);
        header("Location: factory_outputs.php?factory_id=$factory_id");
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_advance'])) {
        $advance_id = $_POST['advance_id'] ?? 0;
        $stmt = $db->prepare("DELETE FROM factory_advances WHERE id = ? AND factory_id = ?");
        $stmt->execute([$advance_id, $factory_id]);
        header("Location: factory_outputs.php?factory_id=$factory_id");
        exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_note'])) {
        $note_id = $_POST['note_id'] ?? 0;
        $stmt = $db->prepare("DELETE FROM factory_notes WHERE id = ? AND factory_id = ?");
        $stmt->execute([$note_id, $factory_id]);
        header("Location: factory_outputs.php?factory_id=$factory_id");
        exit;
    }
    if (isset($_POST['show_summary'])) {
        $summary_start_date = $_POST['summary_start_date'] ?? date('Y-m-01');
        $summary_end_date = $_POST['summary_end_date'] ?? date('Y-m-d');
        header("Location: factory_outputs_summary.php?factory_id=$factory_id&summary_start_date=" . urlencode($summary_start_date) . "&summary_end_date=" . urlencode($summary_end_date));
        exit;
    }
    unset($_SESSION['factory_outputs_summary']);
    $summary_start_date = date('Y-m-01');
    $summary_end_date = date('Y-m-d');
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في factory_outputs.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}
?>

<main class="settings-container">
    <?php if (isset($error)): ?>
        <div class="alert alert-danger" style="margin-bottom: var(--space-4);">
            <i class="fas fa-exclamation-circle"></i>
            <div><?php echo htmlspecialchars($error); ?></div>
        </div>
    <?php endif; ?>
    
    <div class="page-header">
        <div>
            <h1 class="page-title"><i class="fas fa-sign-out-alt"></i> الخروج (الصادر) - <?php echo htmlspecialchars($factory_data['name']); ?></h1>
            <p class="page-subtitle">تسجيل ومتابعة تشغيل الأصناف المسلّمة للمصنع، وسُلف الخيط والأستك، والسلف النقدية.</p>
        </div>
        <div class="top-actions">
            <a href="factory_details.php?id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                <i class="fas fa-industry"></i> <span>تفاصيل المصنع</span>
            </a>
            <a href="factory_returns.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                <i class="fas fa-undo"></i> <span>الرجوع (الوارد)</span>
            </a>
            <a href="factory_advance_details.php?id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                <i class="fas fa-wallet"></i> <span>سُلف المصنع</span>
            </a>
            <a href="factory_prices.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                <i class="fas fa-tags"></i> <span>أسعار المصنعية</span>
            </a>
        </div>
    </div>

    <!-- Action Shortcuts / Quick Launchers -->
    <div class="card" style="margin-bottom: var(--space-5);">
        <div style="display: flex; flex-wrap: wrap; gap: var(--space-3); align-items: center; justify-content: space-between;">
            <div style="display: flex; align-items: center; gap: var(--space-2);">
                <span style="font-weight: 700; color: var(--text-primary);"><i class="fas fa-bolt" style="color: var(--primary);"></i> إجراءات سريعة:</span>
            </div>
            <div style="display: flex; flex-wrap: wrap; gap: var(--space-2);">
                <button type="button" onclick="showForm('output-form')" class="btn btn-primary">
                    <i class="fas fa-box"></i> <span>إضافة صنف فقط</span>
                </button>
                <button type="button" onclick="showForm('advance-form')" class="btn btn-secondary">
                    <i class="fas fa-money-bill-wave"></i> <span>تسجيل سُلفة</span>
                </button>
                <button type="button" onclick="showForm('note-form')" class="btn btn-secondary">
                    <i class="fas fa-sticky-note"></i> <span>إضافة ملاحظة</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Output Form Card -->
    <div id="output-form" class="card" style="margin-bottom: var(--space-5);">
        <div class="card-header">
            <h2 class="card-title"><i class="fas fa-box"></i> إضافة صنف خارج للمصنع</h2>
            <span class="badge badge-primary"><i class="fas fa-sign-out-alt"></i> صادر تشغيل</span>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <div class="form-grid">
                <div class="form-group">
                    <label for="item_name"><i class="fas fa-box"></i> اسم الصنف / الموديل</label>
                    <input type="text" id="item_name" name="item_name" placeholder="أدخل اسم الصنف..." required>
                </div>
                <div class="form-group">
                    <label for="quantity"><i class="fas fa-balance-scale"></i> العدد / الكمية</label>
                    <input type="number" id="quantity" name="quantity" step="0.01" min="0" placeholder="0.00" required>
                </div>
                <div class="form-group">
                    <label for="date"><i class="fas fa-calendar"></i> تاريخ الخروج</label>
                    <input type="date" id="date" name="date" value="<?php echo $current_date; ?>" required>
                </div>
                <div class="form-group">
                    <label for="item_image"><i class="fas fa-image"></i> صورة الصنف (اختياري)</label>
                    <input type="file" id="item_image" name="item_image" accept="image/*">
                </div>
            </div>
            <div style="margin-top: var(--space-4); display: flex; justify-content: flex-end;">
                <button type="submit" name="add_output" class="btn btn-primary">
                    <i class="fas fa-save"></i> <span>حفظ الخروج</span>
                </button>
            </div>
        </form>
    </div>

    <!-- Advance Form Card -->
    <div id="advance-form" class="card" style="margin-bottom: var(--space-5);">
        <div class="card-header">
            <h2 class="card-title"><i class="fas fa-money-bill-wave"></i> إضافة سُلفة (خيط / أستك / نقدي)</h2>
            <span class="badge badge-warning"><i class="fas fa-hand-holding-usd"></i> سُلفة تشغيل</span>
        </div>
        <form method="POST">
            <?php if (!empty($_GET['adv_error'])): ?>
                <div class="alert alert-danger" style="margin-bottom: var(--space-4);">
                    <i class="fas fa-exclamation-circle"></i>
                    <div><?php echo htmlspecialchars($_GET['adv_error']); ?></div>
                </div>
            <?php endif; ?>

            <div class="form-grid">
                <div class="form-group">
                    <label for="advance_type_select"><i class="fas fa-list"></i> نوع السُلفة</label>
                    <select name="type" id="advance_type_select" onchange="toggleAdvanceType(this)">
                        <option value="thread">خيط</option>
                        <option value="elastic">استك</option>
                        <option value="cash">نقدي</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="adv_date"><i class="fas fa-calendar"></i> تاريخ السُلفة</label>
                    <input type="date" id="adv_date" name="date" value="<?php echo $current_date; ?>" required>
                </div>
            </div>

            <div id="thread-fields" style="margin-top: var(--space-3); padding-top: var(--space-3); border-top: 1px dashed var(--border-color);">
                <div class="form-grid">
                    <div class="form-group" id="thread-kind-wrap">
                        <label for="thread_kind"><i class="fas fa-tint"></i> نوع الخيط</label>
                        <select name="thread_color" id="thread_kind">
                            <option value="ألوان">ألوان (بالكيلو)</option>
                            <option value="أبيض وأسود">أبيض وأسود (بالكيلو)</option>
                            <option value="بكرات مغلفة (شركات)">بكرات مغلفة (شركات) (بالعدد)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="adv_qty"><i class="fas fa-balance-scale"></i> <span id="qty-label">عدد الكيلو</span></label>
                        <input type="number" name="thread_quantity" id="adv_qty" step="0.01" min="0" placeholder="0.00">
                    </div>
                    <div class="form-group">
                        <label for="adv_price"><i class="fas fa-tag"></i> <span id="price-label">سعر الكيلو (الحالي)</span></label>
                        <input type="text" id="adv_price" readonly style="background-color: var(--bg-subtle); color: var(--text-primary); border: 1px solid var(--border-color);">
                    </div>
                </div>
                <div class="stat-card" style="margin-top: var(--space-3); padding: var(--space-3); background: var(--bg-surface); border: 1px solid var(--border-color); display: flex; align-items: center; gap: var(--space-3);">
                    <div class="stat-icon" style="background: var(--primary-light); color: var(--primary); width: 42px; height: 42px; border-radius: var(--radius-sm); display: flex; align-items: center; justify-content: center; font-size: 1.2rem;">
                        <i class="fas fa-calculator"></i>
                    </div>
                    <div>
                        <div style="font-size: 0.85rem; color: var(--text-muted);">إجمالي ناتج سلفة الخامة:</div>
                        <div style="font-size: 1.25rem; font-weight: 800; color: var(--primary);"><span id="thread-total">0.00</span> جنيه</div>
                    </div>
                </div>
            </div>

            <div id="cash-fields" style="display: none; margin-top: var(--space-3); padding-top: var(--space-3); border-top: 1px dashed var(--border-color);">
                <div class="form-group">
                    <label for="cash_amount"><i class="fas fa-money-bill"></i> المبلغ النقدي (جنيه)</label>
                    <input type="number" id="cash_amount" name="cash_amount" step="0.01" min="0" placeholder="0.00">
                </div>
            </div>

            <div style="margin-top: var(--space-4); display: flex; justify-content: flex-end;">
                <button type="submit" name="add_advance" class="btn btn-primary">
                    <i class="fas fa-save"></i> <span>حفظ السُلفة</span>
                </button>
            </div>
        </form>
    </div>

    <!-- Note Form Card -->
    <div id="note-form" class="card" style="margin-bottom: var(--space-5);">
        <div class="card-header">
            <h2 class="card-title"><i class="fas fa-sticky-note"></i> إضافة ملاحظة تشغيل</h2>
            <span class="badge badge-info"><i class="fas fa-comment-alt"></i> ملاحظات المصنع</span>
        </div>
        <form method="POST">
            <div class="form-grid" style="grid-template-columns: 2fr 1fr;">
                <div class="form-group">
                    <label for="note"><i class="fas fa-sticky-note"></i> نص الملاحظة</label>
                    <textarea id="note" name="note" rows="2" placeholder="اكتب ملاحظتك التشغيلية هنا..." required></textarea>
                </div>
                <div class="form-group">
                    <label for="note_date"><i class="fas fa-calendar"></i> التاريخ</label>
                    <input type="date" id="note_date" name="note_date" value="<?php echo $current_date; ?>">
                </div>
            </div>
            <div style="margin-top: var(--space-3); display: flex; justify-content: flex-end;">
                <button type="submit" name="add_note" class="btn btn-primary">
                    <i class="fas fa-save"></i> <span>حفظ الملاحظة</span>
                </button>
            </div>
        </form>
    </div>

    <!-- Filter & Display Operations Card (Opens standalone page) -->
    <div class="card" style="margin-bottom: var(--space-6);">
        <div class="card-header">
            <div>
                <h2 class="card-title"><i class="fas fa-filter"></i> عرض ومتابعة عمليات الخروج والسُلف</h2>
                <p class="card-desc" style="margin: 0;">يتم عرض السجلات والإجماليات في صفحة منفصلة مستقلة ومخصصة لتجنب التشتت والزحام.</p>
            </div>
            <span class="badge badge-secondary"><i class="fas fa-external-link-alt"></i> صفحة منفصلة</span>
        </div>
        <form method="GET" action="factory_outputs_summary.php">
            <input type="hidden" name="factory_id" value="<?php echo htmlspecialchars($factory_id); ?>">
            <div class="form-grid" style="align-items: flex-end;">
                <div class="form-group" style="margin-bottom: 0;">
                    <label><i class="fas fa-calendar-day"></i> من تاريخ</label>
                    <input type="date" name="summary_start_date" value="<?php echo htmlspecialchars($summary_start_date ?? date('Y-m-01')); ?>" required>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label><i class="fas fa-calendar-check"></i> إلى تاريخ</label>
                    <input type="date" name="summary_end_date" value="<?php echo htmlspecialchars($summary_end_date ?? date('Y-m-d')); ?>" required>
                </div>
                <div style="margin-bottom: 0;">
                    <button type="submit" class="btn btn-primary" style="width: 100%;">
                        <i class="fas fa-eye"></i> <span>عرض السجلات في صفحة مستقلة</span>
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Danger Zone Card -->
    <div class="card" style="border: 1px solid var(--danger); background: var(--bg-surface); margin-bottom: var(--space-6);">
        <div class="card-header" style="border-bottom: 1px solid rgba(239, 68, 68, 0.2);">
            <div>
                <h2 class="card-title" style="color: var(--danger);"><i class="fas fa-exclamation-triangle"></i> منطقة الخطر: حذف العمليات المجمعة</h2>
                <p class="card-desc">حذف كامل عمليات الخروج والسُلف والملاحظات للمصنع ضمن فترة محددة.</p>
            </div>
            <span class="badge badge-danger"><i class="fas fa-trash"></i> حذف فترة</span>
        </div>
        <form method="POST" onsubmit="return confirm('تحذير نهائي: هل أنت متأكد من حذف عمليات المصنعية من <?php echo htmlspecialchars($factory_data['name']); ?> بين التواريخ المحددة؟ لا يمكن التراجع عن هذا الإجراء.');">
            <div class="form-grid" style="align-items: flex-end;">
                <div class="form-group" style="margin-bottom: 0;">
                    <label><i class="fas fa-calendar-day"></i> من تاريخ</label>
                    <input type="date" name="delete_start_date" required>
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label><i class="fas fa-calendar-check"></i> إلى تاريخ</label>
                    <input type="date" name="delete_end_date" required>
                </div>
                <div style="margin-bottom: 0;">
                    <button type="submit" name="delete_operations" class="btn btn-danger" style="width: 100%;">
                        <i class="fas fa-trash"></i> <span>حذف عمليات الفترة</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</main>

<script>window.MATERIAL_PRICES = <?php echo json_encode(getMaterialPrices($db, $factory_id)); ?>;</script>
<script src="<?php echo $ASSET_BASE; ?>js/factory_outputs.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>
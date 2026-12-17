<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
    // التأكد من وجود معرف المورد
    $supplier_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
    if ($supplier_id <= 0) {
        header('Location: supplier_advances.php');
        exit;
    }

    // جلب بيانات المورد
    $stmt = $db->prepare("SELECT id, name, phone FROM suppliers WHERE id = ?");
    $stmt->execute([$supplier_id]);
    $supplier_data = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$supplier_data) {
        header('Location: supplier_advances.php');
        exit;
    }

    // دالة لإعادة ترقيم advance_number
    function resequenceAdvanceNumbers($db, $supplier_id) {
        $stmt = $db->prepare("SELECT id FROM supplier_child_advances WHERE supplier_id = ? ORDER BY date DESC, id ASC");
        $stmt->execute([$supplier_id]);
        $advances = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $number = 1;
        foreach ($advances as $advance) {
            $update = $db->prepare("UPDATE supplier_child_advances SET advance_number = ? WHERE id = ?");
            $update->execute([$number, $advance['id']]);
            $number++;
        }
    }

    // معالجة إضافة سُلفة جديدة
    $errors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_advance'])) {
        $amount = floatval($_POST['amount'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');
        $date = normalize_input_datetime($_POST['date'] ?? '');
        $type = $_POST['type'] ?? 'deposit';
        $repay_method = (($_POST['repay_method'] ?? '') === 'advances_only') ? 'advances_only' : 'daily';

        if ($amount <= 0) $errors[] = 'المبلغ يجب أن يكون أكبر من 0.';
        if (!in_array($type, ['deposit', 'withdrawal'])) $errors[] = 'نوع السُلفة غير صالح.';

        if (empty($errors)) {
            $db->beginTransaction();
            try {
                $stmt = $db->prepare("INSERT INTO supplier_child_advances (supplier_id, advance_number, amount, notes, date, type, repay_method) VALUES (?, 0, ?, ?, ?, ?, ?)");
                $stmt->execute([$supplier_id, $amount, $notes, $date, $type, $repay_method]);
                $new_id = $db->lastInsertId();
                resequenceAdvanceNumbers($db, $supplier_id);
                $db->commit();
                if ($type === 'withdrawal') {
                    if ($repay_method === 'daily') {
                        $label = 'سحب من المورد: ';
                        syncAdvanceCashEntry($db, 'supplier_child_advances', $new_id, 'in', $label . $supplier_data['name'], $amount, $date);
                    } else {
                        deleteAdvanceCashEntry($db, 'supplier_child_advances', $new_id);
                    }
                } else {
                    if ($repay_method === 'daily') {
                        $label = 'سُلفة للمورد: ';
                        syncAdvanceCashEntry($db, 'supplier_child_advances', $new_id, 'out', $label . $supplier_data['name'], $amount, $date);
                    } else {
                        deleteAdvanceCashEntry($db, 'supplier_child_advances', $new_id);
                    }
                }
                $_SESSION['success'] = 'تم تسجيل الحركة المالية بنجاح.';
                header("Location: supplier_advance_details.php?id=" . urlencode($supplier_id));
                exit;
            } catch (Exception $e) {
                $db->rollBack();
                file_put_contents(__DIR__ . '/../debug.log', "خطأ أثناء إضافة سُلفة: " . $e->getMessage() . "\n", FILE_APPEND);
                $errors[] = 'حدث خطأ أثناء إضافة السُلفة: ' . $e->getMessage();
            }
        }
    }

    // معالجة حذف سُلفة
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
        $delete_id = intval($_POST['delete_id'] ?? 0);
        if ($delete_id <= 0) $errors[] = 'معرف السُلفة غير صالح.';

        if (empty($errors)) {
            $db->beginTransaction();
            try {
                $stmt = $db->prepare("DELETE FROM supplier_child_advances WHERE id = ? AND supplier_id = ?");
                $stmt->execute([$delete_id, $supplier_id]);
                resequenceAdvanceNumbers($db, $supplier_id);
                $db->commit();
                deleteAdvanceCashEntry($db, 'supplier_child_advances', $delete_id);
                $_SESSION['success'] = 'تم حذف الحركة بنجاح.';
                header("Location: supplier_advance_details.php?id=" . urlencode($supplier_id));
                exit;
            } catch (Exception $e) {
                $db->rollBack();
                file_put_contents(__DIR__ . '/../debug.log', "خطأ أثناء حذف سُلفة: " . $e->getMessage() . "\n", FILE_APPEND);
                $errors[] = 'حدث خطأ أثناء حذف السُلفة.';
            }
        }
    }

    // جلب السُلف المسجلة للمورد مرتبة زمنيًا تصاعديًا لحساب الرصيد بعد كل حركة
    $stmt = $db->prepare("SELECT * FROM supplier_child_advances WHERE supplier_id = ? ORDER BY date ASC, advance_number ASC");
    $stmt->execute([$supplier_id]);
    $chronological = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $balance = 0;
    foreach ($chronological as &$advance) {
        $balance += ($advance['type'] === 'deposit') ? $advance['amount'] : -$advance['amount'];
        $advance['balance_after'] = $balance;
    }
    unset($advance);
    $advances_data = array_reverse($chronological);
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في supplier_advance_details.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء جلب البيانات: ' . $e->getMessage();
}
?>

<main class="settings-container">
    <!-- Page Header -->
    <div class="page-header" style="margin-bottom: var(--spacing-lg); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
        <div>
            <h1 class="page-title" style="display: flex; align-items: center; gap: 10px; margin: 0 0 4px 0; font-size: 1.55rem; font-weight: 800; color: var(--text-color);">
                <i class="fas fa-file-invoice" style="color: var(--primary-color);"></i> كشف حساب وسُلف: <?php echo htmlspecialchars($supplier_data['name']); ?>
            </h1>
            <p class="page-subtitle" style="margin: 0; color: var(--text-muted); font-size: 0.92rem;">
                متابعة الحركات المالية، دفعات التوريد، والسُلف المسجلة لحساب المورد #<?php echo $supplier_id; ?>
            </p>
        </div>
        <div class="top-actions" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
            <a href="supplier_advances_print.php?supplier_id=<?php echo urlencode($supplier_id); ?>" target="_blank" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 8px; font-weight: 600; padding: 8px 18px;">
                <i class="fas fa-print"></i> <span>طباعة كشف الحساب</span>
            </a>
            <a href="supplier_edit.php?id=<?php echo urlencode($supplier_id); ?>" class="btn btn-secondary" style="display: inline-flex; align-items: center; gap: 8px; font-weight: 600; padding: 8px 14px;">
                <i class="fas fa-edit"></i> <span>تعديل المورد</span>
            </a>
            <a href="supplier_advances.php" class="btn btn-secondary" style="display: inline-flex; align-items: center; gap: 8px; font-weight: 600; padding: 8px 14px;">
                <i class="fas fa-arrow-right"></i> <span>رجوع للموردين</span>
            </a>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger" style="margin-bottom: var(--spacing-lg); padding: var(--spacing-md); border-radius: var(--border-radius-md); background: var(--danger-light); border: 1px solid var(--danger-border); color: var(--danger); display: flex; align-items: flex-start; gap: 10px;">
            <i class="fas fa-exclamation-triangle" style="margin-top: 3px;"></i>
            <div>
                <?php foreach ($errors as $error): ?>
                    <p style="margin: 0 0 4px 0;"><?php echo htmlspecialchars($error); ?></p>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Summary Hero Stats Card -->
    <div class="card" style="margin-bottom: var(--spacing-xl); background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 14px; padding: 18px 24px; box-shadow: var(--shadow-sm); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
        <div style="display: flex; align-items: center; gap: 16px;">
            <div style="width: 50px; height: 50px; border-radius: 12px; background: rgba(99, 102, 241, 0.12); color: var(--primary); display: flex; align-items: center; justify-content: center; font-size: 1.45rem;">
                <i class="fas fa-user-tie"></i>
            </div>
            <div>
                <div style="font-size: 0.85rem; color: var(--text-muted); font-weight: 600;">اسم المورد والهاتف</div>
                <div style="font-size: 1.25rem; font-weight: 800; color: var(--text-color);">
                    <?php echo htmlspecialchars($supplier_data['name']); ?>
                    <?php if ($supplier_data['phone']): ?>
                        <span style="font-size: 0.9rem; font-weight: 500; color: var(--text-muted); margin-inline-start: 10px;">
                            <i class="fas fa-phone"></i> <?php echo htmlspecialchars($supplier_data['phone']); ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div style="display: flex; align-items: center; gap: 12px;">
            <div style="text-align: left;">
                <div style="font-size: 0.82rem; color: var(--text-muted); font-weight: 700;">صافي الرصيد الحالي</div>
                <div style="font-size: 1.4rem; font-weight: 900; font-family: monospace; color: <?php echo $balance >= 0 ? '#059669' : '#dc2626'; ?>;">
                    <?php echo number_format(abs($balance), 2); ?> ج.م
                    <span style="font-size: 0.95rem; font-weight: 700;">
                        <?php echo $balance >= 0 ? '(له / دائن)' : '(عليه / مدين)'; ?>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <!-- Add Advance Form Card -->
    <div class="card" style="margin-bottom: var(--spacing-xl); background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 12px; box-shadow: var(--shadow-sm); overflow: hidden;">
        <div class="card-header" style="padding: 14px 20px; background: var(--bg-subtle); border-bottom: 1px solid var(--border-color); display: flex; align-items: center; gap: 10px;">
            <i class="fas fa-plus-circle" style="color: var(--primary-color); font-size: 1.1rem;"></i>
            <h2 style="margin: 0; font-size: 1.08rem; font-weight: 700; color: var(--text-color);">
                تسجيل دفعة أو حركة جديدة
            </h2>
        </div>
        <div class="card-body" style="padding: 20px;">
            <form method="POST" action="supplier_advance_details.php?id=<?php echo urlencode($supplier_id); ?>">
                <input type="hidden" name="add_advance" value="1">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 16px;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="amount" style="display: block; margin-bottom: 6px; font-weight: 700; color: var(--text-color); font-size: 0.88rem;">
                            <i class="fas fa-coins" style="color: var(--primary-color);"></i> المبلغ (جنيه) <span style="color: var(--danger);">*</span>
                        </label>
                        <input type="number" id="amount" name="amount" step="0.01" min="0.01" placeholder="مثال: 1000.00" required
                            style="width: 100%; height: 40px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); padding: 0 12px;">
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="type" style="display: block; margin-bottom: 6px; font-weight: 700; color: var(--text-color); font-size: 0.88rem;">
                            <i class="fas fa-exchange-alt" style="color: var(--primary-color);"></i> طبيعة الحركة <span style="color: var(--danger);">*</span>
                        </label>
                        <select id="type" name="type" required
                            style="width: 100%; height: 40px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); padding: 0 12px; font-weight: 600;">
                            <option value="deposit">⬆ دفع للعميل (دفعة له)</option>
                            <option value="withdrawal">⬇ سحب من العميل (استرداد منه)</option>
                        </select>
                    </div>

                    <div class="form-group" id="repay_method_group" style="margin-bottom: 0;">
                        <label for="repay_method" id="repay_method_label" style="display: block; margin-bottom: 6px; font-weight: 700; color: var(--text-color); font-size: 0.88rem;">
                            <i class="fas fa-sliders-h" style="color: var(--primary-color);"></i> طريقة معالجة السُلفة
                        </label>
                        <select id="repay_method" name="repay_method"
                            style="width: 100%; height: 40px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); padding: 0 12px; font-weight: 600;">
                            <option value="daily">احتسابها في المصاريف اليومية (الخزينة)</option>
                            <option value="advances_only">احتسابها في السلف فقط </option>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="date" style="display: block; margin-bottom: 6px; font-weight: 700; color: var(--text-color); font-size: 0.88rem;">
                            <i class="fas fa-calendar-alt" style="color: var(--primary-color);"></i> التاريخ والوقت <span style="color: var(--danger);">*</span>
                        </label>
                        <input type="datetime-local" id="date" name="date" value="<?php echo date('Y-m-d\TH:i'); ?>" required
                            style="width: 100%; height: 40px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); padding: 0 12px;">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 18px;">
                    <label for="notes" style="display: block; margin-bottom: 6px; font-weight: 700; color: var(--text-color); font-size: 0.88rem;">
                        <i class="fas fa-comment-alt" style="color: var(--primary-color);"></i> البيان والملاحظات
                    </label>
                    <textarea id="notes" name="notes" rows="2" placeholder="اكتب أي ملاحظة أو بيان للحركة..."
                        style="width: 100%; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); padding: 10px 12px; resize: vertical;"></textarea>
                </div>

                <div style="display: flex; justify-content: flex-start;">
                    <button type="submit" class="btn btn-primary" style="height: 40px; padding: 0 22px; display: inline-flex; align-items: center; gap: 8px; font-weight: 700;">
                        <i class="fas fa-save"></i> <span>تسجيل الحركة المالية</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Advances History Table Card -->
    <div class="card table-card" style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 12px; box-shadow: var(--shadow-sm); overflow: hidden;">
        <div class="card-header" style="padding: 14px 20px; background: var(--bg-subtle); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <i class="fas fa-history" style="color: var(--primary-color); font-size: 1.15rem;"></i>
                <h2 style="margin: 0; font-size: 1.15rem; font-weight: 700; color: var(--text-color);">
                    سجل حركات ودفعات المورد
                </h2>
            </div>
            <span class="badge" style="padding: 4px 10px; border-radius: 6px; background: rgba(79, 70, 229, 0.1); color: var(--primary-color); font-weight: 700;">
                <?php echo count($advances_data); ?> حركة مسجلة
            </span>
        </div>

        <div class="table-container" style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; text-align: right;">
                <thead style="background: var(--primary); color: var(--primary-contrast);">
                    <tr style="background: var(--primary); border-bottom: 2px solid var(--primary-active);">
                        <th style="width: 60px; text-align: center; padding: 12px; font-weight: 600; color: var(--primary-contrast);">
                            <i class="fas fa-list-ol"></i> #
                        </th>
                        <th style="padding: 12px 14px; font-weight: 600; color: var(--primary-contrast); text-align: center;">
                            <i class="fas fa-calendar-alt"></i> التاريخ والوقت
                        </th>
                        <th style="padding: 12px 14px; font-weight: 600; color: var(--primary-contrast); text-align: center;">
                            <i class="fas fa-exchange-alt"></i> طبيعة الحركة
                        </th>
                        <th style="padding: 12px 14px; font-weight: 600; color: var(--primary-contrast); text-align: center;">
                            <i class="fas fa-coins"></i> المبلغ
                        </th>
                        <th style="padding: 12px 14px; font-weight: 600; color: var(--primary-contrast); text-align: center;">
                            <i class="fas fa-balance-scale"></i> الرصيد بعد الحركة
                        </th>
                        <th style="padding: 12px 16px; font-weight: 600; color: var(--primary-contrast); text-align: right;">
                            <i class="fas fa-sticky-note"></i> البيان والملاحظات
                        </th>
                        <th style="width: 180px; text-align: center; padding: 12px; font-weight: 600; color: var(--primary-contrast);">
                            <i class="fas fa-cogs"></i> الإجراءات
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($advances_data)): ?>
                        <?php $counter = 1; ?>
                        <?php foreach ($advances_data as $advance): ?>
                            <tr style="border-bottom: 1px solid var(--border-color);">
                                <td style="text-align: center; font-weight: bold; padding: 12px; color: var(--text-muted);">
                                    <?php echo $counter++; ?>
                                </td>
                                <td style="text-align: center; font-family: monospace; font-size: 0.92rem; padding: 12px 14px;">
                                    <?php echo htmlspecialchars(format_datetime_display($advance['date'])); ?>
                                </td>
                                <td style="text-align: center; padding: 12px 14px;">
                                    <?php if ($advance['type'] === 'deposit'): ?>
                                        <span class="badge badge-take" style="display: inline-flex; align-items: center; gap: 6px; font-weight: 700; padding: 5px 12px; border-radius: 6px;">
                                            <i class="fas fa-arrow-up"></i> دفع للمورد
                                        </span>
                                        <?php if (($advance['repay_method'] ?? 'daily') === 'advances_only'): ?>
                                            <span class="badge" style="background: rgba(100, 116, 139, 0.15); color: #475569; font-size: 0.72rem; margin-top: 4px; display: inline-flex; align-items: center; gap: 4px; padding: 3px 8px; border-radius: 4px;">
                                                <i class="fas fa-calculator"></i> في السلف فقط
                                            </span>
                                        <?php else: ?>
                                            <span class="badge" style="background: rgba(239, 68, 68, 0.15); color: #dc2626; font-size: 0.72rem; margin-top: 4px; display: inline-flex; align-items: center; gap: 4px; padding: 3px 8px; border-radius: 4px;">
                                                <i class="fas fa-cash-register"></i> مضاف للمصاريف اليومية
                                            </span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge badge-repay" style="display: inline-flex; align-items: center; gap: 6px; font-weight: 700; padding: 5px 12px; border-radius: 6px;">
                                            <i class="fas fa-arrow-down"></i> سحب من المورد
                                        </span>
                                        <?php if (($advance['repay_method'] ?? 'daily') === 'advances_only'): ?>
                                            <span class="badge" style="background: rgba(100, 116, 139, 0.15); color: #475569; font-size: 0.72rem; margin-top: 4px; display: inline-flex; align-items: center; gap: 4px; padding: 3px 8px; border-radius: 4px;">
                                                <i class="fas fa-calculator"></i> في السلف فقط
                                            </span>
                                        <?php else: ?>
                                            <span class="badge" style="background: rgba(16, 185, 129, 0.15); color: #059669; font-size: 0.72rem; margin-top: 4px; display: inline-flex; align-items: center; gap: 4px; padding: 3px 8px; border-radius: 4px;">
                                                <i class="fas fa-cash-register"></i> مضاف للوارد اليومي
                                            </span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center; font-weight: 800; font-size: 1rem; color: var(--text-color); padding: 12px 14px;">
                                    <?php echo number_format($advance['amount'], 2); ?> ج.م
                                </td>
                                <td style="text-align: center; font-weight: 800; font-family: monospace; padding: 12px 14px; color: <?php echo $advance['balance_after'] >= 0 ? '#059669' : '#dc2626'; ?>;">
                                    <?php echo number_format(abs($advance['balance_after']), 2); ?> ج.م
                                    <span style="font-size: 0.8rem; font-weight: 600;">
                                        <?php echo $advance['balance_after'] >= 0 ? '(له)' : '(عليه)'; ?>
                                    </span>
                                </td>
                                <td class="notes-td" style="text-align: right; padding: 12px 16px;">
                                    <?php echo htmlspecialchars($advance['notes'] ?: '-'); ?>
                                </td>
                                <td style="text-align: center; padding: 12px;">
                                    <div style="display: flex; justify-content: center; align-items: center; gap: 6px; margin: 0;">
                                        <a href="supplier_advance_edit.php?id=<?php echo urlencode($advance['id']); ?>&supplier_id=<?php echo urlencode($supplier_id); ?>"
                                            class="btn btn-secondary btn-sm" title="تعديل الحركة" style="padding: 6px 12px; display: inline-flex; align-items: center; gap: 6px;">
                                            <i class="fas fa-edit"></i> <span>تعديل</span>
                                        </a>
                                        <form method="POST" style="display:inline; margin:0;"
                                            onsubmit="return confirm('هل أنت متأكد من حذف حركة مبلغ <?php echo number_format($advance['amount'], 2); ?> ج.م؟');">
                                            <input type="hidden" name="delete_id" value="<?php echo htmlspecialchars($advance['id']); ?>">
                                            <button type="submit" class="btn btn-danger btn-sm" title="حذف" style="padding: 6px 10px; display: inline-flex; align-items: center; gap: 4px;">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 36px; color: var(--text-muted);">
                                <i class="fas fa-receipt" style="font-size: 2.5rem; display: block; margin-bottom: 8px; opacity: 0.3;"></i>
                                لا توجد حركات أو سُلف مسجلة لهذا المورد حتى الآن.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<script>
function updateSupplierRepayLabels() {
    const typeEl = document.getElementById('type');
    const repayLabel = document.getElementById('repay_method_label');
    const repaySelect = document.getElementById('repay_method');
    if (!typeEl || !repayLabel || !repaySelect) return;
    if (typeEl.value === 'withdrawal') {
        repayLabel.innerHTML = '<i class="fas fa-sliders-h" style="color: var(--primary-color);"></i> طريقة معالجة رد السُلفة:';
        repaySelect.options[0].text = 'إضافة للوارد في المصاريف اليومية (الخزينة)';
        repaySelect.options[1].text = 'حسابها في السلف فقط (بدون إضافة للمصاريف اليومية)';
    } else {
        repayLabel.innerHTML = '<i class="fas fa-sliders-h" style="color: var(--primary-color);"></i> طريقة معالجة السُلفة:';
        repaySelect.options[0].text = 'احتسابها في المصاريف اليومية (الخزينة)';
        repaySelect.options[1].text = 'احتسابها في السلف فقط ';
    }
}
document.getElementById('type')?.addEventListener('change', updateSupplierRepayLabels);
document.addEventListener('DOMContentLoaded', updateSupplierRepayLabels);
</script>

<?php require_once __DIR__ . '/../footer.php'; ?>
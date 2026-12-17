<?php
require_once __DIR__ . '/../config.php';

if (!function_exists('resequenceAdvanceNumbers')) {
    function resequenceAdvanceNumbers($db, $supplier_id)
    {
        try {
            $stmt = $db->prepare("
                SELECT id 
                FROM supplier_child_advances 
                WHERE supplier_id = ? 
                ORDER BY date DESC, advance_number ASC
            ");
            $stmt->execute([$supplier_id]);
            $advances = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $number = 1;
            foreach ($advances as $advance) {
                $update = $db->prepare("UPDATE supplier_child_advances SET advance_number = ? WHERE id = ?");
                $update->execute([$number, $advance['id']]);
                $number++;
            }
        } catch (PDOException $e) {
            file_put_contents(__DIR__ . '/../ERROR.log', "خطأ في إعادة ترقيم advance_number: " . $e->getMessage() . "\n", FILE_APPEND);
        }
    }
}

$current_date = date('Y-m-d\TH:i');
$errors = [];

// جلب جهات الصرف (العمال، المصانع، الموردين) مرتبين بالـ ID
try {
    $employees = $db->query("SELECT id, name FROM employees WHERE is_deleted = 0 ORDER BY CAST(id AS UNSIGNED) ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $factories = $db->query("SELECT id, name FROM factories ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $suppliers = $db->query("SELECT id, name FROM suppliers ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    file_put_contents(__DIR__ . '/../ERROR.log', "خطأ في جلب بيانات العمال/المصانع/الموردين: " . $e->getMessage() . "\n", FILE_APPEND);
    $employees = [];
    $factories = [];
    $suppliers = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $amount = (float)($_POST['amount'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');
    $date = normalize_input_datetime($_POST['date'] ?? date('Y-m-d H:i:s'));
    $target_type = $_POST['target_type'] ?? 'general'; // general, employee, supplier, factory
    $employee_id = trim($_POST['employee_id'] ?? '');
    $supplier_id = intval($_POST['supplier_id'] ?? 0);
    $factory_id = intval($_POST['factory_id'] ?? 0);

    if ($amount <= 0) {
        $errors[] = 'الرجاء إدخال مبلغ صحيح أكبر من الصفر.';
    } else {
        try {
            $db->beginTransaction();

            if ($target_type === 'employee') {
                if (empty($employee_id)) {
                    throw new Exception('يرجى اختيار العامل المراد تسجيل السُلفة له.');
                }
                $empStmt = $db->prepare("SELECT name FROM employees WHERE id = ? AND is_deleted = 0");
                $empStmt->execute([$employee_id]);
                $emp = $empStmt->fetch(PDO::FETCH_ASSOC);
                if (!$emp) {
                    throw new Exception('العامل المحدد غير موجود أو تم حذفه.');
                }

                // ملاحظة السلفة: خدها محفظة كاش
                $adv_notes = 'أخذ سلفة (محفظة كاش)' . ($notes !== '' ? ' - ' . $notes : '');
                $stmtAdv = $db->prepare("INSERT INTO employee_advances (employee_id, amount, notes, date, type, repay_method) VALUES (?, ?, ?, ?, 'take', 'cash')");
                $stmtAdv->execute([$employee_id, $amount, $adv_notes, $date]);
                $advance_id = $db->lastInsertId();

                // تسجيل في مصاريف الكاش مع الربط
                $desc = 'مصاريف الكاش: سُلفة للعامل: ' . $emp['name'] . ($notes !== '' ? ' (' . $notes . ')' : '') . ' - محفظة كاش';
                $stmtExp = $db->prepare("INSERT INTO daily_expenses (description, amount, date, source_table, source_id) VALUES (?, ?, ?, 'employee_advances', ?)");
                $stmtExp->execute([$desc, $amount, $date, $advance_id]);

            } elseif ($target_type === 'supplier') {
                if ($supplier_id <= 0) {
                    throw new Exception('يرجى اختيار المورد المراد تسجيل السُلفة له.');
                }
                $supStmt = $db->prepare("SELECT name FROM suppliers WHERE id = ?");
                $supStmt->execute([$supplier_id]);
                $sup = $supStmt->fetch(PDO::FETCH_ASSOC);
                if (!$sup) {
                    throw new Exception('المورد المحدد غير موجود.');
                }

                // ملاحظة السلفة: خدها محفظة كاش
                $adv_notes = 'أخذ سلفة (محفظة كاش)' . ($notes !== '' ? ' - ' . $notes : '');
                $stmtAdv = $db->prepare("INSERT INTO supplier_child_advances (supplier_id, advance_number, amount, notes, date, type, repay_method) VALUES (?, 0, ?, ?, ?, 'deposit', 'daily')");
                $stmtAdv->execute([$supplier_id, $amount, $adv_notes, $date]);
                $advance_id = $db->lastInsertId();
                resequenceAdvanceNumbers($db, $supplier_id);

                // تسجيل في مصاريف الكاش مع الربط
                $desc = 'مصاريف الكاش: سُلفة للمورد: ' . $sup['name'] . ($notes !== '' ? ' (' . $notes . ')' : '') . ' - محفظة كاش';
                $stmtExp = $db->prepare("INSERT INTO daily_expenses (description, amount, date, source_table, source_id) VALUES (?, ?, ?, 'supplier_child_advances', ?)");
                $stmtExp->execute([$desc, $amount, $date, $advance_id]);

            } elseif ($target_type === 'factory') {
                if ($factory_id <= 0) {
                    throw new Exception('يرجى اختيار المصنعية المراد تسجيل السُلفة لها.');
                }
                $facStmt = $db->prepare("SELECT name FROM factories WHERE id = ?");
                $facStmt->execute([$factory_id]);
                $fac = $facStmt->fetch(PDO::FETCH_ASSOC);
                if (!$fac) {
                    throw new Exception('المصنعية المحددة غير موجودة.');
                }

                // ملاحظة السلفة: خدها محفظة كاش
                $adv_notes = 'أخذ سلفة (محفظة كاش)' . ($notes !== '' ? ' - ' . $notes : '');
                $stmtAdv = $db->prepare("INSERT INTO factory_cash_advances (factory_id, amount, notes, date, type, repay_method) VALUES (?, ?, ?, ?, 'deposit', 'daily')");
                $stmtAdv->execute([$factory_id, $amount, $adv_notes, $date]);
                $advance_id = $db->lastInsertId();

                // تسجيل في مصاريف الكاش مع الربط
                $desc = 'مصاريف الكاش: سُلفة للمصنعية: ' . $fac['name'] . ($notes !== '' ? ' (' . $notes . ')' : '') . ' - محفظة كاش';
                $stmtExp = $db->prepare("INSERT INTO daily_expenses (description, amount, date, source_table, source_id) VALUES (?, ?, ?, 'factory_cash_advances', ?)");
                $stmtExp->execute([$desc, $amount, $date, $advance_id]);

            } else {
                // مصروف كاش عام (بدون تحديد جهة)
                $desc = 'مصاريف الكاش: ' . ($notes !== '' ? $notes : '-');
                $stmtExp = $db->prepare("INSERT INTO daily_expenses (description, amount, date) VALUES (?, ?, ?)");
                $stmtExp->execute([$desc, $amount, $date]);
            }

            $db->commit();
            header('Location: daily_expenses_index.php');
            exit;
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            file_put_contents(__DIR__ . '/../ERROR.log', "خطأ في إضافة مصاريف الكاش: " . $e->getMessage() . "\n", FILE_APPEND);
            $errors[] = $e->getMessage() ?: 'حدث خطأ أثناء حفظ مصاريف الكاش.';
        }
    }
}

require_once __DIR__ . '/../header.php';
?>

<style>
.cash-add-container {
    max-width: 820px;
    margin: 20px auto 40px auto;
    padding: 0 16px;
}
.cash-card {
    background: var(--bg-card, #ffffff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 14px;
    padding: 28px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.04);
}
.cash-hero-banner {
    background: linear-gradient(135deg, rgba(245, 158, 11, 0.12), rgba(217, 119, 6, 0.05));
    border-right: 4px solid #f59e0b;
    border-radius: 10px;
    padding: 16px 20px;
    margin-bottom: 24px;
    display: flex;
    gap: 14px;
    align-items: flex-start;
}
.cash-hero-banner .banner-icon {
    font-size: 1.5rem;
    color: #d97706;
    margin-top: 2px;
}
.cash-hero-banner .banner-text h4 {
    margin: 0 0 6px 0;
    color: #92400e;
    font-size: 1.05rem;
    font-weight: 700;
}
.cash-hero-banner .banner-text p {
    margin: 0;
    color: #78350f;
    font-size: 0.92rem;
    line-height: 1.5;
}
.target-type-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    gap: 12px;
    margin-bottom: 20px;
}
.target-type-option {
    position: relative;
}
.target-type-option input[type="radio"] {
    position: absolute;
    opacity: 0;
    pointer-events: none;
}
.target-type-label {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 16px 12px;
    border: 2px solid var(--border-color, #e2e8f0);
    border-radius: 12px;
    cursor: pointer;
    background: var(--bg-surface, #f8fafc);
    transition: all 0.2s ease-in-out;
    height: 100%;
}
.target-type-label i {
    font-size: 1.4rem;
    color: var(--text-muted, #64748b);
    margin-bottom: 8px;
    transition: color 0.2s;
}
.target-type-label .title {
    font-weight: 700;
    font-size: 0.95rem;
    color: var(--text-primary, #1e293b);
    margin-bottom: 4px;
}
.target-type-label .desc {
    font-size: 0.78rem;
    color: var(--text-muted, #64748b);
    line-height: 1.3;
}
.target-type-option input[type="radio"]:checked + .target-type-label {
    border-color: #f59e0b;
    background: rgba(245, 158, 11, 0.08);
    box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.15);
}
.target-type-option input[type="radio"]:checked + .target-type-label i {
    color: #d97706;
}
.target-type-option input[type="radio"]:checked + .target-type-label .title {
    color: #b45309;
}
.dynamic-select-panel {
    background: var(--bg-surface, #f8fafc);
    border: 1px dashed var(--border-color, #cbd5e1);
    border-radius: 10px;
    padding: 16px;
    margin-bottom: 20px;
}
.dynamic-select-panel label {
    font-weight: 700;
    font-size: 0.95rem;
    margin-bottom: 8px;
    display: block;
    color: var(--text-primary, #1e293b);
}
.dynamic-select-panel select {
    width: 100%;
    padding: 10px 14px;
    border: 1px solid var(--border-color, #cbd5e1);
    border-radius: 8px;
    font-size: 1rem;
    background: var(--bg-card, #ffffff);
    color: var(--text-primary, #1e293b);
}
.form-row-2 {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
    margin-bottom: 18px;
}
@media (max-width: 640px) {
    .form-row-2 {
        grid-template-columns: 1fr;
    }
}
.form-field {
    margin-bottom: 18px;
}
.form-field label {
    font-weight: 700;
    font-size: 0.95rem;
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    gap: 8px;
    color: var(--text-primary, #1e293b);
}
.form-field input, .form-field textarea {
    width: 100%;
    padding: 11px 14px;
    border: 1px solid var(--border-color, #cbd5e1);
    border-radius: 8px;
    font-size: 1rem;
    background: var(--bg-card, #ffffff);
    color: var(--text-primary, #1e293b);
    transition: border-color 0.2s;
}
.form-field input:focus, .form-field textarea:focus, .dynamic-select-panel select:focus {
    outline: none;
    border-color: #f59e0b;
    box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.15);
}
.target-badge-note {
    font-size: 0.85rem;
    color: #92400e;
    background: rgba(245, 158, 11, 0.12);
    padding: 6px 10px;
    border-radius: 6px;
    margin-top: 8px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.actions-buttons {
    display: flex;
    gap: 12px;
    margin-top: 26px;
    padding-top: 18px;
    border-top: 1px solid var(--border-color, #e2e8f0);
}
.search-box-wrap {
    position: relative;
    margin-bottom: 10px;
}
.search-box-wrap .search-icon {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--text-muted, #94a3b8);
    pointer-events: none;
    font-size: 0.95rem;
}
.search-box-wrap input.target-search-input {
    width: 100%;
    padding: 10px 38px 10px 34px;
    border: 1.5px solid var(--border-color, #cbd5e1);
    border-radius: 8px;
    font-size: 0.95rem;
    background: var(--bg-card, #ffffff);
    color: var(--text-primary, #1e293b);
    transition: all 0.2s ease;
}
.search-box-wrap input.target-search-input:focus {
    border-color: #f59e0b;
    outline: none;
    box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.15);
}
.search-box-wrap .clear-btn {
    position: absolute;
    left: 10px;
    top: 50%;
    transform: translateY(-50%);
    background: none;
    border: none;
    color: var(--text-muted, #94a3b8);
    cursor: pointer;
    padding: 4px;
    font-size: 0.85rem;
    display: none;
    line-height: 1;
}
.search-box-wrap .clear-btn:hover {
    color: #ef4444;
}
</style>

<main class="cash-add-container">
    <div class="page-header" style="margin-bottom: 20px;">
        <h1 class="page-title"><i class="fas fa-wallet" style="color:#f59e0b;"></i> تسجيل مصاريف الكاش (المحفظة)</h1>
        <p class="page-subtitle" style="color:var(--text-muted); margin-top: 4px;">تسجيل مصروفات المحافظ الإلكترونية والكاش الخارجي عامة أو كسلف للعاملين والورش والموردين.</p>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger" style="margin-bottom: 20px;">
            <i class="fas fa-exclamation-circle"></i>
            <div><?php echo htmlspecialchars($errors[0]); ?></div>
        </div>
    <?php endif; ?>

    <div class="cash-hero-banner">
        <div class="banner-icon"><i class="fas fa-info-circle"></i></div>
        <div class="banner-text">
            <h4>منطق مصاريف الكاش المحاسبي</h4>
            <p>
                <strong>المصاريف العامة:</strong> لا تخصم من الخزينة ولا تجعل رصيد الدرج سالباً؛ بل تُعرض في خانة خاصة للعلم والإحصاء فقط.<br>
                <strong>عند التوجيه لعامل/مورد/مصنعية:</strong> تُسجل في حسابه كـ <u>أخذ سُلفة</u> بملاحظة (محفظة كاش) فتؤثر في رصيد سُلفه، وتُدرج في مصاريف الكاش دون خصم من الخزينة.
            </p>
        </div>
    </div>

    <div class="cash-card">
        <form method="POST" id="cashExpenseForm">
            <!-- اختيار جهة المصروف -->
            <label style="font-weight: 700; margin-bottom: 10px; display: block; font-size: 1rem;">
                <i class="fas fa-bullseye" style="color:#f59e0b;"></i> جهة الصرف / المستفيد:
            </label>
            <div class="target-type-grid">
                <div class="target-type-option">
                    <input type="radio" name="target_type" id="type_general" value="general" checked>
                    <label for="type_general" class="target-type-label">
                        <i class="fas fa-receipt"></i>
                        <span class="title">مصروف عام</span>
                        <span class="desc">نثريات، شحن، طوارئ (بدون تحديد جهة)</span>
                    </label>
                </div>
                <div class="target-type-option">
                    <input type="radio" name="target_type" id="type_employee" value="employee">
                    <label for="type_employee" class="target-type-label">
                        <i class="fas fa-user-tag"></i>
                        <span class="title">عامل</span>
                        <span class="desc">تسجيل أخذ سُلفة للعامل بمحفظة كاش</span>
                    </label>
                </div>
                <div class="target-type-option">
                    <input type="radio" name="target_type" id="type_supplier" value="supplier">
                    <label for="type_supplier" class="target-type-label">
                        <i class="fas fa-truck"></i>
                        <span class="title">مورد</span>
                        <span class="desc">تسجيل أخذ سُلفة للمورد بمحفظة كاش</span>
                    </label>
                </div>
                <div class="target-type-option">
                    <input type="radio" name="target_type" id="type_factory" value="factory">
                    <label for="type_factory" class="target-type-label">
                        <i class="fas fa-industry"></i>
                        <span class="title">مصنعية</span>
                        <span class="desc">تسجيل أخذ سُلفة للمصنعية بمحفظة كاش</span>
                    </label>
                </div>
            </div>

            <!-- قائمة العمال المنبثقة -->
            <div id="employee_group" class="dynamic-select-panel" style="display: none;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <label for="employee_id" style="margin-bottom: 0;">
                        <i class="fas fa-user"></i> اختر العامل المستفيد من السُلفة:
                    </label>
                    <span id="emp_count_badge" style="font-size: 0.8rem; background: #e2e8f0; color: #475569; padding: 2px 8px; border-radius: 6px; font-weight: 600;">
                        <?php echo count($employees); ?> عامل
                    </span>
                </div>
                <div class="search-box-wrap">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" id="employee_search" class="target-search-input" 
                           placeholder="🔍 ابحث بالاسم أو رقم الـ ID للعامل..." 
                           autocomplete="off" 
                           oninput="filterSelectOptions('employee_search', 'employee_id', 'emp_count_badge')">
                    <button type="button" id="employee_clear" class="clear-btn" onclick="clearSelectSearch('employee_search', 'employee_id', 'emp_count_badge')" title="مسح">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <select name="employee_id" id="employee_id">
                    <option value="">-- اختر العامل --</option>
                    <?php foreach ($employees as $emp): ?>
                        <option value="<?php echo htmlspecialchars($emp['id']); ?>">
                            #<?php echo htmlspecialchars($emp['id']); ?> - <?php echo htmlspecialchars($emp['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="target-badge-note">
                    <i class="fas fa-check-circle"></i> سيتم تسجيل المبلغ في كشف حساب العامل كـ (أخذ سُلفة - استلام عبر محفظة كاش).
                </div>
            </div>

            <!-- قائمة الموردين المنبثقة -->
            <div id="supplier_group" class="dynamic-select-panel" style="display: none;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <label for="supplier_id" style="margin-bottom: 0;">
                        <i class="fas fa-truck"></i> اختر المورد المستفيد من السُلفة:
                    </label>
                    <span id="sup_count_badge" style="font-size: 0.8rem; background: #e2e8f0; color: #475569; padding: 2px 8px; border-radius: 6px; font-weight: 600;">
                        <?php echo count($suppliers); ?> مورد
                    </span>
                </div>
                <div class="search-box-wrap">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" id="supplier_search" class="target-search-input" 
                           placeholder="🔍 ابحث بالاسم أو رقم الـ ID للمورد..." 
                           autocomplete="off" 
                           oninput="filterSelectOptions('supplier_search', 'supplier_id', 'sup_count_badge')">
                    <button type="button" id="supplier_clear" class="clear-btn" onclick="clearSelectSearch('supplier_search', 'supplier_id', 'sup_count_badge')" title="مسح">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <select name="supplier_id" id="supplier_id">
                    <option value="">-- اختر المورد --</option>
                    <?php foreach ($suppliers as $sup): ?>
                        <option value="<?php echo (int)$sup['id']; ?>">
                            #<?php echo (int)$sup['id']; ?> - <?php echo htmlspecialchars($sup['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="target-badge-note">
                    <i class="fas fa-check-circle"></i> سيتم تسجيل المبلغ في كشف حساب المورد كـ (أخذ سُلفة - استلام عبر محفظة كاش).
                </div>
            </div>

            <!-- قائمة المصانع المنبثقة -->
            <div id="factory_group" class="dynamic-select-panel" style="display: none;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                    <label for="factory_id" style="margin-bottom: 0;">
                        <i class="fas fa-industry"></i> اختر المصنعية المستفيدة من السُلفة:
                    </label>
                    <span id="fac_count_badge" style="font-size: 0.8rem; background: #e2e8f0; color: #475569; padding: 2px 8px; border-radius: 6px; font-weight: 600;">
                        <?php echo count($factories); ?> مصنعية
                    </span>
                </div>
                <div class="search-box-wrap">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" id="factory_search" class="target-search-input" 
                           placeholder="🔍 ابحث بالاسم أو رقم الـ ID للمصنعية..." 
                           autocomplete="off" 
                           oninput="filterSelectOptions('factory_search', 'factory_id', 'fac_count_badge')">
                    <button type="button" id="factory_clear" class="clear-btn" onclick="clearSelectSearch('factory_search', 'factory_id', 'fac_count_badge')" title="مسح">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <select name="factory_id" id="factory_id">
                    <option value="">-- اختر المصنعية --</option>
                    <?php foreach ($factories as $fac): ?>
                        <option value="<?php echo (int)$fac['id']; ?>">
                            #<?php echo (int)$fac['id']; ?> - <?php echo htmlspecialchars($fac['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="target-badge-note">
                    <i class="fas fa-check-circle"></i> سيتم تسجيل المبلغ في كشف حساب المصنعية كـ (أخذ سُلفة - استلام عبر محفظة كاش).
                </div>
            </div>

            <div class="form-row-2">
                <div class="form-field">
                    <label for="amount"><i class="fas fa-pound-sign" style="color:var(--danger, #ef4444);"></i> المبلغ (جنيه) *</label>
                    <input type="number" name="amount" id="amount" step="0.01" min="0.01" placeholder="0.00" required>
                </div>
                <div class="form-field">
                    <label for="date"><i class="fas fa-calendar-alt" style="color:var(--primary, #3b82f6);"></i> التاريخ والوقت *</label>
                    <input type="datetime-local" name="date" id="date" value="<?php echo htmlspecialchars($current_date); ?>" required>
                </div>
            </div>

            <div class="form-field">
                <label for="notes"><i class="fas fa-comment-alt" style="color:var(--text-muted, #64748b);"></i> البيان / ملاحظات إضافية</label>
                <textarea name="notes" id="notes" rows="3" placeholder="اكتب تفاصيل أو سبب الصرف (مثل: شحن فودافون كاش، مصاريف نقل، تفاصيل السلفة...)"></textarea>
            </div>

            <div class="actions-buttons">
                <button type="submit" class="btn btn-primary" style="background:#d97706; border-color:#d97706; padding:10px 24px; font-size:1rem; font-weight:700;">
                    <i class="fas fa-save"></i> حفظ مصاريف الكاش
                </button>
                <a href="daily_expenses_index.php" class="btn btn-secondary" style="padding:10px 20px; font-size:1rem;">
                    <i class="fas fa-arrow-right"></i> رجوع للمصاريف اليومية
                </a>
            </div>
        </form>
    </div>
</main>

<script>
function normalizeArabic(text) {
    if (!text) return '';
    return text
        .toString()
        .toLowerCase()
        .replace(/[إأآا]/g, 'ا')
        .replace(/[يى]/g, 'ي')
        .replace(/[ةه]/g, 'ه')
        .replace(/[\u064B-\u065F]/g, '') // remove tashkeel
        .trim();
}

function filterSelectOptions(searchId, selectId, badgeId) {
    const searchInput = document.getElementById(searchId);
    if (!searchInput) return;
    const query = normalizeArabic(searchInput.value);
    const select = document.getElementById(selectId);
    if (!select) return;

    const clearBtnId = searchId.replace('_search', '_clear');
    const clearBtn = document.getElementById(clearBtnId);
    if (clearBtn) {
        clearBtn.style.display = searchInput.value ? 'block' : 'none';
    }

    const options = select.options;
    let visibleCount = 0;
    let firstVisible = null;

    for (let i = 0; i < options.length; i++) {
        const opt = options[i];
        if (opt.value === '') {
            opt.style.display = '';
            opt.hidden = false;
            continue;
        }

        const text = normalizeArabic(opt.textContent);
        const val = normalizeArabic(opt.value);
        const matches = query === '' || text.includes(query) || val.includes(query);

        if (matches) {
            opt.style.display = '';
            opt.hidden = false;
            visibleCount++;
            if (!firstVisible) firstVisible = opt;
        } else {
            opt.style.display = 'none';
            opt.hidden = true;
        }
    }

    if (badgeId) {
        const badge = document.getElementById(badgeId);
        if (badge) {
            if (query !== '') {
                badge.textContent = visibleCount + ' مطابق';
                badge.style.background = visibleCount > 0 ? '#fef3c7' : '#fee2e2';
                badge.style.color = visibleCount > 0 ? '#92400e' : '#991b1b';
            } else {
                const labelType = selectId === 'employee_id' ? ' عامل' : (selectId === 'supplier_id' ? ' مورد' : ' مصنعية');
                badge.textContent = visibleCount + labelType;
                badge.style.background = '#e2e8f0';
                badge.style.color = '#475569';
            }
        }
    }

    if (query !== '' && firstVisible) {
        const currentSelectedOpt = select.querySelector(`option[value="${select.value}"]`);
        if (!currentSelectedOpt || currentSelectedOpt.hidden) {
            select.value = firstVisible.value;
        }
    }
}

function clearSelectSearch(searchId, selectId, badgeId) {
    const searchInput = document.getElementById(searchId);
    if (searchInput) {
        searchInput.value = '';
        filterSelectOptions(searchId, selectId, badgeId);
        searchInput.focus();
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const radioTypes = document.querySelectorAll('input[name="target_type"]');
    const employeeGroup = document.getElementById('employee_group');
    const supplierGroup = document.getElementById('supplier_group');
    const factoryGroup = document.getElementById('factory_group');

    const employeeSelect = document.getElementById('employee_id');
    const supplierSelect = document.getElementById('supplier_id');
    const factorySelect = document.getElementById('factory_id');

    function togglePanels() {
        const selected = document.querySelector('input[name="target_type"]:checked').value;

        // Hide all
        employeeGroup.style.display = 'none';
        supplierGroup.style.display = 'none';
        factoryGroup.style.display = 'none';

        employeeSelect.removeAttribute('required');
        supplierSelect.removeAttribute('required');
        factorySelect.removeAttribute('required');

        if (selected === 'employee') {
            employeeGroup.style.display = 'block';
            employeeSelect.setAttribute('required', 'required');
            setTimeout(function() {
                const s = document.getElementById('employee_search');
                if (s) s.focus();
            }, 50);
        } else if (selected === 'supplier') {
            supplierGroup.style.display = 'block';
            supplierSelect.setAttribute('required', 'required');
            setTimeout(function() {
                const s = document.getElementById('supplier_search');
                if (s) s.focus();
            }, 50);
        } else if (selected === 'factory') {
            factoryGroup.style.display = 'block';
            factorySelect.setAttribute('required', 'required');
            setTimeout(function() {
                const s = document.getElementById('factory_search');
                if (s) s.focus();
            }, 50);
        }
    }

    radioTypes.forEach(function(radio) {
        radio.addEventListener('change', togglePanels);
    });

    togglePanels();
});
</script>

<?php require_once __DIR__ . '/../footer.php'; ?>

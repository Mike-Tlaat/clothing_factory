<?php
ob_start();
require_once __DIR__ . '/../config.php';

// التأكد من وجود نوع الكشف
$type = $_GET['type'] ?? 'debts';
if (!in_array($type, ['debts', 'receivables'])) {
    header('Location: debts_and_receivables.php');
    exit;
}

// معالجة تعديل سُلفة مصنع
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_factory_advance'])) {
    $advance_id = $_POST['advance_id'] ?? '';
    $amount = (float)($_POST['amount'] ?? 0);
    $advance_type = $_POST['type'] ?? 'withdrawal';
    $date = normalize_input_datetime($_POST['date'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    try {
        $stmt = $db->prepare("
            UPDATE factory_cash_advances 
            SET amount = ?, type = ?, date = ?, notes = ?
            WHERE id = ?
        ");
        $stmt->execute([$amount, $advance_type, $date, $notes, $advance_id]);
    } catch (PDOException $e) {
        file_put_contents(__DIR__ . '/../debug.log', "خطأ في تعديل سُلفة مصنع: " . $e->getMessage() . "\n", FILE_APPEND);
    }
    header("Location: debts_details.php?type=" . urlencode($type));
    exit;
}

// معالجة تعديل سُلفة مورد
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_supplier_advance'])) {
    $advance_id = $_POST['advance_id'] ?? '';
    $supplier_id = $_POST['supplier_id'] ?? '';
    $amount = (float)($_POST['amount'] ?? 0);
    $advance_type = $_POST['type'] ?? 'withdrawal';
    $date = normalize_input_datetime($_POST['date'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    try {
        $stmt = $db->prepare("
            UPDATE supplier_child_advances 
            SET amount = ?, type = ?, date = ?, notes = ?
            WHERE id = ?
        ");
        $stmt->execute([$amount, $advance_type, $date, $notes, $advance_id]);

        // إعادة ترقيم advance_number
        $resequence = $db->prepare("
            SELECT id 
            FROM supplier_child_advances 
            WHERE supplier_id = ? 
            ORDER BY date DESC
        ");
        $resequence->execute([$supplier_id]);
        $advances = $resequence->fetchAll(PDO::FETCH_ASSOC);

        $number = 1;
        foreach ($advances as $advance) {
            $update = $db->prepare("UPDATE supplier_child_advances SET advance_number = ? WHERE id = ?");
            $update->execute([$number, $advance['id']]);
            $number++;
        }
    } catch (PDOException $e) {
        file_put_contents(__DIR__ . '/../debug.log', "خطأ في تعديل سُلفة مورد: " . $e->getMessage() . "\n", FILE_APPEND);
    }
    header("Location: debts_details.php?type=" . urlencode($type));
    exit;
}

// معالجة حذف سُلفة مصنع
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_factory_advance_id'])) {
    $delete_id = $_POST['advance_id'] ?? '';
    try {
        $stmt = $db->prepare("DELETE FROM factory_cash_advances WHERE id = ?");
        $stmt->execute([$delete_id]);
        deleteAdvanceCashEntry($db, 'factory_cash_advances', $delete_id);
    } catch (PDOException $e) {
        file_put_contents(__DIR__ . '/../debug.log', "خطأ في حذف سُلفة مصنع: " . $e->getMessage() . "\n", FILE_APPEND);
    }
    header("Location: debts_details.php?type=" . urlencode($type));
    exit;
}

// معالجة حذف سُلفة مورد
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_supplier_advance_id'])) {
    $delete_id = $_POST['advance_id'] ?? '';
    $supplier_id = $_POST['supplier_id'] ?? '';
    try {
        $stmt = $db->prepare("DELETE FROM supplier_child_advances WHERE id = ?");
        $stmt->execute([$delete_id]);
        deleteAdvanceCashEntry($db, 'supplier_child_advances', $delete_id);

        // إعادة ترقيم advance_number
        $resequence = $db->prepare("
            SELECT id 
            FROM supplier_child_advances 
            WHERE supplier_id = ? 
            ORDER BY date DESC
        ");
        $resequence->execute([$supplier_id]);
        $advances = $resequence->fetchAll(PDO::FETCH_ASSOC);

        $number = 1;
        foreach ($advances as $advance) {
            $update = $db->prepare("UPDATE supplier_child_advances SET advance_number = ? WHERE id = ?");
            $update->execute([$number, $advance['id']]);
            $number++;
        }
    } catch (PDOException $e) {
        file_put_contents(__DIR__ . '/../debug.log', "خطأ في حذف سُلفة مورد: " . $e->getMessage() . "\n", FILE_APPEND);
    }
    header("Location: debts_details.php?type=" . urlencode($type));
    exit;
}

// التحقق من وجود الجداول
$check_supplier_table = $db->query("SHOW TABLES LIKE 'supplier_child_advances'")->fetch();
if (!$check_supplier_table) {
    die("خطأ: جدول supplier_child_advances غير موجود في قاعدة البيانات.");
}

// جلب بيانات المصانع وأرصدتها
$factory_advances = $db->query("
    SELECT fa.*, f.name AS factory_name 
    FROM factory_cash_advances fa 
    JOIN factories f ON fa.factory_id = f.id
    ORDER BY fa.date DESC
")->fetchAll(PDO::FETCH_ASSOC);

$factory_balances = [];
foreach ($factory_advances as $advance) {
    $factory_id = $advance['factory_id'];
    if (!isset($factory_balances[$factory_id])) {
        $factory_balances[$factory_id] = [
            'name' => $advance['factory_name'], 
            'balance' => 0, 
            'advances' => [],
            'deposits_total' => 0,
            'withdrawals_total' => 0
        ];
    }
    $factory_balances[$factory_id]['advances'][] = $advance;
    if ($advance['type'] === 'deposit') {
        $factory_balances[$factory_id]['balance'] += (float)$advance['amount'];
        $factory_balances[$factory_id]['deposits_total'] += (float)$advance['amount'];
    } else {
        $factory_balances[$factory_id]['balance'] -= (float)$advance['amount'];
        $factory_balances[$factory_id]['withdrawals_total'] += (float)$advance['amount'];
    }
}

// جلب بيانات الموردين وأرصدتها
$supplier_advances = $db->query("
    SELECT sa.*, s.name AS supplier_name 
    FROM supplier_child_advances sa 
    JOIN suppliers s ON sa.supplier_id = s.id
    ORDER BY sa.date DESC
")->fetchAll(PDO::FETCH_ASSOC);

$supplier_balances = [];
foreach ($supplier_advances as $advance) {
    $supplier_id = $advance['supplier_id'];
    if (!isset($supplier_balances[$supplier_id])) {
        $supplier_balances[$supplier_id] = [
            'name' => $advance['supplier_name'], 
            'balance' => 0, 
            'advances' => [],
            'deposits_total' => 0,
            'withdrawals_total' => 0
        ];
    }
    $supplier_balances[$supplier_id]['advances'][] = $advance;
    if ($advance['type'] === 'deposit') {
        $supplier_balances[$supplier_id]['balance'] += (float)$advance['amount'];
        $supplier_balances[$supplier_id]['deposits_total'] += (float)$advance['amount'];
    } else {
        $supplier_balances[$supplier_id]['balance'] -= (float)$advance['amount'];
        $supplier_balances[$supplier_id]['withdrawals_total'] += (float)$advance['amount'];
    }
}

// تصنيف البيانات حسب نوع الكشف (ديون أو مستحقات)
$matched_factories = [];
$total_factories_amount = 0;
foreach ($factory_balances as $fid => $data) {
    if (($type === 'debts' && $data['balance'] < 0) || ($type === 'receivables' && $data['balance'] > 0)) {
        $matched_factories[$fid] = $data;
        $total_factories_amount += abs($data['balance']);
    }
}

$matched_suppliers = [];
$total_suppliers_amount = 0;
foreach ($supplier_balances as $sid => $data) {
    if (($type === 'debts' && $data['balance'] < 0) || ($type === 'receivables' && $data['balance'] > 0)) {
        $matched_suppliers[$sid] = $data;
        $total_suppliers_amount += abs($data['balance']);
    }
}

$grand_total_amount = $total_factories_amount + $total_suppliers_amount;
$grand_total_entities = count($matched_factories) + count($matched_suppliers);

$is_debts = ($type === 'debts');
$page_title = $is_debts ? 'ديون والتزامات المصنع (الالتزامات للغير)' : 'مستحقات وأموال المصنع (المبالغ المستحقة لنا)';
$theme_color = $is_debts ? 'var(--danger, #ef4444)' : 'var(--success, #10b981)';

require_once __DIR__ . '/../header.php';
?>

<style>
/* ==========================================================================
   تصميم كشف الديون والمستحقات المطور - Executive Ledger UI
   ========================================================================== */
.debts-page-wrap {
    display: flex;
    flex-direction: column;
    gap: 20px;
    width: 100%;
}

/* بطاقة الهيدر الرئيسية */
.debts-hero-card {
    background-color: var(--bg-surface);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg, 12px);
    padding: 24px;
    box-shadow: var(--shadow-sm);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    position: relative;
    overflow: hidden;
}

.debts-hero-card::before {
    content: '';
    position: absolute;
    top: 0;
    right: 0;
    width: 6px;
    height: 100%;
    background-color: <?php echo $is_debts ? '#ef4444' : '#10b981'; ?>;
}

.debts-hero-title-group {
    display: flex;
    align-items: center;
    gap: 16px;
}

.debts-hero-icon {
    width: 54px;
    height: 54px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.6rem;
    flex-shrink: 0;
    background: <?php echo $is_debts ? 'rgba(239, 68, 68, 0.12)' : 'rgba(16, 185, 129, 0.12)'; ?>;
    color: <?php echo $is_debts ? '#ef4444' : '#10b981'; ?>;
}

.debts-hero-headings h1 {
    font-size: 1.4rem;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0 0 6px 0;
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.debts-hero-badge {
    font-size: 0.76rem;
    font-weight: 700;
    padding: 3px 10px;
    border-radius: 20px;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: <?php echo $is_debts ? 'rgba(239, 68, 68, 0.12)' : 'rgba(16, 185, 129, 0.12)'; ?>;
    color: <?php echo $is_debts ? '#dc2626' : '#059669'; ?>;
    border: 1px solid <?php echo $is_debts ? 'rgba(239, 68, 68, 0.25)' : 'rgba(16, 185, 129, 0.25)'; ?>;
}

.debts-hero-sub {
    font-size: 0.88rem;
    color: var(--text-muted);
    margin: 0;
}

.debts-hero-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

/* بطاقات المؤشرات المالية التنفيذية */
.debts-kpi-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 16px;
}

.debts-kpi-card {
    background-color: var(--bg-surface);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg, 12px);
    padding: 18px 20px;
    box-shadow: var(--shadow-xs);
    display: flex;
    flex-direction: column;
    gap: 10px;
    position: relative;
    transition: transform 0.2s, box-shadow 0.2s;
}

.debts-kpi-card:hover {
    transform: translateY(-2px);
    box-shadow: var(--shadow-sm);
}

.debts-kpi-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.debts-kpi-title {
    font-size: 0.88rem;
    font-weight: 700;
    color: var(--text-muted);
}

.debts-kpi-icon {
    width: 40px;
    height: 40px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.15rem;
}

.debts-kpi-val {
    font-size: 1.65rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums lining-nums;
    line-height: 1.2;
}

.debts-kpi-val small {
    font-size: 0.82rem;
    font-weight: 600;
    color: var(--text-muted);
    margin-right: 4px;
}

.debts-kpi-meta {
    font-size: 0.78rem;
    color: var(--text-muted);
    display: flex;
    align-items: center;
    gap: 6px;
    padding-top: 8px;
    border-top: 1px dashed var(--border-color-subtle, rgba(0,0,0,0.06));
}

/* شريط التبويبات والتحكم */
.debts-controls-bar {
    background-color: var(--bg-surface);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg, 12px);
    padding: 12px 18px;
    box-shadow: var(--shadow-xs);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
}

.debts-segmented-tabs {
    display: inline-flex;
    background: var(--bg-subtle, rgba(0,0,0,0.04));
    padding: 4px;
    border-radius: 10px;
    gap: 4px;
}

.debts-tab-btn {
    border: none;
    background: transparent;
    padding: 8px 16px;
    border-radius: 8px;
    font-size: 0.88rem;
    font-weight: 700;
    color: var(--text-muted);
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s ease;
}

.debts-tab-btn.active {
    background: var(--bg-surface);
    color: var(--primary);
    box-shadow: 0 1px 3px rgba(0,0,0,0.08);
}

.debts-tab-pill {
    font-size: 0.72rem;
    font-weight: 800;
    padding: 2px 7px;
    border-radius: 12px;
    background: rgba(0,0,0,0.06);
    color: var(--text-primary);
}

.debts-tab-btn.active .debts-tab-pill {
    background: var(--primary);
    color: #ffffff;
}

.debts-filter-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    flex: 1;
    justify-content: flex-end;
}

.debts-search-box {
    position: relative;
    min-width: 240px;
    max-width: 340px;
    flex: 1;
}

.debts-search-box i {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--text-muted);
    font-size: 0.9rem;
}

.debts-search-input {
    width: 100%;
    padding: 8px 36px 8px 12px;
    font-size: 0.88rem;
    border: 1px solid var(--border-color);
    border-radius: 8px;
    background: var(--bg-surface);
    color: var(--text-primary);
    outline: none;
    transition: border-color 0.2s, box-shadow 0.2s;
}

.debts-search-input:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.15);
}

/* قائمة كروت الجهات (الأكورديون المتطور) */
.entities-grid {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.entity-ledger-card {
    background-color: var(--bg-surface);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg, 12px);
    overflow: hidden;
    box-shadow: var(--shadow-xs);
    transition: border-color 0.2s, box-shadow 0.2s;
}

.entity-ledger-card:hover {
    border-color: var(--border-color-strong, #cbd5e1);
}

.entity-header {
    padding: 16px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    cursor: pointer;
    user-select: none;
    background: var(--bg-surface);
    transition: background 0.15s ease;
    flex-wrap: wrap;
}

.entity-header:hover {
    background: var(--bg-subtle, rgba(0,0,0,0.015));
}

.entity-main-info {
    display: flex;
    align-items: center;
    gap: 14px;
}

.entity-avatar {
    width: 44px;
    height: 44px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.25rem;
    flex-shrink: 0;
    background: rgba(2, 132, 199, 0.1);
    color: var(--primary, #0284c7);
}

.entity-name-wrap {
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.entity-name {
    font-size: 1.05rem;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
}

.entity-moves-count {
    font-size: 0.78rem;
    color: var(--text-muted);
}

.entity-balances-cluster {
    display: flex;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
}

.balance-metric-box {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
}

.balance-metric-label {
    font-size: 0.72rem;
    font-weight: 700;
    color: var(--text-muted);
    text-transform: uppercase;
}

.balance-amount-pill {
    font-size: 1.15rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums lining-nums;
    padding: 4px 12px;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.pill-debt {
    background: rgba(239, 68, 68, 0.12);
    color: #ef4444;
    border: 1px solid rgba(239, 68, 68, 0.25);
}

.pill-receivable {
    background: rgba(16, 185, 129, 0.12);
    color: #10b981;
    border: 1px solid rgba(16, 185, 129, 0.25);
}

.entity-toggle-btn {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--bg-subtle, rgba(0,0,0,0.04));
    color: var(--text-muted);
    transition: transform 0.2s ease, background 0.2s;
}

.entity-ledger-card.expanded .entity-toggle-btn {
    transform: rotate(180deg);
    background: var(--primary);
    color: #ffffff;
}

/* جدول الحركات داخل الكارت */
.entity-details-body {
    display: none;
    border-top: 1px solid var(--border-color);
    background: var(--bg-surface);
}

.entity-ledger-card.expanded .entity-details-body {
    display: block;
}

.entity-table-wrap {
    width: 100%;
    overflow-x: auto;
    margin: 0;
}

.entity-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.86rem;
}

.entity-table th {
    background: var(--bg-subtle, rgba(0,0,0,0.02));
    padding: 10px 14px;
    color: var(--text-muted);
    font-weight: 700;
    text-align: right;
    border-bottom: 1px solid var(--border-color);
    white-space: nowrap;
}

.entity-table td {
    padding: 12px 14px;
    border-bottom: 1px solid var(--border-color-subtle, rgba(0,0,0,0.04));
    color: var(--text-primary);
    vertical-align: middle;
}

.entity-table tr:last-child td {
    border-bottom: none;
}

.entity-table tr:hover td {
    background: var(--bg-subtle, rgba(0,0,0,0.015));
}

.badge-type-deposit {
    background: rgba(16, 185, 129, 0.12);
    color: #059669;
    border: 1px solid rgba(16, 185, 129, 0.25);
    font-weight: 700;
    font-size: 0.76rem;
    padding: 3px 8px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.badge-type-withdrawal {
    background: rgba(245, 158, 11, 0.12);
    color: #d97706;
    border: 1px solid rgba(245, 158, 11, 0.25);
    font-weight: 700;
    font-size: 0.76rem;
    padding: 3px 8px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

/* حالة الفراغ */
.empty-entities-card {
    background: var(--bg-surface);
    border: 1px dashed var(--border-color);
    border-radius: var(--radius-lg, 12px);
    padding: 48px 24px;
    text-align: center;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 12px;
}

.empty-entities-icon {
    width: 64px;
    height: 64px;
    border-radius: 50%;
    background: rgba(16, 185, 129, 0.1);
    color: #10b981;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.8rem;
}

.empty-entities-title {
    font-size: 1.1rem;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
}

.empty-entities-desc {
    font-size: 0.88rem;
    color: var(--text-muted);
    margin: 0;
    max-width: 450px;
}

/* مودال التعديل العالمي السلس */
.debts-modal-backdrop {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.6);
    backdrop-filter: blur(4px);
    z-index: 1000;
    align-items: center;
    justify-content: center;
    padding: 20px;
}

.debts-modal-backdrop.active {
    display: flex;
}

.debts-modal-dialog {
    background: var(--bg-surface);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg, 14px);
    width: 100%;
    max-width: 520px;
    box-shadow: var(--shadow-lg, 0 20px 25px -5px rgba(0, 0, 0, 0.2));
    overflow: hidden;
    animation: modalScaleIn 0.2s cubic-bezier(0.16, 1, 0.3, 1);
}

@keyframes modalScaleIn {
    from { opacity: 0; transform: scale(0.95); }
    to { opacity: 1; transform: scale(1); }
}

.debts-modal-header {
    padding: 16px 20px;
    border-bottom: 1px solid var(--border-color);
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: var(--bg-subtle, rgba(0,0,0,0.02));
}

.debts-modal-title {
    font-size: 1.05rem;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
    display: flex;
    align-items: center;
    gap: 8px;
}

.debts-modal-close {
    border: none;
    background: transparent;
    color: var(--text-muted);
    font-size: 1.1rem;
    cursor: pointer;
    width: 32px;
    height: 32px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background 0.2s, color 0.2s;
}

.debts-modal-close:hover {
    background: var(--bg-subtle, rgba(0,0,0,0.06));
    color: var(--danger, #ef4444);
}

.debts-modal-body {
    padding: 20px;
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.modal-form-group {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.modal-form-group label {
    font-size: 0.84rem;
    font-weight: 700;
    color: var(--text-primary);
    display: flex;
    align-items: center;
    gap: 6px;
}

.modal-form-group label i {
    color: var(--primary);
}

.modal-form-group input,
.modal-form-group select,
.modal-form-group textarea {
    width: 100%;
    padding: 9px 12px;
    border: 1px solid var(--border-color);
    border-radius: 8px;
    background: var(--bg-surface);
    color: var(--text-primary);
    font-size: 0.9rem;
    outline: none;
    transition: border-color 0.2s, box-shadow 0.2s;
}

.modal-form-group input:focus,
.modal-form-group select:focus,
.modal-form-group textarea:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.15);
}

.debts-modal-footer {
    padding: 14px 20px;
    border-top: 1px solid var(--border-color);
    background: var(--bg-subtle, rgba(0,0,0,0.02));
    display: flex;
    justify-content: flex-end;
    gap: 10px;
}
</style>

<main class="settings-container" style="max-width: 1400px; margin: 0 auto; padding: 24px 20px;">
    <div class="debts-page-wrap">

        <!-- هيدر الصفحة الرئيسي -->
        <div class="debts-hero-card">
            <div class="debts-hero-title-group">
                <div class="debts-hero-icon">
                    <i class="fas <?php echo $is_debts ? 'fa-file-invoice-dollar' : 'fa-hand-holding-usd'; ?>"></i>
                </div>
                <div class="debts-hero-headings">
                    <h1>
                        <span><?php echo $is_debts ? 'ديون والتزامات المصنع' : 'مستحقات وأموال المصنع'; ?></span>
                        <span class="debts-hero-badge">
                            <i class="fas <?php echo $is_debts ? 'fa-arrow-circle-up' : 'fa-arrow-circle-down'; ?>"></i>
                            <?php echo $is_debts ? 'علينا للغير (التزامات واجبة السداد)' : 'لنا على الغير (مستحقات )'; ?>
                        </span>
                    </h1>
                    <p class="debts-hero-sub">
                        <?php if ($is_debts): ?>
                            كشف الالتزامات المالية والديون المستحقة لورش ومصانع التشغيل وموردي الخامات الواجب سدادها من الخزينة
                        <?php else: ?>
                            كشف الأرصدة والسُلف وال المالية المستحقة للمصنع في ذمة ورش التشغيل وموردي الخامات
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <div class="debts-hero-actions">
                <!-- زر التبديل السريع بين الديون والمستحقات -->
                <?php if ($is_debts): ?>
                    <a href="debts_details.php?type=receivables" class="btn btn-secondary" style="display: inline-flex; align-items: center; gap: 8px;">
                        <i class="fas fa-hand-holding-usd" style="color: #10b981;"></i>
                        <span>عرض مستحقات المصنع (لنا)</span>
                    </a>
                <?php else: ?>
                    <a href="debts_details.php?type=debts" class="btn btn-secondary" style="display: inline-flex; align-items: center; gap: 8px;">
                        <i class="fas fa-file-invoice-dollar" style="color: #ef4444;"></i>
                        <span>عرض ديون المصنع (علينا)</span>
                    </a>
                <?php endif; ?>

                <!-- زر طباعة الكشف الشامل -->
                <a href="debts_and_receivables_print.php?type=<?php echo urlencode($type); ?>" target="_blank" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 8px;">
                    <i class="fas fa-print"></i>
                    <span>طباعة الكشف الشامل</span>
                </a>
            </div>
        </div>

        <!-- بطاقات الملخص المالي التنفيذي -->
        <div class="debts-kpi-grid">
            
            <!-- كارت الإجمالي العام -->
            <div class="debts-kpi-card" style="border-right: 4px solid <?php echo $is_debts ? '#ef4444' : '#10b981'; ?>;">
                <div class="debts-kpi-header">
                    <span class="debts-kpi-title"><?php echo $is_debts ? 'الإجمالي الكلي للديون المستحقة' : 'الإجمالي الكلي للمستحقات القائمة'; ?></span>
                    <div class="debts-kpi-icon" style="background: <?php echo $is_debts ? 'rgba(239, 68, 68, 0.12)' : 'rgba(16, 185, 129, 0.12)'; ?>; color: <?php echo $is_debts ? '#ef4444' : '#10b981'; ?>;">
                        <i class="fas fa-coins"></i>
                    </div>
                </div>
                <div class="debts-kpi-val" style="color: <?php echo $is_debts ? '#ef4444' : '#10b981'; ?>;">
                    <?php echo number_format($grand_total_amount, 2); ?> <small>ج.م</small>
                </div>
                <div class="debts-kpi-meta">
                    <i class="fas fa-users-cog"></i>
                    <span>موزعة على <strong><?php echo $grand_total_entities; ?> جهة</strong> (مصانع وموردين)</span>
                </div>
            </div>

            <!-- كارت ورش ومصانع التشغيل -->
            <div class="debts-kpi-card" style="border-right: 4px solid #0284c7;">
                <div class="debts-kpi-header">
                    <span class="debts-kpi-title"><?php echo $is_debts ? 'ديون ورش ومصانع التشغيل' : 'مستحقات المصنع طرف الورش'; ?></span>
                    <div class="debts-kpi-icon" style="background: rgba(2, 132, 199, 0.12); color: #0284c7;">
                        <i class="fas fa-industry"></i>
                    </div>
                </div>
                <div class="debts-kpi-val" style="color: #0284c7;">
                    <?php echo number_format($total_factories_amount, 2); ?> <small>ج.م</small>
                </div>
                <div class="debts-kpi-meta">
                    <i class="fas fa-industry"></i>
                    <span>تشمل <strong><?php echo count($matched_factories); ?> ورشة ومصنع</strong> لها حركات مستحقة</span>
                </div>
            </div>

            <!-- كارت موردي الخامات والأقمشة -->
            <div class="debts-kpi-card" style="border-right: 4px solid #8b5cf6;">
                <div class="debts-kpi-header">
                    <span class="debts-kpi-title"><?php echo $is_debts ? 'ديون موردي الخامات والأقمشة' : 'مستحقات المصنع طرف الموردين'; ?></span>
                    <div class="debts-kpi-icon" style="background: rgba(139, 92, 246, 0.12); color: #8b5cf6;">
                        <i class="fas fa-truck-loading"></i>
                    </div>
                </div>
                <div class="debts-kpi-val" style="color: #8b5cf6;">
                    <?php echo number_format($total_suppliers_amount, 2); ?> <small>ج.م</small>
                </div>
                <div class="debts-kpi-meta">
                    <i class="fas fa-truck"></i>
                    <span>تشمل <strong><?php echo count($matched_suppliers); ?> مورد خامات</strong> له رصيد قائم</span>
                </div>
            </div>

        </div>

        <!-- شريط التحكم والتبويب والبحث المباشر -->
        <div class="debts-controls-bar">
            
            <!-- أزرار التبويب المقسمة (Segmented Tabs) -->
            <div class="debts-segmented-tabs">
                <button type="button" class="debts-tab-btn active" id="tabBtnFactories" onclick="switchSection('factories')">
                    <i class="fas fa-industry"></i>
                    <span>ورش ومصانع التشغيل</span>
                    <span class="debts-tab-pill"><?php echo count($matched_factories); ?></span>
                </button>
                <button type="button" class="debts-tab-btn" id="tabBtnSuppliers" onclick="switchSection('suppliers')">
                    <i class="fas fa-truck"></i>
                    <span>موردو الخامات والأقمشة</span>
                    <span class="debts-tab-pill"><?php echo count($matched_suppliers); ?></span>
                </button>
            </div>

            <!-- البحث والإجراءات السريعة -->
            <div class="debts-filter-actions">
                <div class="debts-search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" class="debts-search-input" id="debtsSearchInput" placeholder="ابحث باسم الورشة أو المورد..." autocomplete="off">
                </div>

                <button type="button" class="btn btn-secondary btn-sm" onclick="toggleAllCards(true)" title="فتح تفاصيل كل الكروت">
                    <i class="fas fa-expand-alt"></i> <span>توسيع الكل</span>
                </button>

                <button type="button" class="btn btn-secondary btn-sm" onclick="toggleAllCards(false)" title="طي تفاصيل كل الكروت">
                    <i class="fas fa-compress-alt"></i> <span>طي الكل</span>
                </button>

                <a id="sectionPrintBtn" href="debts_details_print.php?type=<?php echo urlencode($type); ?>&entity=factories" target="_blank" class="btn btn-secondary btn-sm">
                    <i class="fas fa-print"></i> <span>طباعة كشف القسم</span>
                </a>
            </div>

        </div>

        <!-- ====================================================================
             قسم ورش ومصانع التشغيل
             ==================================================================== -->
        <div id="sectionFactories" class="entities-section">
            <?php if (empty($matched_factories)): ?>
                <div class="empty-entities-card">
                    <div class="empty-entities-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <h3 class="empty-entities-title"><?php echo $is_debts ? 'لا توجد ديون مستحقة للمصانع' : 'لا توجد مستحقات قائمة طرف المصانع'; ?></h3>
                    <p class="empty-entities-desc">
                        جميع حسابات وسُلف ورش التشغيل والمصانع الشريكة متوازنة ومسددة بالكامل ولا توجد أي مبالغ معلقة في هذا الكشف.
                    </p>
                </div>
            <?php else: ?>
                <div class="entities-grid" id="factoriesGrid">
                    <?php foreach ($matched_factories as $factory_id => $data): ?>
                        <div class="entity-ledger-card" data-entity-name="<?php echo htmlspecialchars(mb_strtolower($data['name'])); ?>" id="factory-card-<?php echo $factory_id; ?>">
                            <div class="entity-header" onclick="toggleCard('factory-card-<?php echo $factory_id; ?>')">
                                <div class="entity-main-info">
                                    <div class="entity-avatar">
                                        <i class="fas fa-industry"></i>
                                    </div>
                                    <div class="entity-name-wrap">
                                        <h3 class="entity-name"><?php echo htmlspecialchars($data['name']); ?></h3>
                                        <span class="entity-moves-count">
                                            <i class="fas fa-list-ol"></i> <?php echo count($data['advances']); ?> حركة مسجلة 
                                            | إجمالي الدفعات: <?php echo number_format($data['deposits_total'], 2); ?> ج.م
                                            | إجمالي المسحوبات: <?php echo number_format($data['withdrawals_total'], 2); ?> ج.م
                                        </span>
                                    </div>
                                </div>

                                <div class="entity-balances-cluster">
                                    <div class="balance-metric-box">
                                        <span class="balance-metric-label"><?php echo $is_debts ? 'مستحق له طرفنا (دين علينا)' : 'مستحق لنا  (سُلفة قائمة)'; ?></span>
                                        <span class="balance-amount-pill <?php echo $is_debts ? 'pill-debt' : 'pill-receivable'; ?>">
                                            <i class="fas <?php echo $is_debts ? 'fa-arrow-circle-up' : 'fa-arrow-circle-down'; ?>"></i>
                                            <?php echo number_format(abs($data['balance']), 2); ?> ج.م
                                        </span>
                                    </div>
                                    <div class="entity-toggle-btn">
                                        <i class="fas fa-chevron-down"></i>
                                    </div>
                                </div>
                            </div>

                            <div class="entity-details-body">
                                <div class="entity-table-wrap">
                                    <table class="entity-table">
                                        <thead>
                                            <tr>
                                                <th style="width: 50px;">#</th>
                                                <th>المبلغ (ج.م)</th>
                                                <th>نوع القيد</th>
                                                <th>التاريخ والوقت</th>
                                                <th>البيان والملاحظات</th>
                                                <th style="width: 140px; text-align: center;">الإجراءات</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($data['advances'] as $idx => $adv): ?>
                                                <tr>
                                                    <td><strong><?php echo $idx + 1; ?></strong></td>
                                                    <td style="font-weight: 800; font-size: 0.95rem; font-variant-numeric: tabular-nums;">
                                                        <?php echo number_format($adv['amount'], 2); ?> ج.م
                                                    </td>
                                                    <td>
                                                        <?php if ($adv['type'] === 'deposit'): ?>
                                                            <span class="badge-type-deposit">
                                                                <i class="fas fa-arrow-up"></i> ⬆ دفع للعميل (إيداع)
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="badge-type-withdrawal">
                                                                <i class="fas fa-arrow-down"></i> ⬇ سحب من العميل (استلام)
                                                            </span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td style="white-space: nowrap; color: var(--text-muted); font-size: 0.82rem;">
                                                        <i class="far fa-clock"></i> <?php echo htmlspecialchars(format_datetime_display($adv['date'])); ?>
                                                    </td>
                                                    <td style="color: var(--text-secondary); max-width: 320px;">
                                                        <?php echo htmlspecialchars($adv['notes'] ?: '-'); ?>
                                                    </td>
                                                    <td style="text-align: center; white-space: nowrap;">
                                                        <button type="button" class="btn btn-secondary btn-sm" onclick="event.stopPropagation(); openEditModal('factory', '<?php echo $adv['id']; ?>', '<?php echo $factory_id; ?>', '<?php echo htmlspecialchars(addslashes($data['name'])); ?>', '<?php echo $adv['amount']; ?>', '<?php echo $adv['type']; ?>', '<?php echo date('Y-m-d\TH:i', strtotime($adv['date'])); ?>', '<?php echo htmlspecialchars(addslashes($adv['notes'])); ?>')">
                                                            <i class="fas fa-edit"></i> تعديل
                                                        </button>
                                                        <form method="POST" style="display: inline-block; margin: 0;" onsubmit="return confirm('هل أنت متأكد من حذف هذه الحركة؟');" onclick="event.stopPropagation();">
                                                            <input type="hidden" name="advance_id" value="<?php echo htmlspecialchars($adv['id']); ?>">
                                                            <button type="submit" name="delete_factory_advance_id" class="btn btn-danger btn-sm">
                                                                <i class="fas fa-trash-alt"></i>
                                                            </button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- ====================================================================
             قسم موردو الخامات والأقمشة
             ==================================================================== -->
        <div id="sectionSuppliers" class="entities-section" style="display: none;">
            <?php if (empty($matched_suppliers)): ?>
                <div class="empty-entities-card">
                    <div class="empty-entities-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <h3 class="empty-entities-title"><?php echo $is_debts ? 'لا توجد ديون مستحقة للموردين' : 'لا توجد مستحقات قائمة طرف الموردين'; ?></h3>
                    <p class="empty-entities-desc">
                        جميع حسابات موردي الأقمشة والخامات متوازنة ومسددة بالكامل ولا توجد أي التزامات معلقة في هذا الكشف.
                    </p>
                </div>
            <?php else: ?>
                <div class="entities-grid" id="suppliersGrid">
                    <?php foreach ($matched_suppliers as $supplier_id => $data): ?>
                        <div class="entity-ledger-card" data-entity-name="<?php echo htmlspecialchars(mb_strtolower($data['name'])); ?>" id="supplier-card-<?php echo $supplier_id; ?>">
                            <div class="entity-header" onclick="toggleCard('supplier-card-<?php echo $supplier_id; ?>')">
                                <div class="entity-main-info">
                                    <div class="entity-avatar" style="background: rgba(139, 92, 246, 0.1); color: #8b5cf6;">
                                        <i class="fas fa-truck-loading"></i>
                                    </div>
                                    <div class="entity-name-wrap">
                                        <h3 class="entity-name"><?php echo htmlspecialchars($data['name']); ?></h3>
                                        <span class="entity-moves-count">
                                            <i class="fas fa-list-ol"></i> <?php echo count($data['advances']); ?> حركة مسجلة 
                                            | إجمالي الدفعات: <?php echo number_format($data['deposits_total'], 2); ?> ج.م
                                            | إجمالي المسحوبات: <?php echo number_format($data['withdrawals_total'], 2); ?> ج.م
                                        </span>
                                    </div>
                                </div>

                                <div class="entity-balances-cluster">
                                    <div class="balance-metric-box">
                                        <span class="balance-metric-label"><?php echo $is_debts ? 'مستحق له طرفنا (دين للمورد)' : 'مستحق لنا  ( وسُلف خامات)'; ?></span>
                                        <span class="balance-amount-pill <?php echo $is_debts ? 'pill-debt' : 'pill-receivable'; ?>">
                                            <i class="fas <?php echo $is_debts ? 'fa-arrow-circle-up' : 'fa-arrow-circle-down'; ?>"></i>
                                            <?php echo number_format(abs($data['balance']), 2); ?> ج.م
                                        </span>
                                    </div>
                                    <div class="entity-toggle-btn">
                                        <i class="fas fa-chevron-down"></i>
                                    </div>
                                </div>
                            </div>

                            <div class="entity-details-body">
                                <div class="entity-table-wrap">
                                    <table class="entity-table">
                                        <thead>
                                            <tr>
                                                <th style="width: 50px;">#</th>
                                                <th>المبلغ (ج.م)</th>
                                                <th>نوع القيد</th>
                                                <th>التاريخ والوقت</th>
                                                <th>البيان والملاحظات</th>
                                                <th style="width: 140px; text-align: center;">الإجراءات</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($data['advances'] as $idx => $adv): ?>
                                                <tr>
                                                    <td><strong><?php echo $idx + 1; ?></strong></td>
                                                    <td style="font-weight: 800; font-size: 0.95rem; font-variant-numeric: tabular-nums;">
                                                        <?php echo number_format($adv['amount'], 2); ?> ج.م
                                                    </td>
                                                    <td>
                                                        <?php if ($adv['type'] === 'deposit'): ?>
                                                            <span class="badge-type-deposit">
                                                                <i class="fas fa-arrow-up"></i> ⬆ دفع للعميل (إيداع)
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="badge-type-withdrawal">
                                                                <i class="fas fa-arrow-down"></i> ⬇ سحب من العميل (استلام)
                                                            </span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td style="white-space: nowrap; color: var(--text-muted); font-size: 0.82rem;">
                                                        <i class="far fa-clock"></i> <?php echo htmlspecialchars(format_datetime_display($adv['date'])); ?>
                                                    </td>
                                                    <td style="color: var(--text-secondary); max-width: 320px;">
                                                        <?php echo htmlspecialchars($adv['notes'] ?: '-'); ?>
                                                    </td>
                                                    <td style="text-align: center; white-space: nowrap;">
                                                        <button type="button" class="btn btn-secondary btn-sm" onclick="event.stopPropagation(); openEditModal('supplier', '<?php echo $adv['id']; ?>', '<?php echo $supplier_id; ?>', '<?php echo htmlspecialchars(addslashes($data['name'])); ?>', '<?php echo $adv['amount']; ?>', '<?php echo $adv['type']; ?>', '<?php echo date('Y-m-d\TH:i', strtotime($adv['date'])); ?>', '<?php echo htmlspecialchars(addslashes($adv['notes'])); ?>')">
                                                            <i class="fas fa-edit"></i> تعديل
                                                        </button>
                                                        <form method="POST" style="display: inline-block; margin: 0;" onsubmit="return confirm('هل أنت متأكد من حذف هذه الحركة؟');" onclick="event.stopPropagation();">
                                                            <input type="hidden" name="advance_id" value="<?php echo htmlspecialchars($adv['id']); ?>">
                                                            <input type="hidden" name="supplier_id" value="<?php echo htmlspecialchars($supplier_id); ?>">
                                                            <button type="submit" name="delete_supplier_advance_id" class="btn btn-danger btn-sm">
                                                                <i class="fas fa-trash-alt"></i>
                                                            </button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    </div>
</main>

<!-- ====================================================================
     مودال التعديل الشامل للحركات (Modal)
     ==================================================================== -->
<div class="debts-modal-backdrop" id="editModalBackdrop">
    <div class="debts-modal-dialog">
        <div class="debts-modal-header">
            <h3 class="debts-modal-title">
                <i class="fas fa-edit" style="color: var(--primary);"></i>
                <span id="modalTitleText">تعديل قيد الحركة</span>
            </h3>
            <button type="button" class="debts-modal-close" onclick="closeEditModal()" aria-label="إغلاق">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <form method="POST" id="editAdvanceForm">
            <input type="hidden" name="advance_id" id="modalAdvanceId">
            <input type="hidden" name="supplier_id" id="modalSupplierId">
            <input type="hidden" name="" id="modalSubmitName" value="1">

            <div class="debts-modal-body">
                <div class="modal-form-group">
                    <label><i class="fas fa-user-tag"></i> الجهة المستهدفة:</label>
                    <input type="text" id="modalEntityName" readonly style="background: var(--bg-subtle, rgba(0,0,0,0.03)); font-weight: 700;">
                </div>

                <div class="modal-form-group">
                    <label><i class="fas fa-pound-sign"></i> المبلغ (ج.م):</label>
                    <input type="number" name="amount" id="modalAmount" step="0.01" min="0.01" required placeholder="أدخل المبلغ...">
                </div>

                <div class="modal-form-group">
                    <label><i class="fas fa-exchange-alt"></i> نوع القيد:</label>
                    <select name="type" id="modalType">
                        <option value="deposit">⬆ دفع للعميل (إيداع / سداد)</option>
                        <option value="withdrawal">⬇ سحب من العميل (استلام / خصم)</option>
                    </select>
                </div>

                <div class="modal-form-group">
                    <label><i class="far fa-calendar-alt"></i> التاريخ والوقت:</label>
                    <input type="datetime-local" name="date" id="modalDate" required>
                </div>

                <div class="modal-form-group">
                    <label><i class="far fa-comment-dots"></i> الملاحظات والبيان:</label>
                    <textarea name="notes" id="modalNotes" rows="3" placeholder="تفاصيل وبيان الحركة..."></textarea>
                </div>
            </div>

            <div class="debts-modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeEditModal()">
                    <i class="fas fa-times"></i> إلغاء
                </button>
                <button type="submit" class="btn btn-primary" id="modalSubmitBtn">
                    <i class="fas fa-save"></i> حفظ التعديلات
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// حالة القسم النشط
let currentSection = 'factories';

function switchSection(section) {
    currentSection = section;
    const isFact = (section === 'factories');
    
    // إخفاء وإظهار الأقسام
    document.getElementById('sectionFactories').style.display = isFact ? 'block' : 'none';
    document.getElementById('sectionSuppliers').style.display = isFact ? 'none' : 'block';
    
    // تحديث أزرار التبويب
    document.getElementById('tabBtnFactories').classList.toggle('active', isFact);
    document.getElementById('tabBtnSuppliers').classList.toggle('active', !isFact);

    // تحديث رابط الطباعة الحالي
    const printBtn = document.getElementById('sectionPrintBtn');
    if (printBtn) {
        const typeParam = encodeURIComponent('<?php echo $type; ?>');
        printBtn.href = 'debts_details_print.php?type=' + typeParam + '&entity=' + (isFact ? 'factories' : 'suppliers');
    }

    // إعادة تطبيق الفلتر على القسم النشط
    const searchVal = document.getElementById('debtsSearchInput')?.value || '';
    filterCurrentSection(searchVal);
}

// توسيع أو طي كارت محدد
function toggleCard(cardId) {
    const card = document.getElementById(cardId);
    if (card) {
        card.classList.toggle('expanded');
    }
}

// توسيع أو طي كل الكروت في القسم النشط
function toggleAllCards(expand) {
    const activeGridId = (currentSection === 'factories') ? 'factoriesGrid' : 'suppliersGrid';
    const grid = document.getElementById(activeGridId);
    if (!grid) return;

    const cards = grid.querySelectorAll('.entity-ledger-card');
    cards.forEach(card => {
        if (expand) {
            card.classList.add('expanded');
        } else {
            card.classList.remove('expanded');
        }
    });
}

// تصفية الكروت حسب البحث
function filterCurrentSection(filterText) {
    const cleanQuery = (filterText || '').trim().toLowerCase();
    const activeGridId = (currentSection === 'factories') ? 'factoriesGrid' : 'suppliersGrid';
    const grid = document.getElementById(activeGridId);
    if (!grid) return;

    const cards = grid.querySelectorAll('.entity-ledger-card');
    cards.forEach(card => {
        const entityName = card.getAttribute('data-entity-name') || '';
        if (!cleanQuery || entityName.includes(cleanQuery)) {
            card.style.display = '';
        } else {
            card.style.display = 'none';
        }
    });
}

// تشغيل البحث الحي
document.getElementById('debtsSearchInput')?.addEventListener('input', function(e) {
    filterCurrentSection(e.target.value);
});

// فتح نافذة التعديل المنبثقة
function openEditModal(kind, advanceId, entityId, entityName, amount, type, date, notes) {
    const backdrop = document.getElementById('editModalBackdrop');
    const form = document.getElementById('editAdvanceForm');
    if (!backdrop || !form) return;

    document.getElementById('modalTitleText').textContent = 'تعديل سلفة - ' + entityName;
    document.getElementById('modalEntityName').value = entityName;
    document.getElementById('modalAdvanceId').value = advanceId;
    document.getElementById('modalAmount').value = amount;
    document.getElementById('modalType').value = type;
    document.getElementById('modalDate').value = date;
    document.getElementById('modalNotes').value = notes;

    const submitHidden = document.getElementById('modalSubmitName');
    const supplierInput = document.getElementById('modalSupplierId');

    if (kind === 'supplier') {
        submitHidden.name = 'update_supplier_advance';
        supplierInput.value = entityId;
    } else {
        submitHidden.name = 'update_factory_advance';
        supplierInput.value = '';
    }

    backdrop.classList.add('active');
    document.body.style.overflow = 'hidden';
}

// إغلاق نافذة التعديل
function closeEditModal() {
    const backdrop = document.getElementById('editModalBackdrop');
    if (backdrop) {
        backdrop.classList.remove('active');
        document.body.style.overflow = '';
    }
}

// إغلاق النافذة عند النقر خارجها أو بالضغط على Esc
document.getElementById('editModalBackdrop')?.addEventListener('click', function(e) {
    if (e.target === this) {
        closeEditModal();
    }
});

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeEditModal();
    }
});

// بدء التشغيل
document.addEventListener('DOMContentLoaded', function() {
    switchSection('factories');
});
</script>

<?php require_once __DIR__ . '/../footer.php'; ?>
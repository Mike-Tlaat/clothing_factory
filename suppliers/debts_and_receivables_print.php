<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';
$type = $_GET['type'] ?? 'debts';
if (!in_array($type, ['debts', 'receivables'])) {
    header('Location: debts_and_receivables.php');
    exit;
}
$factory_advances = $db->query("
    SELECT fa.*, f.name AS factory_name 
    FROM factory_cash_advances fa 
    JOIN factories f ON fa.factory_id = f.id
")->fetchAll(PDO::FETCH_ASSOC);
$factory_balances = [];
foreach ($factory_advances as $advance) {
    $factory_id = $advance['factory_id'];
    if (!isset($factory_balances[$factory_id])) {
        $factory_balances[$factory_id] = ['name' => $advance['factory_name'], 'balance' => 0, 'advances' => []];
    }
    $factory_balances[$factory_id]['advances'][] = $advance;
    if ($advance['type'] === 'deposit') {
        $factory_balances[$factory_id]['balance'] += $advance['amount'];
    } else {
        $factory_balances[$factory_id]['balance'] -= $advance['amount'];
    }
}
$supplier_advances = $db->query("
    SELECT sa.*, s.name AS supplier_name 
    FROM supplier_cash_advances sa 
    JOIN suppliers s ON sa.supplier_id = s.id
")->fetchAll(PDO::FETCH_ASSOC);
$supplier_balances = [];
foreach ($supplier_advances as $advance) {
    $supplier_id = $advance['supplier_id'];
    if (!isset($supplier_balances[$supplier_id])) {
        $supplier_balances[$supplier_id] = ['name' => $advance['supplier_name'], 'balance' => 0, 'advances' => []];
    }
    $supplier_balances[$supplier_id]['advances'][] = $advance;
    if ($advance['type'] === 'deposit') {
        $supplier_balances[$supplier_id]['balance'] += $advance['amount'];
    } else {
        $supplier_balances[$supplier_id]['balance'] -= $advance['amount'];
    }
}
$factory_name = getFactoryName();
$factory_logo = getFactoryLogo();
?>

<main class="settings-container" style="max-width: 1000px; margin: 0 auto; padding: 24px 16px;">
    <?php
    $reportTitle = $type === 'debts' ? 'كشف ديون المصنع (مستحقات للغير)' : 'كشف مستحقات المصنع (مستحقات على الغير)';
    $meta = [
        'نوع الكشف' => $type === 'debts' ? 'ديون' : 'مستحقات',
        'تاريخ الإصدار' => date('Y-m-d')
    ];
    echo renderPrintDocumentHeader(
        $reportTitle,
        $meta,
        'تقرير مالي تفصيلي لحسابات وأرصدة المصانع والموردين وسجل السُلف',
        ['logo_url' => getFactoryLogoUrl($ASSET_BASE ?? '')]
    );
    ?>

    <!-- المصانع -->
    <h3 class="print-section-title" style="margin-top: 20px; font-size: 1.15rem; border-bottom: 2px solid var(--border-color, #e2e8f0); padding-bottom: 6px;"><i class="fas fa-industry text-primary"></i> المصانع</h3>
    <table class="print-clean-table">
        <thead>
            <tr>
                <th style="width: 25%;"><i class="fas fa-user"></i> اسم المصنع</th>
                <th style="width: 20%;"><i class="fas fa-pound-sign"></i> الرصيد الصافي</th>
                <th><i class="fas fa-list"></i> تفاصيل السُلف والحركات</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($factory_balances as $factory_id => $data): ?>
            <?php if (($type === 'debts' && $data['balance'] < 0) || ($type === 'receivables' && $data['balance'] > 0)): ?>
            <tr>
                <td><strong><?php echo htmlspecialchars($data['name']); ?></strong></td>
                <td>
                    <span class="text-tabular" style="font-weight: 700; color: <?php echo $data['balance'] >= 0 ? 'var(--success)' : 'var(--danger)'; ?>;">
                        <?php echo number_format(abs($data['balance']), 2); ?> ج.م
                    </span>
                </td>
                <td>
                    <table class="nested-table" style="width: 100%; border: 1px solid var(--border-color, #cbd5e1); border-collapse: collapse; margin: 4px 0;">
                        <thead>
                            <tr style="background: var(--bg-surface-soft, #f1f5f9); color: var(--text-primary);">
                                <th style="padding: 4px 8px; font-size: 8pt;"><i class="fas fa-hashtag"></i> الرقم</th>
                                <th style="padding: 4px 8px; font-size: 8pt;"><i class="fas fa-pound-sign"></i> المبلغ</th>
                                <th style="padding: 4px 8px; font-size: 8pt;"><i class="fas fa-exchange-alt"></i> النوع</th>
                                <th style="padding: 4px 8px; font-size: 8pt;"><i class="fas fa-calendar-alt"></i> التاريخ</th>
                                <th style="padding: 4px 8px; font-size: 8pt;"><i class="fas fa-comment-alt"></i> ملاحظات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data['advances'] as $advance): ?>
                            <tr>
                                <td style="padding: 4px 8px; font-size: 8pt;"><?php echo htmlspecialchars($advance['id']); ?></td>
                                <td class="text-tabular" style="padding: 4px 8px; font-size: 8pt; font-weight: 600;"><?php echo number_format($advance['amount'], 2); ?></td>
                                <td style="padding: 4px 8px; font-size: 8pt;"><?php echo $advance['type'] === 'deposit' ? 'دفع للعميل' : 'سحب من العميل'; ?></td>
                                <td style="padding: 4px 8px; font-size: 8pt;"><?php echo htmlspecialchars(format_datetime_display($advance['date'])); ?></td>
                                <td style="padding: 4px 8px; font-size: 8pt;"><?php echo htmlspecialchars($advance['notes'] ?? '-'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </td>
            </tr>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php if (empty(array_filter($factory_balances, function($data) use ($type) { return ($type === 'debts' && $data['balance'] < 0) || ($type === 'receivables' && $data['balance'] > 0); } ))): ?>
            <tr><td colspan="3" style="text-align: center; color: var(--text-muted, #64748b); padding: 16px;">لا توجد بيانات</td></tr>
        <?php endif; ?>
        </tbody>
    </table>

    <!-- الموردين -->
    <h3 class="print-section-title" style="margin-top: 24px; font-size: 1.15rem; border-bottom: 2px solid var(--border-color, #e2e8f0); padding-bottom: 6px;"><i class="fas fa-truck text-primary"></i> الموردين</h3>
    <table class="print-clean-table">
        <thead>
            <tr>
                <th style="width: 25%;"><i class="fas fa-user"></i> اسم المورد</th>
                <th style="width: 20%;"><i class="fas fa-pound-sign"></i> الرصيد الصافي</th>
                <th><i class="fas fa-list"></i> تفاصيل السُلف والحركات</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($supplier_balances as $supplier_id => $data): ?>
            <?php if (($type === 'debts' && $data['balance'] < 0) || ($type === 'receivables' && $data['balance'] > 0)): ?>
            <tr>
                <td><strong><?php echo htmlspecialchars($data['name']); ?></strong></td>
                <td>
                    <span class="text-tabular" style="font-weight: 700; color: <?php echo $data['balance'] >= 0 ? 'var(--success)' : 'var(--danger)'; ?>;">
                        <?php echo number_format(abs($data['balance']), 2); ?> ج.م
                    </span>
                </td>
                <td>
                    <table class="nested-table" style="width: 100%; border: 1px solid var(--border-color, #cbd5e1); border-collapse: collapse; margin: 4px 0;">
                        <thead>
                            <tr style="background: var(--bg-surface-soft, #f1f5f9); color: var(--text-primary);">
                                <th style="padding: 4px 8px; font-size: 8pt;"><i class="fas fa-hashtag"></i> الرقم</th>
                                <th style="padding: 4px 8px; font-size: 8pt;"><i class="fas fa-pound-sign"></i> المبلغ</th>
                                <th style="padding: 4px 8px; font-size: 8pt;"><i class="fas fa-exchange-alt"></i> النوع</th>
                                <th style="padding: 4px 8px; font-size: 8pt;"><i class="fas fa-calendar-alt"></i> التاريخ</th>
                                <th style="padding: 4px 8px; font-size: 8pt;"><i class="fas fa-comment-alt"></i> ملاحظات</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data['advances'] as $advance): ?>
                            <tr>
                                <td style="padding: 4px 8px; font-size: 8pt;"><?php echo htmlspecialchars($advance['advance_number']); ?></td>
                                <td class="text-tabular" style="padding: 4px 8px; font-size: 8pt; font-weight: 600;"><?php echo number_format($advance['amount'], 2); ?></td>
                                <td style="padding: 4px 8px; font-size: 8pt;"><?php echo $advance['type'] === 'deposit' ? 'دفع للمورد' : 'سحب من المورد'; ?></td>
                                <td style="padding: 4px 8px; font-size: 8pt;"><?php echo htmlspecialchars(format_datetime_display($advance['date'])); ?></td>
                                <td style="padding: 4px 8px; font-size: 8pt;"><?php echo htmlspecialchars($advance['notes'] ?? '-'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </td>
            </tr>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php if (empty(array_filter($supplier_balances, function($data) use ($type) { return ($type === 'debts' && $data['balance'] < 0) || ($type === 'receivables' && $data['balance'] > 0); } ))): ?>
            <tr><td colspan="3" style="text-align: center; color: var(--text-muted, #64748b); padding: 16px;">لا توجد بيانات مطابقة</td></tr>
        <?php endif; ?>
        </tbody>
    </table>

    <div class="print-signatures-block" style="margin-top: 36px;">
        <div class="print-sig-col">
            <div class="sig-title">إعداد المحاسب</div>
            <div class="sig-line"></div>
        </div>
        <div class="print-sig-col">
            <div class="sig-title">المراجع المالي</div>
            <div class="sig-line"></div>
        </div>
        <div class="print-sig-col">
            <div class="sig-title">اعتماد الإدارة</div>
            <div class="sig-line"></div>
        </div>
    </div>

    <div class="buttons no-print" style="margin-top: 24px; text-align: center;">
        <button onclick="window.print()" class="btn btn-primary" style="padding: 10px 24px; font-weight: 600;"><i class="fas fa-print"></i> طباعة الكشف</button>
    </div>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
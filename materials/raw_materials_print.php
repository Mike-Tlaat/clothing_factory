<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$error = null;
try {
    $materials = $db->query("SELECT * FROM raw_materials ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
    $total_quantity = (float)($db->query("SELECT SUM(quantity) FROM raw_materials")->fetchColumn() ?: 0);
    $factory_name = getFactoryName();
    $factory_logo = getFactoryLogo();
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في raw_materials_print.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}
?>

<main class="settings-container raw-materials-print-page">
    <div class="no-print mb-4" style="display: flex; justify-content: space-between; align-items: center; background: var(--bg-surface); padding: 14px 20px; border-radius: var(--radius-md); border: 1px solid var(--border-color); box-shadow: var(--shadow-xs);">
        <div>
            <h2 style="font-size: 1.1rem; margin: 0; color: var(--text-primary);"><i class="fas fa-print text-primary"></i> معاينة طباعة كشف جرد المواد الخام</h2>
            <p class="text-muted" style="margin: 2px 0 0; font-size: 0.85rem;">يمكنك طباعة التقرير فوراً أو حفظه كـ PDF</p>
        </div>
        <div style="display: flex; gap: 8px;">
            <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-print"></i> طباعة الآن</button>
            <a href="raw_materials_index.php" class="btn btn-secondary"><i class="fas fa-arrow-right"></i> رجوع للمخزون</a>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-triangle"></i>
            <div><?php echo htmlspecialchars($error); ?></div>
        </div>
    <?php else: ?>
        <div class="card p-4 print-sheet invoice-sheet" style="border: none; box-shadow: none; padding: 0;">
            <!-- ترويسة التقرير الرسمية للطباعة -->
            <?php
            $meta = [
                'عدد الأصناف' => count($materials) . ' مادة خام',
                'إجمالي الكميات' => number_format($total_quantity, 2),
                'تاريخ الجرد' => date('Y-m-d')
            ];
            echo renderPrintDocumentHeader(
                'تقرير جرد أرصدة المواد الخام ومستلزمات الإنتاج',
                $meta,
                'كشف رسمي بأرصدة المستودع الفعلية لمستلزمات التشغيل والخامات',
                ['logo_url' => getFactoryLogoUrl($ASSET_BASE ?? '')]
            );
            ?>

            <div class="print-kpi-grid" style="margin-bottom: 20px;">
                <div class="print-kpi-cell">
                    <span class="label">إجمالي عدد الأصناف المسجلة</span>
                    <span class="val text-brand"><?php echo count($materials); ?> صنف</span>
                </div>
                <div class="print-kpi-cell highlight">
                    <span class="label">إجمالي كميات المواد الخام بالمستودع</span>
                    <span class="val"><?php echo number_format($total_quantity, 2); ?></span>
                </div>
            </div>

            <!-- جدول الكشف -->
            <table class="print-clean-table">
                <thead>
                    <tr>
                        <th style="width: 50px;" class="text-center">#</th>
                        <th>اسم المادة الخام</th>
                        <th class="text-end" style="min-width: 130px;">الكمية المتوفرة</th>
                        <th class="text-center" style="width: 100px;">الوحدة</th>
                        <th>اسم المورد</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($materials)): ?>
                        <?php foreach ($materials as $index => $material): ?>
                            <tr>
                                <td class="text-center font-mono" style="color: #64748b;"><?php echo $index + 1; ?></td>
                                <td><strong><?php echo htmlspecialchars($material['name']); ?></strong></td>
                                <td class="text-end text-tabular" style="font-weight: 700; color: #0f172a; font-size: 1rem;">
                                    <?php echo number_format($material['quantity'], 2); ?>
                                </td>
                                <td class="text-center"><?php echo htmlspecialchars($material['unit']); ?></td>
                                <td><?php echo htmlspecialchars($material['supplier_name'] ?: '-'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center py-4 text-muted">لا توجد مواد خام مسجلة بالمستودع</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr style="background: var(--bg-surface-soft, #f8fafc); color: var(--text-primary); font-weight: 700;">
                        <td colspan="2" class="text-start" style="padding: 12px 16px; font-size: 1rem;">إجمالي كميات المواد الخام:</td>
                        <td class="text-end text-tabular" style="font-size: 1.15rem; color: var(--success); padding: 12px 16px; font-weight: 800;">
                            <?php echo number_format($total_quantity, 2); ?>
                        </td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>

            <div class="print-signatures-block" style="margin-top: 36px;">
                <div class="print-sig-col">
                    <div class="sig-title">أمين المستودع</div>
                    <div class="sig-line"></div>
                </div>
                <div class="print-sig-col">
                    <div class="sig-title">مراقب الجرد الميداني</div>
                    <div class="sig-line"></div>
                </div>
                <div class="print-sig-col">
                    <div class="sig-title">اعتماد الإدارة</div>
                    <div class="sig-line"></div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
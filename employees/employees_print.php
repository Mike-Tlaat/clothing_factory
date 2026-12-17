<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
    $employees = $db->query("SELECT * FROM employees ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
    $total_employees = $db->query("SELECT COUNT(*) FROM employees")->fetchColumn();
    $factory_name = getFactoryName();
    $logo_url = getFactoryLogoUrl('../');
} catch (PDOException $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب بيانات العمال: " . $e->getMessage() . "\n", FILE_APPEND);
    die("خطأ في جلب بيانات العمال.");
}
?>

<main class="settings-container print-landscape">
    <?php
    echo renderPrintDocumentHeader(
        'كشف العاملين بالمنظومة',
        [
            ['label' => 'المصنع', 'value' => $factory_name],
            ['label' => 'إجمالي العاملين', 'value' => ($total_employees ?? 0) . ' عامل'],
            ['label' => 'تاريخ الاستخراج', 'value' => date('Y-m-d H:i')]
        ],
        'سجل بيانات العمال والمسميات الوظيفية والأجور وساعات العمل',
        ['logo_url' => $logo_url]
    );
    ?>

    <div class="print-kpi-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); margin-bottom: 15px;">
        <div class="print-kpi-box">
            <span class="print-kpi-title">إجمالي العاملين</span>
            <span class="print-kpi-val"><?php echo number_format($total_employees ?? 0); ?></span>
        </div>
    </div>

    <div class="card table-card" style="padding: 0; overflow: hidden; margin-bottom: var(--space-4); border: none; box-shadow: none;">
        <div class="table-wrap">
            <table class="table-striped table-bordered print-clean-table">
                <thead>
                    <tr>
                        <th style="width: 40px; text-align: center;">#</th>
                        <th><i class="fas fa-user"></i> اسم العامل</th>
                        <th><i class="fas fa-briefcase"></i> المسمى الوظيفي</th>
                        <th><i class="fas fa-phone"></i> رقم الهاتف</th>
                        <th><i class="fas fa-clock"></i> ساعات العمل</th>
                        <th><i class="fas fa-pound-sign"></i> الراتب اليومي</th>
                        <th><i class="fas fa-pound-sign"></i> سعر الأوفر تايم</th>
                        <th><i class="fas fa-map-marker-alt"></i> العنوان</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($employees): ?>
                        <?php $row_num = 1; foreach ($employees as $employee): ?>
                        <tr>
                            <td style="text-align: center; font-weight: 600; color: #555;"><?php echo $row_num++; ?></td>
                            <td style="font-weight: 700; text-align: right;"><?php echo htmlspecialchars($employee['name']); ?></td>
                            <td><?php echo htmlspecialchars($employee['job_title'] ?? '-'); ?></td>
                            <td dir="ltr" style="font-family: var(--font-family-mono); font-size: 0.85rem; text-align: center;"><?php echo htmlspecialchars($employee['phone'] ?? '-'); ?></td>
                            <td style="text-align: center;"><?php echo number_format($employee['working_hours'] ?? 0, 1); ?> س</td>
                            <td style="font-weight: 700; text-align: center;"><?php echo number_format($employee['daily_salary'] ?? 0, 2); ?> ج.م</td>
                            <td style="text-align: center;"><?php echo $employee['overtime_hourly_rate'] ? number_format($employee['overtime_hourly_rate'], 2) . ' ج.م' : '-'; ?></td>
                            <td><?php echo htmlspecialchars($employee['address'] ?? '-'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="8" style="padding: var(--space-5); text-align: center; color: var(--text-muted);">لا يوجد عاملون مسجلون</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="print-signatures-block">
        <div class="print-signature-box">
            <div class="print-signature-line">إعداد / الموارد البشرية</div>
        </div>
        <div class="print-signature-box">
            <div class="print-signature-line">المراجع المالي</div>
        </div>
        <div class="print-signature-box">
            <div class="print-signature-line">اعتماد المدير العام</div>
        </div>
    </div>

    <div class="no-print" style="display: flex; gap: var(--space-3); justify-content: center; margin-top: var(--space-4);">
        <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-print"></i> <span>طباعة الكشف</span></button>
        <a href="employees_index.php" class="btn btn-secondary"><i class="fas fa-arrow-right"></i> <span>رجوع</span></a>
    </div>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
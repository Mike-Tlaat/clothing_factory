<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
    $factory_id = $_GET['factory_id'] ?? 0;
    $start_date = $_GET['start_date'] ?? '';
    $end_date = $_GET['end_date'] ?? '';
    if (!$factory_id || !$start_date || !$end_date) {
        throw new Exception("معرف المصنع أو التواريخ غير موجودة.");
    }

    $factory = $db->prepare("SELECT name FROM factories WHERE id = ?");
    $factory->execute([$factory_id]);
    $factory_data = $factory->fetch(PDO::FETCH_ASSOC);
    if (!$factory_data) {
        throw new Exception("المصنع غير موجود.");
    }

    $factory_name = getFactoryName();
    $factory_logo = getFactoryLogo();
    $stmt = $db->prepare("SELECT item_name, quantity, date, image, material_type, material_other, material_unit, material_quantity, material_date FROM factory_outputs WHERE factory_id = ? AND (date BETWEEN ? AND ? OR material_date BETWEEN ? AND ?) AND (item_name IS NOT NULL OR material_type IS NOT NULL) ORDER BY COALESCE(date, material_date)");
    $stmt->execute([$factory_id, $start_date, $end_date, $start_date, $end_date]);
    $outputs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt = $db->prepare("SELECT type, thread_color, thread_quantity, thread_price_per_kg, cash_amount, date FROM factory_advances WHERE factory_id = ? AND date BETWEEN ? AND ? ORDER BY date");
    $stmt->execute([$factory_id, $start_date, $end_date]);
    $advances = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $notes_stmt = $db->prepare("SELECT note, date, created_at FROM factory_notes WHERE factory_id = ? AND (date BETWEEN ? AND ? OR date IS NULL) ORDER BY created_at DESC");
    $notes_stmt->execute([$factory_id, $start_date, $end_date]);
    $notes = $notes_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في factory_outputs_print.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}
?>

<div class="settings-container print-landscape" style="max-width: 1200px; margin: 0 auto; padding: var(--spacing-xl) var(--spacing-md);">

    <?php if (isset($error)): ?>
        <div class="alert alert-danger" style="margin-bottom: var(--spacing-lg); padding: var(--spacing-md); border-radius: var(--border-radius-md); background: rgba(239, 68, 68, 0.1); border: 1px solid #ef4444; color: #ef4444; display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-exclamation-circle"></i>
            <span><?php echo htmlspecialchars($error); ?></span>
        </div>
    <?php else: ?>

        <!-- Action Bar (Screen Only) -->
        <div class="no-print" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: var(--spacing-lg); flex-wrap: wrap; gap: 12px;">
            <a href="factory_outputs.php?factory_id=<?php echo urlencode($factory_id); ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> رجوع لخروج المصنع
            </a>
            <button onclick="window.print()" class="btn btn-primary">
                <i class="fas fa-print"></i> طباعة التقرير (Landscape)
            </button>
        </div>

        <!-- Print Header -->
        <?php
        $meta = [
            'المصنع' => $factory_data['name'],
            'الفترة' => "من {$start_date} إلى {$end_date}",
            'تاريخ الإصدار' => date('Y-m-d')
        ];
        echo renderPrintDocumentHeader(
            'كشف حركة الخروج والسُلف - ' . $factory_data['name'],
            $meta,
            'بيان حركات تسليم الأصناف والخامات والسُلف المسجلة',
            ['logo_url' => getFactoryLogoUrl($ASSET_BASE ?? '')]
        );
        ?>

        <!-- Section 1: Outputs -->
        <div class="card" style="margin-bottom: var(--spacing-xl); background: var(--card-bg, #fff); border: 1px solid var(--border-color, #e2e8f0); border-radius: var(--border-radius-lg, 12px); box-shadow: var(--shadow-sm); overflow: hidden;">
            <div class="card-header" style="padding: var(--spacing-md) var(--spacing-lg); background: var(--bg-subtle, #f8fafc); border-bottom: 1px solid var(--border-color, #e2e8f0); display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-boxes" style="color: var(--primary-color);"></i>
                <h3 style="margin: 0; font-size: 1.1rem; font-weight: 600; color: var(--text-color);">بيان حركات الخروج والخامات</h3>
            </div>
            <div class="table-container" style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; text-align: right;">
                    <thead>
                        <tr style="background: var(--bg-subtle, #f8fafc); border-bottom: 2px solid var(--border-color, #e2e8f0);">
                            <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color);"><i class="fas fa-box"></i> اسم الصنف</th>
                            <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color);"><i class="fas fa-balance-scale"></i> العدد</th>
                            <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color);"><i class="fas fa-calendar-alt"></i> تاريخ الخروج</th>
                            <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color); text-align: center;"><i class="fas fa-image"></i> الصورة</th>
                            <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color);"><i class="fas fa-cubes"></i> الخامات</th>
                            <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color);"><i class="fas fa-ruler"></i> الوحدة</th>
                            <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color);"><i class="fas fa-weight-hanging"></i> كمية الخامات</th>
                            <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color);"><i class="fas fa-calendar-alt"></i> تاريخ الخامات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($outputs)): ?>
                            <?php foreach ($outputs as $output): ?>
                                <tr style="border-bottom: 1px solid var(--border-color, #e2e8f0);">
                                    <td style="padding: 10px 12px; font-weight: 600; color: var(--text-color);"><?php echo htmlspecialchars($output['item_name'] ?? '-'); ?></td>
                                    <td style="padding: 10px 12px; font-family: monospace; font-weight: 700; color: var(--primary-color);">
                                        <?php echo $output['quantity'] ? number_format($output['quantity'], 2) : '-'; ?>
                                    </td>
                                    <td style="padding: 10px 12px; font-family: monospace; color: var(--text-muted);"><?php echo htmlspecialchars($output['date'] ?? '-'); ?></td>
                                    <td style="padding: 10px 12px; text-align: center;">
                                        <?php if (!empty($output['image'])): ?>
                                            <img src="<?php echo $ASSET_BASE; ?>Uploads/<?php echo htmlspecialchars($output['image']); ?>" class="output-image" alt="صورة الصنف" style="max-height: 45px; max-width: 60px; object-fit: cover; border-radius: 4px; border: 1px solid var(--border-color);">
                                        <?php else: ?>
                                            <span style="color: var(--text-muted);">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding: 10px 12px; color: var(--text-color);">
                                        <?php echo $output['material_type'] === 'أخرى' ? htmlspecialchars($output['material_other'] ?? '-') : ($output['material_type'] ?? '-'); ?>
                                    </td>
                                    <td style="padding: 10px 12px; color: var(--text-muted);"><?php echo htmlspecialchars($output['material_unit'] ?? '-'); ?></td>
                                    <td style="padding: 10px 12px; font-family: monospace; font-weight: 600; color: var(--text-color);">
                                        <?php echo $output['material_quantity'] ? number_format($output['material_quantity'], 2) : '-'; ?>
                                    </td>
                                    <td style="padding: 10px 12px; font-family: monospace; color: var(--text-muted);"><?php echo htmlspecialchars($output['material_date'] ?? '-'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" style="padding: 24px; text-align: center; color: var(--text-muted);">
                                    لا توجد عمليات خروج مسجلة خلال هذه الفترة
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Section 2: Advances -->
        <div class="card" style="margin-bottom: var(--spacing-xl); background: var(--card-bg, #fff); border: 1px solid var(--border-color, #e2e8f0); border-radius: var(--border-radius-lg, 12px); box-shadow: var(--shadow-sm); overflow: hidden;">
            <div class="card-header" style="padding: var(--spacing-md) var(--spacing-lg); background: var(--bg-subtle, #f8fafc); border-bottom: 1px solid var(--border-color, #e2e8f0); display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-hand-holding-usd" style="color: var(--primary-color);"></i>
                <h3 style="margin: 0; font-size: 1.1rem; font-weight: 600; color: var(--text-color);">بيان السُلف</h3>
            </div>
            <div class="table-container" style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; text-align: right;">
                    <thead>
                        <tr style="background: var(--bg-subtle, #f8fafc); border-bottom: 2px solid var(--border-color, #e2e8f0);">
                            <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color); width: 140px;"><i class="fas fa-tag"></i> نوع السلفة</th>
                            <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color);"><i class="fas fa-info-circle"></i> التفاصيل</th>
                            <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color); width: 160px;"><i class="fas fa-calendar-alt"></i> التاريخ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($advances)): ?>
                            <?php foreach ($advances as $advance): ?>
                                <tr style="border-bottom: 1px solid var(--border-color, #e2e8f0);">
                                    <td style="padding: 10px 12px;">
                                        <?php if ($advance['type'] === 'thread'): ?>
                                            <span class="badge" style="padding: 4px 8px; border-radius: 4px; background: rgba(59, 130, 246, 0.12); color: #2563eb; font-weight: 600;">
                                                <i class="fas fa-circle-notch"></i> خيط
                                            </span>
                                        <?php else: ?>
                                            <span class="badge" style="padding: 4px 8px; border-radius: 4px; background: rgba(16, 185, 129, 0.12); color: #059669; font-weight: 600;">
                                                <i class="fas fa-money-bill-wave"></i> نقدي
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding: 10px 12px; font-weight: 600; color: var(--text-color);">
                                        <?php
                                        if ($advance['type'] === 'thread') {
                                            echo formatFactoryAdvanceDetails($advance);
                                        } else {
                                            echo "المبلغ: <span style='font-family: monospace; color: var(--primary-color);'>" . number_format($advance['cash_amount'], 2) . "</span> ج.م";
                                        }
                                        ?>
                                    </td>
                                    <td style="padding: 10px 12px; font-family: monospace; color: var(--text-muted);"><?php echo htmlspecialchars($advance['date']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="3" style="padding: 24px; text-align: center; color: var(--text-muted);">
                                    لا توجد سُلف مسجلة خلال هذه الفترة
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Section 3: Notes (If Any) -->
        <?php if (!empty($notes)): ?>
            <div class="card" style="margin-bottom: var(--spacing-xl); background: var(--card-bg, #fff); border: 1px solid var(--border-color, #e2e8f0); border-radius: var(--border-radius-lg, 12px); box-shadow: var(--shadow-sm); overflow: hidden;">
                <div class="card-header" style="padding: var(--spacing-md) var(--spacing-lg); background: var(--bg-subtle, #f8fafc); border-bottom: 1px solid var(--border-color, #e2e8f0); display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-sticky-note" style="color: var(--primary-color);"></i>
                    <h3 style="margin: 0; font-size: 1.1rem; font-weight: 600; color: var(--text-color);">الملاحظات المسجلة</h3>
                </div>
                <div class="table-container" style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; text-align: right;">
                        <thead>
                            <tr style="background: var(--bg-subtle, #f8fafc); border-bottom: 2px solid var(--border-color, #e2e8f0);">
                                <th style="padding: 10px 12px; width: 60px; font-weight: 600; color: var(--text-muted);"><i class="fas fa-list-ol"></i> #</th>
                                <th style="padding: 10px 12px; font-weight: 600; color: var(--text-color);"><i class="fas fa-comment-alt"></i> نص الملاحظة</th>
                                <th style="padding: 10px 12px; width: 160px; font-weight: 600; color: var(--text-color);"><i class="fas fa-calendar-alt"></i> التاريخ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($notes as $index => $note): ?>
                                <tr style="border-bottom: 1px solid var(--border-color, #e2e8f0);">
                                    <td style="padding: 10px 12px; color: var(--text-muted);"><?php echo $index + 1; ?></td>
                                    <td class="notes-td" style="padding: 10px 12px; color: var(--text-color); line-height: 1.6;"><?php echo htmlspecialchars($note['note']); ?></td>
                                    <td style="padding: 10px 12px; font-family: monospace; color: var(--text-muted);"><?php echo htmlspecialchars($note['date'] ?? '-'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <div class="print-signatures-block" style="margin-top: 32px;">
            <div class="print-sig-col">
                <div class="sig-title">مسؤول تسليم الخامات</div>
                <div class="sig-line"></div>
            </div>
            <div class="print-sig-col">
                <div class="sig-title">مندوب استلام المصنع</div>
                <div class="sig-line"></div>
            </div>
            <div class="print-sig-col">
                <div class="sig-title">اعتماد الإدارة</div>
                <div class="sig-line"></div>
            </div>
        </div>

    <?php endif; ?>

</div>

<?php require_once __DIR__ . '/../footer.php'; ?>
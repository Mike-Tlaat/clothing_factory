<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$start_date = $_GET['start_date'] ?? '';
$end_date = $_GET['end_date'] ?? '';
$factory_name = getFactoryName();
$factory_logo = getFactoryLogo();

$show_summary = false;
$factories_net_total = 0;
$expenses_summary = 0;
$total_net = 0;
$errors = [];
$title = "الملخص الشامل للإجماليات";

if ($start_date && $end_date) {
    $show_summary = true;
    $title = "الملخص الشامل للإجماليات من $start_date إلى $end_date";

    try {
        // Get factories net total (returns - advances - discounts)
        $factories_stmt = $db->prepare("SELECT id FROM factories");
        $factories_stmt->execute();
        $factories = $factories_stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($factories)) {
            $errors[] = "لا توجد مصانع في قاعدة البيانات.";
            file_put_contents(__DIR__ . '/../debug.log', "خطأ: لا توجد مصانع في قاعدة البيانات\n", FILE_APPEND);
        }

        $total_returns = 0;
        $total_advances = 0;
        $total_discounts = 0;
        $total_rewards = 0;
        foreach ($factories as $factory) {
            // Calculate total returns
            $returns_stmt = $db->prepare("SELECT SUM(quantity * price_per_unit) as total FROM factory_returns WHERE factory_id = ? AND date BETWEEN ? AND ?");
            $returns_stmt->execute([$factory['id'], $start_date, $end_date]);
            $returns_result = $returns_stmt->fetch(PDO::FETCH_ASSOC);
            $factory_returns = $returns_result['total'] ?? 0;
            $total_returns += $factory_returns;
            file_put_contents(__DIR__ . '/../debug.log', "المصنع {$factory['id']}: إجمالي الرجوع = $factory_returns\n", FILE_APPEND);

            // Calculate total rewards
            $rewards_stmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) as total FROM factory_rewards WHERE factory_id = ? AND date BETWEEN ? AND ?");
            $rewards_stmt->execute([$factory['id'], $start_date, $end_date]);
            $rewards_result = $rewards_stmt->fetch(PDO::FETCH_ASSOC);
            $factory_rewards = $rewards_result['total'] ?? 0;
            $total_rewards += $factory_rewards;

            // Calculate total advances
            $advances_stmt = $db->prepare("SELECT COALESCE(SUM(CASE WHEN type = 'thread' THEN thread_quantity * thread_price_per_kg ELSE 0 END), 0) + COALESCE(SUM(CASE WHEN type = 'cash' THEN cash_amount ELSE 0 END), 0) as total FROM factory_advances WHERE factory_id = ? AND date BETWEEN ? AND ?");
            $advances_stmt->execute([$factory['id'], $start_date, $end_date]);
            $advances_result = $advances_stmt->fetch(PDO::FETCH_ASSOC);
            $factory_advances = $advances_result['total'] ?? 0;
            $total_advances += $factory_advances;

            // Calculate total discounts (align with all_factories_returns_summary)
            $discounts_stmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) as total FROM factory_discounts WHERE factory_id = ? AND date BETWEEN ? AND ?");
            $discounts_stmt->execute([$factory['id'], $start_date, $end_date]);
            $discounts_result = $discounts_stmt->fetch(PDO::FETCH_ASSOC);
            $factory_discounts = $discounts_result['total'] ?? 0;
            $total_discounts += $factory_discounts;

            file_put_contents(__DIR__ . '/../debug.log', "المصنع {$factory['id']}: إجمالي السُلف = $factory_advances | الخصومات = $factory_discounts | المكافآت = $factory_rewards\n", FILE_APPEND);
        }
        $factories_net_total = ($total_returns + $total_rewards) - ($total_advances + $total_discounts);
        file_put_contents(__DIR__ . '/../debug.log', "صافي المصانع: $factories_net_total (رجوع: $total_returns + مكافآت: $total_rewards - سُلف: $total_advances - خصومات: $total_discounts)\n", FILE_APPEND);

        // Get expenses summary (aligned with summary_expenses.php)
        $expenses_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_expenses WHERE date BETWEEN ? AND ? AND description NOT LIKE 'مصاريف الكاش:%'");
        $expenses_stmt->execute([$start_date, $end_date]);
        $expenses_result = $expenses_stmt->fetch(PDO::FETCH_ASSOC);
        $expenses_summary = $expenses_result['total'] ?? 0;
        if ($expenses_summary == 0) {
            $errors[] = "لا توجد مصروفات يومية في الفترة المحددة.";
            file_put_contents(__DIR__ . '/../debug.log', "خطأ: لا توجد مصروفات يومية للفترة $start_date إلى $end_date\n", FILE_APPEND);
        } else {
            file_put_contents(__DIR__ . '/../debug.log', "إجمالي المصروفات اليومية: $expenses_summary\n", FILE_APPEND);
        }

        // Calculate total net as sum
        $total_net = $factories_net_total + $expenses_summary;
        file_put_contents(__DIR__ . '/../debug.log', "الإجمالي الكلي: $total_net (صافي المصانع: $factories_net_total + المصروفات: $expenses_summary)\n", FILE_APPEND);

    } catch (PDOException $e) {
        $errors[] = "خطأ في جلب البيانات: " . $e->getMessage();
        file_put_contents(__DIR__ . '/../debug.log', "خطأ في جلب الملخص الشامل: " . $e->getMessage() . "\n", FILE_APPEND);
    }
} else {
    $errors[] = "يرجى تحديد تاريخ البداية والنهاية.";
}

?>

<main class="settings-container" style="max-width: 900px; margin: 0 auto; padding: 24px 16px;">
    <?php if ($show_summary): ?>
        <?php
        $meta = [
            'الفترة' => "من {$start_date} إلى {$end_date}",
            'تاريخ الإصدار' => date('Y-m-d')
        ];
        echo renderPrintDocumentHeader(
            'الملخص الشامل للإجماليات والمصروفات',
            $meta,
            'بيان مالي مجمع يربط بين صافي حسابات المصانع وإجمالي المصروفات التشغيلية',
            ['logo_url' => getFactoryLogoUrl($ASSET_BASE ?? '')]
        );
        ?>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger mb-4" style="padding: 12px; border-radius: 8px;">
            <i class="fas fa-exclamation-circle"></i>
            <?php foreach ($errors as $error): ?>
                <p style="margin: 2px 0;"><?php echo htmlspecialchars($error); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($show_summary): ?>
        <div class="print-kpi-grid" style="margin-bottom: 20px;">
            <div class="print-kpi-cell">
                <span class="label">صافي حسابات المصانع</span>
                <span class="val text-brand"><?php echo number_format($factories_net_total, 2); ?> ج.م</span>
            </div>
            <div class="print-kpi-cell">
                <span class="label">إجمالي المصروفات اليومية</span>
                <span class="val text-danger"><?php echo number_format($expenses_summary, 2); ?> ج.م</span>
            </div>
            <div class="print-kpi-cell highlight">
                <span class="label">الإجمالي الكلي العام</span>
                <span class="val"><?php echo number_format($total_net, 2); ?> ج.م</span>
            </div>
        </div>

        <table class="print-clean-table">
            <thead>
                <tr>
                    <th style="width: 60%;"><i class="fas fa-info-circle"></i> البيان المالي</th>
                    <th style="width: 40%; text-align: left;"><i class="fas fa-coins"></i> المبلغ (جنيه مصري)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><i class="fas fa-warehouse text-primary"></i> صافي مستحقات المصانع (الرجوع والمكافآت - السُلف والخصومات)</td>
                    <td class="text-tabular" style="font-weight: 600;"><?php echo number_format($factories_net_total, 2); ?> ج.م</td>
                </tr>
                <tr>
                    <td><i class="fas fa-shopping-cart text-danger"></i> إجمالي المصروفات والمنصرفات اليومية التشغيلية</td>
                    <td class="text-tabular" style="font-weight: 600; color: var(--danger);"><?php echo number_format($expenses_summary, 2); ?> ج.م</td>
                </tr>
            </tbody>
            <tfoot>
                <tr style="background: var(--bg-surface-soft, #f8fafc); color: var(--text-primary); font-weight: 800; font-size: 1.05rem;">
                    <td><i class="fas fa-balance-scale"></i> الإجمالي الكلي المجمع</td>
                    <td class="text-tabular" style="color: var(--primary, #0284c7); font-size: 1.15rem;"><?php echo number_format($total_net, 2); ?> ج.م</td>
                </tr>
            </tfoot>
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
                <div class="sig-title">اعتماد المدير العام</div>
                <div class="sig-line"></div>
            </div>
        </div>
    <?php endif; ?>

    <div class="buttons no-print" style="margin-top: 24px; text-align: center;">
        <button onclick="window.print()" class="btn btn-primary" style="padding: 10px 24px; font-weight: 600;"><i class="fas fa-print"></i> طباعة الملخص</button>
    </div>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
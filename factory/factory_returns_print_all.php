<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $factory_ids = $_POST['factory_ids'] ?? [];
    $factory_name = getFactoryName();
    $factory_logo = getFactoryLogo();

    // جلب قائمة المصانع بدون شرط is_deleted
    $factories = $db->query("SELECT id, name FROM factories")->fetchAll(PDO::FETCH_ASSOC);
// معالجة التقارير للمصانع المختارة
    $reports = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($factory_ids) && $start_date && $end_date) {
        foreach ($factory_ids as $factory_id) {
            $stmt = $db->prepare("SELECT name FROM factories WHERE id = ?");
            $stmt->execute([$factory_id]);
            $factory_data = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$factory_data) {
                continue; // تخطي المصنع لو مش موجود
            }

            $stmt = $db->prepare("SELECT item_name, quantity, price_per_unit, date FROM factory_returns WHERE factory_id = ? AND date BETWEEN ? AND ? ORDER BY date");
            $stmt->execute([$factory_id, $start_date, $end_date]);
            $returns = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $total_stmt = $db->prepare("SELECT SUM(quantity * price_per_unit) as total FROM factory_returns WHERE factory_id = ? AND date BETWEEN ? AND ?");
            $total_stmt->execute([$factory_id, $start_date, $end_date]);
            $total_amount = $total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

            $advances_stmt = $db->prepare("SELECT type, thread_color, thread_quantity, thread_price_per_kg, cash_amount, date FROM factory_advances WHERE factory_id = ? AND date BETWEEN ? AND ? ORDER BY date");
            $advances_stmt->execute([$factory_id, $start_date, $end_date]);
            $advances = $advances_stmt->fetchAll(PDO::FETCH_ASSOC);

            $cash_advances_stmt = $db->prepare("SELECT COALESCE(SUM(cash_amount), 0) as total FROM factory_advances WHERE factory_id = ? AND type = 'cash' AND date BETWEEN ? AND ?");
            $cash_advances_stmt->execute([$factory_id, $start_date, $end_date]);
            $total_cash_advances = $cash_advances_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

            $thread_advances_stmt = $db->prepare("SELECT COALESCE(SUM(thread_quantity * thread_price_per_kg), 0) as total FROM factory_advances WHERE factory_id = ? AND type = 'thread' AND date BETWEEN ? AND ?");
            $thread_advances_stmt->execute([$factory_id, $start_date, $end_date]);
            $total_thread_advances = $thread_advances_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

            $discounts_stmt = $db->prepare("SELECT amount, notes, date FROM factory_discounts WHERE factory_id = ? AND date BETWEEN ? AND ? ORDER BY date");
            $discounts_stmt->execute([$factory_id, $start_date, $end_date]);
            $discounts = $discounts_stmt->fetchAll(PDO::FETCH_ASSOC);

            $total_discounts_stmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) as total FROM factory_discounts WHERE factory_id = ? AND date BETWEEN ? AND ?");
            $total_discounts_stmt->execute([$factory_id, $start_date, $end_date]);
            $total_discounts = $total_discounts_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

            $rewards_stmt = $db->prepare("SELECT amount, notes, date FROM factory_rewards WHERE factory_id = ? AND date BETWEEN ? AND ? ORDER BY date");
            $rewards_stmt->execute([$factory_id, $start_date, $end_date]);
            $rewards = $rewards_stmt->fetchAll(PDO::FETCH_ASSOC);

            $total_rewards_stmt = $db->prepare("SELECT COALESCE(SUM(amount), 0) as total FROM factory_rewards WHERE factory_id = ? AND date BETWEEN ? AND ?");
            $total_rewards_stmt->execute([$factory_id, $start_date, $end_date]);
            $total_rewards = $total_rewards_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

            $notes_stmt = $db->prepare("SELECT note, date, created_at FROM factory_notes WHERE factory_id = ? AND (date BETWEEN ? AND ? OR date IS NULL) ORDER BY created_at DESC");
            $notes_stmt->execute([$factory_id, $start_date, $end_date]);
            $notes = $notes_stmt->fetchAll(PDO::FETCH_ASSOC);

            $reports[$factory_id] = [
                'factory_name' => $factory_data['name'],
                'returns' => $returns,
                'advances' => $advances,
                'discounts' => $discounts,
                'rewards' => $rewards,
                'notes' => $notes,
                'total_amount' => $total_amount,
                'total_cash_advances' => $total_cash_advances,
                'total_thread_advances' => $total_thread_advances,
                'total_discounts' => $total_discounts,
                'total_rewards' => $total_rewards,
            ];
        }
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في factory_returns_print_all.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}
?>

<div class="settings-container" style="max-width: 1100px; margin: 0 auto; padding: var(--spacing-xl) var(--spacing-md);">
    <?php if (isset($error)): ?>
        <div class="alert alert-danger" style="margin-bottom: var(--spacing-lg); padding: var(--spacing-md); border-radius: var(--border-radius-md); background: rgba(239, 68, 68, 0.1); border: 1px solid #ef4444; color: #ef4444; display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-exclamation-triangle"></i>
            <span><?php echo htmlspecialchars($error); ?></span>
        </div>
    <?php elseif (empty($factory_ids)): ?>
        <!-- Page Header -->
        <div class="page-header" style="margin-bottom: var(--spacing-xl);">
            <div class="page-title-wrap">
                <h1 class="page-title" style="display: flex; align-items: center; gap: 10px; margin: 0 0 6px 0; font-size: 1.6rem; font-weight: 700; color: var(--text-color);">
                    <i class="fas fa-print" style="color: var(--primary-color);"></i> طباعة تقارير الرجوع لعدة مصانع (طباعة مجمعة)
                </h1>
                <p class="page-subtitle" style="margin: 0; color: var(--text-muted); font-size: 0.95rem;">
                    حدد الفترة الزمنية واختر المصانع المطلوب توليد كشوف حساب وطباعتها دفعة واحدة
                </p>
            </div>
            <div class="top-actions">
                <a href="factories_index.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-right"></i> دليل المصانع
                </a>
            </div>
        </div>

        <!-- Selection Card -->
        <div class="card" style="margin-bottom: var(--spacing-xl);">
            <div class="card-header" style="padding: var(--spacing-md) var(--spacing-lg); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center;">
                <h3 class="card-title" style="margin: 0; font-size: 1.15rem; font-weight: 600;">
                    <i class="fas fa-sliders-h" style="color: var(--primary-color);"></i> إعدادات الطباعة المجمعة
                </h3>
            </div>

            <div class="card-body" style="padding: var(--spacing-xl);">
                <form method="POST">
                    <div class="form-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: var(--spacing-lg); margin-bottom: var(--spacing-xl);">
                        <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                            <label for="start_date" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                                <i class="fas fa-calendar-alt" style="color: var(--primary-color);"></i> من تاريخ
                            </label>
                            <input type="date" name="start_date" id="start_date" value="<?php echo htmlspecialchars($start_date); ?>" required class="form-control">
                        </div>

                        <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                            <label for="end_date" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                                <i class="fas fa-calendar-alt" style="color: var(--primary-color);"></i> إلى تاريخ
                            </label>
                            <input type="date" name="end_date" id="end_date" value="<?php echo htmlspecialchars($end_date); ?>" required class="form-control">
                        </div>
                    </div>

                    <div style="margin-bottom: var(--spacing-lg);">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: var(--spacing-md);">
                            <label style="font-weight: 700; font-size: 1rem; color: var(--text-color); margin: 0;">
                                <i class="fas fa-industry" style="color: var(--primary-color);"></i> اختر المصانع المطلوبة:
                            </label>
                            <button type="button" onclick="selectAll()" class="btn btn-sm btn-secondary">
                                <i class="fas fa-check-square"></i> تحديد كل المصانع
                            </button>
                        </div>

                        <div class="factory-list" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: var(--spacing-sm); max-height: 350px; overflow-y: auto; padding: var(--spacing-md); background: var(--bg-surface-elevated, var(--bg-surface)); border-radius: var(--border-radius-md); border: 1px solid var(--border-color);">
                            <?php foreach ($factories as $factory): ?>
                                <label style="display: flex; align-items: center; gap: 10px; padding: 8px 12px; border-radius: var(--border-radius-sm); border: 1px solid var(--border-color); background: var(--bg-surface); cursor: pointer; transition: all 0.2s ease;">
                                    <input type="checkbox" name="factory_ids[]" value="<?php echo $factory['id']; ?>" style="width: 18px; height: 18px; cursor: pointer;">
                                    <span style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);"><?php echo htmlspecialchars($factory['name']); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div style="display: flex; gap: var(--spacing-md); justify-content: flex-end; padding-top: var(--spacing-md); border-top: 1px solid var(--border-color);">
                        <button type="submit" class="btn btn-primary" style="min-width: 160px; height: 44px;">
                            <i class="fas fa-print"></i> توليد وعرض الطباعة
                        </button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($factory_ids)): ?>
        <!-- أنماط العزل التام لأوامر الطباعة المستقلة لكل مصنعية -->
        <style id="sara-batch-print-styles">
            @media screen {
                .sara-sequential-station {
                    animation: fadeIn 0.3s ease;
                }
                .unit-print-bar {
                    transition: all 0.2s ease;
                }
                .factory-report {
                    background: var(--bg-surface, #ffffff);
                    border: 1px solid var(--border-color, #cbd5e1);
                    border-radius: 10px;
                    padding: 24px;
                    margin-bottom: 28px;
                    box-sizing: border-box;
                    box-shadow: 0 2px 8px rgba(0,0,0,0.04);
                }
                .factory-report.active-printing-focus {
                    box-shadow: 0 0 0 3px var(--primary-color), 0 8px 24px rgba(37,99,235,0.15) !important;
                    border-radius: 8px;
                }
                .summary-calc-section {
                    margin-top: 18px;
                    margin-bottom: 20px;
                }
                .summary-calc-section .summary-calc-title {
                    font-size: 1.15rem;
                    font-weight: 800;
                    margin: 0 0 8px 0;
                    color: var(--text-color, #0f172a);
                    display: flex;
                    align-items: center;
                    gap: 8px;
                }
                .summary-calc-table {
                    width: 100%;
                    border-collapse: collapse;
                    font-size: 1rem;
                    border: 1.5px solid var(--border-color, #cbd5e1);
                    margin-bottom: 12px;
                    background: var(--bg-surface, #ffffff);
                }
                .summary-calc-table td {
                    padding: 8px 14px;
                    border: 1px solid var(--border-color, #cbd5e1);
                    line-height: 1.4;
                }
                .summary-calc-table td.font-mono {
                    font-weight: 700;
                    direction: ltr;
                    text-align: left;
                }
                .summary-calc-table tr.final-total-row td {
                    font-size: 1.25rem !important;
                    font-weight: 900 !important;
                    border-top: 2.5px solid #000000 !important;
                    border-bottom: 2.5px solid #000000 !important;
                    background: rgba(0, 0, 0, 0.04);
                }
                .print-signatures-block {
                    display: flex;
                    justify-content: space-between;
                    align-items: flex-start;
                    gap: 20px;
                    margin-top: 32px;
                    padding: 12px 14px 0 14px;
                    box-sizing: border-box;
                    width: 100%;
                }
                .print-sig-col {
                    flex: 1;
                    text-align: center;
                    box-sizing: border-box;
                }
                .print-sig-col .sig-title {
                    font-size: 0.95rem;
                    font-weight: 700;
                    color: var(--text-color, #1e293b);
                    margin-bottom: 35px;
                }
                .print-sig-col .sig-line {
                    border-top: 1.5px dashed #94a3b8;
                    width: 75%;
                    margin: 0 auto;
                }
                .print-header-factory-hero {
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    gap: 12px;
                    margin: 8px auto 14px auto;
                    padding: 6px 28px;
                    background: #f8fafc;
                    border: 2.5px solid #000000;
                    border-radius: 8px;
                    text-align: center;
                    box-shadow: 0 2px 5px rgba(0,0,0,0.05);
                }
                .print-header-factory-hero .emp-hero-label {
                    font-size: 13pt;
                    font-weight: 800;
                    color: #1e293b;
                }
                .print-header-factory-hero .emp-hero-name {
                    font-size: 21pt;
                    font-weight: 900;
                    color: #000000;
                    letter-spacing: 0.5px;
                }
            }

            @media print {
                /* 1) فرض الوضع الفاتح (Light Mode) دائماً أثناء الطباعة بغض النظر عن ثيم التطبيق */
                :root,
                html,
                body,
                [data-theme],
                [data-mode],
                [data-bs-theme] {
                    background: #ffffff !important;
                    background-color: #ffffff !important;
                    color: #000000 !important;
                    color-scheme: light !important;
                    -webkit-print-color-adjust: exact !important;
                    print-color-adjust: exact !important;
                    --bg-app: #ffffff !important;
                    --page-bg: #ffffff !important;
                    --bg-color: #ffffff !important;
                    --bg-surface: #ffffff !important;
                    --card-bg: #ffffff !important;
                    --surface: #ffffff !important;
                    --bg-subtle: #f8fafc !important;
                    --text-primary: #000000 !important;
                    --text-color: #000000 !important;
                    --text-secondary: #1e293b !important;
                    --text-muted: #475569 !important;
                    --heading-color: #000000 !important;
                    --border-color: #94a3b8 !important;
                }

                body.batch-single-job-active,
                body.batch-single-job-active .factory-report {
                    background: #ffffff !important;
                    background-color: #ffffff !important;
                    color: #000000 !important;
                    box-shadow: none !important;
                    border: none !important;
                }

                .factory-report * {
                    color-scheme: light !important;
                }

                /* إخفاء شريط التنقل العلوي للموقع وعناصر التحكم غير المطبوعة فقط */
                body.batch-single-job-active .no-print,
                body.batch-single-job-active .top-actions,
                body.batch-single-job-active .page-header,
                body.batch-single-job-active #saraSequentialPrintStation,
                body.batch-single-job-active .app-bar,
                body.batch-single-job-active nav,
                body.batch-single-job-active footer,
                body.batch-single-job-active .unit-print-bar {
                    display: none !important;
                }

                /* إخفاء كافة المصانع الأخرى عدا المصنع النشط في أمر الطباعة الحالي */
                body.batch-single-job-active .factory-report:not([data-active-print-unit="true"]) {
                    display: none !important;
                }

                /* عرض المصنع النشط بمفرده تماماً بدءاً من أول ورقة مع هوامش أمان لمنع قص الجوانب */
                body.batch-single-job-active .factory-report[data-active-print-unit="true"] {
                    display: block !important;
                    margin: 0 auto !important;
                    padding: 8px 16px !important;
                    box-sizing: border-box !important;
                    width: 100% !important;
                    max-width: 100% !important;
                    page-break-before: auto !important;
                    break-before: auto !important;
                    page-break-after: auto !important;
                    break-after: auto !important;
                }

                /* ضمان ظهور ترويسة التقرير الرسمية كاملة (اللوجو، اسم المصنع/السيستم، اسم المصنعية، الفترة) */
                body.batch-single-job-active .print-unified-header,
                body.batch-single-job-active .factory-report[data-active-print-unit="true"] .print-unified-header {
                    display: block !important;
                    visibility: visible !important;
                    margin-bottom: 12px !important;
                    text-align: center !important;
                }

                body.batch-single-job-active .print-unified-header * {
                    visibility: visible !important;
                }

                body.batch-single-job-active .print-header-inner {
                    display: flex !important;
                    justify-content: space-between !important;
                    align-items: center !important;
                }

                body.batch-single-job-active .print-header-brand {
                    display: block !important;
                }

                body.batch-single-job-active .print-brand-logo {
                    display: block !important;
                    max-height: 75px !important;
                    max-width: 140px !important;
                    object-fit: contain !important;
                    -webkit-print-color-adjust: exact !important;
                    print-color-adjust: exact !important;
                }

                body.batch-single-job-active .print-header-titles {
                    display: block !important;
                    flex: 1 !important;
                    text-align: center !important;
                }

                body.batch-single-job-active .print-factory-name {
                    display: block !important;
                    font-size: 1.15rem !important;
                    font-weight: 700 !important;
                    color: #000 !important;
                }

                /* 3) العنوان: اسم المصنعية في أعلى الصفحة في النص بخط كبير بنفس شكل وموضع فاتورة قبض العمال */
                body.batch-single-job-active .print-doc-title {
                    display: block !important;
                    font-size: 15pt !important;
                    font-weight: 900 !important;
                    color: #000 !important;
                    margin: 4px 0 !important;
                    text-align: center !important;
                }

                body.batch-single-job-active .print-header-factory-hero {
                    display: inline-flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    gap: 12px !important;
                    margin: 6px auto 14px auto !important;
                    padding: 6px 28px !important;
                    background: #f8fafc !important;
                    border: 2.5px solid #000000 !important;
                    border-radius: 8px !important;
                    text-align: center !important;
                    -webkit-print-color-adjust: exact !important;
                    print-color-adjust: exact !important;
                }

                body.batch-single-job-active .print-header-factory-hero .emp-hero-label {
                    font-size: 13pt !important;
                    font-weight: 800 !important;
                    color: #1e293b !important;
                }

                body.batch-single-job-active .print-header-factory-hero .emp-hero-name {
                    font-size: 21pt !important;
                    font-weight: 900 !important;
                    color: #000000 !important;
                    letter-spacing: 0.5px !important;
                }

                body.batch-single-job-active .print-doc-subtitle {
                    display: block !important;
                    font-size: 0.95rem !important;
                    color: #444 !important;
                }

                body.batch-single-job-active .print-header-meta {
                    display: flex !important;
                    flex-wrap: wrap !important;
                    justify-content: center !important;
                    gap: 8px !important;
                    margin-top: 6px !important;
                }

                body.batch-single-job-active .print-meta-badge {
                    display: inline-flex !important;
                    padding: 3px 10px !important;
                    border: 1px solid #cbd5e1 !important;
                    border-radius: 4px !important;
                    font-size: 0.88rem !important;
                    background: #f8fafc !important;
                    -webkit-print-color-adjust: exact !important;
                    print-color-adjust: exact !important;
                }

                /* 4 & 5) جدول تفصيل المستحقات والإجماليات في أسفل التقرير مع تمييز الصف النهائي */
                body.batch-single-job-active .summary-calc-section {
                    margin-top: 18px !important;
                    margin-bottom: 18px !important;
                    break-inside: avoid !important;
                    page-break-inside: avoid !important;
                    width: 100% !important;
                    box-sizing: border-box !important;
                }

                body.batch-single-job-active .summary-calc-section .summary-calc-title {
                    font-size: 11.5pt !important;
                    font-weight: 800 !important;
                    margin-bottom: 8px !important;
                    color: #0f172a !important;
                }

                body.batch-single-job-active .summary-calc-table {
                    width: 100% !important;
                    border-collapse: collapse !important;
                    table-layout: fixed !important;
                    font-size: 10.5pt !important;
                    border: 1.5px solid #000000 !important;
                    background: #ffffff !important;
                    margin-bottom: 12px !important;
                    box-sizing: border-box !important;
                }

                body.batch-single-job-active .summary-calc-table td {
                    padding: 8px 14px !important;
                    font-size: 10.5pt !important;
                    border: 1px solid #cbd5e1 !important;
                    line-height: 1.4 !important;
                    color: #000000 !important;
                    box-sizing: border-box !important;
                }

                body.batch-single-job-active .summary-calc-table td:first-child {
                    width: 65% !important;
                    text-align: right !important;
                    font-weight: 700 !important;
                }

                body.batch-single-job-active .summary-calc-table td:last-child {
                    width: 35% !important;
                    text-align: left !important;
                    direction: ltr !important;
                }

                body.batch-single-job-active .summary-calc-table td.font-mono {
                    font-weight: 700 !important;
                    direction: ltr !important;
                    text-align: left !important;
                }

                body.batch-single-job-active .summary-calc-table td.text-bold {
                    font-weight: 700 !important;
                }

                body.batch-single-job-active .summary-calc-table td.text-success {
                    color: #16a34a !important;
                }

                body.batch-single-job-active .summary-calc-table td.text-danger {
                    color: #dc2626 !important;
                }

                /* الصف النهائي (الإجمالي الكلي): خط أكبر وأوضح (Bold) عن باقي الصفوف */
                body.batch-single-job-active .summary-calc-table tr.final-total-row td,
                body.batch-single-job-active .summary-calc-table tr.final-total-row td.final-total-label,
                body.batch-single-job-active .summary-calc-table tr.final-total-row td.final-total-val {
                    font-size: 12.5pt !important;
                    font-weight: 900 !important;
                    border-top: 2.5px solid #000000 !important;
                    border-bottom: 2.5px solid #000000 !important;
                    background-color: #f1f5f9 !important;
                    color: #000000 !important;
                    padding: 9px 14px !important;
                    -webkit-print-color-adjust: exact !important;
                    print-color-adjust: exact !important;
                }

                /* التوقيعات الرسمية في أسفل التقرير */
                body.batch-single-job-active .print-signatures-block {
                    display: flex !important;
                    justify-content: space-between !important;
                    align-items: flex-start !important;
                    gap: 20px !important;
                    margin-top: 26px !important;
                    padding: 10px 14px 0 14px !important;
                    box-sizing: border-box !important;
                    width: 100% !important;
                    break-inside: avoid !important;
                    page-break-inside: avoid !important;
                }

                body.batch-single-job-active .print-sig-col {
                    flex: 1 !important;
                    text-align: center !important;
                    box-sizing: border-box !important;
                }

                body.batch-single-job-active .print-sig-col .sig-title {
                    font-size: 10pt !important;
                    font-weight: 700 !important;
                    color: #1e293b !important;
                    margin-bottom: 35px !important;
                }

                body.batch-single-job-active .print-sig-col .sig-line {
                    border-top: 1.5px dashed #94a3b8 !important;
                    width: 75% !important;
                    margin: 0 auto !important;
                }

                body.batch-single-job-active {
                    background: #fff !important;
                    margin: 0 !important;
                    padding: 0 !important;
                }
            }
        </style>

        <div class="top-actions no-print" style="margin-bottom: var(--spacing-lg); display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
            <a href="factory_returns_print_all.php" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> رجوع لاختيار المصانع
            </a>
            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                <span style="background: #dcfce7; color: #15803d; padding: 8px 14px; border-radius: 8px; font-size: 0.88rem; font-weight: 600; border: 1px solid #bbf7d0; display: inline-flex; align-items: center; gap: 6px;">
                    <i class="fas fa-shield-alt"></i> نظام أوامر الطباعة المستقلة مفعل (منع اختلاط وجه وظهر الورقة)
                </span>
            </div>
        </div>

        <!-- ========================================================================= -->
        <!-- محطة التحكم في الطباعة المتسلسلة المستقلة لكل مصنعية (Sequential Print Station) -->
        <!-- ========================================================================= -->
        <div id="saraSequentialPrintStation" class="card no-print sara-sequential-station" style="margin-bottom: 28px; border: 2px solid var(--primary-color); border-radius: 14px; background: var(--bg-surface); box-shadow: 0 4px 24px rgba(0,0,0,0.07); overflow: hidden;">
            <!-- ترويسة المحطة -->
            <div style="padding: 16px 20px; background: linear-gradient(135deg, rgba(37, 99, 235, 0.09), rgba(59, 130, 246, 0.04)); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <h2 style="margin: 0 0 4px 0; font-size: 1.25rem; font-weight: 700; color: var(--text-color); display: flex; align-items: center; gap: 8px;">
                        <i class="fas fa-print" style="color: var(--primary-color);"></i> محطة أوامر الطباعة المستقلة لقسم المصنعية
                    </h2>
                    <p style="margin: 0; font-size: 0.88rem; color: var(--text-muted);">
                        يصدر النظام أمر طباعة مستقل لكل مصنعية على حدة، بحيث يبدأ كل مصنع في مهمة جديدة تمنع ظهور بيانات مصنع آخر على ظهر الورقة في الطباعة المزدوجة (Duplex).
                    </p>
                </div>
                <div>
                    <span id="batchOverallStatusBadge" class="badge" style="font-size: 0.9rem; padding: 7px 16px; border-radius: 20px; background: #e0f2fe; color: #0284c7; font-weight: 700; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fas fa-clock"></i> جاهز لبدء المهام
                    </span>
                </div>
            </div>

            <!-- بطاقات العدادات والتحكم -->
            <div style="padding: 20px;">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 14px; margin-bottom: 20px;">
                    <!-- 1. إجمالي المصنعيات المحددة -->
                    <div style="background: var(--bg-surface-elevated, #f8fafc); border: 1px solid var(--border-color); border-radius: 10px; padding: 14px; text-align: center;">
                        <div style="font-size: 0.84rem; color: var(--text-muted); font-weight: 600; margin-bottom: 6px;">
                            <i class="fas fa-list-ol"></i> إجمالي المصنعيات المحددة
                        </div>
                        <div id="kpiTotalUnits" style="font-size: 1.65rem; font-weight: 800; color: var(--text-color);">
                            0
                        </div>
                    </div>

                    <!-- 2. المصنعية الجاري طباعتها -->
                    <div style="background: rgba(37, 99, 235, 0.06); border: 1px solid rgba(37, 99, 235, 0.2); border-radius: 10px; padding: 14px; text-align: center;">
                        <div style="font-size: 0.84rem; color: var(--primary-color); font-weight: 600; margin-bottom: 6px;">
                            <i class="fas fa-industry"></i> المصنعية الجاري طباعتها
                        </div>
                        <div id="kpiCurrentUnitName" style="font-size: 1.15rem; font-weight: 700; color: var(--primary-color); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                            -
                        </div>
                    </div>

                    <!-- 3. أوامر الطباعة المكتملة -->
                    <div style="background: rgba(34, 197, 94, 0.06); border: 1px solid rgba(34, 197, 94, 0.2); border-radius: 10px; padding: 14px; text-align: center;">
                        <div style="font-size: 0.84rem; color: #16a34a; font-weight: 600; margin-bottom: 6px;">
                            <i class="fas fa-check-circle"></i> مهام الطباعة المكتملة
                        </div>
                        <div id="kpiCompletedUnits" style="font-size: 1.65rem; font-weight: 800; color: #16a34a;">
                            0
                        </div>
                    </div>

                    <!-- 4. أوامر الطباعة المتبقية -->
                    <div style="background: rgba(245, 158, 11, 0.06); border: 1px solid rgba(245, 158, 11, 0.2); border-radius: 10px; padding: 14px; text-align: center;">
                        <div style="font-size: 0.84rem; color: #d97706; font-weight: 600; margin-bottom: 6px;">
                            <i class="fas fa-hourglass-half"></i> المهام المتبقية
                        </div>
                        <div id="kpiRemainingUnits" style="font-size: 1.65rem; font-weight: 800; color: #d97706;">
                            0
                        </div>
                    </div>
                </div>

                <!-- شريط تقدم الإنجاز الحي -->
                <div style="margin-bottom: 22px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; font-size: 0.85rem; font-weight: 600;">
                        <span id="batchProgressLabel">نسبة التقدم: 0%</span>
                        <span id="batchProgressStatusText" style="color: var(--text-muted);">بانتظار الضغط على بدء الطباعة</span>
                    </div>
                    <div style="height: 10px; background: #e2e8f0; border-radius: 6px; overflow: hidden;">
                        <div id="batchProgressBar" style="width: 0%; height: 100%; background: linear-gradient(90deg, var(--primary-color), #3b82f6); transition: width 0.4s ease; border-radius: 6px;"></div>
                    </div>
                </div>

                <!-- أزرار الإجراءات والتحكم -->
                <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                    <button type="button" id="btnStartBatchPrint" class="btn btn-primary" style="padding: 10px 24px; font-weight: 700; font-size: 0.98rem; display: inline-flex; align-items: center; gap: 8px;">
                        <i class="fas fa-play"></i> بدء الطباعة المتسلسلة
                    </button>
                    <button type="button" id="btnPauseBatchPrint" class="btn btn-warning" style="display: none; padding: 10px 20px; font-weight: 600;">
                        <i class="fas fa-pause"></i> إيقاف مؤقت
                    </button>
                    <button type="button" id="btnResumeBatchPrint" class="btn btn-success" style="display: none; padding: 10px 20px; font-weight: 600;">
                        <i class="fas fa-play"></i> استئناف الطباعة
                    </button>
                    <button type="button" id="btnPrintCurrentNow" class="btn btn-primary" style="display: none; padding: 10px 20px; font-weight: 600;">
                        <i class="fas fa-print"></i> طباعة التقرير الحالي فوراً
                    </button>
                    <button type="button" id="btnSkipNextUnit" class="btn btn-secondary" style="display: none; padding: 10px 16px;">
                        <i class="fas fa-forward"></i> تخطي للمصنع التالي
                    </button>
                    <button type="button" id="btnResetBatchPrint" class="btn btn-secondary" style="padding: 10px 16px;">
                        <i class="fas fa-redo"></i> إعادة تعيين
                    </button>

                    <label style="display: inline-flex; align-items: center; gap: 8px; margin-right: auto; cursor: pointer; font-size: 0.88rem; font-weight: 600; color: var(--text-color);">
                        <input type="checkbox" id="chkAutoAdvance" checked style="width: 17px; height: 17px; cursor: pointer;">
                        <span>متابعة تلقائية لأمر الطباعة التالي فور إغلاق نافذة الطباعة</span>
                    </label>
                </div>
            </div>

            <!-- جدول مهام الطباعة المستقلة القابل للطي -->
            <details style="border-top: 1px solid var(--border-color); padding: 12px 20px; background: rgba(0,0,0,0.01);">
                <summary style="font-weight: 600; font-size: 0.9rem; color: var(--primary-color); cursor: pointer; outline: none;">
                    <i class="fas fa-tasks"></i> عرض جدول مهام الطباعة المستقلة لجميع المصانع (<span id="queueSummaryCount">0</span> مصنع)
                </summary>
                <div id="batchQueueTableWrap" style="margin-top: 12px; max-height: 250px; overflow-y: auto;">
                    <!-- يتم بناؤه تفاعلياً بواسطة JavaScript -->
                </div>
            </details>
        </div>

        <?php 
        $unitIdx = 0;
        foreach ($reports as $factory_id => $data): 
        ?>
            <?php if ($data['returns'] || $data['advances'] || $data['discounts'] || $data['notes']): 
                $currentUnitTarget = $unitIdx;
                $unitIdx++;
            ?>
                <section class="print-report factory-report print-batch-unit" style="margin-bottom: 24px;" data-unit-id="<?php echo $factory_id; ?>" data-unit-index="<?php echo $unitIdx; ?>" data-unit-name="<?php echo htmlspecialchars($data['factory_name']); ?>">
                    <!-- شريط تحكم أعلى كل تقرير (يظهر على الشاشة ويختفي في الطباعة) -->
                    <div class="unit-print-bar no-print" style="margin-bottom: 12px; padding: 10px 16px; background: var(--bg-surface-elevated, #f8fafc); border: 1px solid var(--border-color); border-radius: 8px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                        <span style="font-weight: 700; color: var(--text-color); font-size: 0.95rem;">
                            <i class="fas fa-industry" style="color: var(--primary-color);"></i> [<?php echo $unitIdx; ?>] كشف حساب مصنع: <?php echo htmlspecialchars($data['factory_name']); ?>
                        </span>
                        <button type="button" class="btn btn-sm btn-primary btn-print-single-unit" data-unit-target="<?php echo $currentUnitTarget; ?>" style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 14px; font-weight: 600;">
                            <i class="fas fa-print"></i> إرسال أمر طباعة لهذا المصنع وحده
                        </button>
                    </div>
                    <?php
                    $meta = [
                        'الفترة' => "من {$start_date} إلى {$end_date}",
                        'تاريخ التقرير' => date('Y-m-d')
                    ];
                    echo renderPrintDocumentHeader(
                        'كشف حساب مصنع',
                        $meta,
                        'بيان حركة الرجوع والسُلف والخصومات والمكافآت',
                        [
                            'factory_name' => $factory_name,
                            'logo_url' => getFactoryLogoUrl($ASSET_BASE ?? ''),
                            'show_logo' => true
                        ]
                    );
                    ?>

                    <div class="print-header-factory-hero-wrap" style="text-align: center; margin: 4px auto 12px auto;">
                        <div class="print-header-factory-hero">
                            <span class="emp-hero-label">المصنعية:</span>
                            <span class="emp-hero-name"><?php echo htmlspecialchars($data['factory_name']); ?></span>
                        </div>
                    </div>

                    <?php
                    $netAmount = ($data['total_amount'] + $data['total_rewards']) - ($data['total_cash_advances'] + $data['total_thread_advances'] + $data['total_discounts']);
                    ?>
                    
                    <?php if ($data['returns']): ?>
                        <h3 class="print-section-title" style="margin-top: 14px; font-size: 14px; border-bottom: 1px solid #ddd; padding-bottom: 4px;"><i class="fas fa-undo"></i> حركة الرجوع</h3>
                        <table class="print-clean-table">
                            <thead>
                                <tr>
                                    <th>اسم الصنف</th>
                                    <th>العدد</th>
                                    <th>سعر القطعة</th>
                                    <th>الإجمالي</th>
                                    <th>التاريخ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($data['returns'] as $return): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($return['item_name']); ?></td>
                                        <td class="text-tabular"><?php echo format_number($return['quantity']); ?></td>
                                        <td class="text-tabular"><?php echo format_number($return['price_per_unit']); ?></td>
                                        <td class="text-tabular" style="font-weight:600;"><?php echo format_number($return['quantity'] * $return['price_per_unit']); ?></td>
                                        <td><?php echo htmlspecialchars($return['date']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>

                    <?php if ($data['advances']): ?>
                        <h3 class="print-section-title" style="margin-top: 14px; font-size: 14px; border-bottom: 1px solid #ddd; padding-bottom: 4px;"><i class="fas fa-money-bill"></i> السُلف</h3>
                        <table class="print-clean-table">
                            <thead>
                                <tr>
                                    <th style="width: 15%;">النوع</th>
                                    <th>التفاصيل</th>
                                    <th style="width: 20%;">التاريخ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($data['advances'] as $advance): ?>
                                    <tr>
                                        <td><?php echo $advance['type'] === 'thread' ? 'خيط' : 'نقدي'; ?></td>
                                        <td>
                                            <?php
                                            if ($advance['type'] === 'thread') {
                                                echo formatFactoryAdvanceDetails($advance);
                                            } else {
                                                echo "المبلغ: " . format_number($advance['cash_amount']) . " جنيه";
                                            }
                                            ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($advance['date']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>

                    <?php if ($data['discounts']): ?>
                        <h3 class="print-section-title" style="margin-top: 14px; font-size: 14px; border-bottom: 1px solid #ddd; padding-bottom: 4px;"><i class="fas fa-cut"></i> الخصومات</h3>
                        <table class="print-clean-table">
                            <thead>
                                <tr>
                                    <th style="width: 25%;">المبلغ</th>
                                    <th>الملاحظات</th>
                                    <th style="width: 20%;">التاريخ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($data['discounts'] as $discount): ?>
                                    <tr>
                                        <td class="text-tabular" style="font-weight:600; color: #dc2626;"><?php echo format_number($discount['amount']); ?> ج.م</td>
                                        <td class="notes-td"><?php echo htmlspecialchars($discount['notes'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($discount['date']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>

                    <?php if (!empty($data['rewards'])): ?>
                        <h3 class="print-section-title" style="margin-top: 14px; font-size: 14px; border-bottom: 1px solid #ddd; padding-bottom: 4px;"><i class="fas fa-gift"></i> المكافآت</h3>
                        <table class="print-clean-table">
                            <thead>
                                <tr>
                                    <th style="width: 25%;">المبلغ</th>
                                    <th>الملاحظات</th>
                                    <th style="width: 20%;">التاريخ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($data['rewards'] as $reward): ?>
                                    <tr>
                                        <td class="text-tabular" style="font-weight:600; color: #16a34a;"><?php echo format_number($reward['amount']); ?> ج.م</td>
                                        <td><?php echo htmlspecialchars($reward['notes'] ?: '-'); ?></td>
                                        <td><?php echo htmlspecialchars($reward['date']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>

                    <?php if ($data['notes']): ?>
                        <h3 class="print-section-title" style="margin-top: 14px; font-size: 14px; border-bottom: 1px solid #ddd; padding-bottom: 4px;"><i class="fas fa-sticky-note"></i> الملاحظات</h3>
                        <table class="print-clean-table">
                            <thead>
                                <tr>
                                    <th style="width: 10%;">#</th>
                                    <th style="width: 70%;">الملاحظة</th>
                                    <th style="width: 20%;">التاريخ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($data['notes'] as $index => $note): ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td class="notes-td"><?php echo htmlspecialchars($note['note']); ?></td>
                                        <td><?php echo htmlspecialchars($note['date'] ?? '-'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>

                    <div class="print-section summary-calc-section" style="margin-top: 18px; margin-bottom: 16px; break-inside: avoid;">
                        <h3 class="summary-calc-title"><i class="fas fa-calculator text-primary"></i> تفصيل المستحقات والإجماليات</h3>
                        <table class="data-table summary-calc-table">
                            <tbody>
                                <tr>
                                    <td style="width: 65%;">إجمالي حركة الرجوع (المستحق للمصنع):</td>
                                    <td class="font-mono text-tabular text-bold"><?php echo format_number($data['total_amount']); ?> ج.م</td>
                                </tr>
                                <?php if (!empty($data['total_rewards']) && $data['total_rewards'] > 0): ?>
                                <tr>
                                    <td>إجمالي المكافآت والبونص:</td>
                                    <td class="font-mono text-tabular text-success text-bold">+ <?php echo format_number($data['total_rewards']); ?> ج.م</td>
                                </tr>
                                <?php endif; ?>
                                <?php if (!empty($data['total_cash_advances']) && $data['total_cash_advances'] > 0): ?>
                                <tr>
                                    <td>إجمالي السُلف النقدية:</td>
                                    <td class="font-mono text-tabular text-danger text-bold">- <?php echo format_number($data['total_cash_advances']); ?> ج.م</td>
                                </tr>
                                <?php endif; ?>
                                <?php if (!empty($data['total_thread_advances']) && $data['total_thread_advances'] > 0): ?>
                                <tr>
                                    <td>إجمالي سُلف الخيط والمستلزمات:</td>
                                    <td class="font-mono text-tabular text-danger text-bold">- <?php echo format_number($data['total_thread_advances']); ?> ج.م</td>
                                </tr>
                                <?php endif; ?>
                                <?php if (!empty($data['total_discounts']) && $data['total_discounts'] > 0): ?>
                                <tr>
                                    <td>إجمالي الخصومات:</td>
                                    <td class="font-mono text-tabular text-danger text-bold">- <?php echo format_number($data['total_discounts']); ?> ج.م</td>
                                </tr>
                                <?php endif; ?>
                                <tr class="final-total-row">
                                    <td class="final-total-label">الصافي النهائي للمصنع المستحق للصرف:</td>
                                    <td class="font-mono text-tabular final-total-val"><?php echo format_number($netAmount); ?> ج.م</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="print-signatures-block" style="margin-top: 24px;">
                        <div class="print-sig-col">
                            <div class="sig-title">المحاسب المسؤول</div>
                            <div class="sig-line"></div>
                        </div>
                        <div class="print-sig-col">
                            <div class="sig-title">مندوب المصنع المستلم</div>
                            <div class="sig-line"></div>
                        </div>
                        <div class="print-sig-col">
                            <div class="sig-title">اعتماد الإدارة</div>
                            <div class="sig-line"></div>
                        </div>
                </div>
                </section>
            <?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script src="<?php echo $ASSET_BASE; ?>js/factory_returns_print_all.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>

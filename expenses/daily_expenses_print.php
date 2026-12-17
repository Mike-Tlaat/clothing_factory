<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$date = $_GET['date'] ?? '';
$start_date = $_GET['start_date'] ?? '';
$end_date = $_GET['end_date'] ?? '';
$factory_name = getFactoryName();
$factory_logo = getFactoryLogo();

$cash_total = 0;
$cash_expenses = [];

if ($date) {
    $date = date('Y-m-d', strtotime($date));
    $stmt = $db->prepare("SELECT description, amount, date FROM daily_expenses WHERE DATE(date) = ? AND description NOT LIKE 'مصاريف الكاش:%' ORDER BY id DESC");
    $stmt->execute([$date]);
    $expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $total_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_expenses WHERE DATE(date) = ? AND description NOT LIKE 'مصاريف الكاش:%'");
    $total_stmt->execute([$date]);
    $total = (float)($total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

    $cash_stmt = $db->prepare("SELECT description, amount, date FROM daily_expenses WHERE DATE(date) = ? AND description LIKE 'مصاريف الكاش:%' ORDER BY id DESC");
    $cash_stmt->execute([$date]);
    $cash_expenses = $cash_stmt->fetchAll(PDO::FETCH_ASSOC);
    $cash_total_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_expenses WHERE DATE(date) = ? AND description LIKE 'مصاريف الكاش:%'");
    $cash_total_stmt->execute([$date]);
    $cash_total = (float)($cash_total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

    $income_stmt = $db->prepare("SELECT amount, notes, date FROM daily_income WHERE DATE(date) = ? ORDER BY id DESC");
    $income_stmt->execute([$date]);
    $incomes = $income_stmt->fetchAll(PDO::FETCH_ASSOC);
    $income_total_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_income WHERE DATE(date) = ?");
    $income_total_stmt->execute([$date]);
    $income_total = (float)($income_total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

    $remaining_balance = $income_total - $total;
    $title = "كشف المصروفات والدخل اليومي";
    $subtitle = "بيان تفصيلي بحركات الخزينة ومصروفات الكاش والإيرادات ليوم: $date";
    $period_label = $date;
} elseif ($start_date && $end_date) {
    $start_date = date('Y-m-d', strtotime($start_date));
    $end_date = date('Y-m-d', strtotime($end_date));
    $stmt = $db->prepare("SELECT DATE(date) as date, SUM(amount) as daily_total FROM daily_expenses WHERE DATE(date) BETWEEN ? AND ? AND description NOT LIKE 'مصاريف الكاش:%' GROUP BY DATE(date) ORDER BY date");
    $stmt->execute([$start_date, $end_date]);
    $expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $total_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_expenses WHERE DATE(date) BETWEEN ? AND ? AND description NOT LIKE 'مصاريف الكاش:%'");
    $total_stmt->execute([$start_date, $end_date]);
    $total = (float)($total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

    $cash_stmt = $db->prepare("SELECT DATE(date) as date, SUM(amount) as daily_cash_total FROM daily_expenses WHERE DATE(date) BETWEEN ? AND ? AND description LIKE 'مصاريف الكاش:%' GROUP BY DATE(date) ORDER BY date");
    $cash_stmt->execute([$start_date, $end_date]);
    $cash_expenses = $cash_stmt->fetchAll(PDO::FETCH_ASSOC);
    $cash_total_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_expenses WHERE DATE(date) BETWEEN ? AND ? AND description LIKE 'مصاريف الكاش:%'");
    $cash_total_stmt->execute([$start_date, $end_date]);
    $cash_total = (float)($cash_total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

    $income_stmt = $db->prepare("SELECT DATE(date) as date, SUM(amount) as daily_income_total FROM daily_income WHERE DATE(date) BETWEEN ? AND ? GROUP BY DATE(date) ORDER BY date");
    $income_stmt->execute([$start_date, $end_date]);
    $incomes = $income_stmt->fetchAll(PDO::FETCH_ASSOC);
    $income_total_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_income WHERE DATE(date) BETWEEN ? AND ?");
    $income_total_stmt->execute([$start_date, $end_date]);
    $income_total = (float)($income_total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

    $remaining_balance = $income_total - $total;
    $title = "إجماليات المصروفات والدخل";
    $subtitle = "بيان مجمع لحركة الخزينة ومصروفات الكاش والإيرادات للفترة المحددة";
    $period_label = "من $start_date إلى $end_date";
} else {
    $stmt = $db->prepare("SELECT description, amount, date FROM daily_expenses WHERE description NOT LIKE 'مصاريف الكاش:%' ORDER BY date DESC, id DESC");
    $stmt->execute();
    $expenses = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $total_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_expenses WHERE description NOT LIKE 'مصاريف الكاش:%'");
    $total_stmt->execute();
    $total = (float)($total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

    $cash_stmt = $db->prepare("SELECT description, amount, date FROM daily_expenses WHERE description LIKE 'مصاريف الكاش:%' ORDER BY date DESC, id DESC");
    $cash_stmt->execute();
    $cash_expenses = $cash_stmt->fetchAll(PDO::FETCH_ASSOC);
    $cash_total_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_expenses WHERE description LIKE 'مصاريف الكاش:%'");
    $cash_total_stmt->execute();
    $cash_total = (float)($cash_total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

    $income_stmt = $db->prepare("SELECT amount, notes, date FROM daily_income ORDER BY date DESC, id DESC");
    $income_stmt->execute();
    $incomes = $income_stmt->fetchAll(PDO::FETCH_ASSOC);
    $income_total_stmt = $db->prepare("SELECT SUM(amount) as total FROM daily_income");
    $income_total_stmt->execute();
    $income_total = (float)($income_total_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0);

    $remaining_balance = $income_total - $total;
    $title = "كشف المصروفات والدخل الشامل";
    $subtitle = "كشف عام بكافة حركات الخزينة ومصروفات الكاش والإيرادات المسجلة";
    $period_label = "كافة الحركات المسجلة";
}
?>

<div class="print-page-wrapper">
<style>
/* =========================================================================
   تنسيق كشف الطباعة المعتمد - مظهر ورقي احترافي A4 منعزل ومتناسق
   ========================================================================= */
.print-page-wrapper {
    max-width: 1040px;
    margin: 0 auto;
    padding: 16px 14px 40px;
    box-sizing: border-box;
}

/* شريط الإجراءات العلوي (لا يظهر في الطباعة) */
.print-actions-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 18px;
    flex-wrap: wrap;
}
.print-actions-bar .btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 20px;
    font-weight: 700;
    font-size: 0.95rem;
    border-radius: 8px;
    cursor: pointer;
    text-decoration: none;
    transition: all 0.2s ease;
}

/* الحاوية الورقية للتقرير (A4 Sheet Preview) */
.print-document-card {
    background: #ffffff !important;
    border: 1px solid #cbd5e1 !important;
    border-radius: 12px;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.06);
    padding: 34px 36px 30px;
    color: #0f172a !important;
    box-sizing: border-box;
    position: relative;
}

/* أقسام الجداول */
.print-table-section {
    margin-bottom: 24px;
    break-inside: avoid;
    page-break-inside: avoid;
}
.section-title-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-bottom: 2px solid #e2e8f0;
    padding-bottom: 6px;
    margin-bottom: 10px;
}
.section-title-bar h3 {
    margin: 0;
    font-size: 1.08rem;
    font-weight: 800;
    color: #1e293b;
    display: flex;
    align-items: center;
    gap: 8px;
}
.section-count-badge {
    font-size: 0.8rem;
    font-weight: 700;
    padding: 3px 10px;
    border-radius: 6px;
    background: #f1f5f9;
    color: #475569;
    border: 1px solid #e2e8f0;
}

/* بنية الجدول الاحترافي */
.print-data-table {
    width: 100%;
    border-collapse: collapse;
    margin: 0;
    font-size: 0.92rem;
    border: 1px solid #cbd5e1;
    background: #ffffff;
}
.print-data-table th {
    background: #f8fafc;
    color: #334155;
    padding: 9px 12px;
    font-weight: 800;
    border: 1px solid #cbd5e1;
    text-align: right;
    font-size: 0.88rem;
    white-space: nowrap;
}
.print-data-table td {
    padding: 8px 12px;
    border: 1px solid #e2e8f0;
    color: #1e293b;
    vertical-align: middle;
}
.print-data-table tbody tr:nth-child(even) {
    background-color: #fbfcfe;
}
.print-data-table tfoot td {
    background: #f8fafc;
    font-weight: 800;
    border-top: 2px solid #cbd5e1;
    padding: 9px 12px;
}
.print-data-table td.col-seq {
    text-align: center;
    color: #64748b;
    font-weight: 700;
    width: 45px;
}
.print-data-table td.col-amount {
    font-family: 'Segoe UI', Tahoma, Consolas, monospace;
    font-weight: 800;
    text-align: left;
    direction: ltr;
    white-space: nowrap;
}
.print-data-table td.col-date {
    text-align: center;
    color: #64748b;
    font-size: 0.86rem;
    white-space: nowrap;
}
.print-data-table .empty-cell {
    padding: 18px;
    color: #94a3b8;
    font-style: italic;
    background: #ffffff;
    text-align: center;
}

/* الصندوق الختامي للإجماليات أسفل الكشف (ورا بعض بنظام) */
.print-bottom-layout {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 20px;
    margin-top: 28px;
    break-inside: avoid;
    page-break-inside: avoid;
}
.print-note-box {
    flex: 1;
    background: #f8fafc;
    border: 1px dashed #cbd5e1;
    border-radius: 8px;
    padding: 14px 16px;
    font-size: 0.86rem;
    color: #475569;
    line-height: 1.6;
}
.print-note-box strong {
    color: #0f172a;
    display: block;
    margin-bottom: 4px;
}
.financial-summary-card {
    width: 100%;
    max-width: 440px;
    background: #ffffff;
    border: 2px solid #0f172a;
    border-radius: 10px;
    padding: 14px 18px;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.04);
}
.summary-card-header {
    font-weight: 800;
    font-size: 0.95rem;
    color: #0f172a;
    padding-bottom: 8px;
    border-bottom: 2px solid #e2e8f0;
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    gap: 8px;
}
.summary-card-rows .summary-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 8px 0;
    font-size: 1.02rem;
    font-weight: 700;
    border-bottom: 1px dashed #e2e8f0;
}
.summary-card-rows .summary-row .row-title {
    color: #334155;
    white-space: nowrap;
}
.summary-card-rows .summary-row .row-dots {
    flex-grow: 1;
    border-bottom: 1px dotted #94a3b8;
    margin: 0 10px;
    height: 1px;
}
.summary-card-rows .summary-row .row-val {
    white-space: nowrap;
    font-family: 'Segoe UI', Tahoma, Consolas, monospace;
    direction: ltr;
    font-weight: 800;
}
.summary-card-rows .summary-row.expense .row-val {
    color: #dc2626;
}
.summary-card-rows .summary-row.cash .row-val {
    color: #d97706;
}
.summary-card-rows .summary-row.income .row-val {
    color: #16a34a;
}
.summary-card-rows .summary-row.net-balance {
    border-bottom: none;
    margin-top: 6px;
    padding-top: 10px;
    border-top: 2px solid #0f172a;
    font-size: 1.12rem;
    font-weight: 900;
}
.summary-card-rows .summary-row.net-balance .row-val {
    color: <?php echo $remaining_balance >= 0 ? '#16a34a' : '#dc2626'; ?>;
}

/* توقيعات الاعتماد */
.print-signatures-wrap {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: 36px;
    padding-top: 20px;
    border-top: 1px solid #cbd5e1;
    break-inside: avoid;
    page-break-inside: avoid;
}
.sig-block {
    text-align: center;
    flex: 1;
}
.sig-title {
    font-weight: 800;
    font-size: 0.92rem;
    color: #334155;
    display: block;
}
.sig-space {
    border-bottom: 1px dashed #64748b;
    width: 140px;
    margin: 36px auto 0 auto;
}

/* =========================================================================
   قواعد الطباعة الصارمة (@media print)
   ========================================================================= */
@media print {
    body {
        background: #ffffff !important;
        color: #000000 !important;
    }
    .print-page-wrapper {
        max-width: 100% !important;
        padding: 0 !important;
        margin: 0 !important;
    }
    .print-document-card {
        border: none !important;
        box-shadow: none !important;
        border-radius: 0 !important;
        padding: 0 !important;
        margin: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
    }
    .no-print {
        display: none !important;
    }
    .financial-summary-card {
        border: 2px solid #000000 !important;
        box-shadow: none !important;
        background: #ffffff !important;
    }
    .summary-card-header {
        border-bottom: 2px solid #000000 !important;
    }
    .summary-card-rows .summary-row {
        border-bottom-color: #777777 !important;
    }
    .summary-card-rows .summary-row.net-balance {
        border-top: 2px solid #000000 !important;
    }
    .print-data-table {
        border: 1px solid #000000 !important;
    }
    .print-data-table th, .print-data-table td {
        border: 1px solid #444444 !important;
    }
    .print-data-table th {
        background: #f1f5f9 !important;
        color: #000000 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .print-data-table tfoot td {
        background: #f8fafc !important;
        border-top: 2px solid #000000 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .print-signatures-wrap {
        border-top: 1px solid #000000 !important;
    }
    .sig-space {
        border-bottom: 1px dashed #000000 !important;
    }
}
</style>

    <!-- أزرار الإجراءات في الشاشة العلوية -->
    <div class="print-actions-bar no-print">
        <a href="daily_expenses_index.php" class="btn btn-secondary">
            <i class="fas fa-arrow-right"></i> رجوع للمصاريف اليومية
        </a>
        <div style="display: flex; gap: 10px;">
            <?php if ($date): ?>
                <a href="daily_details.php?date=<?php echo urlencode($date); ?>" class="btn btn-secondary" style="background: #e2e8f0; color: #334155;">
                    <i class="fas fa-edit"></i> تعديل حركات اليوم
                </a>
            <?php endif; ?>
            <button onclick="window.print()" class="btn btn-primary" style="padding: 9px 24px;">
                <i class="fas fa-print"></i> طباعة الكشف
            </button>
        </div>
    </div>

    <!-- الحاوية الورقية الموحدة للكشف -->
    <div class="invoice-sheet print-sheet print-document-card">

        <!-- رأس الكشف الموحد (شعار المصنع وعنوان التقرير وتاريخه فقط بدون أي إجماليات مالية أعلاه) -->
        <?php
        $meta = [
            'الفترة' => $period_label,
            'تاريخ الطباعة' => date('Y-m-d h:i A')
        ];
        echo renderPrintDocumentHeader(
            $title,
            $meta,
            $subtitle,
            ['logo_url' => getFactoryLogoUrl($ASSET_BASE ?? '')]
        );
        ?>

    <?php if ($start_date && $end_date): ?>
        <!-- جدول مجمع حسب التواريخ للفترة المحددة -->
        <section class="print-table-section">
            <div class="section-title-bar">
                <h3><i class="fas fa-calendar-alt"></i> حركة الخزينة والكاش والوارد اليومية</h3>
                <span class="section-count-badge"><?php echo count($expenses); ?> يوم مسجل</span>
            </div>
            <table class="print-data-table">
                <thead>
                    <tr>
                        <th class="col-seq">م</th>
                        <th><i class="fas fa-calendar-day"></i> التاريخ</th>
                        <th style="text-align: left;"><i class="fas fa-money-bill-wave"></i> مصروفات الخزينة</th>
                        <th style="text-align: left;"><i class="fas fa-wallet"></i> مصاريف الكاش</th>
                        <th style="text-align: left;"><i class="fas fa-hand-holding-usd"></i> إجمالي الدخل</th>
                        <th style="text-align: left;"><i class="fas fa-balance-scale"></i> صافي الخزينة</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $dates = array_unique(array_merge(
                    array_column($expenses, 'date'),
                    array_column($cash_expenses, 'date'),
                    array_column($incomes, 'date')
                ));
                sort($dates);
                $seq = 1;
                foreach ($dates as $d):
                    $daily_expense = array_filter($expenses, fn($item) => $item['date'] === $d);
                    $daily_cash = array_filter($cash_expenses, fn($item) => $item['date'] === $d);
                    $daily_income = array_filter($incomes, fn($item) => $item['date'] === $d);
                    $expense_total = !empty($daily_expense) ? reset($daily_expense)['daily_total'] : 0;
                    $c_total = !empty($daily_cash) ? reset($daily_cash)['daily_cash_total'] : 0;
                    $inc_total = !empty($daily_income) ? reset($daily_income)['daily_income_total'] : 0;
                    $balance = $inc_total - $expense_total;
                ?>
                    <tr>
                        <td class="col-seq"><?php echo $seq++; ?></td>
                        <td><?php echo htmlspecialchars($d); ?></td>
                        <td class="col-amount" style="color: #dc2626;"><?php echo number_format($expense_total, 2); ?> ج.م</td>
                        <td class="col-amount" style="color: #d97706;"><?php echo number_format($c_total, 2); ?> ج.م</td>
                        <td class="col-amount" style="color: #16a34a;"><?php echo number_format($inc_total, 2); ?> ج.م</td>
                        <td class="col-amount" style="color: <?php echo $balance >= 0 ? '#16a34a' : '#dc2626'; ?>;"><?php echo number_format($balance, 2); ?> ج.م</td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($dates)): ?>
                    <tr><td colspan="6" class="empty-cell">لا توجد حركات مسجلة خلال الفترة المحددة</td></tr>
                <?php endif; ?>
                </tbody>
                <?php if (!empty($dates)): ?>
                <tfoot>
                    <tr>
                        <td colspan="2" style="text-align: center; font-weight: 800;">الإجماليات الكلية</td>
                        <td class="col-amount" style="color: #dc2626;"><?php echo number_format($total, 2); ?> ج.م</td>
                        <td class="col-amount" style="color: #d97706;"><?php echo number_format($cash_total, 2); ?> ج.م</td>
                        <td class="col-amount" style="color: #16a34a;"><?php echo number_format($income_total, 2); ?> ج.م</td>
                        <td class="col-amount" style="color: <?php echo $remaining_balance >= 0 ? '#16a34a' : '#dc2626'; ?>;"><?php echo number_format($remaining_balance, 2); ?> ج.م</td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </section>
    <?php else: ?>
        <!-- 1. جدول مصروفات الخزينة اليومية -->
        <section class="print-table-section">
            <div class="section-title-bar">
                <h3><i class="fas fa-money-bill-wave" style="color: #dc2626;"></i> مصروفات الخزينة الفعلية</h3>
                <span class="section-count-badge"><?php echo count($expenses); ?> بند</span>
            </div>
            <table class="print-data-table">
                <thead>
                    <tr>
                        <th class="col-seq">م</th>
                        <th><i class="fas fa-comment-alt"></i> الشيء / البند المنصرف</th>
                        <th style="width: 150px; text-align: left;"><i class="fas fa-pound-sign"></i> المبلغ المنصرف</th>
                        <th style="width: 170px; text-align: center;"><i class="fas fa-clock"></i> التاريخ والوقت</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!empty($expenses)): ?>
                    <?php $i = 1; foreach ($expenses as $expense): ?>
                        <tr>
                            <td class="col-seq"><?php echo $i++; ?></td>
                            <td><?php echo htmlspecialchars($expense['description']); ?></td>
                            <td class="col-amount" style="color: #dc2626;"><?php echo number_format($expense['amount'], 2); ?> ج.م</td>
                            <td class="col-date"><?php echo htmlspecialchars(date('Y-m-d h:i A', strtotime($expense['date']))); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="4" class="empty-cell">لا توجد مصروفات خزينة مسجلة</td></tr>
                <?php endif; ?>
                </tbody>
                <?php if (!empty($expenses)): ?>
                <tfoot>
                    <tr>
                        <td colspan="2" style="text-align: center; font-weight: 800;">إجمالي مصروفات الخزينة</td>
                        <td class="col-amount" style="color: #dc2626;"><?php echo number_format($total, 2); ?> ج.م</td>
                        <td></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </section>

        <!-- 2. جدول مصاريف الكاش (المحفظة) -->
        <section class="print-table-section">
            <div class="section-title-bar">
                <h3><i class="fas fa-wallet" style="color: #d97706;"></i> مصاريف الكاش (المحفظة - للعلم والإحصاء فقط)</h3>
                <span class="section-count-badge"><?php echo count($cash_expenses); ?> حركة</span>
            </div>
            <table class="print-data-table">
                <thead>
                    <tr>
                        <th class="col-seq">م</th>
                        <th><i class="fas fa-comment-alt"></i> البيان / المستفيد من الكاش</th>
                        <th style="width: 150px; text-align: left;"><i class="fas fa-pound-sign"></i> المبلغ</th>
                        <th style="width: 170px; text-align: center;"><i class="fas fa-clock"></i> التاريخ والوقت</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!empty($cash_expenses)): ?>
                    <?php $i = 1; foreach ($cash_expenses as $cash): ?>
                        <tr>
                            <td class="col-seq"><?php echo $i++; ?></td>
                            <td><?php echo htmlspecialchars(trim(str_replace('مصاريف الكاش:', '', $cash['description']))); ?></td>
                            <td class="col-amount" style="color: #d97706;"><?php echo number_format($cash['amount'], 2); ?> ج.م</td>
                            <td class="col-date"><?php echo htmlspecialchars(date('Y-m-d h:i A', strtotime($cash['date']))); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="4" class="empty-cell">لا توجد مصاريف كاش مسجلة</td></tr>
                <?php endif; ?>
                </tbody>
                <?php if (!empty($cash_expenses)): ?>
                <tfoot>
                    <tr>
                        <td colspan="2" style="text-align: center; font-weight: 800;">إجمالي مصاريف الكاش (لا تؤثر على الخزينة)</td>
                        <td class="col-amount" style="color: #d97706;"><?php echo number_format($cash_total, 2); ?> ج.م</td>
                        <td></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </section>

        <!-- 3. جدول الدخل والوارد -->
        <section class="print-table-section">
            <div class="section-title-bar">
                <h3><i class="fas fa-hand-holding-usd" style="color: #16a34a;"></i> الدخل والإيرادات اليومية</h3>
                <span class="section-count-badge"><?php echo count($incomes); ?> حركة</span>
            </div>
            <table class="print-data-table">
                <thead>
                    <tr>
                        <th class="col-seq">م</th>
                        <th><i class="fas fa-comment-alt"></i> البيان / مصدر الدخل</th>
                        <th style="width: 150px; text-align: left;"><i class="fas fa-pound-sign"></i> المبلغ المورد</th>
                        <th style="width: 170px; text-align: center;"><i class="fas fa-clock"></i> التاريخ والوقت</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!empty($incomes)): ?>
                    <?php $i = 1; foreach ($incomes as $income): ?>
                        <tr>
                            <td class="col-seq"><?php echo $i++; ?></td>
                            <td><?php echo htmlspecialchars(!empty($income['notes']) ? $income['notes'] : 'إيراد نقدي وارد للخزينة'); ?></td>
                            <td class="col-amount" style="color: #16a34a;"><?php echo number_format($income['amount'], 2); ?> ج.م</td>
                            <td class="col-date"><?php echo htmlspecialchars(date('Y-m-d h:i A', strtotime($income['date']))); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="4" class="empty-cell">لا يوجد دخل مسجل</td></tr>
                <?php endif; ?>
                </tbody>
                <?php if (!empty($incomes)): ?>
                <tfoot>
                    <tr>
                        <td colspan="2" style="text-align: center; font-weight: 800;">إجمالي الدخل الوارد</td>
                        <td class="col-amount" style="color: #16a34a;"><?php echo number_format($income_total, 2); ?> ج.م</td>
                        <td></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </section>
    <?php endif; ?>

        <!-- كشف الإجماليات النهائي أسفل الصفحة (ورا بعض بنظام حصرياً هنا) -->
        <div class="print-bottom-layout">
            <div class="print-note-box">
                <strong><i class="fas fa-info-circle text-primary"></i> تنويه مالي معتمد:</strong>
                <p style="margin: 0 0 6px 0;">• مصروفات الخزينة الفعلية تُخصم مباشرة من رصيد الخزينة المتاح.</p>
                <p style="margin: 0 0 6px 0;">• مصاريف الكاش (المحفظة) مسجلة للعلم والإحصاء فقط وسُجلت كسُلف على المستفيدين دون خصمها من الخزينة.</p>
                <p style="margin: 0;">• الصافي المتبقي = (إجمالي الدخل) - (مصروفات الخزينة الفعلية).</p>
            </div>

            <div class="financial-summary-card">
                <div class="summary-card-header">
                    <i class="fas fa-file-invoice-dollar text-primary"></i> ملخص حركة الخزينة والكاش
                </div>
                <div class="summary-card-rows">
                    <div class="summary-row expense">
                        <span class="row-title">مصروفات الخزينة</span>
                        <span class="row-dots"></span>
                        <span class="row-val font-mono"><?php echo number_format($total, 2); ?> ج.م</span>
                    </div>
                    <div class="summary-row cash">
                        <span class="row-title">مصاريف الكاش (المحفظة)</span>
                        <span class="row-dots"></span>
                        <span class="row-val font-mono"><?php echo number_format($cash_total, 2); ?> ج.م</span>
                    </div>
                    <div class="summary-row income">
                        <span class="row-title">إجمالي الدخل</span>
                        <span class="row-dots"></span>
                        <span class="row-val font-mono"><?php echo number_format($income_total, 2); ?> ج.م</span>
                    </div>
                    <div class="summary-row net-balance">
                        <span class="row-title">الصافي المتبقي في الخزينة</span>
                        <span class="row-dots"></span>
                        <span class="row-val font-mono"><?php echo number_format($remaining_balance, 2); ?> ج.م</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- توقيعات الاعتماد -->
        <div class="print-signatures-wrap">
            <div class="sig-block">
                <span class="sig-title">مسؤول الخزينة والعهدة</span>
                <div class="sig-space"></div>
            </div>
            <div class="sig-block">
                <span class="sig-title">المراجع المالي</span>
                <div class="sig-space"></div>
            </div>
            <div class="sig-block">
                <span class="sig-title">اعتماد الإدارة</span>
                <div class="sig-space"></div>
            </div>
        </div>

    </div>

    <!-- أزرار الإجراءات السفلية (لا تظهر عند الطباعة) -->
    <div class="no-print" style="margin-top: 24px; text-align: center; display: flex; justify-content: center; gap: 14px;">
        <button onclick="window.print()" class="btn btn-primary" style="padding: 10px 28px; font-weight: 700; font-size: 1rem; border-radius: 8px;">
            <i class="fas fa-print"></i> طباعة الكشف الآن
        </button>
        <a href="daily_expenses_index.php" class="btn btn-secondary" style="padding: 10px 24px; font-weight: 600; font-size: 1rem; border-radius: 8px;">
            <i class="fas fa-arrow-right"></i> رجوع للمصاريف اليومية
        </a>
    </div>
</div>

<?php require_once __DIR__ . '/../footer.php'; ?>
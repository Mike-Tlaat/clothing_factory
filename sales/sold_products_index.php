<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$errors = [];

try {
    $period = $_GET['period'] ?? '';
    $is_all = ($period === 'all');

    if ($is_all) {
        $query = "
            SELECT i.*, COUNT(sp.id) as product_count
            FROM client_invoices i
            LEFT JOIN sold_products sp ON i.id = sp.invoice_id
            GROUP BY i.id
            ORDER BY i.id DESC
        ";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $start_date = !empty($invoices) ? min(array_column($invoices, 'sale_date')) : date('Y-01-01');
        $end_date = !empty($invoices) ? max(array_column($invoices, 'sale_date')) : date('Y-m-d');
    } else {
        $start_date = !empty($_GET['start_date']) ? date('Y-m-d', strtotime($_GET['start_date'])) : date('Y-m-01');
        $end_date = !empty($_GET['end_date']) ? date('Y-m-d', strtotime($_GET['end_date'])) : date('Y-m-t', strtotime($start_date));

        if (strtotime($end_date) < strtotime($start_date)) {
            $end_date = $start_date;
        }

        $query = "
            SELECT i.*, COUNT(sp.id) as product_count
            FROM client_invoices i
            LEFT JOIN sold_products sp ON i.id = sp.invoice_id
            WHERE i.sale_date BETWEEN ? AND ?
            GROUP BY i.id
            ORDER BY i.id DESC
        ";
        $stmt = $db->prepare($query);
        $stmt->execute([$start_date, $end_date]);
        $invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // معالجة الحذف
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_invoice_id'])) {
        $delete_id = intval($_POST['delete_invoice_id']);
        $db->beginTransaction();
        try {
            $stmt = $db->prepare("DELETE FROM sold_products WHERE invoice_id = ?");
            $stmt->execute([$delete_id]);
            $stmt = $db->prepare("DELETE FROM client_invoices WHERE id = ?");
            $stmt->execute([$delete_id]);
            $db->commit();
            $redirect_url = "sold_products_index.php?start_date=" . urlencode($start_date) . "&end_date=" . urlencode($end_date);
            if ($is_all) {
                $redirect_url .= "&period=all";
            }
            header("Location: " . $redirect_url);
            exit;
        } catch (Exception $e) {
            $db->rollBack();
            file_put_contents(__DIR__ . '/../debug.log', "خطأ أثناء الحذف في sold_products_index.php: " . $e->getMessage() . "\n", FILE_APPEND);
            $errors[] = 'حدث خطأ أثناء حذف الفاتورة.';
        }
    }

    // حساب إجماليات الفترة
    $total_sales_sum = 0;
    $total_discounts_sum = 0;
    $total_net_sum = 0;
    foreach ($invoices as $inv) {
        $total_sales_sum += floatval($inv['total_amount'] ?? 0);
        $total_discounts_sum += floatval($inv['discount_amount'] ?? 0);
        $total_net_sum += floatval($inv['grand_total'] ?? 0);
    }

    $invoice_count = count($invoices);
    $avg_invoice = $invoice_count > 0 ? ($total_net_sum / $invoice_count) : 0;
    $discount_pct = $total_sales_sum > 0 ? round(($total_discounts_sum / $total_sales_sum) * 100, 1) : 0;

    // تواريخ الاختصارات السريعة
    $today_str = date('Y-m-d');
    $this_month_start = date('Y-m-01');
    $this_month_end = date('Y-m-t');
    $last_month_start = date('Y-m-01', strtotime('first day of last month'));
    $last_month_end = date('Y-m-t', strtotime('last day of last month'));
    $week_start = date('Y-m-d', strtotime('-6 days'));

    $active_preset = '';
    if ($is_all) {
        $active_preset = 'all';
    } elseif ($start_date === $today_str && $end_date === $today_str) {
        $active_preset = 'today';
    } elseif ($start_date === $week_start && $end_date === $today_str) {
        $active_preset = 'week';
    } elseif ($start_date === $this_month_start && $end_date === $this_month_end) {
        $active_preset = 'this_month';
    } elseif ($start_date === $last_month_start && $end_date === $last_month_end) {
        $active_preset = 'last_month';
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في sold_products_index.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء جلب البيانات.';
}
?>

<style>
/* =========================================================================
   تنسيقات مخصصة لصفحة فواتير المبيعات العامة وشريط الفلترة الموحد
   ========================================================================= */
.sold-products-index-page {
    max-width: 1400px;
    margin: 0 auto;
}

/* بطاقة شريط الفلترة المتكاملة */
.invoices-filter-toolbar {
    background: var(--bg-surface, #ffffff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: var(--radius-lg, 14px);
    padding: 16px 20px;
    margin-bottom: 24px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
}

/* منع الـ helper النصي التلقائي من التأثير على شريط التاريخ */
.invoices-filter-toolbar .date-input-helper {
    display: none !important;
}

/* شريط التبويبات السريعة العلوي */
.toolbar-top-strip {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
}

.presets-container {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.presets-label {
    font-size: 0.85rem;
    font-weight: 700;
    color: var(--text-secondary, #64748b);
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.presets-label i {
    color: var(--primary, #0284c7);
}

.presets-chips {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}

.chip-item {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 14px;
    font-size: 0.82rem;
    font-weight: 600;
    border-radius: 20px;
    background: var(--bg-subtle, #f8fafc);
    border: 1px solid var(--border-color, #e2e8f0);
    color: var(--text-secondary, #475569);
    text-decoration: none;
    transition: all 0.18s ease-in-out;
    cursor: pointer;
    user-select: none;
}

.chip-item:hover {
    background: var(--primary-light, #e0f2fe);
    color: var(--primary, #0284c7);
    border-color: var(--primary, #0284c7);
}

.chip-item.active {
    background: var(--primary, #0284c7);
    color: var(--primary-contrast);
    border-color: var(--primary, #0284c7);
    box-shadow: 0 2px 8px rgba(2, 132, 199, 0.35);
    font-weight: 700;
}

.period-badge-display {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: var(--bg-subtle, #f1f5f9);
    padding: 6px 14px;
    border-radius: 20px;
    border: 1px solid var(--border-color, #e2e8f0);
    font-size: 0.82rem;
    color: var(--text-primary, #1e293b);
}

.period-badge-display strong {
    color: var(--primary, #0284c7);
    font-weight: 700;
}

/* فاصل خفيف */
.toolbar-divider {
    height: 1px;
    background: var(--border-color-subtle, #f1f5f9);
    margin: 14px 0;
}

/* سطر الحقول والتحكم السفلي */
.toolbar-controls-strip {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 14px;
}

/* نموذج التصفية المباشر - ضمان عدم تأثره بستايلات main form العادية */
.invoices-filter-toolbar form.date-filter-inline {
    display: inline-flex !important;
    flex-direction: row !important;
    align-items: center !important;
    gap: 10px !important;
    flex-wrap: wrap !important;
    margin: 0 !important;
    padding: 0 !important;
    background: transparent !important;
    border: none !important;
    box-shadow: none !important;
    max-width: none !important;
    width: auto !important;
}

.date-picker-group {
    display: inline-flex;
    align-items: center;
    background: var(--bg-surface, #ffffff);
    border: 1px solid var(--border-color, #cbd5e1);
    border-radius: 8px;
    padding: 0 10px;
    height: 38px;
    gap: 8px;
    transition: border-color 0.2s, box-shadow 0.2s;
}

.date-picker-group:focus-within {
    border-color: var(--primary, #0284c7);
    box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.15);
}

.date-picker-group .input-addon-label {
    font-size: 0.8rem;
    font-weight: 700;
    color: var(--text-secondary, #64748b);
    display: inline-flex;
    align-items: center;
    gap: 5px;
    white-space: nowrap;
}

.date-picker-group .input-addon-label i {
    color: var(--primary, #0284c7);
}

.date-picker-group input[type="date"] {
    border: none !important;
    background: transparent !important;
    box-shadow: none !important;
    height: 34px !important;
    padding: 0 !important;
    font-size: 0.85rem !important;
    font-weight: 600 !important;
    color: var(--text-primary, #1e293b) !important;
    outline: none !important;
    width: 130px !important;
    cursor: pointer;
}

.btn-filter-submit {
    height: 38px;
    padding: 0 16px;
    border-radius: 8px;
    font-size: 0.85rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    white-space: nowrap;
}

.btn-reset-filter {
    height: 38px;
    width: 38px;
    padding: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
}

/* صندوق البحث الفوري المدمج */
.toolbar-search-box {
    flex: 1;
    max-width: 360px;
    min-width: 250px;
    position: relative;
    display: flex;
    align-items: center;
}

.toolbar-search-box input {
    height: 38px;
    width: 100%;
    border: 1px solid var(--border-color, #cbd5e1);
    border-radius: 8px;
    padding: 0 36px 0 12px;
    font-size: 0.85rem;
    background: var(--bg-surface, #ffffff);
    color: var(--text-primary, #1e293b);
    transition: border-color 0.2s, box-shadow 0.2s;
    box-sizing: border-box;
}

.toolbar-search-box input:focus {
    border-color: var(--primary, #0284c7);
    outline: none;
    box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.15);
}

.toolbar-search-box .search-icon {
    position: absolute;
    right: 12px;
    color: var(--text-muted, #94a3b8);
    pointer-events: none;
    font-size: 0.85rem;
}

.toolbar-search-box .search-count-pill {
    position: absolute;
    left: 8px;
    font-size: 0.72rem;
    font-weight: 700;
    background: var(--primary-light, #e0f2fe);
    color: var(--primary, #0284c7);
    padding: 2px 8px;
    border-radius: 12px;
    pointer-events: none;
}

/* استجابة الموبايل */
@media (max-width: 768px) {
    .invoices-filter-toolbar {
        padding: 14px;
    }
    .toolbar-top-strip,
    .toolbar-controls-strip {
        flex-direction: column;
        align-items: stretch;
    }
    .presets-container {
        flex-direction: column;
        align-items: flex-start;
    }
    .invoices-filter-toolbar form.date-filter-inline {
        flex-direction: column !important;
        width: 100% !important;
    }
    .date-picker-group {
        width: 100%;
        justify-content: space-between;
    }
    .date-picker-group input[type="date"] {
        width: 100% !important;
    }
    .btn-filter-submit {
        width: 100%;
        justify-content: center;
    }
    .toolbar-search-box {
        max-width: 100%;
        width: 100%;
    }
}
</style>

<main class="settings-container sold-products-index-page">
    <header class="page-header">
        <div class="page-header-content">
            <h1><i class="fas fa-file-invoice-dollar text-primary"></i> فواتير المبيعات العامة</h1>
            <p class="subtitle">متابعة وإدارة فواتير المبيعات وحركات البيع المباشر ومراجعة حسابات الفترة</p>
        </div>
        <div class="page-actions">
            <a href="sold_products_add.php" class="btn btn-primary">
                <i class="fas fa-plus-circle"></i> إنشاء فاتورة جديدة
            </a>
            <a href="sold_products_private_index.php" class="btn btn-secondary">
                <i class="fas fa-user-shield"></i> بوابة العملاء الخاصين
            </a>
        </div>
    </header>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-triangle"></i>
            <div>
                <?php foreach ($errors as $error): ?>
                    <p class="mb-1"><?php echo htmlspecialchars($error); ?></p>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- بطاقات المؤشرات المالية للفترة -->
    <div class="stats-grid mb-4">
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-wallet"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">صافي مبيعات الفترة</span>
                <span class="stat-value"><?php echo number_format($total_net_sum, 2); ?> <small style="font-size: 0.6em;">ج.م</small></span>
                <span class="stat-hint text-muted">إجمالي المبيعات قبل الخصم: <?php echo number_format($total_sales_sum, 2); ?> ج.م</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon warning">
                <i class="fas fa-file-invoice"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">عدد الفواتير الصادرة</span>
                <span class="stat-value"><?php echo $invoice_count; ?> <small style="font-size: 0.6em;">فاتورة</small></span>
                <span class="stat-hint text-muted">متوسط الفاتورة: <?php echo number_format($avg_invoice, 2); ?> ج.م</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon danger">
                <i class="fas fa-tags"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">إجمالي الخصومات الممنوحة</span>
                <span class="stat-value"><?php echo number_format($total_discounts_sum, 2); ?> <small style="font-size: 0.6em;">ج.م</small></span>
                <span class="stat-hint text-muted">نسبة الخصم: <?php echo $discount_pct; ?>% من المبيعات</span>
            </div>
        </div>
    </div>

    <!-- شريط الفلترة والبحث الموحد والأنيق -->
    <section class="invoices-filter-toolbar">
        <!-- السطر العلوي: أزرار الاختيار السريع + الشارة الزمنية -->
        <div class="toolbar-top-strip">
            <div class="presets-container">
                <span class="presets-label"><i class="fas fa-clock"></i> اختر الفترة:</span>
                <div class="presets-chips">
                    <a href="sold_products_index.php?start_date=<?php echo $today_str; ?>&end_date=<?php echo $today_str; ?>" 
                       class="chip-item <?php echo ($active_preset === 'today') ? 'active' : ''; ?>">
                        <i class="fas fa-calendar-day"></i> اليوم
                    </a>
                    <a href="sold_products_index.php?start_date=<?php echo $week_start; ?>&end_date=<?php echo $today_str; ?>" 
                       class="chip-item <?php echo ($active_preset === 'week') ? 'active' : ''; ?>">
                        <i class="fas fa-calendar-week"></i> آخر 7 أيام
                    </a>
                    <a href="sold_products_index.php?start_date=<?php echo $this_month_start; ?>&end_date=<?php echo $this_month_end; ?>" 
                       class="chip-item <?php echo ($active_preset === 'this_month') ? 'active' : ''; ?>">
                        <i class="fas fa-calendar-alt"></i> هذا الشهر
                    </a>
                    <a href="sold_products_index.php?start_date=<?php echo $last_month_start; ?>&end_date=<?php echo $last_month_end; ?>" 
                       class="chip-item <?php echo ($active_preset === 'last_month') ? 'active' : ''; ?>">
                        <i class="fas fa-history"></i> الشهر الماضي
                    </a>
                    <a href="sold_products_index.php?period=all" 
                       class="chip-item <?php echo ($active_preset === 'all') ? 'active' : ''; ?>">
                        <i class="fas fa-globe"></i> كل الفترات
                    </a>
                </div>
            </div>

            <div class="period-badge-display">
                <i class="far fa-calendar-check text-primary"></i>
                <span>الفترة الحالية:</span>
                <strong>
                    <?php if ($is_all): ?>
                        جميع الفترات المسجلة
                    <?php else: ?>
                        من <?php echo htmlspecialchars($start_date); ?> إلى <?php echo htmlspecialchars($end_date); ?>
                    <?php endif; ?>
                </strong>
            </div>
        </div>

        <div class="toolbar-divider"></div>

        <!-- السطر السفلي: اختيار التواريخ + البحث الفوري -->
        <div class="toolbar-controls-strip">
            <form method="GET" action="sold_products_index.php" class="filter-form inline-form date-filter-inline">
                <div class="date-picker-group">
                    <span class="input-addon-label"><i class="fas fa-calendar-alt"></i> من</span>
                    <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>" required>
                </div>

                <div class="date-picker-group">
                    <span class="input-addon-label"><i class="fas fa-calendar-check"></i> إلى</span>
                    <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>" required>
                </div>

                <button type="submit" class="btn btn-primary btn-filter-submit" title="تطبيق التصفية على هذه الفترة">
                    <i class="fas fa-filter"></i> تطبيق التصفية
                </button>

                <?php if (!empty($_GET['start_date']) || !empty($_GET['end_date']) || $is_all): ?>
                    <a href="sold_products_index.php" class="btn btn-secondary btn-reset-filter" title="إعادة الضبط للشهر الحالي">
                        <i class="fas fa-undo"></i>
                    </a>
                <?php endif; ?>
            </form>

            <div class="toolbar-search-box">
                <i class="fas fa-search search-icon"></i>
                <input type="text" id="invoice_search" placeholder="بحث سريع في فواتير الفترة (العميل، الهاتف، المبلغ)..." oninput="filterInvoices()" autocomplete="off">
                <span id="search_count_indicator" class="search-count-pill" style="display: none;"></span>
            </div>
        </div>
    </section>

    <!-- جدول الفواتير -->
    <section class="card mb-4">
        <div class="card-header-flex">
            <h2 class="title">
                <i class="fas fa-list-alt"></i> جدول فواتير الفترة
            </h2>
            <div class="card-header-badges">
                <span class="badge badge-info" id="total_invoices_badge">
                    <i class="fas fa-file-invoice"></i> إجمالي: <?php echo $invoice_count; ?> فاتورة
                </span>
            </div>
        </div>

        <div class="table-wrap">
            <table class="data-table" id="invoices_table">
                <thead>
                    <tr>
                        <th style="width: 50px; text-align: center;"><i class="fas fa-hashtag"></i></th>
                        <th><i class="fas fa-user"></i> اسم العميل</th>
                        <th><i class="fas fa-phone"></i> رقم الهاتف</th>
                        <th style="text-align: center;"><i class="fas fa-boxes"></i> عدد الأصناف</th>
                        <th><i class="fas fa-money-bill-wave"></i> الإجمالي</th>
                        <th><i class="fas fa-tag"></i> الخصم</th>
                        <th><i class="fas fa-wallet"></i> الصافي النهائي</th>
                        <th><i class="far fa-calendar-alt"></i> التاريخ</th>
                        <th style="width: 170px; text-align: center;"><i class="fas fa-cogs"></i> الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($invoices)): ?>
                        <tr id="empty_row">
                            <td colspan="9" style="text-align: center; padding: 48px 16px; color: var(--text-muted);">
                                <i class="fas fa-receipt fa-3x" style="opacity: 0.25; margin-bottom: 12px; display: block;"></i>
                                <span style="font-size: 1.05rem; font-weight: 600;">لا توجد فواتير مبيعات مسجلة في هذه الفترة الزمنية.</span>
                                <div style="margin-top: 10px;">
                                    <a href="sold_products_add.php" class="btn btn-sm btn-primary">
                                        <i class="fas fa-plus"></i> إنشاء فاتورة الآن
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php $row_number = 1; ?>
                        <?php foreach ($invoices as $invoice): ?>
                            <tr class="invoice-data-row">
                                <td style="text-align: center; font-weight: 700; color: var(--text-muted);"><?php echo $row_number++; ?></td>
                                <td style="font-weight: 700; color: var(--text-primary);">
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        <i class="fas fa-user-circle text-muted" style="font-size: 1.1em;"></i>
                                        <span><?php echo htmlspecialchars($invoice['client_name']); ?></span>
                                    </div>
                                </td>
                                <td>
                                    <?php if (!empty($invoice['client_phone'])): ?>
                                        <a href="tel:<?php echo htmlspecialchars($invoice['client_phone']); ?>" class="text-secondary" style="direction: ltr; display: inline-flex; align-items: center; gap: 6px; font-weight: 500;">
                                            <i class="fas fa-phone-alt text-muted" style="font-size: 0.85em;"></i>
                                            <span><?php echo htmlspecialchars($invoice['client_phone']); ?></span>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center;">
                                    <span class="badge badge-info">
                                        <i class="fas fa-layer-group"></i> <?php echo htmlspecialchars($invoice['product_count']); ?> أصناف
                                    </span>
                                </td>
                                <td><?php echo number_format($invoice['total_amount'], 2); ?> ج.م</td>
                                <td>
                                    <?php if (floatval($invoice['discount_amount']) > 0): ?>
                                        <span class="text-danger" style="font-weight: 700;">-<?php echo number_format($invoice['discount_amount'], 2); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">0.00</span>
                                    <?php endif; ?>
                                </td>
                                <td style="font-weight: 800; color: var(--success, #16a34a); font-size: 1.05rem;">
                                    <?php echo number_format($invoice['grand_total'], 2); ?> ج.م
                                </td>
                                <td style="white-space: nowrap;">
                                    <span style="display: inline-flex; align-items: center; gap: 6px;">
                                        <i class="far fa-calendar-alt text-muted"></i>
                                        <?php echo htmlspecialchars($invoice['sale_date']); ?>
                                    </span>
                                </td>
                                <td>
                                    <div style="display: flex; gap: 6px; justify-content: center; align-items: center; flex-wrap: nowrap;">
                                        <a href="sold_products_print_single.php?id=<?php echo urlencode($invoice['id']); ?>" class="btn btn-sm btn-secondary" title="عرض وطباعة الفاتورة">
                                            <i class="fas fa-print"></i>
                                        </a>
                                        <a href="sold_products_edit.php?id=<?php echo urlencode($invoice['id']); ?>" class="btn btn-sm btn-primary" title="تعديل الفاتورة">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <form method="POST" style="display:inline; margin:0;" onsubmit="return confirm('هل أنت متأكد تماماً من حذف هذه الفاتورة؟ سيتم حذف جميع بنودها المرتبطة.');">
                                            <input type="hidden" name="delete_invoice_id" value="<?php echo $invoice['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-danger" title="حذف الفاتورة">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="no_match_row" style="display: none;">
                            <td colspan="9" style="text-align: center; padding: 36px 16px; color: var(--text-muted);">
                                <i class="fas fa-search fa-2x" style="opacity: 0.3; margin-bottom: 8px; display: block;"></i>
                                لا توجد فواتير مطابقة لكلمة البحث الحالية.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<script src="<?php echo $ASSET_BASE; ?>js/sold_products_index.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>
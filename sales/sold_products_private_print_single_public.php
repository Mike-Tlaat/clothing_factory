<?php
// صفحة عرض فقط (View Only) لفاتورة عميل خاص عبر رابط مشاركة.
// عمدًا لا تستخدم header.php/auth.php: لا جلسة إدارية، لا قائمة إدارة، ولا أي إجراء تعديل.
require_once __DIR__ . '/../config.php';
$ASSET_BASE = '../';

// عرض فقط: أي طلب غير GET/HEAD مرفوض على مستوى السيرفر
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit('Method Not Allowed');
}
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Robots-Tag: noindex, nofollow');

$errors = [];
try {
    $token = trim($_GET['token'] ?? '');
    $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
    if ($id <= 0 || $token === '' || !preg_match('/^[A-Za-z0-9]{16,64}$/', $token)) {
        throw new Exception('الرابط غير صالح.');
    }

    $stmt = $db->prepare(
        "SELECT i.*, c.name, c.phone, s.factory_name, s.logo
         FROM special_invoices i
         JOIN special_clients c ON c.id = i.client_id
         JOIN special_client_share_tokens sct ON sct.client_id = i.client_id AND sct.token = ?
         JOIN settings s ON s.id = 1
         WHERE i.id = ?
         LIMIT 1"
    );
    $stmt->execute([$token, $id]);
    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$invoice) {
        throw new Exception('الرابط غير صالح أو الفاتورة غير متاحة.');
    }

    $stmt = $db->prepare("SELECT product_name, product_code, sack_dozens, sacks, pieces, quantity, unit_price, total FROM special_sold_products WHERE invoice_id = ?");
    $stmt->execute([$id]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $total_sacks = 0;
    $qitma_count = 0;
    $total_pieces_sum = 0;
    foreach ($items as $item) {
        $total_sacks += intval($item['sacks'] ?? 0);
        $total_pieces_sum += intval($item['quantity'] ?? 0);
        if (intval($item['pieces'] ?? 0) > 0) {
            $qitma_count++;
        }
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في sold_products_private_print_single_public.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء جلب البيانات.';
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex,nofollow">
<title>فاتورة - <?php echo htmlspecialchars($invoice['factory_name'] ?? getFactoryName()); ?></title>
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
<link rel="stylesheet" href="<?php echo $ASSET_BASE; ?>style.css">
<link rel="stylesheet" href="<?php echo $ASSET_BASE; ?>assets/css/print.css">
<style>
  @media print {
    body {
      background: #ffffff !important;
      color: #000000 !important;
      padding: 0 !important;
      margin: 0 !important;
    }
    .no-print, .actions {
      display: none !important;
    }
    .invoice-print-view {
      max-width: 100% !important;
      width: 100% !important;
      padding: 0 !important;
      margin: 0 auto !important;
      display: flex !important;
      flex-direction: column !important;
      align-items: center !important;
    }
    .invoice-sheet {
      box-shadow: none !important;
      border: 1px solid #cbd5e1 !important;
      padding: 24px 28px !important;
      width: 100% !important;
      max-width: 100% !important;
      margin: 0 auto !important;
    }
  }

  .invoice-print-view {
    max-width: 1140px;
    width: 100%;
    margin-left: auto !important;
    margin-right: auto !important;
    padding: 20px 16px;
    display: flex;
    flex-direction: column;
    align-items: center;
    box-sizing: border-box;
  }

  .invoice-print-view > .actions {
    width: 100%;
    max-width: 1140px;
    margin-left: auto !important;
    margin-right: auto !important;
    box-sizing: border-box;
  }

  .invoice-sheet {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 32px 36px;
    box-shadow: var(--shadow-sm, 0 1px 3px rgba(0, 0, 0, 0.08));
    color: #0f172a;
    box-sizing: border-box;
    width: 100%;
    max-width: 1140px;
    margin-left: auto !important;
    margin-right: auto !important;
    direction: rtl;
    text-align: right;
    overflow: visible !important;
    overflow-x: visible !important;
    overflow-y: visible !important;
    scrollbar-width: none !important;
  }

  .invoice-sheet .table-wrap,
  .invoice-sheet .table-container,
  .invoice-sheet table {
    overflow: visible !important;
    overflow-x: visible !important;
    overflow-y: visible !important;
    max-width: none !important;
    scrollbar-width: none !important;
  }

  .invoice-sheet::-webkit-scrollbar,
  .invoice-sheet *::-webkit-scrollbar {
    display: none !important;
    width: 0 !important;
    height: 0 !important;
  }

  /* الصافي المطلوب: لون صلب واضح بدون أي تدرج */
  .invoice-net-total-box {
    background: #f8fafc !important;
    background-image: none !important;
    border: 2px solid #0f172a !important;
    border-radius: 8px !important;
    padding: 12px 18px !important;
    display: flex !important;
    justify-content: space-between !important;
    align-items: center !important;
    margin-top: 12px !important;
    box-shadow: none !important;
  }

  .invoice-net-total-box::before {
    display: none !important;
  }

  .invoice-net-total-box .net-label {
    color: #0f172a !important;
    font-size: 1.1rem !important;
    font-weight: 800 !important;
  }

  .invoice-net-total-box .net-value {
    color: #0f172a !important;
    font-size: 1.4rem !important;
    font-weight: 900 !important;
    font-family: 'Segoe UI', Tahoma, Consolas, monospace !important;
    direction: ltr !important;
    display: inline-block !important;
  }

  /* ضمان صحة اتجاه وعرض النصوص العربية والإنجليزية والأرقام */
  .bidi-text {
    unicode-bidi: isolate !important;
    display: inline-block !important;
  }
  .ltr-text {
    direction: ltr !important;
    unicode-bidi: isolate !important;
    display: inline-block !important;
  }
</style>
<script>
(function(){
  try {
    var t = localStorage.getItem('saratex-theme-name') || localStorage.getItem('sara_theme') || 'default';
    var m = localStorage.getItem('saratex-theme') || localStorage.getItem('sara_mode') || 'light';
    document.documentElement.setAttribute('data-theme', t);
    document.documentElement.setAttribute('data-mode', m);
    document.documentElement.setAttribute('data-theme-name', t);
    document.documentElement.style.colorScheme = m;
    if (m === 'dark' && t === 'default') {
      document.documentElement.setAttribute('data-theme', 'dark');
    }
  } catch (e) {}
})();
</script>
<script src="<?php echo $ASSET_BASE; ?>assets/js/core/theme.js?v=<?php echo time(); ?>" defer></script>
</head>
<body style="background-color: var(--bg-app); min-height: 100vh; padding: 20px 10px;">
<main class="settings-container invoice-print-view">
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger mb-4" style="max-width: 600px; margin: 40px auto;">
            <i class="fas fa-exclamation-triangle"></i>
            <p><?php echo htmlspecialchars($errors[0]); ?></p>
        </div>
    <?php else: ?>
        <!-- شريط الإجراءات العلوي -->
        <div class="actions no-print no-capture" style="display: flex; justify-content: flex-start; gap: 8px; margin-bottom: 20px; padding: 12px 18px; background: var(--bg-surface, #fff); border: 1px solid var(--border-color, #e2e8f0); border-radius: var(--radius-md, 8px); box-shadow: var(--shadow-xs);">
            <button onclick="window.print()" class="btn btn-primary">
                <i class="fas fa-print"></i> طباعة الفاتورة
            </button>
            <button type="button" id="download_image" class="btn btn-secondary">
                <i class="fas fa-image"></i> تنزيل كصورة بالعرض
            </button>
            <button type="button" id="share_image" class="btn btn-secondary">
                <i class="fas fa-share-alt"></i> مشاركة الفاتورة
            </button>
        </div>

        <!-- ورقة الفاتورة الرسمية -->
        <div class="invoice-sheet">
            <!-- رأس الفاتورة الرسمية -->
            <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 2.5px solid var(--primary, #0284c7); padding-bottom: 18px; margin-bottom: 20px;">
                <div style="display: flex; align-items: center; gap: 16px;">
                    <?php $logoUrl = getFactoryLogoUrl($ASSET_BASE); ?>
                    <?php if (!empty($logoUrl)): ?>
                        <img src="<?php echo htmlspecialchars($logoUrl); ?>" alt="شعار المصنع" style="max-height: 65px; max-width: 140px; object-fit: contain;">
                    <?php else: ?>
                        <i class="fas fa-industry fa-3x" style="color: var(--primary, #0284c7);"></i>
                    <?php endif; ?>
                    <div>
                        <h1 style="margin: 0; font-size: 1.6rem; font-weight: 900; color: #1e293b;">
                            <bdi class="bidi-text"><?php echo htmlspecialchars($invoice['factory_name'] ?? 'مصنع الملابس'); ?></bdi>
                        </h1>
                        <p style="margin: 4px 0 0 0; color: #64748b; font-size: 0.9rem; font-weight: 600;">فاتورة مبيعات خاصة معتمدة</p>
                    </div>
                </div>
                <div style="text-align: left;">
                    <div style="background: var(--primary-light, #e0f2fe); color: var(--primary, #0284c7); border: 1px solid #bae6fd; padding: 6px 16px; border-radius: 20px; font-weight: 800; font-size: 1rem; display: inline-block;">
                        فاتورة خاصة رقم <span class="ltr-text" dir="ltr">#<?php echo htmlspecialchars($invoice['id']); ?></span>
                    </div>
                    <p style="margin: 6px 0 0 0; color: #64748b; font-size: 0.85rem; font-weight: 600;">
                        <i class="far fa-calendar-alt"></i> التاريخ: <span class="ltr-text" dir="ltr"><?php echo htmlspecialchars($invoice['sale_date']); ?></span>
                    </p>
                </div>
            </div>

            <!-- بطاقة بيانات العميل -->
            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px 20px; margin-bottom: 20px; display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px;">
                <div>
                    <span style="font-size: 0.8rem; color: #64748b; display: block; margin-bottom: 2px;">العميل المكرم:</span>
                    <strong style="font-size: 1.1rem; color: #0f172a;">
                        <bdi class="bidi-text"><?php echo htmlspecialchars($invoice['name']); ?></bdi>
                    </strong>
                </div>
                <div>
                    <span style="font-size: 0.8rem; color: #64748b; display: block; margin-bottom: 2px;">رقم الهاتف:</span>
                    <strong style="font-size: 1.05rem; color: #0f172a;">
                        <span class="ltr-text" dir="ltr"><?php echo htmlspecialchars($invoice['phone'] ?: 'غير مسجل'); ?></span>
                    </strong>
                </div>
                <div>
                    <span style="font-size: 0.8rem; color: #64748b; display: block; margin-bottom: 2px;">تاريخ الإصدار:</span>
                    <strong style="font-size: 1.05rem; color: #0f172a;">
                        <span class="ltr-text" dir="ltr"><?php echo htmlspecialchars($invoice['sale_date']); ?></span>
                    </strong>
                </div>
            </div>

            <!-- جدول تفاصيل المنتجات -->
            <div class="table-wrap invoice-table-wrap mb-4" style="border: 1px solid #cbd5e1; border-radius: 8px; overflow: hidden;">
                <table class="data-table" style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="background: #f1f5f9; color: #334155;">
                            <th style="width: 40px; text-align: center; padding: 9px 8px;">م</th>
                            <th style="text-align: right; padding: 9px 8px;">اسم الصنف / الموديل</th>
                            <th style="text-align: center; padding: 9px 8px;">عدد الشكاير</th>
                            <th style="text-align: center; padding: 9px 8px;">دستة / شكارة</th>
                            <th style="text-align: center; padding: 9px 8px;">قطع مفردة</th>
                            <th style="text-align: center; padding: 9px 8px;">إجمالي القطع</th>
                            <th style="text-align: right; padding: 9px 8px;">سعر القطعة</th>
                            <th style="text-align: right; padding: 9px 8px;">إجمالي الصنف</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $index => $item): ?>
                            <tr>
                                <td style="text-align: center; font-weight: 700; color: #64748b; padding: 9px 8px;"><?php echo $index + 1; ?></td>
                                <td style="padding: 9px 8px;">
                                    <strong style="color: #1e293b;">
                                        <bdi class="bidi-text"><?php echo htmlspecialchars($item['product_name']); ?></bdi>
                                    </strong>
                                    <?php if (!empty($item['product_code'])): ?>
                                        <span style="font-size: 0.78rem; color: #475569; background: #e2e8f0; padding: 2px 6px; border-radius: 4px; margin-right: 6px; font-weight: 600;">
                                            كود: <span class="ltr-text" dir="ltr"><?php echo htmlspecialchars($item['product_code']); ?></span>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center; font-weight: 600; padding: 9px 8px;"><?php echo htmlspecialchars($item['sacks'] ?? 0); ?></td>
                                <td style="text-align: center; color: #475569; padding: 9px 8px;"><?php echo htmlspecialchars($item['sack_dozens'] ?? 0); ?></td>
                                <td style="text-align: center; color: #475569; padding: 9px 8px;"><?php echo htmlspecialchars($item['pieces'] ?? 0); ?></td>
                                <td style="text-align: center; font-weight: 800; background: #fafafa; padding: 9px 8px;">
                                    <span class="ltr-text" dir="ltr"><?php echo number_format($item['quantity'] ?? 0); ?></span>
                                </td>
                                <td style="text-align: right; padding: 9px 8px;">
                                    <span class="ltr-text" dir="ltr"><?php echo number_format($item['unit_price'], 2); ?></span> ج.م
                                </td>
                                <td style="text-align: right; font-weight: 800; color: #0f172a; padding: 9px 8px;">
                                    <span class="ltr-text" dir="ltr"><?php echo number_format($item['total'], 2); ?></span> ج.م
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- ملخص الكميات والتسوية المالية -->
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; align-items: start; margin-top: 20px;">
                <!-- كميات الشكاير والقطع -->
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px 18px;">
                    <h4 style="margin: 0 0 10px 0; font-size: 0.95rem; color: #475569; display: flex; align-items: center; gap: 6px; font-weight: 800;">
                        <i class="fas fa-boxes text-primary"></i> إجمالي كميات الإرسالية
                    </h4>
                    <div style="display: flex; justify-content: space-between; padding: 5px 0; border-bottom: 1px dashed #e2e8f0;">
                        <span style="color: #64748b;">إجمالي عدد الشكاير:</span>
                        <strong><?php echo number_format($total_sacks); ?> شكارة</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; padding: 5px 0; border-bottom: 1px dashed #e2e8f0;">
                        <span style="color: #64748b;">إجمالي عدد القطع:</span>
                        <strong><?php echo number_format($total_pieces_sum); ?> قطعة</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; padding: 5px 0;">
                        <span style="color: #64748b;">أصناف تحتوي قطع قطم:</span>
                        <strong><?php echo number_format($qitma_count); ?></strong>
                    </div>
                </div>

                <!-- الحسابات المالية والصافي المطلوب -->
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px 18px;">
                    <div style="display: flex; justify-content: space-between; padding: 5px 0; border-bottom: 1px dashed #e2e8f0;">
                        <span style="color: #64748b;">إجمالي البضاعة:</span>
                        <strong><?php echo number_format($invoice['total_amount'], 2); ?> ج.م</strong>
                    </div>
                    <?php if (floatval($invoice['discount_amount']) > 0): ?>
                        <div style="display: flex; justify-content: space-between; padding: 5px 0; border-bottom: 1px dashed #e2e8f0; color: #dc2626;">
                            <span>الخصم الممنوح: <?php echo !empty($invoice['discount_note']) ? '(' . htmlspecialchars($invoice['discount_note']) . ')' : ''; ?></span>
                            <strong>-<?php echo number_format($invoice['discount_amount'], 2); ?> ج.م</strong>
                        </div>
                    <?php endif; ?>
                    <?php if (floatval($invoice['additional_amount']) > 0): ?>
                        <div style="display: flex; justify-content: space-between; padding: 5px 0; border-bottom: 1px dashed #e2e8f0; color: #16a34a;">
                            <span>مبالغ إضافية: <?php echo !empty($invoice['additional_amount_note']) ? '(' . htmlspecialchars($invoice['additional_amount_note']) . ')' : ''; ?></span>
                            <strong>+<?php echo number_format($invoice['additional_amount'], 2); ?> ج.م</strong>
                        </div>
                    <?php endif; ?>

                    <div class="invoice-net-total-box">
                        <span class="net-label">الصافي المطلوب:</span>
                        <span class="net-value"><?php echo number_format($invoice['grand_total'], 2); ?> ج.م</span>
                    </div>
                </div>
            </div>

            <!-- التوقيع واعتماد الإدارة -->
            <div class="print-signatures-block" style="margin-top: 36px; display: flex; justify-content: space-between;">
                <div class="print-sig-col" style="flex: 1; text-align: center;">
                    <div class="sig-title" style="font-weight: 700; color: #475569; margin-bottom: 40px;">توقيع المستلم (العميل)</div>
                    <div class="sig-line" style="border-top: 1.5px dashed #94a3b8; width: 70%; margin: 0 auto;"></div>
                </div>
                <div class="print-sig-col" style="flex: 1; text-align: center;">
                    <div class="sig-title" style="font-weight: 700; color: #475569; margin-bottom: 40px;">مسؤول المبيعات</div>
                    <div class="sig-line" style="border-top: 1.5px dashed #94a3b8; width: 70%; margin: 0 auto;"></div>
                </div>
                <div class="print-sig-col" style="flex: 1; text-align: center;">
                    <div class="sig-title" style="font-weight: 700; color: #475569; margin-bottom: 40px;">اعتماد إدارة المصنع</div>
                    <div class="sig-line" style="border-top: 1.5px dashed #94a3b8; width: 70%; margin: 0 auto;"></div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</main>

<script src="<?php echo $ASSET_BASE; ?>assets/js/html-to-image.min.js"></script>
<script src="<?php echo $ASSET_BASE; ?>assets/js/html2canvas.min.js"></script>
<script>
    window.INVOICE_CLIENT_NAME = <?php echo json_encode(trim($invoice['name'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    window.INVOICE_ID = <?php echo json_encode($invoice['id'] ?? '', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    window.INVOICE_TYPE = 'public';
</script>
<script src="<?php echo $ASSET_BASE; ?>assets/js/core/print-system.js"></script>
<script src="<?php echo $ASSET_BASE; ?>js/invoice_print_public.js?v=<?php echo time(); ?>"></script>
</body>
</html>

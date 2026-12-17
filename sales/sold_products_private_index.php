<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$errors = [];

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_client'])) {
        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        if ($name) {
            $stmt = $db->prepare("INSERT INTO special_clients (name, phone) VALUES (?, ?)");
            $stmt->execute([$name, $phone]);
            header('Location: sold_products_private_index.php');
            exit;
        }
        $errors[] = 'يرجى إدخال اسم العميل.';
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_client'])) {
        $client_id = intval($_POST['client_id'] ?? 0);
        if ($client_id > 0) {
            $stmt = $db->prepare("DELETE FROM special_clients WHERE id = ?");
            $stmt->execute([$client_id]);
            header('Location: sold_products_private_index.php');
            exit;
        }
        $errors[] = 'حدث خطأ أثناء حذف العميل.';
    }

    $clients_stmt = $db->query("
        SELECT 
            c.id, 
            c.name, 
            c.phone,
            COUNT(DISTINCT i.id) AS invoices_count,
            COALESCE(SUM(i.grand_total), 0) AS total_invoices_amount
        FROM special_clients c
        LEFT JOIN special_invoices i ON i.client_id = c.id
        GROUP BY c.id, c.name, c.phone
        ORDER BY c.id DESC
    ");
    $clients = $clients_stmt->fetchAll(PDO::FETCH_ASSOC);

    $total_clients_count = count($clients);
    $total_invoices_count = 0;
    $total_sales_amount = 0;
    foreach ($clients as $c) {
        $total_invoices_count += intval($c['invoices_count']);
        $total_sales_amount += floatval($c['total_invoices_amount']);
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في sold_products_private_index.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء جلب البيانات: ' . $e->getMessage();
}
?>

<style>
.private-kpis {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}
.private-kpi-card {
    background: var(--bg-surface, #ffffff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 12px;
    padding: 18px 20px;
    display: flex;
    align-items: center;
    gap: 16px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.05);
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.private-kpi-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
}
.kpi-icon-wrap {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.4rem;
}
.kpi-blue { background: #e0f2fe; color: #0284c7; }
.kpi-emerald { background: #dcfce7; color: #16a34a; }
.kpi-purple { background: #f3e8ff; color: #9333ea; }

.kpi-details {
    display: flex;
    flex-direction: column;
}
.kpi-label {
    font-size: 0.85rem;
    color: var(--text-muted, #64748b);
    margin-bottom: 4px;
}
.kpi-val {
    font-size: 1.35rem;
    font-weight: 800;
    color: var(--text-color, #0f172a);
}

.table-custom-row:hover {
    background: var(--hover-bg, #f8fafc);
}
.client-name-cell {
    display: flex;
    align-items: center;
    gap: 10px;
    font-weight: 700;
    color: var(--text-color, #0f172a);
    font-size: 1rem;
}
.client-avatar-badge {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: #e2e8f0;
    color: #475569;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.95rem;
    flex-shrink: 0;
}
.client-actions-group {
    display: flex;
    align-items: center;
    gap: 8px;
    justify-content: center;
}
.btn-open-file {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-weight: 600;
    padding: 6px 14px;
    font-size: 0.88rem;
    border-radius: 6px;
}
.action-icon-btn {
    width: 32px;
    height: 32px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 6px;
    border: 1px solid var(--border-color, #cbd5e1);
    background: var(--bg-surface, #ffffff);
    color: #475569;
    cursor: pointer;
    transition: all 0.15s ease;
    font-size: 0.85rem;
}
.action-icon-btn:hover {
    background: #f1f5f9;
    color: #0f172a;
    border-color: #94a3b8;
}
.action-icon-btn.btn-delete:hover {
    background: #fee2e2;
    color: #dc2626;
    border-color: #fca5a5;
}
</style>

<main class="settings-container sold-products-private-index-page">
    <header class="page-header" style="margin-bottom: 20px;">
        <div class="page-header-content">
            <h1><i class="fas fa-user-shield text-primary"></i> بوابة العملاء الخاصين</h1>
            <p class="subtitle">إدارة ومتابعة فواتير البيع الخاصة ولوائح الأسعار وكشوف الحسابات للعملاء</p>
        </div>
        <div class="page-actions">
            <a href="sold_products_index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> فواتير المبيعات العامة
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

    <!-- مؤشرات الأداء والملخص -->
    <div class="private-kpis">
        <div class="private-kpi-card">
            <div class="kpi-icon-wrap kpi-blue">
                <i class="fas fa-users"></i>
            </div>
            <div class="kpi-details">
                <span class="kpi-label">إجمالي العملاء الخاصين</span>
                <span class="kpi-val"><?php echo number_format($total_clients_count); ?> <small style="font-size:0.75rem; font-weight:normal; color:#64748b;">عميل</small></span>
            </div>
        </div>

        <div class="private-kpi-card">
            <div class="kpi-icon-wrap kpi-purple">
                <i class="fas fa-file-invoice-dollar"></i>
            </div>
            <div class="kpi-details">
                <span class="kpi-label">إجمالي الفواتير الخاصة الصادرة</span>
                <span class="kpi-val"><?php echo number_format($total_invoices_count); ?> <small style="font-size:0.75rem; font-weight:normal; color:#64748b;">فاتورة</small></span>
            </div>
        </div>

        <div class="private-kpi-card">
            <div class="kpi-icon-wrap kpi-emerald">
                <i class="fas fa-wallet"></i>
            </div>
            <div class="kpi-details">
                <span class="kpi-label">إجمالي قيمة المبيعات الخاصة</span>
                <span class="kpi-val"><?php echo number_format($total_sales_amount, 2); ?> <small style="font-size:0.75rem; font-weight:normal; color:#64748b;">ج.م</small></span>
            </div>
        </div>
    </div>

    <!-- كارت إضافة عميل خاص جديد -->
    <section class="card mb-4" style="background: var(--bg-surface, #ffffff); border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
        <div class="card-header" style="border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
            <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-user-plus text-primary"></i> تسجيل عميل خاص جديد
            </h2>
            <p class="text-muted" style="font-size: 0.85rem; margin: 4px 0 0 0;">
                أدخل اسم العميل ورقم الهاتف للبدء بإصدار فواتير خاصة وتحديد كشف أسعاره
            </p>
        </div>

        <form method="POST" class="form-grid">
            <div class="form-group">
                <label for="name"><i class="fas fa-user text-primary"></i> اسم العميل <span class="text-danger">*</span></label>
                <input type="text" id="name" name="name" placeholder="مثال: الحاج أحمد عبد الله، محلات الأمل" required>
            </div>

            <div class="form-group">
                <label for="phone"><i class="fas fa-phone text-muted"></i> رقم الهاتف (اختياري)</label>
                <input type="text" id="phone" name="phone" placeholder="01xxxxxxxxx">
            </div>

            <div class="form-actions full-width" style="margin-top: 10px;">
                <button type="submit" name="add_client" class="btn btn-primary" style="padding: 10px 24px;">
                    <i class="fas fa-save"></i> حفظ وإضافة العميل
                </button>
            </div>
        </form>
    </section>

    <!-- شريط البحث السريع والفلترة -->
    <section class="toolbar-card" style="margin-bottom: 16px;">
        <div style="display: flex; gap: 12px; align-items: center; width: 100%; flex-wrap: wrap;">
            <div class="search-box" style="flex: 1; min-width: 250px;">
                <i class="fas fa-search"></i>
                <input type="text" id="client_search" class="search-input" placeholder="ابحث بالاسم أو رقم الهاتف..." oninput="filterClients()">
            </div>
            <div style="font-size: 0.9rem; color: #64748b; white-space: nowrap;">
                المعروض: <strong id="visible_count" style="color: var(--primary, #0284c7);"><?php echo $total_clients_count; ?></strong> من <?php echo $total_clients_count; ?> عميل
            </div>
        </div>
    </section>

    <!-- جدول العملاء -->
    <section class="card mb-4" style="border-radius: 12px; overflow: hidden; padding: 0;">
        <div class="table-wrap">
            <table id="clients_table" class="data-table" style="margin: 0; width: 100%;">
                <thead>
                    <tr style="background: #f8fafc; border-bottom: 1px solid #e2e8f0;">
                        <th style="width: 50px; text-align: center;"><i class="fas fa-hashtag"></i></th>
                        <th><i class="fas fa-user"></i> اسم العميل</th>
                        <th style="text-align: center;"><i class="fas fa-phone"></i> رقم الهاتف</th>
                        <th style="text-align: center;"><i class="fas fa-file-invoice"></i> الفواتير</th>
                        <th style="text-align: right;"><i class="fas fa-coins"></i> إجمالي التعاملات</th>
                        <th style="width: 230px; text-align: center;"><i class="fas fa-folder-open"></i> إدارة العميل</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($clients)): ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 48px 16px; color: var(--text-muted);">
                                <i class="fas fa-users-slash fa-3x" style="opacity: 0.3; margin-bottom: 14px; display: block;"></i>
                                <span style="font-size: 1.05rem; font-weight: 600;">لا يوجد عملاء خاصين مسجلين حتى الآن.</span>
                                <p style="font-size: 0.85rem; color: #94a3b8; margin-top: 4px;">استخدم النموذج أعلاه لإضافة أول عميل خاص.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($clients as $index => $client): ?>
                            <tr class="table-custom-row">
                                <td style="text-align: center; font-weight: 700; color: #94a3b8;"><?php echo $index + 1; ?></td>
                                <td>
                                    <div class="client-name-cell">
                                        <div class="client-avatar-badge">
                                            <i class="fas fa-user"></i>
                                        </div>
                                        <div>
                                            <div style="font-weight: 700; color: var(--text-color, #0f172a);"><?php echo htmlspecialchars($client['name']); ?></div>
                                            <span style="font-size: 0.78rem; color: #64748b;">رقم المعرف: #<?php echo htmlspecialchars($client['id']); ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td style="text-align: center; direction: ltr;">
                                    <?php if (!empty($client['phone'])): ?>
                                        <a href="tel:<?php echo htmlspecialchars($client['phone']); ?>" style="color: #0284c7; text-decoration: none; font-weight: 600;">
                                            <i class="fas fa-phone-alt" style="font-size: 0.75rem; margin-right: 4px;"></i>
                                            <?php echo htmlspecialchars($client['phone']); ?>
                                        </a>
                                    <?php else: ?>
                                        <span style="color: #94a3b8; font-size: 0.85rem;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: center;">
                                    <span class="badge" style="background: #f1f5f9; color: #334155; font-weight: 700; padding: 4px 10px; border-radius: 20px; font-size: 0.85rem;">
                                        <?php echo number_format($client['invoices_count'] ?? 0); ?> فاتورة
                                    </span>
                                </td>
                                <td style="text-align: right; font-weight: 700; color: var(--text-color, #0f172a);">
                                    <?php echo number_format($client['total_invoices_amount'] ?? 0, 2); ?> <small style="font-size:0.75rem; font-weight:normal; color:#64748b;">ج.م</small>
                                </td>
                                <td>
                                    <div class="client-actions-group">
                                        <a href="sold_products_private_view.php?client_id=<?php echo urlencode($client['id']); ?>" class="btn btn-sm btn-primary btn-open-file" title="فتح ملف وفواتير العميل">
                                            <i class="fas fa-folder-open"></i> فتح ملف وفواتير العميل
                                        </a>
                                        <a href="sold_products_private_client_edit.php?client_id=<?php echo urlencode($client['id']); ?>" class="action-icon-btn" title="تعديل بيانات العميل">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <form method="POST" style="display:inline; margin:0;" onsubmit="return confirm('هل أنت متأكد من حذف هذا العميل وجميع سجلاته؟');">
                                            <input type="hidden" name="client_id" value="<?php echo $client['id']; ?>">
                                            <button type="submit" name="delete_client" class="action-icon-btn btn-delete" title="حذف العميل">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<script src="<?php echo $ASSET_BASE; ?>js/sold_products_private_index.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>

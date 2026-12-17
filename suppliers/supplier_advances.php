<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
    // حذف مورد
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_supplier'])) {
        $id = intval($_POST['id'] ?? 0);
        $errors = [];

        if ($id <= 0) $errors[] = 'معرف المورد غير صالح.';

        if (empty($errors)) {
            $db->beginTransaction();
            try {
                $stmt = $db->prepare("DELETE FROM supplier_child_advances WHERE supplier_id = ?");
                $stmt->execute([$id]);
                $stmt = $db->prepare("DELETE FROM suppliers WHERE id = ?");
                $stmt->execute([$id]);
                $db->commit();
                $_SESSION['success'] = 'تم حذف المورد وكافة سجلات سُلفه بنجاح.';
                header("Location: supplier_advances.php");
                exit;
            } catch (Exception $e) {
                $db->rollBack();
                file_put_contents(__DIR__ . '/../debug.log', "خطأ أثناء حذف مورد: " . $e->getMessage() . "\n", FILE_APPEND);
                $errors[] = 'حدث خطأ أثناء حذف المورد.';
            }
        }
    }

    // جلب الموردين مع إجمالي الأرصدة
    $stmt = $db->prepare("
        SELECT s.id, s.name, s.phone,
               COALESCE(SUM(CASE WHEN sa.type = 'deposit' THEN sa.amount ELSE -sa.amount END), 0) AS balance
        FROM suppliers s
        LEFT JOIN supplier_child_advances sa ON s.id = sa.supplier_id
        GROUP BY s.id, s.name, s.phone
        ORDER BY s.id
    ");
    $stmt->execute();
    $suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في supplier_advances.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء جلب البيانات: ' . $e->getMessage();
}
?>

<main class="settings-container">
    <!-- Page Header -->
    <div class="page-header" style="margin-bottom: var(--spacing-lg); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
        <div>
            <h1 class="page-title" style="display: flex; align-items: center; gap: 10px; margin: 0 0 4px 0; font-size: 1.6rem; font-weight: 800; color: var(--text-color);">
                <i class="fas fa-handshake" style="color: var(--primary-color);"></i> إدارة وسُلف الموردين
            </h1>
            <p class="page-subtitle" style="margin: 0; color: var(--text-muted); font-size: 0.92rem;">
                متابعة أرصدة وسُلف الموردين، كشوف الحسابات، وتسجيل وتعديل بيانات الموردين
            </p>
        </div>
        <div class="top-actions" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
            <a href="supplier_add.php" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 8px; font-weight: 600; padding: 8px 18px;">
                <i class="fas fa-plus-circle"></i> <span>إضافة مورد جديد</span>
            </a>
            <a href="supplier_advances_print.php" target="_blank" class="btn btn-secondary" style="display: inline-flex; align-items: center; gap: 8px; font-weight: 600; padding: 8px 16px;">
                <i class="fas fa-print"></i> <span>طباعة كشف الموردين</span>
            </a>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger" style="margin-bottom: var(--spacing-lg); padding: var(--spacing-md); border-radius: var(--border-radius-md); background: var(--danger-light); border: 1px solid var(--danger-border); color: var(--danger); display: flex; align-items: flex-start; gap: 10px;">
            <i class="fas fa-exclamation-triangle" style="margin-top: 3px;"></i>
            <div>
                <?php foreach ($errors as $error): ?>
                    <p style="margin: 0 0 4px 0;"><?php echo htmlspecialchars($error); ?></p>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Suppliers Table Card -->
    <div class="card table-card" style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 12px; box-shadow: var(--shadow-sm); overflow: hidden;">
        <div class="card-header" style="padding: 14px 20px; background: var(--bg-subtle); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
            <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                <h2 style="margin: 0; font-size: 1.15rem; font-weight: 700; color: var(--text-color);">
                    <i class="fas fa-list"></i> قائمة الموردين المسجلين
                </h2>
                <span class="badge" style="padding: 4px 10px; border-radius: 6px; background: rgba(79, 70, 229, 0.1); color: var(--primary-color); font-weight: 700;">
                    <i class="fas fa-truck"></i> <?php echo count($suppliers); ?> مورد
                </span>
            </div>
            <div style="min-width: 260px; max-width: 360px;">
                <div class="search-form" style="margin-bottom: 0;">
                    <input type="text" id="searchInput" placeholder="ابحث باسم المورد أو رقم الهاتف..." oninput="filterTable()"
                        style="width: 100%; height: 38px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); padding: 0 12px;">
                </div>
            </div>
        </div>

        <div class="table-container" style="overflow-x: auto;">
            <table id="suppliersTable" style="width: 100%; border-collapse: collapse; text-align: right;">
                <thead style="background: var(--primary); color: var(--primary-contrast);">
                    <tr style="background: var(--primary); border-bottom: 2px solid var(--primary-active);">
                        <th style="width: 70px; text-align: center; padding: 12px; font-weight: 600; color: var(--primary-contrast);">
                            <i class="fas fa-list-ol"></i> #
                        </th>
                        <th style="padding: 12px 16px; font-weight: 600; color: var(--primary-contrast);">
                            <i class="fas fa-user-tie"></i> اسم المورد
                        </th>
                        <th style="padding: 12px 16px; font-weight: 600; color: var(--primary-contrast);">
                            <i class="fas fa-phone"></i> رقم الهاتف
                        </th>
                        <th style="padding: 12px 16px; font-weight: 600; color: var(--primary-contrast); text-align: center;">
                            <i class="fas fa-balance-scale"></i> الرصيد الحالي
                        </th>
                        <th style="width: 320px; text-align: center; padding: 12px; font-weight: 600; color: var(--primary-contrast);">
                            <i class="fas fa-cogs"></i> الإجراءات
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($suppliers)): ?>
                        <?php $counter = 1; ?>
                        <?php foreach ($suppliers as $supplier): ?>
                            <tr style="border-bottom: 1px solid var(--border-color);">
                                <td style="text-align: center; font-weight: bold; padding: 12px; color: var(--text-muted);" data-label="#">
                                    <?php echo $counter++; ?>
                                </td>
                                <td style="font-weight: 700; color: var(--text-color); font-size: 1.05rem; padding: 12px 16px;" data-label="اسم المورد">
                                    <i class="fas fa-truck-loading" style="color: var(--primary-color); margin-inline-end: 8px;"></i>
                                    <?php echo htmlspecialchars($supplier['name']); ?>
                                </td>
                                <td style="font-family: monospace; font-size: 0.95rem; color: var(--text-muted); padding: 12px 16px;" data-label="الهاتف">
                                    <?php echo htmlspecialchars($supplier['phone'] ?: 'بدون هاتف'); ?>
                                </td>
                                <td style="text-align: center; padding: 12px 16px;" data-label="الرصيد">
                                    <span class="badge" style="padding: 6px 12px; font-size: 0.92rem; font-weight: 700; border-radius: 6px; <?php echo $supplier['balance'] >= 0 ? 'background: rgba(16, 185, 129, 0.12); color: #059669; border: 1px solid rgba(16, 185, 129, 0.3);' : 'background: rgba(239, 68, 68, 0.12); color: #dc2626; border: 1px solid rgba(239, 68, 68, 0.3);'; ?>">
                                        <?php echo number_format(abs($supplier['balance']), 2); ?> ج.م
                                        <?php echo $supplier['balance'] >= 0 ? '(له)' : '(عليه)'; ?>
                                    </span>
                                </td>
                                <td style="text-align: center; padding: 12px;" data-label="الإجراءات">
                                    <div style="display: flex; justify-content: center; align-items: center; gap: 8px; margin: 0; flex-wrap: wrap;">
                                        <a href="supplier_advance_details.php?id=<?php echo urlencode($supplier['id']); ?>" class="btn btn-primary btn-sm"
                                            title="كشف حساب ودفعات وسُلف المورد"
                                            style="padding: 6px 14px; font-weight: 700; display: inline-flex; align-items: center; gap: 6px; box-shadow: var(--shadow-sm);">
                                            <i class="fas fa-file-invoice"></i> <span>كشف الحساب</span>
                                        </a>
                                        <a href="supplier_edit.php?id=<?php echo urlencode($supplier['id']); ?>" class="btn btn-secondary btn-sm"
                                            title="تعديل بيانات المورد"
                                            style="padding: 6px 12px; display: inline-flex; align-items: center; gap: 6px;">
                                            <i class="fas fa-edit"></i> <span>تعديل</span>
                                        </a>
                                        <form method="POST" style="display:inline; margin:0;"
                                            onsubmit="return confirm('هل أنت متأكد من حذف المورد <?php echo htmlspecialchars($supplier['name']); ?> وحذف كافة سجلات سُلفه؟');">
                                            <input type="hidden" name="id" value="<?php echo htmlspecialchars($supplier['id']); ?>">
                                            <button type="submit" name="delete_supplier" class="btn btn-danger btn-sm"
                                                title="حذف المورد" style="padding: 6px 12px; display: inline-flex; align-items: center; gap: 6px;">
                                                <i class="fas fa-trash"></i> <span>حذف</span>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" style="text-align: center; padding: 36px; color: var(--text-muted);">
                                <i class="fas fa-users-slash" style="font-size: 2.5rem; display: block; margin-bottom: 8px; opacity: 0.3;"></i>
                                لا يوجد موردون مسجلون حالياً. اضغط على "إضافة مورد جديد" لتسجيل أول مورد.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<script src="<?php echo $ASSET_BASE; ?>js/supplier_advances.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>

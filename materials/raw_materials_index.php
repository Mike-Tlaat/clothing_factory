<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$errors = [];
$success = '';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
        $delete_id = intval($_POST['delete_id'] ?? 0);
        if ($delete_id) {
            $stmt = $db->prepare("DELETE FROM raw_materials WHERE id = ?");
            $stmt->execute([$delete_id]);
            $success = 'تم حذف المادة الخام بنجاح.';
        }
    }

    $materials = $db->query("SELECT * FROM raw_materials ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
    $total_quantity = (float)($db->query("SELECT SUM(quantity) FROM raw_materials")->fetchColumn() ?: 0);
    $total_count = count($materials);
    $suppliers_count = count(array_unique(array_filter(array_column($materials, 'supplier_name'))));
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في raw_materials_index.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء تحميل بيانات المواد الخام.';
}
?>

<main class="settings-container raw-materials-page">
    <header class="page-header">
        <div class="page-header-content">
            <h1><i class="fas fa-boxes text-primary"></i> إدارة المواد الخام</h1>
            <p class="subtitle">متابعة مخزون الأقمشة والخيوط ومستلزمات الإنتاج وأرصدتها بالمخازن</p>
        </div>
        <div class="page-actions">
            <a href="raw_materials_add.php" class="btn btn-primary">
                <i class="fas fa-plus"></i> إضافة خامة جديدة
            </a>
            <a href="raw_materials_print.php" class="btn btn-secondary" target="_blank">
                <i class="fas fa-print"></i> طباعة كشف الجرد
            </a>
        </div>
    </header>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-triangle"></i>
            <div><?php echo htmlspecialchars($errors[0]); ?></div>
        </div>
    <?php endif; ?>

    <?php if (!empty($success)): ?>
        <div class="alert alert-success mb-4">
            <i class="fas fa-check-circle"></i>
            <div><?php echo htmlspecialchars($success); ?></div>
        </div>
    <?php endif; ?>

    <!-- مؤشرات الأداء السريعة للمخزون -->
    <section class="stats-grid mb-4">
        <div class="stat-card highlight">
            <div class="stat-icon" style="background: rgba(16, 185, 129, 0.12); color: #059669;">
                <i class="fas fa-cubes"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">إجمالي رصيد الخامات</span>
                <span class="stat-value text-success"><?php echo number_format($total_quantity, 2); ?></span>
                <span class="stat-hint"><i class="fas fa-layer-group"></i> مجموع كميات كافة الأصناف</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon blue">
                <i class="fas fa-tags"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">عدد الأصناف المسجلة</span>
                <span class="stat-value text-primary"><?php echo $total_count; ?></span>
                <span class="stat-hint"><i class="fas fa-box-open"></i> صنف خامة متاح بالمخزن</span>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon purple">
                <i class="fas fa-truck-loading"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">الموردون النشطون</span>
                <span class="stat-value text-purple"><?php echo $suppliers_count; ?></span>
                <span class="stat-hint"><i class="fas fa-handshake"></i> موردون مرتبطون بالخامات</span>
            </div>
        </div>
    </section>

    <!-- شريط البحث والتصفية السريع -->
    <section class="card toolbar-card mb-4">
        <div style="display: flex; gap: 12px; align-items: center; width: 100%;">
            <div style="flex: 1; position: relative;">
                <input type="text" id="materialSearch" placeholder="بحث سريع باسم الخامة أو المورد..." oninput="filterMaterials()" style="width: 100%; padding-right: 36px;">
                <i class="fas fa-search" style="position: absolute; right: 12px; top: 50%; transform: translateY(-50%); color: var(--text-muted, #94a3b8);"></i>
            </div>
        </div>
    </section>

    <!-- جدول جرد المواد الخام -->
    <section class="card mb-4">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border-color, #e2e8f0); padding-bottom: 12px; margin-bottom: 16px;">
            <h2 style="font-size: 1.15rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-list text-primary"></i> كشف أرصدة المواد الخام بالمستودع
            </h2>
            <span class="badge badge-secondary"><?php echo $total_count; ?> صنف</span>
        </div>

        <div class="table-wrap">
            <table class="data-table" id="materialsTable">
                <thead>
                    <tr>
                        <th style="width: 50px;" class="text-center">#</th>
                        <th style="min-width: 180px;"><i class="fas fa-tag"></i> اسم الخامة</th>
                        <th class="text-end" style="min-width: 120px;"><i class="fas fa-balance-scale"></i> الكمية المتاحة</th>
                        <th class="text-center" style="width: 100px;"><i class="fas fa-ruler"></i> الوحدة</th>
                        <th class="text-center" style="width: 160px;"><i class="fas fa-truck"></i> اسم المورد</th>
                        <th class="text-center" style="width: 130px;"><i class="fas fa-cogs"></i> الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($materials)): ?>
                        <?php foreach ($materials as $index => $material): ?>
                            <tr class="material-row">
                                <td class="text-center text-muted font-mono"><?php echo $index + 1; ?></td>
                                <td>
                                    <strong class="material-name"><?php echo htmlspecialchars($material['name']); ?></strong>
                                    <div class="text-muted" style="font-size: 0.75rem;">كود: #<?php echo htmlspecialchars($material['id']); ?></div>
                                </td>
                                <td class="text-end font-mono">
                                    <strong class="<?php echo $material['quantity'] > 0 ? 'text-success' : 'text-danger'; ?>" style="font-size: 1.05rem;">
                                        <?php echo number_format($material['quantity'], 2); ?>
                                    </strong>
                                </td>
                                <td class="text-center">
                                    <span class="badge badge-secondary"><?php echo htmlspecialchars($material['unit']); ?></span>
                                </td>
                                <td>
                                    <?php if (!empty($material['supplier_name'])): ?>
                                        <span class="badge badge-primary">
                                            <i class="fas fa-user"></i> <span class="material-supplier"><?php echo htmlspecialchars($material['supplier_name']); ?></span>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <div style="display: flex; gap: 6px; justify-content: center;">
                                        <a href="raw_materials_edit.php?id=<?php echo urlencode($material['id']); ?>" class="btn btn-sm btn-outline-primary" title="تعديل الخامة">
                                            <i class="fas fa-edit"></i> تعديل
                                        </a>
                                        <form method="POST" style="display:inline;" onsubmit="return confirm('تحذير: هل أنت متأكد من حذف هذه الخامة نهائياً من المستودع؟');">
                                            <input type="hidden" name="delete_id" value="<?php echo htmlspecialchars($material['id']); ?>">
                                            <button type="submit" class="btn btn-sm btn-danger" title="حذف الخامة">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">
                                <i class="fas fa-info-circle"></i> لا توجد مواد خام مسجلة حالياً بالمستودع
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr style="background: rgba(16, 185, 129, 0.08); font-weight: 700;">
                        <td colspan="2" class="text-start" style="padding: 12px 16px;">إجمالي الكميات المسجلة بالمستودع:</td>
                        <td class="text-end font-mono text-success" style="font-size: 1.15rem; padding: 12px 16px;">
                            <?php echo number_format($total_quantity, 2); ?>
                        </td>
                        <td colspan="3"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>
</main>

<script>
function filterMaterials() {
    const query = (document.getElementById('materialSearch')?.value || '').toLowerCase().trim();
    const rows = document.querySelectorAll('#materialsTable tbody tr.material-row');
    rows.forEach(row => {
        const name = (row.querySelector('.material-name')?.textContent || '').toLowerCase();
        const supplier = (row.querySelector('.material-supplier')?.textContent || '').toLowerCase();
        if (name.includes(query) || supplier.includes(query)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}
</script>

<?php require_once __DIR__ . '/../footer.php'; ?>
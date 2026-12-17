<?php
require_once __DIR__ . '/../config.php';

$factory_id = intval($_GET['factory_id'] ?? $_POST['factory_id'] ?? 0);
$summary_start_date = $_GET['summary_start_date'] ?? $_POST['summary_start_date'] ?? date('Y-m-01');
$summary_end_date = $_GET['summary_end_date'] ?? $_POST['summary_end_date'] ?? date('Y-m-d');

if ($factory_id <= 0) {
    header("Location: factories_index.php");
    exit;
}

try {
    $factory_stmt = $db->prepare("SELECT name FROM factories WHERE id = ?");
    $factory_stmt->execute([$factory_id]);
    $factory = $factory_stmt->fetch(PDO::FETCH_ASSOC);
    if (!$factory) {
        throw new Exception("المصنع غير موجود.");
    }

    // معالجة الحذف إن تم من هذه الصفحة
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['delete_output'])) {
            $output_id = intval($_POST['output_id'] ?? 0);
            $stmt = $db->prepare("DELETE FROM factory_outputs WHERE id = ? AND factory_id = ?");
            $stmt->execute([$output_id, $factory_id]);
            header("Location: factory_outputs_summary.php?factory_id=$factory_id&summary_start_date=" . urlencode($summary_start_date) . "&summary_end_date=" . urlencode($summary_end_date));
            exit;
        }
        if (isset($_POST['delete_advance'])) {
            $advance_id = intval($_POST['advance_id'] ?? 0);
            $stmt = $db->prepare("DELETE FROM factory_advances WHERE id = ? AND factory_id = ?");
            $stmt->execute([$advance_id, $factory_id]);
            header("Location: factory_outputs_summary.php?factory_id=$factory_id&summary_start_date=" . urlencode($summary_start_date) . "&summary_end_date=" . urlencode($summary_end_date));
            exit;
        }
        if (isset($_POST['delete_note'])) {
            $note_id = intval($_POST['note_id'] ?? 0);
            $stmt = $db->prepare("DELETE FROM factory_notes WHERE id = ? AND factory_id = ?");
            $stmt->execute([$note_id, $factory_id]);
            header("Location: factory_outputs_summary.php?factory_id=$factory_id&summary_start_date=" . urlencode($summary_start_date) . "&summary_end_date=" . urlencode($summary_end_date));
            exit;
        }
    }

    // جلب البيانات للفترة المحددة
    $stmt = $db->prepare("SELECT id, item_name, quantity, date, image, material_type, material_other, material_unit, material_quantity, material_date FROM factory_outputs WHERE factory_id = ? AND (date BETWEEN ? AND ? OR material_date BETWEEN ? AND ?) ORDER BY COALESCE(date, material_date) DESC");
    $stmt->execute([$factory_id, $summary_start_date, $summary_end_date, $summary_start_date, $summary_end_date]);
    $outputs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $db->prepare("SELECT id, type, thread_color, thread_quantity, thread_price_per_kg, cash_amount, date FROM factory_advances WHERE factory_id = ? AND date BETWEEN ? AND ? ORDER BY date DESC");
    $stmt->execute([$factory_id, $summary_start_date, $summary_end_date]);
    $advances = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $db->prepare("SELECT id, note, date, created_at FROM factory_notes WHERE factory_id = ? AND (date BETWEEN ? AND ? OR date IS NULL) ORDER BY created_at DESC");
    $stmt->execute([$factory_id, $summary_start_date, $summary_end_date]);
    $notes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $total_output_qty = 0;
    foreach ($outputs as $out) {
        if (!empty($out['quantity'])) {
            $total_output_qty += floatval($out['quantity']);
        }
    }

} catch (Exception $e) {
    $error = $e->getMessage();
}
require_once __DIR__ . '/../header.php';
?>

<main class="settings-container">
    <!-- Page Header & Action Controls -->
    <div class="page-header">
        <div>
            <h1 class="page-title">
                <i class="fas fa-sign-out-alt"></i>
                <span>كشف خروج وسُلف: <?php echo htmlspecialchars($factory['name'] ?? ''); ?></span>
            </h1>
            <p class="page-subtitle">
                <i class="fas fa-calendar-alt"></i> الفترة من <strong><?php echo htmlspecialchars($summary_start_date); ?></strong> إلى <strong><?php echo htmlspecialchars($summary_end_date); ?></strong>
            </p>
        </div>
        <div class="top-actions">
            <a href="factory_outputs.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> <span>رجوع لتسجيل الخروج</span>
            </a>
            <a href="factory_outputs_print.php?factory_id=<?php echo $factory_id; ?>&start_date=<?php echo urlencode($summary_start_date); ?>&end_date=<?php echo urlencode($summary_end_date); ?>" class="btn btn-primary" target="_blank">
                <i class="fas fa-print"></i> <span>طباعة الكشف</span>
            </a>
        </div>
    </div>

    <!-- Filter Card to quickly modify dates -->
    <div class="card no-print" style="margin-bottom: var(--space-5);">
        <div class="card-header">
            <h2 class="card-title"><i class="fas fa-filter"></i> تغيير فترة العرض</h2>
        </div>
        <div class="card-body">
            <form method="GET" action="factory_outputs_summary.php">
                <input type="hidden" name="factory_id" value="<?php echo htmlspecialchars($factory_id); ?>">
                <div class="form-grid" style="align-items: flex-end;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="summary_start_date"><i class="fas fa-calendar-day"></i> من تاريخ</label>
                        <input type="date" id="summary_start_date" name="summary_start_date" value="<?php echo htmlspecialchars($summary_start_date); ?>" required class="form-control">
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="summary_end_date"><i class="fas fa-calendar-check"></i> إلى تاريخ</label>
                        <input type="date" id="summary_end_date" name="summary_end_date" value="<?php echo htmlspecialchars($summary_end_date); ?>" required class="form-control">
                    </div>
                    <div style="margin-bottom: 0;">
                        <button type="submit" class="btn btn-primary" style="width: 100%;">
                            <i class="fas fa-sync-alt"></i> <span>تحديث الفترة</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Summary Statistics Grid -->
    <div class="stats-grid" style="margin-bottom: var(--space-6);">
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-boxes"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">إجمالي القطع الخارجة</span>
                <span class="stat-value"><?php echo number_format($total_output_qty, 2); ?> <small>قطعة</small></span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon info">
                <i class="fas fa-list-ol"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">عدد عمليات الخروج</span>
                <span class="stat-value"><?php echo count($outputs); ?> <small>عملية</small></span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon warning">
                <i class="fas fa-hand-holding-usd"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">عدد السُلف المسجلة</span>
                <span class="stat-value"><?php echo count($advances); ?> <small>سُلفة</small></span>
            </div>
        </div>
    </div>

    <!-- Notes Section if any -->
    <?php if ($notes): ?>
        <div class="card" style="margin-bottom: var(--space-6);">
            <div class="card-header">
                <h2 class="card-title"><i class="fas fa-sticky-note"></i> الملاحظات المسجلة</h2>
                <span class="badge badge-info"><?php echo count($notes); ?> ملاحظات</span>
            </div>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th style="width: 60px;"><i class="fas fa-list-ol"></i> #</th>
                            <th><i class="fas fa-sticky-note"></i> الملاحظة</th>
                            <th style="width: 18%;"><i class="fas fa-calendar"></i> التاريخ</th>
                            <th style="width: 100px;" class="no-print"><i class="fas fa-cogs"></i> الإجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($notes as $index => $note): ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td class="notes-td" style="text-align: right; font-weight: 500;"><?php echo renderNotesBullets($note['note']); ?></td>
                                <td><?php echo htmlspecialchars($note['date'] ?? '-'); ?></td>
                                <td class="no-print">
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('هل أنت متأكد من حذف هذه الملاحظة؟');">
                                        <input type="hidden" name="note_id" value="<?php echo $note['id']; ?>">
                                        <button type="submit" name="delete_note" class="btn btn-danger btn-sm">
                                            <i class="fas fa-trash"></i> <span>حذف</span>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Outputs Table Card -->
    <div class="card" style="margin-bottom: var(--space-6);">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: var(--space-3);">
            <div>
                <h2 class="card-title"><i class="fas fa-sign-out-alt"></i> سجل الخروج التفصيلي</h2>
                <p class="card-desc" style="margin: 0;">من <?php echo htmlspecialchars($summary_start_date); ?> إلى <?php echo htmlspecialchars($summary_end_date); ?></p>
            </div>
            <div class="search-box no-print" style="max-width: 280px;">
                <input type="text" id="search-output" placeholder="ابحث عن الصنف في الجدول..." oninput="filterOutputsTable()">
                <i class="fas fa-search"></i>
            </div>
        </div>
        
        <div class="table-container">
            <table id="output-table">
                <thead>
                    <tr>
                        <th><i class="fas fa-box"></i> اسم الصنف</th>
                        <th><i class="fas fa-balance-scale"></i> العدد</th>
                        <th><i class="fas fa-calendar"></i> التاريخ</th>
                        <th><i class="fas fa-image"></i> الصورة</th>
                        <th><i class="fas fa-cubes"></i> خامات</th>
                        <th><i class="fas fa-ruler"></i> وحدة الخامة</th>
                        <th><i class="fas fa-balance-scale"></i> عدد الخامات</th>
                        <th><i class="fas fa-calendar"></i> تاريخ الخامات</th>
                        <th class="no-print"><i class="fas fa-cogs"></i> الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($outputs): ?>
                        <?php foreach ($outputs as $output): ?>
                        <tr class="output-row">
                            <td style="font-weight: 700; color: var(--text-primary);"><?php echo htmlspecialchars($output['item_name'] ?? '-'); ?></td>
                            <td style="font-weight: 700; color: var(--primary);"><?php echo $output['quantity'] ? number_format($output['quantity'], 2) : '-'; ?></td>
                            <td><?php echo htmlspecialchars($output['date'] ?? '-'); ?></td>
                            <td>
                                <?php if ($output['image']): ?>
                                    <a href="<?php echo $ASSET_BASE; ?>Uploads/<?php echo htmlspecialchars($output['image']); ?>" target="_blank" title="عرض الصورة بالحجم الكامل">
                                        <img src="<?php echo $ASSET_BASE; ?>Uploads/<?php echo htmlspecialchars($output['image']); ?>" class="output-image" alt="صورة الصنف" style="max-height: 48px; border-radius: var(--radius-sm); border: 1px solid var(--border-color); box-shadow: var(--shadow-sm);">
                                    </a>
                                <?php else: ?>
                                    <span style="color: var(--text-muted);">-</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $output['material_type'] === 'أخرى' ? htmlspecialchars($output['material_other'] ?? '-') : ($output['material_type'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($output['material_unit'] ?? '-'); ?></td>
                            <td><?php echo $output['material_quantity'] ? number_format($output['material_quantity'], 2) : '-'; ?></td>
                            <td><?php echo htmlspecialchars($output['material_date'] ?? '-'); ?></td>
                            <td class="no-print">
                                <div class="small-action-buttons" style="display: flex; gap: var(--space-1); justify-content: center;">
                                    <?php if ($output['item_name']): ?>
                                        <a href="edit_output.php?factory_id=<?php echo $factory_id; ?>&output_id=<?php echo $output['id']; ?>" class="btn btn-secondary btn-sm" title="تعديل">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <form method="POST" onsubmit="return confirm('هل أنت متأكد من حذف هذا الصنف/الخامة؟');" style="display: inline;">
                                            <input type="hidden" name="output_id" value="<?php echo $output['id']; ?>">
                                            <button type="submit" name="delete_output" class="btn btn-danger btn-sm" title="حذف">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    <?php elseif ($output['material_type']): ?>
                                        <a href="edit_material.php?factory_id=<?php echo $factory_id; ?>&output_id=<?php echo $output['id']; ?>" class="btn btn-secondary btn-sm" title="تعديل">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <form method="POST" onsubmit="return confirm('هل أنت متأكد من حذف هذا الصنف/الخامة؟');" style="display: inline;">
                                            <input type="hidden" name="output_id" value="<?php echo $output['id']; ?>">
                                            <button type="submit" name="delete_output" class="btn btn-danger btn-sm" title="حذف">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="9" style="text-align: center; color: var(--text-muted); padding: var(--space-5);">لا توجد عمليات خروج مسجلة خلال هذه الفترة</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Advances Table Card -->
    <div class="card" style="margin-bottom: var(--space-6);">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
            <div>
                <h2 class="card-title"><i class="fas fa-hand-holding-usd"></i> السُلف المسجلة في الفترة</h2>
                <p class="card-desc" style="margin: 0;">سلف الخيط والأستك والنقدية من <?php echo htmlspecialchars($summary_start_date); ?> إلى <?php echo htmlspecialchars($summary_end_date); ?></p>
            </div>
            <span class="badge badge-warning"><?php echo count($advances); ?> سُلف</span>
        </div>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th style="width: 15%;"><i class="fas fa-list"></i> النوع</th>
                        <th><i class="fas fa-info-circle"></i> التفاصيل</th>
                        <th style="width: 18%;"><i class="fas fa-calendar"></i> التاريخ</th>
                        <th style="width: 14%;" class="no-print"><i class="fas fa-cogs"></i> الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($advances): ?>
                        <?php foreach ($advances as $advance): ?>
                        <tr>
                            <td><span class="badge badge-primary"><?php echo factoryAdvanceTypeLabel($advance); ?></span></td>
                            <td style="text-align: right; font-weight: 600;">
                                <?php echo formatFactoryAdvanceDetails($advance); ?>
                            </td>
                            <td><?php echo htmlspecialchars(format_datetime_display($advance['date'])); ?></td>
                            <td class="no-print">
                                <div class="small-action-buttons" style="display: flex; gap: var(--space-1); justify-content: center;">
                                    <a href="edit_advance.php?factory_id=<?php echo $factory_id; ?>&advance_id=<?php echo $advance['id']; ?>" class="btn btn-secondary btn-sm" title="تعديل">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <form method="POST" onsubmit="return confirm('هل أنت متأكد من حذف هذه السُلفة؟');" style="display: inline;">
                                        <input type="hidden" name="advance_id" value="<?php echo $advance['id']; ?>">
                                        <button type="submit" name="delete_advance" class="btn btn-danger btn-sm" title="حذف">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="4" style="text-align: center; color: var(--text-muted); padding: var(--space-5);">لا توجد سُلف مسجلة خلال هذه الفترة</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<script>
function filterOutputsTable() {
    const input = document.getElementById('search-output');
    const filter = input.value.trim().toLowerCase();
    const rows = document.querySelectorAll('#output-table tbody tr.output-row');
    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(filter) ? '' : 'none';
    });
}
</script>

<?php require_once __DIR__ . '/../footer.php'; ?>

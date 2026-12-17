<?php
require_once __DIR__ . '/../config.php';

$factory_id = intval($_GET['factory_id'] ?? $_POST['factory_id'] ?? 0);
$summary_start_date = $_GET['summary_start_date'] ?? $_GET['start_date'] ?? $_POST['summary_start_date'] ?? date('Y-m-01');
$summary_end_date = $_GET['summary_end_date'] ?? $_GET['end_date'] ?? $_POST['summary_end_date'] ?? date('Y-m-d');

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
        if (isset($_POST['delete_return'])) {
            $return_id = intval($_POST['return_id'] ?? 0);
            $stmt = $db->prepare("DELETE FROM factory_returns WHERE id = ? AND factory_id = ?");
            $stmt->execute([$return_id, $factory_id]);
            header("Location: factory_returns_summary.php?factory_id=$factory_id&summary_start_date=" . urlencode($summary_start_date) . "&summary_end_date=" . urlencode($summary_end_date));
            exit;
        }
        if (isset($_POST['delete_discount'])) {
            $discount_id = intval($_POST['discount_id'] ?? 0);
            $stmt = $db->prepare("DELETE FROM factory_discounts WHERE id = ? AND factory_id = ?");
            $stmt->execute([$discount_id, $factory_id]);
            header("Location: factory_returns_summary.php?factory_id=$factory_id&summary_start_date=" . urlencode($summary_start_date) . "&summary_end_date=" . urlencode($summary_end_date));
            exit;
        }
        if (isset($_POST['delete_reward'])) {
            $reward_id = intval($_POST['reward_id'] ?? 0);
            $stmt = $db->prepare("DELETE FROM factory_rewards WHERE id = ? AND factory_id = ?");
            $stmt->execute([$reward_id, $factory_id]);
            header("Location: factory_returns_summary.php?factory_id=$factory_id&summary_start_date=" . urlencode($summary_start_date) . "&summary_end_date=" . urlencode($summary_end_date));
            exit;
        }
        if (isset($_POST['delete_advance'])) {
            $advance_id = intval($_POST['advance_id'] ?? 0);
            $stmt = $db->prepare("DELETE FROM factory_advances WHERE id = ? AND factory_id = ?");
            $stmt->execute([$advance_id, $factory_id]);
            header("Location: factory_returns_summary.php?factory_id=$factory_id&summary_start_date=" . urlencode($summary_start_date) . "&summary_end_date=" . urlencode($summary_end_date));
            exit;
        }
        if (isset($_POST['delete_note'])) {
            $note_id = intval($_POST['note_id'] ?? 0);
            $stmt = $db->prepare("DELETE FROM factory_notes WHERE id = ? AND factory_id = ?");
            $stmt->execute([$note_id, $factory_id]);
            header("Location: factory_returns_summary.php?factory_id=$factory_id&summary_start_date=" . urlencode($summary_start_date) . "&summary_end_date=" . urlencode($summary_end_date));
            exit;
        }
    }

    // جلب بيانات الرجوع للفترة المحددة
    $stmt = $db->prepare("SELECT id, item_name, quantity, price_per_unit, date FROM factory_returns WHERE factory_id = ? AND date BETWEEN ? AND ? ORDER BY date DESC");
    $stmt->execute([$factory_id, $summary_start_date, $summary_end_date]);
    $returns = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $db->prepare("SELECT id, type, thread_color, thread_quantity, thread_price_per_kg, cash_amount, date FROM factory_advances WHERE factory_id = ? AND date BETWEEN ? AND ? ORDER BY date DESC");
    $stmt->execute([$factory_id, $summary_start_date, $summary_end_date]);
    $advances = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $db->prepare("SELECT id, amount, notes, date FROM factory_discounts WHERE factory_id = ? AND date BETWEEN ? AND ? ORDER BY date DESC");
    $stmt->execute([$factory_id, $summary_start_date, $summary_end_date]);
    $discounts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $db->prepare("SELECT id, amount, notes, date FROM factory_rewards WHERE factory_id = ? AND date BETWEEN ? AND ? ORDER BY date DESC");
    $stmt->execute([$factory_id, $summary_start_date, $summary_end_date]);
    $rewards = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $notes_stmt = $db->prepare("SELECT id, note, date, created_at FROM factory_notes WHERE factory_id = ? AND (date BETWEEN ? AND ? OR date IS NULL) ORDER BY created_at DESC");
    $notes_stmt->execute([$factory_id, $summary_start_date, $summary_end_date]);
    $notes = $notes_stmt->fetchAll(PDO::FETCH_ASSOC);

    // الحسابات المالية
    $total_amount = 0;
    foreach ($returns as $ret) {
        $total_amount += floatval($ret['quantity']) * floatval($ret['price_per_unit']);
    }

    $total_cash_advances = 0;
    $total_thread_advances = 0;
    foreach ($advances as $adv) {
        if ($adv['type'] === 'cash') {
            $total_cash_advances += floatval($adv['cash_amount']);
        } elseif ($adv['type'] === 'thread') {
            $total_thread_advances += floatval($adv['thread_quantity']) * floatval($adv['thread_price_per_kg']);
        }
    }

    $total_discounts = 0;
    foreach ($discounts as $disc) {
        $total_discounts += floatval($disc['amount']);
    }

    $total_rewards = 0;
    foreach ($rewards as $rew) {
        $total_rewards += floatval($rew['amount']);
    }

    $net_payable = ($total_amount + $total_rewards) - ($total_cash_advances + $total_thread_advances + $total_discounts);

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
                <i class="fas fa-undo"></i>
                <span>كشف رجوع ومحاسبة: <?php echo htmlspecialchars($factory['name'] ?? ''); ?></span>
            </h1>
            <p class="page-subtitle">
                <i class="fas fa-calendar-alt"></i> الفترة من <strong><?php echo htmlspecialchars($summary_start_date); ?></strong> إلى <strong><?php echo htmlspecialchars($summary_end_date); ?></strong>
            </p>
        </div>
        <div class="top-actions">
            <a href="factory_returns.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> <span>رجوع لتسجيل الرجوع</span>
            </a>
            <a href="factory_returns_print.php?factory_id=<?php echo $factory_id; ?>&start_date=<?php echo urlencode($summary_start_date); ?>&end_date=<?php echo urlencode($summary_end_date); ?>" class="btn btn-primary" target="_blank">
                <i class="fas fa-print"></i> <span>طباعة كشف الرجوع الشامل</span>
            </a>
        </div>
    </div>

    <!-- Filter Card to quickly modify dates -->
    <div class="card no-print" style="margin-bottom: var(--space-5);">
        <div class="card-header">
            <h2 class="card-title"><i class="fas fa-filter"></i> تغيير فترة العرض</h2>
        </div>
        <div class="card-body">
            <form method="GET" action="factory_returns_summary.php">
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

    <!-- Financial KPI Summary Cards Grid -->
    <div class="stats-grid" style="margin-bottom: var(--space-6);">
        <!-- Total Returns -->
        <div class="stat-card">
            <div class="stat-icon">
                <i class="fas fa-undo"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">إجمالي الرجوع</span>
                <span class="stat-value"><?php echo number_format($total_amount, 2); ?> <small>ج.م</small></span>
            </div>
        </div>

        <!-- Cash Advances -->
        <div class="stat-card">
            <div class="stat-icon warning">
                <i class="fas fa-money-bill-wave"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">سُلف نقدية</span>
                <span class="stat-value"><?php echo number_format($total_cash_advances, 2); ?> <small>ج.م</small></span>
            </div>
        </div>

        <!-- Thread Advances -->
        <div class="stat-card">
            <div class="stat-icon info">
                <i class="fas fa-tint"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">سُلف خيط وأستك</span>
                <span class="stat-value"><?php echo number_format($total_thread_advances, 2); ?> <small>ج.م</small></span>
            </div>
        </div>

        <!-- Discounts -->
        <div class="stat-card">
            <div class="stat-icon danger">
                <i class="fas fa-tags"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">الخصومات (-)</span>
                <span class="stat-value"><?php echo number_format($total_discounts, 2); ?> <small>ج.م</small></span>
            </div>
        </div>

        <!-- Rewards -->
        <div class="stat-card">
            <div class="stat-icon success">
                <i class="fas fa-gift"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">المكافآت (+)</span>
                <span class="stat-value"><?php echo number_format($total_rewards, 2); ?> <small>ج.م</small></span>
            </div>
        </div>

        <!-- Net Payable -->
        <div class="stat-card highlight">
            <div class="stat-icon success">
                <i class="fas fa-calculator"></i>
            </div>
            <div class="stat-content">
                <span class="stat-label">صافي المستحق للمصنع</span>
                <span class="stat-value" style="color: var(--success);"><?php echo number_format($net_payable, 2); ?> <small>ج.م</small></span>
            </div>
        </div>
    </div>

    <!-- Returns Table Card -->
    <div class="card" style="margin-bottom: var(--space-6);">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: var(--space-3);">
            <div>
                <h2 class="card-title"><i class="fas fa-undo"></i> تفاصيل تشغيلات الرجوع</h2>
                <p class="card-desc" style="margin: 0;">من <?php echo htmlspecialchars($summary_start_date); ?> إلى <?php echo htmlspecialchars($summary_end_date); ?></p>
            </div>
            <div class="search-box no-print" style="max-width: 280px;">
                <input type="text" id="search-returns" placeholder="ابحث عن الصنف في الجدول..." oninput="filterReturnsTable()">
                <i class="fas fa-search"></i>
            </div>
        </div>
        <div class="table-container">
            <table id="returns-table">
                <thead>
                    <tr>
                        <th style="width: 60px;"><i class="fas fa-list-ol"></i> #</th>
                        <th><i class="fas fa-box"></i> اسم الصنف</th>
                        <th><i class="fas fa-sort-numeric-up"></i> العدد</th>
                        <th><i class="fas fa-tag"></i> سعر القطعة</th>
                        <th><i class="fas fa-money-bill-wave"></i> الإجمالي</th>
                        <th><i class="fas fa-calendar"></i> التاريخ</th>
                        <th class="no-print" style="width: 120px;"><i class="fas fa-cogs"></i> الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($returns): ?>
                        <?php foreach ($returns as $index => $return): ?>
                            <tr class="return-row">
                                <td><?php echo $index + 1; ?></td>
                                <td style="font-weight: 700; color: var(--text-primary);"><?php echo htmlspecialchars($return['item_name']); ?></td>
                                <td style="font-weight: 700; color: var(--primary);"><?php echo number_format($return['quantity'], 2); ?></td>
                                <td><?php echo number_format($return['price_per_unit'], 2); ?> ج.م</td>
                                <td style="font-weight: 800; color: var(--success);"><?php echo number_format($return['quantity'] * $return['price_per_unit'], 2); ?> ج.م</td>
                                <td><?php echo htmlspecialchars($return['date']); ?></td>
                                <td class="no-print">
                                    <div class="small-action-buttons" style="display: flex; gap: var(--space-1); justify-content: center;">
                                        <a href="edit_return.php?factory_id=<?php echo $factory_id; ?>&return_id=<?php echo $return['id']; ?>" class="btn btn-secondary btn-sm" title="تعديل">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <form method="POST" onsubmit="return confirm('هل أنت متأكد من حذف هذا السجل؟');" style="display: inline;">
                                            <input type="hidden" name="return_id" value="<?php echo $return['id']; ?>">
                                            <button type="submit" name="delete_return" class="btn btn-danger btn-sm" title="حذف">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="7" style="text-align: center; color: var(--text-muted); padding: var(--space-5);">لا توجد عمليات رجوع مسجلة خلال هذه الفترة</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Rewards and Discounts Responsive Grid -->
    <div class="settings-grid-2col" style="margin-bottom: var(--space-6);">
        <!-- Rewards Table Card -->
        <div class="card" style="margin-bottom: 0;">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <h2 class="card-title"><i class="fas fa-gift" style="color: var(--success);"></i> المكافآت المسجلة</h2>
                <span class="badge badge-success"><?php echo number_format($total_rewards, 2); ?> ج.م</span>
            </div>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th><i class="fas fa-coins"></i> المبلغ</th>
                            <th><i class="fas fa-comment"></i> الملاحظات</th>
                            <th><i class="fas fa-calendar"></i> التاريخ</th>
                            <th class="no-print" style="width: 80px;"><i class="fas fa-cogs"></i> حذف</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($rewards): ?>
                            <?php foreach ($rewards as $reward): ?>
                                <tr>
                                    <td style="font-weight: 700; color: var(--success);"><?php echo number_format($reward['amount'], 2); ?> ج.م</td>
                                    <td class="notes-td" style="text-align: right;"><?php echo renderNotesBullets($reward['notes'] ?? ''); ?></td>
                                    <td><?php echo htmlspecialchars($reward['date']); ?></td>
                                    <td class="no-print">
                                        <form method="POST" onsubmit="return confirm('هل أنت متأكد من حذف هذه المكافأة؟');" style="display: inline;">
                                            <input type="hidden" name="reward_id" value="<?php echo $reward['id']; ?>">
                                            <button type="submit" name="delete_reward" class="btn btn-danger btn-sm" title="حذف">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="4" style="text-align: center; color: var(--text-muted); padding: var(--space-4);">لا توجد مكافآت مسجلة</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Discounts Table Card -->
        <div class="card" style="margin-bottom: 0;">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <h2 class="card-title"><i class="fas fa-tags" style="color: var(--danger);"></i> الخصومات المسجلة</h2>
                <span class="badge badge-danger"><?php echo number_format($total_discounts, 2); ?> ج.م</span>
            </div>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th><i class="fas fa-coins"></i> المبلغ</th>
                            <th><i class="fas fa-comment"></i> الملاحظات</th>
                            <th><i class="fas fa-calendar"></i> التاريخ</th>
                            <th class="no-print" style="width: 80px;"><i class="fas fa-cogs"></i> حذف</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($discounts): ?>
                            <?php foreach ($discounts as $discount): ?>
                                <tr>
                                    <td style="font-weight: 700; color: var(--danger);"><?php echo number_format($discount['amount'], 2); ?> ج.م</td>
                                    <td class="notes-td" style="text-align: right;"><?php echo renderNotesBullets($discount['notes'] ?? ''); ?></td>
                                    <td><?php echo htmlspecialchars($discount['date']); ?></td>
                                    <td class="no-print">
                                        <form method="POST" onsubmit="return confirm('هل أنت متأكد من حذف هذا الخصم؟');" style="display: inline;">
                                            <input type="hidden" name="discount_id" value="<?php echo $discount['id']; ?>">
                                            <button type="submit" name="delete_discount" class="btn btn-danger btn-sm" title="حذف">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="4" style="text-align: center; color: var(--text-muted); padding: var(--space-4);">لا توجد خصومات مسجلة</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Advances Table Card -->
    <div class="card" style="margin-bottom: var(--space-6);">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
            <h2 class="card-title"><i class="fas fa-hand-holding-usd"></i> السُلف المسجلة في الفترة</h2>
            <span class="badge badge-warning"><?php echo number_format($total_cash_advances + $total_thread_advances, 2); ?> ج.م إجمالي السلف</span>
        </div>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th style="width: 15%;"><i class="fas fa-list"></i> النوع</th>
                        <th><i class="fas fa-info-circle"></i> التفاصيل</th>
                        <th style="width: 18%;"><i class="fas fa-calendar"></i> التاريخ</th>
                        <th class="no-print" style="width: 120px;"><i class="fas fa-cogs"></i> الإجراءات</th>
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
                            <td><?php echo htmlspecialchars($advance['date']); ?></td>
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
</main>

<script>
function filterReturnsTable() {
    const input = document.getElementById('search-returns');
    const filter = input.value.trim().toLowerCase();
    const rows = document.querySelectorAll('#returns-table tbody tr.return-row');
    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(filter) ? '' : 'none';
    });
}
</script>

<?php require_once __DIR__ . '/../footer.php'; ?>

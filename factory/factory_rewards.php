<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
    $factory_id = $_GET['factory_id'] ?? 0;
    if (!$factory_id) {
        throw new Exception("معرف المصنع غير موجود.");
    }

    $factory = $db->prepare("SELECT name FROM factories WHERE id = ?");
    $factory->execute([$factory_id]);
    $factory_data = $factory->fetch(PDO::FETCH_ASSOC);
    if (!$factory_data) {
        throw new Exception("المصنع غير موجود.");
    }

    $notesColumnStmt = $db->query("SHOW COLUMNS FROM factory_rewards LIKE 'notes'");
    if (!$notesColumnStmt->fetch(PDO::FETCH_ASSOC)) {
        $db->exec("ALTER TABLE factory_rewards ADD COLUMN notes TEXT NULL AFTER amount");
    }

    $tableCollationStmt = $db->query("SHOW TABLE STATUS LIKE 'factory_rewards'");
    $tableStatus = $tableCollationStmt->fetch(PDO::FETCH_ASSOC);
    if ($tableStatus && stripos($tableStatus['Collation'] ?? '', 'utf8mb4_') !== 0) {
        $db->exec("ALTER TABLE factory_rewards CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    $current_date = date('Y-m-d');
    $success_message = '';
    $success = $_GET['success'] ?? '';
    if ($success === 'added') {
        $success_message = "تم إضافة المكافأة بنجاح.";
    } elseif ($success === 'updated') {
        $success_message = "تم تعديل المكافأة بنجاح.";
    } elseif ($success === 'deleted') {
        $success_message = "تم حذف المكافأة بنجاح.";
    }

    $edit_id = intval($_GET['edit_id'] ?? 0);
    $edit_reward = null;
    if ($edit_id) {
        $stmt = $db->prepare("SELECT id, amount, notes, date FROM factory_rewards WHERE id = ? AND factory_id = ?");
        $stmt->execute([$edit_id, $factory_id]);
        $edit_reward = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$edit_reward) {
            throw new Exception("المكافأة غير موجودة.");
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_reward'])) {
        $amount = floatval($_POST['amount'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');
        $date = $_POST['date'] ?? $current_date;
        if ($amount > 0 && $date) {
            $stmt = $db->prepare("INSERT INTO factory_rewards (factory_id, amount, notes, date) VALUES (?, ?, ?, ?)");
            $stmt->execute([$factory_id, $amount, $notes, $date]);
            header("Location: factory_rewards.php?factory_id=$factory_id&success=added");
            exit;
        } else {
            $error = "يرجى إدخال مبلغ صحيح وتاريخ صالح.";
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_reward'])) {
        $reward_id = intval($_POST['reward_id'] ?? 0);
        $amount = floatval($_POST['amount'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');
        $date = $_POST['date'] ?? $current_date;
        if ($reward_id && $amount > 0 && $date) {
            $stmt = $db->prepare("UPDATE factory_rewards SET amount = ?, notes = ?, date = ? WHERE id = ? AND factory_id = ?");
            $stmt->execute([$amount, $notes, $date, $reward_id, $factory_id]);
            header("Location: factory_rewards.php?factory_id=$factory_id&success=updated");
            exit;
        } else {
            $error = "يرجى إدخال مبلغ صحيح وتاريخ صالح.";
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_reward'])) {
        $reward_id = intval($_POST['reward_id'] ?? 0);
        if ($reward_id) {
            $stmt = $db->prepare("DELETE FROM factory_rewards WHERE id = ? AND factory_id = ?");
            $stmt->execute([$reward_id, $factory_id]);
            header("Location: factory_rewards.php?factory_id=$factory_id&success=deleted");
            exit;
        } else {
            $error = "تعذر حذف المكافأة. حاول مرة أخرى.";
        }
    }

    $stmt = $db->prepare("SELECT id, amount, notes, date FROM factory_rewards WHERE factory_id = ? ORDER BY date DESC, id DESC");
    $stmt->execute([$factory_id]);
    $rewards = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في factory_rewards.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}
?>

<main class="settings-container">
    <div class="page-header">
        <div>
            <h1 class="page-title"><i class="fas fa-gift"></i> المكافآت وحوافز الإنتاج - <?php echo htmlspecialchars($factory_data['name']); ?></h1>
            <p class="page-subtitle">تسجيل وإدارة المكافآت التشغيلية وحوافز الإنجاز الممنوحة للمصنع.</p>
        </div>
        <div class="top-actions">
            <a href="factory_returns.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                <i class="fas fa-undo"></i> <span>الرجوع (الوارد)</span>
            </a>
            <a href="factory_details.php?id=<?php echo $factory_id; ?>" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> <span>تفاصيل المصنع</span>
            </a>
        </div>
    </div>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger" style="margin-bottom: var(--space-4);">
            <i class="fas fa-exclamation-circle"></i>
            <div><?php echo htmlspecialchars($error); ?></div>
        </div>
    <?php elseif (!empty($success_message)): ?>
        <div class="alert alert-success" style="margin-bottom: var(--space-4);">
            <i class="fas fa-check-circle"></i>
            <div><?php echo htmlspecialchars($success_message); ?></div>
        </div>
    <?php endif; ?>

    <!-- Reward Form Card -->
    <div class="card" style="margin-bottom: var(--space-6);">
        <div class="card-header">
            <h2 class="card-title">
                <i class="fas fa-<?php echo $edit_reward ? 'edit' : 'plus-circle'; ?>"></i> 
                <?php echo $edit_reward ? 'تعديل بيانات المكافأة' : 'إضافة مكافأة جديدة'; ?>
            </h2>
            <span class="badge badge-success"><i class="fas fa-gift"></i> حافز تشغيل</span>
        </div>
        
        <?php if ($edit_reward): ?>
            <form method="POST">
                <input type="hidden" name="reward_id" value="<?php echo $edit_reward['id']; ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="amount"><i class="fas fa-money-bill-wave"></i> قيمة المكافأة (جنيه)</label>
                        <input type="number" id="amount" name="amount" step="0.01" min="0" value="<?php echo htmlspecialchars($edit_reward['amount']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="date"><i class="fas fa-calendar"></i> تاريخ المكافأة</label>
                        <input type="date" id="date" name="date" value="<?php echo htmlspecialchars($edit_reward['date']); ?>" required>
                    </div>
                </div>
                <div class="form-group" style="margin-top: var(--space-3);">
                    <label for="notes"><i class="fas fa-comment"></i> الملاحظات وسبب المكافأة</label>
                    <textarea id="notes" name="notes" rows="2" placeholder="اكتب ملاحظات وسبب المكافأة..."><?php echo htmlspecialchars($edit_reward['notes'] ?? ''); ?></textarea>
                </div>
                <div style="margin-top: var(--space-4); display: flex; gap: var(--space-2); justify-content: flex-end;">
                    <a href="factory_rewards.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">إلغاء</a>
                    <button type="submit" name="update_reward" class="btn btn-primary">
                        <i class="fas fa-save"></i> <span>حفظ التعديلات</span>
                    </button>
                </div>
            </form>
        <?php else: ?>
            <form method="POST">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="amount"><i class="fas fa-money-bill-wave"></i> قيمة المكافأة (جنيه)</label>
                        <input type="number" id="amount" name="amount" step="0.01" min="0" placeholder="0.00" required>
                    </div>
                    <div class="form-group">
                        <label for="date"><i class="fas fa-calendar"></i> تاريخ المكافأة</label>
                        <input type="date" id="date" name="date" value="<?php echo $current_date; ?>" required>
                    </div>
                </div>
                <div class="form-group" style="margin-top: var(--space-3);">
                    <label for="notes"><i class="fas fa-comment"></i> الملاحظات وسبب المكافأة (اختياري)</label>
                    <textarea id="notes" name="notes" rows="2" placeholder="اكتب ملاحظات وسبب المكافأة..."></textarea>
                </div>
                <div style="margin-top: var(--space-4); display: flex; justify-content: flex-end;">
                    <button type="submit" name="add_reward" class="btn btn-primary">
                        <i class="fas fa-save"></i> <span>تسجيل المكافأة</span>
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <!-- Rewards List Card -->
    <div class="card" style="margin-bottom: var(--space-6);">
        <div class="card-header">
            <h2 class="card-title"><i class="fas fa-list"></i> سجل مكافآت المصنع</h2>
            <span class="badge badge-primary"><?php echo count($rewards); ?> مكافآت</span>
        </div>
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th style="width: 8%;"><i class="fas fa-list-ol"></i> #</th>
                        <th style="width: 22%;"><i class="fas fa-money-bill"></i> قيمة المكافأة</th>
                        <th><i class="fas fa-comment"></i> الملاحظات</th>
                        <th style="width: 18%;"><i class="fas fa-calendar"></i> التاريخ</th>
                        <th style="width: 14%;"><i class="fas fa-cogs"></i> الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($rewards)): ?>
                        <?php foreach ($rewards as $index => $reward): ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td style="font-weight: 700; color: var(--success);"><?php echo number_format($reward['amount'], 2); ?> ج.م</td>
                                <td class="notes-td" style="text-align: right;"><?php echo htmlspecialchars($reward['notes'] ?: '-'); ?></td>
                                <td><?php echo htmlspecialchars($reward['date']); ?></td>
                                <td>
                                    <div class="small-action-buttons" style="display: flex; gap: var(--space-1); justify-content: center;">
                                        <a href="factory_rewards.php?factory_id=<?php echo $factory_id; ?>&edit_id=<?php echo $reward['id']; ?>" class="btn btn-secondary btn-sm" title="تعديل">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <form method="POST" onsubmit="return confirm('هل أنت متأكد من حذف هذه المكافأة؟');" style="display: inline;">
                                            <input type="hidden" name="reward_id" value="<?php echo $reward['id']; ?>">
                                            <button type="submit" name="delete_reward" class="btn btn-danger btn-sm" title="حذف">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="5" style="text-align: center; color: var(--text-muted); padding: var(--space-5);">لا توجد مكافآت مسجلة لهذا المصنع حتى الآن</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>

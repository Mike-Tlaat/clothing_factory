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

    $current_date = date('Y-m-d');
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_discount'])) {
        $amount = floatval($_POST['amount'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');
        $date = $_POST['date'] ?? $current_date;
        if ($amount > 0) {
            $stmt = $db->prepare("INSERT INTO factory_discounts (factory_id, amount, notes, date) VALUES (?, ?, ?, ?)");
            $stmt->execute([$factory_id, $amount, $notes, $date]);
            header("Location: ../factory/factory_returns.php?factory_id=$factory_id");
            exit;
        } else {
            $error = "يجب أن يكون المبلغ أكبر من صفر.";
        }
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في add_discount.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
}
?>

<main>
    <?php if (isset($error)): ?>
        <p class="error"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>
    
    <h1><i class="fas fa-cut"></i> إضافة خصم - <?php echo htmlspecialchars($factory_data['name']); ?></h1>
    <form method="POST">
        <label for="amount"><i class="fas fa-money-bill"></i> المبلغ</label>
        <input type="number" name="amount" step="0.01" min="0" required>
        <label for="notes"><i class="fas fa-sticky-note"></i> الملاحظات</label>
        <textarea name="notes"></textarea>
        <label for="date"><i class="fas fa-calendar"></i> التاريخ</label>
        <input type="date" name="date" value="<?php echo $current_date; ?>" required>
        <div style="margin-top: var(--space-4); display: flex; gap: var(--space-2); justify-content: flex-end;">
            <a href="../factory/factory_returns.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">إلغاء</a>
            <button type="submit" name="add_discount" class="btn btn-primary"><i class="fas fa-save"></i> حفظ</button>
        </div>
    </form>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
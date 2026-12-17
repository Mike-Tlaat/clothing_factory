<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

$current_date = date('Y-m-d\TH:i');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_income'])) {
    $amount = $_POST['amount'] ?? 0;
    $notes = $_POST['notes'] ?? '';
    $date = $_POST['date'] ?? date('Y-m-d H:i:s');

    if ($amount > 0) {
        try {
            $stmt = $db->prepare("INSERT INTO daily_income (amount, notes, date) VALUES (?, ?, ?)");
            $stmt->execute([$amount, $notes, $date]);
            file_put_contents(__DIR__ . '/../debug.log', "تم إضافة دخل يومي: المبلغ=$amount, الملاحظات=$notes, التاريخ=$date\n", FILE_APPEND);
            header("Location: daily_expenses_index.php");
            exit;
        } catch (PDOException $e) {
            file_put_contents(__DIR__ . '/../debug.log', "خطأ في إضافة الدخل اليومي: " . $e->getMessage() . "\n", FILE_APPEND);
            $error = "خطأ أثناء إضافة الدخل: " . $e->getMessage();
        }
    } else {
        $error = "يرجى إدخال مبلغ صالح أكبر من 0.";
    }
}
?>

<main>
    <h1><i class="fas fa-money-bill"></i> إضافة الدخل اليومي</h1>
    <?php if (isset($error)): ?>
        <p class="error"><?php echo htmlspecialchars($error); ?></p>
    <?php endif; ?>
    <form method="POST">
        <div class="form-group">
            <label for="amount"><i class="fas fa-money-bill"></i> المبلغ (جنيه)</label>
            <input type="number" name="amount" id="amount" step="0.01" min="0" required>
        </div>
        <div class="form-group">
            <label for="date"><i class="fas fa-calendar-alt"></i> التاريخ والوقت</label>
            <input type="datetime-local" name="date" id="date" value="<?php echo htmlspecialchars($current_date); ?>" required>
        </div>
        <div class="form-group">
            <label for="notes"><i class="fas fa-sticky-note"></i> ملاحظات</label>
            <textarea name="notes" id="notes"></textarea>
        </div>
        <button type="submit" name="add_income" class="btn btn-primary"><i class="fas fa-save"></i> حفظ</button>
    </form>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
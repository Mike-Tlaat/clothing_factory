<?php
require_once __DIR__ . '/../config.php';

$show_summary = false;
$factories_net_total = 0;
$expenses_summary = 0;
$expenses_data = [];
$total_net = 0;
$errors = [];
$factory_name = getFactoryName();
$factory_logo = getFactoryLogo();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['show_summary'])) {
    $summary_start_date = $_POST['summary_start_date'] ?? '';
    $summary_end_date = $_POST['summary_end_date'] ?? '';
    header("Location: overall_summary_view.php?summary_start_date=" . urlencode($summary_start_date) . "&summary_end_date=" . urlencode($summary_end_date));
    exit;
}

require_once __DIR__ . '/../header.php';
?>

<main>
    <img src="<?php echo htmlspecialchars($factory_logo); ?>" class="print-logo" alt="شعار المصنع">
    <h3><?php echo nl2br(htmlspecialchars($factory_name)); ?></h3>
    <h1><i class="fas fa-chart-line"></i> الملخص الشامل للإجماليات</h1>

    <form method="GET" action="overall_summary_view.php">
        <div class="form-group">
            <label for="summary_start_date"><i class="fas fa-calendar-alt"></i> من تاريخ</label>
            <input type="date" name="summary_start_date" id="summary_start_date" value="<?php echo date('Y-m-01'); ?>" required>
        </div>
        <div class="form-group">
            <label for="summary_end_date"><i class="fas fa-calendar-alt"></i> إلى تاريخ</label>
            <input type="date" name="summary_end_date" id="summary_end_date" value="<?php echo date('Y-m-d'); ?>" required>
        </div>
        <button type="submit" class="btn btn-primary"><i class="fas fa-eye"></i> عرض الملخص في صفحة منفصلة</button>
    </form>

    <?php if (!empty($errors)): ?>
        <div class="error">
            <i class="fas fa-exclamation-circle"></i>
            <?php foreach ($errors as $error): ?>
                <p><?php echo htmlspecialchars($error); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>

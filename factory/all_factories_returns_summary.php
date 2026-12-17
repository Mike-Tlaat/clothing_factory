<?php
require_once __DIR__ . '/../config.php';

$show_summary = false;
$factories_summary = [];
$total_net = 0;
$total_discounts = 0;
$sort_order = 'desc';

$summary_start_date = '';
$summary_end_date = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['show_summary'])) {
    $summary_start_date = $_POST['summary_start_date'] ?? '';
    $summary_end_date = $_POST['summary_end_date'] ?? '';
    $sort_order = strtolower(trim($_POST['sort_order'] ?? 'desc'));
    header("Location: all_factories_returns_view.php?summary_start_date=" . urlencode($summary_start_date) . "&summary_end_date=" . urlencode($summary_end_date) . "&sort_order=" . urlencode($sort_order));
    exit;
}

$print_url = '';
if ($show_summary) {
    $print_url = 'factory_summary_print.php?' . http_build_query([
        'start_date' => $summary_start_date,
        'end_date' => $summary_end_date,
        'sort_order' => $sort_order
    ]);
}
require_once __DIR__ . '/../header.php';
?>

<div class="settings-container" style="max-width: 1400px; margin: 0 auto; padding: var(--spacing-xl) var(--spacing-md);">
    <!-- Page Header -->
    <div class="page-header" style="margin-bottom: var(--spacing-xl);">
        <div class="page-title-wrap">
            <h1 class="page-title" style="display: flex; align-items: center; gap: 10px; margin: 0 0 6px 0; font-size: 1.6rem; font-weight: 700; color: var(--text-color);">
                <i class="fas fa-chart-pie" style="color: var(--primary-color);"></i> إجمالي الرجوع والملخص المالي لكل المصانع
            </h1>
            <p class="page-subtitle" style="margin: 0; color: var(--text-muted); font-size: 0.95rem;">
                تقرير تجميعي لحسابات الرجوع، السُلف، الخصومات، والمكافآت لجميع المصانع خلال فترة زمنية محددة
            </p>
        </div>
        <div class="top-actions" style="display: flex; gap: var(--spacing-sm); align-items: center; flex-wrap: wrap;">
            <?php if ($print_url): ?>
                <a href="<?php echo htmlspecialchars($print_url); ?>" class="btn btn-primary" target="_blank" rel="noopener">
                    <i class="fas fa-print"></i> طباعة التقرير
                </a>
            <?php endif; ?>
            <a href="factories_index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> دليل المصانع
            </a>
        </div>
    </div>

    <!-- Filter Card -->
    <div class="card no-print" style="margin-bottom: var(--spacing-xl);">
        <div class="card-header" style="padding: var(--spacing-md) var(--spacing-lg); border-bottom: 1px solid var(--border-color); display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-filter" style="color: var(--primary-color);"></i>
            <h3 class="card-title" style="margin: 0; font-size: 1.1rem; font-weight: 600;">تحديد الفترة الزمنية وخيارات الترتيب</h3>
        </div>
        <div class="card-body" style="padding: var(--spacing-lg);">
            <form method="GET" action="all_factories_returns_view.php">
                <div class="form-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: var(--spacing-md); align-items: end;">
                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="summary_start_date" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-calendar-alt" style="color: var(--primary-color);"></i> من تاريخ
                        </label>
                        <input type="date" name="summary_start_date" id="summary_start_date" value="<?php echo date('Y-m-01'); ?>" required class="form-control">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="summary_end_date" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-calendar-alt" style="color: var(--primary-color);"></i> إلى تاريخ
                        </label>
                        <input type="date" name="summary_end_date" id="summary_end_date" value="<?php echo date('Y-m-d'); ?>" required class="form-control">
                    </div>

                    <div class="form-group" style="display: flex; flex-direction: column; gap: 6px;">
                        <label for="sort_order" style="font-weight: 600; font-size: 0.9rem; color: var(--text-color);">
                            <i class="fas fa-sort" style="color: var(--primary-color);"></i> ترتيب حسب الصافي
                        </label>
                        <select name="sort_order" id="sort_order" class="form-control">
                            <option value="desc">الأعلى صافي أولاً</option>
                            <option value="asc">الأقل صافي أولاً</option>
                        </select>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <button type="submit" class="btn btn-primary" style="width: 100%; height: 42px;">
                            <i class="fas fa-search"></i> عرض الملخص في صفحة منفصلة
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

</div>

<?php require_once __DIR__ . '/../footer.php'; ?>

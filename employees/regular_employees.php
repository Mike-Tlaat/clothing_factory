<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

// تهيئة المتغيرات بشكل افتراضي
$regular_employees = [];
$total_regular_employees = 0;
$errors = [];

try {
    $start_date = $_GET['start_date'] ?? date('Y-m-01');
    $end_date = $_GET['end_date'] ?? date('Y-m-t', strtotime($start_date));

    $start_date = date('Y-m-d', strtotime($start_date));
    $end_date = date('Y-m-d', strtotime($end_date));

    if (strtotime($end_date) < strtotime($start_date)) {
        $end_date = $start_date;
    }

    // استعلام لجلب العمال العاديين المنتظمين
    $query = "
        SELECT 
            e.id,
            e.name,
            e.employee_type
        FROM employees e
        WHERE e.is_deleted = 0
        AND e.employee_type != 'production'
        AND e.id IN (
            SELECT a.employee_id
            FROM attendance a
            WHERE a.date BETWEEN :start_date AND :end_date
            AND a.late_hours = 0
            GROUP BY a.employee_id
            HAVING COUNT(DISTINCT a.date) = (
                SELECT COUNT(*) 
                FROM calendar c
                WHERE c.date BETWEEN :start_date AND :end_date
                AND c.is_friday = 0
            )
        )
        ORDER BY e.name
    ";

    $stmt = $db->prepare($query);
    $stmt->execute([
        ':start_date' => $start_date,
        ':end_date' => $end_date
    ]);
    $regular_employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // إجمالي عدد العمال المنتظمين
    $total_regular_employees = count($regular_employees);

} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في regular_employees.php: " . $e->getMessage() . " | Query: $query | Start: $start_date | End: $end_date\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء جلب بيانات العمال المنتظمين.';
}
?>

<main class="settings-container">
    <div class="page-header">
        <div>
            <h1 class="page-title"><i class="fas fa-user-check"></i> العمال المنتظمون</h1>
            <p class="page-subtitle">كشف بأسماء العمال الذين حققوا نسبة الحضور الكاملة دون تسجيل أي تأخير خلال الفترة المحددة.</p>
        </div>
        <div class="top-actions">
            <a href="employees_index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-right"></i> <span>إدارة العاملين</span>
            </a>
        </div>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger mb-4">
            <i class="fas fa-exclamation-circle"></i>
            <div><?php echo htmlspecialchars($errors[0]); ?></div>
        </div>
    <?php endif; ?>

    <!-- Date Range Filter Card -->
    <div class="toolbar-card">
        <form method="GET" style="display: flex; gap: var(--space-3); flex-wrap: wrap; align-items: flex-end; width: 100%;">
            <div class="form-group" style="margin: 0; min-width: 180px;">
                <label for="start_date"><i class="fas fa-calendar-alt"></i> من تاريخ:</label>
                <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>" required>
            </div>
            <div class="form-group" style="margin: 0; min-width: 180px;">
                <label for="end_date"><i class="fas fa-calendar-alt"></i> إلى تاريخ:</label>
                <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>" required>
            </div>
            <button type="submit" class="btn btn-primary" style="height: 42px;">
                <i class="fas fa-filter"></i> <span>عرض التقرير</span>
            </button>
        </form>
    </div>

    <!-- Summary KPI Card -->
    <div class="stats-grid mb-5">
        <div class="stat-card">
            <div class="stat-icon success">
                <i class="fas fa-award"></i>
            </div>
            <div class="info">
                <p>إجمالي العمال المنتظمين في هذه الفترة</p>
                <h3><?php echo number_format($total_regular_employees); ?> <span style="font-size: 0.85rem; font-weight: normal; color: var(--text-muted);">عامل منتظم</span></h3>
            </div>
        </div>
    </div>

    <!-- Data Table Card -->
    <div class="card table-card" style="padding: 0; overflow: hidden;">
        <div class="table-wrap">
            <table class="table-striped">
                <thead>
                    <tr>
                        <th style="width: 90px;"><i class="fas fa-id-badge"></i> ID</th>
                        <th><i class="fas fa-user"></i> اسم العامل</th>
                        <th style="width: 140px;"><i class="fas fa-user-check"></i> الحالة</th>
                        <th style="width: 160px;"><i class="fas fa-cogs"></i> الإجراءات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($regular_employees)): ?>
                        <?php foreach ($regular_employees as $employee): ?>
                        <tr>
                            <td><span style="font-weight: 700; color: var(--primary);"><?php echo htmlspecialchars($employee['id']); ?></span></td>
                            <td style="text-align: right; font-weight: 700;"><?php echo htmlspecialchars($employee['name']); ?></td>
                            <td><span class="badge badge-regular">عادي منتظم</span></td>
                            <td>
                                <a href="../salaries/salaries_view.php?id=<?php echo urlencode($employee['id']); ?>&month=<?php echo date('Y-m', strtotime($start_date)); ?>" class="btn btn-sm btn-primary">
                                    <i class="fas fa-file-invoice-dollar"></i> <span>تفاصيل المرتب</span>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" style="padding: var(--space-6); color: var(--text-muted);">
                                <i class="fas fa-calendar-times" style="font-size: 2rem; margin-bottom: var(--space-2); display: block; opacity: 0.5;"></i>
                                لا يوجد عمال منتظمون بدون تأخير في هذه الفترة المحددة.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div style="padding: var(--space-3) var(--space-4); background-color: var(--bg-subtle); border-top: 1px solid var(--border-color); display: flex; align-items: center; justify-content: space-between; font-size: var(--font-size-sm); color: var(--text-muted);">
            <div><i class="fas fa-check-circle" style="color: var(--success);"></i> الفترة من <?php echo htmlspecialchars($start_date); ?> إلى <?php echo htmlspecialchars($end_date); ?></div>
            <div>إجمالي المنتظمين: <?php echo $total_regular_employees; ?></div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>

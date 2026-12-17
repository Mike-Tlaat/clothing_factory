<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
    $factory_id = $_GET['id'] ?? 0;
    if (!$factory_id) {
        throw new Exception("معرف المصنع غير موجود.");
    }
    $factory_stmt = $db->prepare("SELECT id, name, phone FROM factories WHERE id = ?");
    $factory_stmt->execute([$factory_id]);
    $factory = $factory_stmt->fetch(PDO::FETCH_ASSOC);
    if (!$factory) {
        throw new Exception("المصنع غير موجود.");
    }
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في factory_details.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $error = $e->getMessage();
    header("Location: factories_index.php?error=" . urlencode($error));
    exit;
}
?>

<style>
/* Clean Action Tile styles for single factory */
.single-factory-hub {
    background: var(--bg-surface);
    border: 1px solid var(--border-color);
    border-radius: 14px;
    box-shadow: var(--shadow-sm);
    margin-bottom: 24px;
    overflow: hidden;
}
.single-factory-header {
    padding: 16px 22px;
    background: var(--bg-subtle);
    border-bottom: 1px solid var(--border-color);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}
.single-factory-body {
    padding: 20px 22px;
    display: flex;
    flex-direction: column;
    gap: 18px;
}
.fac-row {
    display: flex;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    padding-bottom: 16px;
    border-bottom: 1px solid var(--border-color-subtle);
}
.fac-row:last-child {
    padding-bottom: 0;
    border-bottom: none;
}
.fac-row-label {
    min-width: 175px;
    display: flex;
    align-items: center;
    gap: 10px;
    font-weight: 700;
    font-size: 0.95rem;
    color: var(--text-color);
    flex-shrink: 0;
}
.fac-row-badge {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.95rem;
    flex-shrink: 0;
}
.fac-buttons-wrap {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
    flex: 1;
}
.fac-action-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 10px 18px;
    border-radius: 8px;
    font-size: 0.92rem;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
    transition: all 0.2s ease;
    cursor: pointer;
    box-shadow: 0 1px 2px rgba(0,0,0,0.03);
}
.fac-action-btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 3px 8px rgba(0,0,0,0.08);
}
.fac-action-btn i {
    font-size: 0.95rem;
}

/* Color palettes */
.fac-btn-blue {
    background: rgba(37, 99, 235, 0.08);
    border: 1px solid rgba(37, 99, 235, 0.25);
    color: #2563eb;
}
.fac-btn-blue:hover {
    background: rgba(37, 99, 235, 0.16);
    color: #1d4ed8;
}
[data-mode="dark"] .fac-btn-blue {
    background: rgba(59, 130, 246, 0.16);
    border-color: rgba(59, 130, 246, 0.35);
    color: #60a5fa;
}

.fac-btn-emerald {
    background: rgba(16, 185, 129, 0.08);
    border: 1px solid rgba(16, 185, 129, 0.25);
    color: #059669;
}
.fac-btn-emerald:hover {
    background: rgba(16, 185, 129, 0.16);
    color: #047857;
}
[data-mode="dark"] .fac-btn-emerald {
    background: rgba(16, 185, 129, 0.16);
    border-color: rgba(16, 185, 129, 0.35);
    color: #34d399;
}

.fac-btn-amber {
    background: rgba(217, 119, 6, 0.08);
    border: 1px solid rgba(217, 119, 6, 0.25);
    color: #d97706;
}
.fac-btn-amber:hover {
    background: rgba(217, 119, 6, 0.16);
    color: #b45309;
}
[data-mode="dark"] .fac-btn-amber {
    background: rgba(245, 158, 11, 0.16);
    border-color: rgba(245, 158, 11, 0.35);
    color: #fbbf24;
}

.fac-btn-purple {
    background: rgba(139, 92, 246, 0.08);
    border: 1px solid rgba(139, 92, 246, 0.25);
    color: #7c3aed;
}
.fac-btn-purple:hover {
    background: rgba(139, 92, 246, 0.16);
    color: #6d28d9;
}
[data-mode="dark"] .fac-btn-purple {
    background: rgba(168, 85, 247, 0.16);
    border-color: rgba(168, 85, 247, 0.35);
    color: #c084fc;
}
</style>

<main class="settings-container">

    <!-- Top Action Bar -->
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: var(--spacing-lg); flex-wrap: wrap; gap: 12px;">
        <a href="factories_index.php" class="btn btn-secondary" style="display: inline-flex; align-items: center; gap: 8px; font-weight: 600;">
            <i class="fas fa-arrow-right"></i> <span>رجوع لقائمة المصانع</span>
        </a>
        <div style="display: flex; gap: 8px; align-items: center;">
            <span class="badge" style="padding: 6px 12px; border-radius: 20px; background: rgba(79, 70, 229, 0.1); color: var(--primary-color); font-weight: 700; font-size: 0.88rem;">
                <i class="fas fa-hashtag"></i> كود المصنع: <?php echo $factory_id; ?>
            </span>
            <span class="badge" style="padding: 6px 12px; border-radius: 20px; background: rgba(16, 185, 129, 0.1); color: #059669; font-weight: 700; font-size: 0.88rem;">
                <i class="fas fa-phone"></i> <?php echo htmlspecialchars($factory['phone'] ?: 'بدون هاتف'); ?>
            </span>
        </div>
    </div>

    <!-- Factory Hero Header -->
    <div class="card" style="margin-bottom: var(--spacing-xl); background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 14px; padding: 18px 24px; box-shadow: var(--shadow-sm);">
        <div style="display: flex; align-items: center; gap: 16px; flex-wrap: wrap;">
            <div style="width: 52px; height: 52px; border-radius: 12px; background: var(--primary); color: var(--primary-contrast); display: flex; align-items: center; justify-content: center; font-size: 1.5rem; flex-shrink: 0; box-shadow: var(--shadow-sm);">
                <i class="fas fa-industry"></i>
            </div>
            <div>
                <h1 style="margin: 0 0 4px 0; font-size: 1.55rem; font-weight: 800; color: var(--text-color);">
                    مركز عمليات: <?php echo htmlspecialchars($factory['name']); ?>
                </h1>
                <p style="margin: 0; font-size: 0.92rem; color: var(--text-muted);">
                    جميع العمليات والإجراءات الخاصة بـ <strong style="color: var(--text-color);"><?php echo htmlspecialchars($factory['name']); ?></strong> فقط لا غير.
                </p>
            </div>
        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- DEDICATED OPERATIONS HUB FOR THIS FACTORY ONLY (فقط لا غير ما يخص هذا المصنع) -->
    <!-- ========================================================================= -->
    <div class="single-factory-hub">
        <div class="single-factory-header">
            <div style="display: flex; align-items: center; gap: 10px;">
                <i class="fas fa-cogs" style="color: var(--primary-color); font-size: 1.15rem;"></i>
                <h2 style="margin: 0; font-size: 1.1rem; font-weight: 700; color: var(--text-color);">
                    لوحة تحكم وعمليات المصنع
                </h2>
            </div>
            <span class="badge" style="background: rgba(16, 185, 129, 0.1); color: #059669; font-size: 0.8rem; padding: 4px 10px; border-radius: 20px; font-weight: 600;">
                <i class="fas fa-check-circle"></i> عمليات خاصة بهذا المصنع حصراً
            </span>
        </div>

        <div class="single-factory-body">

            <!-- 1. حركة الإنتاج والتشغيل (Blue) -->
            <div class="fac-row">
                <div class="fac-row-label">
                    <span class="fac-row-badge fac-badge-blue">
                        <i class="fas fa-dolly"></i>
                    </span>
                    <span>حركة التشغيل والإنتاج:</span>
                </div>
                <div class="fac-buttons-wrap">
                    <a href="factory_outputs.php?factory_id=<?php echo urlencode($factory_id); ?>" class="fac-action-btn fac-btn-blue">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>الخروج (الصادر للمصنع)</span>
                    </a>
                    <a href="factory_returns.php?factory_id=<?php echo urlencode($factory_id); ?>" class="fac-action-btn fac-btn-blue">
                        <i class="fas fa-undo"></i>
                        <span>الرجوع (الوارد الجاهز)</span>
                    </a>
                    <a href="calculate_difference_form.php?factory_id=<?php echo urlencode($factory_id); ?>" class="fac-action-btn fac-btn-blue">
                        <i class="fas fa-balance-scale"></i>
                        <span>حساب الفروق بين الخروج والرجوع</span>
                    </a>
                </div>
            </div>

            <!-- 2. الحسابات والماليات والسُلف (Emerald) -->
            <div class="fac-row">
                <div class="fac-row-label">
                    <span class="fac-row-badge fac-badge-emerald">
                        <i class="fas fa-wallet"></i>
                    </span>
                    <span>الماليات والسُلف:</span>
                </div>
                <div class="fac-buttons-wrap">
                    <a href="factory_advance_details.php?id=<?php echo urlencode($factory_id); ?>" class="fac-action-btn fac-btn-emerald">
                        <i class="fas fa-hand-holding-usd"></i>
                        <span>كشف سُلف ورصيد المصنع</span>
                    </a>
                    <a href="factory_rewards.php?factory_id=<?php echo urlencode($factory_id); ?>" class="fac-action-btn fac-btn-emerald">
                        <i class="fas fa-gift"></i>
                        <span>مكافآت وحوافز المصنع</span>
                    </a>
                </div>
            </div>

            <!-- 3. قوائم التسعير المعتمدة لهذا المصنع (Amber) -->
            <div class="fac-row">
                <div class="fac-row-label">
                    <span class="fac-row-badge fac-badge-amber">
                        <i class="fas fa-tags"></i>
                    </span>
                    <span>قوائم التسعير والخامات:</span>
                </div>
                <div class="fac-buttons-wrap">
                    <a href="factory_prices.php?factory_id=<?php echo urlencode($factory_id); ?>" class="fac-action-btn fac-btn-amber">
                        <i class="fas fa-list-alt"></i>
                        <span>كشف أسعار المصنعية (القطع)</span>
                    </a>
                    <a href="thread_prices.php?factory_id=<?php echo urlencode($factory_id); ?>" class="fac-action-btn fac-btn-amber">
                        <i class="fas fa-circle-notch"></i>
                        <span>أسعار خيط المصنع</span>
                    </a>
                    <a href="elastic_prices.php?factory_id=<?php echo urlencode($factory_id); ?>" class="fac-action-btn fac-btn-amber">
                        <i class="fas fa-tags"></i>
                        <span>أسعار أستك المصنع</span>
                    </a>
                </div>
            </div>

            <!-- 4. الطباعة وكشوف الحساب لهذا المصنع فقط (Purple) -->
            <div class="fac-row">
                <div class="fac-row-label">
                    <span class="fac-row-badge fac-badge-purple">
                        <i class="fas fa-print"></i>
                    </span>
                    <span>طباعة تقارير هذا المصنع:</span>
                </div>
                <div class="fac-buttons-wrap">
                    <a href="factory_outputs.php?factory_id=<?php echo urlencode($factory_id); ?>" class="fac-action-btn fac-btn-purple">
                        <i class="fas fa-print"></i>
                        <span>طباعة كشف خروج المصنع</span>
                    </a>
                    <a href="factory_returns.php?factory_id=<?php echo urlencode($factory_id); ?>" class="fac-action-btn fac-btn-purple">
                        <i class="fas fa-file-invoice-dollar"></i>
                        <span>طباعة كشف حساب رجوع المصنع</span>
                    </a>
                </div>
            </div>

        </div>
    </div>

</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
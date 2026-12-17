<?php
require_once __DIR__ . '/../config.php';

// حساب أرصدة المصانع
$factory_advances = $db->query("
    SELECT fa.*, f.name AS factory_name 
    FROM factory_cash_advances fa 
    JOIN factories f ON fa.factory_id = f.id
    ORDER BY fa.date DESC
")->fetchAll(PDO::FETCH_ASSOC);

$factory_debts = 0;
$factory_debts_count = 0;
$factory_receivables = 0;
$factory_receivables_count = 0;

$factory_temp_balances = [];
foreach ($factory_advances as $advance) {
    $fid = $advance['factory_id'];
    if (!isset($factory_temp_balances[$fid])) {
        $factory_temp_balances[$fid] = 0;
    }
    if ($advance['type'] === 'deposit') {
        $factory_temp_balances[$fid] += (float)$advance['amount'];
    } else {
        $factory_temp_balances[$fid] -= (float)$advance['amount'];
    }
}

foreach ($factory_temp_balances as $bal) {
    if ($bal < 0) {
        $factory_debts += abs($bal);
        $factory_debts_count++;
    } elseif ($bal > 0) {
        $factory_receivables += $bal;
        $factory_receivables_count++;
    }
}

// حساب أرصدة الموردين
$supplier_advances = $db->query("
    SELECT sa.*, s.name AS supplier_name 
    FROM supplier_child_advances sa 
    JOIN suppliers s ON sa.supplier_id = s.id
    ORDER BY sa.date DESC
")->fetchAll(PDO::FETCH_ASSOC);

$supplier_debts = 0;
$supplier_debts_count = 0;
$supplier_receivables = 0;
$supplier_receivables_count = 0;

$supplier_temp_balances = [];
foreach ($supplier_advances as $advance) {
    $sid = $advance['supplier_id'];
    if (!isset($supplier_temp_balances[$sid])) {
        $supplier_temp_balances[$sid] = 0;
    }
    if ($advance['type'] === 'deposit') {
        $supplier_temp_balances[$sid] += (float)$advance['amount'];
    } else {
        $supplier_temp_balances[$sid] -= (float)$advance['amount'];
    }
}

foreach ($supplier_temp_balances as $bal) {
    if ($bal < 0) {
        $supplier_debts += abs($bal);
        $supplier_debts_count++;
    } elseif ($bal > 0) {
        $supplier_receivables += $bal;
        $supplier_receivables_count++;
    }
}

$total_debts = $factory_debts + $supplier_debts;
$total_debts_entities = $factory_debts_count + $supplier_debts_count;

$total_receivables = $factory_receivables + $supplier_receivables;
$total_receivables_entities = $factory_receivables_count + $supplier_receivables_count;

$net_position = $total_receivables - $total_debts;

require_once __DIR__ . '/../header.php';
?>

<style>
/* ==========================================================================
   تصميم كشف الديون والمستحقات الشامل - Master Balance Hub
   ========================================================================== */
.hub-container {
    display: flex;
    flex-direction: column;
    gap: 24px;
    width: 100%;
}

.hub-hero {
    background-color: var(--bg-surface);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg, 14px);
    padding: 24px 28px;
    box-shadow: var(--shadow-sm);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    position: relative;
    overflow: hidden;
}

.hub-hero::before {
    content: '';
    position: absolute;
    top: 0;
    right: 0;
    width: 6px;
    height: 100%;
    background: linear-gradient(180deg, #ef4444 0%, #10b981 100%);
}

.hub-hero-title-group {
    display: flex;
    align-items: center;
    gap: 16px;
}

.hub-hero-icon {
    width: 56px;
    height: 56px;
    border-radius: 12px;
    background: rgba(2, 132, 199, 0.1);
    color: var(--primary, #0284c7);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.6rem;
    flex-shrink: 0;
}

.hub-hero-headings h1 {
    font-size: 1.45rem;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0 0 6px 0;
    display: flex;
    align-items: center;
    gap: 10px;
}

.hub-hero-sub {
    font-size: 0.88rem;
    color: var(--text-muted);
    margin: 0;
}

/* شريط الموقف المالي الصافي */
.net-position-bar {
    background-color: var(--bg-surface);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg, 12px);
    padding: 16px 22px;
    box-shadow: var(--shadow-xs);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}

.net-pos-info {
    display: flex;
    align-items: center;
    gap: 12px;
}

.net-pos-icon {
    width: 42px;
    height: 42px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.25rem;
    background: <?php echo $net_position >= 0 ? 'rgba(16, 185, 129, 0.12)' : 'rgba(239, 68, 68, 0.12)'; ?>;
    color: <?php echo $net_position >= 0 ? '#10b981' : '#ef4444'; ?>;
}

.net-pos-label {
    font-size: 0.85rem;
    font-weight: 700;
    color: var(--text-muted);
}

.net-pos-status {
    font-size: 1.05rem;
    font-weight: 800;
    color: var(--text-primary);
}

.net-pos-amount {
    font-size: 1.55rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums lining-nums;
    color: <?php echo $net_position >= 0 ? '#10b981' : '#ef4444'; ?>;
}

.net-pos-amount small {
    font-size: 0.85rem;
    font-weight: 600;
    color: var(--text-muted);
}

/* بطاقتي المقارنة العملاقتين (ديون vs مستحقات) */
.hub-cards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(420px, 1fr));
    gap: 24px;
}

@media (max-width: 768px) {
    .hub-cards-grid {
        grid-template-columns: 1fr;
    }
}

.hub-master-card {
    background-color: var(--bg-surface);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg, 16px);
    overflow: hidden;
    box-shadow: var(--shadow-sm);
    display: flex;
    flex-direction: column;
    transition: transform 0.2s, box-shadow 0.2s;
}

.hub-master-card:hover {
    transform: translateY(-3px);
    box-shadow: var(--shadow-md);
}

.card-debts {
    border-top: 5px solid #ef4444;
}

.card-receivables {
    border-top: 5px solid #10b981;
}

.master-card-header {
    padding: 24px 24px 18px 24px;
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 16px;
    border-bottom: 1px solid var(--border-color-subtle, rgba(0,0,0,0.06));
}

.master-card-title-group {
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.master-card-badge {
    font-size: 0.74rem;
    font-weight: 800;
    padding: 3px 10px;
    border-radius: 20px;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    width: fit-content;
}

.badge-debts-tag {
    background: rgba(239, 68, 68, 0.12);
    color: #ef4444;
    border: 1px solid rgba(239, 68, 68, 0.25);
}

.badge-receivables-tag {
    background: rgba(16, 185, 129, 0.12);
    color: #10b981;
    border: 1px solid rgba(16, 185, 129, 0.25);
}

.master-card-title {
    font-size: 1.25rem;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
}

.master-card-desc {
    font-size: 0.84rem;
    color: var(--text-muted);
    margin: 0;
    line-height: 1.45;
}

.master-card-icon {
    width: 52px;
    height: 52px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    flex-shrink: 0;
}

.icon-debts-bg {
    background: rgba(239, 68, 68, 0.12);
    color: #ef4444;
}

.icon-receivables-bg {
    background: rgba(16, 185, 129, 0.12);
    color: #10b981;
}

.master-card-body {
    padding: 24px;
    display: flex;
    flex-direction: column;
    gap: 20px;
    flex: 1;
}

.master-main-val {
    font-size: 2.3rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums lining-nums;
    line-height: 1.1;
    display: flex;
    align-items: baseline;
    gap: 8px;
}

.val-debts {
    color: #ef4444;
}

.val-receivables {
    color: #10b981;
}

.master-main-val small {
    font-size: 1rem;
    font-weight: 700;
    color: var(--text-muted);
}

.master-sub-metrics {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}

.sub-metric-tile {
    background: var(--bg-subtle, rgba(0,0,0,0.025));
    border: 1px solid var(--border-color-subtle, rgba(0,0,0,0.06));
    border-radius: 10px;
    padding: 12px 14px;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.tile-title {
    font-size: 0.78rem;
    font-weight: 700;
    color: var(--text-muted);
    display: flex;
    align-items: center;
    gap: 6px;
}

.tile-val {
    font-size: 1.1rem;
    font-weight: 800;
    font-variant-numeric: tabular-nums lining-nums;
    color: var(--text-primary);
}

.tile-count {
    font-size: 0.72rem;
    color: var(--text-muted);
}

.master-card-footer {
    padding: 18px 24px;
    background: var(--bg-subtle, rgba(0,0,0,0.02));
    border-top: 1px solid var(--border-color);
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.master-card-footer .btn {
    flex: 1;
    min-width: 140px;
    justify-content: center;
}
</style>

<main class="settings-container" style="max-width: 1300px; margin: 0 auto; padding: 24px 20px;">
    <div class="hub-container">

        <!-- هيدر المركز المالي للديون والمستحقات -->
        <div class="hub-hero">
            <div class="hub-hero-title-group">
                <div class="hub-hero-icon">
                    <i class="fas fa-balance-scale"></i>
                </div>
                <div class="hub-hero-headings">
                    <h1>
                        <span>كشف الديون والمستحقات المالي</span>
                        <span class="badge" style="background: rgba(2, 132, 199, 0.12); color: var(--primary); font-size: 0.76rem;">المركز المالي الشامل</span>
                    </h1>
                    <p class="hub-hero-sub">
                        متابعة دقيقة وفورية لكافة الالتزامات المالية الواجبة على المصنع للغير، مقابل المستحقات وال والسُلف القائمة لصالح المصنع
                    </p>
                </div>
            </div>

            <div>
                <a href="<?php echo $ASSET_BASE; ?>reports/overall_summary.php" class="btn btn-secondary" style="display: inline-flex; align-items: center; gap: 8px;">
                    <i class="fas fa-chart-line"></i>
                    <span>الملخص الشامل للمصنع</span>
                </a>
            </div>
        </div>

        <!-- شريط صافي الموقف المالي (Net Position) -->
        <div class="net-position-bar">
            <div class="net-pos-info">
                <div class="net-pos-icon">
                    <i class="fas <?php echo $net_position >= 0 ? 'fa-arrow-circle-down' : 'fa-arrow-circle-up'; ?>"></i>
                </div>
                <div>
                    <div class="net-pos-label">صافي المركز المالي التراكمي (المستحقات - الديون):</div>
                    <div class="net-pos-status">
                        <?php if ($net_position >= 0): ?>
                            <span style="color: #10b981;"><i class="fas fa-check-circle"></i> فائض مستحقات لصالح المصنع</span>
                        <?php else: ?>
                            <span style="color: #ef4444;"><i class="fas fa-exclamation-circle"></i> عبء ديون والتزامات صافية واجبة السداد</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="net-pos-amount">
                <?php echo ($net_position >= 0 ? '+' : '-') . number_format(abs($net_position), 2); ?> <small>ج.م</small>
            </div>
        </div>

        <!-- البطاقتين الرئيسيتين: الديون vs المستحقات -->
        <div class="hub-cards-grid">
            
            <!-- كارت ديون المصنع (علينا للغير) -->
            <div class="hub-master-card card-debts">
                <div class="master-card-header">
                    <div class="master-card-title-group">
                        <span class="master-card-badge badge-debts-tag">
                            <i class="fas fa-arrow-circle-up"></i> علينا للغير (التزامات مستحقة)
                        </span>
                        <h2 class="master-card-title">ديون والتزامات المصنع</h2>
                        <p class="master-card-desc">
                            إجمالي المبالغ والديون المستحقة لورش ومصانع التشغيل وموردي الخامات الواجب سدادها من الخزينة.
                        </p>
                    </div>
                    <div class="master-card-icon icon-debts-bg">
                        <i class="fas fa-file-invoice-dollar"></i>
                    </div>
                </div>

                <div class="master-card-body">
                    <div class="master-main-val val-debts">
                        <?php echo number_format($total_debts, 2); ?> <small>ج.م</small>
                    </div>

                    <div class="master-sub-metrics">
                        <div class="sub-metric-tile">
                            <span class="tile-title"><i class="fas fa-industry"></i> ديون ورش التشغيل:</span>
                            <span class="tile-val"><?php echo number_format($factory_debts, 2); ?> ج.م</span>
                            <span class="tile-count">مستحقة لـ <?php echo $factory_debts_count; ?> مصنع وورشة</span>
                        </div>
                        <div class="sub-metric-tile">
                            <span class="tile-title"><i class="fas fa-truck-loading"></i> ديون موردي الخامات:</span>
                            <span class="tile-val"><?php echo number_format($supplier_debts, 2); ?> ج.م</span>
                            <span class="tile-count">مستحقة لـ <?php echo $supplier_debts_count; ?> مورد خامات</span>
                        </div>
                    </div>
                </div>

                <div class="master-card-footer">
                    <a href="debts_details.php?type=debts" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 8px;">
                        <i class="fas fa-list-ul"></i>
                        <span>عرض تفاصيل الديون والمسحوبات</span>
                    </a>
                    <a href="debts_and_receivables_print.php?type=debts" target="_blank" class="btn btn-secondary" style="display: inline-flex; align-items: center; gap: 8px;">
                        <i class="fas fa-print"></i>
                        <span>طباعة كشف الديون</span>
                    </a>
                </div>
            </div>

            <!-- كارت مستحقات المصنع (لنا على الغير) -->
            <div class="hub-master-card card-receivables">
                <div class="master-card-header">
                    <div class="master-card-title-group">
                        <span class="master-card-badge badge-receivables-tag">
                            <i class="fas fa-arrow-circle-down"></i> لنا على الغير (أموال مستحقة)
                        </span>
                        <h2 class="master-card-title">مستحقات وأموال المصنع</h2>
                        <p class="master-card-desc">
                            إجمالي السُلف وال والإيداعات النقدية المستحقة للمصنع طرف ورش التشغيل وموردي الأقمشة.
                        </p>
                    </div>
                    <div class="master-card-icon icon-receivables-bg">
                        <i class="fas fa-hand-holding-usd"></i>
                    </div>
                </div>

                <div class="master-card-body">
                    <div class="master-main-val val-receivables">
                        <?php echo number_format($total_receivables, 2); ?> <small>ج.م</small>
                    </div>

                    <div class="master-sub-metrics">
                        <div class="sub-metric-tile">
                            <span class="tile-title"><i class="fas fa-industry"></i> مستحقات طرف الورش:</span>
                            <span class="tile-val"><?php echo number_format($factory_receivables, 2); ?> ج.م</span>
                            <span class="tile-count">قائمة طرف <?php echo $factory_receivables_count; ?> مصنع وورشة</span>
                        </div>
                        <div class="sub-metric-tile">
                            <span class="tile-title"><i class="fas fa-truck-loading"></i>  وسُلف الموردين:</span>
                            <span class="tile-val"><?php echo number_format($supplier_receivables, 2); ?> ج.م</span>
                            <span class="tile-count">قائمة طرف <?php echo $supplier_receivables_count; ?> مورد خامات</span>
                        </div>
                    </div>
                </div>

                <div class="master-card-footer">
                    <a href="debts_details.php?type=receivables" class="btn btn-primary" style="display: inline-flex; align-items: center; gap: 8px;">
                        <i class="fas fa-list-ul"></i>
                        <span>عرض تفاصيل المستحقات والسُلف</span>
                    </a>
                    <a href="debts_and_receivables_print.php?type=receivables" target="_blank" class="btn btn-secondary" style="display: inline-flex; align-items: center; gap: 8px;">
                        <i class="fas fa-print"></i>
                        <span>طباعة كشف المستحقات</span>
                    </a>
                </div>
            </div>

        </div>

    </div>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
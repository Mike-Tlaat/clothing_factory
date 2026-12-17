<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_factory'])) {
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    if ($name && $phone) {
      $stmt = $db->prepare("INSERT INTO factories (name, phone) VALUES (?, ?)");
      $stmt->execute([$name, $phone]);
      header("Location: factories_index.php");
      exit;
    } else {
      $error = "يرجى إدخال اسم ورقم هاتف صالحين.";
    }
  }

  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_factory'])) {
    $id = $_POST['id'] ?? 0;
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    if ($id && $name && $phone) {
      $stmt = $db->prepare("UPDATE factories SET name = ?, phone = ? WHERE id = ?");
      $stmt->execute([$name, $phone, $id]);
      header("Location: factories_index.php");
      exit;
    } else {
      $error = "يرجى إدخال بيانات صالحة للتعديل.";
    }
  }

  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_factory'])) {
    $id = $_POST['id'] ?? 0;
    if ($id) {
      $stmt = $db->prepare("DELETE FROM factories WHERE id = ?");
      $stmt->execute([$id]);
      header("Location: factories_index.php");
      exit;
    } else {
      $error = "خطأ في حذف المصنعية.";
    }
  }

  $factories = $db->query("SELECT id, name, phone FROM factories ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  file_put_contents(__DIR__ . '/../debug.log', "خطأ في إدارة المصنعيات: " . $e->getMessage() . "\n", FILE_APPEND);
  $error = "خطأ في إدارة المصنعيات: " . $e->getMessage();
}
?>

<style>
  /* Scoped styles for the Global Operations Hub */
  .global-hub-card {
    background: var(--bg-surface);
    border: 1px solid var(--border-color);
    border-radius: 14px;
    box-shadow: var(--shadow-sm);
    margin-bottom: 24px;
    overflow: hidden;
  }

  .global-hub-header {
    padding: 14px 20px;
    background: var(--bg-subtle);
    border-bottom: 1px solid var(--border-color);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
  }

  .global-hub-body {
    padding: 18px 20px;
    display: flex;
    flex-direction: column;
    gap: 16px;
  }

  .hub-row {
    display: flex;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    padding-bottom: 14px;
    border-bottom: 1px solid var(--border-color-subtle);
  }

  .hub-row:last-child {
    padding-bottom: 0;
    border-bottom: none;
  }

  .hub-row-label {
    min-width: 175px;
    display: flex;
    align-items: center;
    gap: 10px;
    font-weight: 700;
    font-size: 0.92rem;
    color: var(--text-color);
    flex-shrink: 0;
  }

  .hub-row-badge {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.95rem;
    flex-shrink: 0;
  }

  .hub-buttons-wrap {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
    flex: 1;
  }

  .hub-action-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 16px;
    border-radius: 8px;
    font-size: 0.9rem;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
    transition: all 0.2s ease;
    cursor: pointer;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.03);
  }

  .hub-action-btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 3px 8px rgba(0, 0, 0, 0.08);
  }

  .hub-action-btn i {
    font-size: 0.95rem;
  }

  /* Category 1: Reports */
  .btn-cat-report {
    background: var(--info-light);
    border: 1px solid var(--info-border);
    color: var(--info);
  }

  .btn-cat-report:hover {
    background: var(--info-border);
    color: var(--info-hover);
  }

  /* Category 2: Operations */
  .btn-cat-ops {
    background: var(--success-light);
    border: 1px solid var(--success-border);
    color: var(--success);
  }

  .btn-cat-ops:hover {
    background: var(--success-border);
    color: var(--success-hover);
  }

  /* Category 3: Pricing */
  .btn-cat-price {
    background: var(--warning-light);
    border: 1px solid var(--warning-border);
    color: var(--warning);
  }

  .btn-cat-price:hover {
    background: var(--warning-border);
    color: var(--warning-hover);
  }

  /* Category 4: Print */
  .btn-cat-print {
    background: var(--primary-light);
    border: 1px solid var(--primary-subtle);
    color: var(--primary);
  }

  .btn-cat-print:hover {
    background: var(--primary-subtle);
    color: var(--primary-hover);
  }
</style>

<main class="settings-container">

  <!-- Page Header -->
  <div class="page-header"
    style="margin-bottom: var(--spacing-lg); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
    <div>
      <h1 class="page-title"
        style="display: flex; align-items: center; gap: 10px; margin: 0 0 4px 0; font-size: 1.6rem; font-weight: 800; color: var(--text-color);">
        <i class="fas fa-industry" style="color: var(--primary-color);"></i> إدارة المصانع والتشغيل الخارجي
      </h1>
      <p class="page-subtitle" style="margin: 0; color: var(--text-muted); font-size: 0.92rem;">
        اللوحة العامة لحسابات المصانع: التقارير الشاملة، العمليات المجمعة، وقائمة المسجلة.
      </p>
    </div>
    <div class="top-actions">
      <a href="factory_add.php" class="btn btn-primary"
        style="display: inline-flex; align-items: center; gap: 8px; font-weight: 600; padding: 8px 18px;">
        <i class="fas fa-plus-circle"></i> <span>إضافة مصنع جديد</span>
      </a>
    </div>
  </div>

  <?php if (isset($error)): ?>
    <div class="alert alert-danger"
      style="margin-bottom: var(--spacing-lg); padding: var(--spacing-md); border-radius: var(--border-radius-md); background: var(--danger-light); border: 1px solid var(--danger-border); color: var(--danger); display: flex; align-items: center; gap: 8px;">
      <i class="fas fa-exclamation-triangle"></i>
      <div><?php echo htmlspecialchars($error); ?></div>
    </div>
  <?php endif; ?>

  <!-- ========================================================================= -->
  <!-- CLEAN DEDICATED GLOBAL OPERATIONS HUB (مكان مخصص لعمليات كل المصانع بدون زحمة) -->
  <!-- ========================================================================= -->
  <div class="global-hub-card">
    <div class="global-hub-header">
      <div style="display: flex; align-items: center; gap: 10px;">
        <i class="fas fa-layer-group" style="color: var(--primary-color); font-size: 1.15rem;"></i>
        <h2 style="margin: 0; font-size: 1.1rem; font-weight: 700; color: var(--text-color);">
          مركز العمليات والتقارير العامة لجميع المصانع
        </h2>
      </div>
      <span class="badge"
        style="background: var(--primary-light); color: var(--primary); font-size: 0.8rem; padding: 4px 10px; border-radius: 20px; font-weight: 600;">
        <i class="fas fa-globe"></i> إجراءات عامة لكل المصانع
      </span>
    </div>

    <div class="global-hub-body">

      <!-- 1. تقارير وإجماليات كل المصانع (Blue) -->
      <div class="hub-row">
        <div class="hub-row-label">
          <span class="hub-row-badge" style="background: var(--info-light); color: var(--info);">
            <i class="fas fa-chart-line"></i>
          </span>
          <span>التقارير والإجماليات:</span>
        </div>
        <div class="hub-buttons-wrap">
          <a href="all_factories_returns_summary.php" class="hub-action-btn btn-cat-report"
            title="مقارنة إجمالي الرجوع، السلف، الخصومات، والمستحق لجميع المصانع">
            <i class="fas fa-chart-bar"></i>
            <span>ملخص رجوع كل المصانع</span>
          </a>
          <a href="factory_quantities_all_items.php" class="hub-action-btn btn-cat-report"
            title="إجمالي كميات وقيم الموديلات الموزعة عبر جميع ">
            <i class="fas fa-boxes"></i>
            <span>كل الأصناف لكل المصانع</span>
          </a>
          <a href="factory_quantities_details.php" class="hub-action-btn btn-cat-report"
            title="تتبع صنف معين وحساب رصيده وتوزيعه بين المصانع">
            <i class="fas fa-search-plus"></i>
            <span>تفاصيل كميات صنف</span>
          </a>
        </div>
      </div>

      <!-- 2. العمليات والسُلف والتسعير (Emerald & Amber) -->
      <div class="hub-row">
        <div class="hub-row-label">
          <span class="hub-row-badge" style="background: var(--success-light); color: var(--success);">
            <i class="fas fa-sliders-h"></i>
          </span>
          <span>العمليات والتسعير:</span>
        </div>
        <div class="hub-buttons-wrap">
          <a href="factory_advances.php" class="hub-action-btn btn-cat-ops"
            title="كشف عام لسُلف وحسابات جميع المصانع وإضافة سلف">
            <i class="fas fa-hand-holding-usd"></i>
            <span>سُلف وأرصدة كل المصانع</span>
          </a>
          <a href="factory_prices.php" class="hub-action-btn btn-cat-price" title="تحديد وتسعير مصنعية القطع العامة المعتمدة لجميع المصانع">
            <i class="fas fa-cubes"></i>
            <span>أسعار المصنعية العامة</span>
          </a>
          <a href="thread_prices.php" class="hub-action-btn btn-cat-price" title="تحديد وتسعير خامات الخيط العامة">
            <i class="fas fa-circle-notch"></i>
            <span>أسعار الخيط العامة</span>
          </a>
          <a href="elastic_prices.php" class="hub-action-btn btn-cat-price" title="تحديد وتسعير خامات الأستك العامة">
            <i class="fas fa-tags"></i>
            <span>أسعار الأستك العامة</span>
          </a>
        </div>
      </div>

      <!-- 3. الطباعة المجمعة لكل المصانع (Purple) -->
      <div class="hub-row">
        <div class="hub-row-label">
          <span class="hub-row-badge" style="background: var(--primary-light); color: var(--primary);">
            <i class="fas fa-print"></i>
          </span>
          <span>الطباعة المجمعة:</span>
        </div>
        <div class="hub-buttons-wrap">
          <a href="factory_returns_print_all.php" class="hub-action-btn btn-cat-print"
            title="طباعة كشوف حساب لعدة مصانع دفعة واحدة مع فواصل صفحات">
            <i class="fas fa-print"></i>
            <span>طباعة كشوف الرجوع المجمعة</span>
          </a>
          <a href="factory_advances_print.php" class="hub-action-btn btn-cat-print"
            title="طباعة ورقية فورية لكشف حركات السُلف وأرصدة جميع المصانع">
            <i class="fas fa-file-invoice-dollar"></i>
            <span>طباعة كشف سُلف كل المصانع</span>
          </a>
        </div>
      </div>

    </div>
  </div>


  <!-- ========================================================================= -->
  <!-- REGISTERED FACTORIES LIST TABLE -->
  <!-- ========================================================================= -->
  <div class="card table-card"
    style="background: var(--bg-surface); border: 1px solid var(--border-color); border-radius: 12px; box-shadow: var(--shadow-sm); overflow: hidden;">
    <div class="card-header"
      style="padding: 14px 20px; background: var(--bg-subtle); border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
      <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
        <h2 style="margin: 0; font-size: 1.15rem; font-weight: 700; color: var(--text-color);"><i
            class="fas fa-list"></i> قائمة المصانع المسجلة</h2>
        <span class="badge"
          style="padding: 4px 10px; border-radius: 6px; background: rgba(79, 70, 229, 0.1); color: var(--primary-color); font-weight: 700;">
          <i class="fas fa-industry"></i> <?php echo count($factories); ?> مصنع
        </span>
      </div>
      <div style="min-width: 260px; max-width: 360px;">
        <div class="search-form" style="margin-bottom: 0;">
          <input type="text" id="searchInput" placeholder="ابحث باسم المصنع أو رقم الهاتف..." onkeyup="filterTable()"
            style="width: 100%; height: 38px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-surface); color: var(--text-primary); padding: 0 12px;">
        </div>
      </div>
    </div>

    <div class="table-container" style="overflow-x: auto;">
      <table id="factoriesTable" style="width: 100%; border-collapse: collapse; text-align: right;">
        <thead style="background: var(--primary); color: var(--primary-contrast);">
          <tr style="background: var(--primary); border-bottom: 2px solid var(--primary-active);">
            <th
              style="width: 70px; text-align: center; padding: 12px; font-weight: 600; color: var(--primary-contrast);">
              <i class="fas fa-list-ol"></i> م
            </th>
            <th style="padding: 12px 16px; font-weight: 600; color: var(--primary-contrast);"><i
                class="fas fa-building"></i> اسم المصنع</th>
            <th style="padding: 12px 16px; font-weight: 600; color: var(--primary-contrast);"><i
                class="fas fa-phone"></i> رقم الهاتف</th>
            <th
              style="width: 320px; text-align: center; padding: 12px; font-weight: 600; color: var(--primary-contrast);">
              <i class="fas fa-cogs"></i> الإجراءات
            </th>
          </tr>
        </thead>
        <tbody>
          <?php if (!empty($factories)): ?>
            <?php $counter = 1; ?>
            <?php foreach ($factories as $factory): ?>
              <tr style="border-bottom: 1px solid var(--border-color);">
                <td style="text-align: center; font-weight: bold; padding: 12px; color: var(--text-muted);">
                  <?php echo $counter++; ?>
                </td>
                <td style="font-weight: 700; color: var(--text-color); font-size: 1.05rem; padding: 12px 16px;">
                  <i class="fas fa-industry" style="color: var(--primary-color); margin-inline-end: 8px;"></i>
                  <?php echo htmlspecialchars($factory['name']); ?>
                </td>
                <td style="font-family: monospace; font-size: 0.95rem; color: var(--text-muted); padding: 12px 16px;">
                  <?php echo htmlspecialchars($factory['phone']); ?>
                </td>
                <td style="text-align: center; padding: 12px;">
                  <div
                    style="display: flex; justify-content: center; align-items: center; gap: 8px; margin: 0; flex-wrap: wrap;">
                    <!-- زر العمليات الخاص بهذا المصنع حصراً -->
                    <a href="factory_details.php?id=<?php echo urlencode($factory['id']); ?>" class="btn btn-primary btn-sm"
                      title="دخول مركز عمليات هذا المصنع فقط"
                      style="padding: 6px 14px; font-weight: 700; display: inline-flex; align-items: center; gap: 6px; box-shadow: var(--shadow-sm);">
                      <i class="fas fa-cogs"></i> <span>العمليات</span>
                    </a>
                    <a href="factory_edit.php?id=<?php echo urlencode($factory['id']); ?>"
                      class="btn btn-secondary btn-sm" title="تعديل بيانات المصنع" style="padding: 6px 12px; display: inline-flex; align-items: center; gap: 6px;">
                      <i class="fas fa-edit"></i> <span>تعديل</span>
                    </a>
                    <form method="POST" style="display:inline; margin:0;"
                      onsubmit="return confirm('هل أنت متأكد من حذف <?php echo htmlspecialchars($factory['name']); ?>؟');">
                      <input type="hidden" name="id" value="<?php echo $factory['id']; ?>">
                      <button type="submit" name="delete_factory" data-confirm="هل أنت متأكد من حذف هذا المصنع؟"
                        class="btn btn-danger btn-sm" title="حذف المصنع" style="padding: 6px 12px;">
                        <i class="fas fa-trash"></i> <span>حذف</span>
                      </button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="4" style="text-align: center; padding: 36px; color: var(--text-muted);">
                <i class="fas fa-industry"
                  style="font-size: 2.5rem; display: block; margin-bottom: 8px; opacity: 0.3;"></i>
                لا توجد مصانع مسجلة حالياً. اضغط على "إضافة مصنع جديد" لتسجيل أول مصنع.
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>

<script src="<?php echo $ASSET_BASE; ?>js/factories_index.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>
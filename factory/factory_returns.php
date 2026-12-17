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
  $show_summary = false;
  $returns = [];
  $advances = [];
  $discounts = [];
  $rewards = [];
  $notes = [];
  $total_amount = 0;
  $total_cash_advances = 0;
  $total_thread_advances = 0;
  $total_discounts = 0;
  $total_rewards = 0;
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_return'])) {
    $item_name = trim($_POST['item_name'] ?? '');
    $quantity = floatval($_POST['quantity'] ?? 0);
    $date = $_POST['date'] ?? $current_date;
    $price_id = trim($_POST['price_id'] ?? '');
    $price_per_unit = null;

    if ($item_name && $quantity > 0) {
      $first_word = trim(strtok($item_name, " "));
      if ($price_id !== '') {
        if (str_starts_with($price_id, 'spec_')) {
          $spec_id = intval(substr($price_id, 5));
          $stmt = $db->prepare("SELECT price_per_unit FROM factory_specific_item_prices WHERE id = ? AND factory_id = ?");
          $stmt->execute([$spec_id, $factory_id]);
          $price_per_unit = $stmt->fetchColumn();
        } elseif (str_starts_with($price_id, 'gen_')) {
          $gen_id = intval(substr($price_id, 4));
          $stmt = $db->prepare("SELECT price_per_unit FROM factory_item_prices WHERE id = ?");
          $stmt->execute([$gen_id]);
          $price_per_unit = $stmt->fetchColumn();
        } elseif (is_numeric($price_id)) {
          // Check specific first, then general
          $stmt = $db->prepare("SELECT price_per_unit FROM factory_specific_item_prices WHERE id = ? AND factory_id = ?");
          $stmt->execute([intval($price_id), $factory_id]);
          $price_per_unit = $stmt->fetchColumn();
          if ($price_per_unit === false || $price_per_unit === null) {
            $stmt = $db->prepare("SELECT price_per_unit FROM factory_item_prices WHERE id = ?");
            $stmt->execute([intval($price_id)]);
            $price_per_unit = $stmt->fetchColumn();
          }
        }
      }

      if ($price_per_unit === null || $price_per_unit === false) {
        // الأولوية 1: فحص الأسعار الخاصة بهذا المصنع أولاً
        $stmt = $db->prepare("SELECT id, price_per_unit FROM factory_specific_item_prices WHERE factory_id = ? AND item_name LIKE ? ORDER BY id");
        $stmt->execute([$factory_id, $first_word . '%']);
        $spec_matches = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (count($spec_matches) === 1) {
          $price_per_unit = $spec_matches[0]['price_per_unit'];
        } elseif (count($spec_matches) > 1) {
          $add_return_error = "يوجد أكثر من سعر خاص مسجل لهذا الصنف في هذا المصنع. يرجى اختيار السعر من القائمة.";
        } else {
          // الأولوية 2: في حال عدم وجود سعر خاص، التراجع للأسعار العامة
          $stmt = $db->prepare("SELECT id, price_per_unit FROM factory_item_prices WHERE item_name LIKE ? ORDER BY id");
          $stmt->execute([$first_word . '%']);
          $gen_matches = $stmt->fetchAll(PDO::FETCH_ASSOC);

          if (count($gen_matches) === 1) {
            $price_per_unit = $gen_matches[0]['price_per_unit'];
          } elseif (count($gen_matches) > 1) {
            $add_return_error = "يوجد أكثر من سعر عام لهذا الصنف. يرجى اختيار السعر من القائمة.";
          } else {
            $add_return_error = "لا يوجد سعر لهذا الصنف في كشف الأسعار الخاصة بالمصنع أو الأسعار العامة.";
          }
        }
      }

      if ($price_per_unit !== null && $price_per_unit !== false) {
        $price_per_unit = floatval($price_per_unit);
        $stmt = $db->prepare("SELECT id, quantity FROM factory_returns WHERE factory_id = ? AND item_name = ? AND price_per_unit = ? AND date = ?");
        $stmt->execute([$factory_id, $item_name, $price_per_unit, $date]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
          $new_quantity = $existing['quantity'] + $quantity;
          $stmt = $db->prepare("UPDATE factory_returns SET quantity = ? WHERE id = ?");
          $stmt->execute([$new_quantity, $existing['id']]);
        } else {
          $stmt = $db->prepare("INSERT INTO factory_returns (factory_id, item_name, quantity, date, price_per_unit) VALUES (?, ?, ?, ?, ?)");
          $stmt->execute([$factory_id, $item_name, $quantity, $date, $price_per_unit]);
        }
        header("Location: factory_returns.php?factory_id=$factory_id");
        exit;
      }
    } else {
      $add_return_error = "يرجى إدخال اسم الصنف والكمية بشكل صحيح.";
    }
  }
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_note'])) {
    $note = trim($_POST['note'] ?? '');
    $note_date = $_POST['note_date'] ?? null;
    if ($note) {
      $stmt = $db->prepare("INSERT INTO factory_notes (factory_id, note, date) VALUES (?, ?, ?)");
      $stmt->execute([$factory_id, $note, $note_date]);
    }
    header("Location: factory_returns.php?factory_id=$factory_id");
    exit;
  }
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_returns'])) {
    $delete_start_date = $_POST['delete_start_date'] ?: '';
    $delete_end_date = $_POST['delete_end_date'] ?: '';
    if ($delete_start_date && $delete_end_date) {
      $stmt = $db->prepare("DELETE FROM factory_returns WHERE factory_id = ? AND date BETWEEN ? AND ?");
      $stmt->execute([$factory_id, $delete_start_date, $delete_end_date]);
      $stmt = $db->prepare("DELETE FROM factory_notes WHERE factory_id = ? AND (date BETWEEN ? AND ? OR date IS NULL)");
      $stmt->execute([$factory_id, $delete_start_date, $delete_end_date]);
      $stmt = $db->prepare("DELETE FROM factory_discounts WHERE factory_id = ? AND date BETWEEN ? AND ?");
      $stmt->execute([$factory_id, $delete_start_date, $delete_end_date]);
      $stmt = $db->prepare("DELETE FROM factory_rewards WHERE factory_id = ? AND date BETWEEN ? AND ?");
      $stmt->execute([$factory_id, $delete_start_date, $delete_end_date]);
    }
    header("Location: factory_returns.php?factory_id=$factory_id");
    exit;
  }
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_return'])) {
    $return_id = $_POST['return_id'] ?? 0;
    $stmt = $db->prepare("DELETE FROM factory_returns WHERE id = ? AND factory_id = ?");
    $stmt->execute([$return_id, $factory_id]);
    header("Location: factory_returns.php?factory_id=$factory_id");
    exit;
  }
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_note'])) {
    $note_id = $_POST['note_id'] ?? 0;
    $stmt = $db->prepare("DELETE FROM factory_notes WHERE id = ? AND factory_id = ?");
    $stmt->execute([$note_id, $factory_id]);
    header("Location: factory_returns.php?factory_id=$factory_id");
    exit;
  }
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_discount'])) {
    $discount_id = $_POST['discount_id'] ?? 0;
    $stmt = $db->prepare("DELETE FROM factory_discounts WHERE id = ? AND factory_id = ?");
    $stmt->execute([$discount_id, $factory_id]);
    header("Location: factory_returns.php?factory_id=$factory_id");
    exit;
  }
  if (isset($_POST['show_summary'])) {
    $summary_start_date = $_POST['summary_start_date'] ?? date('Y-m-01');
    $summary_end_date = $_POST['summary_end_date'] ?? date('Y-m-d');
    header("Location: factory_returns_summary.php?factory_id=$factory_id&summary_start_date=" . urlencode($summary_start_date) . "&summary_end_date=" . urlencode($summary_end_date));
    exit;
  }
  unset($_SESSION['factory_returns_summary']);
  $summary_start_date = date('Y-m-01');
  $summary_end_date = date('Y-m-d');

  // الأسعار الخاصة بالمصنع (أولوية أولى)
  $stmt_spec = $db->prepare("SELECT id, item_name, price_per_unit FROM factory_specific_item_prices WHERE factory_id = ? ORDER BY item_name, id");
  $stmt_spec->execute([$factory_id]);
  $spec_rows = $stmt_spec->fetchAll(PDO::FETCH_ASSOC);

  // الأسعار العامة (احتياطي)
  $stmt_gen = $db->prepare("SELECT id, item_name, price_per_unit FROM factory_item_prices ORDER BY item_name, id");
  $stmt_gen->execute();
  $gen_rows = $stmt_gen->fetchAll(PDO::FETCH_ASSOC);

  $price_list = [];
  foreach ($spec_rows as $row) {
    $price_list[] = [
      'id' => 'spec_' . $row['id'],
      'raw_id' => $row['id'],
      'item_name' => $row['item_name'],
      'price_per_unit' => (float)$row['price_per_unit'],
      'is_custom' => true,
      'source_label' => 'خاص'
    ];
  }
  foreach ($gen_rows as $row) {
    $price_list[] = [
      'id' => 'gen_' . $row['id'],
      'raw_id' => $row['id'],
      'item_name' => $row['item_name'],
      'price_per_unit' => (float)$row['price_per_unit'],
      'is_custom' => false,
      'source_label' => 'عام'
    ];
  }
} catch (Exception $e) {
  file_put_contents(__DIR__ . '/../debug.log', "خطأ في factory_returns.php: " . $e->getMessage() . "\n", FILE_APPEND);
  $error = $e->getMessage();
}
?>

<main class="settings-container">
  <?php if (isset($error)): ?>
    <div class="alert alert-danger" style="margin-bottom: var(--space-4);">
      <i class="fas fa-exclamation-circle"></i>
      <div><?php echo htmlspecialchars($error); ?></div>
    </div>
  <?php endif; ?>

  <div class="page-header">
    <div>
      <h1 class="page-title"><i class="fas fa-undo"></i> الرجوع (الوارد) -
        <?php echo htmlspecialchars($factory_data['name']); ?></h1>
      <p class="page-subtitle">تسجيل استلام القطع الجاهزة، احتساب أجور المصنعية، ومتابعة السلف والخصومات والمكافآت.</p>
    </div>
    <div class="top-actions">
      <a href="factory_details.php?id=<?php echo $factory_id; ?>" class="btn btn-secondary">
        <i class="fas fa-industry"></i> <span>تفاصيل المصنع</span>
      </a>
      <a href="factory_outputs.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
        <i class="fas fa-sign-out-alt"></i> <span>الخروج (الصادر)</span>
      </a>
      <a href="factory_prices.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
        <i class="fas fa-tags"></i> <span>أسعار المصنعية</span>
      </a>
      <a href="calculate_difference_form.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
        <i class="fas fa-calculator"></i> <span>حساب الفرق</span>
      </a>
      <a href="../expenses/add_discount.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
        <i class="fas fa-cut"></i> <span>الخصومات</span>
      </a>
      <a href="factory_rewards.php?factory_id=<?php echo $factory_id; ?>" class="btn btn-secondary">
        <i class="fas fa-gift"></i> <span>المكافآت</span>
      </a>
    </div>
  </div>

  <!-- Add Return Card -->
  <div class="card" style="margin-bottom: var(--space-5);">
    <div class="card-header">
      <h2 class="card-title"><i class="fas fa-plus-circle"></i> تسجيل رجوع وارد جديد (قطع جاهزة)</h2>
      <span class="badge badge-success"><i class="fas fa-box-check"></i> استلام إنتاج</span>
    </div>

    <?php if (isset($add_return_error)): ?>
      <div class="alert alert-danger" style="margin-bottom: var(--space-4);">
        <i class="fas fa-exclamation-circle"></i>
        <div><?php echo htmlspecialchars($add_return_error); ?></div>
      </div>
    <?php endif; ?>

    <form method="POST">
      <div class="form-grid">
        <div class="form-group">
          <label for="item_name"><i class="fas fa-box"></i> اسم الصنف / الموديل</label>
          <input type="text" name="item_name" id="item_name" placeholder="أدخل اسم الصنف لاكتشاف السعر تلقائيًا..."
            required>
        </div>
        <div class="form-group">
          <label for="quantity"><i class="fas fa-balance-scale"></i> العدد / الكمية المستلمة</label>
          <input type="number" name="quantity" id="quantity" step="0.01" min="0" placeholder="0.00" required>
        </div>
        <div class="form-group">
          <label for="date"><i class="fas fa-calendar"></i> تاريخ الاستلام</label>
          <input type="date" name="date" id="date" value="<?php echo $current_date; ?>" required>
        </div>
        <div class="form-group">
          <label for="price_display"><i class="fas fa-tag"></i> سعر القطعة المعتمد</label>
          <input type="number" name="price_display" id="price_display" step="0.01" min="0" readonly
            style="background-color: var(--bg-subtle); color: var(--text-primary); border: 1px solid var(--border-color);"
            placeholder="تلقائي من كشف الأسعار">
        </div>
      </div>

      <!-- Ambiguous Price Choice Selection -->
      <div id="price-choice-wrapper"
        style="display: none; margin-top: var(--space-3); padding: var(--space-3); background: var(--bg-surface); border: 1px solid var(--warning); border-radius: var(--radius-sm);">
        <label for="price_choice" style="color: var(--warning); font-weight: 700; margin-bottom: var(--space-2);">
          <i class="fas fa-exclamation-circle"></i> وجدنا أكثر من سعر لهذا الصنف، يرجى تحديد السعر المطلوب:
        </label>
        <select id="price_choice" style="width: 100%; border-color: var(--warning);"></select>
      </div>
      <input type="hidden" name="price_id" id="price_id">

      <!-- Live Calculation Preview -->
      <div
        style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: var(--space-4); margin-top: var(--space-4); padding-top: var(--space-3); border-top: 1px dashed var(--border-color);">
        <div class="stat-card"
          style="padding: var(--space-2) var(--space-4); background: var(--bg-surface); border: 1px solid var(--border-color); display: flex; align-items: center; gap: var(--space-3);">
          <div class="stat-icon"
            style="background: var(--success-light); color: var(--success); width: 40px; height: 40px; border-radius: var(--radius-sm); display: flex; align-items: center; justify-content: center; font-size: 1.15rem;">
            <i class="fas fa-coins"></i>
          </div>
          <div>
            <div style="font-size: 0.8rem; color: var(--text-muted);">إجمالي ناتج العملية:</div>
            <div style="font-size: 1.25rem; font-weight: 800; color: var(--success);"><span
                id="return-total">0.00</span> جنيه</div>
          </div>
        </div>
        <div>
          <button type="submit" name="add_return" class="btn btn-primary btn-large">
            <i class="fas fa-save"></i> <span>تسجيل الرجوع</span>
          </button>
        </div>
      </div>
    </form>
  </div>

  <!-- Filter & Display Summary Card -->
  <div class="card" style="margin-bottom: var(--space-6);">
    <div class="card-header">
      <h2 class="card-title"><i class="fas fa-filter"></i> عرض ومتابعة عمليات الرجوع</h2>
      <span class="badge badge-secondary"><i class="fas fa-calendar-alt"></i> تصفية بالتاريخ</span>
    </div>
    <form method="GET" action="factory_returns_summary.php">
      <input type="hidden" name="factory_id" value="<?php echo (int)$factory_id; ?>">
      <div class="form-grid" style="align-items: flex-end;">
        <div class="form-group" style="margin-bottom: 0;">
          <label><i class="fas fa-calendar-day"></i> من تاريخ</label>
          <input type="date" name="summary_start_date" value="<?php echo htmlspecialchars($summary_start_date); ?>"
            required>
        </div>
        <div class="form-group" style="margin-bottom: 0;">
          <label><i class="fas fa-calendar-check"></i> إلى تاريخ</label>
          <input type="date" name="summary_end_date" value="<?php echo htmlspecialchars($summary_end_date); ?>"
            required>
        </div>
        <div style="margin-bottom: 0;">
          <button type="submit" class="btn btn-primary" style="width: 100%;">
            <i class="fas fa-search"></i> <span>عرض السجلات في صفحة منفصلة</span>
          </button>
        </div>
      </div>
    </form>
  </div>


  <!-- Danger Zone Card -->
  <div class="card"
    style="border: 1px solid var(--danger); background: var(--bg-surface); margin-bottom: var(--space-6);">
    <div class="card-header" style="border-bottom: 1px solid rgba(239, 68, 68, 0.2);">
      <div>
        <h2 class="card-title" style="color: var(--danger);"><i class="fas fa-exclamation-triangle"></i> منطقة الخطر:
          حذف الرجوع المجمع</h2>
        <p class="card-desc">حذف كامل عمليات الرجوع والملاحظات والخصومات والمكافآت للمصنع ضمن فترة محددة.</p>
      </div>
      <span class="badge badge-danger"><i class="fas fa-trash"></i> حذف فترة</span>
    </div>
    <form method="POST"
      onsubmit="return confirm('تحذير نهائي: هل أنت متأكد من حذف عمليات الرجوع من <?php echo htmlspecialchars($factory_data['name']); ?> بين التواريخ المحددة؟ لا يمكن التراجع عن هذا الإجراء.');">
      <div class="form-grid" style="align-items: flex-end;">
        <div class="form-group" style="margin-bottom: 0;">
          <label><i class="fas fa-calendar-day"></i> من تاريخ</label>
          <input type="date" name="delete_start_date" required>
        </div>
        <div class="form-group" style="margin-bottom: 0;">
          <label><i class="fas fa-calendar-check"></i> إلى تاريخ</label>
          <input type="date" name="delete_end_date" required>
        </div>
        <div style="margin-bottom: 0;">
          <button type="submit" name="delete_returns" class="btn btn-danger" style="width: 100%;">
            <i class="fas fa-trash"></i> <span>حذف رجوع الفترة</span>
          </button>
        </div>
      </div>
    </form>
  </div>
</main>

<script>window.RETURN_PRICE_LIST = <?php echo json_encode($price_list ?? [], JSON_UNESCAPED_UNICODE); ?>;</script>
<script src="<?php echo $ASSET_BASE; ?>js/factory_returns.js"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>
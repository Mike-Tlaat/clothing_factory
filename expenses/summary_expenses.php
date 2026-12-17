<?php
require_once __DIR__ . '/../config.php';

// دالة لإعادة ترقيم advance_number للمورد
function resequenceAdvanceNumbers($db, $supplier_id)
{
  try {
    $stmt = $db->prepare("
            SELECT id 
            FROM supplier_child_advances 
            WHERE supplier_id = ? 
            ORDER BY date DESC, advance_number ASC
        ");
    $stmt->execute([$supplier_id]);
    $advances = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $number = 1;
    foreach ($advances as $advance) {
      $update = $db->prepare("UPDATE supplier_child_advances SET advance_number = ? WHERE id = ?");
      $update->execute([$number, $advance['id']]);
      $number++;
    }
    file_put_contents(__DIR__ . '/../debug.log', "تم إعادة ترقيم advance_number للمورد $supplier_id في " . date('Y-m-d H:i:s') . "\n", FILE_APPEND);
  } catch (PDOException $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في إعادة ترقيم advance_number: " . $e->getMessage() . " في " . date('Y-m-d H:i:s') . "\n", FILE_APPEND);
  }
}

// حذف حسب تاريخ
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_expenses'])) {
  $delete_start_date = $_POST['delete_start_date'] ?? '';
  $delete_end_date = $_POST['delete_end_date'] ?? '';
  $delete_start_date = $delete_start_date ? $delete_start_date . ':00' : '';
  $delete_end_date = $delete_end_date ? $delete_end_date . ':59' : '';

  if ($delete_start_date && $delete_end_date) {
    try {
      $stmt = $db->prepare("DELETE FROM daily_expenses WHERE date BETWEEN ? AND ?");
      $stmt->execute([$delete_start_date, $delete_end_date]);
      file_put_contents(__DIR__ . '/../debug.log', "تم حذف مصروفات من $delete_start_date إلى $delete_end_date في " . date('Y-m-d H:i:s') . "\n", FILE_APPEND);

      $stmt = $db->prepare("DELETE FROM factory_cash_advances WHERE date BETWEEN ? AND ?");
      $stmt->execute([$delete_start_date, $delete_end_date]);
      $stmt = $db->prepare("DELETE FROM supplier_child_advances WHERE date BETWEEN ? AND ?");
      $stmt->execute([$delete_start_date, $delete_end_date]);
      $stmt = $db->prepare("SELECT DISTINCT supplier_id FROM supplier_child_advances");
      $stmt->execute();
      $suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);
      foreach ($suppliers as $supplier) {
        resequenceAdvanceNumbers($db, $supplier['supplier_id']);
      }
      file_put_contents(__DIR__ . '/../debug.log', "تم حذف سُلف المصانع والموردين من $delete_start_date إلى $delete_end_date في " . date('Y-m-d H:i:s') . "\n", FILE_APPEND);

      $stmt = $db->prepare("DELETE FROM daily_income WHERE date BETWEEN ? AND ?");
      $stmt->execute([$delete_start_date, $delete_end_date]);
      file_put_contents(__DIR__ . '/../debug.log', "تم حذف الدخل اليومي من $delete_start_date إلى $delete_end_date في " . date('Y-m-d H:i:s') . "\n", FILE_APPEND);
    } catch (PDOException $e) {
      file_put_contents(__DIR__ . '/../debug.log', "خطأ في حذف حسب التاريخ: " . $e->getMessage() . " في " . date('Y-m-d H:i:s') . "\n", FILE_APPEND);
    }
  }

  header("Location: summary_expenses.php");
  exit;
}

// إعادة التوجيه إلى صفحة عرض الملخص المنفصلة
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['show_summary'])) {
  $summary_start_date = $_POST['summary_start_date'] ?? '';
  $summary_end_date = $_POST['summary_end_date'] ?? '';
  header("Location: summary_expenses_view.php?start_date=" . urlencode($summary_start_date) . "&end_date=" . urlencode($summary_end_date));
  exit;
}

require_once __DIR__ . '/../header.php';
?>

<main>
  <h1 class="page-main-title"><i class="fas fa-chart-bar"></i> الإجماليات والتقارير المالية</h1>

  <div class="ui-card no-print">
    <h2><i class="fas fa-search"></i> عرض الإجماليات لفترة معينة</h2>
    <form method="GET" action="summary_expenses_view.php">
      <div class="form-grid">
        <div class="form-group">
          <label><i class="fas fa-calendar-alt"></i> من تاريخ</label>
          <input type="date" name='start_date' value="<?php echo date('Y-m-01'); ?>" required>
        </div>
        <div class="form-group">
          <label><i class="fas fa-calendar-alt"></i> إلى تاريخ</label>
          <input type="date" name="end_date" value="<?php echo date('Y-m-d'); ?>" required>
        </div>
        <div class="form-group">
          <button type="submit" class="btn btn-primary"><i class="fas fa-eye"></i> عرض التقرير في صفحة منفصلة</button>
        </div>
      </div>
    </form>
  </div>

  <div class="ui-card no-print">
    <h2><i class="fas fa-pen"></i> إدارة وتعديل حركة يوم (مصاريف / دخل)</h2>
    <form method="GET" action="daily_details.php">
      <div class="form-grid">
        <div class="form-group" style="grid-column: span 2;">
          <label><i class="fas fa-calendar-day"></i> اختر اليوم المراد إدارته</label>
          <input type="date" name="date" value="<?php echo htmlspecialchars(date('Y-m-d')); ?>" required>
        </div>
        <div class="form-group">
          <button type="submit" class="btn btn-primary"><i class="fas fa-edit"></i> فتح ملف اليوم</button>
        </div>
      </div>
    </form>
  </div>


  <div class="ui-card danger-zone no-print">
    <h2 style="color: var(--danger-color); border-bottom-color: #fed7d7;"><i class="fas fa-exclamation-triangle"></i>
      منطقة خطر: حذف السجلات حسب التاريخ</h2>
    <form method="POST"
      onsubmit="return confirm('تنبيـــه هام جداً:\nهل أنت متأكد تماماً من حذف هذه السجلات نهائياً؟\nسيتم حذف الحركات المالية للفترة المحددة، ولن يؤثر هذا على سجلات السُلف الأساسية في جدول السُلف.');">
      <div class="form-grid">
        <div class="form-group">
          <label><i class="fas fa-calendar-alt"></i> من تاريخ ووقت</label>
          <input type="datetime-local" name="delete_start_date" required>
        </div>
        <div class="form-group">
          <label><i class="fas fa-calendar-alt"></i> إلى تاريخ ووقت</label>
          <input type="datetime-local" name="delete_end_date" required>
        </div>
        <div class="form-group">
          <button type="submit" name="delete_expenses" class="btn btn-danger"><i class="fas fa-trash-alt"></i> حذف
            البيانات المحددة</button>
        </div>
      </div>
    </form>
  </div>
</main>

<?php require_once __DIR__ . '/../footer.php'; ?>
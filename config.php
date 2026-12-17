<?php
date_default_timezone_set('Africa/Cairo');

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

try {
  $db = new PDO(
    "mysql:host=localhost;port=3306;dbname=clothing_factory;charset=utf8mb4",
    "root",
    ""
  );

  $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  $db->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
  $db->exec("SET time_zone = '" . date('P') . "'");
} catch (PDOException $e) {
  die("فشل الاتصال بقاعدة البيانات: " . $e->getMessage());
}

require_once __DIR__ . '/attendance/attendance_common.php';

function ensureAttendanceTypeColumn()
{
  global $db;

  static $column_checked = false;
  if ($column_checked) {
    return;
  }
  $column_checked = true;

  try {
    $table_stmt = $db->query("SHOW TABLES LIKE 'attendance'");
    if (!$table_stmt || !$table_stmt->fetchColumn()) {
      return;
    }

    $column_stmt = $db->query("SHOW COLUMNS FROM attendance LIKE 'attendance_type'");
    if (!$column_stmt || !$column_stmt->fetch(PDO::FETCH_ASSOC)) {
      $db->exec("ALTER TABLE attendance ADD COLUMN attendance_type ENUM('present', 'paid_leave') NOT NULL DEFAULT 'present' AFTER late_hours");
    }
  } catch (PDOException $e) {
    file_put_contents(__DIR__ . '/debug.log', "خطأ في تحديث جدول attendance: " . $e->getMessage() . "\n", FILE_APPEND);
  }
}

ensureAttendanceTypeColumn();

function ensureSpecialClientShareTokensTable()
{
  global $db;

  static $table_checked = false;
  if ($table_checked) {
    return;
  }
  $table_checked = true;

  try {
    $db->exec(
      "CREATE TABLE IF NOT EXISTS special_client_share_tokens (\n"
      . "    id INT PRIMARY KEY AUTO_INCREMENT,\n"
      . "    client_id INT NOT NULL,\n"
      . "    token VARCHAR(64) NOT NULL UNIQUE,\n"
      . "    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,\n"
      . "    INDEX idx_special_share_client (client_id),\n"
      . "    FOREIGN KEY (client_id) REFERENCES special_clients(id) ON DELETE CASCADE\n"
      . ") CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    );
  } catch (PDOException $e) {
    file_put_contents(__DIR__ . '/debug.log', "خطأ في إنشاء جدول special_client_share_tokens: " . $e->getMessage() . "\n", FILE_APPEND);
  }
}

function ensureFactorySpecificItemPricesTable()
{
  global $db;

  static $table_checked = false;
  if ($table_checked) {
    return;
  }
  $table_checked = true;

  try {
    $db->exec(
      "CREATE TABLE IF NOT EXISTS factory_specific_item_prices (
          id INT PRIMARY KEY AUTO_INCREMENT,
          factory_id INT NOT NULL,
          item_name VARCHAR(255) NOT NULL,
          price_per_unit DOUBLE NOT NULL,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          INDEX idx_factory_specific_item_prices_factory (factory_id),
          INDEX idx_factory_specific_item_prices_name (item_name),
          CONSTRAINT fk_factory_specific_item_prices_factory FOREIGN KEY (factory_id) REFERENCES factories(id) ON DELETE CASCADE ON UPDATE CASCADE
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
  } catch (PDOException $e) {
    file_put_contents(__DIR__ . '/debug.log', "خطأ في إنشاء جدول factory_specific_item_prices: " . $e->getMessage() . "\n", FILE_APPEND);
  }
}

ensureFactorySpecificItemPricesTable();

function ensureFactorySpecificMaterialPricesTable()
{
  global $db;

  static $table_checked = false;
  if ($table_checked) {
    return;
  }
  $table_checked = true;

  try {
    $db->exec(
      "CREATE TABLE IF NOT EXISTS factory_specific_material_prices (
          id INT PRIMARY KEY AUTO_INCREMENT,
          factory_id INT NOT NULL,
          item_key VARCHAR(50) NOT NULL,
          price DECIMAL(12,2) NOT NULL DEFAULT 0,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY uq_factory_material (factory_id, item_key),
          INDEX idx_factory_specific_material_factory (factory_id),
          CONSTRAINT fk_factory_specific_material_factory FOREIGN KEY (factory_id) REFERENCES factories(id) ON DELETE CASCADE ON UPDATE CASCADE
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
  } catch (PDOException $e) {
    file_put_contents(__DIR__ . '/debug.log', "خطأ في إنشاء جدول factory_specific_material_prices: " . $e->getMessage() . "\n", FILE_APPEND);
  }
}

ensureFactorySpecificMaterialPricesTable();

function ensureSalesProductCodeColumns()
{
  global $db;

  static $checked = false;
  if ($checked) {
    return;
  }
  $checked = true;

  try {
    // 1. Check sold_products.product_code
    $table_stmt = $db->query("SHOW TABLES LIKE 'sold_products'");
    if ($table_stmt && $table_stmt->fetchColumn()) {
      $col_stmt = $db->query("SHOW COLUMNS FROM sold_products LIKE 'product_code'");
      if (!$col_stmt || !$col_stmt->fetch(PDO::FETCH_ASSOC)) {
        $db->exec("ALTER TABLE sold_products ADD COLUMN product_code VARCHAR(100) DEFAULT NULL AFTER product_name");
      }
    }

    // 2. Check special_client_prices.product_code
    $table_stmt = $db->query("SHOW TABLES LIKE 'special_client_prices'");
    if ($table_stmt && $table_stmt->fetchColumn()) {
      $col_stmt = $db->query("SHOW COLUMNS FROM special_client_prices LIKE 'product_code'");
      if (!$col_stmt || !$col_stmt->fetch(PDO::FETCH_ASSOC)) {
        $db->exec("ALTER TABLE special_client_prices ADD COLUMN product_code VARCHAR(100) DEFAULT NULL AFTER item_name");
      }
    }

    // 3. Check special_sold_products.product_code
    $table_stmt = $db->query("SHOW TABLES LIKE 'special_sold_products'");
    if ($table_stmt && $table_stmt->fetchColumn()) {
      $col_stmt = $db->query("SHOW COLUMNS FROM special_sold_products LIKE 'product_code'");
      if (!$col_stmt || !$col_stmt->fetch(PDO::FETCH_ASSOC)) {
        $db->exec("ALTER TABLE special_sold_products ADD COLUMN product_code VARCHAR(100) DEFAULT NULL AFTER product_name");
      }
    }
  } catch (PDOException $e) {
    file_put_contents(__DIR__ . '/debug.log', "خطأ في تحديث أعمدة كود المنتج: " . $e->getMessage() . "\n", FILE_APPEND);
  }
}

ensureSalesProductCodeColumns();


function getFactoryName()
{
  global $db;
  $stmt = $db->query("SELECT factory_name FROM settings WHERE id = 1");
  $result = $stmt->fetch(PDO::FETCH_ASSOC);
  return $result['factory_name'] ?? 'Sara Tex';
}

function getFactoryLogo()
{
  global $db;
  $stmt = $db->query("SELECT logo FROM settings WHERE id = 1");
  $result = $stmt->fetch(PDO::FETCH_ASSOC);
  return $result['logo'] ?? 'logo.png';
}

function getFactoryLogoUrl($base = null)
{
  if ($base === null) {
    $base = defined('ASSET_BASE') ? ASSET_BASE : '';
  }
  $raw = trim(getFactoryLogo());
  if ($raw === '') {
    return '';
  }
  if (preg_match('#^(https?://|/)#i', $raw)) {
    return $raw;
  }
  // Check if file physically exists from project root
  $fullPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $raw);
  if (file_exists($fullPath)) {
    return $base . ltrim($raw, '/');
  }
  // Fallbacks
  if (file_exists(__DIR__ . DIRECTORY_SEPARATOR . 'logo1.png')) {
    return $base . 'logo1.png';
  }
  return $base . ltrim($raw, '/');
}

/**
 * دالة مركزية لإنشاء رأس مستند الطباعة (Print Header)
 * متناسق، احترافي، مدمج المساحة، وداعم للشعار واسم المصنع وعنوان التقرير والميتا
 */
function renderPrintDocumentHeader($title, array $metaItems = [], $subtitle = '', array $options = [])
{
  $base = defined('ASSET_BASE') ? ASSET_BASE : '';
  $factoryName = $options['factory_name'] ?? getFactoryName();
  $logoUrl = $options['logo_url'] ?? getFactoryLogoUrl($base);
  $showLogo = !empty($logoUrl) && ($options['show_logo'] ?? true);
  $align = $options['align'] ?? 'center';
  $icon = $options['icon'] ?? '';
  $employeeName = $options['employee_name'] ?? '';
  ?>
  <header class="print-unified-header text-<?php echo htmlspecialchars($align); ?>">
    <div class="print-header-inner">
      <?php if ($showLogo): ?>
        <div class="print-header-brand">
          <img src="<?php echo htmlspecialchars($logoUrl); ?>" alt="شعار المصنع" class="print-brand-logo" onerror="this.style.display='none';">
        </div>
      <?php endif; ?>
      <div class="print-header-titles">
        <?php if (!empty($factoryName)): ?>
          <div class="print-factory-name"><?php echo nl2br(htmlspecialchars($factoryName)); ?></div>
        <?php endif; ?>
        <h1 class="print-doc-title">
          <?php if (!empty($icon)): ?><i class="<?php echo htmlspecialchars($icon); ?>" aria-hidden="true"></i> <?php endif; ?>
          <?php echo htmlspecialchars($title); ?>
        </h1>
        <?php if (!empty($subtitle)): ?>
          <div class="print-doc-subtitle"><?php echo htmlspecialchars($subtitle); ?></div>
        <?php endif; ?>
      </div>
    </div>
    <?php if (!empty($employeeName)): ?>
      <div class="print-header-employee-hero">
        <span class="emp-hero-label">العامل:</span>
        <span class="emp-hero-name"><?php echo htmlspecialchars($employeeName); ?></span>
      </div>
    <?php endif; ?>
    <?php if (!empty($metaItems)): ?>
      <div class="print-header-meta">
        <?php foreach ($metaItems as $key => $item): ?>
          <?php if (!empty($item)): ?>
            <span class="print-meta-badge">
              <?php
                if (is_array($item)) {
                    $lbl = $item['label'] ?? $item['key'] ?? '';
                    $val = $item['value'] ?? $item['val'] ?? '';
                    if ($lbl !== '') {
                        echo '<span class="meta-label">' . htmlspecialchars($lbl) . ':</span> ';
                    }
                    echo '<span class="meta-val font-mono">' . htmlspecialchars($val) . '</span>';
                } elseif (is_string($key) && !is_numeric($key)) {
                    echo '<span class="meta-label">' . htmlspecialchars($key) . ':</span> <span class="meta-val font-mono">' . htmlspecialchars($item) . '</span>';
                } else {
                    echo $item;
                }
              ?>
            </span>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </header>
  <?php
  return '';
}


// تنسيق رقم: بدون كسور لو صحيح، وإلا بأقل عدد خانات عشرية ضرورية (بدون أصفار زائدة)
// كانت معرَّفة محليًا ومكررة بنفس الجسم بالضبط في 4 ملفات تقارير مختلفة
function format_number($value) {
  if (floor($value) == $value) {
    return number_format($value, 0);
  }
  return rtrim(rtrim(number_format($value, 2), '0'), '.');
}

function getThemeColor()
{
  global $db;
  $stmt = $db->query("SELECT theme_color FROM settings WHERE id = 1");
  $result = $stmt->fetch(PDO::FETCH_ASSOC);
  return $result['theme_color'] ?? '#1e3a8a';
}

/* ==========================================================================
   نظام ألوان الواجهة القابل للتخصيص من الإعدادات (الشريط الجانبي، أزرار
   الإلغاء/الحذف، التعديل، الحفظ، الإضافة، خلفية الصفحة). كل لون له قيمة
   افتراضية آمنة، فلو لسه العمود مش موجود أو القيمة فاضية يرجع الافتراضي.
   ========================================================================== */
function getThemeSettings()
{
  global $db;
  $defaults = [
    'theme_color'      => '#1e3a8a', // الشريط الجانبي + اللون الأساسي العام
    'danger_color'      => '#dc2626', // إلغاء / حذف
    'edit_color'        => '#d97706', // تعديل
    'save_color'        => '#059669', // حفظ / تسجيل
    'add_color'         => '#2563eb', // إضافة
    'background_color'  => '#f3f4f6', // خلفية الصفحة
  ];
  try {
    $stmt = $db->query("SELECT theme_color, danger_color, edit_color, save_color, add_color, background_color FROM settings WHERE id = 1");
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
  } catch (PDOException $e) {
    $row = [];
  }
  $out = [];
  foreach ($defaults as $key => $default) {
    $out[$key] = !empty($row[$key]) ? $row[$key] : $default;
  }
  return $out;
}

function getEnabledModules()
{
  global $db;
  $stmt = $db->query("SELECT modules_enabled FROM settings WHERE id = 1");
  $result = $stmt->fetch(PDO::FETCH_ASSOC);
  return $result['modules_enabled'] ? explode(',', $result['modules_enabled']) : [];
}

function checkInvoicePassword($password)
{
  global $db;
  // كلمة السر تُقرأ من الإعدادات إن وُجدت، وإلا تُستخدم القيمة الافتراضية القديمة (لضمان عدم كسر أي حساب حالي)
  try {
    $stmt = $db->query("SELECT invoice_password_hash FROM settings WHERE id = 1");
    $hash = $stmt->fetchColumn();
    if ($hash) {
      return password_verify($password, $hash);
    }
  } catch (PDOException $e) {
    // العمود لسه مش موجود قبل تشغيل ملف التعديلات على قاعدة البيانات
  }
  return $password === '12345';
}

date_default_timezone_set('Africa/Cairo');
// أخطاء PHP لم تعد تُعرض للمستخدم (كانت تُسرّب أسماء جداول/مسارات)؛ لا تزال تُسجَّل في debug.log/ERROR.log
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

/* ==========================================================================
   ترقيات آمنة لقاعدة البيانات (idempotent) — تُنفَّذ مرة واحدة فقط لكل طلب
   ========================================================================== */
function ensureSchemaUpgrades(PDO $db)
{
  static $done = false;
  if ($done) return;
  $done = true;

  $hasColumn = function ($table, $column) use ($db) {
    $stmt = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $stmt->execute([$table, $column]);
    return (bool) $stmt->fetchColumn();
  };
  $hasTable = function ($table) use ($db) {
    $stmt = $db->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
    $stmt->execute([$table]);
    return (bool) $stmt->fetchColumn();
  };

  try {
    // بند 2: سجل حركات سلف العمال (أخذ/رد). كل الصفوف القديمة تبقى معناها كما هو (أخذ سلفة).
    if (!$hasColumn('employee_advances', 'type')) {
      $db->exec("ALTER TABLE employee_advances ADD COLUMN type ENUM('take','repay') NOT NULL DEFAULT 'take' AFTER amount");
    }
    // بند 4: ملاحظة المكافآت (موجودة أصلًا هنا، لكن نتأكد احتياطيًا)
    if (!$hasColumn('factory_rewards', 'notes')) {
      $db->exec("ALTER TABLE factory_rewards ADD COLUMN notes TEXT NULL AFTER amount");
    }
    // بند 7/8/9: أسعار الخيط والاستك
    if (!$hasTable('material_prices')) {
      $db->exec("CREATE TABLE IF NOT EXISTS material_prices (
          item_key VARCHAR(50) NOT NULL PRIMARY KEY,
          price DECIMAL(12,2) NOT NULL DEFAULT 0,
          updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
      ) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
      $db->exec("INSERT IGNORE INTO material_prices (item_key, price) VALUES
          ('thread_colors',0),('thread_black_white',0),('thread_wrapped_rolls',0),('elastic_kg',0)");
    }
    // ربط السُلف بحركات الخزينة اليومية (المصاريف/الدخل) بشكل دقيق بدل التخمين بالمبلغ+التاريخ
    if (!$hasColumn('daily_expenses', 'source_table')) {
      $db->exec("ALTER TABLE daily_expenses ADD COLUMN source_table VARCHAR(40) NULL, ADD COLUMN source_id INT NULL, ADD INDEX idx_de_source (source_table, source_id)");
    }
    if (!$hasColumn('daily_income', 'source_table')) {
      $db->exec("ALTER TABLE daily_income ADD COLUMN source_table VARCHAR(40) NULL, ADD COLUMN source_id INT NULL, ADD INDEX idx_di_source (source_table, source_id)");
    }
    // بند رد سلف العمال: خيار السداد (نقدي / خصم من الراتب) وتاريخ الخصم
    if (!$hasColumn('employee_advances', 'repay_method')) {
      $db->exec("ALTER TABLE employee_advances ADD COLUMN repay_method ENUM('cash','salary') NOT NULL DEFAULT 'cash' AFTER type");
    }
    if (!$hasColumn('employee_advances', 'salary_deduction_date')) {
      $db->exec("ALTER TABLE employee_advances ADD COLUMN salary_deduction_date DATE NULL AFTER repay_method");
    }
    // بند رد سلف المصنعية والموردين: خيار المعالجة (في المصاريف اليومية أو في السلف فقط)
    if (!$hasColumn('factory_cash_advances', 'repay_method')) {
      $db->exec("ALTER TABLE factory_cash_advances ADD COLUMN repay_method VARCHAR(20) NOT NULL DEFAULT 'daily' AFTER type");
    }
    if (!$hasColumn('supplier_child_advances', 'repay_method')) {
      $db->exec("ALTER TABLE supplier_child_advances ADD COLUMN repay_method VARCHAR(20) NOT NULL DEFAULT 'daily' AFTER type");
    }
    if ($hasTable('salary_transactions') && !$hasColumn('salary_transactions', 'source_table')) {
      $db->exec("ALTER TABLE salary_transactions ADD COLUMN source_table VARCHAR(40) NULL, ADD COLUMN source_id INT NULL, ADD INDEX idx_st_source (source_table, source_id)");
    }
    if ($hasTable('fixed_salary_transactions') && !$hasColumn('fixed_salary_transactions', 'source_table')) {
      $db->exec("ALTER TABLE fixed_salary_transactions ADD COLUMN source_table VARCHAR(40) NULL, ADD COLUMN source_id INT NULL, ADD INDEX idx_fst_source (source_table, source_id)");
    }
    // كلمة سر الفواتير القابلة للتغيير من الإعدادات
    if (!$hasColumn('settings', 'invoice_password_hash')) {
      $db->exec("ALTER TABLE settings ADD COLUMN invoice_password_hash VARCHAR(255) NULL");
    }
    // ألوان الواجهة القابلة للتخصيص من الإعدادات
    foreach (['danger_color', 'edit_color', 'save_color', 'add_color', 'background_color'] as $col) {
      if (!$hasColumn('settings', $col)) {
        $db->exec("ALTER TABLE settings ADD COLUMN $col VARCHAR(20) NULL");
      }
    }
  } catch (PDOException $e) {
    file_put_contents(__DIR__ . '/debug.log', "خطأ في ترقية قاعدة البيانات: " . $e->getMessage() . "\n", FILE_APPEND);
  }
}
ensureSchemaUpgrades($db);

/* ==========================================================================
   دوال موحدة لعرض وضبط التاريخ والوقت في جميع أنحاء النظام
   ========================================================================== */
function format_datetime_display($datetime)
{
  if (empty($datetime) || $datetime === '0000-00-00' || $datetime === '0000-00-00 00:00:00') {
    return '-';
  }
  $ts = strtotime($datetime);
  if (!$ts) {
    return htmlspecialchars((string) $datetime);
  }

  $time_part = date('H:i:s', $ts);
  // إذا كان هناك وقت فعلي مسجل (غير 00:00:00) يُعرض مثل المصاريف اليومية: YYYY-MM-DD - hh:mm AM/PM
  if ($time_part !== '00:00:00') {
    return date('Y-m-d - h:i A', $ts);
  }
  // إذا كان الوقت 00:00:00 يُعرض التاريخ فقط لتجنب ظهور 00:00:00
  return date('Y-m-d', $ts);
}

function normalize_input_datetime($input_date)
{
  if (empty($input_date)) {
    return date('Y-m-d H:i:s');
  }
  $trimmed = trim((string) $input_date);
  // إذا كان مدخل datetime-local مثل 2026-10-11T01:30
  if (strpos($trimmed, 'T') !== false) {
    $ts = strtotime($trimmed);
    return $ts ? date('Y-m-d H:i:s', $ts) : date('Y-m-d H:i:s');
  }
  // إذا كان مدخل تاريخ فقط Y-m-d
  if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
    if ($trimmed === date('Y-m-d')) {
      return date('Y-m-d H:i:s');
    }
    return $trimmed . ' ' . date('H:i:s');
  }
  // إذا كان يحتوي على 00:00:00 وهو تاريخ اليوم
  if (preg_match('/^(\d{4}-\d{2}-\d{2})\s+00:00:00$/', $trimmed, $m)) {
    if ($m[1] === date('Y-m-d')) {
      return date('Y-m-d H:i:s');
    }
  }
  $ts = strtotime($trimmed);
  return $ts ? date('Y-m-d H:i:s', $ts) : date('Y-m-d H:i:s');
}

/* ==========================================================================
   ربط حركات السلف (عمال/مصنعية/موردين) بحركات الخزينة اليومية (مصروف/دخل)
   بحيث تظهر أي حركة سلفة "بتاريخ يومها" في صفحة المصاريف اليومية، أيًا كانت
   الصفحة التي أُنشئت منها، والعكس صحيح.
   direction: 'out' = مصروف (سلفة نخرجها) ، 'in' = دخل (سلفة بترجع لنا)
   ========================================================================== */
function syncAdvanceCashEntry(PDO $db, $source_table, $source_id, $direction, $description, $amount, $date)
{
  // نحذف أي قيد قديم مرتبط بنفس الحركة أولًا (يغطي حالة تعديل الحركة أو تغيير نوعها)
  deleteAdvanceCashEntry($db, $source_table, $source_id);
  $normalized_date = normalize_input_datetime($date);
  if ($direction === 'in') {
    $stmt = $db->prepare("INSERT INTO daily_income (amount, notes, date, source_table, source_id) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$amount, $description, $normalized_date, $source_table, $source_id]);
  } else {
    $stmt = $db->prepare("INSERT INTO daily_expenses (description, amount, date, source_table, source_id) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$description, $amount, $normalized_date, $source_table, $source_id]);
  }
}

function deleteAdvanceCashEntry(PDO $db, $source_table, $source_id)
{
  $stmt = $db->prepare("DELETE FROM daily_expenses WHERE source_table = ? AND source_id = ?");
  $stmt->execute([$source_table, $source_id]);
  $stmt = $db->prepare("DELETE FROM daily_income WHERE source_table = ? AND source_id = ?");
  $stmt->execute([$source_table, $source_id]);
}

/* ==========================================================================
   ربط رد سُلف العمال بخصومات الراتب (مسير الرواتب) في تاريخ محدد
   ========================================================================== */
function syncAdvanceSalaryDeduction(PDO $db, $employee_id, $advance_id, $amount, $date, $notes = '')
{
  deleteAdvanceSalaryDeduction($db, $advance_id);

  $stmt = $db->prepare("SELECT salary_type FROM employees WHERE id = ?");
  $stmt->execute([$employee_id]);
  $salary_type = $stmt->fetchColumn() ?: 'regular';

  $desc = 'خصم سداد سُلفة (مستقطع من الراتب)';
  if (!empty($notes)) {
    $desc .= ' - ' . $notes;
  }

  $deduction_date = !empty($date) ? date('Y-m-d', strtotime($date)) : date('Y-m-d');

  if ($salary_type === 'fixed') {
    $cycle_no = 1;
    try {
      $fseStmt = $db->prepare("SELECT payout_type FROM fixed_salary_employees WHERE employee_id = ? AND is_active = 1");
      $fseStmt->execute([$employee_id]);
      $payout_type = $fseStmt->fetchColumn() ?: 'month';
      $day = (int) date('j', strtotime($deduction_date));
      if ($payout_type === 'week') {
        $cycle_no = min(4, max(1, (int) ceil($day / 7)));
      } elseif ($payout_type === 'custom') {
        $cycle_no = ($day <= 15) ? 1 : 2;
      }
    } catch (Exception $e) {
      $cycle_no = 1;
    }

    $stmt = $db->prepare("INSERT INTO fixed_salary_transactions (employee_id, type, cycle_no, amount, date, notes, source_table, source_id) VALUES (?, 'deduction', ?, ?, ?, ?, 'employee_advances', ?)");
    $stmt->execute([$employee_id, $cycle_no, $amount, $deduction_date, $desc, $advance_id]);
  } else {
    $stmt = $db->prepare("INSERT INTO salary_transactions (employee_id, type, amount, date, notes, source_table, source_id) VALUES (?, 'deduction', ?, ?, ?, 'employee_advances', ?)");
    $stmt->execute([$employee_id, $amount, $deduction_date, $desc, $advance_id]);
  }
}

function deleteAdvanceSalaryDeduction(PDO $db, $advance_id)
{
  $stmt = $db->prepare("DELETE FROM salary_transactions WHERE source_table = 'employee_advances' AND source_id = ?");
  $stmt->execute([$advance_id]);
  $stmt = $db->prepare("DELETE FROM fixed_salary_transactions WHERE source_table = 'employee_advances' AND source_id = ?");
  $stmt->execute([$advance_id]);
}

/* ==========================================================================
   بند 7/8/9/10: أسعار الخيط والاستك + عرض تفاصيل سُلفة الخروج
   ========================================================================== */
function factoryMaterialKinds()
{
  return [
    'ألوان'                  => ['key' => 'thread_colors',        'unit' => 'kg',    'label' => 'ألوان',                 'type' => 'thread'],
    'أبيض وأسود'             => ['key' => 'thread_black_white',   'unit' => 'kg',    'label' => 'أبيض وأسود',            'type' => 'thread'],
    'بكرات مغلفة (شركات)'    => ['key' => 'thread_wrapped_rolls', 'unit' => 'piece', 'label' => 'بكرات مغلفة (شركات)',   'type' => 'thread'],
    'استك'                   => ['key' => 'elastic_kg',           'unit' => 'kg',    'label' => 'استك',                  'type' => 'elastic'],
  ];
}

function getMaterialPrices(PDO $db, $factory_id = 0)
{
  $rows = $db->query("SELECT item_key, price FROM material_prices")->fetchAll(PDO::FETCH_KEY_PAIR);
  $prices = array_map('floatval', $rows ?: []);

  $factory_id = intval($factory_id);
  if ($factory_id > 0) {
    $stmt = $db->prepare("SELECT item_key, price FROM factory_specific_material_prices WHERE factory_id = ?");
    $stmt->execute([$factory_id]);
    $specific_rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($specific_rows as $key => $val) {
      if ($val !== null && $val !== '') {
        $prices[$key] = floatval($val);
      }
    }
  }

  return $prices;
}

function factoryAdvanceTypeLabel(array $advance)
{
  if (($advance['type'] ?? '') === 'cash') return 'نقدي';
  return (($advance['thread_color'] ?? '') === 'استك') ? 'استك' : 'خيط';
}

function formatFactoryAdvanceDetails(array $advance)
{
  if (($advance['type'] ?? '') !== 'thread') {
    return "المبلغ: " . number_format((float)($advance['cash_amount'] ?? 0), 2) . " جنيه";
  }
  $kinds = factoryMaterialKinds();
  $name  = $advance['thread_color'] ?? '';
  $qty   = (float)($advance['thread_quantity'] ?? 0);
  $price = (float)($advance['thread_price_per_kg'] ?? 0);
  $total = number_format($qty * $price, 2);
  if (($kinds[$name]['unit'] ?? 'kg') === 'piece') {
    return "الصنف: " . htmlspecialchars($name) . ", العدد: " . number_format($qty, 0) . " بكرة, سعر البكرة: " . number_format($price, 2) . " جنيه, الناتج: $total جنيه";
  }
  $label = ($name === 'استك') ? 'الصنف: استك' : 'لون: ' . htmlspecialchars($name);
  return "$label, الكمية: " . number_format($qty, 2) . " كيلو, السعر: " . number_format($price, 2) . " جنيه/كيلو, الناتج: $total جنيه";
}

/* ==========================================================================
   نظام الملاحظات الاحترافي - تفكيك أسطر الملاحظات وتجاهل الأسطر الفارغة
   ========================================================================== */
function parseNotesLines($notes)
{
  if (empty($notes)) {
    return [];
  }
  $lines = preg_split('/[\r\n]+/', (string)$notes);
  $clean = [];
  foreach ($lines as $line) {
    $trimmed = trim($line);
    // إزالة رموز النقاط السابقة (• أو ● أو - أو *) لتنظيف النص
    $stripped = preg_replace('/^[\s\x{2022}\x{25CF}\-\*]+/u', '', $trimmed);
    $stripped = trim($stripped);
    // تجاهل الأسطر الفارغة تماماً (عدم عمل أي نقطة للسطر الفارغ)
    if ($stripped !== '') {
      $clean[] = $stripped;
    }
  }
  return $clean;
}

function renderNotesBullets($notes, $fallback = '—')
{
  $lines = parseNotesLines($notes);
  if (empty($lines)) {
    return '<span class="note-empty-dash">' . htmlspecialchars($fallback) . '</span>';
  }
  $html = '<div class="notes-bullet-list" data-notes-enhanced="1">';
  foreach ($lines as $line) {
    $html .= '<div class="note-bullet-item"><span class="note-bullet-dot" aria-hidden="true"></span><span class="note-bullet-text">' . htmlspecialchars($line) . '</span></div>';
  }
  $html .= '</div>';
  return $html;
}

if (!function_exists('renderNotesAsBullets')) {
  function renderNotesAsBullets($notes, $fallback = '—')
  {
    return renderNotesBullets($notes, $fallback);
  }
}


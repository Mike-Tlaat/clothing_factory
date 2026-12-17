<?php
ob_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';

/* ==========================================================================
   مسار الأصول/الصفحات الجذري (ASSET_BASE): بما أن ملفات كل قسم بقت جوه
   فولدر خاص بيها (factory/, employees/, ...)، لازم كل رابط/أصل (CSS, JS,
   صور, روابط صفحات تانية) يتبني بالنسبة لعمق الصفحة الحالية. هذا المتغير
   يُحسب هنا مرة واحدة فقط ويُستخدم في كل مكان بدل كتابة مسارات ثابتة.
   == "" لصفحات الجذر، "../" لصفحات أي قسم فرعي. ==
   ========================================================================== */
if (!defined('ASSET_BASE')) {
    $rootDir = __DIR__;
    $currentDir = isset($_SERVER['SCRIPT_FILENAME']) ? dirname(realpath($_SERVER['SCRIPT_FILENAME']) ?: $_SERVER['SCRIPT_FILENAME']) : $rootDir;
    $relative = str_replace('\\', '/', substr($currentDir, strlen($rootDir)));
    $relative = trim($relative, '/');
    $depth = $relative === '' ? 0 : substr_count($relative, '/') + 1;
    define('ASSET_BASE', str_repeat('../', $depth));
}
$ASSET_BASE = ASSET_BASE;

$factory_name = getFactoryName();
$factory_logo = getFactoryLogo();
$theme = getThemeSettings();
$enabled_modules = getEnabledModules();
$style_file = __DIR__ . DIRECTORY_SEPARATOR . 'style.css';
$style_version = (string) time();

$module_groups = [
    'expenses' => [
        'title' => 'المصاريف اليومية',
        'items' => [
            'daily_expenses' => ['name' => 'المصاريف اليومية', 'url' => 'expenses/daily_expenses_index.php', 'icon' => 'fa-money-bill-wave'],
        ]
    ],
    'hr' => [
        'title' => 'شؤون العاملين والرواتب',
        'items' => [
            'employees' => ['name' => 'سجل العاملين', 'url' => 'employees/employees_index.php', 'icon' => 'fa-users'],
            'regular_employees' => ['name' => 'العمال المنتظمون', 'url' => 'employees/regular_employees.php', 'icon' => 'fa-user-check'],
            'attendance' => ['name' => 'سجل الحضور', 'url' => 'attendance/attendance_index.php', 'icon' => 'fa-user-clock'],
            'deduction_requests_manager' => ['name' => 'طلبات الاستئذان', 'url' => 'attendance/deduction_requests_manager.php', 'icon' => 'fa-door-open'],
            'production_attendance_rules' => ['name' => 'قواعد الحضور الإجبارية', 'url' => 'attendance/production_attendance_rules.php', 'icon' => 'fa-calendar-check'],
            'employee_advances' => ['name' => 'سُلف العاملين', 'url' => 'employees/employee_advances.php', 'icon' => 'fa-hand-holding-usd'],
            'salaries' => ['name' => 'المرتبات والأجور', 'url' => 'salaries/salaries_index.php', 'icon' => 'fa-wallet'],
            'reports' => ['name' => 'تقارير العمال (القبض)', 'url' => 'reports/reports_index.php', 'icon' => 'fa-file-invoice-dollar'],
        ]
    ],
    'production' => [
        'title' => 'التشغيل والمصنعية',
        'items' => [
            'factories' => ['name' => 'المصنعية ', 'url' => 'factory/factories_index.php', 'icon' => 'fa-industry'],
        ]
    ],
    'inventory_sales' => [
        'title' => 'المخزون والإنتاج والمبيعات',
        'items' => [
            'raw_materials' => ['name' => 'المواد الخام', 'url' => 'materials/raw_materials_index.php', 'icon' => 'fa-boxes'],
            'products' => ['name' => 'منتجات المصنع', 'url' => 'sales/products_index.php', 'icon' => 'fa-tshirt'],
            'sold_products' => ['name' => 'فواتير بيع المنتجات', 'url' => 'sales/sold_products_index.php', 'icon' => 'fa-file-invoice'],
        ]
    ],
    'suppliers' => [
        'title' => 'الموردين والديون',
        'items' => [
            'supplier_advances' => ['name' => 'سُلف الموردين', 'url' => 'suppliers/supplier_advances.php', 'icon' => 'fa-handshake'],
            'debts_and_receivables' => ['name' => 'الديون والمستحقات', 'url' => 'suppliers/debts_and_receivables.php', 'icon' => 'fa-balance-scale'],
        ]
    ],
    'analytics' => [
        'title' => 'التقارير والمؤشرات',
        'items' => [
            'overall_summary' => ['name' => 'الملخص الشامل', 'url' => 'reports/overall_summary.php', 'icon' => 'fa-chart-pie'],
        ]
    ]
];

$modules = [];
foreach ($module_groups as $group) {
    foreach ($group['items'] as $mKey => $mVal) {
        $modules[$mKey] = $mVal;
    }
}


$current_page = basename($_SERVER['PHP_SELF']);
$is_spa_partial = (isset($_GET['spa']) && $_GET['spa'] === '1') || (isset($_SERVER['HTTP_X_SPA_REQUEST']) && $_SERVER['HTTP_X_SPA_REQUEST'] === '1');

if ($is_spa_partial) {
    echo '<div class="spa-page-root">';
    return;
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sara Tex</title>
    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="/112233.ico">
    <!-- دعم أجهزة Apple -->
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <!-- تحديد الاسم الثابت للموقع -->
    <meta name="application-name" content="Sara Tex">
    <meta name="apple-mobile-web-app-title" content="Sara Tex">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&family=Tajawal:wght@400;500;700&display=swap" rel="stylesheet">
    <!-- روابط Bootstrap و Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Font Awesome (used across pages: fas/fa-*) -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <!-- Global Enterprise Stylesheet (Single Source of Truth) -->
    <link rel="stylesheet" href="<?php echo $ASSET_BASE; ?>style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="<?php echo $ASSET_BASE; ?>assets/css/print.css?v=<?php echo time(); ?>">

    <script>
        /* تطبيق الوضع والمظهر قبل رسم الصفحة لمنع الوميض FOUC وضمان سرعة الاستجابة الفورية (0ms) */
        (function () {
            try {
                var savedTheme = localStorage.getItem('saratex-theme-name') || 'default';
                var savedMode = localStorage.getItem('saratex-theme') || 'light';
                var root = document.documentElement;
                
                if (savedTheme === 'custom') {
                    root.setAttribute('data-theme', 'custom');
                    root.setAttribute('data-theme-name', 'custom');
                    root.setAttribute('data-mode', 'custom');
                    
                    var palStr = localStorage.getItem('saratex-custom-palette');
                    if (palStr) {
                        var p = JSON.parse(palStr);
                        var lum = function(c) {
                            if (!c) return 0.5;
                            c = c.replace('#', '').trim();
                            if (c.length === 3) c = c.split('').map(function(x){return x+x;}).join('');
                            if (c.length !== 6) return 0.5;
                            var r = parseInt(c.substring(0, 2), 16)/255, g = parseInt(c.substring(2, 4), 16)/255, b = parseInt(c.substring(4, 6), 16)/255;
                            return 0.2126 * r + 0.7152 * g + 0.0722 * b;
                        };
                        var contrast = function(c) { return lum(c) > 0.42 ? '#0f172a' : '#ffffff'; };
                        var isDark = lum(p.bg_app) < 0.25;
                        root.setAttribute('data-bs-theme', isDark ? 'dark' : 'light');
                        root.style.colorScheme = isDark ? 'dark' : 'light';
                        
                        var customStyle = document.createElement('style');
                        customStyle.id = 'saratex-custom-theme-vars';
                        customStyle.textContent = '[data-theme="custom"], [data-mode="custom"], html[data-theme="custom"], body[data-theme="custom"] {' +
                            '--sidebar-bg:' + (p.sidebar_bg || '#1e3a8a') + ' !important;' +
                            '--sidebar-text:' + contrast(p.sidebar_bg || '#1e3a8a') + ' !important;' +
                            '--bg-app:' + (p.bg_app || '#f4f6f9') + ' !important;' +
                            '--page-bg:' + (p.bg_app || '#f4f6f9') + ' !important;' +
                            '--bg-color:' + (p.bg_app || '#f4f6f9') + ' !important;' +
                            '--bg-surface:' + (p.bg_surface || '#ffffff') + ' !important;' +
                            '--card-bg:' + (p.bg_surface || '#ffffff') + ' !important;' +
                            '--surface:' + (p.bg_surface || '#ffffff') + ' !important;' +
                            '--bg-subtle:' + (p.bg_subtle || '#eef2f6') + ' !important;' +
                            '--secondary-bg:' + (p.secondary_bg || '#e2e8f0') + ' !important;' +
                            '--primary:' + (p.primary || '#1e3a8a') + ' !important;' +
                            '--primary-color:' + (p.primary || '#1e3a8a') + ' !important;' +
                            '--primary-contrast:' + contrast(p.primary || '#1e3a8a') + ' !important;' +
                            '--add-color:' + (p.add_color || '#2563eb') + ' !important;' +
                            '--add-contrast:' + contrast(p.add_color || '#2563eb') + ' !important;' +
                            '--edit-color:' + (p.edit_color || '#d97706') + ' !important;' +
                            '--edit-contrast:' + contrast(p.edit_color || '#d97706') + ' !important;' +
                            '--danger-color:' + (p.danger_color || '#dc2626') + ' !important;' +
                            '--danger:' + (p.danger_color || '#dc2626') + ' !important;' +
                            '--danger-contrast:' + contrast(p.danger_color || '#dc2626') + ' !important;' +
                            '--print-btn-color:' + (p.print_color || '#475569') + ' !important;' +
                            '--print-btn-contrast:' + contrast(p.print_color || '#475569') + ' !important;' +
                            '--save-color:' + (p.save_color || '#059669') + ' !important;' +
                            '--save-contrast:' + contrast(p.save_color || '#059669') + ' !important;' +
                            '--btn-secondary-bg:' + (p.secondary_bg || '#e2e8f0') + ' !important;' +
                            '--input-bg:' + (p.input_bg || '#ffffff') + ' !important;' +
                            '--border-color:' + (p.border_color || '#cbd5e1') + ' !important;' +
                            '--text-primary:' + (p.text_primary || '#0f172a') + ' !important;' +
                            '--text-secondary:' + (p.text_secondary || '#475569') + ' !important;' +
                            '--heading-color:' + (p.heading_color || '#0f172a') + ' !important;' +
                            '--icon-color:' + (p.icon_color || '#1e3a8a') + ' !important;' +
                            '--link-color:' + (p.link_color || '#1e3a8a') + ' !important;' +
                            '--accent-color:' + (p.accent_color || '#3b82f6') + ' !important;' +
                            '--hover-bg:' + (p.hover_bg || 'rgba(0,0,0,0.05)') + ' !important;' +
                            '--focus-color:' + (p.focus_color || '#3b82f6') + ' !important;' +
                            '--status-success:' + (p.status_success || '#059669') + ' !important;' +
                            '--status-warning:' + (p.status_warning || '#d97706') + ' !important;' +
                            '--status-danger:' + (p.status_danger || '#dc2626') + ' !important;' +
                            '--status-info:' + (p.status_info || '#0284c7') + ' !important;' +
                        '}' +
                        '[data-theme="custom"] .sidebar { background-color: ' + (p.sidebar_bg || '#1e3a8a') + ' !important; color: ' + contrast(p.sidebar_bg || '#1e3a8a') + ' !important; }' +
                        '[data-theme="custom"] body { background-color: ' + (p.bg_app || '#f4f6f9') + ' !important; color: ' + (p.text_primary || '#0f172a') + ' !important; }';
                        document.head.appendChild(customStyle);
                    }
                } else {
                    var oldCustom = document.getElementById('saratex-custom-theme-vars');
                    if (oldCustom) oldCustom.remove();
                    var oldPreset = document.getElementById('saratex-live-preset-vars');
                    if (oldPreset) oldPreset.remove();
                    if (savedMode !== 'dark' && savedMode !== 'light') savedMode = 'light';
                    var finalTheme = (savedMode === 'dark' && savedTheme === 'default') ? 'dark' : savedTheme;
                    root.setAttribute('data-theme', finalTheme);
                    root.setAttribute('data-mode', savedMode);
                    root.setAttribute('data-theme-name', savedTheme);
                    root.setAttribute('data-bs-theme', savedMode);
                    root.style.colorScheme = savedMode;
                }
            } catch (e) {}
        })();
    </script>
    <style>
        /* الألوان القابلة للتخصيص من قاعدة البيانات للوضع الافتراضي فقط */
        :root[data-theme="default"]:not([data-mode="dark"]),
        html[data-theme="default"]:not([data-mode="dark"]),
        :root:not([data-theme]):not([data-mode="dark"]) {
            --primary: <?php echo htmlspecialchars($theme['theme_color']); ?>;
            --primary-color: <?php echo htmlspecialchars($theme['theme_color']); ?>;
            --sidebar-bg: <?php echo htmlspecialchars($theme['theme_color']); ?>;
            --danger-color: <?php echo htmlspecialchars($theme['danger_color']); ?>;
            --edit-color: <?php echo htmlspecialchars($theme['edit_color']); ?>;
            --save-color: <?php echo htmlspecialchars($theme['save_color']); ?>;
            --add-color: <?php echo htmlspecialchars($theme['add_color']); ?>;
            --page-bg: <?php echo htmlspecialchars($theme['background_color']); ?>;
        }
        :root {
            --print-watermark: url('<?php echo $ASSET_BASE . htmlspecialchars($factory_logo) . '?v=' . time(); ?>');
        }
    </style>
    <script>
        window.ASSET_BASE = <?php echo json_encode($ASSET_BASE); ?>;
    </script>
</head>
<body>
    <div class="sidebar no-print">
        <div class="sidebar-actions">
            <a href="#" class="back-link" title="رجوع للخلف"><i class="fas fa-arrow-right"></i> <span>رجوع</span></a>
            <button type="button" id="darkModeToggle" class="dark-toggle-btn" aria-label="تبديل الوضع الداكن" title="تبديل الوضع الداكن">
                <svg class="theme-svg-icon theme-icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" fill="currentColor" fill-opacity="0.18"></path><path d="M19 2l.6 1.9 1.9.6-1.9.6-.6 1.9-.6-1.9-1.9-.6 1.9-.6z" fill="currentColor"></path></svg>
            </button>
            <button type="button" class="dark-toggle-btn theme-picker-btn" aria-label="مظهر النظام والسمات" title="تخصيص المظهر والسمات">
                <svg class="theme-svg-icon theme-icon-palette" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10c.83 0 1.5-.67 1.5-1.5 0-.39-.15-.74-.39-1.01-.24-.26-.39-.61-.39-1 0-.83.67-1.5 1.5-1.5H16c3.31 0 6-2.69 6-6 0-4.97-4.48-8.99-10-8.99z" fill="currentColor" fill-opacity="0.12"></path><circle cx="7.5" cy="11.5" r="1.5" fill="currentColor"></circle><circle cx="10.5" cy="7.5" r="1.5" fill="currentColor"></circle><circle cx="14.5" cy="7.5" r="1.5" fill="currentColor"></circle><circle cx="17.5" cy="11.5" r="1.5" fill="currentColor"></circle></svg>
            </button>
        </div>
        <div class="sidebar-brand">
            <img src="<?php echo $ASSET_BASE . htmlspecialchars($factory_logo); ?>" alt="شعار المصنع" class="sidebar-logo">
            <h1 class="sidebar-title"><?php echo nl2br(htmlspecialchars($factory_name)); ?></h1>
        </div>
        <nav class="sidebar-nav">
            <a href="<?php echo $ASSET_BASE; ?>home.php" class="sidebar-link <?php echo ($current_page === 'home.php') ? 'active' : ''; ?>" style="margin-bottom: 6px;">
                <i class="fas fa-chart-pie"></i> <span>الرئيسية</span>
            </a>
            <?php foreach ($module_groups as $group): ?>
                <?php 
                    $enabled_group_items = [];
                    foreach ($group['items'] as $key => $module) {
                        if (in_array($key, $enabled_modules)) {
                            $enabled_group_items[$key] = $module;
                        }
                    }
                ?>
                <?php if (!empty($enabled_group_items)): ?>
                    <div class="sidebar-section-title">
                        <span><?php echo htmlspecialchars($group['title']); ?></span>
                    </div>
                    <?php foreach ($enabled_group_items as $key => $module): ?>
                        <?php $isActive = ($current_page === basename($module['url'])); ?>
                        <a href="<?php echo $ASSET_BASE . $module['url']; ?>" class="sidebar-link <?php echo $isActive ? 'active' : ''; ?>">
                            <i class="fas <?php echo $module['icon']; ?>"></i> <span><?php echo $module['name']; ?></span>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php endforeach; ?>

            <div class="sidebar-section-title">
                <span>النظام</span>
            </div>
            <?php if (isset($_SESSION['user_id'])): ?>
                <?php $isSettingsActive = ($current_page === 'settings_index.php' || $current_page === 'settings_change_password.php'); ?>
                <a href="<?php echo $ASSET_BASE; ?>settings/settings_index.php" class="sidebar-link <?php echo $isSettingsActive ? 'active' : ''; ?>">
                    <i class="fas fa-cog"></i> <span>الإعدادات</span>
                </a>
            <?php endif; ?>
            <a href="<?php echo $ASSET_BASE; ?>logout.php" class="sidebar-link logout-link">
                <i class="fas fa-sign-out-alt"></i> <span>تسجيل الخروج</span>
            </a>
        </nav>
    </div>
    <script>
        (function() {
            try {
                var sb = document.querySelector('.sidebar');
                if (!sb) return;
                var saved = sessionStorage.getItem('saratex_sidebar_scroll_top');
                if (saved !== null && saved !== '') {
                    sb.scrollTop = parseInt(saved, 10) || 0;
                } else {
                    var activeLink = sb.querySelector('.sidebar-link.active');
                    if (activeLink) {
                        var rect = activeLink.getBoundingClientRect();
                        var sbRect = sb.getBoundingClientRect();
                        if (rect.top < sbRect.top || rect.bottom > sbRect.bottom) {
                            activeLink.scrollIntoView({ block: 'center', behavior: 'auto' });
                        }
                    }
                }
            } catch (e) {}
        })();
    </script>
    <?php
    $app_bar_mapping = [
        'home.php' => ['title' => 'لوحة المؤشرات والإحصائيات الرئيسية', 'module' => 'الرئيسية', 'icon' => 'fa-chart-pie', 'key' => 'home_dashboard'],
        'daily_expenses_index.php' => ['title' => 'المصاريف اليومية والخزينة', 'module' => 'المصاريف اليومية', 'icon' => 'fa-money-bill-wave', 'key' => 'daily_expenses_index'],
        'cash_expenses_add.php' => ['title' => 'إضافة مصاريف كاش', 'module' => 'المصاريف اليومية', 'icon' => 'fa-money-bill-wave', 'key' => 'cash_expenses_add'],
        'edit_expense.php' => ['title' => 'تعديل مصروف', 'module' => 'المصاريف اليومية', 'icon' => 'fa-edit', 'key' => 'edit_expense'],
        'add_daily_income.php' => ['title' => 'إضافة دخل يومي', 'module' => 'المصاريف اليومية', 'icon' => 'fa-plus-circle', 'key' => 'add_daily_income'],
        'edit_daily_income.php' => ['title' => 'تعديل دخل يومي', 'module' => 'المصاريف اليومية', 'icon' => 'fa-edit', 'key' => 'edit_daily_income'],
        'add_discount.php' => ['title' => 'إضافة خصم', 'module' => 'المصاريف اليومية', 'icon' => 'fa-minus-circle', 'key' => 'add_discount'],
        'edit_discount.php' => ['title' => 'تعديل خصم', 'module' => 'المصاريف اليومية', 'icon' => 'fa-edit', 'key' => 'edit_discount'],
        'daily_details.php' => ['title' => 'تفاصيل اليومية', 'module' => 'المصاريف اليومية', 'icon' => 'fa-calendar-day', 'key' => 'daily_details'],
        'summary_expenses.php' => ['title' => 'ملخص الإجماليات', 'module' => 'المصاريف اليومية', 'icon' => 'fa-chart-pie', 'key' => 'summary_expenses'],
        'summary_expenses_view.php' => ['title' => 'عرض ملخص المصاريف', 'module' => 'المصاريف اليومية', 'icon' => 'fa-chart-pie', 'key' => 'summary_expenses'],
        'daily_expenses_print.php' => ['title' => 'طباعة المصاريف اليومية', 'module' => 'المصاريف اليومية', 'icon' => 'fa-print', 'key' => 'daily_expenses_index'],

        'employees_index.php' => ['title' => 'إدارة وسجل العاملين', 'module' => 'شؤون العاملين', 'icon' => 'fa-users', 'key' => 'employees_index'],
        'employees_add.php' => ['title' => 'إضافة عامل جديد', 'module' => 'شؤون العاملين', 'icon' => 'fa-user-plus', 'key' => 'employees_add'],
        'employees_edit.php' => ['title' => 'تعديل بيانات العامل', 'module' => 'شؤون العاملين', 'icon' => 'fa-user-edit', 'key' => 'employees_edit'],
        'regular_employees.php' => ['title' => 'العمال المنتظمون', 'module' => 'شؤون العاملين', 'icon' => 'fa-user-check', 'key' => 'employees_index'],
        'employee_advances.php' => ['title' => 'سُلف العاملين', 'module' => 'شؤون العاملين', 'icon' => 'fa-hand-holding-usd', 'key' => 'employee_advances'],
        'employee_advance_details.php' => ['title' => 'كشف سُلف العامل', 'module' => 'شؤون العاملين', 'icon' => 'fa-file-invoice-dollar', 'key' => 'employee_advances'],
        'employee_advance_edit.php' => ['title' => 'تعديل سُلفة عامل', 'module' => 'شؤون العاملين', 'icon' => 'fa-edit', 'key' => 'employee_advances'],
        'deleted_employees.php' => ['title' => 'العمال المحذوفين والأرشيف', 'module' => 'شؤون العاملين', 'icon' => 'fa-user-slash', 'key' => 'deleted_employees'],
        'employees_print.php' => ['title' => 'طباعة كشف العاملين', 'module' => 'شؤون العاملين', 'icon' => 'fa-print', 'key' => 'employees_index'],
        'female_advances.php' => ['title' => 'سُلف العاملات', 'module' => 'شؤون العاملين', 'icon' => 'fa-female', 'key' => 'employee_advances'],
        'male_advances.php' => ['title' => 'سُلف العمال (ذكور)', 'module' => 'شؤون العاملين', 'icon' => 'fa-male', 'key' => 'employee_advances'],
        'production_advances.php' => ['title' => 'سُلف عمال الإنتاج', 'module' => 'شؤون العاملين', 'icon' => 'fa-industry', 'key' => 'employee_advances'],
        'regular_advances.php' => ['title' => 'سُلف العمال العاديين', 'module' => 'شؤون العاملين', 'icon' => 'fa-users', 'key' => 'employee_advances'],

        'attendance_index.php' => ['title' => 'سجل الحضور والانصراف', 'module' => 'سجل الحضور', 'icon' => 'fa-user-clock', 'key' => 'attendance_index'],
        'attendance_add.php' => ['title' => 'تسجيل حضور موظف', 'module' => 'سجل الحضور', 'icon' => 'fa-user-plus', 'key' => 'attendance_index'],
        'attendance_edit.php' => ['title' => 'تعديل سجل الحضور', 'module' => 'سجل الحضور', 'icon' => 'fa-edit', 'key' => 'attendance_index'],
        'deduct_hours.php' => ['title' => 'خصم ساعات واستئذان', 'module' => 'سجل الحضور', 'icon' => 'fa-user-minus', 'key' => 'deduct_hours'],
        'deduction_requests_manager.php' => ['title' => 'طلبات الاستئذان', 'module' => 'سجل الحضور', 'icon' => 'fa-door-open', 'key' => 'deduct_hours'],
        'production_attendance_rules.php' => ['title' => 'قواعد حضور الإنتاج', 'module' => 'سجل الحضور', 'icon' => 'fa-calendar-check', 'key' => 'attendance_index'],
        'paid_leaves.php' => ['title' => 'الإجازات المدفوعة ورصيد الإجازات', 'module' => 'سجل الحضور', 'icon' => 'fa-umbrella-beach', 'key' => 'paid_leaves'],

        'salaries_index.php' => ['title' => 'المرتبات والأجور', 'module' => 'المرتبات والأجور', 'icon' => 'fa-wallet', 'key' => 'salaries_index'],
        'salaries_regular.php' => ['title' => 'كشف رواتب العمال العاديين والإنتاج', 'module' => 'المرتبات والأجور', 'icon' => 'fa-money-check-alt', 'key' => 'salaries_regular'],
        'salaries_regular_view.php' => ['title' => 'عرض كشف الرواتب العادية', 'module' => 'المرتبات والأجور', 'icon' => 'fa-file-invoice', 'key' => 'salaries_regular'],
        'salaries_fixed.php' => ['title' => 'إدارة الرواتب الثابتة', 'module' => 'المرتبات والأجور', 'icon' => 'fa-file-invoice-dollar', 'key' => 'salaries_fixed'],
        'salaries_fixed_view.php' => ['title' => 'عرض الرواتب الثابتة', 'module' => 'المرتبات والأجور', 'icon' => 'fa-file-invoice', 'key' => 'salaries_fixed'],
        'salaries_totals.php' => ['title' => 'ملخص إجماليات الرواتب', 'module' => 'المرتبات والأجور', 'icon' => 'fa-chart-bar', 'key' => 'salaries_index'],
        'salaries_edit.php' => ['title' => 'تعديل قيد الراتب', 'module' => 'المرتبات والأجور', 'icon' => 'fa-edit', 'key' => 'salaries_regular'],
        'salaries_regular_print.php' => ['title' => 'طباعة مسير الرواتب', 'module' => 'المرتبات والأجور', 'icon' => 'fa-print', 'key' => 'salaries_regular'],

        'factories_index.php' => ['title' => 'المصانع وورش التشغيل', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-industry', 'key' => 'factories_index'],
        'factory_add.php' => ['title' => 'إضافة مصنع جديد', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-plus-circle', 'key' => 'factories_index'],
        'factory_edit.php' => ['title' => 'تعديل بيانات المصنع', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-edit', 'key' => 'factories_index'],
        'factory_outputs.php' => ['title' => 'الصادر للمصانع', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-truck-loading', 'key' => 'factory_outputs'],
        'factory_outputs_summary.php' => ['title' => 'ملخص الصادر للمصانع', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-clipboard-list', 'key' => 'factory_outputs'],
        'factory_returns.php' => ['title' => 'الوارد من المصانع', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-dolly-flatbed', 'key' => 'factory_returns'],
        'factory_returns_summary.php' => ['title' => 'ملخص الوارد من المصانع', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-clipboard-check', 'key' => 'factory_returns'],
        'factory_advances.php' => ['title' => 'سُلف ومسحوبات المصانع', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-handshake', 'key' => 'factory_advances'],
        'factory_advance_details.php' => ['title' => 'كشف سُلف المصنع', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-file-invoice', 'key' => 'factory_advances'],
        'calculate_difference.php' => ['title' => 'حساب الفرق والمطابقة', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-calculator', 'key' => 'calculate_difference'],
        'calculate_difference_form.php' => ['title' => 'قائمة مطابقة الفروق', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-balance-scale', 'key' => 'calculate_difference'],
        'calculate_difference_view.php' => ['title' => 'عرض نتائج مطابقة الفروق', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-chart-pie', 'key' => 'calculate_difference'],
        'factory_prices.php' => ['title' => 'قائمة أسعار المصنعية', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-tags', 'key' => 'factories_index'],
        'factory_price_edit.php' => ['title' => 'تعديل سعر المصنعية', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-edit', 'key' => 'factories_index'],
        'factory_quantities_all_items.php' => ['title' => 'حركة كميات الأصناف بالمصانع', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-cubes', 'key' => 'factories_index'],
        'factory_rewards.php' => ['title' => 'حوافز ومكافآت المصانع', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-award', 'key' => 'factories_index'],
        'edit_output.php' => ['title' => 'تعديل أمر صادر', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-edit', 'key' => 'factory_outputs'],
        'edit_return.php' => ['title' => 'تعديل إذن وارد', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-edit', 'key' => 'factory_returns'],
        'edit_advance.php' => ['title' => 'تعديل سلفة مصنع', 'module' => 'التشغيل والمصنعية', 'icon' => 'fa-edit', 'key' => 'factory_advances'],

        'raw_materials_index.php' => ['title' => 'سجل وجرد المواد الخام', 'module' => 'المخزون والمبيعات', 'icon' => 'fa-boxes', 'key' => 'raw_materials_index'],
        'raw_materials_add.php' => ['title' => 'إضافة مادة خام جديدة', 'module' => 'المخزون والمبيعات', 'icon' => 'fa-plus-circle', 'key' => 'raw_materials_add'],
        'raw_materials_edit.php' => ['title' => 'تعديل مادة خام', 'module' => 'المخزون والمبيعات', 'icon' => 'fa-edit', 'key' => 'raw_materials_index'],
        'raw_materials_print.php' => ['title' => 'طباعة جرد المواد الخام', 'module' => 'المخزون والمبيعات', 'icon' => 'fa-print', 'key' => 'raw_materials_index'],

        'products_index.php' => ['title' => 'منتجات وموديلات المصنع', 'module' => 'المخزون والمبيعات', 'icon' => 'fa-tshirt', 'key' => 'products_index'],
        'products_add.php' => ['title' => 'إضافة موديل/منتج جديد', 'module' => 'المخزون والمبيعات', 'icon' => 'fa-plus-circle', 'key' => 'products_index'],
        'products_edit.php' => ['title' => 'تعديل بيانات المنتج', 'module' => 'المخزون والمبيعات', 'icon' => 'fa-edit', 'key' => 'products_index'],
        'sold_products_index.php' => ['title' => 'فواتير بيع المنتجات العامة', 'module' => 'المخزون والمبيعات', 'icon' => 'fa-file-invoice-dollar', 'key' => 'sold_products_index'],
        'sold_products_add.php' => ['title' => 'إنشاء فاتورة بيع جديدة', 'module' => 'المخزون والمبيعات', 'icon' => 'fa-cart-plus', 'key' => 'sold_products_add'],
        'sold_products_edit.php' => ['title' => 'تعديل فاتورة البيع', 'module' => 'المخزون والمبيعات', 'icon' => 'fa-edit', 'key' => 'sold_products_index'],
        'sold_products_print_single.php' => ['title' => 'طباعة فاتورة البيع', 'module' => 'المخزون والمبيعات', 'icon' => 'fa-print', 'key' => 'sold_products_index'],
        'sold_products_private_index.php' => ['title' => 'حسابات العملاء الخاصين (الآجل)', 'module' => 'المخزون والمبيعات', 'icon' => 'fa-user-tie', 'key' => 'sold_products_private_accounts'],
        'sold_products_private_accounts.php' => ['title' => 'كشف حساب العميل الخاص', 'module' => 'المخزون والمبيعات', 'icon' => 'fa-wallet', 'key' => 'sold_products_private_accounts'],
        'sold_products_private_add.php' => ['title' => 'إضافة فاتورة لعميل خاص', 'module' => 'المخزون والمبيعات', 'icon' => 'fa-cart-plus', 'key' => 'sold_products_private_accounts'],
        'sold_products_private_payment_add.php' => ['title' => 'تسجيل دفعة سداد عميل', 'module' => 'المخزون والمبيعات', 'icon' => 'fa-money-bill-wave', 'key' => 'sold_products_private_accounts'],
        'sold_products_private_old_balance.php' => ['title' => 'تسجيل رصيد سابق للعميل', 'module' => 'المخزون والمبيعات', 'icon' => 'fa-history', 'key' => 'sold_products_private_accounts'],
        'sold_products_private_prices.php' => ['title' => 'أسعار البيع الخاصة للعملاء', 'module' => 'المخزون والمبيعات', 'icon' => 'fa-tags', 'key' => 'sold_products_private_accounts'],

        'supplier_advances.php' => ['title' => 'سُلف ودفعات الموردين', 'module' => 'الموردين والديون', 'icon' => 'fa-handshake', 'key' => 'supplier_advances'],
        'supplier_add.php' => ['title' => 'إضافة مورد جديد', 'module' => 'الموردين والديون', 'icon' => 'fa-plus-circle', 'key' => 'supplier_advances'],
        'supplier_edit.php' => ['title' => 'تعديل بيانات المورد', 'module' => 'الموردين والديون', 'icon' => 'fa-edit', 'key' => 'supplier_advances'],
        'supplier_advance_details.php' => ['title' => 'كشف حساب دفعات المورد', 'module' => 'الموردين والديون', 'icon' => 'fa-file-invoice', 'key' => 'supplier_advances'],
        'debts_and_receivables.php' => ['title' => 'كشف الديون والمستحقات الشامل', 'module' => 'الموردين والديون', 'icon' => 'fa-balance-scale', 'key' => 'debts_and_receivables'],
        'debts_details.php' => ['title' => 'كشف حساب الديون التفصيلي', 'module' => 'الموردين والديون', 'icon' => 'fa-file-invoice-dollar', 'key' => 'debts_and_receivables'],

        'reports_index.php' => ['title' => 'تقارير قبض العمال (الرواتب العادية)', 'module' => 'التقارير والمؤشرات', 'icon' => 'fa-file-invoice-dollar', 'key' => 'reports_index'],
        'reports_fixed_index.php' => ['title' => 'تقارير قبض العمال (الرواتب الثابتة)', 'module' => 'التقارير والمؤشرات', 'icon' => 'fa-file-invoice-dollar', 'key' => 'reports_index'],
        'overall_summary.php' => ['title' => 'الملخص الشامل لإجماليات المصنع', 'module' => 'التقارير والمؤشرات', 'icon' => 'fa-chart-line', 'key' => 'overall_summary'],
        'overall_summary_view.php' => ['title' => 'عرض الملخص الشامل للإجماليات', 'module' => 'التقارير والمؤشرات', 'icon' => 'fa-chart-line', 'key' => 'overall_summary'],

        'settings_index.php' => ['title' => 'إعدادات النظام العامة', 'module' => 'النظام والإعدادات', 'icon' => 'fa-cog', 'key' => 'settings_index'],
        'settings_change_password.php' => ['title' => 'تغيير كلمة المرور', 'module' => 'النظام والإعدادات', 'icon' => 'fa-key', 'key' => 'settings_change_password']
    ];

    if ($current_page === 'debts_details.php' && isset($app_bar_mapping['debts_details.php'])) {
        $dd_type = $_GET['type'] ?? 'debts';
        if ($dd_type === 'receivables') {
            $app_bar_mapping['debts_details.php']['title'] = 'مستحقات المصنع (المبالغ المستحقة)';
            $app_bar_mapping['debts_details.php']['icon'] = 'fa-hand-holding-usd';
        } else {
            $app_bar_mapping['debts_details.php']['title'] = 'ديون المصنع (الالتزامات المستحقة)';
            $app_bar_mapping['debts_details.php']['icon'] = 'fa-file-invoice-dollar';
        }
    }

    $app_bar_info = $app_bar_mapping[$current_page] ?? null;
    if (!$app_bar_info) {
        $found_mod = 'نظام المصنع';
        $found_tit = str_replace(['_', '.php'], [' ', ''], $current_page);
        $found_ico = 'fa-file-alt';
        $found_k = basename($current_page, '.php');

        foreach ($module_groups as $gKey => $group) {
            foreach ($group['items'] as $mKey => $module) {
                if (basename($module['url']) === $current_page) {
                    $found_mod = $group['title'];
                    $found_tit = $module['name'];
                    $found_ico = $module['icon'];
                    break 2;
                }
            }
        }
        $app_bar_info = [
            'title' => $found_tit,
            'module' => $found_mod,
            'icon' => $found_ico,
            'key' => $found_k
        ];
    }
    ?>
    <div class="content" id="spa-content">
        <!-- Professional Universal App Bar (Independent of Sidebar) -->
        <header class="app-bar no-print" id="mainAppBar" data-page-key="<?php echo htmlspecialchars($app_bar_info['key']); ?>">
            <div class="app-bar-inner">
                <div class="app-bar-start">
                    <div class="app-bar-breadcrumb">
                        <span class="app-bar-module-badge">
                            <i class="fas <?php echo htmlspecialchars($app_bar_info['icon']); ?>"></i>
                            <span><?php echo htmlspecialchars($app_bar_info['module']); ?></span>
                        </span>
                        <span class="app-bar-separator"><i class="fas fa-chevron-left"></i></span>
                        <h2 class="app-bar-title"><?php echo htmlspecialchars($app_bar_info['title']); ?></h2>
                    </div>
                </div>
                <div class="app-bar-center">
                    <div class="app-bar-meta">
                        <span class="app-bar-meta-item">
                            <i class="fas fa-industry"></i>
                            <span><?php echo htmlspecialchars($factory_name); ?></span>
                        </span>
                        <span class="app-bar-meta-item">
                            <i class="far fa-calendar-alt"></i>
                            <span id="appBarTodayDate"></span>
                        </span>
                    </div>
                </div>
                <div class="app-bar-end">
                    <button type="button" class="app-bar-help-btn" id="appBarHelpBtn" title="دليل وشرح هذه الصفحة (F1 أو ؟)" aria-label="شرح الصفحة">
                        <span class="help-btn-pulse"></span>
                        <i class="fas fa-question-circle"></i>
                        <span class="help-btn-text">شرح الصفحة</span>
                        <kbd class="help-shortcut-badge">F1</kbd>
                    </button>
                    <button type="button" class="app-bar-icon-btn" id="appBarDarkToggle" title="تبديل الوضع الداكن" aria-label="تبديل الوضع الداكن">
                        <svg class="theme-svg-icon theme-icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="width: 18px; height: 18px;"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" fill="currentColor" fill-opacity="0.18"></path><path d="M19 2l.6 1.9 1.9.6-1.9.6-.6 1.9-.6-1.9-1.9-.6 1.9-.6z" fill="currentColor"></path></svg>
                    </button>
                    <div class="app-bar-user-pill">
                        <i class="fas fa-user-circle"></i>
                        <span><?php echo htmlspecialchars($_SESSION['user_id'] ?? 'المدير'); ?></span>
                    </div>
                </div>
            </div>
        </header>
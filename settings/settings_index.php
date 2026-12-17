<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';

try {
    $errors = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $factory_name = trim($_POST['factory_name'] ?? '');
        $theme_color = trim($_POST['theme_color'] ?? '#1e3a8a');
        $danger_color = trim($_POST['danger_color'] ?? '#dc2626');
        $edit_color = trim($_POST['edit_color'] ?? '#d97706');
        $save_color = trim($_POST['save_color'] ?? '#059669');
        $add_color = trim($_POST['add_color'] ?? '#2563eb');
        $background_color = trim($_POST['background_color'] ?? '#f4f6f9');

        $hex_re = '/^#[0-9a-fA-F]{6}$/';
        foreach ([
            'theme_color' => $theme_color,
            'danger_color' => $danger_color,
            'edit_color' => $edit_color,
            'save_color' => $save_color,
            'add_color' => $add_color,
            'background_color' => $background_color
        ] as $label => $val) {
            if (!preg_match($hex_re, $val)) {
                $errors[] = "قيمة اللون ($label) غير صحيحة.";
            }
        }
        $modules_enabled = !empty($_POST['modules_enabled']) ? implode(',', array_map('trim', $_POST['modules_enabled'])) : '';

        // استرجاع الشعار الحالي من قاعدة البيانات
        $current_settings = $db->query("SELECT logo FROM settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
        $logo = $current_settings['logo'] ?? ''; // الاحتفاظ بالشعار الحالي كافتراضي

        if (!$factory_name) {
            $errors[] = 'اسم المصنع مطلوب.';
        }

        // التعامل مع رفع الصورة فقط إذا تم رفع ملف جديد
        if (!empty($_FILES['logo']['name']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
            $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            if (!in_array($_FILES['logo']['type'], $allowed_types) || $_FILES['logo']['size'] > 2 * 1024 * 1024) {
                $errors[] = 'يجب أن يكون الشعار صورة (JPEG/PNG/GIF/WEBP) بحجم أقل من 2 ميجابايت.';
            } else {
                if (!is_dir(__DIR__ . '/../uploads')) {
                    mkdir(__DIR__ . '/../uploads');
                }
                $logo = 'uploads/logo_' . time() . '_' . basename($_FILES['logo']['name']);
                move_uploaded_file($_FILES['logo']['tmp_name'], __DIR__ . '/../' . $logo);
            }
        }

        if (empty($errors)) {
            $stmt = $db->prepare("UPDATE settings SET factory_name = ?, logo = ?, theme_color = ?, danger_color = ?, edit_color = ?, save_color = ?, add_color = ?, background_color = ?, modules_enabled = ? WHERE id = 1");
            $stmt->execute([$factory_name, $logo, $theme_color, $danger_color, $edit_color, $save_color, $add_color, $background_color, $modules_enabled]);
            header('Location: settings_index.php?saved=1');
            exit;
        }
    }

    $settings = $db->query("SELECT * FROM settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
    $enabled_modules = explode(',', $settings['modules_enabled'] ?? '');

    $modules = [
        'raw_materials' => ['name' => 'المواد الخام', 'icon' => 'fa-box', 'desc' => 'إدارة مخزون الأقمشة والخيوط ومستلزمات الإنتاج'],
        'employees' => ['name' => 'سجل العاملين', 'icon' => 'fa-users', 'desc' => 'بيانات الموظفين والعمال والمهن'],
        'attendance' => ['name' => 'الحضور والانصراف', 'icon' => 'fa-user-clock', 'desc' => 'تسجيل مواعيد الحضور وساعات العمل والغياب'],
        'deduction_requests_manager' => ['name' => 'طلبات الاستئذان', 'icon' => 'fa-door-open', 'desc' => 'إدارة أذونات الانصراف المبكر والتأخير'],
        'production_attendance_rules' => ['name' => 'قواعد الحضور الإجبارية', 'icon' => 'fa-calendar-check', 'desc' => 'ضوابط وسياسات حضور خطوط الإنتاج'],
        'products' => ['name' => 'منتجات المصنع', 'icon' => 'fa-tshirt', 'desc' => 'كتالوج الموديلات والملابس الجاهزة'],
        'sold_products' => ['name' => 'فواتير بيع المنتجات', 'icon' => 'fa-file-invoice-dollar', 'desc' => 'فواتير البيع وحسابات العملاء'],
        'salaries' => ['name' => 'المرتبات والأجور', 'icon' => 'fa-wallet', 'desc' => 'حساب وتوزيع رواتب الإنتاج والعمالة الثابتة'],
        'reports' => ['name' => 'تقارير العمال', 'icon' => 'fa-file-alt', 'desc' => 'تقارير مفصلة للمستحقات وكشوف القبض'],
        'daily_expenses' => ['name' => 'المصاريف اليومية', 'icon' => 'fa-money-bill-wave', 'desc' => 'تسجيل النثريات والإيرادات والمصروفات اليومية'],
        'factories' => ['name' => 'المصنعية الخارجية', 'icon' => 'fa-industry', 'desc' => 'تشغيل ومتابعة مراحل التصنيع لدى الغير'],
        'employee_advances' => ['name' => 'سُلف العاملين', 'icon' => 'fa-hand-holding-usd', 'desc' => 'سجل السلف النقدية واستقطاعها من الرواتب'],
        'supplier_advances' => ['name' => 'سُلف الموردين', 'icon' => 'fa-handshake', 'desc' => 'دفعات الموردين النقدية والمقدمات'],
        'debts_and_receivables' => ['name' => 'الديون والمستحقات', 'icon' => 'fa-balance-scale', 'desc' => 'المبالغ التي علينا والمبالغ التي لنا'],
        'regular_employees' => ['name' => 'العمال المنتظمون', 'icon' => 'fa-user-tie', 'desc' => 'كشوفات وجداول متابعة العمالة المنتظمة'],
        'overall_summary' => ['name' => 'الملخص الشامل', 'icon' => 'fa-chart-pie', 'desc' => 'لوحة القيادة ومؤشرات الأداء الكلية للمصنع'],
    ];

    $theme_presets = [
        'default' => [
            'name' => 'كحلي كلاسيكي',
            'desc' => 'أزرق كحلي رسمي للمؤسسات والمصانع الكبرى',
            'chips' => ['#1e3a8a', '#3b82f6', '#059669', '#f4f6f9']
        ],
        'ocean' => [
            'name' => 'المحيط السماوي',
            'desc' => 'تدرجات فيروزية وسماوية مريحة للعين',
            'chips' => ['#0891b2', '#06b6d4', '#0d9488', '#f0fdfa']
        ],
        'emerald' => [
            'name' => 'الزمرد الأخضر',
            'desc' => 'أخضر إداري مالي يعزز تدقيق الحسابات',
            'chips' => ['#059669', '#10b981', '#047857', '#f0fdf4']
        ],
        'royal' => [
            'name' => 'الملكي البنفسجي',
            'desc' => 'مظهر فاخر وأنيق لخطوط الإنتاج الراقية',
            'chips' => ['#7c3aed', '#8b5cf6', '#6366f1', '#faf5ff']
        ],
        'slate' => [
            'name' => 'الرمادي الإداري',
            'desc' => 'نمط حيادي هادئ يركز على كثافة البيانات',
            'chips' => ['#475569', '#94a3b8', '#3b82f6', '#f8fafc']
        ],
        'amber' => [
            'name' => 'العنبر الدافئ',
            'desc' => 'برونزي وذهبي مناسب لورش ومصانع النسيج',
            'chips' => ['#b45309', '#f59e0b', '#d97706', '#fffbeb']
        ],
        'rose' => [
            'name' => 'الوردي المخملي',
            'desc' => 'درجات عنابية ووردية تناسب مصانع الأزياء',
            'chips' => ['#be123c', '#f43f5e', '#e11d48', '#fff1f2']
        ],
        'indigo' => [
            'name' => 'النيلي العصري',
            'desc' => 'مظهر تكنولوجي حديث فائق الدقة والوضوح',
            'chips' => ['#4338ca', '#6366f1', '#4f46e5', '#eef2ff']
        ],
        'colorblind' => [
            'name' => 'عمى الألوان (عالي التباين)',
            'desc' => 'مخصص لإمكانية الوصول والتباين الفائق وفق WCAG',
            'chips' => ['#005ab5', '#ffcc00', '#26a69a', '#dc2626']
        ],
        'custom' => [
            'name' => 'الوضع التعديلي (تخصيص كامل)',
            'desc' => 'تحكم كامل بجميع ألوان النظام والخلفيات والأزرار والنصوص بدقة متناهية',
            'chips' => ['#4f46e5', '#ec4899', '#10b981', '#f59e0b']
        ],
    ];
} catch (Exception $e) {
    file_put_contents(__DIR__ . '/../debug.log', "خطأ في settings_index.php: " . $e->getMessage() . "\n", FILE_APPEND);
    $errors[] = 'حدث خطأ أثناء معالجة البيانات.';
}
?>

<main class="settings-container">
    <!-- Header -->
    <div class="page-header">
        <div>
            <h1 class="page-title"><i class="fas fa-sliders-h"></i> إعدادات وتخصيص النظام</h1>
            <p class="page-subtitle">تحكم في هوية المصنع، ستايل ومظهر الواجهة الموحد، والوحدات التشغيلية المفعلة.</p>
        </div>
        <div class="top-actions">
            <a href="settings_change_password.php" class="btn btn-secondary">
                <i class="fas fa-key"></i> <span>تغيير كلمة المرور</span>
            </a>
            <button type="submit" form="settingsForm" class="btn btn-primary">
                <i class="fas fa-save"></i> <span>حفظ التعديلات</span>
            </button>
        </div>
    </div>

    <!-- Alerts -->
    <?php if (isset($_GET['saved']) && $_GET['saved'] === '1'): ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i>
            <div>
                <strong>تم بنجاح!</strong> تم حفظ جميع الإعدادات وتحديث مظهر النظام فوراً.
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <i class="fas fa-exclamation-triangle"></i>
            <div>
                <strong>تنبيه:</strong>
                <?php foreach ($errors as $error): ?>
                    <p style="margin: 2px 0;"><?php echo htmlspecialchars($error); ?></p>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" id="settingsForm">
        <!-- Hidden Inputs for Color Presets (Keeps Backend & DB 100% Unchanged) -->
        <input type="hidden" name="theme_color" id="theme_color" value="<?php echo htmlspecialchars($settings['theme_color'] ?? '#1e3a8a'); ?>">
        <input type="hidden" name="danger_color" id="danger_color" value="<?php echo htmlspecialchars($settings['danger_color'] ?? '#dc2626'); ?>">
        <input type="hidden" name="edit_color" id="edit_color" value="<?php echo htmlspecialchars($settings['edit_color'] ?? '#d97706'); ?>">
        <input type="hidden" name="save_color" id="save_color" value="<?php echo htmlspecialchars($settings['save_color'] ?? '#059669'); ?>">
        <input type="hidden" name="add_color" id="add_color" value="<?php echo htmlspecialchars($settings['add_color'] ?? '#2563eb'); ?>">
        <input type="hidden" name="background_color" id="background_color" value="<?php echo htmlspecialchars($settings['background_color'] ?? '#f4f6f9'); ?>">

        <div class="settings-grid">
            <!-- 1. Theme Presets Section -->
            <div class="settings-card">
                <div class="settings-card-header">
                    <div>
                        <h2 class="settings-card-title"><i class="fas fa-palette"></i> ستايل ومظهر النظام الموحد</h2>
                        <p class="settings-card-desc">اختر ستايل متكامل للنظام بنقرة واحدة — يطبق الألوان والحدود والتناسق على جميع الأزرار والجداول والبطاقات تلقائياً.</p>
                    </div>
                    <span class="badge badge-primary"><i class="fas fa-magic"></i> 9 ستايلات جاهزة</span>
                </div>

                <div class="theme-presets-grid" role="radiogroup" aria-label="أنماط النظام">
                    <?php foreach ($theme_presets as $theme_id => $preset): ?>
                        <div class="theme-preset-card" data-theme-id="<?php echo $theme_id; ?>" tabindex="0" role="radio" aria-checked="false">
                            <span class="active-indicator"><i class="fas fa-check"></i></span>
                            <div class="theme-preset-header">
                                <h3 class="theme-preset-name"><?php echo htmlspecialchars($preset['name']); ?></h3>
                                <div class="theme-preset-chips">
                                    <?php foreach ($preset['chips'] as $c): ?>
                                        <span class="theme-color-chip" style="background-color: <?php echo $c; ?>;" title="<?php echo $c; ?>"></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <p class="theme-preset-desc"><?php echo htmlspecialchars($preset['desc']); ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Custom Theme Customization Studio (الوضع التعديلي) -->
                <div id="customThemeStudio" class="custom-theme-studio" style="margin-top: 24px; padding-top: 20px; border-top: 2px dashed var(--border-color); display: none;">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
                        <div>
                            <h3 style="margin: 0; font-size: 1.2rem; font-weight: 800; color: var(--primary); display: flex; align-items: center; gap: 8px;">
                                <i class="fas fa-sliders-h"></i> استوديو الوضع التعديلي (تخصيص كامل لألوان النظام)
                            </h3>
                            <p style="margin: 4px 0 0 0; font-size: 0.88rem; color: var(--text-secondary);">
                                عدّل أي لون في النظام بحرية تامة — يتم تطبيق التغييرات فورياً على كامل الشاشات والأزرار والجداول في الوقت الفعلي.
                            </p>
                        </div>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                            <button type="button" class="btn btn-primary btn-sm launch-world-spectrum-btn" style="font-weight: 800; gap: 6px; box-shadow: 0 2px 8px rgba(79, 70, 229, 0.35);">
                                <i class="fas fa-palette"></i> فتح منتقي ألوان العالم التفاعلي
                            </button>
                            <button type="button" id="btnResetCustomTheme" class="btn btn-secondary btn-sm" title="استعادة الألوان الافتراضية">
                                <i class="fas fa-undo"></i> استعادة الافتراضي
                            </button>
                            <button type="button" class="btn btn-secondary btn-sm custom-quick-preset" data-preset="dark" title="تطبيق درجات النمط الداكن المخصص">
                                <i class="fas fa-moon"></i> قالب داكن
                            </button>
                            <button type="button" class="btn btn-secondary btn-sm custom-quick-preset" data-preset="emerald" title="تطبيق درجات النمط الزمردي">
                                <i class="fas fa-leaf"></i> قالب زمردي
                            </button>
                            <button type="button" class="btn btn-secondary btn-sm custom-quick-preset" data-preset="royal" title="تطبيق درجات النمط الملكي">
                                <i class="fas fa-crown"></i> قالب ملكي
                            </button>
                        </div>
                    </div>

                    <!-- Studio Sections Grid -->
                    <div class="custom-studio-grid">
                        <!-- Group 1: Surfaces & Backgrounds -->
                        <div class="custom-studio-group">
                            <h4 class="custom-group-title"><i class="fas fa-layer-group"></i> 1. الأسطح والخلفيات</h4>
                            
                            <div class="custom-color-control">
                                <label for="ctrl_sidebar_bg"><i class="fas fa-columns"></i> لون الشريط الجانبي</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_sidebar_bg" data-token="sidebar_bg">
                                    <input type="text" id="ctrl_sidebar_bg" data-token="sidebar_bg" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_bg_app"><i class="fas fa-desktop"></i> خلفية التطبيق العامة</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_bg_app" data-token="bg_app">
                                    <input type="text" id="ctrl_bg_app" data-token="bg_app" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_bg_surface"><i class="fas fa-square"></i> خلفية البطاقات والأسطح</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_bg_surface" data-token="bg_surface">
                                    <input type="text" id="ctrl_bg_surface" data-token="bg_surface" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_bg_subtle"><i class="fas fa-border-all"></i> الخلفية الثانوية / الحاويات</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_bg_subtle" data-token="bg_subtle">
                                    <input type="text" id="ctrl_bg_subtle" data-token="bg_subtle" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>
                        </div>

                        <!-- Group 2: Action Buttons -->
                        <div class="custom-studio-group">
                            <h4 class="custom-group-title"><i class="fas fa-hand-pointer"></i> 2. أزرار وإجراءات النظام</h4>
                            
                            <div class="custom-color-control">
                                <label for="ctrl_primary"><i class="fas fa-star"></i> الزر الأساسي (Primary)</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_primary" data-token="primary">
                                    <input type="text" id="ctrl_primary" data-token="primary" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_add_color"><i class="fas fa-plus"></i> زر الإضافة (Add)</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_add_color" data-token="add_color">
                                    <input type="text" id="ctrl_add_color" data-token="add_color" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_save_color"><i class="fas fa-save"></i> زر الحفظ (Save)</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_save_color" data-token="save_color">
                                    <input type="text" id="ctrl_save_color" data-token="save_color" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_edit_color"><i class="fas fa-edit"></i> زر التعديل (Edit)</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_edit_color" data-token="edit_color">
                                    <input type="text" id="ctrl_edit_color" data-token="edit_color" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_danger_color"><i class="fas fa-trash-alt"></i> زر الحذف والإلغاء (Delete)</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_danger_color" data-token="danger_color">
                                    <input type="text" id="ctrl_danger_color" data-token="danger_color" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_print_color"><i class="fas fa-print"></i> زر الطباعة (Print)</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_print_color" data-token="print_color">
                                    <input type="text" id="ctrl_print_color" data-token="print_color" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_secondary_bg"><i class="fas fa-circle"></i> الأزرار الثانوية (Secondary)</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_secondary_bg" data-token="secondary_bg">
                                    <input type="text" id="ctrl_secondary_bg" data-token="secondary_bg" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>
                        </div>

                        <!-- Group 3: Fields, Typography & Borders -->
                        <div class="custom-studio-group">
                            <h4 class="custom-group-title"><i class="fas fa-pen-nib"></i> 3. الحقول والنصوص والحدود</h4>
                            
                            <div class="custom-color-control">
                                <label for="ctrl_input_bg"><i class="fas fa-keyboard"></i> خلفية حقول الإدخال</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_input_bg" data-token="input_bg">
                                    <input type="text" id="ctrl_input_bg" data-token="input_bg" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_border_color"><i class="fas fa-border-style"></i> لون الحدود والفواصل</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_border_color" data-token="border_color">
                                    <input type="text" id="ctrl_border_color" data-token="border_color" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_text_primary"><i class="fas fa-font"></i> النص الرئيسي</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_text_primary" data-token="text_primary">
                                    <input type="text" id="ctrl_text_primary" data-token="text_primary" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_text_secondary"><i class="fas fa-align-left"></i> النص الثانوي والمساعد</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_text_secondary" data-token="text_secondary">
                                    <input type="text" id="ctrl_text_secondary" data-token="text_secondary" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_heading_color"><i class="fas fa-heading"></i> لون العناوين (Headings)</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_heading_color" data-token="heading_color">
                                    <input type="text" id="ctrl_heading_color" data-token="heading_color" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>
                        </div>

                        <!-- Group 4: Links, Icons & Focus -->
                        <div class="custom-studio-group">
                            <h4 class="custom-group-title"><i class="fas fa-icons"></i> 4. الروابط والأيقونات والتركيز</h4>
                            
                            <div class="custom-color-control">
                                <label for="ctrl_link_color"><i class="fas fa-link"></i> لون الروابط</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_link_color" data-token="link_color">
                                    <input type="text" id="ctrl_link_color" data-token="link_color" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_icon_color"><i class="fas fa-shapes"></i> لون الأيقونات</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_icon_color" data-token="icon_color">
                                    <input type="text" id="ctrl_icon_color" data-token="icon_color" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_accent_color"><i class="fas fa-magic"></i> لون التمييز والتأثير (Accent)</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_accent_color" data-token="accent_color">
                                    <input type="text" id="ctrl_accent_color" data-token="accent_color" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_focus_color"><i class="fas fa-bullseye"></i> حلقة التركيز (Focus)</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_focus_color" data-token="focus_color">
                                    <input type="text" id="ctrl_focus_color" data-token="focus_color" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>
                        </div>

                        <!-- Group 5: Status Colors -->
                        <div class="custom-studio-group">
                            <h4 class="custom-group-title"><i class="fas fa-bell"></i> 5. ألوان الحالات والمؤشرات</h4>
                            
                            <div class="custom-color-control">
                                <label for="ctrl_status_success"><i class="fas fa-check-circle" style="color: #10b981;"></i> حالة النجاح</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_status_success" data-token="status_success">
                                    <input type="text" id="ctrl_status_success" data-token="status_success" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_status_warning"><i class="fas fa-exclamation-triangle" style="color: #f59e0b;"></i> حالة التحذير</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_status_warning" data-token="status_warning">
                                    <input type="text" id="ctrl_status_warning" data-token="status_warning" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_status_danger"><i class="fas fa-times-circle" style="color: #ef4444;"></i> حالة الخطر</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_status_danger" data-token="status_danger">
                                    <input type="text" id="ctrl_status_danger" data-token="status_danger" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>

                            <div class="custom-color-control">
                                <label for="ctrl_status_info"><i class="fas fa-info-circle" style="color: #0284c7;"></i> حالة المعلومات</label>
                                <div class="color-picker-input-group">
                                    <input type="color" id="picker_status_info" data-token="status_info">
                                    <input type="text" id="ctrl_status_info" data-token="status_info" class="form-control text-ltr" maxlength="7">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Live Interactive Preview Board -->
                    <div class="custom-preview-board" style="margin-top: 24px; padding: 20px; border-radius: var(--radius-md); background: var(--bg-surface); border: 1px solid var(--border-color); box-shadow: var(--shadow-sm);">
                        <h4 style="margin: 0 0 14px 0; font-size: 1.05rem; font-weight: 700; color: var(--text-primary); display: flex; align-items: center; gap: 8px;">
                            <i class="fas fa-eye" style="color: var(--primary);"></i> لوحة المعاينة الحية الفورية للوضع التعديلي
                        </h4>
                        
                        <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-bottom: 16px;">
                            <button type="button" class="btn btn-primary"><i class="fas fa-star"></i> زر أساسي</button>
                            <button type="button" class="btn btn-add"><i class="fas fa-plus"></i> إضافة صنف</button>
                            <button type="button" class="btn btn-save"><i class="fas fa-save"></i> حفظ البيانات</button>
                            <button type="button" class="btn btn-edit"><i class="fas fa-edit"></i> تعديل</button>
                            <button type="button" class="btn btn-print"><i class="fas fa-print"></i> طباعة كشف</button>
                            <button type="button" class="btn btn-danger"><i class="fas fa-trash"></i> حذف</button>
                            <button type="button" class="btn btn-secondary"><i class="fas fa-times"></i> ثانوي</button>
                        </div>

                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px;">
                            <div>
                                <label style="font-size: 0.85rem; margin-bottom: 4px; display: block;">حقل نص تجريبي</label>
                                <input type="text" value="نص داخل حقل الإدخال" class="form-control" readonly>
                            </div>
                            <div>
                                <label style="font-size: 0.85rem; margin-bottom: 4px; display: block;">رابط تجريبي</label>
                                <div style="padding: 10px 0;"><a href="#">اضغط هنا لمعاينة لون الرابط والـ Hover</a></div>
                            </div>
                            <div>
                                <label style="font-size: 0.85rem; margin-bottom: 4px; display: block;">شارات الحالة</label>
                                <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                    <span class="badge badge-success">ناجح</span>
                                    <span class="badge badge-warning">معلق</span>
                                    <span class="badge badge-danger">متأخر</span>
                                    <span class="badge badge-info">بيان</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <p class="settings-hint" style="margin-top: 16px;">
                    <i class="fas fa-info-circle"></i> يمكنك دائماً التبديل بين <strong>الوضع الفاتح والوضع الداكن</strong> لأي ستايل من خلال زر القمر/الشمس في الشريط الجانبي.
                </p>
            </div>

            <!-- 2. Factory Details & Logo Grid (2 columns on desktop) -->
            <div class="settings-grid-2col">
                <!-- Factory Name Card -->
                <div class="settings-card">
                    <div class="settings-card-header">
                        <div>
                            <h2 class="settings-card-title"><i class="fas fa-industry"></i> بيانات وهوية المصنع</h2>
                            <p class="settings-card-desc">يظهر اسم المصنع في الترويسة العليا، الفواتير، وتقارير الطباعة الرسمية.</p>
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="factory_name"><i class="fas fa-building"></i> اسم المصنع الرسمي</label>
                        <textarea name="factory_name" id="factory_name" rows="3" required placeholder="أدخل اسم المصنع أو الشركة..."><?php echo htmlspecialchars($settings['factory_name'] ?? ''); ?></textarea>
                        <span class="settings-hint"><i class="fas fa-pen"></i> يمكنك كتابة الاسم على عدة أسطر إذا كان يشمل شعاراً لفظياً.</span>
                    </div>
                </div>

                <!-- Logo Upload Card -->
                <div class="settings-card">
                    <div class="settings-card-header">
                        <div>
                            <h2 class="settings-card-title"><i class="fas fa-image"></i> شعار المصنع (Logo)</h2>
                            <p class="settings-card-desc">يستخدم كعلامة مائية في تقارير الطباعة وفي الشريط الجانبي.</p>
                        </div>
                    </div>

                    <div id="logoPreviewContainer" style="<?php echo (!empty($settings['logo']) && file_exists(__DIR__ . '/../' . $settings['logo'])) ? '' : 'display:none;'; ?>">
                        <img id="logoPreviewImg" src="<?php echo !empty($settings['logo']) ? ($ASSET_BASE . htmlspecialchars($settings['logo'])) : ''; ?>" alt="شعار المصنع" class="logo-current-preview">
                    </div>

                    <label for="logoInput" class="logo-upload-box">
                        <i class="fas fa-cloud-upload-alt" style="font-size: 2rem; color: var(--primary); margin-bottom: 8px; display: block;"></i>
                        <strong style="color: var(--text-primary); display: block; margin-bottom: 4px;">اضغط هنا لاختيار شعار جديد</strong>
                        <span style="font-size: 0.85rem; color: var(--text-muted); display: block;">الصيغ المدعومة: PNG, JPG, WEBP (الحد الأقصى: 2 ميجابايت)</span>
                        <input type="file" name="logo" id="logoInput" accept="image/*" style="display: none;">
                    </label>
                </div>
            </div>

            <!-- 3. Modules Management Card -->
            <div class="settings-card">
                <div class="settings-card-header">
                    <div>
                        <h2 class="settings-card-title"><i class="fas fa-th-large"></i> إدارة الوحدات والأقسام المفعلة</h2>
                        <p class="settings-card-desc">قم بإظهار أو إخفاء أي قسم من أقسام النظام من القائمة الجانبية وصلاحيات العرض.</p>
                    </div>
                    <div class="top-actions">
                        <button type="button" id="btnSelectAllModules" class="btn btn-secondary btn-sm">
                            <i class="fas fa-check-double"></i> <span>تفعيل الكل</span>
                        </button>
                        <button type="button" id="btnDeselectAllModules" class="btn btn-secondary btn-sm">
                            <i class="fas fa-times"></i> <span>تعطيل الكل</span>
                        </button>
                    </div>
                </div>

                <div class="modules-interactive-grid">
                    <?php foreach ($modules as $key => $mod): ?>
                        <?php $isChecked = in_array($key, $enabled_modules); ?>
                        <div class="module-card-item <?php echo $isChecked ? 'checked' : ''; ?>">
                            <div class="module-info">
                                <div class="module-icon-box">
                                    <i class="fas <?php echo $mod['icon']; ?>"></i>
                                </div>
                                <div class="module-text-wrap">
                                    <div class="module-name"><?php echo htmlspecialchars($mod['name']); ?></div>
                                    <div class="module-desc"><?php echo htmlspecialchars($mod['desc']); ?></div>
                                </div>
                            </div>
                            <label class="switch" style="margin-inline-start: auto; flex-shrink: 0;" onclick="event.stopPropagation();">
                                <input type="checkbox" name="modules_enabled[]" value="<?php echo $key; ?>" <?php if ($isChecked) echo 'checked'; ?>>
                                <span class="slider"></span>
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Sticky Bottom Actions -->
        <div class="settings-sticky-footer">
            <div style="display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-shield-alt" style="color: var(--primary);"></i>
                <span style="font-size: 0.9rem; color: var(--text-secondary); font-weight: var(--font-weight-medium);">
                    التعديلات تطبق فورياً على حسابك وجميع مستخدمي النظام.
                </span>
            </div>
            <div style="display: flex; gap: 12px; align-items: center;">
                <a href="settings_change_password.php" class="btn btn-secondary">
                    <i class="fas fa-key"></i> <span>تغيير كلمة المرور</span>
                </a>
                <button type="submit" class="btn btn-primary btn-large">
                    <i class="fas fa-save"></i> <span>حفظ جميع الإعدادات</span>
                </button>
            </div>
        </div>
    </form>
</main>

<script src="<?php echo $ASSET_BASE; ?>assets/js/pages/settings_index.js?v=<?php echo time(); ?>"></script>

<?php require_once __DIR__ . '/../footer.php'; ?>
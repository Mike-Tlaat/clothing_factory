/**
 * Sara Tex ERP - Enterprise Theme Manager
 * Supports 10 Themes across Light & Dark modes + CVD Accessibility
 * Includes الوضع التعديلي (Custom User-Controlled Theme System with World Color Spectrum Picker)
 */

(function () {
  'use strict';

  const CUSTOM_THEME_DEFAULTS = {
    sidebar_bg: '#1e3a8a',
    bg_app: '#f4f6f9',
    bg_subtle: '#eef2f6',
    bg_surface: '#ffffff',
    primary: '#1e3a8a',
    add_color: '#2563eb',
    edit_color: '#d97706',
    danger_color: '#dc2626',
    print_color: '#475569',
    save_color: '#059669',
    secondary_bg: '#e2e8f0',
    input_bg: '#ffffff',
    border_color: '#cbd5e1',
    text_primary: '#0f172a',
    text_secondary: '#475569',
    heading_color: '#0f172a',
    icon_color: '#1e3a8a',
    link_color: '#1e3a8a',
    accent_color: '#3b82f6',
    hover_bg: 'rgba(30, 58, 138, 0.08)',
    focus_color: '#3b82f6',
    status_success: '#059669',
    status_warning: '#d97706',
    status_danger: '#dc2626',
    status_info: '#0284c7'
  };

  const THEMES = [
    { id: 'default', name: 'الافتراضي (كحلي)', primary: '#1e3a8a', accent: '#3b82f6' },
    { id: 'custom', name: 'الوضع التعديلي (تخصيص كامل)', primary: '#4f46e5', accent: '#ec4899', isCustom: true },
    { id: 'ocean', name: 'المحيط (سماوي)', primary: '#0891b2', accent: '#06b6d4' },
    { id: 'emerald', name: 'الزمرد (أخضر)', primary: '#059669', accent: '#10b981' },
    { id: 'royal', name: 'الملكي (بنفسجي)', primary: '#7c3aed', accent: '#8b5cf6' },
    { id: 'slate', name: 'الرمادي الإداري', primary: '#475569', accent: '#94a3b8' },
    { id: 'amber', name: 'العنبر الدافئ', primary: '#b45309', accent: '#f59e0b' },
    { id: 'rose', name: 'الوردي الهادئ', primary: '#be123c', accent: '#f43f5e' },
    { id: 'indigo', name: 'النيلي الحديث', primary: '#4338ca', accent: '#6366f1' },
    { id: 'colorblind', name: 'عمى الألوان (عالي التباين)', primary: '#005ab5', accent: '#ffcc00' }
  ];

  /* Customizable Element Specifications for the World Spectrum Picker */
  const SPECTRUM_ELEMENTS = [
    { id: 'sidebar_bg', name: 'السايد بار (القائمة الجانبية)', icon: 'fa-columns', desc: 'لون خلفية شريط التنقل والقائمة الجانبية الرئيسية' },
    { id: 'bg_app', name: 'خلفية البرنامج (الباك جراوند)', icon: 'fa-desktop', desc: 'خلفية الشاشة الأساسية لكامل البرنامج' },
    { id: 'bg_surface', name: 'كروت المحتوى والبطاقات', icon: 'fa-square', desc: 'خلفية الجداول والبطاقات والقوائم' },
    { id: 'add_color', name: 'زر الإضافة (+)', icon: 'fa-plus', desc: 'أزرار إضافة السجلات والعمليات الجديدة' },
    { id: 'edit_color', name: 'زر التعديل', icon: 'fa-edit', desc: 'أزرار تعديل البيانات' },
    { id: 'danger_color', name: 'زر الحذف والإلغاء', icon: 'fa-trash-alt', desc: 'أزرار حذف السجلات والتحذيرات الحادة' },
    { id: 'save_color', name: 'زر الحفظ والتأكيد', icon: 'fa-save', desc: 'أزرار حفظ النماذج والاعتماد' },
    { id: 'primary', name: 'الزر الرئيسي والعلامة', icon: 'fa-star', desc: 'الزر الأساسي وألوان التمييز العامة' },
    { id: 'print_color', name: 'زر الطباعة', icon: 'fa-print', desc: 'أزرار طباعة التقارير والفواتير' },
    { id: 'secondary_bg', name: 'الأزرار الثانوية', icon: 'fa-circle', desc: 'أزرار الإلغاء والخيارات الفرعية' },
    { id: 'input_bg', name: 'خلفية حقول الإدخال', icon: 'fa-keyboard', desc: 'خلفية خانات الكتابة والمدخلات' },
    { id: 'border_color', name: 'حدود وإطارات العناصر', icon: 'fa-border-style', desc: 'خطوط إطارات الكروت والجداول' },
    { id: 'text_primary', name: 'لون النصوص الأساسي', icon: 'fa-font', desc: 'نصوص المحتوى والبيانات' },
    { id: 'heading_color', name: 'لون العناوين', icon: 'fa-heading', desc: 'عناوين الصفحات والأقسام' },
    { id: 'icon_color', name: 'لون الأيقونات', icon: 'fa-icons', desc: 'أيقونات الأقسام والأزرار' },
    { id: 'link_color', name: 'لون الروابط', icon: 'fa-link', desc: 'الروابط التشعبية' },
    { id: 'accent_color', name: 'اللون التفاعلي (Accent)', icon: 'fa-bolt', desc: 'تأثيرات التحويم والتركيز' },
    { id: 'status_success', name: 'لون حالة النجاح', icon: 'fa-check-circle', desc: 'شارات التأكيد الإيجابي والمطابقة' },
    { id: 'status_warning', name: 'لون حالة التحذير', icon: 'fa-exclamation-triangle', desc: 'تنبيهات الملاحظات والإنذارات' },
    { id: 'status_danger', name: 'لون حالة الخطر', icon: 'fa-times-circle', desc: 'شارات العجز والمصروفات' }
  ];

  /* 18 Curated Popular Quick Swatches */
  const SPECTRUM_SWATCHES = [
    '#1e3a8a', '#0284c7', '#059669', '#10b981', '#d97706', '#f59e0b',
    '#dc2626', '#e11d48', '#7c3aed', '#6366f1', '#475569', '#1e293b',
    '#0f172a', '#090d16', '#ffffff', '#f8fafc', '#f1f5f9', '#e2e8f0'
  ];

  /* Full Quick Theme Presets inside Studio */
  const SPECTRUM_PRESETS = {
    default: {
      name: 'الافتراضي الكحلي',
      data: CUSTOM_THEME_DEFAULTS
    },
    dark: {
      name: 'ليلي تقني كامل',
      data: {
        sidebar_bg: '#0f172a',
        bg_app: '#090d16',
        bg_subtle: '#141c2e',
        bg_surface: '#1e293b',
        primary: '#3b82f6',
        add_color: '#38bdf8',
        edit_color: '#f59e0b',
        danger_color: '#ef4444',
        print_color: '#64748b',
        save_color: '#10b981',
        secondary_bg: '#334155',
        input_bg: '#141c2e',
        border_color: '#334155',
        text_primary: '#f8fafc',
        text_secondary: '#cbd5e1',
        heading_color: '#f8fafc',
        icon_color: '#38bdf8',
        link_color: '#60a5fa',
        accent_color: '#60a5fa',
        hover_bg: 'rgba(59, 130, 246, 0.15)',
        focus_color: '#38bdf8',
        status_success: '#10b981',
        status_warning: '#f59e0b',
        status_danger: '#ef4444',
        status_info: '#38bdf8'
      }
    },
    emerald: {
      name: 'زمردي فاخر',
      data: {
        sidebar_bg: '#064e3b',
        bg_app: '#f0fdf4',
        bg_subtle: '#e6f9ed',
        bg_surface: '#ffffff',
        primary: '#059669',
        add_color: '#0d9488',
        edit_color: '#d97706',
        danger_color: '#dc2626',
        print_color: '#475569',
        save_color: '#10b981',
        secondary_bg: '#d1fae5',
        input_bg: '#ffffff',
        border_color: '#a7f3d0',
        text_primary: '#064e3b',
        text_secondary: '#047857',
        heading_color: '#064e3b',
        icon_color: '#059669',
        link_color: '#059669',
        accent_color: '#10b981',
        hover_bg: 'rgba(5, 150, 105, 0.08)',
        focus_color: '#10b981',
        status_success: '#059669',
        status_warning: '#d97706',
        status_danger: '#dc2626',
        status_info: '#0d9488'
      }
    },
    royal: {
      name: 'ملكي بنفسجي',
      data: {
        sidebar_bg: '#581c87',
        bg_app: '#faf5ff',
        bg_subtle: '#f3e8ff',
        bg_surface: '#ffffff',
        primary: '#7c3aed',
        add_color: '#6366f1',
        edit_color: '#d97706',
        danger_color: '#dc2626',
        print_color: '#64748b',
        save_color: '#059669',
        secondary_bg: '#e9d5ff',
        input_bg: '#ffffff',
        border_color: '#d8b4fe',
        text_primary: '#3b0764',
        text_secondary: '#6b21a8',
        heading_color: '#3b0764',
        icon_color: '#7c3aed',
        link_color: '#7c3aed',
        accent_color: '#8b5cf6',
        hover_bg: 'rgba(124, 58, 237, 0.08)',
        focus_color: '#8b5cf6',
        status_success: '#059669',
        status_warning: '#d97706',
        status_danger: '#dc2626',
        status_info: '#6366f1'
      }
    }
  };

  /* =========================================================================
     1. Accessibility & Luminance Contrast Engine (WCAG 2.1)
     ========================================================================= */
  function getLuminance(hex) {
    if (!hex || typeof hex !== 'string') return 0.5;
    hex = hex.replace('#', '').trim();
    if (hex.length === 3) hex = hex.split('').map((c) => c + c).join('');
    if (hex.length !== 6) return 0.5;
    const r = parseInt(hex.substring(0, 2), 16) / 255;
    const g = parseInt(hex.substring(2, 4), 16) / 255;
    const b = parseInt(hex.substring(4, 6), 16) / 255;
    const a = [r, g, b].map((v) => (v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4)));
    return 0.2126 * a[0] + 0.7152 * a[1] + 0.0722 * a[2];
  }

  function getContrastColor(hex) {
    return getLuminance(hex) > 0.42 ? '#0f172a' : '#ffffff';
  }

  /* =========================================================================
     2. Color Conversion Utilities (HSV <-> RGB <-> HEX)
     ========================================================================= */
  function hsvToRgb(h, s, v) {
    h = ((h % 360) + 360) % 360;
    s = Math.max(0, Math.min(1, s));
    v = Math.max(0, Math.min(1, v));
    let r, g, b;
    let i = Math.floor((h / 60) % 6);
    let f = (h / 60) - Math.floor(h / 60);
    let p = v * (1 - s);
    let q = v * (1 - f * s);
    let t = v * (1 - (1 - f) * s);
    switch (i) {
      case 0: r = v; g = t; b = p; break;
      case 1: r = q; g = v; b = p; break;
      case 2: r = p; g = v; b = t; break;
      case 3: r = p; g = q; b = v; break;
      case 4: r = t; g = p; b = v; break;
      case 5: r = v; g = p; b = q; break;
    }
    return [Math.round(r * 255), Math.round(g * 255), Math.round(b * 255)];
  }

  function rgbToHsv(r, g, b) {
    r /= 255; g /= 255; b /= 255;
    let max = Math.max(r, g, b), min = Math.min(r, g, b);
    let h = 0, s = 0, v = max;
    let d = max - min;
    s = max === 0 ? 0 : d / max;
    if (max !== min) {
      switch (max) {
        case r: h = (g - b) / d + (g < b ? 6 : 0); break;
        case g: h = (b - r) / d + 2; break;
        case b: h = (r - g) / d + 4; break;
      }
      h /= 6;
    }
    return [Math.round(h * 360), s, v];
  }

  function rgbToHex(r, g, b) {
    const toHex = (n) => {
      const hex = Math.max(0, Math.min(255, Math.round(n))).toString(16);
      return hex.length === 1 ? '0' + hex : hex;
    };
    return `#${toHex(r)}${toHex(g)}${toHex(b)}`;
  }

  function hexToRgb(hex) {
    if (!hex || typeof hex !== 'string') return [0, 0, 0];
    hex = hex.replace('#', '').trim();
    if (hex.length === 3) hex = hex.split('').map((c) => c + c).join('');
    if (hex.length !== 6) return [0, 0, 0];
    return [
      parseInt(hex.substring(0, 2), 16),
      parseInt(hex.substring(2, 4), 16),
      parseInt(hex.substring(4, 6), 16)
    ];
  }

  function hexToHsv(hex) {
    const rgb = hexToRgb(hex);
    return rgbToHsv(rgb[0], rgb[1], rgb[2]);
  }

  /* =========================================================================
     3. Custom Palette Storage & DOM Injection Engine
     ========================================================================= */
  function getCustomPalette() {
    try {
      const saved = localStorage.getItem('saratex-custom-palette');
      if (saved) {
        return Object.assign({}, CUSTOM_THEME_DEFAULTS, JSON.parse(saved));
      }
    } catch (e) { }
    return Object.assign({}, CUSTOM_THEME_DEFAULTS);
  }

  function saveCustomPalette(palette) {
    const merged = Object.assign({}, getCustomPalette(), palette);
    try {
      localStorage.setItem('saratex-custom-palette', JSON.stringify(merged));
    } catch (e) { }
    applyCustomPaletteToDOM(merged);
    return merged;
  }



  function applyCustomPaletteToDOM(palette) {
    palette = palette || getCustomPalette();
    const root = document.documentElement;
    const styleId = 'saratex-custom-theme-vars';
    let styleEl = document.getElementById(styleId);
    if (!styleEl) {
      styleEl = document.createElement('style');
      styleEl.id = styleId;
      document.head.appendChild(styleEl);
    }
    styleEl.disabled = false;

    const sidebarText = getContrastColor(palette.sidebar_bg);
    const primaryContrast = getContrastColor(palette.primary);
    const saveContrast = getContrastColor(palette.save_color);
    const editContrast = getContrastColor(palette.edit_color);
    const dangerContrast = getContrastColor(palette.danger_color);
    const addContrast = getContrastColor(palette.add_color);
    const printContrast = getContrastColor(palette.print_color);
    const isAppDark = getLuminance(palette.bg_app) < 0.25;

    styleEl.textContent = `
      [data-theme="custom"], [data-mode="custom"], html[data-theme="custom"], body[data-theme="custom"] {
        --sidebar-bg: ${palette.sidebar_bg} !important;
        --sidebar-text: ${sidebarText} !important;
        --bg-app: ${palette.bg_app} !important;
        --page-bg: ${palette.bg_app} !important;
        --bg-color: ${palette.bg_app} !important;
        --bg-surface: ${palette.bg_surface} !important;
        --bg-surface-elevated: ${palette.bg_surface} !important;
        --card-bg: ${palette.bg_surface} !important;
        --surface: ${palette.bg_surface} !important;
        --bg-subtle: ${palette.bg_subtle} !important;
        --secondary-bg: ${palette.secondary_bg} !important;
        --primary: ${palette.primary} !important;
        --primary-color: ${palette.primary} !important;
        --primary-hover: ${palette.accent_color || palette.primary} !important;
        --primary-contrast: ${primaryContrast} !important;
        --add-color: ${palette.add_color} !important;
        --add-contrast: ${addContrast} !important;
        --edit-color: ${palette.edit_color} !important;
        --edit-contrast: ${editContrast} !important;
        --danger-color: ${palette.danger_color} !important;
        --danger: ${palette.danger_color} !important;
        --danger-contrast: ${dangerContrast} !important;
        --print-btn-color: ${palette.print_color} !important;
        --print-btn-contrast: ${printContrast} !important;
        --save-color: ${palette.save_color} !important;
        --save-contrast: ${saveContrast} !important;
        --btn-secondary-bg: ${palette.secondary_bg} !important;
        --input-bg: ${palette.input_bg} !important;
        --border-color: ${palette.border_color} !important;
        --border-color-strong: ${palette.border_color} !important;
        --text-primary: ${palette.text_primary} !important;
        --text-secondary: ${palette.text_secondary} !important;
        --heading-color: ${palette.heading_color} !important;
        --icon-color: ${palette.icon_color} !important;
        --link-color: ${palette.link_color} !important;
        --accent-color: ${palette.accent_color} !important;
        --hover-bg: ${palette.hover_bg} !important;
        --focus-color: ${palette.focus_color} !important;
        --status-success: ${palette.status_success || palette.save_color} !important;
        --status-warning: ${palette.status_warning || palette.edit_color} !important;
        --status-danger: ${palette.status_danger || palette.danger_color} !important;
        --status-info: ${palette.status_info || palette.add_color} !important;
      }
      [data-theme="custom"] .sidebar, [data-mode="custom"] .sidebar {
        background-color: ${palette.sidebar_bg} !important;
        color: ${sidebarText} !important;
      }
      [data-theme="custom"] .sidebar a, [data-mode="custom"] .sidebar a {
        color: ${sidebarText} !important;
      }
      [data-theme="custom"] body, [data-mode="custom"] body,
      [data-theme="custom"] .app-wrapper, [data-mode="custom"] .app-wrapper,
      [data-theme="custom"] .main-content, [data-mode="custom"] .main-content {
        background-color: ${palette.bg_app} !important;
        color: ${palette.text_primary} !important;
      }
      [data-theme="custom"] .card, [data-mode="custom"] .card,
      [data-theme="custom"] .stat-card, [data-mode="custom"] .stat-card,
      [data-theme="custom"] .table-card, [data-mode="custom"] .table-card,
      [data-theme="custom"] .table-container, [data-mode="custom"] .table-container,
      [data-theme="custom"] .settings-card, [data-mode="custom"] .settings-card {
        background-color: ${palette.bg_surface} !important;
        border-color: ${palette.border_color} !important;
        color: ${palette.text_primary} !important;
      }
      [data-theme="custom"] .btn-primary, [data-mode="custom"] .btn-primary {
        background-color: ${palette.primary} !important;
        color: ${primaryContrast} !important;
      }
      [data-theme="custom"] .btn-add, [data-mode="custom"] .btn-add,
      [data-theme="custom"] .role-add, [data-mode="custom"] .role-add {
        background-color: ${palette.add_color} !important;
        color: ${addContrast} !important;
      }
      [data-theme="custom"] .btn-edit, [data-mode="custom"] .btn-edit,
      [data-theme="custom"] .role-edit, [data-mode="custom"] .role-edit {
        background-color: ${palette.edit_color} !important;
        color: ${editContrast} !important;
      }
      [data-theme="custom"] .btn-delete, [data-mode="custom"] .btn-delete,
      [data-theme="custom"] .btn-danger, [data-mode="custom"] .btn-danger,
      [data-theme="custom"] .role-danger, [data-mode="custom"] .role-danger {
        background-color: ${palette.danger_color} !important;
        color: ${dangerContrast} !important;
      }
      [data-theme="custom"] .btn-save, [data-mode="custom"] .btn-save,
      [data-theme="custom"] .role-save, [data-mode="custom"] .role-save {
        background-color: ${palette.save_color} !important;
        color: ${saveContrast} !important;
      }
      [data-theme="custom"] .btn-print, [data-mode="custom"] .btn-print,
      [data-theme="custom"] .role-print, [data-mode="custom"] .role-print {
        background-color: ${palette.print_color} !important;
        color: ${printContrast} !important;
      }
      [data-theme="custom"] .btn-secondary, [data-mode="custom"] .btn-secondary {
        background-color: ${palette.secondary_bg} !important;
        color: ${palette.text_primary} !important;
        border-color: ${palette.border_color} !important;
      }
      [data-theme="custom"] input[type="text"], [data-theme="custom"] input[type="number"],
      [data-theme="custom"] input[type="date"], [data-theme="custom"] select,
      [data-theme="custom"] textarea, [data-mode="custom"] input[type="text"],
      [data-mode="custom"] input[type="number"], [data-mode="custom"] input[type="date"],
      [data-mode="custom"] select, [data-mode="custom"] textarea {
        background-color: ${palette.input_bg} !important;
        border-color: ${palette.border_color} !important;
        color: ${palette.text_primary} !important;
      }
    `;

    if (root.getAttribute('data-theme') === 'custom') {
      root.setAttribute('data-bs-theme', isAppDark ? 'dark' : 'light');
      root.style.colorScheme = isAppDark ? 'dark' : 'light';
    }
  }

  /* =========================================================================
     4. Stored Theme & Mode Resolvers
     ========================================================================= */
  function getStoredTheme() {
    try {
      const t = localStorage.getItem('saratex-theme-name');
      if (t) return t;
      return 'default';
    } catch (e) {
      return 'default';
    }
  }

  function getStoredMode() {
    try {
      const mode = localStorage.getItem('saratex-theme');
      if (mode === 'dark' || mode === 'light') return mode;
      return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    } catch (e) {
      return 'light';
    }
  }

  /* =========================================================================
     5. Instant Theme Application (0ms Latency across entire DOM)
     ========================================================================= */
  function applyTheme(themeId, mode) {
    const root = document.documentElement;
    themeId = themeId || getStoredTheme();
    mode = mode || getStoredMode();

    if (themeId !== 'custom') {
      if (mode !== 'dark' && mode !== 'light') {
        mode = getStoredMode();
      }
    }

    // Always clean up any legacy or rogue injected style elements that broke dark mode
    const existingPresetStyle = document.getElementById('saratex-live-preset-vars');
    if (existingPresetStyle) {
      existingPresetStyle.remove();
    }

    const customStyleEl = document.getElementById('saratex-custom-theme-vars');

    if (themeId === 'custom') {
      // 1. الوضع التعديلي: تطبيق الألوان التعديلية الخاصة بالمستخدم فوراً
      applyCustomPaletteToDOM();
      root.setAttribute('data-theme', 'custom');
      root.setAttribute('data-theme-name', 'custom');
      root.setAttribute('data-mode', 'custom'); // مستقل تماماً عن الفاتح والداكن
      const isAppDark = getLuminance(getCustomPalette().bg_app) < 0.25;
      root.setAttribute('data-bs-theme', isAppDark ? 'dark' : 'light');
      root.style.colorScheme = isAppDark ? 'dark' : 'light';
    } else {
      // 2. القوالب الجاهزة والوضع الداكن: إزالة أنماط الوضع التعديلي وتفعيل القالب المحدد بالكامل
      if (customStyleEl) {
        customStyleEl.remove();
      }

      const finalTheme = (mode === 'dark' && themeId === 'default') ? 'dark' : themeId;
      root.setAttribute('data-theme', finalTheme);
      root.setAttribute('data-mode', mode);
      root.setAttribute('data-theme-name', themeId);
      root.setAttribute('data-bs-theme', mode);
      root.style.colorScheme = mode;
    }

    try {
      localStorage.setItem('saratex-theme-name', themeId);
      if (themeId !== 'custom') {
        localStorage.setItem('saratex-theme', mode);
      }
    } catch (e) { }

    updateToggleIcons(mode);
    updateModalSelection(themeId, mode);
  }

  function toggleMode() {
    const currentTheme = getStoredTheme();
    const currentMode = document.documentElement.getAttribute('data-mode') || getStoredMode();
    const nextMode = currentMode === 'dark' ? 'light' : 'dark';
    const nextTheme = (currentTheme === 'custom') ? 'default' : currentTheme;
    applyTheme(nextTheme, nextMode);
  }

  const THEME_ICONS = {
    sun: '<svg class="theme-svg-icon theme-icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4.5" fill="currentColor" fill-opacity="0.18"></circle><line x1="12" y1="2" x2="12" y2="4.2"></line><line x1="12" y1="19.8" x2="12" y2="22"></line><line x1="4.93" y1="4.93" x2="6.48" y2="6.48"></line><line x1="17.52" y1="17.52" x2="19.07" y2="19.07"></line><line x1="2" y1="12" x2="4.2" y2="12"></line><line x1="19.8" y1="12" x2="22" y2="12"></line><line x1="4.93" y1="19.07" x2="6.48" y2="17.52"></line><line x1="17.52" y1="6.48" x2="19.07" y2="4.93"></line></svg>',
    moon: '<svg class="theme-svg-icon theme-icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" fill="currentColor" fill-opacity="0.18"></path><path d="M19 2l.6 1.9 1.9.6-1.9.6-.6 1.9-.6-1.9-1.9-.6 1.9-.6z" fill="currentColor"></path></svg>',
    palette: '<svg class="theme-svg-icon theme-icon-palette" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10c.83 0 1.5-.67 1.5-1.5 0-.39-.15-.74-.39-1.01-.24-.26-.39-.61-.39-1 0-.83.67-1.5 1.5-1.5H16c3.31 0 6-2.69 6-6 0-4.97-4.48-8.99-10-8.99z" fill="currentColor" fill-opacity="0.12"></path><circle cx="7.5" cy="11.5" r="1.5" fill="currentColor"></circle><circle cx="10.5" cy="7.5" r="1.5" fill="currentColor"></circle><circle cx="14.5" cy="7.5" r="1.5" fill="currentColor"></circle><circle cx="17.5" cy="11.5" r="1.5" fill="currentColor"></circle></svg>'
  };

  function updateToggleIcons(mode) {
    const isDark = mode === 'dark';
    const darkBtns = document.querySelectorAll('#darkModeToggle');
    darkBtns.forEach((btn) => {
      btn.innerHTML = isDark ? THEME_ICONS.sun : THEME_ICONS.moon;
      btn.setAttribute('title', isDark ? 'التحويل للوضع الفاتح (Light Mode)' : 'التحويل للوضع الداكن (Dark Mode)');
      btn.setAttribute('aria-label', isDark ? 'التحويل للوضع الفاتح' : 'التحويل للوضع الداكن');
    });

    const paletteBtns = document.querySelectorAll('.theme-picker-btn');
    paletteBtns.forEach((btn) => {
      if (!btn.querySelector('.theme-icon-palette')) {
        btn.innerHTML = THEME_ICONS.palette;
      }
    });
  }

  /* =========================================================================
     6. World Color Spectrum Studio Modal (مربع كل ألوان العالم التفاعلي)
     ========================================================================= */
  let spectrumState = {
    activeElementId: 'sidebar_bg',
    h: 210,
    s: 0.8,
    v: 0.5,
    isDragging2D: false,
    isDraggingHue: false
  };

  function createWorldSpectrumModal() {
    if (document.getElementById('worldColorSpectrumModal')) return;

    const modal = document.createElement('div');
    modal.id = 'worldColorSpectrumModal';
    modal.className = 'world-spectrum-modal';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.setAttribute('aria-labelledby', 'spectrumModalTitle');

    // Generate Element Chips HTML
    let elementsHtml = '';
    SPECTRUM_ELEMENTS.forEach((elem) => {
      elementsHtml += `
        <button type="button" class="spectrum-element-chip ${elem.id === 'sidebar_bg' ? 'active' : ''}" data-element="${elem.id}">
          <span class="spectrum-chip-swatch" id="chip_swatch_${elem.id}"></span>
          <i class="fas ${elem.icon}"></i>
          <span>${elem.name}</span>
        </button>
      `;
    });

    // Generate Quick Swatches HTML
    let swatchesHtml = '';
    SPECTRUM_SWATCHES.forEach((hex) => {
      swatchesHtml += `<button type="button" class="spectrum-swatch-dot" data-swatch="${hex}" style="background-color:${hex};" title="${hex}"></button>`;
    });

    // Generate Presets HTML
    let presetsHtml = '';
    for (const [key, p] of Object.entries(SPECTRUM_PRESETS)) {
      presetsHtml += `<button type="button" class="spectrum-preset-btn" data-preset="${key}">${p.name}</button>`;
    }

    modal.innerHTML = `
      <div class="world-spectrum-dialog">
        <!-- Header -->
        <div class="world-spectrum-header">
          <div class="spectrum-header-title-wrap">
            <h3 class="spectrum-header-title" id="spectrumModalTitle">
              <i class="fas fa-palette"></i> استوديو الوضع التعديلي — منتقي ألوان العالم
              <span class="spectrum-header-badge"><i class="fas fa-shield-alt"></i> وضع مستقل (بدون قيود الفاتح والداكن)</span>
            </h3>
            <p class="spectrum-header-subtitle">
              اختر أي عنصر في البرنامج، وحرّك المؤشر في مربع الألوان لتطبيق أي درجة في العالم فورياً بدقة 100%!
            </p>
          </div>
          <button type="button" class="spectrum-close-btn" id="spectrumCloseBtn" aria-label="إغلاق">&times;</button>
        </div>

        <!-- Horizontal Elements Bar (لون لكل شيء) -->
        <div class="spectrum-elements-bar">
          <div class="spectrum-elements-bar-title">
            <i class="fas fa-hand-pointer"></i> حدد العنصر المطلوب تلوينه (شريط السايد بار، زراير الإضافة، الحذف، التعديل، الحفظ، الباك جراوند...):
          </div>
          <div class="spectrum-elements-scroller" id="spectrumElementsScroller">
            ${elementsHtml}
          </div>
        </div>

        <!-- Body -->
        <div class="world-spectrum-body">
          <!-- Left Column: Spectrum Canvas & Controls -->
          <div class="spectrum-picker-col">
            <!-- Active Element Banner -->
            <div class="spectrum-current-element-banner">
              <div class="spectrum-current-element-title" id="spectrumCurrentBannerTitle">
                <i class="fas fa-columns"></i> شريط السايد بار (القائمة الجانبية)
              </div>
              <div class="spectrum-current-element-desc" id="spectrumCurrentBannerDesc">
                لون خلفية شريط التنقل والقائمة الجانبية الرئيسية
              </div>
            </div>

            <!-- 2D Color Spectrum Box (مربع كل ألوان العالم) -->
            <div class="spectrum-2d-canvas-wrap" id="spectrumCanvasWrap">
              <div class="spectrum-crosshair" id="spectrumCrosshair"></div>
            </div>

            <!-- Rainbow Hue Slider -->
            <div class="spectrum-hue-bar" id="spectrumHueBar">
              <div class="spectrum-hue-thumb" id="spectrumHueThumb"></div>
            </div>

            <!-- Inspector Controls -->
            <div class="spectrum-inspector-row">
              <div class="spectrum-swatch-large" id="spectrumSwatchLarge"></div>
              <div class="spectrum-hex-input-group">
                <span>#</span>
                <input type="text" class="spectrum-hex-input" id="spectrumHexInput" value="1e3a8a" maxlength="6" spellcheck="false">
              </div>
              <span class="spectrum-contrast-badge" id="spectrumContrastBadge">
                <i class="fas fa-font"></i> نص مقروء
              </span>
            </div>

            <!-- Quick Swatches Row -->
            <div class="spectrum-quick-swatches-title">
              <i class="fas fa-th"></i> درجات لونية سريعة ومقترحة:
            </div>
            <div class="spectrum-quick-swatches-grid" id="spectrumQuickSwatchesGrid">
              ${swatchesHtml}
            </div>
          </div>

          <!-- Right Column: Interactive Real-Time Live Preview Mockup -->
          <div class="spectrum-mockup-panel">
            <div class="spectrum-mockup-header">
              <span><i class="fas fa-eye"></i> معاينة حية فورية (Live UI)</span>
              <span class="spectrum-mockup-hint">اضغط على أي عنصر في المعاينة لتحديده</span>
            </div>

            <div class="spectrum-mini-app" id="spectrumMiniApp">
              <!-- Mini Sidebar -->
              <div class="spectrum-mini-sidebar" id="miniSidebar" title="اضغط لتلوين السايد بار">
                <div class="spectrum-mini-sidebar-logo">
                  <i class="fas fa-industry"></i> SaraTex
                </div>
                <div class="spectrum-mini-sidebar-item"><i class="fas fa-home"></i> الرئيسية</div>
                <div class="spectrum-mini-sidebar-item"><i class="fas fa-building"></i> المصانع</div>
                <div class="spectrum-mini-sidebar-item"><i class="fas fa-users"></i> العمال</div>
              </div>

              <!-- Mini Content -->
              <div class="spectrum-mini-content" id="miniContent" title="اضغط لتلوين خلفية البرنامج (الباك جراوند)">
                <div class="spectrum-mini-card" id="miniCard" title="اضغط لتلوين البطاقات والكروت">
                  <div class="spectrum-mini-title" id="miniTitle" title="اضغط لتلوين العناوين">
                    <span><i class="fas fa-chart-line" id="miniIcon"></i> بطاقة متابعة</span>
                    <span style="font-size:0.6rem; opacity:0.7;">اليوم</span>
                  </div>
                  
                  <input type="text" class="spectrum-mini-input" id="miniInput" value="قيمة إدخال تجريبية..." readonly title="اضغط لتلوين حقول الإدخال">

                  <div class="spectrum-mini-btn-row">
                    <button type="button" class="spectrum-mini-btn" id="miniBtnAdd" title="اضغط لتلوين زر الإضافة">
                      <i class="fas fa-plus"></i> إضافة
                    </button>
                    <button type="button" class="spectrum-mini-btn" id="miniBtnEdit" title="اضغط لتلوين زر التعديل">
                      <i class="fas fa-edit"></i> تعديل
                    </button>
                    <button type="button" class="spectrum-mini-btn" id="miniBtnDelete" title="اضغط لتلوين زر الحذف">
                      <i class="fas fa-trash"></i> حذف
                    </button>
                    <button type="button" class="spectrum-mini-btn" id="miniBtnSave" title="اضغط لتلوين زر الحفظ">
                      <i class="fas fa-save"></i> حفظ
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <div style="font-size: 0.75rem; color: var(--text-muted); line-height: 1.5; padding: 4px;">
              <i class="fas fa-info-circle" style="color: var(--primary);"></i>
              أي حركة تقوم بها في مربع الألوان تنعكس في نفس اللحظة (0ms) على شاشتك الحالية بالكامل.
            </div>
          </div>
        </div>

        <!-- Footer -->
        <div class="world-spectrum-footer">
          <div class="spectrum-footer-presets">
            <span style="font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-left: 4px;">قوالب سريعة:</span>
            ${presetsHtml}
          </div>
          <div style="display: flex; gap: 8px;">
            <button type="button" class="btn btn-sm btn-secondary" id="spectrumDoneBtn">
              <i class="fas fa-times"></i> إغلاق
            </button>
            <button type="button" class="btn btn-sm btn-primary" id="spectrumApplyBtn">
              <i class="fas fa-check"></i> حفظ واعتماد التعديلات
            </button>
          </div>
        </div>
      </div>
    `;

    document.body.appendChild(modal);

    // Bind Close Events
    const closeBtn = document.getElementById('spectrumCloseBtn');
    const doneBtn = document.getElementById('spectrumDoneBtn');
    const applyBtn = document.getElementById('spectrumApplyBtn');
    if (closeBtn) closeBtn.addEventListener('click', closeWorldColorSpectrumStudio);
    if (doneBtn) doneBtn.addEventListener('click', closeWorldColorSpectrumStudio);
    if (applyBtn) {
      applyBtn.addEventListener('click', () => {
        closeWorldColorSpectrumStudio();
        // Trigger save notification or toast
        if (typeof window.showToast === 'function') {
          window.showToast('تم حفظ ألوان الوضع التعديلي بنجاح', 'success');
        }
      });
    }

    modal.addEventListener('click', (e) => {
      if (e.target === modal) closeWorldColorSpectrumStudio();
    });

    // Setup 2D Canvas Drag Interaction
    const canvasWrap = document.getElementById('spectrumCanvasWrap');
    const crosshair = document.getElementById('spectrumCrosshair');
    const hueBar = document.getElementById('spectrumHueBar');
    const hueThumb = document.getElementById('spectrumHueThumb');
    const swatchLarge = document.getElementById('spectrumSwatchLarge');
    const hexInput = document.getElementById('spectrumHexInput');
    const contrastBadge = document.getElementById('spectrumContrastBadge');

    function updateFrom2D(e) {
      const rect = canvasWrap.getBoundingClientRect();
      const clientX = e.touches ? e.touches[0].clientX : e.clientX;
      const clientY = e.touches ? e.touches[0].clientY : e.clientY;
      const x = Math.max(0, Math.min(rect.width, clientX - rect.left));
      const y = Math.max(0, Math.min(rect.height, clientY - rect.top));
      spectrumState.s = x / rect.width;
      spectrumState.v = 1 - (y / rect.height);
      commitActiveColor();
    }

    function updateFromHue(e) {
      const rect = hueBar.getBoundingClientRect();
      const clientX = e.touches ? e.touches[0].clientX : e.clientX;
      const x = Math.max(0, Math.min(rect.width, clientX - rect.left));
      spectrumState.h = (x / rect.width) * 360;
      commitActiveColor();
    }

    canvasWrap.addEventListener('mousedown', (e) => {
      spectrumState.isDragging2D = true;
      updateFrom2D(e);
    });

    canvasWrap.addEventListener('touchstart', (e) => {
      spectrumState.isDragging2D = true;
      updateFrom2D(e);
    }, { passive: true });

    hueBar.addEventListener('mousedown', (e) => {
      spectrumState.isDraggingHue = true;
      updateFromHue(e);
    });

    hueBar.addEventListener('touchstart', (e) => {
      spectrumState.isDraggingHue = true;
      updateFromHue(e);
    }, { passive: true });

    window.addEventListener('mousemove', (e) => {
      if (spectrumState.isDragging2D) updateFrom2D(e);
      if (spectrumState.isDraggingHue) updateFromHue(e);
    });

    window.addEventListener('touchmove', (e) => {
      if (spectrumState.isDragging2D) updateFrom2D(e);
      if (spectrumState.isDraggingHue) updateFromHue(e);
    }, { passive: true });

    window.addEventListener('mouseup', () => {
      spectrumState.isDragging2D = false;
      spectrumState.isDraggingHue = false;
    });

    window.addEventListener('touchend', () => {
      spectrumState.isDragging2D = false;
      spectrumState.isDraggingHue = false;
    });

    // Hex Input Typing Sync
    hexInput.addEventListener('input', function () {
      let val = this.value.trim().replace('#', '');
      if (val.length === 6 && /^[0-9a-fA-F]{6}$/.test(val)) {
        const hsv = hexToHsv('#' + val);
        spectrumState.h = hsv[0];
        spectrumState.s = hsv[1];
        spectrumState.v = hsv[2];
        commitActiveColor(true);
      }
    });

    // Element Chips Switching
    modal.querySelectorAll('.spectrum-element-chip').forEach((chip) => {
      chip.addEventListener('click', function () {
        const elemId = this.getAttribute('data-element');
        selectSpectrumElement(elemId);
      });
    });

    // Quick Swatches Clicking
    modal.querySelectorAll('.spectrum-swatch-dot').forEach((dot) => {
      dot.addEventListener('click', function () {
        const hex = this.getAttribute('data-swatch');
        if (hex) {
          const hsv = hexToHsv(hex);
          spectrumState.h = hsv[0];
          spectrumState.s = hsv[1];
          spectrumState.v = hsv[2];
          commitActiveColor();
        }
      });
    });

    // Quick Presets Clicking
    modal.querySelectorAll('.spectrum-preset-btn').forEach((btn) => {
      btn.addEventListener('click', function () {
        const presetKey = this.getAttribute('data-preset');
        const p = SPECTRUM_PRESETS[presetKey];
        if (p && p.data) {
          saveCustomPalette(p.data);
          refreshSpectrumModalColors();
          selectSpectrumElement(spectrumState.activeElementId);
        }
      });
    });

    // Mini Mockup Click-to-Select Elements
    const bindMiniClick = (id, targetElementId) => {
      const el = document.getElementById(id);
      if (el) {
        el.addEventListener('click', (e) => {
          e.stopPropagation();
          selectSpectrumElement(targetElementId);
        });
      }
    };

    bindMiniClick('miniSidebar', 'sidebar_bg');
    bindMiniClick('miniContent', 'bg_app');
    bindMiniClick('miniCard', 'bg_surface');
    bindMiniClick('miniTitle', 'heading_color');
    bindMiniClick('miniIcon', 'icon_color');
    bindMiniClick('miniInput', 'input_bg');
    bindMiniClick('miniBtnAdd', 'add_color');
    bindMiniClick('miniBtnEdit', 'edit_color');
    bindMiniClick('miniBtnDelete', 'danger_color');
    bindMiniClick('miniBtnSave', 'save_color');
  }

  function selectSpectrumElement(elementId) {
    spectrumState.activeElementId = elementId;
    const modal = document.getElementById('worldColorSpectrumModal');
    if (!modal) return;

    // Update Chips Active Class
    modal.querySelectorAll('.spectrum-element-chip').forEach((c) => {
      const isActive = c.getAttribute('data-element') === elementId;
      c.classList.toggle('active', isActive);
      if (isActive) {
        c.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
      }
    });

    // Update Banner
    const elemDef = SPECTRUM_ELEMENTS.find((e) => e.id === elementId) || SPECTRUM_ELEMENTS[0];
    const bannerTitle = document.getElementById('spectrumCurrentBannerTitle');
    const bannerDesc = document.getElementById('spectrumCurrentBannerDesc');
    if (bannerTitle) bannerTitle.innerHTML = `<i class="fas ${elemDef.icon}"></i> ${elemDef.name}`;
    if (bannerDesc) bannerDesc.textContent = elemDef.desc;

    // Load Element's Current Color
    const palette = getCustomPalette();
    const currentHex = palette[elementId] || '#1e3a8a';
    const hsv = hexToHsv(currentHex);
    spectrumState.h = hsv[0];
    spectrumState.s = hsv[1];
    spectrumState.v = hsv[2];

    updateSpectrumUI(currentHex);
  }

  function commitActiveColor(skipHexInput) {
    const rgb = hsvToRgb(spectrumState.h, spectrumState.s, spectrumState.v);
    const hex = rgbToHex(rgb[0], rgb[1], rgb[2]);
    const palette = getCustomPalette();
    palette[spectrumState.activeElementId] = hex;

    saveCustomPalette(palette);
    updateSpectrumUI(hex, skipHexInput);

    // Sync with settings page if currently on settings page
    if (window.SettingsPageController && typeof window.SettingsPageController.syncToken === 'function') {
      window.SettingsPageController.syncToken(spectrumState.activeElementId, hex);
    }
  }

  function updateSpectrumUI(hex, skipHexInput) {
    const crosshair = document.getElementById('spectrumCrosshair');
    const hueBar = document.getElementById('spectrumHueBar');
    const hueThumb = document.getElementById('spectrumHueThumb');
    const canvasWrap = document.getElementById('spectrumCanvasWrap');
    const swatchLarge = document.getElementById('spectrumSwatchLarge');
    const hexInput = document.getElementById('spectrumHexInput');
    const contrastBadge = document.getElementById('spectrumContrastBadge');

    if (crosshair) {
      crosshair.style.left = (spectrumState.s * 100) + '%';
      crosshair.style.top = ((1 - spectrumState.v) * 100) + '%';
    }

    if (hueThumb) {
      hueThumb.style.left = ((spectrumState.h / 360) * 100) + '%';
    }

    if (canvasWrap) {
      canvasWrap.style.backgroundColor = `hsl(${Math.round(spectrumState.h)}, 100%, 50%)`;
    }

    if (swatchLarge) {
      swatchLarge.style.backgroundColor = hex;
    }

    if (hexInput && !skipHexInput) {
      hexInput.value = hex.replace('#', '');
    }

    if (contrastBadge) {
      const contrast = getContrastColor(hex);
      contrastBadge.style.backgroundColor = hex;
      contrastBadge.style.color = contrast;
      contrastBadge.innerHTML = `<i class="fas fa-font"></i> ${contrast === '#ffffff' ? 'نص أبيض مضاد' : 'نص داكن مضاد'}`;
    }

    // Update Active Element Chip Swatch
    const activeChipSwatch = document.getElementById(`chip_swatch_${spectrumState.activeElementId}`);
    if (activeChipSwatch) {
      activeChipSwatch.style.backgroundColor = hex;
    }

    // Update Mini Mockup
    updateMiniMockup();
  }

  function refreshSpectrumModalColors() {
    const palette = getCustomPalette();
    SPECTRUM_ELEMENTS.forEach((elem) => {
      const chipSwatch = document.getElementById(`chip_swatch_${elem.id}`);
      if (chipSwatch && palette[elem.id]) {
        chipSwatch.style.backgroundColor = palette[elem.id];
      }
    });
    updateMiniMockup();
  }

  function updateMiniMockup() {
    const palette = getCustomPalette();

    const miniSidebar = document.getElementById('miniSidebar');
    if (miniSidebar) {
      miniSidebar.style.backgroundColor = palette.sidebar_bg || '#1e3a8a';
      miniSidebar.style.color = getContrastColor(palette.sidebar_bg || '#1e3a8a');
    }

    const miniApp = document.getElementById('spectrumMiniApp');
    if (miniApp) {
      miniApp.style.backgroundColor = palette.bg_app || '#f4f6f9';
    }

    const miniCard = document.getElementById('miniCard');
    if (miniCard) {
      miniCard.style.backgroundColor = palette.bg_surface || '#ffffff';
      miniCard.style.borderColor = palette.border_color || '#cbd5e1';
      miniCard.style.color = palette.text_primary || '#0f172a';
    }

    const miniTitle = document.getElementById('miniTitle');
    if (miniTitle) {
      miniTitle.style.color = palette.heading_color || '#0f172a';
    }

    const miniIcon = document.getElementById('miniIcon');
    if (miniIcon) {
      miniIcon.style.color = palette.icon_color || '#1e3a8a';
    }

    const miniInput = document.getElementById('miniInput');
    if (miniInput) {
      miniInput.style.backgroundColor = palette.input_bg || '#ffffff';
      miniInput.style.borderColor = palette.border_color || '#cbd5e1';
      miniInput.style.color = palette.text_primary || '#0f172a';
    }

    const updateMiniBtn = (id, color) => {
      const btn = document.getElementById(id);
      if (btn) {
        btn.style.backgroundColor = color;
        btn.style.color = getContrastColor(color);
      }
    };

    updateMiniBtn('miniBtnAdd', palette.add_color || '#2563eb');
    updateMiniBtn('miniBtnEdit', palette.edit_color || '#d97706');
    updateMiniBtn('miniBtnDelete', palette.danger_color || '#dc2626');
    updateMiniBtn('miniBtnSave', palette.save_color || '#059669');
  }

  function openWorldColorSpectrumStudio(initialElementId) {
    createWorldSpectrumModal();
    const modal = document.getElementById('worldColorSpectrumModal');
    if (!modal) return;

    // Make sure theme is set to custom
    if (getStoredTheme() !== 'custom') {
      applyTheme('custom', 'custom');
    }

    refreshSpectrumModalColors();
    selectSpectrumElement(initialElementId || spectrumState.activeElementId || 'sidebar_bg');
    modal.classList.add('open');
  }

  function closeWorldColorSpectrumStudio() {
    const modal = document.getElementById('worldColorSpectrumModal');
    if (modal) modal.classList.remove('open');
  }

  /* =========================================================================
     7. Theme Picker Modal UI (Quick Selector)
     ========================================================================= */
  function createThemePickerModal() {
    if (document.getElementById('themePickerModal')) return;

    const modal = document.createElement('div');
    modal.id = 'themePickerModal';
    modal.className = 'theme-picker-modal';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.setAttribute('aria-labelledby', 'themePickerTitle');

    const assetBase = window.ASSET_BASE || '';

    let optionsHtml = '';
    THEMES.forEach((t) => {
      const isCustomBadge = t.isCustom ? `<span style="display:inline-block; margin-right:4px; font-size:10px; background:linear-gradient(135deg, #4f46e5, #ec4899); color:#fff; padding:2px 6px; border-radius:10px; font-weight:700;">منتقي الألوان</span>` : '';
      optionsHtml += `
        <div class="theme-option-card ${t.isCustom ? 'is-custom-theme-card' : ''}" data-theme-id="${t.id}" tabindex="0" role="button" aria-label="${t.name}">
          <div class="theme-color-swatches">
            <span class="theme-swatch" style="background:${t.primary};"></span>
            <span class="theme-swatch" style="background:${t.accent};"></span>
          </div>
          <span class="theme-name">${t.name} ${isCustomBadge}</span>
        </div>
      `;
    });

    modal.innerHTML = `
      <div class="theme-picker-card">
        <div class="theme-picker-header">
          <h3 id="themePickerTitle"><i class="fas fa-palette"></i> مظهر النظام والسمات</h3>
          <button type="button" class="theme-picker-close" id="themePickerClose" aria-label="إغلاق">&times;</button>
        </div>
        
        <div class="theme-mode-toggle-group">
          <button type="button" class="theme-mode-btn" id="themeModeLight" data-mode-val="light">
            ${THEME_ICONS.sun} <span>الوضع الفاتح (Light)</span>
          </button>
          <button type="button" class="theme-mode-btn" id="themeModeDark" data-mode-val="dark">
            ${THEME_ICONS.moon} <span>الوضع الداكن (Dark)</span>
          </button>
        </div>

        <p class="settings-hint mb-3"><i class="fas fa-magic"></i> اختر ستايل النظام أو استخدم <strong>الوضع التعديلي</strong> لتخصيص كل لون بنفسك بحرية تامة:</p>
        
        <div class="theme-grid">
          ${optionsHtml}
        </div>

        <div style="margin-top: 16px; padding-top: 14px; border-top: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
          <button type="button" class="btn btn-sm btn-secondary" id="btnOpenWorldStudioFromPicker" style="font-weight: 700; gap: 6px;">
            <i class="fas fa-palette"></i> فتح استوديو ألوان العالم (الوضع التعديلي)
          </button>
          <button type="button" class="btn btn-sm btn-primary" onclick="ThemeManager.closeThemeModal()">
            <i class="fas fa-check"></i> موافق
          </button>
        </div>
      </div>
    `;

    document.body.appendChild(modal);

    // Event listeners
    document.getElementById('themePickerClose').addEventListener('click', closeThemeModal);
    modal.addEventListener('click', (e) => {
      if (e.target === modal) closeThemeModal();
    });

    const btnOpenStudio = document.getElementById('btnOpenWorldStudioFromPicker');
    if (btnOpenStudio) {
      btnOpenStudio.addEventListener('click', () => {
        closeThemeModal();
        openWorldColorSpectrumStudio();
      });
    }

    document.getElementById('themeModeLight').addEventListener('click', () => {
      applyTheme(getStoredTheme() === 'custom' ? 'default' : getStoredTheme(), 'light');
    });
    document.getElementById('themeModeDark').addEventListener('click', () => {
      applyTheme(getStoredTheme() === 'custom' ? 'default' : getStoredTheme(), 'dark');
    });

    modal.querySelectorAll('.theme-option-card').forEach((card) => {
      card.addEventListener('click', () => {
        const themeId = card.getAttribute('data-theme-id');
        if (themeId === 'custom') {
          // Immediately apply custom mode and launch World Color Spectrum Studio!
          applyTheme('custom', 'custom');
          closeThemeModal();
          openWorldColorSpectrumStudio();
          return;
        }
        applyTheme(themeId, getStoredMode());
      });
      card.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          const themeId = card.getAttribute('data-theme-id');
          if (themeId === 'custom') {
            applyTheme('custom', 'custom');
            closeThemeModal();
            openWorldColorSpectrumStudio();
            return;
          }
          applyTheme(themeId, getStoredMode());
        }
      });
    });
  }

  function openThemeModal() {
    createThemePickerModal();
    const modal = document.getElementById('themePickerModal');
    if (modal) {
      updateModalSelection(getStoredTheme(), getStoredMode());
      modal.classList.add('open');
    }
  }

  function closeThemeModal() {
    const modal = document.getElementById('themePickerModal');
    if (modal) modal.classList.remove('open');
  }

  function updateModalSelection(themeId, mode) {
    const modal = document.getElementById('themePickerModal');
    if (!modal) return;

    modal.querySelectorAll('.theme-mode-btn').forEach((btn) => {
      const btnMode = btn.getAttribute('data-mode-val');
      btn.classList.toggle('active', btnMode === mode && themeId !== 'custom');
    });

    modal.querySelectorAll('.theme-option-card').forEach((card) => {
      const cardTheme = card.getAttribute('data-theme-id');
      card.classList.toggle('active', cardTheme === themeId);
    });
  }

  // Global Click Handlers
  document.addEventListener('click', function (e) {
    const darkBtn = e.target.closest('#darkModeToggle');
    if (darkBtn) {
      e.preventDefault();
      toggleMode();
      return;
    }

    const themeBtn = e.target.closest('.theme-picker-btn');
    if (themeBtn) {
      e.preventDefault();
      openThemeModal();
      return;
    }

    const launchSpectrumBtn = e.target.closest('.launch-world-spectrum-btn');
    if (launchSpectrumBtn) {
      e.preventDefault();
      const initialElem = launchSpectrumBtn.getAttribute('data-initial-element') || 'sidebar_bg';
      openWorldColorSpectrumStudio(initialElem);
      return;
    }
  });

  // Apply immediately on load
  const initialTheme = getStoredTheme();
  const initialMode = getStoredMode();
  if (initialTheme === 'custom') {
    applyCustomPaletteToDOM();
    applyTheme('custom', 'custom');
  } else {
    applyTheme(initialTheme, initialMode);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
      updateToggleIcons(getStoredMode());
    });
  }

  window.ThemeManager = {
    applyTheme,
    toggleMode,
    openThemeModal,
    closeThemeModal,
    openWorldColorSpectrumStudio,
    closeWorldColorSpectrumStudio,
    openWorldSpectrumStudio: openWorldColorSpectrumStudio,
    openCustomStudio: openWorldColorSpectrumStudio,
    selectSpectrumElement,
    getStoredTheme,
    getStoredMode,
    getCustomPalette,
    saveCustomPalette,
    applyCustomPaletteToDOM,
    getContrastColor,
    getLuminance,
    hsvToRgb,
    rgbToHsv,
    rgbToHex,
    hexToRgb,
    hexToHsv,
    CUSTOM_THEME_DEFAULTS,
    SPECTRUM_ELEMENTS
  };
  window.SaraTheme = window.ThemeManager;
})();

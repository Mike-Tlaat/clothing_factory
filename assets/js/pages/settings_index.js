/**
 * Sara Tex ERP - Enterprise Settings Page Interactive Controller
 * Supports 10 Themes + Custom Theme Studio (الوضع التعديلي)
 */

(function () {
  'use strict';

  const THEME_PALETTES = {
    default: {
      theme: '#1e3a8a',
      danger: '#dc2626',
      edit: '#d97706',
      save: '#059669',
      add: '#2563eb',
      bg: '#f4f6f9'
    },
    ocean: {
      theme: '#0891b2',
      danger: '#e11d48',
      edit: '#d97706',
      save: '#0d9488',
      add: '#0284c7',
      bg: '#f0fdfa'
    },
    emerald: {
      theme: '#059669',
      danger: '#dc2626',
      edit: '#d97706',
      save: '#10b981',
      add: '#0284c7',
      bg: '#f0fdf4'
    },
    royal: {
      theme: '#7c3aed',
      danger: '#e11d48',
      edit: '#d97706',
      save: '#059669',
      add: '#6366f1',
      bg: '#faf5ff'
    },
    slate: {
      theme: '#475569',
      danger: '#dc2626',
      edit: '#d97706',
      save: '#059669',
      add: '#3b82f6',
      bg: '#f8fafc'
    },
    amber: {
      theme: '#b45309',
      danger: '#dc2626',
      edit: '#ea580c',
      save: '#059669',
      add: '#d97706',
      bg: '#fffbeb'
    },
    rose: {
      theme: '#be123c',
      danger: '#991b1b',
      edit: '#d97706',
      save: '#059669',
      add: '#e11d48',
      bg: '#fff1f2'
    },
    indigo: {
      theme: '#4338ca',
      danger: '#dc2626',
      edit: '#d97706',
      save: '#059669',
      add: '#4f46e5',
      bg: '#eef2ff'
    },
    colorblind: {
      theme: '#005ab5',
      danger: '#dc2626',
      edit: '#ffb300',
      save: '#26a69a',
      add: '#0284c7',
      bg: '#f5f6f8'
    }
  };

  const QUICK_CUSTOM_PRESETS = {
    dark: {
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
    },
    emerald: {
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
    },
    royal: {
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
  };

  function updateHiddenFormFields(palette) {
    const map = {
      theme_color: palette.primary || palette.theme,
      danger_color: palette.danger_color || palette.danger,
      edit_color: palette.edit_color || palette.edit,
      save_color: palette.save_color || palette.save,
      add_color: palette.add_color || palette.add,
      background_color: palette.bg_app || palette.bg
    };

    for (const [id, val] of Object.entries(map)) {
      const el = document.getElementById(id);
      if (el && val) el.value = val;
    }
  }

  function selectThemePreset(themeId, isUserClick) {
    const studio = document.getElementById('customThemeStudio');

    // Update active visual card in grid
    document.querySelectorAll('.theme-preset-card').forEach((card) => {
      const isSelected = card.getAttribute('data-theme-id') === themeId;
      card.classList.toggle('active', isSelected);
      card.setAttribute('aria-checked', isSelected ? 'true' : 'false');
    });

    const rawMode = document.documentElement.getAttribute('data-mode');
    const storedMode = (window.ThemeManager && typeof window.ThemeManager.getStoredMode === 'function')
      ? window.ThemeManager.getStoredMode()
      : (localStorage.getItem('saratex-theme') || 'light');
    const currentMode = (rawMode === 'dark' || rawMode === 'light') ? rawMode : (storedMode === 'dark' ? 'dark' : 'light');

    if (themeId === 'custom') {
      if (studio) studio.style.display = 'block';
      const customPalette = (window.ThemeManager && window.ThemeManager.getCustomPalette()) || {};
      updateHiddenFormFields(customPalette);
      populateCustomStudioInputs(customPalette);

      if (window.ThemeManager && typeof window.ThemeManager.applyTheme === 'function') {
        window.ThemeManager.applyTheme('custom', 'custom');
      }

      // Launch the World Color Spectrum Studio immediately on user click!
      if (isUserClick && window.ThemeManager && typeof window.ThemeManager.openWorldColorSpectrumStudio === 'function') {
        window.ThemeManager.openWorldColorSpectrumStudio();
      }
    } else {
      if (studio) studio.style.display = 'none';
      const palette = THEME_PALETTES[themeId] || THEME_PALETTES['default'];
      updateHiddenFormFields(palette);

      if (window.ThemeManager && typeof window.ThemeManager.applyTheme === 'function') {
        window.ThemeManager.applyTheme(themeId, currentMode);
      } else {
        document.documentElement.setAttribute('data-theme', themeId);
        document.documentElement.setAttribute('data-theme-name', themeId);
        try {
          localStorage.setItem('saratex-theme-name', themeId);
        } catch (e) {}
      }
    }
  }

  /* =========================================================================
     Custom Theme Studio Controller
     ========================================================================= */
  function populateCustomStudioInputs(palette) {
    if (!palette) return;
    Object.keys(palette).forEach((token) => {
      const val = palette[token];
      if (!val) return;
      const picker = document.getElementById(`picker_${token}`);
      const text = document.getElementById(`ctrl_${token}`);
      if (picker && val.startsWith('#') && val.length === 7) picker.value = val;
      if (text) text.value = val;
    });
  }

  function initCustomStudio() {
    const studio = document.getElementById('customThemeStudio');
    if (!studio) return;

    const hexRe = /^#[0-9a-fA-F]{6}$/;

    function handleColorChange(token, newColor) {
      if (!token || !newColor) return;
      const palette = (window.ThemeManager && window.ThemeManager.getCustomPalette()) || {};
      palette[token] = newColor;

      if (window.ThemeManager && typeof window.ThemeManager.saveCustomPalette === 'function') {
        window.ThemeManager.saveCustomPalette(palette);
      }
      updateHiddenFormFields(palette);
    }

    // Attach sync handlers for all inputs & pickers
    studio.querySelectorAll('input[data-token]').forEach((input) => {
      const token = input.getAttribute('data-token');
      if (input.type === 'color') {
        input.addEventListener('input', function () {
          const companion = document.getElementById(`ctrl_${token}`);
          if (companion) companion.value = this.value;
          handleColorChange(token, this.value);
        });
      } else if (input.type === 'text') {
        input.addEventListener('input', function () {
          let val = this.value.trim();
          if (val && !val.startsWith('#') && val.length === 6) {
            val = '#' + val;
            this.value = val;
          }
          if (hexRe.test(val)) {
            const picker = document.getElementById(`picker_${token}`);
            if (picker) picker.value = val;
            handleColorChange(token, val);
          }
        });
      }
    });

    // Reset button
    const btnReset = document.getElementById('btnResetCustomTheme');
    if (btnReset) {
      btnReset.addEventListener('click', function () {
        const defaults = (window.ThemeManager && window.ThemeManager.CUSTOM_THEME_DEFAULTS) || {};
        if (window.ThemeManager && typeof window.ThemeManager.saveCustomPalette === 'function') {
          window.ThemeManager.saveCustomPalette(defaults);
        }
        populateCustomStudioInputs(defaults);
        updateHiddenFormFields(defaults);
      });
    }

    // Quick custom preset buttons
    studio.querySelectorAll('.custom-quick-preset').forEach((btn) => {
      btn.addEventListener('click', function () {
        const presetKey = this.getAttribute('data-preset');
        const presetData = QUICK_CUSTOM_PRESETS[presetKey];
        if (presetData) {
          if (window.ThemeManager && typeof window.ThemeManager.saveCustomPalette === 'function') {
            window.ThemeManager.saveCustomPalette(presetData);
          }
          populateCustomStudioInputs(presetData);
          updateHiddenFormFields(presetData);
        }
      });
    });

    // Check URL hash or query param to auto-focus custom studio
    if (window.location.hash === '#custom-theme-studio' || window.location.search.includes('tab=custom')) {
      selectThemePreset('custom');
      setTimeout(() => {
        studio.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }, 200);
    }
  }

  function initLogoPreview() {
    const input = document.getElementById('logoInput');
    const preview = document.getElementById('logoPreviewImg');
    const previewContainer = document.getElementById('logoPreviewContainer');
    if (!input) return;

    input.addEventListener('change', function () {
      const file = this.files && this.files[0];
      if (file) {
        const reader = new FileReader();
        reader.onload = function (e) {
          if (preview) {
            preview.src = e.target.result;
          }
          if (previewContainer) {
            previewContainer.style.display = 'block';
          }
        };
        reader.readAsDataURL(file);
      }
    });
  }

  function initModuleToggles() {
    const selectAllBtn = document.getElementById('btnSelectAllModules');
    const deselectAllBtn = document.getElementById('btnDeselectAllModules');

    function updateCardState(checkbox) {
      const card = checkbox.closest('.module-card-item');
      if (card) {
        card.classList.toggle('checked', checkbox.checked);
      }
    }

    document.querySelectorAll('.module-card-item').forEach((card) => {
      const checkbox = card.querySelector('input[type="checkbox"]');
      if (!checkbox) return;

      card.addEventListener('click', function (e) {
        if (e.target.tagName.toLowerCase() === 'input' || e.target.closest('.switch')) {
          updateCardState(checkbox);
          return;
        }
        checkbox.checked = !checkbox.checked;
        updateCardState(checkbox);
      });

      checkbox.addEventListener('change', function () {
        updateCardState(checkbox);
      });

      updateCardState(checkbox);
    });

    if (selectAllBtn) {
      selectAllBtn.addEventListener('click', function () {
        document.querySelectorAll('.module-card-item input[type="checkbox"]').forEach((cb) => {
          cb.checked = true;
          updateCardState(cb);
        });
      });
    }

    if (deselectAllBtn) {
      deselectAllBtn.addEventListener('click', function () {
        document.querySelectorAll('.module-card-item input[type="checkbox"]').forEach((cb) => {
          cb.checked = false;
          updateCardState(cb);
        });
      });
    }
  }

  function initThemePresets() {
    const currentTheme =
      document.documentElement.getAttribute('data-theme-name') ||
      localStorage.getItem('saratex-theme-name') ||
      'default';

    document.querySelectorAll('.theme-preset-card').forEach((card) => {
      card.addEventListener('click', function () {
        const themeId = this.getAttribute('data-theme-id');
        if (themeId) selectThemePreset(themeId, true);
      });

      card.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          const themeId = this.getAttribute('data-theme-id');
          if (themeId) selectThemePreset(themeId, true);
        }
      });
    });

    selectThemePreset(currentTheme, false);
  }

  function init() {
    initThemePresets();
    initCustomStudio();
    initModuleToggles();
    initLogoPreview();
  }

  window.SettingsPageController = {
    syncToken: function (token, hex) {
      const picker = document.getElementById(`picker_${token}`);
      const text = document.getElementById(`ctrl_${token}`);
      if (picker) picker.value = hex;
      if (text) text.value = hex;
      const palette = (window.ThemeManager && window.ThemeManager.getCustomPalette()) || {};
      palette[token] = hex;
      updateHiddenFormFields(palette);
    }
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();

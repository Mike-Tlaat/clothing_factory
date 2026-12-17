/**
 * Sara Tex ERP - Professional Contextual Help System & App Bar Controller
 * Manages Drawer open/close transitions, instant search, keyboard shortcuts (F1/Esc/?),
 * responsive behavior, true fluid scrolling, and date formatting.
 */

(function () {
  "use strict";

  let helpDrawerEl = null;
  let helpBackdropEl = null;
  let isDrawerOpen = false;
  let currentHelpData = null;
  let allCollapsed = false;

  /* Detect Active Page Key from Pathname, Query Params, or DOM */
  function getActivePageKey() {
    const appBar = document.getElementById("mainAppBar");
    if (appBar && appBar.dataset.pageKey) {
      return appBar.dataset.pageKey;
    }
    if (document.body && document.body.dataset.pageKey) {
      return document.body.dataset.pageKey;
    }

    const path = window.location.pathname;
    const filename = path.substring(path.lastIndexOf("/") + 1) || "index.php";
    const cleanKey = filename.replace(/\.php$/i, "").toLowerCase();

    return cleanKey || "home";
  }

  /* Format Current Arabic Date for App Bar */
  function updateTodayDateDisplay() {
    const el = document.getElementById("appBarTodayDate");
    if (!el) return;

    try {
      const now = new Date();
      const options = {
        weekday: "long",
        year: "numeric",
        month: "long",
        day: "numeric",
      };
      el.textContent = now.toLocaleDateString("ar-EG", options);
    } catch (e) {
      const now = new Date();
      el.textContent = now.toISOString().split("T")[0];
    }
  }

  /* Ensure Help Drawer DOM Structure Exists */
  function ensureHelpDrawerDOM() {
    if (helpDrawerEl && helpBackdropEl) return;

    // Backdrop
    helpBackdropEl = document.createElement("div");
    helpBackdropEl.id = "appHelpBackdrop";
    helpBackdropEl.className = "help-drawer-backdrop no-print";
    helpBackdropEl.setAttribute("aria-hidden", "true");
    document.body.appendChild(helpBackdropEl);

    // Drawer Container
    helpDrawerEl = document.createElement("aside");
    helpDrawerEl.id = "appHelpDrawer";
    helpDrawerEl.className = "help-drawer no-print";
    helpDrawerEl.setAttribute("role", "dialog");
    helpDrawerEl.setAttribute("aria-modal", "true");
    helpDrawerEl.setAttribute("aria-label", "دليل وشرح الصفحة");

    helpDrawerEl.innerHTML = `
      <div class="help-drawer-header">
        <div class="help-drawer-header-top">
          <div class="help-drawer-title-wrap">
            <div class="help-drawer-icon" id="helpDrawerIcon">
              <i class="fas fa-question-circle"></i>
            </div>
            <div class="help-drawer-headings">
              <div class="help-drawer-tag" id="helpDrawerModule">
                <i class="fas fa-layer-group"></i> <span>دليل الاستخدام</span>
              </div>
              <h2 class="help-drawer-title" id="helpDrawerTitle">شرح الصفحة</h2>
            </div>
          </div>
          <button type="button" class="help-drawer-close-btn" id="helpDrawerCloseBtn" title="إغلاق الدليل (Esc)" aria-label="إغلاق الدليل">
            <i class="fas fa-times"></i>
          </button>
        </div>
        <div class="help-drawer-search-wrap">
          <i class="fas fa-search help-drawer-search-icon"></i>
          <input type="text" class="help-drawer-search-input" id="helpDrawerSearchInput" placeholder="ابحث في دليل الصفحة (حقول، أزرار، حسابات)..." autocomplete="off" />
        </div>
      </div>

      <div class="help-drawer-toolbar">
        <span id="helpDrawerSectionCount"><i class="fas fa-book-open"></i> تفاصيل ودليل الاستخدام الشامل</span>
        <button type="button" class="help-toggle-all-btn" id="helpToggleAllBtn">
          <i class="fas fa-expand-arrows-alt"></i> <span>توسيع الكل</span>
        </button>
      </div>

      <div class="help-drawer-body" id="helpDrawerBody" tabindex="0">
        <!-- Dynamically injected contextual help sections -->
      </div>

      <div class="help-drawer-footer">
        <span style="font-size: 0.82rem; color: var(--text-muted); font-weight: 600;"><kbd class="help-shortcut-badge">Esc</kbd> للإغلاق السريع</span>
        <button type="button" class="help-drawer-dismiss-btn" id="helpDrawerDismissBtn">
          <i class="fas fa-check"></i> <span>فهمت، إغلاق الدليل</span>
        </button>
      </div>
    `;

    document.body.appendChild(helpDrawerEl);

    // Event Listeners for Closing
    document.getElementById("helpDrawerCloseBtn").addEventListener("click", closeHelpDrawer);
    document.getElementById("helpDrawerDismissBtn").addEventListener("click", closeHelpDrawer);
    helpBackdropEl.addEventListener("click", closeHelpDrawer);

    // Search Input Listener
    const searchInput = document.getElementById("helpDrawerSearchInput");
    if (searchInput) {
      searchInput.addEventListener("input", function (e) {
        filterHelpContent(e.target.value.trim().toLowerCase());
      });
    }

    // Toggle All Button Listener
    const toggleAllBtn = document.getElementById("helpToggleAllBtn");
    if (toggleAllBtn) {
      toggleAllBtn.addEventListener("click", toggleAllSections);
    }

    // Direct Wheel Routing: Guarantees mouse wheel scroll works anywhere over the drawer
    helpDrawerEl.addEventListener(
      "wheel",
      function (e) {
        const bodyEl = document.getElementById("helpDrawerBody");
        if (!bodyEl) return;
        if (!bodyEl.contains(e.target) || e.target === bodyEl) {
          bodyEl.scrollTop += e.deltaY;
          e.preventDefault();
        }
      },
      { passive: false }
    );
  }

  /* Render Content for the Current Page */
  function renderHelpContent(data) {
    ensureHelpDrawerDOM();

    currentHelpData = data;
    const titleEl = document.getElementById("helpDrawerTitle");
    const moduleEl = document.getElementById("helpDrawerModule");
    const iconEl = document.getElementById("helpDrawerIcon");
    const bodyEl = document.getElementById("helpDrawerBody");

    if (titleEl) titleEl.textContent = data.title || "دليل الصفحة";
    if (moduleEl) moduleEl.innerHTML = `<i class="fas ${data.icon || 'fa-info-circle'}"></i> <span>${data.module || 'نظام المصنع'}</span>`;
    if (iconEl) iconEl.innerHTML = `<i class="fas ${data.icon || 'fa-question'}"></i>`;

    let html = "";

    // 1. Overview Section (Open by default)
    if (data.overview) {
      html += `
        <div class="help-section-card" data-section="overview">
          <div class="help-section-header">
            <div class="help-section-title-wrap">
              <div class="help-section-icon icon-overview"><i class="fas fa-info-circle"></i></div>
              <h3 class="help-section-title">1. نظرة عامة والغرض من الصفحة</h3>
            </div>
            <i class="fas fa-chevron-down help-section-caret"></i>
          </div>
          <div class="help-section-body">
            <p style="margin: 0; line-height: 1.8;">${data.overview}</p>
          </div>
        </div>
      `;
    }

    // 2. Step-by-Step Workflow (Open by default)
    if (data.workflow && data.workflow.length > 0) {
      let stepsHtml = "";
      data.workflow.forEach((step, idx) => {
        stepsHtml += `
          <li class="help-step-item">
            <div class="help-step-number">${idx + 1}</div>
            <div class="help-step-content">
              <div class="help-step-title">${step.title}</div>
              <div class="help-step-desc">${step.desc}</div>
            </div>
          </li>
        `;
      });

      html += `
        <div class="help-section-card" data-section="workflow">
          <div class="help-section-header">
            <div class="help-section-title-wrap">
              <div class="help-section-icon icon-workflow"><i class="fas fa-list-ol"></i></div>
              <h3 class="help-section-title">2. خطوات الاستخدام الفعلي خطوة بخطوة</h3>
            </div>
            <i class="fas fa-chevron-down help-section-caret"></i>
          </div>
          <div class="help-section-body">
            <ul class="help-step-list">
              ${stepsHtml}
            </ul>
          </div>
        </div>
      `;
    }

    // 3. Actions & Buttons (Collapsed by default for neatness)
    if (data.actions && data.actions.length > 0) {
      let actionsHtml = "";
      data.actions.forEach((act) => {
        actionsHtml += `
          <div class="help-action-item">
            <div class="help-action-badge"><i class="fas ${act.icon || 'fa-mouse-pointer'}"></i> ${act.name}</div>
            <div class="help-item-desc">${act.desc}</div>
            ${act.result ? `<div class="help-item-result"><i class="fas fa-arrow-circle-left"></i> النتيجة: ${act.result}</div>` : ""}
            ${act.condition ? `<div style="font-size: 0.82rem; color: var(--text-muted); font-weight: 600;"><i class="fas fa-shield-alt"></i> الشروط: ${act.condition}</div>` : ""}
          </div>
        `;
      });

      html += `
        <div class="help-section-card collapsed" data-section="actions">
          <div class="help-section-header">
            <div class="help-section-title-wrap">
              <div class="help-section-icon icon-actions"><i class="fas fa-mouse-pointer"></i></div>
              <h3 class="help-section-title">3. الأزرار والعمليات المتاحة في الصفحة</h3>
            </div>
            <i class="fas fa-chevron-down help-section-caret"></i>
          </div>
          <div class="help-section-body">
            <div class="help-action-list">
              ${actionsHtml}
            </div>
          </div>
        </div>
      `;
    }

    // 4. Fields & Columns (Collapsed by default)
    if (data.fields && data.fields.length > 0) {
      let fieldsHtml = "";
      data.fields.forEach((field) => {
        fieldsHtml += `
          <div class="help-field-item">
            <div class="help-field-name"><i class="fas fa-tag"></i> ${field.name}</div>
            <div class="help-item-desc">${field.desc}</div>
          </div>
        `;
      });

      html += `
        <div class="help-section-card collapsed" data-section="fields">
          <div class="help-section-header">
            <div class="help-section-title-wrap">
              <div class="help-section-icon icon-fields"><i class="fas fa-th-list"></i></div>
              <h3 class="help-section-title">4. شرح الحقول والأعمدة والبيانات</h3>
            </div>
            <i class="fas fa-chevron-down help-section-caret"></i>
          </div>
          <div class="help-section-body">
            <div class="help-field-list">
              ${fieldsHtml}
            </div>
          </div>
        </div>
      `;
    }

    // 5. Formulas & Math (Collapsed by default)
    if (data.formulas && data.formulas.length > 0) {
      let formulasHtml = "";
      data.formulas.forEach((formula) => {
        formulasHtml += `
          <div class="help-formula-box">
            <div class="help-formula-title"><i class="fas fa-calculator"></i> ${formula.title}</div>
            <div class="help-formula-code">${formula.code}</div>
            <div class="help-formula-explain">${formula.explain}</div>
          </div>
        `;
      });

      html += `
        <div class="help-section-card collapsed" data-section="formulas">
          <div class="help-section-header">
            <div class="help-section-title-wrap">
              <div class="help-section-icon icon-formulas"><i class="fas fa-calculator"></i></div>
              <h3 class="help-section-title">5. المعادلات الحسابية وطريقة احتساب الأرقام</h3>
            </div>
            <i class="fas fa-chevron-down help-section-caret"></i>
          </div>
          <div class="help-section-body">
            ${formulasHtml}
          </div>
        </div>
      `;
    }

    // 6. Alerts & Warnings (Collapsed by default)
    if (data.alerts && data.alerts.length > 0) {
      let alertsHtml = "";
      data.alerts.forEach((alert) => {
        alertsHtml += `
          <div class="help-alert-box">
            <i class="fas fa-exclamation-triangle" style="margin-left: 6px;"></i> ${alert}
          </div>
        `;
      });

      html += `
        <div class="help-section-card collapsed" data-section="alerts">
          <div class="help-section-header">
            <div class="help-section-title-wrap">
              <div class="help-section-icon icon-alerts"><i class="fas fa-shield-alt"></i></div>
              <h3 class="help-section-title">6. التنبيهات والشروط والقيود المهمة</h3>
            </div>
            <i class="fas fa-chevron-down help-section-caret"></i>
          </div>
          <div class="help-section-body">
            ${alertsHtml}
          </div>
        </div>
      `;
    }

    // 7. Pro Tips & FAQs (Collapsed by default)
    if (data.tips && data.tips.length > 0) {
      let tipsHtml = "<ul style='padding-right: 20px; margin: 0; line-height: 1.8;'>";
      data.tips.forEach((tip) => {
        tipsHtml += `<li style='margin-bottom: 8px;'>${tip}</li>`;
      });
      tipsHtml += "</ul>";

      html += `
        <div class="help-section-card collapsed" data-section="tips">
          <div class="help-section-header">
            <div class="help-section-title-wrap">
              <div class="help-section-icon icon-tips"><i class="fas fa-lightbulb"></i></div>
              <h3 class="help-section-title">7. نصائح وإرشادات لمنع الأخطاء</h3>
            </div>
            <i class="fas fa-chevron-down help-section-caret"></i>
          </div>
          <div class="help-section-body">
            ${tipsHtml}
          </div>
        </div>
      `;
    }

    bodyEl.innerHTML = html;

    // Reset scroll to top
    bodyEl.scrollTop = 0;

    // Reset search input
    const searchInput = document.getElementById("helpDrawerSearchInput");
    if (searchInput) searchInput.value = "";

    // Reset toggle all button
    allCollapsed = false;
    const toggleBtn = document.getElementById("helpToggleAllBtn");
    if (toggleBtn) {
      toggleBtn.innerHTML = `<i class="fas fa-expand-arrows-alt"></i> <span>توسيع الكل</span>`;
    }
  }

  /* Open Contextual Help Drawer */
  function openHelpDrawer() {
    ensureHelpDrawerDOM();

    const pageKey = getActivePageKey();
    const helpData = (window.__APP_GET_PAGE_HELP__ && typeof window.__APP_GET_PAGE_HELP__ === "function")
      ? window.__APP_GET_PAGE_HELP__(pageKey, window.location.pathname)
      : null;

    if (helpData) {
      renderHelpContent(helpData);
    }

    helpBackdropEl.classList.add("active");
    helpDrawerEl.classList.add("active");
    document.body.classList.add("help-drawer-open");
    isDrawerOpen = true;

    // Focus drawer body so scroll is immediately active
    const bodyEl = document.getElementById("helpDrawerBody");
    if (bodyEl) {
      bodyEl.scrollTop = 0;
      bodyEl.focus();
    }
  }

  /* Close Contextual Help Drawer */
  function closeHelpDrawer() {
    if (!helpDrawerEl || !helpBackdropEl) return;

    helpDrawerEl.classList.remove("active");
    helpBackdropEl.classList.remove("active");
    document.body.classList.remove("help-drawer-open");
    isDrawerOpen = false;
  }

  /* Filter Help Content Based on Search Query */
  function filterHelpContent(query) {
    const bodyEl = document.getElementById("helpDrawerBody");
    if (!bodyEl) return;

    const cards = bodyEl.querySelectorAll(".help-section-card");
    if (!query) {
      cards.forEach((card, index) => {
        card.style.display = "";
        // Keep overview and workflow expanded, collapse others
        if (index <= 1) {
          card.classList.remove("collapsed");
        } else {
          card.classList.add("collapsed");
        }
      });
      return;
    }

    let matchCount = 0;
    cards.forEach((card) => {
      const text = card.textContent.toLowerCase();
      if (text.includes(query)) {
        card.style.display = "";
        card.classList.remove("collapsed");
        matchCount++;
      } else {
        card.style.display = "none";
      }
    });

    let noResultEl = document.getElementById("helpNoResults");
    if (matchCount === 0) {
      if (!noResultEl) {
        noResultEl = document.createElement("div");
        noResultEl.id = "helpNoResults";
        noResultEl.style.cssText = "text-align: center; padding: 40px 15px; color: var(--text-muted); font-size: 0.95rem; font-weight: 600;";
        noResultEl.innerHTML = `<i class="fas fa-search" style="font-size: 2.2rem; margin-bottom: 12px; opacity: 0.5; display: block; color: var(--primary);"></i>لم يتم العثور على نتائج مطابقة لكلمة البحث في هذه الصفحة.`;
        bodyEl.appendChild(noResultEl);
      }
      noResultEl.style.display = "block";
    } else if (noResultEl) {
      noResultEl.style.display = "none";
    }
  }

  /* Toggle All Accordion Sections */
  function toggleAllSections() {
    const bodyEl = document.getElementById("helpDrawerBody");
    const toggleBtn = document.getElementById("helpToggleAllBtn");
    if (!bodyEl) return;

    const cards = bodyEl.querySelectorAll(".help-section-card");
    allCollapsed = !allCollapsed;

    cards.forEach((card) => {
      if (allCollapsed) {
        card.classList.add("collapsed");
      } else {
        card.classList.remove("collapsed");
      }
    });

    if (toggleBtn) {
      toggleBtn.innerHTML = allCollapsed
        ? `<i class="fas fa-expand-arrows-alt"></i> <span>توسيع الكل</span>`
        : `<i class="fas fa-compress-arrows-alt"></i> <span>طي الكل</span>`;
    }
  }

  /* Keyboard Shortcuts (F1, Esc, ?) */
  document.addEventListener("keydown", function (e) {
    if (e.key === "F1") {
      e.preventDefault();
      if (isDrawerOpen) {
        closeHelpDrawer();
      } else {
        openHelpDrawer();
      }
      return;
    }

    if (e.key === "Escape" && isDrawerOpen) {
      e.preventDefault();
      closeHelpDrawer();
      return;
    }

    // Trigger on '?' when outside inputs
    if (
      e.key === "?" &&
      !isDrawerOpen &&
      !["INPUT", "TEXTAREA", "SELECT"].includes((document.activeElement && document.activeElement.tagName) || "")
    ) {
      e.preventDefault();
      openHelpDrawer();
    }
  });

  /* Unified Document Event Delegation (Never misses clicks) */
  document.addEventListener("click", function (e) {
    // 1. Accordion Card Header Toggle
    const header = e.target.closest(".help-section-header");
    if (header) {
      e.preventDefault();
      const card = header.closest(".help-section-card");
      if (card) {
        card.classList.toggle("collapsed");
      }
      return;
    }

    // 2. Open Help Trigger
    const openBtn = e.target.closest("#appBarHelpBtn, [data-action='open-help']");
    if (openBtn) {
      e.preventDefault();
      openHelpDrawer();
      return;
    }

    // 3. Dark Mode Toggle inside App Bar
    const darkBtn = e.target.closest("#appBarDarkToggle");
    if (darkBtn) {
      e.preventDefault();
      const existingToggle = document.getElementById("darkModeToggle");
      if (existingToggle && existingToggle !== darkBtn) {
        existingToggle.click();
      } else if (window.__SARATEX_TOGGLE_DARK_MODE__) {
        window.__SARATEX_TOGGLE_DARK_MODE__();
      }
      return;
    }
  });

  /* Initialize App Bar Date Display */
  function initHelpSystem() {
    updateTodayDateDisplay();
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initHelpSystem);
  } else {
    initHelpSystem();
  }

  // Expose global methods
  window.openHelpDrawer = openHelpDrawer;
  window.closeHelpDrawer = closeHelpDrawer;
})();

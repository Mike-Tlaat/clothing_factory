/**
 * Sara Tex ERP - Core Application Engine
 * Handles SPA Routing, Date Enhancements, Button Role Classification,
 * Mobile Navigation Drawer & Dynamic DOM Observers.
 */

(function () {
  "use strict";

  const sidebar = document.querySelector(".sidebar");
  const content = document.getElementById("spa-content");
  const dateRegex =
    /(\d{4}-\d{2}-\d{2}(?:[\sT]\d{2}:\d{2}(?::\d{2})?)?|\d{2}\/\d{2}\/\d{4})/;
  const dateTextSelector =
    "td, span, p, li, strong, small, h1, h2, h3, h4, h5, h6";
  const dateInputSelector = 'input[type="date"], input[type="datetime-local"]';
  let queuedRoots = new Set();
  let queueScheduled = false;
  let currentSpaController = null;

  const arWeekdays = [
    "الأحد",
    "الاثنين",
    "الثلاثاء",
    "الأربعاء",
    "الخميس",
    "الجمعة",
    "السبت",
  ];

  /* =========================================================================
     1. Date Parsing & Enhancement Helpers
     ========================================================================= */
  function parseDateValue(rawValue) {
    if (!rawValue) return null;
    const value = String(rawValue).trim();
    let match = value.match(
      /^(\d{4})-(\d{2})-(\d{2})(?:[\sT](\d{2}):(\d{2})(?::(\d{2}))?)?/,
    );
    if (match) {
      const year = Number(match[1]);
      const month = Number(match[2]) - 1;
      const day = Number(match[3]);
      const hour = Number(match[4] || 0);
      const minute = Number(match[5] || 0);
      const second = Number(match[6] || 0);
      const dateObj = new Date(year, month, day, hour, minute, second);
      if (!Number.isNaN(dateObj.getTime())) return dateObj;
    }

    match = value.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
    if (match) {
      const day = Number(match[1]);
      const month = Number(match[2]) - 1;
      const year = Number(match[3]);
      const dateObj = new Date(year, month, day);
      if (!Number.isNaN(dateObj.getTime())) return dateObj;
    }

    return null;
  }

  function getDayName(rawDate) {
    const d = parseDateValue(rawDate);
    if (!d) return "";
    return arWeekdays[d.getDay()] || "";
  }

  function attachDateInputHelper(input) {
    if (!input || input.dataset.dayHelperReady === "1") return;
    const helper = document.createElement("div");
    helper.className = "date-input-helper";
    helper.setAttribute("aria-live", "polite");

    const updateHelper = () => {
      const dayName = getDayName(input.value);
      helper.textContent = dayName ? "اليوم: " + dayName : "";
    };

    input.insertAdjacentElement("afterend", helper);
    input.addEventListener("change", updateHelper);
    input.addEventListener("input", updateHelper);
    updateHelper();

    input.dataset.dayHelperReady = "1";
  }

  function formatRawTimestampText(rawText) {
    if (!rawText || typeof rawText !== "string") return rawText;
    let trimmed = rawText.trim();

    // 1. Match full date and time: YYYY-MM-DD HH:MM:SS or YYYY-MM-DDTHH:MM(:SS) or YYYY-MM-DD HH:MM
    const match = trimmed.match(
      /^(\d{4}-\d{2}-\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?$/,
    );
    if (match) {
      const datePart = match[1];
      const hours = parseInt(match[2], 10);
      const minutes = match[3];
      const seconds = match[4] ? parseInt(match[4], 10) : 0;

      // If time is midnight 00:00(:00), strip it completely (e.g. 2026-10-11 00:00:00 -> 2026-10-11)
      if (hours === 0 && parseInt(minutes, 10) === 0 && seconds === 0) {
        return datePart;
      }

      // Convert to 12-hour AM/PM matching daily expenses: YYYY-MM-DD - hh:mm AM/PM
      const period = hours >= 12 ? "PM" : "AM";
      const h12 = hours % 12 || 12;
      const formattedHour = String(h12).padStart(2, "0");
      return `${datePart} - ${formattedHour}:${minutes} ${period}`;
    }

    // 2. Strip raw 00:00:00 if present at the end of a date string
    if (/^\d{4}-\d{2}-\d{2}\s+00:00:00$/.test(trimmed)) {
      return trimmed.replace(/\s+00:00:00$/, "");
    }
    // 3. Strip false 12:00 AM if converted from 00:00:00
    if (/^(\d{4}-\d{2}-\d{2})(?:\s*-\s*|\s+)12:00(?::00)?\s*AM$/i.test(trimmed)) {
      return trimmed.replace(/(?:\s*-\s*|\s+)12:00(?::00)?\s*AM$/i, "");
    }

    return trimmed;
  }

  function processDateElement(el) {
    if (!el || el.dataset.dayBadgeReady === "1") return;
    if (el.children.length > 0) return;
    const text = (el.textContent || "").trim();
    if (text.length < 8 || text.length > 38) return;
    if (!/[0-9]/.test(text)) return;

    const match = text.match(dateRegex);
    if (!match) return;

    const dayName = getDayName(match[1]);
    if (!dayName) return;

    // Sanitize and format any raw timestamps like 00:00:00 or 14:30:00
    const formatted = formatRawTimestampText(text);
    if (formatted !== text) {
      el.textContent = formatted;
    }

    el.dataset.dayBadgeReady = "1";
    const badge = document.createElement("span");
    badge.className = "day-badge";
    badge.textContent = dayName;
    el.appendChild(badge);
  }

  function processRootForDates(root) {
    if (!root) return;
    const scope = root.nodeType === Node.ELEMENT_NODE ? root : document;

    if (scope.matches && scope.matches(dateTextSelector)) {
      processDateElement(scope);
    }

    scope.querySelectorAll(dateTextSelector).forEach(processDateElement);
    scope
      .querySelectorAll(dateInputSelector)
      .forEach((input) => attachDateInputHelper(input));
  }

  function flushQueuedRoots() {
    queueScheduled = false;
    const roots = Array.from(queuedRoots);
    queuedRoots.clear();
    roots.forEach((root) => processRootForDates(root));
  }

  function queueDateEnhancement(root) {
    queuedRoots.add(root || document);
    if (queueScheduled) return;

    queueScheduled = true;
    if (window.requestIdleCallback) {
      window.requestIdleCallback(flushQueuedRoots, { timeout: 120 });
    } else {
      window.requestAnimationFrame(flushQueuedRoots);
    }
  }

  function runGlobalDateEnhancements(root) {
    queueDateEnhancement(root || document);
  }

  runGlobalDateEnhancements(document);

  /* =========================================================================
     2. Button Role Auto-Classification
     ========================================================================= */
  const ROLE_RULES = [
    {
      cls: "role-danger",
      text: /(حذف|إلغاء|حذفها|Delete|Cancel)/i,
      icon: /(fa-trash|fa-times|fa-ban)/,
    },
    {
      cls: "role-edit",
      text: /(تعديل|تحديث السعر|تحرير|Edit)/i,
      icon: /(fa-edit|fa-pen)/,
    },
    { cls: "role-save", text: /(حفظ|تسجيل|Save)/i, icon: /(fa-save)/ },
    { cls: "role-add", text: /(إضاف|Add)/i, icon: /(fa-plus)/ },
  ];

  function classifyButtons(root) {
    const scope = root && root.nodeType === Node.ELEMENT_NODE ? root : document;
    const candidates =
      scope.matches && scope.matches('.btn, button, input[type="submit"]')
        ? [scope]
        : Array.from(
            scope.querySelectorAll('.btn, button, input[type="submit"]'),
          );

    candidates.forEach((btn) => {
      if (btn.dataset.roleDone === "1") return;
      if (
        btn.classList.contains("btn-danger") ||
        btn.classList.contains("role-danger") ||
        btn.classList.contains("role-edit") ||
        btn.classList.contains("role-save") ||
        btn.classList.contains("role-add") ||
        btn.classList.contains("dark-toggle-btn") ||
        btn.classList.contains("theme-picker-btn") ||
        btn.classList.contains("hamburger")
      ) {
        btn.dataset.roleDone = "1";
        return;
      }

      const text = (btn.textContent || btn.value || "").trim();
      const html = btn.innerHTML || "";
      for (const rule of ROLE_RULES) {
        if (rule.text.test(text) || rule.icon.test(html)) {
          btn.classList.add(rule.cls);
          break;
        }
      }
      btn.dataset.roleDone = "1";
    });
  }

  classifyButtons(document);

  /* =========================================================================
     3. Unified Enterprise Confirmation Dialog Modal System
     ========================================================================= */
  let confirmResolve = null;
  let confirmPreviousFocus = null;
  let confirmPreviousOverflow = "";

  function ensureConfirmModal() {
    let modal = document.getElementById("appConfirmModal");
    if (modal) return modal;

    modal = document.createElement("div");
    modal.id = "appConfirmModal";
    modal.className = "app-confirm-modal";
    modal.setAttribute("role", "dialog");
    modal.setAttribute("aria-modal", "true");
    modal.setAttribute("aria-labelledby", "confirmModalTitle");
    modal.setAttribute("aria-describedby", "confirmModalMessage");

    modal.innerHTML = `
      <div class="confirm-modal-backdrop" id="confirmModalBackdrop"></div>
      <div class="confirm-modal-dialog">
        <div class="confirm-modal-icon danger" id="confirmModalIcon">
          <i class="fas fa-trash-alt"></i>
        </div>
        <h3 class="confirm-modal-title" id="confirmModalTitle">تأكيد الإجراء</h3>
        <p class="confirm-modal-message" id="confirmModalMessage">هل أنت متأكد من تنفيذ هذا الإجراء؟ لا يمكن التراجع عنه.</p>
        <div class="confirm-modal-actions">
          <button type="button" class="btn btn-secondary confirm-btn-cancel" id="confirmModalBtnCancel">
            <i class="fas fa-times"></i> إلغاء
          </button>
          <button type="button" class="btn btn-danger confirm-btn-action" id="confirmModalBtnConfirm">
            <i class="fas fa-trash-alt"></i> تأكيد الحذف
          </button>
        </div>
      </div>
    `;

    document.body.appendChild(modal);

    const closeDialog = (result) => {
      modal.classList.remove("open");
      document.body.classList.remove("confirm-dialog-open");
      document.body.style.overflow = confirmPreviousOverflow;
      if (
        confirmPreviousFocus &&
        typeof confirmPreviousFocus.focus === "function"
      ) {
        confirmPreviousFocus.focus({ preventScroll: true });
      }
      confirmPreviousFocus = null;
      if (typeof confirmResolve === "function") {
        const resolve = confirmResolve;
        confirmResolve = null;
        resolve(result);
      }
    };

    document
      .getElementById("confirmModalBtnCancel")
      .addEventListener("click", (e) => {
        e.preventDefault();
        e.stopPropagation();
        closeDialog(false);
      });
    document
      .getElementById("confirmModalBackdrop")
      .addEventListener("click", (e) => {
        e.preventDefault();
        e.stopPropagation();
        closeDialog(false);
      });
    document
      .getElementById("confirmModalBtnConfirm")
      .addEventListener("click", (e) => {
        e.preventDefault();
        e.stopPropagation();
        closeDialog(true);
      });

    document.addEventListener("keydown", (e) => {
      if (!modal.classList.contains("open")) return;
      if (e.key === "Escape") {
        e.preventDefault();
        closeDialog(false);
      } else if (e.key === "Tab") {
        const focusable = [
          document.getElementById("confirmModalBtnCancel"),
          document.getElementById("confirmModalBtnConfirm"),
        ].filter((element) => element && !element.disabled);
        if (focusable.length === 0) return;
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (e.shiftKey && document.activeElement === first) {
          e.preventDefault();
          last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
          e.preventDefault();
          first.focus();
        }
      } else if (
        e.key === "Enter" &&
        modal.classList.contains("open")
      ) {
        if (document.activeElement === document.getElementById("confirmModalBtnCancel")) {
          e.preventDefault();
          closeDialog(false);
        } else {
          e.preventDefault();
          closeDialog(true);
        }
      }
    });

    return modal;
  }

  function showConfirmDialog(options) {
    const opts = Object.assign(
      {
        title: "تأكيد الحذف",
        message: "هل أنت متأكد من تنفيذ هذا الإجراء؟ لا يمكن التراجع عنه.",
        type: "danger",
        confirmText: "تأكيد الحذف",
        confirmIcon: "fa-trash-alt",
        cancelText: "إلغاء",
        alertOnly: false,
      },
      typeof options === "string" ? { message: options } : options || {},
    );

    const modal = ensureConfirmModal();
    const titleEl = document.getElementById("confirmModalTitle");
    const msgEl = document.getElementById("confirmModalMessage");
    const iconEl = document.getElementById("confirmModalIcon");
    const confirmBtn = document.getElementById("confirmModalBtnConfirm");
    const cancelBtn = document.getElementById("confirmModalBtnCancel");

    if (titleEl) titleEl.textContent = opts.title;
    if (msgEl) msgEl.textContent = opts.message;

    if (iconEl) {
      iconEl.className = "confirm-modal-icon " + (opts.type || "danger");
      const iconClass =
        opts.type === "warning"
          ? "fa-exclamation-triangle"
          : opts.type === "info"
            ? "fa-info-circle"
            : opts.type === "success"
              ? "fa-check-circle"
              : "fa-trash-alt";
      iconEl.innerHTML = `<i class="fas ${opts.confirmIcon || iconClass}"></i>`;
    }

    if (confirmBtn) {
      confirmBtn.className =
        "btn confirm-btn-action " +
        (opts.type === "danger"
          ? "btn-danger"
          : opts.type === "warning"
            ? "btn-warning"
            : opts.type === "success"
              ? "btn-success"
              : "btn-primary");
      confirmBtn.innerHTML = `<i class="fas ${opts.confirmIcon || "fa-check"}"></i> ${opts.confirmText}`;
    }

    if (cancelBtn) {
      if (opts.alertOnly || opts.cancelText === false || opts.cancelText === null) {
        cancelBtn.style.display = "none";
      } else {
        cancelBtn.style.display = "";
        cancelBtn.innerHTML = `<i class="fas fa-times"></i> ${opts.cancelText}`;
      }
    }

    if (typeof confirmResolve === "function") {
      confirmResolve(false);
      confirmResolve = null;
    }
    confirmPreviousFocus = document.activeElement;
    confirmPreviousOverflow = document.body.style.overflow;
    document.body.classList.add("confirm-dialog-open");
    document.body.style.overflow = "hidden";
    modal.classList.add("open");
    if (confirmBtn) confirmBtn.focus();

    return new Promise((resolve) => {
      confirmResolve = resolve;
    });
  }

  function showAlertDialog(options) {
    const defaultOpts = {
      title: "تنبيه",
      message: "يجب الإبقاء على صنف واحد على الأقل في الفاتورة.",
      type: "warning",
      confirmText: "حسناً",
      confirmIcon: "fa-check",
      alertOnly: true,
      cancelText: false,
    };
    const opts =
      typeof options === "string"
        ? Object.assign({}, defaultOpts, { message: options })
        : Object.assign({}, defaultOpts, options || {});
    opts.alertOnly = true;
    opts.cancelText = false;
    if (!opts.title) opts.title = "تنبيه";
    if (!opts.confirmText) opts.confirmText = "حسناً";
    if (!opts.confirmIcon) opts.confirmIcon = "fa-check";
    return showConfirmDialog(opts);
  }

  window.showConfirmDialog = showConfirmDialog;
  window.showAlertDialog = showAlertDialog;
  window.showAlertModal = showAlertDialog;
  window.showAppAlert = showAlertDialog;

  // Override native browser alert with professional in-app modal
  try {
    const originalAlert = window.alert;
    window.__nativeAlert = originalAlert;
    window.alert = function (message) {
      if (message !== undefined && message !== null) {
        showAlertDialog({
          title: "تنبيه",
          message: String(message),
          type: "warning",
          confirmText: "حسناً",
          confirmIcon: "fa-check",
        });
      }
    };
  } catch (err) {}

  /* =========================================================================
     Enterprise Auto-Confirmation Modal Detection System (Delete, Update, Edit)
     ========================================================================= */

  /* Determine if an element represents a genuine DELETE/destructive action */
  function isDeleteTrigger(el) {
    if (!el || !(el instanceof Element)) return false;
    if (el.closest("#appConfirmModal")) return false;

    // Exclude client-side dynamic form builder row removal buttons (e.g. invoice items, dynamic fields)
    if (
      el.classList.contains("remove-item") ||
      el.classList.contains("remove-row") ||
      el.classList.contains("btn-remove-row") ||
      el.classList.contains("item-remove") ||
      el.closest(".item-row-header")
    ) {
      return false;
    }

    // Check texts, title, aria-label, and name
    const text = (el.textContent || el.value || "").trim();
    const title = el.getAttribute("title") || "";
    const aria = el.getAttribute("aria-label") || "";
    const name = (el.name || el.getAttribute("name") || "").trim();
    const onclick = el.getAttribute("onclick") || "";

    // 1. Explicit cancellation / close / back buttons must NEVER trigger delete
    if (
      /^(إلغاء|رجوع|اغلاق|إغلاق|close|cancel|back)$/i.test(text) ||
      /^(إلغاء|رجوع|اغلاق|إغلاق|close|cancel|back)$/i.test(title) ||
      /^(إلغاء|رجوع|اغلاق|إغلاق|close|cancel|back)$/i.test(aria)
    ) {
      if (!el.querySelector(".fa-trash, .fa-trash-alt, .fa-trash-can")) {
        return false;
      }
    }
    if (el.querySelector(".fa-times, .fa-xmark, .fa-ban, .fa-undo") && !el.querySelector(".fa-trash, .fa-trash-alt, .fa-trash-can")) {
      return false;
    }

    // 2. Add / Save / Edit / Update / Print / Search / View actions must NEVER trigger delete
    const hasAddOrSaveOrEditKeyword = /(?:حفظ|إضافة|اضافة|تعديل|تحديث|طباعة|بحث|استيراد|تصدير|عرض|تفاصيل|كشف|تقرير|معاينة|بيانات|save|add|insert|edit|update|print|search|export|import|view|detail)/i;
    
    // Genuine delete keywords: strictly distinguish "مسح" (wipe/delete) from "مسحوبات / مسحوب" (withdrawals)
    const checkDeleteKeyword = (str) => {
      if (!str || typeof str !== "string") return false;
      // Strip financial withdrawals ("مسحوبات", "مسحوب", "المسحوبات", "مسحوبة", "مسحوبي") so they don't falsely match "مسح"
      const cleaned = str.replace(/ال?مسحوب(?:ات|ة|ين|ي|ان)?/gi, " ");
      return /(?:حذف|إزالة|(?:^|[^\u0621-\u064A])مسح(?![^\u0621-\u064A])|delete|destroy|remove)/i.test(cleaned);
    };

    // If text, name, or title has edit/update/save/add/view keyword and does NOT have delete keyword:
    if (hasAddOrSaveOrEditKeyword.test(text) && !checkDeleteKeyword(text)) return false;
    if (hasAddOrSaveOrEditKeyword.test(name) && !checkDeleteKeyword(name)) return false;
    if (hasAddOrSaveOrEditKeyword.test(title) && !checkDeleteKeyword(title)) return false;

    // If element contains edit/save/pencil icon and does NOT contain trash icon:
    if (el.querySelector(".fa-edit, .fa-pencil, .fa-pencil-alt, .fa-save, .fa-plus") && !el.querySelector(".fa-trash, .fa-trash-alt, .fa-trash-can")) {
      return false;
    }

    // Toggle/tab buttons (e.g. toggleEditForm, showSection) must NEVER trigger delete:
    if (/toggle/i.test(onclick) || /showSection/i.test(onclick)) return false;

    // Regular navigation links (<a>) pointing to normal view/report pages must NEVER be treated as delete
    if (el.tagName === "A") {
      const href = el.getAttribute("href") || "";
      const isDeleteUrl = href && !href.startsWith("#") && !href.startsWith("javascript:") &&
        /(?:delete_[a-z0-9_]+\.php|[a-z0-9_]+_delete\.php|[?&]delete(?:_id)?=|[?&]action=delete)/i.test(href);
      const hasTrashIcon = !!el.querySelector(".fa-trash, .fa-trash-alt, .fa-trash-can, .fa-user-slash");
      const hasDeleteClass = el.classList.contains("btn-delete") || el.classList.contains("delete-btn") || el.classList.contains("delete-single-btn");
      const hasExplicitDeleteAction = el.getAttribute("data-action") === "delete";
      const confirmMsg = el.getAttribute("data-confirm") || "";
      const hasDeleteConfirm = confirmMsg && checkDeleteKeyword(confirmMsg);

      // If this <a> link has no delete URL, no trash icon, no delete class, no delete action/confirm, it is strictly a navigation link!
      if (!isDeleteUrl && !hasTrashIcon && !hasDeleteClass && !hasExplicitDeleteAction && !hasDeleteConfirm) {
        return false;
      }
    }

    // 3. Explicit data-action="delete"
    if (el.getAttribute("data-action") === "delete") return true;

    // Explicit data-confirm containing delete keyword
    const confirmMsg = el.getAttribute("data-confirm") || "";
    if (confirmMsg && checkDeleteKeyword(confirmMsg)) return true;

    // 4. Dedicated delete class names (only if not an edit/add/save button)
    if (
      el.classList.contains("btn-delete") ||
      el.classList.contains("delete-btn") ||
      el.classList.contains("delete-single-btn") ||
      (el.classList.contains("delete") && !el.classList.contains("form-control"))
    ) {
      if (!hasAddOrSaveOrEditKeyword.test(text) && !hasAddOrSaveOrEditKeyword.test(name)) {
        return true;
      }
    }

    // 5. Name or id attribute specifically matching delete
    if (name && /(?:^|_)delete(?:_|$)|destroy/i.test(name)) return true;
    if (el.id && /(?:^|_)delete(?:_|$)|destroy/i.test(el.id)) return true;

    // 6. Trash icons inside (unless inside an add/save/edit button)
    if (el.querySelector(".fa-trash, .fa-trash-alt, .fa-trash-can, .fa-user-slash")) {
      return true;
    }

    // 7. Title or aria-label containing delete
    if (checkDeleteKeyword(title) || checkDeleteKeyword(aria)) {
      return true;
    }

    // 8. Text content specifically indicating deletion
    if (text.length > 0 && text.length <= 60 && checkDeleteKeyword(text)) {
      return true;
    }

    // 9. Links specifically pointing to delete scripts
    if (el.tagName === "A") {
      const href = el.getAttribute("href") || "";
      if (href && !href.startsWith("#") && !href.startsWith("javascript:")) {
        if (/(?:delete_[a-z0-9_]+\.php|[a-z0-9_]+_delete\.php|[?&]delete(?:_id)?=|[?&]action=delete)/i.test(href)) {
          return true;
        }
      }
    }

    // 10. Delete form: ONLY if form action explicitly targets a delete script!
    if (el.tagName === "FORM") {
      const action = el.getAttribute("action") || "";
      if (/(?:delete_[a-z0-9_]+\.php|[a-z0-9_]+_delete\.php|[?&]delete)/i.test(action)) {
        return true;
      }
      // Never classify a whole form as delete just because it has child buttons/inputs.
    }

    return false;
  }

  /* Determine if an element represents an EDIT/UPDATE submission */
  function isEditSubmitTrigger(el, form) {
    if (!el && !form) return false;

    // Explicit links (<a>) are navigation to edit pages, NEVER an edit submission!
    if (el && el.tagName === "A") return false;

    // Inside the confirmation modal
    if ((el && el.closest("#appConfirmModal")) || (form && form.closest("#appConfirmModal"))) {
      return false;
    }

    // Toggle/display buttons (e.g. onclick="toggleEditForm(...)") are NEVER an edit submission!
    const onclick = (el && el.getAttribute("onclick")) || "";
    if (/toggle|show|open|display/i.test(onclick)) return false;

    // Must be a submit button or from a form submission
    if (el) {
      if (el.tagName === "BUTTON" && el.type && el.type !== "submit") return false;
      if (el.tagName === "INPUT" && el.type && el.type !== "submit") return false;
    }

    const text = ((el && (el.textContent || el.value)) || "").trim();
    const title = (el && el.getAttribute("title")) || "";
    const aria = (el && el.getAttribute("aria-label")) || "";
    const name = ((el && (el.name || el.getAttribute("name"))) || "").trim();

    // Cancellation / back / close / print / search must NEVER trigger edit confirmation
    if (
      /^(إلغاء|رجوع|اغلاق|إغلاق|close|cancel|back|طباعة|print|بحث|search)$/i.test(text) ||
      /^(إلغاء|رجوع|اغلاق|إغلاق|close|cancel|back|طباعة|print|بحث|search)$/i.test(title) ||
      /^(إلغاء|رجوع|اغلاق|إغلاق|close|cancel|back|طباعة|print|بحث|search)$/i.test(aria)
    ) {
      return false;
    }

    // Date Filter / Refresh buttons (e.g. تحديث الفترة، تحديث الحساب، تحديث العرض) must NEVER trigger edit confirmation!
    if (/(?:تحديث الفترة|تحديث الحساب|تحديث العرض|إعادة احتساب|تحديث النتائج)/i.test(text)) {
      return false;
    }
    const method = ((form && form.method) || "post").toLowerCase();
    if (method === "get") return false;

    // Delete actions must NEVER trigger edit (handled by isDeleteTrigger)
    if (el && isDeleteTrigger(el)) {
      return false;
    }

    // 1. Explicit data-action="edit" or "update"
    if (el && (el.getAttribute("data-action") === "edit" || el.getAttribute("data-action") === "update")) return true;
    if (form && (form.getAttribute("data-action") === "edit" || form.getAttribute("data-action") === "update")) return true;

    // 2. Name or ID explicitly matching edit / update
    if (name && /(?:^|_)update(?:_|$)|(?:^|_)edit(?:_|$)/i.test(name)) return true;
    if (el && el.id && /(?:^|_)update(?:_|$)|(?:^|_)edit(?:_|$)/i.test(el.id)) return true;

    // 3. Text content specifically indicating update / save modifications
    if (/(?:حفظ التعديل|حفظ التعديلات|تعديل البيانات|تحديث البيانات|تحديث السعر|تعديل السجل|حفظ وتطبيق الأسعار)/i.test(text)) {
      return true;
    }

    // 4. Edit page URL or Form Action
    const currentPath = window.location.pathname.toLowerCase();
    const currentSearch = window.location.search.toLowerCase();
    const formAction = ((form && form.getAttribute("action")) || "").toLowerCase();

    const isEditScript =
      currentPath.includes("_edit.php") ||
      currentPath.includes("edit_") ||
      currentSearch.includes("?edit=") ||
      currentSearch.includes("&edit=") ||
      currentSearch.includes("action=edit") ||
      formAction.includes("_edit.php") ||
      formAction.includes("edit_");

    if (isEditScript) {
      if (method === "post") {
        if (!/(?:إضافة|اضافة|delete|حذف)/i.test(text)) {
          return true;
        }
      }
    }

    // 5. Inside an inline edit form container (e.g. <div class="edit-form"> or [id*="edit-"])
    const editContainer = el && el.closest(".edit-form, [id*='-edit-'], [id*='edit_form']");
    if (editContainer && method === "post") {
      if (/(?:حفظ|تعديل|تحديث|save)/i.test(text) && !/(?:إلغاء|حذف)/i.test(text)) {
        return true;
      }
    }

    return false;
  }

  /* Determine if an element represents an ADD/INSERT submission */
  function isAddSubmitTrigger(el, form) {
    if (!el && !form) return false;

    // Explicit links (<a>) are navigation to add pages, NEVER an add submission!
    if (el && el.tagName === "A") return false;

    // Inside the confirmation modal
    if ((el && el.closest("#appConfirmModal")) || (form && form.closest("#appConfirmModal"))) {
      return false;
    }

    // Must be a submit button or from a form submission
    if (el) {
      if (el.tagName === "BUTTON" && el.type && el.type !== "submit") return false;
      if (el.tagName === "INPUT" && el.type && el.type !== "submit") return false;
    }

    const text = ((el && (el.textContent || el.value)) || "").trim();
    const title = (el && el.getAttribute("title")) || "";
    const aria = (el && el.getAttribute("aria-label")) || "";
    const name = ((el && (el.name || el.getAttribute("name"))) || "").trim();

    // Cancellation / back / close / print / search
    if (
      /^(إلغاء|رجوع|اغلاق|إغلاق|close|cancel|back|طباعة|print|بحث|search)$/i.test(text) ||
      /^(إلغاء|رجوع|اغلاق|إغلاق|close|cancel|back|طباعة|print|بحث|search)$/i.test(title) ||
      /^(إلغاء|رجوع|اغلاق|إغلاق|close|cancel|back|طباعة|print|بحث|search)$/i.test(aria)
    ) {
      return false;
    }

    // Date Filter / Refresh buttons are NOT add submissions
    if (/(?:تحديث الفترة|تحديث الحساب|تحديث العرض|إعادة احتساب|تحديث النتائج)/i.test(text)) {
      return false;
    }
    const method = ((form && form.method) || "post").toLowerCase();
    if (method === "get") return false;

    // Delete and Edit actions are excluded
    if (el && isDeleteTrigger(el)) return false;
    if (isEditSubmitTrigger(el, form)) return false;

    // 1. Explicit data-action="add" or "create"
    if (el && (el.getAttribute("data-action") === "add" || el.getAttribute("data-action") === "create")) return true;
    if (form && (form.getAttribute("data-action") === "add" || form.getAttribute("data-action") === "create")) return true;

    // 2. Name or ID explicitly matching add / create / insert
    if (name && /(?:^|_)add(?:_|$)|(?:^|_)insert(?:_|$)|(?:^|_)create(?:_|$)/i.test(name)) return true;
    if (el && el.id && /(?:^|_)add(?:_|$)|(?:^|_)insert(?:_|$)|(?:^|_)create(?:_|$)/i.test(el.id)) return true;

    // 3. Form contains hidden input for add (e.g. <input type="hidden" name="add_advance">)
    if (form && form.querySelector('input[type="hidden"][name*="add"], input[type="hidden"][name*="insert"], input[type="hidden"][name*="create"]')) {
      return true;
    }

    // 4. Text content specifically indicating addition or recording
    if (/(?:إضافة|اضافة|تسجيل جديد|إضافة جديد|تسجيل الحركة|تسجيل السلفة|تسجيل المصروف|حفظ الخروج|حفظ السُلفة|حفظ السلفة|add|insert|create)/i.test(text)) {
      return true;
    }

    // 5. Add page URL or Form Action
    const currentPath = window.location.pathname.toLowerCase();
    const currentSearch = window.location.search.toLowerCase();
    const formAction = ((form && form.getAttribute("action")) || "").toLowerCase();

    const isAddScript =
      currentPath.includes("_add.php") ||
      currentPath.includes("add_") ||
      currentSearch.includes("?add=") ||
      currentSearch.includes("&add=") ||
      currentSearch.includes("action=add") ||
      formAction.includes("_add.php") ||
      formAction.includes("add_");

    if (isAddScript) {
      if (method === "post") {
        return true;
      }
    }

    // 6. Any POST form submission with save/record button that isn't edit or delete
    if (method === "post" && /(?:حفظ|تسجيل|save)/i.test(text)) {
      return true;
    }

    return false;
  }

  /* Global normalizer to upgrade legacy inline confirm attributes to unified modal system */
  function normalizeConfirmElements(root) {
    const scope = root && root.nodeType === Node.ELEMENT_NODE ? root : document;

    const onclickEls = [];
    if (scope.matches && scope.matches('[onclick*="confirm"]')) {
      onclickEls.push(scope);
    }
    onclickEls.push(...scope.querySelectorAll('[onclick*="confirm"]'));
    onclickEls.forEach((el) => {
      const onclickAttr = el.getAttribute("onclick") || "";
      const match = onclickAttr.match(/confirm\s*\(\s*(['"`])([\s\S]*?)\1\s*\)/);
      if (match) {
        let msg = match[2].trim();
        msg = msg.replace(/\\n/g, " ").replace(/\s+/g, " ");
        el.setAttribute("data-confirm", msg);
        el.removeAttribute("onclick");
        el.onclick = null;
      }
    });

    const onsubmitForms = [];
    if (scope.matches && scope.matches('form[onsubmit*="confirm"]')) {
      onsubmitForms.push(scope);
    }
    onsubmitForms.push(...scope.querySelectorAll('form[onsubmit*="confirm"]'));
    onsubmitForms.forEach((form) => {
      const onsubmitAttr = form.getAttribute("onsubmit") || "";
      const match = onsubmitAttr.match(/confirm\s*\(\s*(['"`])([\s\S]*?)\1\s*\)/);
      if (match) {
        let msg = match[2].trim();
        msg = msg.replace(/\\n/g, " ").replace(/\s+/g, " ");
        form.setAttribute("data-confirm", msg);
        form.removeAttribute("onsubmit");
        form.onsubmit = null;
      }
    });
  }

  normalizeConfirmElements(document);

  // Observe dynamically inserted elements to automatically normalize confirm attributes
  if (typeof MutationObserver !== "undefined") {
    const confirmDomObserver = new MutationObserver((mutations) => {
      for (const m of mutations) {
        for (const node of m.addedNodes) {
          if (node.nodeType === Node.ELEMENT_NODE) {
            normalizeConfirmElements(node);
          }
        }
      }
    });
    confirmDomObserver.observe(document.body || document.documentElement, {
      childList: true,
      subtree: true,
    });
  }

  /* Track the last clicked submit button inside any form */
  let activeFormSubmitter = null;
  document.addEventListener(
    "click",
    function (e) {
      const btn = e.target.closest("button, input[type='submit'], input[type='image']");
      if (btn && btn.form) {
        activeFormSubmitter = btn;
      }
    },
    true
  );

  /* Unified Click Interceptor for Delete, Edit, and Explicit Confirmations */
  document.addEventListener(
    "click",
    async function (e) {
      const trigger = e.target.closest("a, button, [role='button'], input[type='button'], input[type='submit']");
      if (!trigger) return;

      // Never intercept inside the confirm modal itself
      if (trigger.closest("#appConfirmModal")) return;

      // If already confirmed and bypassing, allow native action to proceed
      if (trigger.dataset.confirmedBypass === "1") {
        delete trigger.dataset.confirmedBypass;
        return;
      }

      const isDel = isDeleteTrigger(trigger);
      const isEdit = isEditSubmitTrigger(trigger, trigger.form);
      const isAdd = !isDel && !isEdit && isAddSubmitTrigger(trigger, trigger.form);
      const hasConfirm = trigger.hasAttribute("data-confirm") || (trigger.form && trigger.form.hasAttribute("data-confirm") && trigger.type === "submit");

      // For Add forms: record the post-submission intent in advance so redirect is guaranteed to show success card!
      if (isAdd && !hasConfirm) {
        try {
          sessionStorage.setItem(
            "app_post_submission_intent",
            JSON.stringify({
              type: "add",
              fromUrl: window.location.href,
              fromPath: window.location.pathname,
              timestamp: Date.now(),
            })
          );
        } catch (err) {}
        // Allow native form submission to proceed
        return;
      }

      if (!isDel && !isEdit && !hasConfirm) {
        // Normal routine action (navigation, add, print, search, cancel, toggle): allow native execution
        return;
      }

      // If button belongs to a form, validate form HTML5 inputs before popping modal
      if (trigger.form && typeof trigger.form.checkValidity === "function") {
        if (!trigger.form.checkValidity()) {
          if (typeof trigger.form.reportValidity === "function") {
            trigger.form.reportValidity();
          }
          return;
        }
      }

      // Intercept and prevent the default action
      e.preventDefault();
      e.stopPropagation();
      e.stopImmediatePropagation();

      let title = "تأكيد الإجراء";
      let msg = trigger.getAttribute("data-confirm") || (trigger.form && trigger.form.getAttribute("data-confirm")) || "";
      let type = "warning";
      let confirmText = "تأكيد";
      let confirmIcon = "fa-check";

      if (isDel) {
        title = "تأكيد الحذف";
        type = "danger";
        confirmText = "تأكيد الحذف";
        confirmIcon = "fa-trash-alt";
        if (!msg) {
          const t = (trigger.getAttribute("title") || trigger.textContent || "").trim();
          if (t && t !== "حذف" && t.length < 40 && /حذف/i.test(t)) {
            msg = "هل أنت متأكد من " + t + "؟ لا يمكن التراجع عن هذا الإجراء.";
          } else {
            msg = "هل أنت متأكد من حذف هذا السجل نهائياً؟ لا يمكن التراجع عن هذا الإجراء.";
          }
        }
      } else if (isEdit) {
        title = "تأكيد التعديل";
        type = "warning";
        confirmText = "تأكيد التعديل";
        confirmIcon = "fa-save";
        if (!msg) {
          msg = "هل أنت متأكد من حفظ التعديلات؟";
        }
      } else {
        if (!msg) msg = "هل أنت متأكد من تنفيذ هذا الإجراء؟";
      }

      const confirmed = await showConfirmDialog({
        title,
        message: msg,
        type,
        confirmText,
        confirmIcon,
      });

      if (confirmed) {
        trigger.dataset.confirmedBypass = "1";

        // Store intent in sessionStorage for post-redirect success card display
        try {
          sessionStorage.setItem(
            "app_post_submission_intent",
            JSON.stringify({
              type: isDel ? "delete" : (isEdit ? "edit" : (isAdd ? "add" : "action")),
              fromUrl: window.location.href,
              fromPath: window.location.pathname,
              timestamp: Date.now(),
            })
          );
        } catch (err) {}

        // Execute action based on trigger type
        if (trigger.form) {
          const form = trigger.form;
          form.dataset.confirmedBypass = "1";

          // Ensure button name/value is sent in POST body
          if (trigger.name) {
            let hidden = form.querySelector(`input[type="hidden"][data-confirm-proxy="${trigger.name}"]`);
            if (!hidden) {
              hidden = document.createElement("input");
              hidden.type = "hidden";
              hidden.name = trigger.name;
              hidden.setAttribute("data-confirm-proxy", trigger.name);
              form.appendChild(hidden);
            }
            hidden.value = trigger.value || "1";
          }

          if (typeof form.requestSubmit === "function") {
            form.requestSubmit(trigger);
          } else {
            HTMLFormElement.prototype.submit.call(form);
          }
        } else if (
          trigger.tagName === "A" &&
          trigger.href &&
          !trigger.getAttribute("href").startsWith("#") &&
          !trigger.getAttribute("href").startsWith("javascript:")
        ) {
          window.location.href = trigger.href;
        } else {
          trigger.click();
        }
      }
    },
    true
  );

  /* Form submission interceptor (for submissions triggered via Enter key or direct script) */
  document.addEventListener(
    "submit",
    async function (e) {
      const form = e.target;
      if (form.dataset.confirmedBypass === "1") {
        delete form.dataset.confirmedBypass;
        return;
      }

      const btn =
        e.submitter ||
        (activeFormSubmitter && activeFormSubmitter.form === form ? activeFormSubmitter : null) ||
        (document.activeElement && document.activeElement.form === form ? document.activeElement : null);

      // Check button first: if button is Edit, isDel MUST NOT be true!
      const isDel = btn ? isDeleteTrigger(btn) : isDeleteTrigger(form);
      const isEdit = !isDel && ((btn && isEditSubmitTrigger(btn, form)) || isEditSubmitTrigger(null, form));
      const isAdd = !isDel && !isEdit && isAddSubmitTrigger(btn, form);
      const hasConfirm = (btn && btn.hasAttribute("data-confirm")) || form.hasAttribute("data-confirm");

      if (!isDel && !isEdit && !hasConfirm) {
        // Normal routine form submission (e.g. Add, search, filter)
        if (isAdd) {
          try {
            sessionStorage.setItem(
              "app_post_submission_intent",
              JSON.stringify({
                type: "add",
                fromUrl: window.location.href,
                fromPath: window.location.pathname,
                timestamp: Date.now(),
              })
            );
          } catch (err) {}
        }
        return;
      }

      e.preventDefault();
      e.stopPropagation();
      e.stopImmediatePropagation();

      let msg =
        (btn && btn.getAttribute("data-confirm")) ||
        form.getAttribute("data-confirm") ||
        "";

      let title = "تأكيد الإجراء";
      let type = "warning";
      let confirmText = "تأكيد";
      let confirmIcon = "fa-check";

      if (isDel) {
        title = "تأكيد الحذف";
        type = "danger";
        confirmText = "تأكيد الحذف";
        confirmIcon = "fa-trash-alt";
        if (!msg) {
          msg = "هل أنت متأكد من حذف هذا السجل نهائياً؟ لا يمكن التراجع عن هذا الإجراء.";
        }
      } else if (isEdit) {
        title = "تأكيد التعديل";
        type = "warning";
        confirmText = "تأكيد التعديل";
        confirmIcon = "fa-save";
        if (!msg) {
          msg = "هل أنت متأكد من حفظ التعديلات؟";
        }
      } else {
        if (!msg) msg = "هل أنت متأكد من تنفيذ هذا الإجراء؟";
      }

      const confirmed = await showConfirmDialog({
        title,
        message: msg,
        type,
        confirmText,
        confirmIcon,
      });

      if (confirmed) {
        form.dataset.confirmedBypass = "1";

        try {
          sessionStorage.setItem(
            "app_post_submission_intent",
            JSON.stringify({
              type: isDel ? "delete" : (isEdit ? "edit" : "action"),
              fromUrl: window.location.href,
              fromPath: window.location.pathname,
              timestamp: Date.now(),
            })
          );
        } catch (err) {}

        if (btn && btn.name) {
          let hidden = form.querySelector(`input[type="hidden"][data-confirm-proxy="${btn.name}"]`);
          if (!hidden) {
            hidden = document.createElement("input");
            hidden.type = "hidden";
            hidden.name = btn.name;
            hidden.setAttribute("data-confirm-proxy", btn.name);
            form.appendChild(hidden);
          }
          hidden.value = btn.value || "1";
        }

        if (typeof form.requestSubmit === "function") {
          form.requestSubmit(btn || undefined);
        } else {
          HTMLFormElement.prototype.submit.call(form);
        }
      }
    },
    true
  );

  /* =========================================================================
     Enterprise Centered Success Card System (2-Second Auto-Dismiss)
     ========================================================================= */
  let successCardTimeout = null;
  let successCardHideTimeout = null;

  function ensureSuccessCard() {
    let backdrop = document.getElementById("appSuccessCardBackdrop");

    if (!backdrop) {
      backdrop = document.createElement("div");
      backdrop.id = "appSuccessCardBackdrop";
      backdrop.className = "app-success-card-backdrop";
      backdrop.setAttribute("role", "dialog");
      backdrop.setAttribute("aria-modal", "true");
      backdrop.innerHTML = `
        <div class="app-success-card" id="appSuccessCard">
          <div class="success-card-icon-wrap">
            <i class="fas fa-check"></i>
          </div>
          <h3 class="success-card-title" id="appSuccessCardTitle">تمت العملية بنجاح</h3>
          <p class="success-card-message" id="appSuccessCardMessage">تم تنفيذ الإجراء بنجاح.</p>
          <div class="success-card-progress">
            <div class="success-card-progress-bar" id="appSuccessCardProgress"></div>
          </div>
        </div>
      `;
      document.body.appendChild(backdrop);

      // Close if user clicks the backdrop overlay
      backdrop.addEventListener("click", (e) => {
        if (e.target === backdrop) {
          dismissSuccessCard();
        }
      });
    }

    return {
      backdrop: document.getElementById("appSuccessCardBackdrop"),
      card: document.getElementById("appSuccessCard"),
      titleEl: document.getElementById("appSuccessCardTitle"),
      msgEl: document.getElementById("appSuccessCardMessage"),
      progressEl: document.getElementById("appSuccessCardProgress"),
    };
  }

  function dismissSuccessCard() {
    const backdrop = document.getElementById("appSuccessCardBackdrop");
    const card = document.getElementById("appSuccessCard");
    if (!backdrop || !card) return;

    if (successCardTimeout) {
      clearTimeout(successCardTimeout);
      successCardTimeout = null;
    }
    if (successCardHideTimeout) {
      clearTimeout(successCardHideTimeout);
      successCardHideTimeout = null;
    }

    card.classList.add("hiding");
    backdrop.style.opacity = "0";

    successCardHideTimeout = setTimeout(() => {
      backdrop.classList.remove("show");
      card.classList.remove("show", "hiding");
      backdrop.style.opacity = "";
    }, 250);
  }

  function showSuccessCard(message, title) {
    if (!message && !title) return;
    const els = ensureSuccessCard();

    // Derive smart title if default
    let displayTitle = title;
    const displayMsg = message || "تم تنفيذ الإجراء بنجاح.";

    if (!displayTitle || displayTitle === "تمت العملية بنجاح") {
      if (/حذف/i.test(displayMsg)) {
        displayTitle = "تم الحذف بنجاح";
      } else if (/تحديث/i.test(displayMsg)) {
        displayTitle = "تم التحديث بنجاح";
      } else if (/تعديل/i.test(displayMsg)) {
        displayTitle = "تم التعديل بنجاح";
      } else if (/إضاف|اضاف/i.test(displayMsg)) {
        displayTitle = "تمت الإضافة بنجاح";
      } else {
        displayTitle = "تمت العملية بنجاح";
      }
    }

    if (els.titleEl) els.titleEl.textContent = displayTitle;
    if (els.msgEl) els.msgEl.textContent = displayMsg;

    // Reset progress animation
    if (els.progressEl) {
      els.progressEl.style.animation = "none";
      void els.progressEl.offsetWidth;
      els.progressEl.style.animation = "";
    }

    if (successCardTimeout) clearTimeout(successCardTimeout);
    if (successCardHideTimeout) clearTimeout(successCardHideTimeout);

    els.card.classList.remove("hiding");
    els.backdrop.style.opacity = "";
    els.backdrop.classList.add("show");
    els.card.classList.add("show");

    // Automatically dismiss after exactly 2 seconds (2000ms)
    successCardTimeout = setTimeout(() => {
      dismissSuccessCard();
    }, 2000);
  }

  window.showSuccessCard = showSuccessCard;
  window.showToast = function (msg, type) {
    if (type === "error" || type === "danger") {
      // Keep error behavior untouched
    } else {
      showSuccessCard(msg);
    }
  };

  /* Check for verified completed operations on page load and trigger centered success card */
  function checkAndTriggerSuccessNotifications() {
    // 0. Clean any legacy speculative storage
    try {
      sessionStorage.removeItem("app_pending_success");
    } catch (e) {}

    // 1. NEVER display notifications on print pages
    const path = window.location.pathname.toLowerCase();
    const search = window.location.search.toLowerCase();
    if (path.includes("_print") || path.endsWith("print.php") || search.includes("print")) {
      try {
        sessionStorage.removeItem("app_post_submission_intent");
      } catch (e) {}
      return;
    }

    // 2. If page contains any ACTIVE, VISIBLE error alerts with non-empty content, abort immediately
    const activeErrors = Array.from(document.querySelectorAll(".alert-danger, .error, .alert-error")).filter((el) => {
      if (!el || !(el instanceof Element)) return false;
      const txt = (el.textContent || "").trim();
      if (!txt) return false;
      if (el.offsetParent === null) return false;
      if (window.getComputedStyle) {
        const style = window.getComputedStyle(el);
        if (style && (style.display === "none" || style.visibility === "hidden" || style.opacity === "0")) return false;
      }
      return true;
    });
    if (activeErrors.length > 0) {
      try {
        sessionStorage.removeItem("app_post_submission_intent");
      } catch (e) {}
      return;
    }

    let detectedMsg = "";
    let detectedTitle = "";

    // 3. Check for server success message passed via PHP session bridge
    if (window.__SERVER_SUCCESS_MESSAGE__) {
      detectedMsg = String(window.__SERVER_SUCCESS_MESSAGE__).trim();
      window.__SERVER_SUCCESS_MESSAGE__ = null;
      try {
        sessionStorage.removeItem("app_post_submission_intent");
      } catch (e) {}
    }

    // 4. Check URL parameters (?success=..., ?bulk_success=..., ?msg=..., ?saved=1)
    try {
      const urlParams = new URLSearchParams(window.location.search);
      const successParam = urlParams.get("success");
      const bulkSuccessParam = urlParams.get("bulk_success");
      const savedParam = urlParams.get("saved");
      const msgParam = urlParams.get("msg") || urlParams.get("message");
      const countParam = urlParams.get("count");

      if (successParam || bulkSuccessParam || savedParam || msgParam) {
        try {
          sessionStorage.removeItem("app_post_submission_intent");
        } catch (e) {}

        if (msgParam) {
          detectedMsg = decodeURIComponent(msgParam);
        } else if (successParam === "added") {
          detectedTitle = "تمت الإضافة بنجاح";
          detectedMsg = detectedMsg || "تمت إضافة البيانات بنجاح.";
        } else if (successParam === "updated") {
          detectedTitle = "تم التعديل بنجاح";
          detectedMsg = detectedMsg || "تم حفظ التعديلات بنجاح.";
        } else if (successParam === "deleted") {
          detectedTitle = "تم الحذف بنجاح";
          detectedMsg = detectedMsg || "تم حذف السجل بنجاح.";
        } else if (savedParam === "1") {
          detectedTitle = "تم الحفظ بنجاح";
          detectedMsg = detectedMsg || "تم حفظ التعديلات بنجاح.";
        } else if (successParam === "1" || successParam === "true") {
          detectedTitle = "تمت العملية بنجاح";
          detectedMsg = detectedMsg || "تمت العملية بنجاح.";
        }

        if (bulkSuccessParam === "salary") {
          detectedTitle = "تم تعديل الرواتب بنجاح";
          detectedMsg = countParam
            ? `تم تعديل الراتب لـ ${countParam} عامل بنجاح.`
            : "تم تعديل رواتب جميع العاملين بنجاح.";
        } else if (bulkSuccessParam === "hours") {
          detectedTitle = "تم تعديل الساعات بنجاح";
          detectedMsg = countParam
            ? `تم تعديل ساعات العمل لـ ${countParam} عامل بنجاح.`
            : "تم تعديل ساعات العمل لجميع العاملين بنجاح.";
        }

        // Clean query parameters from URL history so refreshes don't re-trigger
        urlParams.delete("success");
        urlParams.delete("bulk_success");
        urlParams.delete("saved");
        urlParams.delete("msg");
        urlParams.delete("message");
        urlParams.delete("count");
        const cleanQuery = urlParams.toString();
        const cleanUrl =
          window.location.pathname +
          (cleanQuery ? "?" + cleanQuery : "") +
          window.location.hash;
        window.history.replaceState({}, document.title, cleanUrl);
      }
    } catch (e) {}

    // 5. Check for in-page static success alerts rendered by PHP (e.g. same-page POST submission)
    if (!detectedMsg) {
      const staticAlerts = document.querySelectorAll(".alert-success, .alert.alert-success");
      for (const alert of staticAlerts) {
        if (alert.dataset.notificationConsumed === "1") continue;
        const txt = (alert.textContent || "").trim();
        if (txt) {
          detectedMsg = txt.replace(/^(نجاح:|تم:|تنبيه:)\s*/i, "").trim();
          alert.dataset.notificationConsumed = "1";
          alert.style.display = "none";
          alert.setAttribute("aria-hidden", "true");
          try {
            sessionStorage.removeItem("app_post_submission_intent");
          } catch (e) {}
          break;
        }
      }
    }

    // 6. Check for verified post submission intent (Edit, Add, or Delete)
    if (!detectedMsg) {
      try {
        const rawIntent = sessionStorage.getItem("app_post_submission_intent");
        if (rawIntent) {
          sessionStorage.removeItem("app_post_submission_intent"); // Consume immediately!
          const intent = JSON.parse(rawIntent);
          const age = Date.now() - (intent.timestamp || 0);

          // Must be recent (less than 30 seconds to allow slow connections)
          if (age >= 0 && age < 30000) {
            if (intent.type === "edit") {
              detectedTitle = "تم التعديل بنجاح";
              detectedMsg = "تم حفظ التعديلات بنجاح.";
            } else if (intent.type === "add") {
              detectedTitle = "تمت الإضافة بنجاح";
              detectedMsg = "تمت إضافة البيانات بنجاح.";
            } else if (intent.type === "delete") {
              detectedTitle = "تم الحذف بنجاح";
              detectedMsg = "تم حذف السجل بنجاح.";
            }
          }
        }
      } catch (e) {}
    }

    if (detectedMsg) {
      // Display the centered success card
      setTimeout(() => {
        showSuccessCard(detectedMsg, detectedTitle);
      }, 100);
    }
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", checkAndTriggerSuccessNotifications);
  } else {
    checkAndTriggerSuccessNotifications();
  }

  /* =========================================================================
     4. Mobile Navigation Drawer & Hamburger
     ========================================================================= */
  let hamburger = document.querySelector(".hamburger");
  if (!hamburger && sidebar) {
    hamburger = document.createElement("div");
    hamburger.classList.add("hamburger", "no-print");
    hamburger.setAttribute("role", "button");
    hamburger.setAttribute("aria-label", "القائمة الرئيسية");
    hamburger.innerHTML = "<span></span><span></span><span></span>";
    document.body.prepend(hamburger);

    let overlay = document.querySelector(".sidebar-overlay");
    if (!overlay) {
      overlay = document.createElement("div");
      overlay.classList.add("sidebar-overlay", "no-print");
      document.body.appendChild(overlay);

      overlay.addEventListener("click", () => {
        hamburger.classList.remove("active");
        sidebar.classList.remove("active");
        overlay.classList.remove("active");
      });
    }

    hamburger.addEventListener("click", () => {
      hamburger.classList.toggle("active");
      sidebar.classList.toggle("active");
      overlay.classList.toggle("active");
    });
  }

  /* =========================================================================
     5. Highlight Active Route in Sidebar
     ========================================================================= */
  function highlightActiveRoute(targetUrl) {
    if (!sidebar) return;
    let currentPath = "";
    try {
      const u = targetUrl
        ? new URL(targetUrl, window.location.href)
        : window.location;
      currentPath = u.pathname.toLowerCase();
    } catch (e) {
      currentPath = window.location.pathname.toLowerCase();
    }
    const links = sidebar.querySelectorAll(".sidebar-link");
    let matched = false;
    links.forEach((link) => {
      const href = link.getAttribute("href") || "";
      try {
        const linkUrl = new URL(href, window.location.href);
        const linkPath = linkUrl.pathname.toLowerCase();
        if (
          currentPath === linkPath ||
          (currentPath.endsWith(linkPath) && linkPath !== "")
        ) {
          link.classList.add("active");
          matched = true;
        } else {
          link.classList.remove("active");
        }
      } catch (e) {
        link.classList.remove("active");
      }
    });

    if (!matched && currentPath) {
      const lastSlash = currentPath.lastIndexOf("/");
      if (lastSlash > 0) {
        const currentDir = currentPath.substring(0, lastSlash + 1);
        for (const link of links) {
          const href = link.getAttribute("href") || "";
          try {
            const linkUrl = new URL(href, window.location.href);
            const linkDir = linkUrl.pathname
              .toLowerCase()
              .substring(
                0,
                linkUrl.pathname.toLowerCase().lastIndexOf("/") + 1,
              );
            if (
              linkDir === currentDir &&
              linkDir !== "/" &&
              !linkDir.endsWith("/clothing_factory/")
            ) {
              link.classList.add("active");
              matched = true;
              break;
            }
          } catch (e) {}
        }
      }
    }
  }

  highlightActiveRoute();

  /* =========================================================================
     5.1. Sidebar Persistent Scroll Engine (Zero-Jump Navigation)
     ========================================================================= */
  const SIDEBAR_SCROLL_KEY = "saratex_sidebar_scroll_top";

  function restoreSidebarScroll() {
    if (!sidebar) return;
    try {
      const savedPos = sessionStorage.getItem(SIDEBAR_SCROLL_KEY);
      if (savedPos !== null && savedPos !== "") {
        const top = parseInt(savedPos, 10);
        if (!isNaN(top)) {
          sidebar.scrollTop = top;
          return;
        }
      }
      // If no saved position (fresh session), ensure active link is in view if overflowed
      const activeLink = sidebar.querySelector(".sidebar-link.active");
      if (activeLink) {
        const rect = activeLink.getBoundingClientRect();
        const sbRect = sidebar.getBoundingClientRect();
        if (rect.top < sbRect.top || rect.bottom > sbRect.bottom) {
          activeLink.scrollIntoView({ block: "center", behavior: "auto" });
        }
      }
    } catch (e) {}
  }

  function saveSidebarScroll() {
    if (!sidebar) return;
    try {
      sessionStorage.setItem(SIDEBAR_SCROLL_KEY, String(sidebar.scrollTop));
    } catch (e) {}
  }

  if (sidebar) {
    // 1. Passive continuous scroll saving (throttled by requestAnimationFrame for maximum efficiency)
    let scrollRaf = null;
    sidebar.addEventListener(
      "scroll",
      function () {
        if (scrollRaf) return;
        scrollRaf = requestAnimationFrame(() => {
          saveSidebarScroll();
          scrollRaf = null;
        });
      },
      { passive: true }
    );

    // 2. Save on beforeunload and pagehide
    window.addEventListener("beforeunload", saveSidebarScroll);
    window.addEventListener("pagehide", saveSidebarScroll);

    // 3. Restore immediately on script execution, DOM ready, and window load (covers font/image rendering)
    restoreSidebarScroll();
    if (document.readyState === "loading") {
      document.addEventListener("DOMContentLoaded", restoreSidebarScroll);
    }
    window.addEventListener("load", () => {
      setTimeout(restoreSidebarScroll, 40);
    });
  }

  /* =========================================================================
     6. SPA Router Engine
     ========================================================================= */
  function isSameOrigin(url) {
    try {
      const u = new URL(url, window.location.href);
      return u.origin === window.location.origin;
    } catch (e) {
      return false;
    }
  }

  function isSpaEligible(url) {
    if (!isSameOrigin(url)) return false;
    const u = new URL(url, window.location.href);
    const path = u.pathname.toLowerCase();
    const isPhp = path.endsWith(".php") || path === "/" || path === "";
    if (!isPhp) return false;
    if (
      path.endsWith("/logout.php") ||
      path.endsWith("/index.php") ||
      path.includes("_print")
    )
      return false;
    return true;
  }

  function toSpaUrl(url) {
    const u = new URL(url, window.location.href);
    u.searchParams.set("spa", "1");
    return u.toString();
  }

  function executeScripts(container) {
    const scripts = Array.from(container.querySelectorAll("script"));
    scripts.forEach((oldScript) => {
      const newScript = document.createElement("script");
      Array.from(oldScript.attributes).forEach((attr) => {
        newScript.setAttribute(attr.name, attr.value);
      });
      if (!oldScript.src) {
        newScript.textContent = oldScript.textContent;
      }
      oldScript.parentNode.replaceChild(newScript, oldScript);
    });
  }

  async function loadSpaPage(url, pushStateEntry) {
    if (!content) {
      window.location.href = url;
      return;
    }

    try {
      if (currentSpaController) {
        currentSpaController.abort();
      }
      currentSpaController = new AbortController();

      const res = await fetch(toSpaUrl(url), {
        headers: {
          "X-SPA-Request": "1",
        },
        credentials: "same-origin",
        signal: currentSpaController.signal,
      });

      if (!res.ok) {
        window.location.href = url;
        return;
      }

      const html = await res.text();
      const temp = document.createElement("div");
      temp.innerHTML = html;

      const pageRoot = temp.querySelector(".spa-page-root");
      content.innerHTML = pageRoot ? pageRoot.innerHTML : html;
      executeScripts(content);
      runGlobalDateEnhancements(content);
      classifyButtons(content);
      normalizeConfirmElements(content);
      runGlobalNotesEnhancements(content);
      attachSmartNotesInputs(content);
      checkAndTriggerSuccessNotifications();

      if (pushStateEntry) {
        history.pushState({ spa: true, url: url }, "", url);
      }

      highlightActiveRoute(url);

      if (window.innerWidth <= 768 && sidebar) {
        sidebar.classList.remove("active");
        if (hamburger) hamburger.classList.remove("active");
        const overlay = document.querySelector(".sidebar-overlay");
        if (overlay) overlay.classList.remove("active");
      }

      window.scrollTo({ top: 0, behavior: "auto" });
    } catch (err) {
      if (err && err.name === "AbortError") return;
      window.location.href = url;
    } finally {
      currentSpaController = null;
    }
  }

  document.addEventListener("click", function (event) {
    const link = event.target.closest("a");
    if (!link) return;

    // Instant visual feedback: mark the clicked sidebar link active immediately
    const sidebarLink = link.classList.contains("sidebar-link")
      ? link
      : link.closest(".sidebar-link");
    if (sidebarLink && sidebar) {
      if (sidebarLink.classList.contains("logout-link")) {
        try {
          sessionStorage.removeItem(SIDEBAR_SCROLL_KEY);
        } catch (e) {}
      } else {
        saveSidebarScroll();
      }

      sidebar
        .querySelectorAll(".sidebar-link")
        .forEach((l) => l.classList.remove("active"));
      sidebarLink.classList.add("active");

      // Auto-close mobile drawer on link click
      if (window.innerWidth <= 768) {
        sidebar.classList.remove("active");
        if (hamburger) hamburger.classList.remove("active");
        const overlay = document.querySelector(".sidebar-overlay");
        if (overlay) overlay.classList.remove("active");
      }
    }
  });

  /* =========================================================================
     6. Smart Back Navigation Engine (Sidebar Back Button Only)
     ========================================================================= */
  const SmartBackNavigation = (function () {
    const STACK_KEY = "saratex_smart_nav_stack";
    const COMPLETED_KEY = "saratex_completed_forms";
    const MAX_STACK = 40;

    function getAppRoot() {
      try {
        const assetBase = window.ASSET_BASE || (document.querySelector('link[rel="stylesheet"][href*="style.css"]') ? "" : "./");
        const u = new URL(assetBase || "./", window.location.href);
        return u.pathname;
      } catch (e) {
        return "/clothing_factory/";
      }
    }

    function cleanSearch(searchStr) {
      if (!searchStr) return "";
      try {
        const sp = new URLSearchParams(searchStr);
        sp.delete("success");
        sp.delete("bulk_success");
        sp.delete("saved");
        sp.delete("msg");
        sp.delete("message");
        sp.delete("spa");
        sp.delete("v");
        const res = sp.toString();
        return res ? "?" + res : "";
      } catch (e) {
        return searchStr;
      }
    }

    function parseUrl(rawUrl) {
      if (!rawUrl) return null;
      try {
        const u = new URL(rawUrl, window.location.href);
        const pathname = u.pathname.replace(/\/+/g, "/");
        const filename = pathname.split("/").pop() || "";
        const search = u.search || "";
        const canonicalSearch = cleanSearch(search);
        const fullUrl = pathname + search;
        const canonicalUrl = pathname + canonicalSearch;

        const appRoot = getAppRoot();
        let relPath = pathname;
        if (pathname.startsWith(appRoot)) {
          relPath = pathname.substring(appRoot.length);
        }
        relPath = relPath.replace(/^\/+/, "");
        const folder = relPath.includes("/") ? relPath.split("/")[0] : "";

        const isForm = (
          /(?:_add|_edit|add_|edit_|_form)\.php$/i.test(filename) ||
          /cash_expenses_add\.php|calculate_difference_form\.php/i.test(filename)
        );

        const isPrint = (
          /(?:_print|_print_single|_print_all|print)\.php$/i.test(filename) ||
          u.searchParams.has("print")
        );

        const isHub = (
          /_index\.php$/i.test(filename) ||
          /(?:regular_employees|deleted_employees|employee_advances|debts_and_receivables|supplier_advances|overall_summary|thread_prices|elastic_prices|factory_quantities_all_items|production_attendance_rules|deduction_requests_manager|paid_leaves|salaries_regular|salaries_fixed|salaries_totals)\.php$/i.test(filename)
        );

        return {
          fullUrl,
          canonicalUrl,
          pathname,
          filename,
          folder,
          search,
          canonicalSearch,
          params: u.searchParams,
          relPath,
          isForm,
          isPrint,
          isHub
        };
      } catch (e) {
        return null;
      }
    }

    const HIERARCHY_MAP = {
      // expenses
      "expenses/add_daily_income.php": "expenses/daily_expenses_index.php",
      "expenses/edit_daily_income.php": "expenses/daily_expenses_index.php",
      "expenses/add_discount.php": "expenses/daily_expenses_index.php",
      "expenses/edit_discount.php": "expenses/daily_expenses_index.php",
      "expenses/cash_expenses_add.php": "expenses/daily_expenses_index.php",
      "expenses/edit_expense.php": "expenses/daily_expenses_index.php",
      "expenses/daily_details.php": "expenses/daily_expenses_index.php",
      "expenses/summary_expenses.php": "expenses/daily_expenses_index.php",
      "expenses/summary_expenses_view.php": "expenses/summary_expenses.php",
      "expenses/daily_expenses_index.php": "home.php",

      // employees
      "employees/employees_add.php": "employees/employees_index.php",
      "employees/employees_edit.php": "employees/employees_index.php",
      "employees/regular_employees.php": "employees/employees_index.php",
      "employees/deleted_employees.php": "employees/employees_index.php",
      "employees/employee_advances.php": "employees/employees_index.php",
      "employees/female_advances.php": "employees/employee_advances.php",
      "employees/male_advances.php": "employees/employee_advances.php",
      "employees/production_advances.php": "employees/employee_advances.php",
      "employees/regular_advances.php": "employees/employee_advances.php",
      "employees/employee_advance_details.php": "employees/employee_advances.php",
      "employees/employee_advance_edit.php": "employees/employee_advance_details.php",
      "employees/employees_index.php": "home.php",

      // attendance
      "attendance/attendance_edit.php": "attendance/attendance_index.php",
      "attendance/deduct_hours.php": "attendance/attendance_index.php",
      "attendance/deduction_requests_manager.php": "attendance/attendance_index.php",
      "attendance/production_attendance_rules.php": "attendance/attendance_index.php",
      "attendance/paid_leaves.php": "attendance/attendance_index.php",
      "attendance/attendance_index.php": "home.php",

      // salaries
      "salaries/salaries_edit.php": "salaries/salaries_index.php",
      "salaries/salaries_view.php": "salaries/salaries_index.php",
      "salaries/salaries_regular.php": "salaries/salaries_index.php",
      "salaries/salaries_regular_view.php": "salaries/salaries_regular.php",
      "salaries/salaries_fixed.php": "salaries/salaries_index.php",
      "salaries/salaries_fixed_view.php": "salaries/salaries_fixed.php",
      "salaries/salaries_totals.php": "salaries/salaries_index.php",
      "salaries/salaries_index.php": "home.php",

      // reports
      "reports/reports_view.php": "reports/reports_index.php",
      "reports/reports_fixed_index.php": "reports/reports_index.php",
      "reports/reports_fixed_view.php": "reports/reports_fixed_index.php",
      "reports/overall_summary.php": "home.php",
      "reports/overall_summary_view.php": "reports/overall_summary.php",
      "reports/reports_index.php": "home.php",

      // factory
      "factory/factory_add.php": "factory/factories_index.php",
      "factory/factory_edit.php": "factory/factories_index.php",
      "factory/factory_details.php": "factory/factories_index.php",
      "factory/factory_outputs.php": "factory/factory_details.php",
      "factory/factory_outputs_summary.php": "factory/factory_outputs.php",
      "factory/edit_output.php": "factory/factory_outputs.php",
      "factory/add_material_to_output.php": "factory/factory_outputs.php",
      "factory/edit_material.php": "factory/factory_outputs.php",
      "factory/factory_returns.php": "factory/factory_details.php",
      "factory/edit_return.php": "factory/factory_returns.php",
      "factory/factory_returns_summary.php": "factory/factory_returns.php",
      "factory/all_factories_returns_summary.php": "factory/factories_index.php",
      "factory/all_factories_returns_view.php": "factory/all_factories_returns_summary.php",
      "factory/calculate_difference.php": "factory/factories_index.php",
      "factory/calculate_difference_form.php": "factory/calculate_difference.php",
      "factory/calculate_difference_view.php": "factory/calculate_difference.php",
      "factory/edit_difference.php": "factory/calculate_difference.php",
      "factory/factory_advances.php": "factory/factory_details.php",
      "factory/factory_advance_details.php": "factory/factory_advances.php",
      "factory/factory_advance_edit.php": "factory/factory_advance_details.php",
      "factory/edit_advance.php": "factory/factory_advances.php",
      "factory/factory_rewards.php": "factory/factory_details.php",
      "factory/factory_prices.php": "factory/factory_details.php",
      "factory/factory_price_edit.php": "factory/factory_prices.php",
      "factory/thread_prices.php": "factory/factories_index.php",
      "factory/elastic_prices.php": "factory/factories_index.php",
      "factory/factory_quantities_all_items.php": "factory/factories_index.php",
      "factory/factory_quantities_details.php": "factory/factory_quantities_all_items.php",
      "factory/factories_index.php": "home.php",

      // materials
      "materials/raw_materials_add.php": "materials/raw_materials_index.php",
      "materials/raw_materials_edit.php": "materials/raw_materials_index.php",
      "materials/raw_materials_index.php": "home.php",

      // sales
      "sales/products_add.php": "sales/products_index.php",
      "sales/products_edit.php": "sales/products_index.php",
      "sales/products_index.php": "home.php",
      "sales/sold_products_add.php": "sales/sold_products_index.php",
      "sales/sold_products_edit.php": "sales/sold_products_index.php",
      "sales/sold_products_index.php": "home.php",
      "sales/sold_products_private_accounts.php": "home.php",
      "sales/sold_products_private_index.php": "sales/sold_products_private_accounts.php",
      "sales/sold_products_private_view.php": "sales/sold_products_private_accounts.php",
      "sales/sold_products_private_add.php": "sales/sold_products_private_view.php",
      "sales/sold_products_private_invoice_edit.php": "sales/sold_products_private_view.php",
      "sales/sold_products_private_payment_add.php": "sales/sold_products_private_view.php",
      "sales/sold_products_private_account_entry_edit.php": "sales/sold_products_private_view.php",
      "sales/sold_products_private_prices.php": "sales/sold_products_private_view.php",
      "sales/sold_products_private_price_edit.php": "sales/sold_products_private_prices.php",
      "sales/sold_products_private_client_edit.php": "sales/sold_products_private_accounts.php",
      "sales/sold_products_private_old_balance.php": "sales/sold_products_private_view.php",

      // suppliers
      "suppliers/debts_and_receivables.php": "home.php",
      "suppliers/debts_details.php": "suppliers/debts_and_receivables.php",
      "suppliers/supplier_add.php": "suppliers/debts_and_receivables.php",
      "suppliers/supplier_edit.php": "suppliers/debts_details.php",
      "suppliers/supplier_advances.php": "suppliers/debts_and_receivables.php",
      "suppliers/supplier_advance_details.php": "suppliers/supplier_advances.php",
      "suppliers/supplier_advance_edit.php": "suppliers/supplier_advance_details.php",

      // settings
      "settings/settings_change_password.php": "settings/settings_index.php",
      "settings/settings_index.php": "home.php",

      // root home
      "home.php": "home.php"
    };

    function getStack() {
      try {
        const raw = sessionStorage.getItem(STACK_KEY);
        return raw ? JSON.parse(raw) : [];
      } catch (e) {
        return [];
      }
    }

    function saveStack(stack) {
      try {
        sessionStorage.setItem(STACK_KEY, JSON.stringify(stack.slice(-MAX_STACK)));
      } catch (e) {}
    }

    function getCompletedForms() {
      try {
        const raw = sessionStorage.getItem(COMPLETED_KEY);
        return raw ? JSON.parse(raw) : {};
      } catch (e) {
        return {};
      }
    }

    function markFormCompleted(fullUrlOrPath) {
      if (!fullUrlOrPath) return;
      try {
        const parsed = parseUrl(fullUrlOrPath);
        if (!parsed) return;
        const completed = getCompletedForms();
        completed[parsed.pathname] = Date.now();
        completed[parsed.canonicalUrl] = Date.now();
        completed[parsed.fullUrl] = Date.now();
        sessionStorage.setItem(COMPLETED_KEY, JSON.stringify(completed));

        // Prune matching form entries from stack
        let stack = getStack();
        stack = stack.filter(item => {
          const itemParsed = parseUrl(item);
          if (!itemParsed) return false;
          return itemParsed.pathname !== parsed.pathname;
        });
        saveStack(stack);
      } catch (e) {}
    }

    function isFormCompleted(url) {
      const parsed = parseUrl(url);
      if (!parsed) return false;
      const completed = getCompletedForms();
      return Boolean(completed[parsed.pathname] || completed[parsed.canonicalUrl] || completed[parsed.fullUrl]);
    }

    function getContextualFallback(currentParsed) {
      const appRoot = getAppRoot();
      const rel = currentParsed.relPath;
      let fallbackRel = HIERARCHY_MAP[rel];

      if (!fallbackRel) {
        if (currentParsed.folder) {
          fallbackRel = currentParsed.folder + "/" + currentParsed.folder + "_index.php";
        } else {
          fallbackRel = "home.php";
        }
      }

      const fallbackUrl = new URL(fallbackRel, window.location.origin + appRoot);
      const forwardKeys = ["factory_id", "client_id", "supplier_id", "employee_id", "group_id", "month", "year"];
      forwardKeys.forEach(k => {
        if (currentParsed.params.has(k) && !fallbackUrl.searchParams.has(k)) {
          fallbackUrl.searchParams.set(k, currentParsed.params.get(k));
        }
      });

      if (fallbackRel === "factory/factory_details.php" && currentParsed.params.has("factory_id")) {
        fallbackUrl.searchParams.set("id", currentParsed.params.get("factory_id"));
      }
      if (fallbackRel === "suppliers/debts_details.php" && currentParsed.params.has("supplier_id")) {
        fallbackUrl.searchParams.set("id", currentParsed.params.get("supplier_id"));
      }

      return fallbackUrl.pathname + fallbackUrl.search;
    }

    function checkAndProcessCompletedOperations(current) {
      let sourceFormToMark = null;

      try {
        const rawIntent = sessionStorage.getItem("app_post_submission_intent");
        if (rawIntent) {
          const intent = JSON.parse(rawIntent);
          if (intent && intent.fromUrl && (intent.type === "add" || intent.type === "edit")) {
            sourceFormToMark = intent.fromUrl;
          }
        }
      } catch (e) {}

      const hasSuccessParam = (
        current.params.has("success") ||
        current.params.has("bulk_success") ||
        current.params.has("saved") ||
        current.params.has("msg") ||
        current.params.has("message")
      );

      const hasServerSuccess = Boolean(window.__SERVER_SUCCESS_MESSAGE__);
      const hasActiveError = Boolean(document.querySelector(".alert-danger, .error, .alert-error"));

      if ((hasSuccessParam || hasServerSuccess || sourceFormToMark) && !hasActiveError) {
        if (sourceFormToMark) {
          markFormCompleted(sourceFormToMark);
        } else if (document.referrer) {
          const refParsed = parseUrl(document.referrer);
          if (refParsed && refParsed.isForm) {
            markFormCompleted(document.referrer);
          }
        }
      }
    }

    function recordCurrentPage() {
      const current = parseUrl(window.location.href);
      if (!current || current.isPrint) return;

      checkAndProcessCompletedOperations(current);

      let stack = getStack();

      // Check if current is identical to top of stack
      if (stack.length > 0) {
        const top = parseUrl(stack[stack.length - 1]);
        if (top && top.canonicalUrl === current.canonicalUrl) {
          return; // Don't duplicate reloads
        }
      }

      // If user arrives at a fresh Add/Edit form intentionally, reset its completed status
      if (current.isForm) {
        const completed = getCompletedForms();
        if (completed[current.pathname]) {
          delete completed[current.pathname];
          delete completed[current.canonicalUrl];
          delete completed[current.fullUrl];
          try {
            sessionStorage.setItem(COMPLETED_KEY, JSON.stringify(completed));
          } catch (e) {}
        }
      }

      stack.push(current.canonicalUrl);
      saveStack(stack);
    }

    function getBackTarget() {
      const current = parseUrl(window.location.href);
      if (!current) {
        return getAppRoot() + "home.php";
      }

      if (current.filename === "home.php") {
        return getAppRoot() + "home.php";
      }

      let stack = getStack();

      for (let i = stack.length - 2; i >= 0; i--) {
        const candidateRaw = stack[i];
        const candidate = parseUrl(candidateRaw);
        if (!candidate) continue;

        if (candidate.pathname === current.pathname && candidate.canonicalSearch === current.canonicalSearch) {
          continue;
        }

        if (isFormCompleted(candidate.fullUrl) || isFormCompleted(candidate.pathname)) {
          continue;
        }

        if (!current.isForm && candidate.isForm) {
          continue;
        }

        if (candidate.isPrint) {
          continue;
        }

        // Valid candidate found! Prune stack to this point
        stack = stack.slice(0, i + 1);
        saveStack(stack);
        return candidate.fullUrl;
      }

      const fallback = getContextualFallback(current);
      if (fallback && fallback !== current.fullUrl && fallback !== current.pathname) {
        return fallback;
      }

      return getAppRoot() + "home.php";
    }

    function navigateBack() {
      const target = getBackTarget();
      if (target) {
        window.location.href = target;
      } else {
        window.location.href = getAppRoot() + "home.php";
      }
    }

    function init() {
      recordCurrentPage();

      const backLink = document.querySelector(".back-link");
      if (backLink) {
        const current = parseUrl(window.location.href);
        if (current && current.filename === "home.php") {
          backLink.style.opacity = "0.35";
          backLink.style.pointerEvents = "none";
          backLink.setAttribute("title", "أنت الآن في الصفحة الرئيسية");
          backLink.setAttribute("href", "#");
        } else {
          try {
            const target = getBackTarget();
            if (target) {
              backLink.setAttribute("href", target);
            }
          } catch (e) {}

          backLink.addEventListener("click", function (e) {
            e.preventDefault();
            e.stopPropagation();
            navigateBack();
          });
        }
      }
    }

    return {
      init: init,
      navigateBack: navigateBack,
      getBackTarget: getBackTarget,
      markFormCompleted: markFormCompleted,
      parseUrl: parseUrl
    };
  })();

  // Initialize Smart Back Navigation
  SmartBackNavigation.init();
  window.SmartBackNavigation = SmartBackNavigation;

  /* =========================================================================
     7. Dynamic DOM Mutation Observer
     ========================================================================= */
  if (content) {
    const contentObserver = new MutationObserver((mutations) => {
      for (const mutation of mutations) {
        if (mutation.type !== "childList" || mutation.addedNodes.length === 0)
          continue;
        for (const node of mutation.addedNodes) {
          if (node.nodeType === Node.ELEMENT_NODE) {
            runGlobalDateEnhancements(node);
            classifyButtons(node);
            normalizeConfirmElements(node);
            runGlobalNotesEnhancements(node);
            attachSmartNotesInputs(node);
          }
        }
      }
    });
    contentObserver.observe(content, { childList: true, subtree: true });
  }

  /* =========================================================================
     8. Smart Professional Notes System (PC & Mobile Smart Bullet Lists)
     ========================================================================= */
  function escapeHtml(str) {
    if (str === null || str === undefined) return "";
    return String(str)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#039;");
  }

  function sanitizeNotesText(rawText) {
    if (!rawText) return "";
    const lines = String(rawText).split(/\r?\n/);
    const clean = [];
    for (const line of lines) {
      // إزالة رموز النقاط القديمة أو الفراغات
      const textOnly = line.replace(/^[\s\u2022\u25CF\-\*]+/u, "").trim();
      // تجاهل الأسطر الفارغة تماماً
      if (textOnly.length > 0) {
        clean.push("• " + textOnly);
      }
    }
    return clean.join("\n");
  }

  function autoResizeTextarea(textarea) {
    if (!textarea) return;
    textarea.style.height = "auto";
    const newH = Math.max(68, Math.min(380, textarea.scrollHeight));
    textarea.style.height = newH + "px";
  }

  function handleSmartEnter(e, textarea) {
    if (e && typeof e.preventDefault === "function") {
      e.preventDefault();
    }

    const val = textarea.value;
    const selStart = textarea.selectionStart;
    const selEnd = textarea.selectionEnd;

    const lineStart = val.lastIndexOf("\n", selStart - 1) + 1;
    let lineEnd = val.indexOf("\n", selStart);
    if (lineEnd === -1) lineEnd = val.length;

    const currentLine = val.substring(lineStart, lineEnd);
    const textOnLine = currentLine.replace(/^[\s\u2022\u25CF\-\*]+/u, "").trim();

    // "لكن خلي بالك لو نزلت سطر جديد ومكتبتش فيه اي حاجه متعملهوش"
    if (textOnLine === "") {
      // السطر الحالي فارغ أو فيه نقطة فارغة فقط: نحذف السطر والنقطة ولا ننشئ نقطة جديدة أبداً
      if (lineStart > 0) {
        const before = val.substring(0, lineStart - 1);
        const after = val.substring(lineEnd);
        textarea.value = before + after;
        const newPos = before.length;
        textarea.setSelectionRange(newPos, newPos);
      } else {
        const after = val.substring(lineEnd);
        textarea.value = after.replace(/^\n/, "");
        textarea.setSelectionRange(0, 0);
      }
      return;
    }

    // السطر الحالي فيه نص حقيقي: إنشاء سطر جديد بنقطة كبيرة واضحة
    let before = val.substring(0, selStart);
    let after = val.substring(selEnd);

    // التأكد من أن السطر الحالي فيه نقطة
    if (!/^[\s\u2022\u25CF\-\*]/u.test(currentLine)) {
      const lineTextBeforeSel = val.substring(lineStart, selStart);
      before = val.substring(0, lineStart) + "• " + lineTextBeforeSel;
    }

    textarea.value = before + "\n• " + after;
    const newCursor = before.length + 3; // طول '\n• '
    textarea.setSelectionRange(newCursor, newCursor);
  }

  function handleSmartBackspace(e, textarea) {
    const selStart = textarea.selectionStart;
    const selEnd = textarea.selectionEnd;
    if (selStart !== selEnd) return;

    const val = textarea.value;
    const lineStart = val.lastIndexOf("\n", selStart - 1) + 1;
    const textBeforeCursorOnLine = val.substring(lineStart, selStart);

    // إذا كان المؤشر بعد النقطة مباشرة والسطر فارغ
    if (/^[\s\u2022\u25CF\-\*]+\s?$/.test(textBeforeCursorOnLine)) {
      e.preventDefault();
      let lineEnd = val.indexOf("\n", selStart);
      if (lineEnd === -1) lineEnd = val.length;
      const textAfterCursorOnLine = val.substring(selStart, lineEnd);

      if (lineStart > 0) {
        const prevLineEnd = lineStart - 1;
        const before = val.substring(0, prevLineEnd);
        const after = val.substring(lineEnd);
        textarea.value =
          before +
          (textAfterCursorOnLine ? " " + textAfterCursorOnLine : "") +
          after;
        textarea.setSelectionRange(prevLineEnd, prevLineEnd);
      } else {
        const after = val.substring(lineEnd);
        textarea.value = textAfterCursorOnLine + after;
        textarea.setSelectionRange(0, 0);
      }
    }
  }

  function handleSmartInput(e, textarea) {
    const val = textarea.value;
    // إضافة نقطة تلقائية للسطر الأول عند بدء الكتابة
    if (val.length > 0 && !val.startsWith("• ") && !val.startsWith("•")) {
      const firstNewline = val.indexOf("\n");
      const firstLine =
        firstNewline === -1 ? val : val.substring(0, firstNewline);
      const textOnly = firstLine.replace(/^[\s\u2022\u25CF\-\*]+/u, "").trim();
      if (textOnly.length > 0 && !/^[\s\u2022\u25CF\-\*]/u.test(firstLine)) {
        const selStart = textarea.selectionStart;
        const rest = firstNewline === -1 ? "" : val.substring(firstNewline);
        textarea.value = "• " + textOnly + rest;
        const newPos = Math.min(textarea.value.length, selStart + 2);
        textarea.setSelectionRange(newPos, newPos);
      }
    }
  }

  function handleSmartPaste(e, textarea) {
    const pasteData = (e.clipboardData || window.clipboardData)?.getData("text");
    if (!pasteData || !pasteData.includes("\n")) return;

    e.preventDefault();
    const rawLines = pasteData.split(/\r?\n/);
    const cleanLines = rawLines
      .map((l) => l.replace(/^[\s\u2022\u25CF\-\*]+/u, "").trim())
      .filter((l) => l.length > 0)
      .map((l) => "• " + l);

    if (cleanLines.length === 0) return;

    const formatted = cleanLines.join("\n");
    const val = textarea.value;
    const selStart = textarea.selectionStart;
    const selEnd = textarea.selectionEnd;

    textarea.value =
      val.substring(0, selStart) + formatted + val.substring(selEnd);
    const nextPos = selStart + formatted.length;
    textarea.setSelectionRange(nextPos, nextPos);
  }

  function isSmartNotesTextarea(textarea) {
    if (!textarea || textarea.nodeType !== Node.ELEMENT_NODE) return false;
    if (textarea.tagName !== "TEXTAREA") return false;
    if (textarea.dataset.noSmartNotes === "1") return false;
    if (textarea.dataset.smartNotes === "1") return true;

    const name = (textarea.name || "").toLowerCase();
    const id = (textarea.id || "").toLowerCase();
    const placeholder = (textarea.placeholder || "").toLowerCase();

    // استثناء الحقول التي ليست ملاحظات
    if (
      /(factory_name|site_name|company_name|address|address_text)/i.test(name) ||
      /(factory_name|site_name|company_name|address|address_text)/i.test(id)
    ) {
      return false;
    }

    if (
      /(notes|note|statement|reason|description|bayan|molahazat)/i.test(name) ||
      /(notes|note|statement|reason|description|bayan|molahazat)/i.test(id)
    ) {
      return true;
    }

    if (/(ملاحظ|بيان|سبب|تفاصيل|note)/.test(placeholder)) {
      return true;
    }

    const prevSibling = textarea.previousElementSibling;
    if (
      prevSibling &&
      prevSibling.tagName === "LABEL" &&
      /(ملاحظ|بيان|سبب|note)/i.test(prevSibling.textContent || "")
    ) {
      return true;
    }

    const parentLabel = textarea.closest("label");
    if (
      parentLabel &&
      /(ملاحظ|بيان|سبب|note)/i.test(parentLabel.textContent || "")
    ) {
      return true;
    }

    return true;
  }

  function attachSmartNotesToTextarea(textarea) {
    if (!textarea || textarea.dataset.smartNotesReady === "1") return;
    textarea.dataset.smartNotesReady = "1";
    textarea.classList.add("smart-notes-textarea");

    // Remove any previously inserted toolbar, header, hints, buttons, or counters
    const toolbarSelectors =
      ".smart-notes-header, .smart-notes-title-group, .smart-notes-title, .smart-notes-count, .smart-notes-actions, .smart-notes-btn, .smart-notes-hint";
    if (textarea.parentNode) {
      textarea.parentNode.querySelectorAll(toolbarSelectors).forEach((el) => el.remove());
    }
    const wrapper = textarea.closest(".smart-notes-wrapper");
    if (wrapper) {
      wrapper.querySelectorAll(toolbarSelectors).forEach((el) => el.remove());
      if (wrapper.parentNode) {
        wrapper.parentNode.insertBefore(textarea, wrapper);
        wrapper.remove();
      }
    }

    if (!textarea.placeholder || textarea.placeholder.includes("اضغط Enter") || textarea.placeholder.trim() === "") {
      textarea.placeholder = "اكتب الملاحظات هنا...";
    }

    const onContentChange = () => {
      autoResizeTextarea(textarea);
    };

    onContentChange();

    textarea.addEventListener("input", function (e) {
      handleSmartInput(e, textarea);
      onContentChange();
    });

    textarea.addEventListener("keydown", function (e) {
      if (e.key === "Enter") {
        handleSmartEnter(e, textarea);
        onContentChange();
      } else if (e.key === "Backspace") {
        handleSmartBackspace(e, textarea);
        onContentChange();
      }
    });

    textarea.addEventListener("beforeinput", function (e) {
      if (
        e.inputType === "insertLineBreak" ||
        e.inputType === "insertParagraph"
      ) {
        handleSmartEnter(e, textarea);
        onContentChange();
      }
    });

    textarea.addEventListener("paste", function (e) {
      handleSmartPaste(e, textarea);
      setTimeout(onContentChange, 10);
    });

    textarea.addEventListener("blur", function () {
      textarea.value = sanitizeNotesText(textarea.value);
      onContentChange();
    });

    const form = textarea.closest("form");
    if (form && form.dataset.smartNotesFormDone !== "1") {
      form.dataset.smartNotesFormDone = "1";
      form.addEventListener("submit", function () {
        form
          .querySelectorAll("textarea.smart-notes-textarea")
          .forEach((ta) => {
            ta.value = sanitizeNotesText(ta.value);
          });
      });
    }
  }

  function attachSmartNotesInputs(root) {
    const scope = root && root.nodeType === Node.ELEMENT_NODE ? root : document;

    // Purge any toolbar or headers across the scope
    const toolbarSelectors =
      ".smart-notes-header, .smart-notes-title-group, .smart-notes-title, .smart-notes-count, .smart-notes-actions, .smart-notes-btn, .smart-notes-hint";
    scope.querySelectorAll(toolbarSelectors).forEach((el) => el.remove());

    // Unwrap any textareas inside .smart-notes-wrapper
    scope.querySelectorAll(".smart-notes-wrapper").forEach((wrap) => {
      const ta = wrap.querySelector("textarea");
      if (ta && wrap.parentNode) {
        wrap.parentNode.insertBefore(ta, wrap);
        wrap.remove();
      }
    });

    const candidates =
      scope.matches && scope.matches("textarea")
        ? [scope]
        : Array.from(scope.querySelectorAll("textarea"));

    candidates.forEach((ta) => {
      if (isSmartNotesTextarea(ta)) {
        attachSmartNotesToTextarea(ta);
      }
    });
  }

  function runGlobalNotesEnhancements(root) {
    const scope = root && root.nodeType === Node.ELEMENT_NODE ? root : document;

    // 1. Process all tables for notes columns
    const tables =
      scope.matches && scope.matches("table")
        ? [scope]
        : Array.from(scope.querySelectorAll("table"));

    tables.forEach((table) => {
      const headerRow =
        table.querySelector("thead tr") || table.querySelector("tr");
      if (!headerRow) return;

      const ths = Array.from(headerRow.querySelectorAll("th, td"));
      const notesColIndices = [];

      ths.forEach((th, idx) => {
        const thText = (th.textContent || "").trim();
        if (
          /(ملاحظات|الملاحظات|ملاحظة|البيان|بيان|notes|note)/i.test(thText)
        ) {
          notesColIndices.push(idx);
          th.classList.add("notes-th");
        }
      });

      if (notesColIndices.length === 0) return;

      const tbodyRows = table.querySelectorAll("tbody tr");
      tbodyRows.forEach((row) => {
        // Skip header rows even if placed inside implicit tbody
        if (row === headerRow || row.closest("thead") || row.querySelector("th")) return;

        notesColIndices.forEach((colIdx) => {
          const td = row.children[colIdx];
          if (!td || td.tagName !== "TD" || td.dataset.notesEnhanced === "1") return;
          if (
            td.querySelector(
              "button, input, select, form, .btn, .action-buttons-group",
            )
          ) {
            return;
          }

          td.dataset.notesEnhanced = "1";
          td.classList.add("notes-td");

          const rawText = (td.textContent || "").trim();
          if (
            !rawText ||
            rawText === "-" ||
            rawText === "—" ||
            rawText === "لا يوجد"
          ) {
            td.innerHTML = '<span class="note-empty-dash">—</span>';
            return;
          }

          const rawLines = rawText.split(/\r?\n|<br\s*\/?>|•|●/);
          const validLines = [];
          for (const line of rawLines) {
            const cleanLine = line
              .replace(/^[\s\u2022\u25CF\-\*]+/u, "")
              .trim();
            // تجاهل أي سطر فارغ تماماً
            if (cleanLine.length > 0) {
              validLines.push(cleanLine);
            }
          }

          if (validLines.length === 0) {
            td.innerHTML = '<span class="note-empty-dash">—</span>';
            return;
          }

          let html = '<div class="notes-bullet-list">';
          validLines.forEach((line) => {
            html += `<div class="note-bullet-item"><span class="note-bullet-dot" aria-hidden="true"></span><span class="note-bullet-text">${escapeHtml(line)}</span></div>`;
          });
          html += "</div>";
          td.innerHTML = html;
        });
      });
    });

    // 2. Process standalone notes elements
    const standalone = scope.querySelectorAll(
      '.notes-content:not([data-notes-enhanced="1"]), .notes-display:not([data-notes-enhanced="1"]), [data-notes-display]:not([data-notes-enhanced="1"])',
    );
    standalone.forEach((el) => {
      el.dataset.notesEnhanced = "1";
      const raw = (el.textContent || "").trim();
      if (!raw || raw === "-" || raw === "—") {
        el.innerHTML = '<span class="note-empty-dash">—</span>';
        return;
      }
      const rawLines = raw.split(/\r?\n|•|●/);
      const validLines = rawLines
        .map((l) => l.replace(/^[\s\u2022\u25CF\-\*]+/u, "").trim())
        .filter((l) => l.length > 0);

      if (validLines.length === 0) {
        el.innerHTML = '<span class="note-empty-dash">—</span>';
        return;
      }
      let html = '<div class="notes-bullet-list">';
      validLines.forEach((line) => {
        html += `<div class="note-bullet-item"><span class="note-bullet-dot" aria-hidden="true"></span><span class="note-bullet-text">${escapeHtml(line)}</span></div>`;
      });
      html += "</div>";
      el.innerHTML = html;
    });
  }

  // Run on initial load
  runGlobalNotesEnhancements(document);
  attachSmartNotesInputs(document);

  window.AppEngine = {
    loadSpaPage,
    runGlobalDateEnhancements,
    classifyButtons,
    normalizeConfirmElements,
    runGlobalNotesEnhancements,
    attachSmartNotesInputs,
    sanitizeNotesText,
    highlightActiveRoute,
  };

  window.SmartNotesEngine = {
    sanitizeNotesText,
    attachSmartNotesToTextarea,
    attachSmartNotesInputs,
    runGlobalNotesEnhancements,
  };
})();

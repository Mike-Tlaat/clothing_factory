// Test simulation of SmartBackNavigation engine for all 7 scenarios
const assert = require('assert');

// Mock sessionStorage
const storage = {};
const sessionStorage = {
  getItem: (k) => storage[k] || null,
  setItem: (k, v) => { storage[k] = String(v); },
  removeItem: (k) => { delete storage[k]; }
};

// Mock window and document
let currentHref = "http://localhost/clothing_factory/factory/factories_index.php";
let currentReferrer = "";
let serverSuccessMessage = null;
let activeErrors = false;

const window = {
  location: {
    get href() { return currentHref; },
    set href(v) { currentHref = v.startsWith('http') ? v : 'http://localhost' + v; },
    get origin() { return "http://localhost"; },
    get pathname() { return new URL(currentHref).pathname; },
    get search() { return new URL(currentHref).search; }
  },
  ASSET_BASE: "../"
};

const document = {
  get referrer() { return currentReferrer; },
  querySelector: (sel) => {
    if (sel.includes("alert-danger") && activeErrors) return {};
    return null;
  }
};

// SmartBackNavigation Implementation
const SmartBackNavigation = (function () {
  const STACK_KEY = "saratex_smart_nav_stack";
  const COMPLETED_KEY = "saratex_completed_forms";
  const MAX_STACK = 40;

  function getAppRoot() {
    try {
      const u = new URL(window.ASSET_BASE || "./", window.location.href);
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
    "expenses/daily_expenses_index.php": "factory/factories_index.php",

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
    "employees/employees_index.php": "factory/factories_index.php",

    // attendance
    "attendance/attendance_edit.php": "attendance/attendance_index.php",
    "attendance/deduct_hours.php": "attendance/attendance_index.php",
    "attendance/deduction_requests_manager.php": "attendance/attendance_index.php",
    "attendance/production_attendance_rules.php": "attendance/attendance_index.php",
    "attendance/paid_leaves.php": "attendance/attendance_index.php",
      "expenses/daily_expenses_index.php": "home.php",
      "employees/employees_index.php": "home.php",
      "attendance/attendance_index.php": "home.php",
      "salaries/salaries_index.php": "home.php",
      "reports/overall_summary.php": "home.php",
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
        fallbackRel = "factory/factories_index.php";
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

    const hasServerSuccess = Boolean(serverSuccessMessage);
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
        return; // Don't duplicate
      }
    }

    // If visiting an active form, reset its completed status so user can fill it anew
    if (current.isForm) {
      const completed = getCompletedForms();
      if (completed[current.pathname]) {
        delete completed[current.pathname];
        delete completed[current.canonicalUrl];
        delete completed[current.fullUrl];
        sessionStorage.setItem(COMPLETED_KEY, JSON.stringify(completed));
      }
    }

    stack.push(current.canonicalUrl);
    saveStack(stack);
  }

  function getBackTarget() {
    const current = parseUrl(window.location.href);
    if (!current) {
      return getAppRoot() + "factory/factories_index.php";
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

      // Valid candidate found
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

  return {
    recordCurrentPage,
    getBackTarget,
    navigateBack,
    markFormCompleted,
    getStack,
    getCompletedForms
  };
})();

// ==========================================
// TEST SUITE: 7 SCENARIOS
// ==========================================
console.log("=== بدء اختبار السيناريوهات السبعة للرجوع الذكي ===");

// Scenario 1:
// 1. فتح قائمة، ثم إضافة سجل وحفظه، ثم الانتقال إلى قسم آخر والضغط على الرجوع.
console.log("\n[اختبار 1]: فتح قائمة -> إضافة سجل وحفظه -> الانتقال لقسم آخر -> الرجوع");
// Reset
sessionStorage.removeItem("saratex_smart_nav_stack");
sessionStorage.removeItem("saratex_completed_forms");
currentHref = "http://localhost/clothing_factory/employees/employees_index.php";
SmartBackNavigation.recordCurrentPage();

currentReferrer = currentHref;
currentHref = "http://localhost/clothing_factory/employees/employees_add.php";
sessionStorage.setItem("app_post_submission_intent", JSON.stringify({ type: "add", fromUrl: currentHref }));
SmartBackNavigation.recordCurrentPage();

// Form saves -> redirects to employees_index.php?success=added
currentReferrer = currentHref;
currentHref = "http://localhost/clothing_factory/employees/employees_index.php?success=added";
SmartBackNavigation.recordCurrentPage();

// Navigate to another department: expenses/daily_expenses_index.php
currentReferrer = currentHref;
currentHref = "http://localhost/clothing_factory/expenses/daily_expenses_index.php";
SmartBackNavigation.recordCurrentPage();

const backT1 = SmartBackNavigation.getBackTarget();
console.log("الوجهة المحسوبة:", backT1);
assert.strictEqual(backT1, "/clothing_factory/employees/employees_index.php", "يجب أن يعود لقائمة العاملين متجاوزاً فورم الإضافة تماماً!");
console.log("PASS: اختبار 1 نجح 100%");

// Scenario 2:
// 2. فتح قائمة، ثم تعديل سجل وحفظ التعديل، ثم التنقل إلى صفحة أخرى والرجوع.
console.log("\n[اختبار 2]: فتح قائمة -> تعديل سجل وحفظه -> التنقل لصفحة أخرى -> الرجوع");
sessionStorage.removeItem("saratex_smart_nav_stack");
sessionStorage.removeItem("saratex_completed_forms");
currentHref = "http://localhost/clothing_factory/materials/raw_materials_index.php";
SmartBackNavigation.recordCurrentPage();

currentReferrer = currentHref;
currentHref = "http://localhost/clothing_factory/materials/raw_materials_edit.php?id=3";
sessionStorage.setItem("app_post_submission_intent", JSON.stringify({ type: "edit", fromUrl: currentHref }));
SmartBackNavigation.recordCurrentPage();

// Saves -> redirects to raw_materials_index.php?success=updated
currentReferrer = currentHref;
currentHref = "http://localhost/clothing_factory/materials/raw_materials_index.php?success=updated";
SmartBackNavigation.recordCurrentPage();

// Navigate to sales/products_index.php
currentReferrer = currentHref;
currentHref = "http://localhost/clothing_factory/sales/products_index.php";
SmartBackNavigation.recordCurrentPage();

const backT2 = SmartBackNavigation.getBackTarget();
console.log("الوجهة المحسوبة:", backT2);
assert.strictEqual(backT2, "/clothing_factory/materials/raw_materials_index.php", "يجب أن يعود لقائمة المواد الخام متجاوزاً فورم التعديل المكتمل!");
console.log("PASS: اختبار 2 نجح 100%");

// Scenario 3:
// 3. فتح صفحة تفاصيل والرجوع إلى القائمة المناسبة.
console.log("\n[اختبار 3]: فتح صفحة تفاصيل من قائمة والرجوع إلى القائمة");
sessionStorage.removeItem("saratex_smart_nav_stack");
sessionStorage.removeItem("saratex_completed_forms");
currentHref = "http://localhost/clothing_factory/suppliers/debts_and_receivables.php";
SmartBackNavigation.recordCurrentPage();

currentReferrer = currentHref;
currentHref = "http://localhost/clothing_factory/suppliers/debts_details.php?supplier_id=5";
SmartBackNavigation.recordCurrentPage();

const backT3 = SmartBackNavigation.getBackTarget();
console.log("الوجهة المحسوبة:", backT3);
assert.strictEqual(backT3, "/clothing_factory/suppliers/debts_and_receivables.php", "يجب أن يعود لقائمة الديون والمستحقات!");
console.log("PASS: اختبار 3 نجح 100%");

// Nested detail test:
currentReferrer = currentHref;
currentHref = "http://localhost/clothing_factory/factory/factories_index.php";
SmartBackNavigation.recordCurrentPage();
currentHref = "http://localhost/clothing_factory/factory/factory_details.php?id=2";
SmartBackNavigation.recordCurrentPage();
currentHref = "http://localhost/clothing_factory/factory/factory_outputs.php?factory_id=2";
SmartBackNavigation.recordCurrentPage();
const backT3Nested = SmartBackNavigation.getBackTarget();
console.log("الوجهة المحسوبة من مخرجات المصنع:", backT3Nested);
assert.strictEqual(backT3Nested, "/clothing_factory/factory/factory_details.php?id=2", "يجب أن يعود لتفاصيل المصنع!");
console.log("PASS: اختبار 3 المتداخل نجح 100%");

// Scenario 4:
// 4. إلغاء الإضافة أو التعديل قبل الحفظ.
console.log("\n[اختبار 4]: إلغاء الإضافة أو التعديل قبل الحفظ");
sessionStorage.removeItem("saratex_smart_nav_stack");
sessionStorage.removeItem("saratex_completed_forms");
currentHref = "http://localhost/clothing_factory/sales/sold_products_index.php";
SmartBackNavigation.recordCurrentPage();

currentReferrer = currentHref;
currentHref = "http://localhost/clothing_factory/sales/sold_products_add.php";
SmartBackNavigation.recordCurrentPage();

// User clicks back without saving
const backT4 = SmartBackNavigation.getBackTarget();
console.log("الوجهة المحسوبة عند إلغاء الإضافة:", backT4);
assert.strictEqual(backT4, "/clothing_factory/sales/sold_products_index.php", "يجب أن يعود للصفحة التي بدأ منها!");
console.log("PASS: اختبار 4 نجح 100%");

// Scenario 5:
// 5. فشل عملية الحفظ.
console.log("\n[اختبار 5]: فشل عملية الحفظ لوجود أخطاء");
sessionStorage.removeItem("saratex_smart_nav_stack");
sessionStorage.removeItem("saratex_completed_forms");
currentHref = "http://localhost/clothing_factory/employees/employees_index.php";
SmartBackNavigation.recordCurrentPage();

currentReferrer = currentHref;
currentHref = "http://localhost/clothing_factory/employees/employees_add.php";
SmartBackNavigation.recordCurrentPage();

// Submission fails with active errors
activeErrors = true;
SmartBackNavigation.recordCurrentPage(); // Reloaded with errors
const completed = SmartBackNavigation.getCompletedForms();
assert.strictEqual(Boolean(completed["/clothing_factory/employees/employees_add.php"]), false, "الفورم لا يعتبر مكتملاً عند الفشل!");
const backT5 = SmartBackNavigation.getBackTarget();
console.log("الوجهة المحسوبة عند فشل الحفظ والضغط على الرجوع:", backT5);
assert.strictEqual(backT5, "/clothing_factory/employees/employees_index.php", "يجب أن يعود للصفحة التي بدأ منها كإلغاء للعملية!");
activeErrors = false;
console.log("PASS: اختبار 5 نجح 100%");

// Scenario 6:
// 6. فتح صفحة مباشرة دون المرور بصفحة سابقة داخل النظام.
console.log("\n[اختبار 6]: فتح صفحة مباشرة دون سجل سابق");
sessionStorage.removeItem("saratex_smart_nav_stack");
sessionStorage.removeItem("saratex_completed_forms");
currentReferrer = "";
currentHref = "http://localhost/clothing_factory/sales/sold_products_private_invoice_edit.php?id=7&client_id=4";
SmartBackNavigation.recordCurrentPage();

const backT6 = SmartBackNavigation.getBackTarget();
console.log("الوجهة المحسوبة للدخول المباشر:", backT6);
assert.strictEqual(backT6, "/clothing_factory/sales/sold_products_private_view.php?client_id=4", "يجب أن يحدد كشف حساب العميل كوجهة احتياطية منطقية!");
console.log("PASS: اختبار 6 نجح 100%");

// Scenario 7:
// 7. التنقل بين عدة أقسام متتالية والتأكد من عدم المرور بالخطوات القديمة واحدة تلو الأخرى.
console.log("\n[اختبار 7]: التنقل بين عدة أقسام ومنع حلقات التكرار");
sessionStorage.removeItem("saratex_smart_nav_stack");
sessionStorage.removeItem("saratex_completed_forms");
const pathSeq = [
  "http://localhost/clothing_factory/factory/factories_index.php",
  "http://localhost/clothing_factory/employees/employees_index.php",
  "http://localhost/clothing_factory/attendance/attendance_index.php",
  "http://localhost/clothing_factory/salaries/salaries_index.php"
];
for (const p of pathSeq) {
  currentHref = p;
  SmartBackNavigation.recordCurrentPage();
}

const backT7_1 = SmartBackNavigation.getBackTarget();
console.log("الرجوع من المرتبات:", backT7_1);
assert.strictEqual(backT7_1, "/clothing_factory/attendance/attendance_index.php");

currentHref = "http://localhost" + backT7_1;
const backT7_2 = SmartBackNavigation.getBackTarget();
console.log("الرجوع من الحضور:", backT7_2);
assert.strictEqual(backT7_2, "/clothing_factory/employees/employees_index.php");

console.log("PASS: اختبار 7 نجح 100%");
console.log("\n=== جميع السيناريوهات السبعة نجحت بنسبة 100% ===");

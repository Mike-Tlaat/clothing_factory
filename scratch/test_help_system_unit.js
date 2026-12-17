const fs = require('fs');
const path = require('path');
const vm = require('vm');

console.log("=== Testing Sara Tex Help System & Data Integrity ===");

// 1. Read help-data.js
const helpDataPath = path.join(__dirname, '..', 'assets', 'js', 'core', 'help-data.js');
const helpDataCode = fs.readFileSync(helpDataPath, 'utf8');

const sandbox = {
  window: {},
  document: {
    title: 'نظام المصنع',
    querySelector: () => null,
    querySelectorAll: () => []
  }
};
vm.createContext(sandbox);

try {
  vm.runInContext(helpDataCode, sandbox);
  console.log("PASS: help-data.js parsed and executed without syntax errors.");
} catch (err) {
  console.error("FAIL: syntax error in help-data.js:", err);
  process.exit(1);
}

const registry = sandbox.window.__APP_HELP_DATABASE__;
const getHelpForPage = sandbox.window.__APP_GET_PAGE_HELP__;

if (!registry || typeof registry !== 'object') {
  console.error("FAIL: __APP_HELP_DATABASE__ not found on window!");
  process.exit(1);
}

const keys = Object.keys(registry);
console.log(`PASS: Found ${keys.length} curated page guides in __APP_HELP_DATABASE__.`);

let errors = 0;
let actionCount = 0;
let fieldCount = 0;
let calcCount = 0;

keys.forEach(key => {
  const item = registry[key];
  if (!item.title) {
    console.error(`FAIL [${key}]: Missing title`);
    errors++;
  }
  if (!item.module) {
    console.error(`FAIL [${key}]: Missing module`);
    errors++;
  }
  if (!item.overview) {
    console.error(`FAIL [${key}]: Missing overview`);
    errors++;
  }
  if (item.actions && Array.isArray(item.actions)) {
    actionCount += item.actions.length;
    item.actions.forEach((act, idx) => {
      if (!act.name || !act.desc) {
        console.error(`FAIL [${key}]: Action #${idx} missing name or desc`);
        errors++;
      }
    });
  }
  if (item.fields && Array.isArray(item.fields)) {
    fieldCount += item.fields.length;
    item.fields.forEach((fld, idx) => {
      if (!fld.name || !fld.desc) {
        console.error(`FAIL [${key}]: Field #${idx} missing name or desc`);
        errors++;
      }
    });
  }
  if (item.formulas && Array.isArray(item.formulas)) {
    calcCount += item.formulas.length;
    item.formulas.forEach((c, idx) => {
      if (!c.title || !c.code) {
        console.error(`FAIL [${key}]: Calculation #${idx} missing title or code`);
        errors++;
      }
    });
  }
});

console.log(`Statistics:
- Curated Pages: ${keys.length}
- Documented Actions/Buttons: ${actionCount}
- Documented Fields/Columns: ${fieldCount}
- Documented Mathematical Calculations/Formulas: ${calcCount}
- Validation Errors: ${errors}
`);

if (errors === 0) {
  console.log("PASS: All page definitions are 100% compliant and complete!");
} else {
  console.error(`FAIL: Encountered ${errors} validation errors.`);
  process.exit(1);
}

// Test retrieval
console.log("\n=== Testing Page Resolution & Fallback ===");
const testRetrievals = [
  'expenses/daily_expenses_index.php',
  'daily_expenses_index.php',
  'daily_expenses_index',
  'employees/employees_index.php',
  'factory/calculate_difference.php',
  'salaries/salaries_index.php',
  'sales/products_index.php',
  'unknown_random_page_999.php'
];

testRetrievals.forEach(page => {
  const result = getHelpForPage(page);
  if (!result || !result.title || !result.overview) {
    console.error(`FAIL: getHelpForPage('${page}') failed to return valid data.`);
    process.exit(1);
  }
  console.log(`PASS: getHelpForPage('${page}') -> [${result.module}] ${result.title}`);
});

console.log("\n=== All Help Data Unit Tests Passed Successfully! ===");

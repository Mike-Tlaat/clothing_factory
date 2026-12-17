const fs = require('fs');
const vm = require('vm');

console.log("=== تشغيل اختبار شامل ودقيق لمنطق app.js بعد الإصلاح 100% ===");

class MockElement {
    constructor(tagName) {
        this.tagName = tagName.toUpperCase();
        this.nodeType = 1;
        this.children = [];
        this.classList = {
            _classes: new Set(),
            add(c) { this._classes.add(c); },
            remove(c) { this._classes.delete(c); },
            contains(c) { return this._classes.has(c); }
        };
        this.attributes = {};
        this.dataset = {};
        this.textContent = '';
        this.value = '';
        this.innerHTML = '';
        this.style = {};
        this.form = null;
        this.type = (this.tagName === 'BUTTON' || this.tagName === 'INPUT') ? 'submit' : '';
    }

    setAttribute(k, v) { this.attributes[k] = String(v); }
    getAttribute(k) { return this.attributes[k] !== undefined ? this.attributes[k] : null; }
    removeAttribute(k) { delete this.attributes[k]; }
    hasAttribute(k) { return this.attributes[k] !== undefined; }

    closest(sel) {
        if (sel === '#appConfirmModal') return null;
        if (sel === 'form' && this.form) return this.form;
        if (sel.includes('.edit-form') && this._inEditForm) return this._inEditForm;
        return null;
    }

    querySelector(sel) {
        if (sel.includes('.fa-trash') && this._hasTrash) return {};
        if (sel.includes('.fa-edit') && this._hasEdit) return {};
        if (sel.includes('input[name*="delete"]') && this._hasDeleteInput) return {};
        if (sel.includes('input[type="hidden"][name*="add"]') && this._hasAddHidden) return {};
        return null;
    }

    querySelectorAll(sel) {
        return [];
    }
}

const appCode = fs.readFileSync('c:/xampp/htdocs/clothing_factory/assets/js/core/app.js', 'utf8');

function extractFn(name) {
    const regex = new RegExp(`function ${name}\\s*\\([\\s\\S]*?\\n  \\}`);
    const match = appCode.match(regex);
    if (!match) {
        console.error(`FAIL: Could not extract ${name}!`);
        process.exit(1);
    }
    return match[0];
}

const isDeleteTriggerCode = extractFn('isDeleteTrigger');
const isEditSubmitTriggerCode = extractFn('isEditSubmitTrigger');
const isAddSubmitTriggerCode = extractFn('isAddSubmitTrigger');

const mockWindow = {
    location: {
        pathname: '/clothing_factory/employees/employees_index.php',
        search: '',
        href: 'http://localhost/clothing_factory/employees/employees_index.php'
    }
};

const sandbox = {
    Node: { ELEMENT_NODE: 1 },
    Element: MockElement,
    window: mockWindow
};
vm.createContext(sandbox);
vm.runInContext(isDeleteTriggerCode, sandbox);
vm.runInContext(isEditSubmitTriggerCode, sandbox);
vm.runInContext(isAddSubmitTriggerCode, sandbox);

const isDeleteTrigger = sandbox.isDeleteTrigger;
const isEditSubmitTrigger = sandbox.isEditSubmitTrigger;
const isAddSubmitTrigger = sandbox.isAddSubmitTrigger;

let testsPassed = 0;
let testsTotal = 0;

function assert(condition, testName) {
    testsTotal++;
    if (condition) {
        console.log(`[PASS] ${testName}`);
        testsPassed++;
    } else {
        console.error(`[FAIL] ${testName}`);
    }
}

console.log("\n--- 1. اختبارات روابط التنقل والأزرار التفاعلية (عدم إظهار أي تأكيد عند الدخول أو الفتح) ---");

// Test 1: Navigation link <a> to edit page
const navEditLink = new MockElement('A');
navEditLink.setAttribute('href', 'factory_advance_edit.php?id=1');
navEditLink.textContent = 'تعديل';
navEditLink.setAttribute('title', 'تعديل');
assert(isEditSubmitTrigger(navEditLink, null) === false, "رابط الانتقال لصفحة التعديل <a> لا يطلب تأكيد تعديل");
assert(isDeleteTrigger(navEditLink) === false, "رابط الانتقال لصفحة التعديل <a> ليس حذفاً");

// Test 2: Toggle edit form button (onclick="toggleEditForm(...)")
const toggleBtn = new MockElement('BUTTON');
toggleBtn.textContent = 'تعديل';
toggleBtn.type = 'button';
toggleBtn.setAttribute('onclick', "toggleEditForm('factory-edit-1')");
assert(isEditSubmitTrigger(toggleBtn, null) === false, "زر فتح فورم التعديل toggleEditForm لا يطلب أي تأكيد");
assert(isDeleteTrigger(toggleBtn) === false, "زر فتح فورم التعديل ليس حذفاً");

// Test 3: Date filter / refresh button
const filterBtn = new MockElement('BUTTON');
filterBtn.textContent = 'تحديث الفترة';
filterBtn.type = 'submit';
assert(isEditSubmitTrigger(filterBtn, null) === false, "زر تحديث الفترة لا يطلب تأكيد تعديل");
assert(isDeleteTrigger(filterBtn) === false, "زر تحديث الفترة ليس حذفاً");

const filterAccountBtn = new MockElement('BUTTON');
filterAccountBtn.textContent = 'تحديث الحساب';
filterAccountBtn.type = 'submit';
assert(isEditSubmitTrigger(filterAccountBtn, null) === false, "زر تحديث الحساب لا يطلب تأكيد تعديل");
assert(isDeleteTrigger(filterAccountBtn) === false, "زر تحديث الحساب ليس حذفاً");

console.log("\n--- 2. اختبارات أزرار حفظ التعديل (طلب تأكيد التعديل قبل الحفظ، ومنع رسالة الحذف الخطأ) ---");

// Test 4: Save button on edit page (factory_advance_edit.php)
mockWindow.location.pathname = '/clothing_factory/factory/factory_advance_edit.php';
const editPageForm = new MockElement('FORM');
editPageForm.method = 'POST';

const saveEditBtn = new MockElement('BUTTON');
saveEditBtn.textContent = 'حفظ التعديلات';
saveEditBtn.type = 'submit';
saveEditBtn.form = editPageForm;
assert(isEditSubmitTrigger(saveEditBtn, editPageForm) === true, "زر حفظ التعديلات في صفحة التعديل يطلب تأكيد التعديل");
assert(isDeleteTrigger(saveEditBtn) === false, "زر حفظ التعديلات ليس حذفاً على الإطلاق");

// Test 5: Form containing BOTH edit button and delete button/input
const mixedForm = new MockElement('FORM');
mixedForm.method = 'POST';
mixedForm._hasDeleteInput = true; // Form contains a hidden delete input or delete button

const updateBtn = new MockElement('BUTTON');
updateBtn.textContent = 'حفظ';
updateBtn.name = 'update_factory_advance';
updateBtn.type = 'submit';
updateBtn.form = mixedForm;

assert(isEditSubmitTrigger(updateBtn, mixedForm) === true, "زر التحديث داخل فورم مشترك يتم تصنيفه كتعديل");
assert(isDeleteTrigger(updateBtn) === false, "زر التحديث لا يتم تصنيفه كحذف أبداً حتى لو احتوى الفورم على عناصر حذف");

// Test 6: In-line edit form button
mockWindow.location.pathname = '/clothing_factory/suppliers/debts_details.php';
const inlineEditContainer = new MockElement('DIV');
inlineEditContainer.classList.add('edit-form');
const inlineForm = new MockElement('FORM');
inlineForm.method = 'POST';
const inlineSaveBtn = new MockElement('BUTTON');
inlineSaveBtn.textContent = 'حفظ';
inlineSaveBtn.type = 'submit';
inlineSaveBtn.form = inlineForm;
inlineSaveBtn._inEditForm = inlineEditContainer;
assert(isEditSubmitTrigger(inlineSaveBtn, inlineForm) === true, "زر الحفظ داخل فورم تعديل مدمج يطلب تأكيد التعديل");

console.log("\n--- 3. اختبارات أزرار الإضافة (تصنيف الإضافة بنجاح لعرض كارت النجاح) ---");

// Test 7: Add advance button on factory_advance_details.php
mockWindow.location.pathname = '/clothing_factory/factory/factory_advance_details.php';
const addAdvForm = new MockElement('FORM');
addAdvForm.method = 'POST';
addAdvForm._hasAddHidden = true;

const addAdvBtn = new MockElement('BUTTON');
addAdvBtn.textContent = 'تسجيل الحركة الآن';
addAdvBtn.type = 'submit';
addAdvBtn.form = addAdvForm;

assert(isEditSubmitTrigger(addAdvBtn, addAdvForm) === false, "زر إضافة سلفة ليس تعديلاً");
assert(isDeleteTrigger(addAdvBtn) === false, "زر إضافة سلفة ليس حذفاً");
assert(isAddSubmitTrigger(addAdvBtn, addAdvForm) === true, "زر تسجيل الحركة الآن يصنف كإضافة لإظهار كارت النجاح");

// Test 8: Output add button on factory_outputs.php
mockWindow.location.pathname = '/clothing_factory/factory/factory_outputs.php';
const addOutputForm = new MockElement('FORM');
addOutputForm.method = 'POST';
const addOutputBtn = new MockElement('BUTTON');
addOutputBtn.textContent = 'حفظ الخروج';
addOutputBtn.name = 'add_output';
addOutputBtn.type = 'submit';
addOutputBtn.form = addOutputForm;

assert(isAddSubmitTrigger(addOutputBtn, addOutputForm) === true, "زر حفظ الخروج يصنف كإضافة");

console.log("\n--- 4. اختبارات أزرار الحذف الحقيقية ---");

// Test 9: Genuine delete button
const deleteBtn = new MockElement('BUTTON');
deleteBtn.textContent = 'حذف';
deleteBtn.name = 'delete_id';
deleteBtn.type = 'submit';
deleteBtn._hasTrash = true;
assert(isDeleteTrigger(deleteBtn) === true, "زر الحذف الحقيقي يطلب تأكيد الحذف");
assert(isEditSubmitTrigger(deleteBtn, null) === false, "زر الحذف ليس تعديلاً");
assert(isAddSubmitTrigger(deleteBtn, null) === false, "زر الحذف ليس إضافة");

console.log("\n--- 4.1 اختبارات روابط وأزرار عرض تفاصيل الديون والمسحوبات ---");

// Test 9.1: Debts and withdrawals link (<a href="debts_details.php?type=debts">عرض تفاصيل الديون والمسحوبات</a>)
const debtsDetailsLink = new MockElement('A');
debtsDetailsLink.setAttribute('href', 'debts_details.php?type=debts');
debtsDetailsLink.textContent = 'عرض تفاصيل الديون والمسحوبات';
assert(isDeleteTrigger(debtsDetailsLink) === false, "رابط عرض تفاصيل الديون والمسحوبات ليس حذفاً نهائياً");
assert(isEditSubmitTrigger(debtsDetailsLink, null) === false, "رابط عرض تفاصيل الديون والمسحوبات ليس تعديلاً");

// Test 9.2: Receivables and advances link (<a href="debts_details.php?type=receivables">عرض تفاصيل المستحقات والسُلف</a>)
const recvDetailsLink = new MockElement('A');
recvDetailsLink.setAttribute('href', 'debts_details.php?type=receivables');
recvDetailsLink.textContent = 'عرض تفاصيل المستحقات والسُلف';
assert(isDeleteTrigger(recvDetailsLink) === false, "رابط عرض تفاصيل المستحقات والسُلف ليس حذفاً");

// Test 9.3: Withdrawals button without link
const withdrawalsBtn = new MockElement('BUTTON');
withdrawalsBtn.type = 'button';
withdrawalsBtn.textContent = 'عرض المسحوبات';
assert(isDeleteTrigger(withdrawalsBtn) === false, "زر عرض المسحوبات ليس حذفاً");

// Test 9.4: Legitimate delete link (<a href="employee_delete.php?id=1"><i class="fa-trash"></i> حذف</a>)
const legitDeleteLink = new MockElement('A');
legitDeleteLink.setAttribute('href', 'employee_delete.php?id=1');
legitDeleteLink.textContent = 'حذف السجل';
legitDeleteLink._hasTrash = true;
assert(isDeleteTrigger(legitDeleteLink) === true, "رابط الحذف الحقيقي الذي يشير لسكربت حذف وبأيقونة سلة يطلب تأكيد الحذف");

console.log("\n--- 5. اختبارات دقة المعالجة في app.js ---");

assert(appCode.includes('activeErrors.length > 0'), "التحقق من وجود أخطاء في الصفحة يفحص الأخطاء النشطة المرئية فقط");
assert(appCode.includes('isAdd && !hasConfirm'), "أزرار الإضافة تسجل نية الإضافة مباشرة لمنع ضياع كارت النجاح بعد التحويل");
assert(appCode.includes('title = "تأكيد التعديل"'), "مودال تأكيد التعديل يحمل عنوان تأكيد التعديل");
assert(appCode.includes('confirmText = "تأكيد التعديل"'), "زر المودال يحمل تأكيد التعديل");
assert(appCode.includes('detectedTitle = "تم التعديل بنجاح"'), "كارت نجاح التعديل يحمل: تم التعديل بنجاح");
assert(appCode.includes('detectedTitle = "تمت الإضافة بنجاح"'), "كارت نجاح الإضافة يحمل: تمت الإضافة بنجاح");

console.log(`\n========================================`);
console.log(`النتيجة الإجمالية: نجح ${testsPassed} من أصل ${testsTotal} اختبار`);
if (testsPassed === testsTotal) {
    console.log(" جميع الاختبارات اجتازت بنسبة 100% بنجاح تام!");
} else {
    console.error("فشل في بعض الاختبارات!");
    process.exit(1);
}

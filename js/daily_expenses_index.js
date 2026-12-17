/*
 * daily_expenses_index.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
function toggleAdvanceFields() {
    const advanceType = document.getElementById('advance_type').value;
    document.getElementById('employee_field').style.display = advanceType === 'employee' ? 'block' : 'none';
    document.getElementById('factory_field').style.display = advanceType === 'factory' ? 'block' : 'none';
    document.getElementById('supplier_field').style.display = advanceType === 'supplier' ? 'block' : 'none';
    
    document.getElementById('employee_search').value = '';
    document.getElementById('factory_search').value = '';
    document.getElementById('supplier_search').value = '';
    filterSelect('employee_search', 'employee_select');
    filterSelect('factory_search', 'factory_select');
    filterSelect('supplier_search', 'supplier_select');
    toggleDailyExpenseRepayFields();
    toggleDailyExpenseFactoryRepayFields();
    toggleDailyExpenseSupplierRepayFields();
}

function filterSelect(searchId, selectId) {
    const searchInput = document.getElementById(searchId).value.toLowerCase();
    const select = document.getElementById(selectId);
    const options = select.getElementsByTagName('option');

    for (let i = 0; i < options.length; i++) {
        const text = options[i].textContent.toLowerCase();
        options[i].style.display = text.includes(searchInput) || options[i].value === '' ? '' : 'none';
    }
}

function toggleDailyExpenseRepayFields() {
    const typeEl = document.getElementById('advance_type_employee');
    const box = document.getElementById('employee_repay_method_box');
    const salaryBox = document.getElementById('employee_salary_date_box');
    if (!typeEl || !box) return;

    if (typeEl.value === 'repay') {
        box.style.display = 'block';
        toggleDailyExpenseSalaryDate();
    } else {
        box.style.display = 'none';
        if (salaryBox) salaryBox.style.display = 'none';
    }
}

function toggleDailyExpenseSalaryDate() {
    const typeEl = document.getElementById('advance_type_employee');
    const methodEl = document.getElementById('employee_repay_method');
    const salaryBox = document.getElementById('employee_salary_date_box');
    if (!typeEl || !methodEl || !salaryBox) return;

    if (typeEl.value === 'repay' && methodEl.value === 'salary') {
        salaryBox.style.display = 'block';
    } else {
        salaryBox.style.display = 'none';
    }
}

function toggleDailyExpenseFactoryRepayFields() {
    const typeEl = document.getElementById('advance_type_factory');
    const box = document.getElementById('factory_repay_method_box');
    const label = document.getElementById('factory_repay_method_label');
    const select = document.getElementById('factory_repay_method');
    if (!typeEl || !box) return;
    box.style.display = 'block';
    if (label && select) {
        if (typeEl.value === 'withdrawal') {
            label.innerHTML = '<i class="fas fa-sliders-h"></i> طريقة معالجة رد السُلفة:';
            select.options[0].text = 'حسابها وإضافتها للوارد في المصاريف اليومية (الخزينة)';
            select.options[1].text = 'حسابها في السلف فقط (بدون إضافة للمصاريف اليومية)';
        } else {
            label.innerHTML = '<i class="fas fa-sliders-h"></i> طريقة احتساب السُلفة:';
            select.options[0].text = 'احتسابها في المصاريف اليومية (الخزينة)';
            select.options[1].text = 'احتسابها في السلف فقط (بدون إضافة للمصاريف اليومية)';
        }
    }
}

function toggleDailyExpenseSupplierRepayFields() {
    const typeEl = document.getElementById('advance_type_supplier');
    const box = document.getElementById('supplier_repay_method_box');
    const label = document.getElementById('supplier_repay_method_label');
    const select = document.getElementById('supplier_repay_method');
    if (!typeEl || !box) return;
    box.style.display = 'block';
    if (label && select) {
        if (typeEl.value === 'withdrawal') {
            label.innerHTML = '<i class="fas fa-sliders-h"></i> طريقة معالجة رد السُلفة:';
            select.options[0].text = 'حسابها وإضافتها للوارد في المصاريف اليومية (الخزينة)';
            select.options[1].text = 'حسابها في السلف فقط (بدون إضافة للمصاريف اليومية)';
        } else {
            label.innerHTML = '<i class="fas fa-sliders-h"></i> طريقة احتساب السُلفة:';
            select.options[0].text = 'احتسابها في المصاريف اليومية (الخزينة)';
            select.options[1].text = 'احتسابها في السلف فقط (بدون إضافة للمصاريف اليومية)';
        }
    }
}

window.filterSelect = filterSelect;
window.toggleAdvanceFields = toggleAdvanceFields;
window.toggleDailyExpenseRepayFields = toggleDailyExpenseRepayFields;
window.toggleDailyExpenseSalaryDate = toggleDailyExpenseSalaryDate;
window.toggleDailyExpenseFactoryRepayFields = toggleDailyExpenseFactoryRepayFields;
window.toggleDailyExpenseSupplierRepayFields = toggleDailyExpenseSupplierRepayFields;
})();

/*
 * debts_details.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
function showSection(section) {
    document.getElementById('factories').style.display = section === 'factories' ? 'block' : 'none';
    document.getElementById('suppliers').style.display = section === 'suppliers' ? 'block' : 'none';
}

function filterTable(inputId, tableId) {
    const input = document.getElementById(inputId);
    const table = document.getElementById(tableId);
    const rows = table.getElementsByTagName('tr');

    input.addEventListener('input', () => {
        const filter = input.value.toLowerCase();
        for (let i = 1; i < rows.length; i++) { // تبدأ من 1 لتخطي رأس الجدول
            const row = rows[i];
            const name = row.getAttribute('data-name') || '';
            // إظهار أو إخفاء الصف بناءً على تطابق البحث
            row.style.display = name.includes(filter) ? '' : 'none';
            // إذا كان الصف مرئيًا، التأكد من إظهار الجدول الداخلي وجميع محتوياته
            if (name.includes(filter)) {
                const cell = row.querySelector('td:last-child'); // الخلية التي تحتوي على الجدول الداخلي
                const nestedTable = cell.querySelector('.nested-table');
                if (cell && nestedTable) {
                    cell.style.display = 'table-cell'; // التأكد من إظهار الخلية
                    nestedTable.style.display = 'table'; // إظهار الجدول الداخلي
                    // إظهار جميع الصفوف داخل الجدول الداخلي
                    const nestedRows = nestedTable.getElementsByTagName('tr');
                    for (let j = 0; j < nestedRows.length; j++) {
                        nestedRows[j].style.display = 'table-row';
                    }
                }
            }
        }
    });
}

function toggleEditForm(formId) {
    const form = document.getElementById(formId);
    form.classList.toggle('active');
}

filterTable('factory-search', 'factory-table');
filterTable('supplier-search', 'supplier-table');

document.addEventListener('DOMContentLoaded', () => {
    showSection('factories');
});

window.showSection = showSection;
window.toggleEditForm = toggleEditForm;
})();

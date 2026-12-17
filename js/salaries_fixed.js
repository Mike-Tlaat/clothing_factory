/*
 * salaries_fixed.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
function filterFixedCandidates() {
    const searchValue = document.getElementById('fixed_employee_search').value.toLowerCase().trim();
    const select = document.getElementById('employee_id_select');
    const options = select.options;

    for (let i = 1; i < options.length; i++) {
        const optionText = options[i].text.toLowerCase();
        const isVisible = optionText.includes(searchValue);
        options[i].style.display = isVisible ? '' : 'none';
    }
}

function filterFixedEmployeesList() {
    const searchValue = (document.getElementById('fixed_list_search')?.value || '').toLowerCase().trim();
    const rows = document.querySelectorAll('.fixed-employee-row');

    rows.forEach((row) => {
        const rowText = (row.getAttribute('data-search') || '').toLowerCase();
        const visible = searchValue === '' || rowText.includes(searchValue);
        row.style.display = visible ? '' : 'none';
    });
}

window.filterFixedCandidates = filterFixedCandidates;
window.filterFixedEmployeesList = filterFixedEmployeesList;
})();

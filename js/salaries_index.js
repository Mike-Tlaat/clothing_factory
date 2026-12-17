/*
 * salaries_index.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
function filterEmployees() {
    const searchInput = document.getElementById('employee_search').value.toLowerCase();
    const table = document.getElementById('employees_table');
    const rows = table.getElementsByTagName('tr');

    for (let i = 1; i < rows.length; i++) {
        const nameCell = rows[i].getElementsByTagName('td')[0];
        const name = nameCell.textContent.toLowerCase();
        rows[i].style.display = name.includes(searchInput) ? '' : 'none';
    }
}

window.filterEmployees = filterEmployees;
})();

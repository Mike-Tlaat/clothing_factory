/*
 * employee_advances.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
function filterTable() {
    let input = document.getElementById('searchInput').value.toLowerCase();
    let table = document.getElementById('employeesTable');
    let rows = table.getElementsByTagName('tr');
    for (let i = 1; i < rows.length; i++) {
        let cells = rows[i].getElementsByTagName('td');
        let name = cells[1].textContent.toLowerCase();
        let type = cells[2].textContent.toLowerCase();
        let gender = cells[3].textContent.toLowerCase();
        rows[i].style.display = (name.includes(input) || type.includes(input) || gender.includes(input)) ? '' : 'none';
    }
}

window.filterTable = filterTable;
})();

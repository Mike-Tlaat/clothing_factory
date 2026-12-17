/*
 * factories_index.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
function showEditForm(id) {
    document.getElementById('edit-form-' + id).style.display = 'table-row';
}
function hideEditForm(id) {
    document.getElementById('edit-form-' + id).style.display = 'none';
}
function filterTable() {
    let input = document.getElementById('searchInput').value.toLowerCase();
    let table = document.getElementById('factoriesTable');
    let rows = table.getElementsByTagName('tr');
    for (let i = 1; i < rows.length; i++) {
        if (rows[i].className === 'edit-form') continue;
        let cells = rows[i].getElementsByTagName('td');
        let name = cells[1].textContent.toLowerCase();
        let phone = cells[2].textContent.toLowerCase();
        rows[i].style.display = (name.includes(input) || phone.includes(input)) ? '' : 'none';
    }
}

window.filterTable = filterTable;
window.hideEditForm = hideEditForm;
window.showEditForm = showEditForm;
})();

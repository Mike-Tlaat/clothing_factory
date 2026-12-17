/*
 * supplier_advances.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
function filterTable() {
    const input = document.getElementById('searchInput').value.toLowerCase();
    const rows = document.querySelectorAll('#suppliersTable tr:not(:first-child)');
    rows.forEach(row => {
        const name = row.cells[1]?.textContent?.toLowerCase() || '';
        const phone = row.cells[2]?.textContent?.toLowerCase() || '';
        row.style.display = name.includes(input) || phone.includes(input) ? '' : 'none';
    });
}

window.filterTable = filterTable;
})();

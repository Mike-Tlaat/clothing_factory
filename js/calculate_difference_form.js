/*
 * calculate_difference_form.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
document.getElementById('search-difference')?.addEventListener('input', function() {
    const filter = this.value.toLowerCase();
    const rows = document.querySelectorAll('#difference-table .difference-row');
    rows.forEach(row => {
        const itemName = row.cells[0].textContent.toLowerCase();
        row.style.display = itemName.includes(filter) ? '' : 'none';
    });
});
document.getElementById('item-search')?.addEventListener('input', function() {
    const filter = this.value.toLowerCase();
    const items = document.querySelectorAll('#item-list div');
    items.forEach(item => {
        const itemName = item.textContent.toLowerCase();
        item.style.display = itemName.includes(filter) ? '' : 'none';
    });
});

})();

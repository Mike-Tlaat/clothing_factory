/*
 * deduct_hours.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
document.getElementById('employee_search').addEventListener('input', function() {
    const searchValue = this.value.trim().toLowerCase();
    const select = document.getElementById('employee_id');
    const options = select.getElementsByTagName('option');

    for (let i = 0; i < options.length; i++) {
        const text = options[i].text.toLowerCase();
        const value = options[i].value;
        options[i].style.display = (value === '' || text.includes(searchValue)) ? '' : 'none';
    }
});

})();

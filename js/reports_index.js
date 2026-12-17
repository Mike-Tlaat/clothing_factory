/*
 * reports_index.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
function filterNames() {
    let input = document.getElementById('search').value.toLowerCase();
    let select = document.getElementById('employeeSelect');
    let options = select.getElementsByTagName('option');
    for (let i = 0; i < options.length; i++) {
        let optionText = options[i].textContent.toLowerCase();
        options[i].style.display = optionText.includes(input) || i === 0 ? '' : 'none';
    }
    if (select.selectedIndex > 0 && options[select.selectedIndex].style.display === 'none') {
        select.selectedIndex = 0;
    }
}

window.filterNames = filterNames;
})();

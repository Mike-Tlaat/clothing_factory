/*
 * calculate_difference.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
function calculateDifference() {
    const outputQty = parseInt(document.querySelector('[name="output_quantity"]').value) || 0;
    const returnQty = parseInt(document.querySelector('[name="return_quantity"]').value) || 0;
    document.getElementById('difference').value = outputQty - returnQty;
}

window.calculateDifference = calculateDifference;
})();

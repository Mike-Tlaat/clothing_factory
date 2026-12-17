/*
 * edit_return.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
document.querySelectorAll('input[name="quantity"], input[name="price_per_unit"]').forEach(input => {
    input.addEventListener('input', () => {
        const quantity = parseFloat(document.querySelector('[name="quantity"]').value) || 0;
        const price = parseFloat(document.querySelector('[name="price_per_unit"]').value) || 0;
        document.getElementById('return-total').textContent = (quantity * price).toFixed(2);
    });
});

})();

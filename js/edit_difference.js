/*
 * edit_difference.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
   document.querySelectorAll('input[name="output_quantity"], input[name="return_quantity"]').forEach(input => {
       input.addEventListener('input', () => {
           const output = parseFloat(document.querySelector('[name="output_quantity"]').value) || 0;
           const returnQty = parseFloat(document.querySelector('[name="return_quantity"]').value) || 0;
           document.getElementById('difference-total').textContent = (output - returnQty).toFixed(0);
       });
   });
   
})();

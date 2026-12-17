/*
 * edit_advance.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
   function toggleAdvanceType(select) {
       document.getElementById('thread-fields').style.display = select.value === 'thread' ? 'block' : 'none';
       document.getElementById('cash-fields').style.display = select.value === 'cash' ? 'block' : 'none';
   }
   document.querySelectorAll('input[name="thread_quantity"], input[name="thread_price_per_kg"]').forEach(input => {
       input.addEventListener('input', () => {
           const quantity = parseFloat(document.querySelector('[name="thread_quantity"]').value) || 0;
           const price = parseFloat(document.querySelector('[name="thread_price_per_kg"]').value) || 0;
           document.getElementById('thread-total').textContent = (quantity * price).toFixed(2);
       });
   });
const advanceTypeSelect = document.querySelector('select[name="type"]');
if (advanceTypeSelect) {
    toggleAdvanceType(advanceTypeSelect);
}
   
window.toggleAdvanceType = toggleAdvanceType;
})();

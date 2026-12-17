/*
 * edit_material.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
   function toggleMaterialOther(select, fieldId) {
       const materialOther = document.getElementById(fieldId);
       materialOther.style.display = select.value === 'أخرى' ? 'block' : 'none';
   }
   
window.toggleMaterialOther = toggleMaterialOther;
})();

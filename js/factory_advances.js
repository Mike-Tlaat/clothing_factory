/*
 * factory_advances.js — بحث حي وسريع لجدول سُلف المصانع
 */
(function () {
  const searchInput = document.getElementById('factorySearchInput');
  if (searchInput) {
    searchInput.addEventListener('input', function () {
      const query = this.value.trim().toLowerCase();
      const rows = document.querySelectorAll('#factoriesAdvancesTable tbody tr');
      rows.forEach((row) => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(query) ? '' : 'none';
      });
    });
  }
})();

/*
 * employees_index.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
        const toggleBulkOptionsButton = document.getElementById('toggle_bulk_options');
        const bulkOptionsPanel = document.getElementById('bulk_options_panel');

        toggleBulkOptionsButton.addEventListener('click', () => {
            bulkOptionsPanel.classList.toggle('is-hidden');
        });
    
})();

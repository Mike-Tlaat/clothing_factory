/*
 * صفحة إدارة طلبات الخصم — بحث فوري في قوائم الموظفين + التمرير التلقائي لقسم التعديل.
 */
(function () {
            const editSection = document.getElementById('edit-section');
            if (editSection) {
                editSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        
})();

(function () {
    function setupLiveSearch(inputId, selectId) {
        const searchInput = document.getElementById(inputId);
        const select = document.getElementById(selectId);
        if (!searchInput || !select) return;

        const originalOptions = Array.from(select.options);

        searchInput.addEventListener('input', function () {
            const query = this.value.toLowerCase().trim();
            select.innerHTML = '';

            originalOptions.forEach(function (option) {
                if (option.value === '') {
                    select.appendChild(option);
                    return;
                }

                const text = option.text.toLowerCase();
                if (query === '' || text.includes(query)) {
                    select.appendChild(option);
                }
            });
        });
    }

    setupLiveSearch('filter_employee_name_search', 'employee_id');
    setupLiveSearch('edit_employee_name_search', 'edit_employee_id');

})();

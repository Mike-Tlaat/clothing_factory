/*
 * sold_products_private_index.php — منطق فلترة وبحث جدول العملاء الخاصين.
 */
(function () {
    function normalizeArabic(text) {
        if (!text) return '';
        return String(text)
            .trim()
            .toLowerCase()
            .replace(/[أإآ]/g, 'ا')
            .replace(/ة/g, 'ه')
            .replace(/ى/g, 'ي')
            .replace(/[\u064B-\u065F]/g, '');
    }

    function filterClients() {
        const input = document.getElementById('client_search');
        if (!input) return;
        const searchVal = normalizeArabic(input.value);
        const rawVal = input.value.trim().toLowerCase();
        const table = document.getElementById('clients_table');
        if (!table) return;

        const rows = table.querySelectorAll('tbody tr.table-custom-row');
        let visibleCount = 0;

        rows.forEach(row => {
            const nameCell = row.querySelector('.client-name-cell');
            const phoneCell = row.querySelectorAll('td')[2];

            const nameText = normalizeArabic(nameCell ? nameCell.textContent : '');
            const phoneText = phoneCell ? phoneCell.textContent.trim().toLowerCase() : '';

            const matches = !searchVal || 
                nameText.includes(searchVal) || 
                phoneText.includes(rawVal);

            if (matches) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        const counterSpan = document.getElementById('visible_count');
        if (counterSpan) {
            counterSpan.textContent = visibleCount;
        }
    }

    window.filterClients = filterClients;
})();

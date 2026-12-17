/*
 * sold_products_index.php — فلترة وبحث جدول فواتير المبيعات الفورية.
 */
(function () {
    function filterInvoices() {
        const searchInputElem = document.getElementById('invoice_search');
        const clearBtn = document.getElementById('clear_search_btn');
        const searchCountBadge = document.getElementById('search_count_indicator') || document.getElementById('search_count_badge');
        const noMatchRow = document.getElementById('no_match_row');
        const query = (searchInputElem ? searchInputElem.value : '').toLowerCase().trim();

        if (clearBtn) {
            clearBtn.style.display = query ? 'block' : 'none';
        }

        const table = document.getElementById('invoices_table');
        if (!table) return;

        const rows = table.querySelectorAll('tbody tr.invoice-data-row');
        if (!rows || rows.length === 0) return;

        let visibleCount = 0;
        rows.forEach(function (row) {
            const rowText = row.textContent.toLowerCase();
            const matches = (!query || rowText.includes(query));
            row.style.display = matches ? '' : 'none';
            if (matches) visibleCount++;
        });

        if (searchCountBadge) {
            if (query) {
                searchCountBadge.style.display = 'inline-flex';
                searchCountBadge.textContent = visibleCount + ' مطابق';
            } else {
                searchCountBadge.style.display = 'none';
            }
        }

        if (noMatchRow) {
            noMatchRow.style.display = (query && visibleCount === 0) ? '' : 'none';
        }
    }

    function clearSearch() {
        const searchInputElem = document.getElementById('invoice_search');
        if (searchInputElem) {
            searchInputElem.value = '';
            searchInputElem.focus();
            filterInvoices();
        }
    }

    window.filterInvoices = filterInvoices;
    window.clearSearch = clearSearch;

    document.addEventListener('DOMContentLoaded', function () {
        const searchInputElem = document.getElementById('invoice_search');
        if (searchInputElem) {
            searchInputElem.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    clearSearch();
                }
            });
        }
    });
})();

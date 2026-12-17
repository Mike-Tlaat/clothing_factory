/*
 * شاشة الخروج (المصنعية) — عرض/إخفاء الفورمات، حساب سعر الخيط/الاستك فورًا،
 * وفلترة جدول الأصناف. يعتمد على window.MATERIAL_PRICES التي تُحقن من
 * الصفحة نفسها (بيانات ديناميكية من قاعدة البيانات)، والمنطق هنا ثابت.
 */
(function () {
    const materialPrices = window.MATERIAL_PRICES || {};
    const materialKinds = {
        'ألوان': { key: 'thread_colors', unit: 'kg' },
        'أبيض وأسود': { key: 'thread_black_white', unit: 'kg' },
        'بكرات مغلفة (شركات)': { key: 'thread_wrapped_rolls', unit: 'piece' },
        'استك': { key: 'elastic_kg', unit: 'kg' }
    };

    function showForm(formId) {
        const formIds = ['output-form', 'advance-form', 'note-form'];
        formIds.forEach(id => {
            const form = document.getElementById(id);
            if (form) form.style.display = 'block';
        });
        if (formId) {
            document.getElementById(formId)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        const advanceTypeSelect = document.querySelector('select[name="type"]');
        if (advanceTypeSelect) toggleAdvanceType(advanceTypeSelect);
    }

    function currentMaterialKind() {
        const type = document.getElementById('advance_type_select').value;
        const name = type === 'elastic' ? 'استك' : document.getElementById('thread_kind').value;
        return materialKinds[name];
    }

    function refreshAdvanceTotal() {
        const kind = currentMaterialKind();
        if (!kind) return;
        const price = parseFloat(materialPrices[kind.key]) || 0;
        const qty = parseFloat(document.getElementById('adv_qty').value) || 0;
        document.getElementById('qty-label').textContent = kind.unit === 'piece' ? 'عدد البكرات' : 'عدد الكيلو';
        document.getElementById('price-label').textContent = kind.unit === 'piece' ? 'سعر البكرة الواحدة (الحالي)' : 'سعر الكيلو (الحالي)';
        document.getElementById('adv_qty').step = kind.unit === 'piece' ? '1' : '0.01';
        document.getElementById('adv_price').value = price > 0 ? price.toFixed(2) : 'غير محدد';
        document.getElementById('thread-total').textContent = (qty * price).toFixed(2);
    }

    function toggleAdvanceType(select) {
        const isMaterial = select.value === 'thread' || select.value === 'elastic';
        document.getElementById('thread-fields').style.display = isMaterial ? 'block' : 'none';
        document.getElementById('thread-kind-wrap').style.display = select.value === 'thread' ? 'block' : 'none';
        document.getElementById('cash-fields').style.display = select.value === 'cash' ? 'block' : 'none';
        refreshAdvanceTotal();
    }

    document.getElementById('adv_qty')?.addEventListener('input', refreshAdvanceTotal);
    document.getElementById('thread_kind')?.addEventListener('change', refreshAdvanceTotal);
    refreshAdvanceTotal();

    document.getElementById('search-output')?.addEventListener('input', function () {
        const filter = this.value.toLowerCase();
        document.querySelectorAll('#output-table .output-row').forEach(row => {
            const itemName = row.cells[0].textContent.toLowerCase();
            row.style.display = itemName.includes(filter) ? '' : 'none';
        });
    });

    document.addEventListener('DOMContentLoaded', () => {
        const advanceTypeSelect = document.querySelector('select[name="type"]');
        if (advanceTypeSelect) toggleAdvanceType(advanceTypeSelect);
    });

    window.showForm = showForm;
    window.toggleAdvanceType = toggleAdvanceType;
})();

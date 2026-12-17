/*
 * صفحة الرجوع — تحديث سعر الصنف فورًا عند الكتابة/الاختيار + فلترة الجدول.
 * يعتمد على window.RETURN_PRICE_LIST التي تُحقن من الصفحة نفسها.
 */
(function () {
function showForm(formId) {
    const el = document.getElementById('note-form');
    if (el) el.style.display = formId === 'note-form' ? 'block' : 'none';
}
window.showForm = showForm;

const priceList = window.RETURN_PRICE_LIST || [];
const itemInput = document.getElementById('item_name');
const priceDisplay = document.getElementById('price_display');
const priceIdInput = document.getElementById('price_id');
const priceChoiceWrapper = document.getElementById('price-choice-wrapper');
const priceChoiceSelect = document.getElementById('price_choice');

function normalizeValue(value) {
    return (value || '').toString().trim().toLowerCase();
}

function getFirstWord(value) {
    const text = normalizeValue(value);
    return text.split(/\s+/)[0] || '';
}

function setPriceDisplay(price) {
    priceDisplay.value = price ? Number(price).toFixed(2) : '';
}

function updateTotal() {
    const quantity = parseFloat(document.querySelector('input[name="quantity"]').value) || 0;
    const price = parseFloat(priceDisplay.value) || 0;
    document.getElementById('return-total').textContent = (quantity * price).toFixed(2);
}

function populatePriceChoice(matches) {
    priceChoiceSelect.innerHTML = '';
    const placeholder = document.createElement('option');
    placeholder.value = '';
    placeholder.textContent = 'اختر السعر';
    placeholder.dataset.price = '';
    priceChoiceSelect.appendChild(placeholder);
    matches.forEach(match => {
        const option = document.createElement('option');
        option.value = match.id;
        const tag = match.is_custom ? ' (سعر خاص بالمصنع)' : ' (سعر عام)';
        option.textContent = `${match.item_name} - ${Number(match.price_per_unit).toFixed(2)} جنيه${tag}`;
        option.dataset.price = match.price_per_unit;
        priceChoiceSelect.appendChild(option);
    });
    priceChoiceWrapper.style.display = 'block';
}

function setPriceFromMatch(match) {
    if (!match) {
        priceIdInput.value = '';
        setPriceDisplay('');
        return;
    }
    priceIdInput.value = match.id;
    setPriceDisplay(match.price_per_unit);
}

function updatePriceFromName() {
    const value = getFirstWord(itemInput.value);
    priceIdInput.value = '';
    priceChoiceWrapper.style.display = 'none';

    if (!value) {
        setPriceDisplay('');
        updateTotal();
        return;
    }

    // الأولوية 1: البحث في الأسعار الخاصة بهذا المصنع أولاً
    const specificMatches = priceList.filter(item => item.is_custom && getFirstWord(item.item_name) === value);
    if (specificMatches.length === 1) {
        setPriceFromMatch(specificMatches[0]);
        updateTotal();
        return;
    }
    if (specificMatches.length > 1) {
        populatePriceChoice(specificMatches);
        setPriceFromMatch(null);
        updateTotal();
        return;
    }

    // الأولوية 2: في حال عدم وجود سعر خاص، التراجع للأسعار العامة
    const generalMatches = priceList.filter(item => !item.is_custom && getFirstWord(item.item_name) === value);
    if (generalMatches.length === 1) {
        setPriceFromMatch(generalMatches[0]);
        updateTotal();
        return;
    }
    if (generalMatches.length > 1) {
        populatePriceChoice(generalMatches);
        setPriceFromMatch(null);
        updateTotal();
        return;
    }

    setPriceFromMatch(null);
    updateTotal();
}

itemInput?.addEventListener('input', updatePriceFromName);
priceChoiceSelect?.addEventListener('change', () => {
    const selectedOption = priceChoiceSelect.options[priceChoiceSelect.selectedIndex];
    priceIdInput.value = selectedOption?.value || '';
    setPriceDisplay(selectedOption?.dataset.price || '');
    updateTotal();
});
document.querySelector('input[name="quantity"]')?.addEventListener('input', updateTotal);
document.getElementById('search-return')?.addEventListener('input', function() {
    const filter = this.value.toLowerCase();
    const rows = document.querySelectorAll('#return-table .return-row');
    rows.forEach(row => {
        const textToSearch = (row.cells[1]?.textContent || row.cells[0]?.textContent || '').toLowerCase();
        row.style.display = textToSearch.includes(filter) ? '' : 'none';
    });
});

})();

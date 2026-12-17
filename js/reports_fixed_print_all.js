/*
 * طباعة تقارير المرتبات الثابتة (الكل) — تحديد دورة الصرف المختارة مسبقًا.
 * يعتمد على window.CYCLE_NO من الصفحة نفسها.
 */
(function () {
function payoutCycleCount(type) {
    if (type === 'week') return 4;
    if (type === 'custom') return 2;
    return 1;
}

function buildCycleOptions() {
    const payout = document.getElementById('payout_type').value;
    const cycleSelect = document.getElementById('cycle_no');
    const selected = window.CYCLE_NO || 1;
    const count = payoutCycleCount(payout);
    cycleSelect.innerHTML = '';
    for (let i = 1; i <= count; i++) {
        const opt = document.createElement('option');
        opt.value = i;
        opt.textContent = 'المرة ' + i;
        if (parseInt(selected, 10) === i) opt.selected = true;
        cycleSelect.appendChild(opt);
    }
}

function filterNames() {
    const payout = document.getElementById('payout_type').value;
    const text = document.getElementById('search').value.toLowerCase();
    const items = document.querySelectorAll('.emp-item');
    items.forEach(item => {
        const matchesPayout = item.getAttribute('data-payout') === payout;
        const matchesText = item.textContent.toLowerCase().includes(text);
        item.style.display = (matchesPayout && matchesText) ? '' : 'none';
        const checkbox = item.querySelector('input[type="checkbox"]');
        if (item.style.display === 'none') checkbox.checked = false;
    });
}

document.getElementById('payout_type').addEventListener('change', function() {
    buildCycleOptions();
    filterNames();
});

document.getElementById('selectAllBtn').addEventListener('click', function() {
    const items = document.querySelectorAll('.emp-item');
    items.forEach(item => {
        if (item.style.display !== 'none') {
            const checkbox = item.querySelector('input[type="checkbox"]');
            checkbox.checked = true;
        }
    });
});

buildCycleOptions();
filterNames();

window.filterNames = filterNames;
})();

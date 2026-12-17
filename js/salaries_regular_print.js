/*
 * salaries_regular_print.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
document.addEventListener('DOMContentLoaded', recalc);

function toggleRow(btn) {
    const row = btn.closest('.sal-row');
    const on  = !row.classList.contains('excluded');
    row.classList.toggle('excluded', on);
    btn.classList.toggle('excl-on', on);
    btn.textContent = on ? 'مستبعد' : 'استبعاد';
    recalc();
}

function clearExclusions() {
    document.querySelectorAll('.sal-row').forEach(row => {
        if (parseFloat(row.dataset.days || 0) > 0) {
            row.classList.remove('excluded');
            const btn = row.querySelector('.btn-excl');
            if (btn) { btn.classList.remove('excl-on'); btn.textContent = 'استبعاد'; }
        }
    });
    recalc();
}

function recalc() {
    let mc=0, mt=0, fc=0, ft=0, ex=0;
    let maleSequence = 0;
    let femaleSequence = 0;

    document.querySelectorAll('.sal-row').forEach(row => {
        const excl   = row.classList.contains('excluded');
        const net    = parseFloat(row.dataset.net  || 0);
        const gender = row.dataset.gender;
        const seqCell = row.querySelector('.row-sequence');

        if (excl) {
            ex++;
            if (seqCell) seqCell.textContent = "-";
        } else {
            if (gender === 'male') {
                mc++; mt += net;
                maleSequence++;
                if (seqCell) seqCell.textContent = maleSequence;
            }
            if (gender === 'female') {
                fc++; ft += net;
                femaleSequence++;
                if (seqCell) seqCell.textContent = femaleSequence;
            }
        }
    });

    const f2 = v => new Intl.NumberFormat('en-US',{minimumFractionDigits:2,maximumFractionDigits:2}).format(v);
    const fi = v => new Intl.NumberFormat('en-US').format(v);
    const $  = id => document.getElementById(id);

    $('maleCountBadge')     && ($('maleCountBadge').textContent     = fi(mc));
    $('maleCountSummary')   && ($('maleCountSummary').textContent   = fi(mc));
    $('maleSectionTotal')   && ($('maleSectionTotal').textContent   = f2(mt));
    $('maleTotalSummary')   && ($('maleTotalSummary').textContent   = f2(mt));
    $('malePrintCount')     && ($('malePrintCount').textContent     = fi(mc));

    $('femaleCountBadge')   && ($('femaleCountBadge').textContent   = fi(fc));
    $('femaleCountSummary') && ($('femaleCountSummary').textContent = fi(fc));
    $('femaleSectionTotal') && ($('femaleSectionTotal').textContent = f2(ft));
    $('femaleTotalSummary') && ($('femaleTotalSummary').textContent = f2(ft));
    $('femalePrintCount')   && ($('femalePrintCount').textContent   = fi(fc));

    $('grandCountSummary')    && ($('grandCountSummary').textContent    = fi(mc+fc));
    $('grandTotalSummary')    && ($('grandTotalSummary').textContent    = f2(mt+ft));
    $('grandFinalAmount')     && ($('grandFinalAmount').textContent     = f2(mt+ft));
    $('excludedCountSummary') && ($('excludedCountSummary').textContent = fi(ex));
}

window.clearExclusions = clearExclusions;
window.toggleRow = toggleRow;
})();

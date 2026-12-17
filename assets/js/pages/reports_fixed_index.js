/**
 * Sara Tex ERP - Fixed Salaries Report Page Interactions
 */

(function () {
  'use strict';

  function payoutCycleCount(type) {
    if (type === 'week') return 4;
    if (type === 'custom') return 2;
    return 1;
  }

  function buildCycleOptions() {
    const payoutEl = document.getElementById('payout_type');
    const cycleSelect = document.getElementById('cycle_no');
    if (!payoutEl || !cycleSelect) return;

    const payout = payoutEl.value;
    const prev = cycleSelect.getAttribute('data-selected') || (window.CYCLE_NO ? String(window.CYCLE_NO) : '1');
    const count = payoutCycleCount(payout);
    cycleSelect.innerHTML = '';
    for (let i = 1; i <= count; i++) {
      const opt = document.createElement('option');
      opt.value = i;
      opt.textContent = 'المرة ' + i;
      if (parseInt(prev, 10) === i) opt.selected = true;
      cycleSelect.appendChild(opt);
    }
  }

  function applyPayoutFilter() {
    const payoutEl = document.getElementById('payout_type');
    const select = document.getElementById('employeeSelect');
    if (!payoutEl || !select) return;

    const payout = payoutEl.value;
    const options = select.getElementsByTagName('option');
    for (let i = 1; i < options.length; i++) {
      options[i].style.display = options[i].getAttribute('data-payout') === payout ? '' : 'none';
    }
    if (select.selectedIndex > 0 && options[select.selectedIndex].style.display === 'none') {
      select.selectedIndex = 0;
    }
  }

  function filterNames() {
    const searchEl = document.getElementById('search');
    const payoutEl = document.getElementById('payout_type');
    const select = document.getElementById('employeeSelect');
    if (!searchEl || !payoutEl || !select) return;

    const input = searchEl.value.toLowerCase();
    const payout = payoutEl.value;
    const options = select.getElementsByTagName('option');
    for (let i = 1; i < options.length; i++) {
      const visible = options[i].getAttribute('data-payout') === payout && options[i].textContent.toLowerCase().includes(input);
      options[i].style.display = visible ? '' : 'none';
    }
    if (select.selectedIndex > 0 && options[select.selectedIndex].style.display === 'none') {
      select.selectedIndex = 0;
    }
  }

  function init() {
    const payoutEl = document.getElementById('payout_type');
    if (payoutEl) {
      payoutEl.addEventListener('change', function () {
        buildCycleOptions();
        applyPayoutFilter();
        filterNames();
      });
      buildCycleOptions();
      applyPayoutFilter();
    }

    const searchEl = document.getElementById('search');
    if (searchEl) {
      searchEl.addEventListener('input', filterNames);
    }

    window.filterNames = filterNames;
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();

/*
 * reports_print_all.js — إدارة وتحديد وطباعة تقارير العمال الجماعية
 * العرض على الشاشة دائماً بورتريه ثابت، وعند الضغط على زر "طباعة" يظهر نافذة إعدادات الطباعة (أفقي أو رأسي)
 * طباعة مفردة مدمجة على صفحة واحدة فقط بدون موازنة دوبلكس وبدون صفحات فارغة
 */
(function () {
  'use strict';

  function disableDuplex() {
    // إزالة أي صفحات فارغة من DOM نهائياً
    var blanks = document.querySelectorAll('.print-duplex-blank-page');
    for (var i = 0; i < blanks.length; i++) {
      blanks[i].remove();
    }
    // إخفاء إشعار الدوبلكس إن وجد
    var notices = document.querySelectorAll('.sara-print-duplex-notice');
    for (var j = 0; j < notices.length; j++) {
      notices[j].remove();
    }
    // تعطيل موازنة الدوبلكس في محرك سارة تك
    if (window.SaraTexPrint && window.SaraTexPrint.state) {
      window.SaraTexPrint.state.duplexBalancingEnabled = false;
      window.SaraTexPrint.state.lastDuplexReport = [];
    }
  }

  function applyOrientationStyle(orient) {
    var finalOrient = (orient === 'landscape') ? 'landscape' : 'portrait';
    document.body.setAttribute('data-print-orientation', finalOrient);

    var container = document.getElementById('reportPrintContainer');
    if (container) {
      if (finalOrient === 'landscape') {
        container.classList.remove('print-portrait');
        container.classList.add('print-landscape');
      } else {
        container.classList.remove('print-landscape');
        container.classList.add('print-portrait');
      }
    }

    var styleEl = document.getElementById('saraDynamicOrientationStyle');
    if (!styleEl) {
      styleEl = document.createElement('style');
      styleEl.id = 'saraDynamicOrientationStyle';
      document.head.appendChild(styleEl);
    }
    // إجبار المتصفح على تطبيق اتجاه الصفحة المختار داخل نافذة الطباعة فوراً
    styleEl.textContent = '@media print { @page { size: A4 ' + finalOrient + ' !important; margin: 4mm 6mm !important; } }';
  }

  function openPrintSettings() {
    disableDuplex();

    if (window.SaraTexPrint && typeof window.SaraTexPrint.openDialog === 'function') {
      window.SaraTexPrint.state.duplexBalancingEnabled = false;
      window.SaraTexPrint.state.targetSelector = '.employee-report';

      // إخفاء إشعار الدوبلكس من DOM إن وجد لضمان مظهر مطابق للشكل المطلوب
      var notice = document.querySelector('.sara-print-duplex-notice');
      if (notice) notice.style.display = 'none';

      // تطبيق الاتجاه الحالي افتراضياً
      var initialOrient = window.SaraTexPrint.state.orientation || 'portrait';
      applyOrientationStyle(initialOrient);

      window.SaraTexPrint.openDialog(function () {
        disableDuplex();
        var selectedOrient = (window.SaraTexPrint.state.orientation === 'landscape') ? 'landscape' : 'portrait';
        applyOrientationStyle(selectedOrient);
      });

      // متابعة النقر المباشر على كروت الاتجاه في النافذة
      setTimeout(function () {
        var portraitCard = document.getElementById('saraPrintOrientPortrait');
        var landscapeCard = document.getElementById('saraPrintOrientLandscape');
        if (portraitCard) {
          portraitCard.addEventListener('click', function () {
            applyOrientationStyle('portrait');
          });
        }
        if (landscapeCard) {
          landscapeCard.addEventListener('click', function () {
            applyOrientationStyle('landscape');
          });
        }
      }, 50);
    } else {
      window.print();
    }
  }

  function updateSelectionUI() {
    var checkboxes = document.querySelectorAll('input[name="employee_ids[]"]');
    var selectedCount = 0;

    checkboxes.forEach(function (cb) {
      var chip = cb.closest('.emp-chip');
      if (cb.checked) {
        selectedCount++;
        if (chip) chip.classList.add('selected');
      } else {
        if (chip) chip.classList.remove('selected');
      }
    });

    var countBadge = document.getElementById('selectedCount');
    var btnBadge = document.getElementById('btnCountBadge');
    if (countBadge) countBadge.textContent = selectedCount;
    if (btnBadge) btnBadge.textContent = selectedCount;

    var selectAllBtn = document.getElementById('selectAllBtn');
    if (selectAllBtn && checkboxes.length > 0) {
      var allChecked = selectedCount === checkboxes.length;
      selectAllBtn.innerHTML = allChecked
        ? '<i class="fas fa-times"></i> إلغاء تحديد الكل'
        : '<i class="fas fa-check-square"></i> تحديد الكل';
    }
  }

  function initReportSelection() {
    disableDuplex();

    var form = document.getElementById('workerSelectionForm');
    var selectAllBtn = document.getElementById('selectAllBtn');
    var selectMaleBtn = document.getElementById('selectMaleBtn');
    var selectFemaleBtn = document.getElementById('selectFemaleBtn');
    var deselectAllBtn = document.getElementById('deselectAllBtn');
    var searchInput = document.getElementById('workerSearchInput');

    // تفعيل حالة الكروت عند الضغط وتحديث العدادات
    var checkboxes = document.querySelectorAll('input[name="employee_ids[]"]');
    checkboxes.forEach(function (cb) {
      cb.addEventListener('change', updateSelectionUI);
    });

    // زر تحديد كل الذكور
    if (selectMaleBtn) {
      selectMaleBtn.addEventListener('click', function () {
        var maleCheckboxes = document.querySelectorAll('input[name="employee_ids[]"][data-gender="male"]');
        var allChecked = Array.from(maleCheckboxes).every(function (cb) { return cb.checked; });
        maleCheckboxes.forEach(function (cb) {
          cb.checked = !allChecked;
        });
        updateSelectionUI();
      });
    }

    // زر تحديد كل الإناث
    if (selectFemaleBtn) {
      selectFemaleBtn.addEventListener('click', function () {
        var femaleCheckboxes = document.querySelectorAll('input[name="employee_ids[]"][data-gender="female"]');
        var allChecked = Array.from(femaleCheckboxes).every(function (cb) { return cb.checked; });
        femaleCheckboxes.forEach(function (cb) {
          cb.checked = !allChecked;
        });
        updateSelectionUI();
      });
    }

    // أزرار المجموعات في الترويسات الفرعية (ذكور / إناث)
    var groupToggles = document.querySelectorAll('.btn-group-toggle');
    groupToggles.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var gender = btn.getAttribute('data-gender-target');
        if (!gender) return;
        var groupCbs = document.querySelectorAll('input[name="employee_ids[]"][data-gender="' + gender + '"]');
        var allChecked = Array.from(groupCbs).every(function (cb) { return cb.checked; });
        groupCbs.forEach(function (cb) {
          cb.checked = !allChecked;
        });
        updateSelectionUI();
      });
    });

    // زر تحديد الكل
    if (selectAllBtn) {
      selectAllBtn.addEventListener('click', function () {
        var allCheckboxes = document.querySelectorAll('input[name="employee_ids[]"]');
        var allChecked = Array.from(allCheckboxes).every(function (cb) { return cb.checked; });
        allCheckboxes.forEach(function (cb) {
          cb.checked = !allChecked;
        });
        updateSelectionUI();
      });
    }

    // زر إلغاء التحديد بالكامل
    if (deselectAllBtn) {
      deselectAllBtn.addEventListener('click', function () {
        var allCheckboxes = document.querySelectorAll('input[name="employee_ids[]"]');
        allCheckboxes.forEach(function (cb) {
          cb.checked = false;
        });
        updateSelectionUI();
      });
    }

    // البحث السريع اللحظي باسم العامل
    if (searchInput) {
      searchInput.addEventListener('input', function () {
        var q = searchInput.value.trim().toLowerCase();
        var chips = document.querySelectorAll('.emp-chip');
        var visibleCount = 0;

        chips.forEach(function (chip) {
          var name = (chip.getAttribute('data-name') || '').toLowerCase();
          var match = !q || name.indexOf(q) !== -1;
          chip.style.display = match ? 'flex' : 'none';
          if (match) visibleCount++;
        });

        var noResults = document.getElementById('noSearchResults');
        if (noResults) {
          noResults.style.display = visibleCount === 0 ? 'block' : 'none';
        }

        // إخفاء أو إظهار أقسام المجموعات إذا لم يكن بها نتائج
        ['male', 'female'].forEach(function (gender) {
          var sec = document.getElementById(gender + 'GroupSection');
          if (sec) {
            var visibleInSec = sec.querySelectorAll('.emp-chip:not([style*="display: none"])').length;
            sec.style.display = visibleInSec > 0 ? 'block' : 'none';
          }
        });
      });
    }

    // التحقق عند إرسال النموذج لمنع الإرسال بدون تحديد عمال
    if (form) {
      form.addEventListener('submit', function (e) {
        var checkedCbs = document.querySelectorAll('input[name="employee_ids[]"]:checked');
        if (checkedCbs.length === 0) {
          e.preventDefault();
          alert('يرجى تحديد عامل واحد على الأقل للمتابعة إلى شاشة الطباعة.');
        }
      });
    }

    // تهيئة حالة الواجهة لأول مرة
    updateSelectionUI();

    window.addEventListener('beforeprint', function () {
      disableDuplex();
    });

    window.addEventListener('afterprint', function () {
      document.body.removeAttribute('data-print-group');
      disableDuplex();
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initReportSelection);
  } else {
    initReportSelection();
  }

  window.openPrintSettings = openPrintSettings;
  window.printReports = openPrintSettings;
  window.disableDuplex = disableDuplex;
})();

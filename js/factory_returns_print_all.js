/**
 * factory_returns_print_all.js — محرك ونظام الطباعة المتسلسلة المستقلة لقسم المصنعية
 * 
 * يضمن إصدار أمر طباعة مستقل (Separate Native Print Job) لكل مصنعية على حدة،
 * مما يمنع اختلاط صفحات العمال والمصانع في الطباعة المزدوجة (Duplex Printing)
 * ويتحكم في تدفق الطباعة خطوة بخطوة مع مؤشرات حية وإمكانية الإيقاف والاستئناف.
 */
(function () {
  'use strict';

  // State
  var units = [];
  var currentIndex = 0;
  var completedIndices = new Set();
  var isRunning = false;
  var isPaused = false;
  var autoAdvanceTimer = null;
  var originalPageTitle = document.title;

  // DOM Elements
  var elStation = null;
  var elKpiTotal = null;
  var elKpiCurrent = null;
  var elKpiCompleted = null;
  var elKpiRemaining = null;
  var elBadge = null;
  var elProgressLabel = null;
  var elProgressBar = null;
  var elProgressStatus = null;
  var btnStart = null;
  var btnPause = null;
  var btnResume = null;
  var btnPrintCurrent = null;
  var btnSkip = null;
  var btnReset = null;
  var chkAutoAdvance = null;
  var queueTableWrap = null;
  var queueSummaryCount = null;

  /**
   * تحديد / إلغاء تحديد كل المصانع في فورم الإعدادات الأولي
   */
  function selectAll() {
    var checkboxes = document.querySelectorAll('input[name="factory_ids[]"]');
    var allChecked = Array.from(checkboxes).every(function (cb) { return cb.checked; });
    checkboxes.forEach(function (cb) {
      cb.checked = !allChecked;
    });
  }

  /**
   * ربط عناصر الـ DOM
   */
  function cacheDomElements() {
    elStation = document.getElementById('saraSequentialPrintStation');
    elKpiTotal = document.getElementById('kpiTotalUnits');
    elKpiCurrent = document.getElementById('kpiCurrentUnitName');
    elKpiCompleted = document.getElementById('kpiCompletedUnits');
    elKpiRemaining = document.getElementById('kpiRemainingUnits');
    elBadge = document.getElementById('batchOverallStatusBadge');
    elProgressLabel = document.getElementById('batchProgressLabel');
    elProgressBar = document.getElementById('batchProgressBar');
    elProgressStatus = document.getElementById('batchProgressStatusText');

    btnStart = document.getElementById('btnStartBatchPrint');
    btnPause = document.getElementById('btnPauseBatchPrint');
    btnResume = document.getElementById('btnResumeBatchPrint');
    btnPrintCurrent = document.getElementById('btnPrintCurrentNow');
    btnSkip = document.getElementById('btnSkipNextUnit');
    btnReset = document.getElementById('btnResetBatchPrint');
    chkAutoAdvance = document.getElementById('chkAutoAdvance');

    queueTableWrap = document.getElementById('batchQueueTableWrap');
    queueSummaryCount = document.getElementById('queueSummaryCount');
  }

  /**
   * تحديث بطاقات الإحصائيات (KPIs) وشريط التقدم
   */
  function updateKPIs() {
    var total = units.length;
    var completed = completedIndices.size;
    var remaining = Math.max(0, total - completed);
    var percent = total > 0 ? Math.round((completed / total) * 100) : 0;

    if (elKpiTotal) elKpiTotal.textContent = total;
    if (elKpiCompleted) elKpiCompleted.textContent = completed;
    if (elKpiRemaining) elKpiRemaining.textContent = remaining;

    if (elProgressLabel) elProgressLabel.textContent = 'نسبة التقدم: ' + percent + '% (' + completed + ' من ' + total + ' مكتمل)';
    if (elProgressBar) elProgressBar.style.width = percent + '%';

    if (currentIndex >= 0 && currentIndex < total) {
      var curUnit = units[currentIndex];
      var name = curUnit ? (curUnit.getAttribute('data-unit-name') || ('مصنع #' + (currentIndex + 1))) : '-';
      if (elKpiCurrent) elKpiCurrent.textContent = name;
    } else if (completed === total && total > 0) {
      if (elKpiCurrent) elKpiCurrent.textContent = 'جميع المصانع مكتملة 🎉';
    } else {
      if (elKpiCurrent) elKpiCurrent.textContent = '-';
    }

    if (queueSummaryCount) queueSummaryCount.textContent = total;
  }

  /**
   * بناء جدول قائمة مهام الطباعة التفصيلي
   */
  function renderQueueTable() {
    if (!queueTableWrap) return;
    if (units.length === 0) {
      queueTableWrap.innerHTML = '<div style="padding:15px; color:var(--text-muted); text-align:center;">لا توجد تقارير مصانع محددة.</div>';
      return;
    }

    var html = '<table class="table" style="width:100%; border-collapse:collapse; font-size:0.88rem; margin:0;">';
    html += '<thead><tr style="background:var(--bg-surface-elevated, #f1f5f9); border-bottom:1px solid var(--border-color);">';
    html += '<th style="padding:8px 12px; text-align:center; width:45px;">#</th>';
    html += '<th style="padding:8px 12px; text-align:right;">اسم المصنعية</th>';
    html += '<th style="padding:8px 12px; text-align:center; width:140px;">حالة أمر الطباعة</th>';
    html += '<th style="padding:8px 12px; text-align:center; width:130px;">إجراء مباشر</th>';
    html += '</tr></thead><tbody>';

    units.forEach(function (unit, idx) {
      var name = unit.getAttribute('data-unit-name') || ('مصنعية ' + (idx + 1));
      var isCompleted = completedIndices.has(idx);
      var isCur = (idx === currentIndex && isRunning);

      var statusBadge = '';
      if (isCompleted) {
        statusBadge = '<span class="badge" style="background:#dcfce7; color:#15803d; padding:4px 8px; border-radius:12px; font-weight:600;"><i class="fas fa-check-circle"></i> تم إرسال الأمر</span>';
      } else if (isCur) {
        statusBadge = '<span class="badge" style="background:#e0f2fe; color:#0369a1; padding:4px 8px; border-radius:12px; font-weight:600;"><i class="fas fa-spinner fa-spin"></i> جاري الطباعة</span>';
      } else {
        statusBadge = '<span class="badge" style="background:#f1f5f9; color:#64748b; padding:4px 8px; border-radius:12px; font-weight:600;"><i class="fas fa-hourglass-start"></i> بانتظار دوره</span>';
      }

      var rowBg = isCur ? 'background:rgba(37,99,235,0.06);' : (isCompleted ? 'background:rgba(34,197,94,0.02);' : '');

      html += '<tr id="queueRow_' + idx + '" style="border-bottom:1px solid var(--border-color); ' + rowBg + '">';
      html += '<td style="padding:8px 12px; text-align:center; font-weight:700;">' + (idx + 1) + '</td>';
      html += '<td style="padding:8px 12px; font-weight:600; color:var(--text-color);"><i class="fas fa-industry" style="color:var(--primary-color); margin-left:6px;"></i>' + escapeHtml(name) + '</td>';
      html += '<td style="padding:8px 12px; text-align:center;" id="queueStatusCell_' + idx + '">' + statusBadge + '</td>';
      html += '<td style="padding:8px 12px; text-align:center;">';
      html += '<button type="button" class="btn btn-sm btn-secondary btn-table-print-single" data-index="' + idx + '" style="padding:4px 10px; font-size:0.8rem; display:inline-flex; align-items:center; gap:4px;">';
      html += '<i class="fas fa-print"></i> طباعة منفرداً';
      html += '</button>';
      html += '</td>';
      html += '</tr>';
    });

    html += '</tbody></table>';
    queueTableWrap.innerHTML = html;

    // Attach click events on direct print buttons
    queueTableWrap.querySelectorAll('.btn-table-print-single').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var idx = parseInt(this.getAttribute('data-index'), 10);
        printSingleUnitDirect(idx);
      });
    });
  }

  function escapeHtml(text) {
    var div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
  }

  /**
   * تحديث حالة صف في جدول المهام
   */
  function updateRowStatus(idx, state) {
    var cell = document.getElementById('queueStatusCell_' + idx);
    var row = document.getElementById('queueRow_' + idx);
    if (!cell) return;

    if (state === 'completed') {
      cell.innerHTML = '<span class="badge" style="background:#dcfce7; color:#15803d; padding:4px 8px; border-radius:12px; font-weight:600;"><i class="fas fa-check-circle"></i> تم إرسال الأمر</span>';
      if (row) row.style.background = 'rgba(34,197,94,0.03)';
    } else if (state === 'printing') {
      cell.innerHTML = '<span class="badge" style="background:#e0f2fe; color:#0369a1; padding:4px 8px; border-radius:12px; font-weight:600;"><i class="fas fa-spinner fa-spin"></i> جاري الطباعة</span>';
      if (row) row.style.background = 'rgba(37,99,235,0.08)';
    } else {
      cell.innerHTML = '<span class="badge" style="background:#f1f5f9; color:#64748b; padding:4px 8px; border-radius:12px; font-weight:600;"><i class="fas fa-hourglass-start"></i> بانتظار دوره</span>';
      if (row) row.style.background = '';
    }
  }

  /**
   * إرسال أمر طباعة مستقل ومعزول تماماً لمصنع واحد محدد
   * 
   * كيف يعمل العزل التام:
   * 1. تفعيل فئة batch-single-job-active على الـ body.
   * 2. تمييز المصنع الحالي فقط بخاصية data-active-print-unit="true".
   * 3. قواعد @media print تخفي تماماً كافة المصانع الأخرى وكافة الترويسات والقوائم.
   * 4. المتصفح والطابعة يستقبلان فقط محتوى هذا المصنع ويبدأ دائماً من ورقة جديدة مستقلة.
   */
  function executePrintJobForUnit(targetIndex, onDone) {
    if (targetIndex < 0 || targetIndex >= units.length) {
      if (typeof onDone === 'function') onDone();
      return;
    }

    var targetUnit = units[targetIndex];
    var unitName = targetUnit.getAttribute('data-unit-name') || ('مصنعية #' + (targetIndex + 1));

    // Focus / Scroll gently to the unit on screen so user sees what is being printed
    try {
      targetUnit.scrollIntoView({ behavior: 'smooth', block: 'start' });
      units.forEach(function (u) { u.classList.remove('active-printing-focus'); });
      targetUnit.classList.add('active-printing-focus');
    } catch (e) {}

    // 1. Activate CSS single-job isolation mode
    document.body.classList.add('batch-single-job-active');

    // 2. Mark ONLY the target unit as active in print DOM
    units.forEach(function (u, i) {
      if (i === targetIndex) {
        u.setAttribute('data-active-print-unit', 'true');
      } else {
        u.removeAttribute('data-active-print-unit');
      }
    });

    // 3. Set page title to the unit name (ensures Windows Print Queue names the job accurately)
    document.title = 'كشف حساب - ' + unitName;

    // 4. Ensure SaraTexPrint dynamic @page styles are ready
    if (window.SaraTexPrint && typeof window.SaraTexPrint.applyPageStyle === 'function') {
      window.SaraTexPrint.applyPageStyle();
    }

    // Set sequential flag so print-system doesn't show orientation modal on each iteration
    window.__sara_sequential_job = true;

    // 5. Enforce 100% Light Mode on document root during print (regardless of active theme)
    var rootEl = document.documentElement;
    var prevTheme = rootEl.getAttribute('data-theme');
    var prevThemeName = rootEl.getAttribute('data-theme-name');
    var prevMode = rootEl.getAttribute('data-mode');
    var prevBsTheme = rootEl.getAttribute('data-bs-theme');
    var prevColorScheme = rootEl.style.colorScheme;
    var customVarsStyle = document.getElementById('saratex-custom-theme-vars');
    var customVarsDisabled = false;
    if (customVarsStyle && !customVarsStyle.disabled) {
      customVarsStyle.disabled = true;
      customVarsDisabled = true;
    }

    rootEl.setAttribute('data-theme', 'default');
    rootEl.setAttribute('data-theme-name', 'default');
    rootEl.setAttribute('data-mode', 'light');
    rootEl.setAttribute('data-bs-theme', 'light');
    rootEl.style.colorScheme = 'light';

    // 6. Completion handler
    var completed = false;
    function handlePrintFinished() {
      if (completed) return;
      completed = true;

      window.removeEventListener('afterprint', handlePrintFinished);
      window.__sara_sequential_job = false;
      document.title = originalPageTitle;

      // Restore original theme attributes
      if (prevTheme !== null) rootEl.setAttribute('data-theme', prevTheme);
      else rootEl.removeAttribute('data-theme');
      if (prevThemeName !== null) rootEl.setAttribute('data-theme-name', prevThemeName);
      else rootEl.removeAttribute('data-theme-name');
      if (prevMode !== null) rootEl.setAttribute('data-mode', prevMode);
      else rootEl.removeAttribute('data-mode');
      if (prevBsTheme !== null) rootEl.setAttribute('data-bs-theme', prevBsTheme);
      else rootEl.removeAttribute('data-bs-theme');
      rootEl.style.colorScheme = prevColorScheme || '';
      if (customVarsDisabled && customVarsStyle) {
        customVarsStyle.disabled = false;
      }

      // Mark this unit as completed
      completedIndices.add(targetIndex);
      updateRowStatus(targetIndex, 'completed');
      updateKPIs();

      if (typeof onDone === 'function') {
        onDone();
      }
    }

    window.addEventListener('afterprint', handlePrintFinished);

    // Update Status Badge
    if (elBadge) {
      elBadge.className = 'badge';
      elBadge.style.background = '#e0f2fe';
      elBadge.style.color = '#0284c7';
      elBadge.innerHTML = '<i class="fas fa-print"></i> جاري فتح أمر الطباعة: ' + escapeHtml(unitName);
    }
    if (elProgressStatus) {
      elProgressStatus.textContent = 'أمر طباعة مستقل نشط لمصنع: ' + unitName;
    }
    updateRowStatus(targetIndex, 'printing');

    // Dispatch Native Print Dialog for this single unit ONLY
    setTimeout(function () {
      try {
        if (typeof window.__nativePrint === 'function') {
          window.__nativePrint();
        } else {
          window.print();
        }
      } catch (printErr) {
        console.error('Print execution error:', printErr);
      }

      // Safety fallback in case afterprint does not fire (e.g. user canceled dialog immediately)
      setTimeout(function () {
        handlePrintFinished();
      }, 1500);
    }, 200);
  }

  /**
   * تشغيل الحلقة المتسلسلة التلقائية للمصانع
   */
  function runNextSequentialStep() {
    if (!isRunning || isPaused) return;

    // Find the next incomplete index starting from currentIndex
    var nextIdx = -1;
    for (var i = currentIndex; i < units.length; i++) {
      if (!completedIndices.has(i)) {
        nextIdx = i;
        break;
      }
    }

    // If none found forward, search from beginning
    if (nextIdx === -1) {
      for (var j = 0; j < units.length; j++) {
        if (!completedIndices.has(j)) {
          nextIdx = j;
          break;
        }
      }
    }

    // If all completed!
    if (nextIdx === -1 || completedIndices.size === units.length) {
      finishAllBatchJobs();
      return;
    }

    currentIndex = nextIdx;
    updateKPIs();

    executePrintJobForUnit(currentIndex, function () {
      // Check if paused or stopped during print
      if (!isRunning) return;
      if (isPaused) {
        setPausedUI();
        return;
      }

      // Check if all are now done
      if (completedIndices.size === units.length) {
        finishAllBatchJobs();
        return;
      }

      // Check next available unit
      var upcomingIdx = -1;
      for (var k = 0; k < units.length; k++) {
        if (!completedIndices.has(k)) {
          upcomingIdx = k;
          break;
        }
      }

      if (upcomingIdx === -1) {
        finishAllBatchJobs();
        return;
      }

      currentIndex = upcomingIdx;
      updateKPIs();
      var upcomingName = units[upcomingIdx].getAttribute('data-unit-name') || ('مصنعية #' + (upcomingIdx + 1));

      // Auto-advance or wait for user action
      var autoAdvance = chkAutoAdvance ? chkAutoAdvance.checked : true;
      if (autoAdvance) {
        if (elBadge) {
          elBadge.className = 'badge';
          elBadge.style.background = '#fef3c7';
          elBadge.style.color = '#b45309';
          elBadge.innerHTML = '<i class="fas fa-clock"></i> تم الانتهاء بنجاح. التالي: ' + escapeHtml(upcomingName) + '...';
        }
        if (elProgressStatus) {
          elProgressStatus.textContent = 'الانتقال التلقائي لأمر طباعة: ' + upcomingName;
        }

        autoAdvanceTimer = setTimeout(function () {
          runNextSequentialStep();
        }, 1000);
      } else {
        // Wait for manual click on "Print Current"
        if (elBadge) {
          elBadge.className = 'badge';
          elBadge.style.background = '#e0f2fe';
          elBadge.style.color = '#0284c7';
          elBadge.innerHTML = '<i class="fas fa-hand-point-left"></i> جاهز لطباعة: ' + escapeHtml(upcomingName) + ' (اضغط للمتابعة)';
        }
        if (elProgressStatus) {
          elProgressStatus.textContent = 'جاهز لطباعة: ' + upcomingName + ' — اضغط زر الطباعة';
        }
        if (btnPrintCurrent) {
          btnPrintCurrent.style.display = 'inline-flex';
          btnPrintCurrent.innerHTML = '<i class="fas fa-print"></i> طباعة ' + escapeHtml(upcomingName) + ' الآن';
        }
      }
    });
  }

  /**
   * عرض نافذة اختيار الاتجاه (بورتريه / لاند سكيب) بنفس تصميم وطريقة التطبيق،
   * مع حماية كاملة تمنع دمج التقارير وتبدأ فوراً مهام الطباعة المستقلة لكل مصنع.
   */
  function openOrientationChoiceDialog(onConfirm) {
    if (window.SaraTexPrint && typeof window.SaraTexPrint.ensureDialogInDOM === 'function') {
      window.SaraTexPrint.ensureDialogInDOM();

      var confirmBtn = document.getElementById('saraPrintDialogConfirm');
      var cancelBtn = document.getElementById('saraPrintDialogCancel');
      var closeBtn = document.getElementById('saraPrintDialogClose');
      var dialogEl = document.getElementById('saraTexPrintDialog');

      var handleConfirmChoice = function (e) {
        if (e) {
          e.preventDefault();
          e.stopImmediatePropagation();
        }

        var isLandscape = false;
        var landscapeCard = document.getElementById('saraPrintOrientLandscape');
        if (landscapeCard && landscapeCard.classList.contains('selected')) {
          isLandscape = true;
        } else if (window.SaraTexPrint && window.SaraTexPrint.state.orientation === 'landscape') {
          isLandscape = true;
        }
        var orient = isLandscape ? 'landscape' : 'portrait';

        if (window.SaraTexPrint) {
          window.SaraTexPrint.state.orientation = orient;
          window.SaraTexPrint.applyPageStyle();
        }
        document.body.setAttribute('data-print-orientation', orient);

        cleanupListeners();
        window.SaraTexPrint.closeDialog();

        if (typeof onConfirm === 'function') {
          setTimeout(function () {
            onConfirm(orient);
          }, 60);
        }
      };

      var cleanupListeners = function () {
        if (confirmBtn) confirmBtn.removeEventListener('click', handleConfirmChoice, true);
        if (dialogEl) dialogEl.removeEventListener('keydown', handleKeyChoice, true);
        if (cancelBtn) cancelBtn.removeEventListener('click', cleanupListeners);
        if (closeBtn) closeBtn.removeEventListener('click', cleanupListeners);
      };

      var handleKeyChoice = function (e) {
        if (e.key === 'Enter' && !e.target.closest('select')) {
          e.preventDefault();
          e.stopImmediatePropagation();
          handleConfirmChoice(e);
        }
      };

      if (confirmBtn) {
        confirmBtn.addEventListener('click', handleConfirmChoice, true);
      }
      if (dialogEl) {
        dialogEl.addEventListener('keydown', handleKeyChoice, true);
      }
      if (cancelBtn) {
        cancelBtn.addEventListener('click', cleanupListeners, { once: true });
      }
      if (closeBtn) {
        closeBtn.addEventListener('click', cleanupListeners, { once: true });
      }

      window.SaraTexPrint.openDialog(null);
      return;
    }

    if (typeof onConfirm === 'function') {
      onConfirm('portrait');
    }
  }

  /**
   * بدء الطباعة المتسلسلة
   * يعرض اختيار اتجاه الصفحة أولاً، ثم يبدأ مهام الطباعة المستقلة واحداً تلو الآخر
   */
  function startBatch() {
    if (units.length === 0) return;

    openOrientationChoiceDialog(function () {
      beginBatchSequence();
    });
  }

  function beginBatchSequence() {
    // If everything was already completed, reset to start afresh
    if (completedIndices.size === units.length) {
      resetBatch();
    }

    isRunning = true;
    isPaused = false;

    // Update buttons
    if (btnStart) btnStart.style.display = 'none';
    if (btnPause) btnPause.style.display = 'inline-flex';
    if (btnResume) btnResume.style.display = 'none';
    if (btnSkip) btnSkip.style.display = 'inline-flex';
    if (btnPrintCurrent) btnPrintCurrent.style.display = 'none';

    runNextSequentialStep();
  }

  /**
   * إيقاف مؤقت للطباعة
   */
  function pauseBatch() {
    isPaused = true;
    if (autoAdvanceTimer) {
      clearTimeout(autoAdvanceTimer);
      autoAdvanceTimer = null;
    }
    setPausedUI();
  }

  function setPausedUI() {
    if (btnPause) btnPause.style.display = 'none';
    if (btnResume) btnResume.style.display = 'inline-flex';
    if (btnPrintCurrent) btnPrintCurrent.style.display = 'inline-flex';

    if (elBadge) {
      elBadge.className = 'badge';
      elBadge.style.background = '#fef3c7';
      elBadge.style.color = '#b45309';
      elBadge.innerHTML = '<i class="fas fa-pause"></i> متوقف مؤقتاً';
    }
    if (elProgressStatus) {
      elProgressStatus.textContent = 'الطباعة متوقفة مؤقتاً. اضغط استئناف لمتابعة باقي المصانع.';
    }
  }

  /**
   * استئناف الطباعة
   */
  function resumeBatch() {
    isPaused = false;
    isRunning = true;

    if (btnPause) btnPause.style.display = 'inline-flex';
    if (btnResume) btnResume.style.display = 'none';
    if (btnPrintCurrent) btnPrintCurrent.style.display = 'none';

    runNextSequentialStep();
  }

  /**
   * تخطي للمصنع التالي
   */
  function skipCurrentUnit() {
    if (autoAdvanceTimer) {
      clearTimeout(autoAdvanceTimer);
      autoAdvanceTimer = null;
    }

    // Advance index
    for (var i = currentIndex + 1; i < units.length; i++) {
      if (!completedIndices.has(i)) {
        currentIndex = i;
        break;
      }
    }

    updateKPIs();
    if (isRunning && !isPaused) {
      runNextSequentialStep();
    } else {
      var name = units[currentIndex] ? units[currentIndex].getAttribute('data-unit-name') : '';
      if (btnPrintCurrent && name) {
        btnPrintCurrent.innerHTML = '<i class="fas fa-print"></i> طباعة ' + escapeHtml(name) + ' الآن';
      }
    }
  }

  /**
   * إعادة تعيين كامل الحالة
   */
  function resetBatch() {
    if (autoAdvanceTimer) {
      clearTimeout(autoAdvanceTimer);
      autoAdvanceTimer = null;
    }

    isRunning = false;
    isPaused = false;
    currentIndex = 0;
    completedIndices.clear();

    document.body.classList.remove('batch-single-job-active');
    units.forEach(function (u, i) {
      u.removeAttribute('data-active-print-unit');
      u.classList.remove('active-printing-focus');
      updateRowStatus(i, 'pending');
    });

    if (btnStart) btnStart.style.display = 'inline-flex';
    if (btnPause) btnPause.style.display = 'none';
    if (btnResume) btnResume.style.display = 'none';
    if (btnPrintCurrent) btnPrintCurrent.style.display = 'none';
    if (btnSkip) btnSkip.style.display = 'none';

    if (elBadge) {
      elBadge.className = 'badge';
      elBadge.style.background = '#e0f2fe';
      elBadge.style.color = '#0284c7';
      elBadge.innerHTML = '<i class="fas fa-clock"></i> جاهز لبدء المهام';
    }
    if (elProgressStatus) {
      elProgressStatus.textContent = 'بانتظار الضغط على بدء الطباعة';
    }

    updateKPIs();
  }

  /**
   * انتهاء جميع أوامر الطباعة المحددة
   */
  function finishAllBatchJobs() {
    isRunning = false;
    isPaused = false;
    document.body.classList.remove('batch-single-job-active');
    units.forEach(function (u) {
      u.removeAttribute('data-active-print-unit');
      u.classList.remove('active-printing-focus');
    });

    if (btnStart) {
      btnStart.style.display = 'inline-flex';
      btnStart.innerHTML = '<i class="fas fa-redo"></i> إعادة طباعة الكل من جديد';
    }
    if (btnPause) btnPause.style.display = 'none';
    if (btnResume) btnResume.style.display = 'none';
    if (btnPrintCurrent) btnPrintCurrent.style.display = 'none';
    if (btnSkip) btnSkip.style.display = 'none';

    if (elBadge) {
      elBadge.className = 'badge';
      elBadge.style.background = '#dcfce7';
      elBadge.style.color = '#15803d';
      elBadge.innerHTML = '<i class="fas fa-check-double"></i> اكتملت جميع أوامر الطباعة بنجاح (' + units.length + ' مصنع)';
    }
    if (elProgressStatus) {
      elProgressStatus.textContent = 'تم إرسال ' + units.length + ' أمر طباعة مستقل بنجاح إلى الطابعة دون أي تداخل في الصفحات!';
    }

    updateKPIs();
  }

  /**
   * طباعة مصنع واحد محدد فوراً (بنقرة واحدة من الجدول أو من زر المصنع نفسه)
   */
  function printSingleUnitDirect(targetIdx) {
    if (targetIdx < 0 || targetIdx >= units.length) return;

    openOrientationChoiceDialog(function () {
      currentIndex = targetIdx;
      updateKPIs();

      executePrintJobForUnit(targetIdx, function () {
        updateKPIs();
        if (completedIndices.size === units.length) {
          finishAllBatchJobs();
        }
      });
    });
  }

  /**
   * تهيئة الأحداث والروابط
   */
  function attachEventListeners() {
    if (btnStart) {
      btnStart.addEventListener('click', startBatch);
    }
    if (btnPause) {
      btnPause.addEventListener('click', pauseBatch);
    }
    if (btnResume) {
      btnResume.addEventListener('click', resumeBatch);
    }
    if (btnSkip) {
      btnSkip.addEventListener('click', skipCurrentUnit);
    }
    if (btnReset) {
      btnReset.addEventListener('click', resetBatch);
    }
    if (btnPrintCurrent) {
      btnPrintCurrent.addEventListener('click', function () {
        executePrintJobForUnit(currentIndex, function () {
          runNextSequentialStep();
        });
      });
    }

    // Attach click listeners on individual report buttons
    document.querySelectorAll('.btn-print-single-unit').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var targetIdx = parseInt(this.getAttribute('data-unit-target'), 10);
        printSingleUnitDirect(targetIdx);
      });
    });

    // Orientation change listener in station if present
    var orientSelect = document.getElementById('batchOrientationSelect');
    if (orientSelect) {
      orientSelect.addEventListener('change', function () {
        var orient = this.value || 'portrait';
        if (window.SaraTexPrint) {
          window.SaraTexPrint.state.orientation = orient;
          window.SaraTexPrint.applyPageStyle();
        }
      });
    }
  }

  /**
   * الدالة الرئيسية لبدء التشغيل عند جاهزية الصفحة
   */
  function init() {
    units = Array.from(document.querySelectorAll('.factory-report'));
    if (!units.length) return;

    cacheDomElements();
    updateKPIs();
    renderQueueTable();
    attachEventListeners();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

  // Export globally
  window.selectAll = selectAll;
  window.printSingleUnitDirect = printSingleUnitDirect;
  window.startBatchSequentialPrint = startBatch;
})();

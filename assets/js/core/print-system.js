/**
 * Sara Tex ERP - Unified Enterprise Print System v2.0
 *
 * Central print management layer that:
 * 1. Intercepts ALL print triggers (buttons, links, window.print calls)
 * 2. Shows a professional orientation-selection dialog before every print
 * 3. Applies the chosen orientation via dynamic @page CSS
 * 4. Ensures light-mode isolation for all printed output
 * 5. Opens the native browser print dialog only after full preparation
 *
 * This replaces the old toolbar-only approach. No page needs to call
 * window.print() directly anymore — the system handles everything.
 */
(function (window, document) {
  'use strict';

  /* ======================================================================
     CONSTANTS & CONFIGURATION
     ====================================================================== */
  var PAPER_SIZES = {
    a4: { name: 'A4', css: 'A4' },
    a5: { name: 'A5', css: 'A5' },
    letter: { name: 'Letter', css: 'Letter' },
    legal: { name: 'Legal', css: 'Legal' }
  };

  var MARGINS = {
    normal: '10mm',
    compact: '6mm',
    wide: '15mm'
  };

  var PAPER_DIMS_MM = {
    a4: { w: 210, h: 297 },
    a5: { w: 148, h: 210 },
    letter: { w: 215.9, h: 279.4 },
    legal: { w: 215.9, h: 355.6 }
  };

  var MARGIN_VALS_MM = {
    normal: 10,
    compact: 6,
    wide: 15
  };

  var DIALOG_ID = 'saraTexPrintDialog';
  var OVERLAY_ID = 'saraTexPrintOverlay';
  var DYNAMIC_STYLE_ID = 'sara-tex-print-dynamic-page';

  /* ======================================================================
     STATE
     ====================================================================== */
  var SaraTexPrint = {
    state: {
      paperSize: localStorage.getItem('sara_print_paper') || 'a4',
      orientation: localStorage.getItem('sara_print_orientation') || 'portrait',
      margins: localStorage.getItem('sara_print_margins') || 'normal',
      targetSelector: null,
      duplexBalancingEnabled: true,
      lastDuplexReport: [],
      dialogOpen: false,
      pendingPrintCallback: null
    },

    /* ====================================================================
       @PAGE DYNAMIC STYLE MANAGEMENT
       ==================================================================== */
    getPageCSS: function () {
      var paper = (PAPER_SIZES[this.state.paperSize] || PAPER_SIZES.a4).css;
      var orient = this.state.orientation === 'landscape' ? ' landscape' : ' portrait';
      var margin = MARGINS[this.state.margins] || MARGINS.normal;
      return '@page { size: ' + paper + orient + '; margin: ' + margin + '; }';
    },

    applyPageStyle: function () {
      var el = document.getElementById(DYNAMIC_STYLE_ID);
      if (!el) {
        el = document.createElement('style');
        el.id = DYNAMIC_STYLE_ID;
        document.head.appendChild(el);
      }
      el.textContent = this.getPageCSS();
    },

    /* ====================================================================
       ORIENTATION DIALOG — HTML STRUCTURE
       ==================================================================== */
    buildDialogHTML: function () {
      return '' +
        '<div id="' + OVERLAY_ID + '" class="sara-print-overlay" role="presentation"></div>' +
        '<div id="' + DIALOG_ID + '" class="sara-print-dialog" role="dialog" aria-modal="true" aria-labelledby="saraPrintDialogTitle">' +
          '<div class="sara-print-dialog-inner">' +
            /* Header */
            '<div class="sara-print-dialog-header">' +
              '<div class="sara-print-dialog-title-wrap">' +
                '<h2 id="saraPrintDialogTitle" class="sara-print-dialog-title">' +
                  '<i class="fas fa-print" aria-hidden="true"></i> إعدادات الطباعة' +
                '</h2>' +
                '<p class="sara-print-dialog-subtitle">اختر اتجاه الورقة وحجمها قبل بدء الطباعة</p>' +
              '</div>' +
              '<button type="button" class="sara-print-dialog-close" id="saraPrintDialogClose" aria-label="إغلاق">' +
                '<i class="fas fa-times"></i>' +
              '</button>' +
            '</div>' +
            /* Body — Orientation Cards */
            '<div class="sara-print-dialog-body">' +
              '<div class="sara-print-orient-section">' +
                '<label class="sara-print-orient-label">اتجاه الورقة</label>' +
                '<div class="sara-print-orient-cards">' +
                  /* Portrait Card */
                  '<div role="button" tabindex="0" class="sara-print-orient-card" data-orient="portrait" id="saraPrintOrientPortrait">' +
                    '<div class="sara-orient-preview sara-orient-preview-portrait">' +
                      '<div class="sara-orient-page-icon">' +
                        '<div class="sara-orient-line"></div>' +
                        '<div class="sara-orient-line sara-orient-line-short"></div>' +
                        '<div class="sara-orient-line"></div>' +
                        '<div class="sara-orient-line sara-orient-line-short"></div>' +
                        '<div class="sara-orient-line"></div>' +
                      '</div>' +
                    '</div>' +
                    '<div class="sara-orient-info">' +
                      '<span class="sara-orient-name">عمودي (Portrait)</span>' +
                      '<span class="sara-orient-desc">مناسب للمستندات والتقارير الرأسية</span>' +
                    '</div>' +
                  '</div>' +
                  /* Landscape Card */
                  '<div role="button" tabindex="0" class="sara-print-orient-card" data-orient="landscape" id="saraPrintOrientLandscape">' +
                    '<div class="sara-orient-preview sara-orient-preview-landscape">' +
                      '<div class="sara-orient-page-icon sara-orient-page-landscape">' +
                        '<div class="sara-orient-line"></div>' +
                        '<div class="sara-orient-line sara-orient-line-short"></div>' +
                        '<div class="sara-orient-line"></div>' +
                        '<div class="sara-orient-line sara-orient-line-short"></div>' +
                      '</div>' +
                    '</div>' +
                    '<div class="sara-orient-info">' +
                      '<span class="sara-orient-name">أفقي (Landscape)</span>' +
                      '<span class="sara-orient-desc">مناسب للجداول العريضة والمسيرات</span>' +
                    '</div>' +
                  '</div>' +
                '</div>' +
              '</div>' +
              /* Advanced Settings Row */
              '<div class="sara-print-advanced-row">' +
                '<div class="sara-print-adv-group">' +
                  '<label for="saraPrintPaperSize">حجم الورق</label>' +
                  '<select id="saraPrintPaperSize">' +
                    '<option value="a4">A4</option>' +
                    '<option value="a5">A5</option>' +
                    '<option value="letter">Letter</option>' +
                    '<option value="legal">Legal</option>' +
                  '</select>' +
                '</div>' +
                '<div class="sara-print-adv-group">' +
                  '<label for="saraPrintMargins">الهوامش</label>' +
                  '<select id="saraPrintMargins">' +
                    '<option value="normal">عادية (10mm)</option>' +
                    '<option value="compact">ضيقة (6mm)</option>' +
                    '<option value="wide">واسعة (15mm)</option>' +
                  '</select>' +
                '</div>' +
              '</div>' +
              /* Duplex Notice */
              '<div class="sara-print-duplex-notice" style="margin-top: 14px; padding: 10px 14px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; display: flex; align-items: center; gap: 10px; font-size: 0.85rem; color: #166534; direction: rtl; text-align: right;">' +
                '<i class="fas fa-layer-group" style="color: #16a34a; font-size: 1.1rem; flex-shrink: 0;"></i>' +
                '<span><strong>الطباعة المزدوجة (Duplex):</strong> موازنة الصفحات الفردية والزوجية مفعلة تلقائياً لضمان بداية كل عامل/مصنع على ورقة جديدة مستقلة.</span>' +
              '</div>' +
            '</div>' +
            /* Footer — Action Buttons */
            '<div class="sara-print-dialog-footer">' +
              '<button type="button" class="sara-print-btn sara-print-btn-primary" id="saraPrintDialogConfirm">' +
                '<i class="fas fa-print"></i> طباعة' +
              '</button>' +
              '<button type="button" class="sara-print-btn sara-print-btn-cancel" id="saraPrintDialogCancel">' +
                '<i class="fas fa-times"></i> إلغاء' +
              '</button>' +
            '</div>' +
          '</div>' +
        '</div>';
    },

    /* ====================================================================
       DIALOG LIFECYCLE
       ==================================================================== */
    ensureDialogInDOM: function () {
      if (document.getElementById(DIALOG_ID)) return;
      var container = document.createElement('div');
      container.id = 'saraTexPrintDialogRoot';
      container.innerHTML = this.buildDialogHTML();
      document.body.appendChild(container);
      this.bindDialogEvents();
    },

    openDialog: function (callback) {
      this.ensureDialogInDOM();
      this.state.dialogOpen = true;
      this.state.pendingPrintCallback = callback || null;

      var overlay = document.getElementById(OVERLAY_ID);
      var dialog = document.getElementById(DIALOG_ID);
      if (overlay) overlay.classList.add('open');
      if (dialog) dialog.classList.add('open');

      /* Sync UI with current state */
      this.syncDialogUI();

      /* Focus the dialog for accessibility */
      if (dialog) dialog.focus();

      /* Prevent body scroll */
      document.body.style.overflow = 'hidden';
    },

    closeDialog: function () {
      this.state.dialogOpen = false;
      this.state.pendingPrintCallback = null;

      var overlay = document.getElementById(OVERLAY_ID);
      var dialog = document.getElementById(DIALOG_ID);
      if (overlay) overlay.classList.remove('open');
      if (dialog) dialog.classList.remove('open');

      document.body.style.overflow = '';
      if (!this.state.isPrinting) {
        document.body.removeAttribute('data-print-group');
      }
    },

    syncDialogUI: function () {
      /* Orientation cards */
      var portraitCard = document.getElementById('saraPrintOrientPortrait');
      var landscapeCard = document.getElementById('saraPrintOrientLandscape');
      if (portraitCard) portraitCard.classList.toggle('selected', this.state.orientation === 'portrait');
      if (landscapeCard) landscapeCard.classList.toggle('selected', this.state.orientation === 'landscape');

      /* Selects */
      var paperSel = document.getElementById('saraPrintPaperSize');
      var marginSel = document.getElementById('saraPrintMargins');
      if (paperSel) paperSel.value = this.state.paperSize;
      if (marginSel) marginSel.value = this.state.margins;
    },

    selectOrientation: function (orient) {
      this.state.orientation = orient;
      localStorage.setItem('sara_print_orientation', orient);
      this.syncDialogUI();
    },

    bindDialogEvents: function () {
      var self = this;

      /* Close buttons */
      var closeBtn = document.getElementById('saraPrintDialogClose');
      var cancelBtn = document.getElementById('saraPrintDialogCancel');
      var overlay = document.getElementById(OVERLAY_ID);

      if (closeBtn) closeBtn.addEventListener('click', function () { self.closeDialog(); });
      if (cancelBtn) cancelBtn.addEventListener('click', function () { self.closeDialog(); });
      if (overlay) overlay.addEventListener('click', function () { self.closeDialog(); });

      /* Orientation cards */
      var portraitCard = document.getElementById('saraPrintOrientPortrait');
      var landscapeCard = document.getElementById('saraPrintOrientLandscape');
      var handleCardKey = function (e, orient) {
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          self.selectOrientation(orient);
        }
      };
      if (portraitCard) {
        portraitCard.addEventListener('click', function () { self.selectOrientation('portrait'); });
        portraitCard.addEventListener('keydown', function (e) { handleCardKey(e, 'portrait'); });
      }
      if (landscapeCard) {
        landscapeCard.addEventListener('click', function () { self.selectOrientation('landscape'); });
        landscapeCard.addEventListener('keydown', function (e) { handleCardKey(e, 'landscape'); });
      }

      /* Advanced selects */
      var paperSel = document.getElementById('saraPrintPaperSize');
      var marginSel = document.getElementById('saraPrintMargins');
      if (paperSel) {
        paperSel.addEventListener('change', function () {
          self.state.paperSize = this.value;
          localStorage.setItem('sara_print_paper', this.value);
        });
      }
      if (marginSel) {
        marginSel.addEventListener('change', function () {
          self.state.margins = this.value;
          localStorage.setItem('sara_print_margins', this.value);
        });
      }

      /* Confirm (Print) button */
      var confirmBtn = document.getElementById('saraPrintDialogConfirm');
      if (confirmBtn) {
        confirmBtn.addEventListener('click', function () {
          self.closeDialog();
          self.executePrintNow();
        });
      }

      /* Keyboard: Escape to close, Enter to print */
      var dialogEl = document.getElementById(DIALOG_ID);
      if (dialogEl) {
        dialogEl.addEventListener('keydown', function (e) {
          if (e.key === 'Escape') {
            e.preventDefault();
            self.closeDialog();
          }
          if (e.key === 'Enter' && !e.target.closest('select')) {
            e.preventDefault();
            self.closeDialog();
            self.executePrintNow();
          }
        });
      }
    },

    /* ====================================================================
       DUPLEX PRINTING ENGINE (BALANCING RECTO/VERSO FOR BATCH UNITS)
       ==================================================================== */
    getPrintableDimensions: function () {
      var paper = PAPER_DIMS_MM[this.state.paperSize] || PAPER_DIMS_MM.a4;
      var marginMm = MARGIN_VALS_MM[this.state.margins] || MARGIN_VALS_MM.normal;
      var isLandscape = this.state.orientation === 'landscape';

      var totalW = isLandscape ? paper.h : paper.w;
      var totalH = isLandscape ? paper.w : paper.h;

      var printWMm = Math.max(50, totalW - (marginMm * 2));
      var printHMm = Math.max(50, totalH - (marginMm * 2));

      var pxPerMm = 96 / 25.4;
      return {
        widthMm: printWMm,
        heightMm: printHMm,
        widthPx: printWMm * pxPerMm,
        heightPx: printHMm * pxPerMm
      };
    },

    measureUnitPages: function (unit, dims) {
      if (!unit) return 1;

      var isLandscape = (this.state.orientation === 'landscape');
      var widthPx = dims && dims.widthPx ? dims.widthPx : (isLandscape ? 1047 : 718);
      var fontPt = isLandscape ? '9pt' : '8pt';
      var p1Cap = isLandscape ? 790 : 1040;
      var pSubCap = isLandscape ? 780 : 990;

      var sandbox = document.createElement('div');
      sandbox.className = 'sara-tex-measure-sandbox';
      sandbox.setAttribute('data-print-orientation', this.state.orientation);
      sandbox.style.cssText = [
        'position: fixed !important',
        'left: -99999px !important',
        'top: 0 !important',
        'width: ' + widthPx + 'px !important',
        'visibility: hidden !important',
        'pointer-events: none !important',
        'z-index: -99999 !important',
        'background: #ffffff !important',
        'color: #000000 !important',
        'font-size: ' + fontPt + ' !important',
        'direction: rtl !important',
        'text-align: right !important',
        'box-sizing: border-box !important',
        'margin: 0 !important',
        'padding: 0 !important',
        'border: none !important'
      ].join(';');

      var clone = unit.cloneNode(true);
      // Remove any previously inserted blank duplex pages from clone
      var oldBlanks = clone.querySelectorAll('.print-duplex-blank-page');
      for (var b = 0; b < oldBlanks.length; b++) {
        oldBlanks[b].remove();
      }
      clone.style.margin = '0 !important';
      clone.style.marginBottom = '0 !important';

      sandbox.appendChild(clone);
      document.body.appendChild(sandbox);

      var measuredHeight = clone.offsetHeight || sandbox.offsetHeight || 0;
      sandbox.remove();

      var pages = 1;
      if (measuredHeight <= p1Cap) {
        pages = 1;
      } else {
        pages = 1 + Math.ceil((measuredHeight - p1Cap) / pSubCap);
      }

      return Math.max(1, pages);
    },

    balanceDuplexUnits: function (targetSelector) {
      // 1. Clean up ALL previous blank pages from entire DOM
      var oldBlanks = document.querySelectorAll('.print-duplex-blank-page');
      for (var b = 0; b < oldBlanks.length; b++) {
        oldBlanks[b].remove();
      }

      var selector = targetSelector || this.state.targetSelector || '.print-batch-unit, .factory-report, .employee-report, .report-card';
      var rawUnits = document.querySelectorAll(selector);
      if (!rawUnits || rawUnits.length === 0) {
        rawUnits = document.querySelectorAll('.print-report');
      }

      // Check active print group (for male / female filtering in batch reports)
      var activeGroup = document.body.getAttribute('data-print-group') || null;

      var units = [];
      for (var u = 0; u < rawUnits.length; u++) {
        var el = rawUnits[u];

        // If gender filter is active, skip units of the other gender
        if (activeGroup) {
          var groupContainer = el.closest('.report-group');
          if (groupContainer) {
            var g = groupContainer.getAttribute('data-group');
            if (g && g !== activeGroup) {
              continue;
            }
          }
        }

        // Check if element itself or parent is styled display: none
        if (el.closest && el.closest('[style*="display: none"], [style*="display:none"]')) {
          continue;
        }

        var style = window.getComputedStyle(el);
        if (style.display === 'none') {
          continue;
        }

        // OffsetParent check: in standard DOM, if element or parent is display:none, offsetParent is null
        if (el.offsetParent === null && (!el.getClientRects || el.getClientRects().length === 0)) {
          continue;
        }

        units.push(el);
      }

      if (units.length === 0) {
        this.state.lastDuplexReport = [];
        return [];
      }

      var dims = this.getPrintableDimensions();
      var report = [];

      for (var i = 0; i < units.length; i++) {
        var unit = units[i];
        var unitName = unit.getAttribute('data-unit-name') || ('وحدة ' + (i + 1));
        var pages = this.measureUnitPages(unit, dims);
        var isOdd = (pages % 2 !== 0);

        var item = {
          unitName: unitName,
          pages: pages,
          isOdd: isOdd,
          blankAdded: false
        };

        // RULE: If worker/factory requires an ODD number of pages (1, 3, 5, ...),
        // add exactly ONE blank verso page right after it to ensure the NEXT worker
        // starts on the FRONT of a brand-new paper sheet.
        // If EVEN (2, 4, 6, ...), do not add any blank page.
        if (isOdd) {
          var blank = document.createElement('div');
          blank.className = 'print-duplex-blank-page no-screen';
          blank.setAttribute('data-duplex-for', unitName);
          blank.setAttribute('aria-hidden', 'true');
          blank.innerHTML = '<div class="print-duplex-blank-inner"><div class="print-duplex-blank-watermark">صفحة فارغة مخصصة لموازنة الطباعة على الوجهين (Duplex)</div></div>';
          unit.parentNode.insertBefore(blank, unit.nextSibling);
          item.blankAdded = true;
        }

        report.push(item);
      }

      this.state.lastDuplexReport = report;
      return report;
    },


    /* ====================================================================
       PRINT EXECUTION (after dialog confirm)
       ==================================================================== */
    executePrintNow: function () {
      var self = this;

      /* Apply the page style */
      this.applyPageStyle();

      /* Set orientation data attribute on body for CSS to read */
      document.body.setAttribute('data-print-orientation', this.state.orientation);
      this.state.isPrinting = true;

      /* Run duplex balancing before print dialog */
      if (this.state.duplexBalancingEnabled) {
        try {
          this.balanceDuplexUnits(this.state.targetSelector);
        } catch (duplexErr) {
          console.error('[SaraTexPrint] Duplex balancing error:', duplexErr);
        }
      }

      /* Wait a small tick to ensure styles are applied */
      setTimeout(function () {
        try {
          if (typeof self.state.pendingPrintCallback === 'function') {
            self.state.pendingPrintCallback();
          }
        } catch (cbErr) {
          console.error('[SaraTexPrint] Callback error:', cbErr);
        }

        if (typeof window.__nativePrint === 'function') {
          window.__nativePrint();
        } else {
          window.print();
        }

        setTimeout(function () {
          self.state.isPrinting = false;
        }, 1000);
      }, 100);
    },

    /* ====================================================================
       PUBLIC API — Called by pages or intercepted buttons
       ==================================================================== */
    /**
     * Show the orientation dialog then print.
     * Optional callback runs right before window.print().
     */
    print: function (callback) {
      this.openDialog(callback);
    },

    /**
     * Legacy & batch compatibility: executePrint(selector)
     * Sets target batch selector, balances duplex units, routes through dialog.
     */
    executePrint: function (selector) {
      this.state.targetSelector = selector || null;
      this.openDialog(null);
    },

    /* ====================================================================
       GLOBAL INTERCEPT — Catch all window.print() calls and print buttons
       ==================================================================== */
    interceptPrintTriggers: function () {
      var self = this;

      /**
       * Override window.print to route through the dialog.
       * This catches onclick="window.print()" and href="javascript:window.print();"
       */
      var nativePrint = window.print.bind(window);
      window.__nativePrint = nativePrint;

      window.print = function () {
        if (self.state.isPrinting || window.__sara_sequential_job || document.body.classList.contains('batch-single-job-active')) {
          self.applyPageStyle();
          document.body.setAttribute('data-print-orientation', self.state.orientation);
          nativePrint();
          return;
        }
        /* Otherwise show the dialog first */
        self.openDialog(null);
      };

      /**
       * Also intercept click events on links with href="javascript:window.print()"
       */
      document.addEventListener('click', function (e) {
        var link = e.target.closest('a[href*="window.print"]');
        if (link && !self.state.dialogOpen && !self.state.isPrinting && !window.__sara_sequential_job && !document.body.classList.contains('batch-single-job-active')) {
          e.preventDefault();
          e.stopPropagation();
          self.openDialog(null);
          return false;
        }
      }, true);
    },

    /* ====================================================================
       REMOVE OLD TOOLBAR (replaced by dialog)
       ==================================================================== */
    removeOldToolbar: function () {
      var old = document.getElementById('sara-tex-print-toolbar');
      if (old) old.remove();
    },

    /* ====================================================================
       INITIALIZATION
       ==================================================================== */
    init: function () {
      this.applyPageStyle();
      this.interceptPrintTriggers();
      this.removeOldToolbar();

      var self = this;
      window.addEventListener('beforeprint', function () {
        self.applyPageStyle();
        document.body.setAttribute('data-print-orientation', self.state.orientation);
        if (self.state.duplexBalancingEnabled && !document.body.classList.contains('batch-single-job-active') && (!self.state.lastDuplexReport || self.state.lastDuplexReport.length === 0)) {
          try {
            self.balanceDuplexUnits(self.state.targetSelector);
          } catch (e) {
            console.error('[SaraTexPrint] beforeprint duplex error:', e);
          }
        }
      });

      window.addEventListener('afterprint', function () {
        document.body.removeAttribute('data-print-group');
        self.state.lastDuplexReport = [];
        var oldBlanks = document.querySelectorAll('.print-duplex-blank-page');
        for (var b = 0; b < oldBlanks.length; b++) {
          oldBlanks[b].remove();
        }
      });
    }
  };

  /* ======================================================================
     BOOT
     ====================================================================== */
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      SaraTexPrint.init();
    });
  } else {
    SaraTexPrint.init();
  }

  window.SaraTexPrint = SaraTexPrint;

}(window, document));

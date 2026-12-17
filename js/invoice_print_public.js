/**
 * Sara Tex ERP - Ultra-HD Landscape Invoice Image Generator & Sharing Engine
 * Supports: Special Client Invoices Public Share View
 * Preserves 100% Arabic Ligatures, English, Numbers & Symbols via html-to-image (with html2canvas fallback)
 */
(function () {
  'use strict';

  const downloadBtn = document.getElementById('download_image');
  const shareBtn = document.getElementById('share_image');

  const CAPTURE_WIDTH = 1140; // Landscape base width in px - fits 8-col table with 0-offset symmetry
  const CAPTURE_SCALE = 2.5;  // 1140 * 2.5 = 2850px Ultra HD resolution

  async function ensureHtmlToImage() {
    if (window.htmlToImage && typeof window.htmlToImage.toBlob === 'function') {
      return window.htmlToImage;
    }
    const cdns = [
      '../assets/js/html-to-image.min.js',
      'assets/js/html-to-image.min.js',
      'https://cdn.jsdelivr.net/npm/html-to-image@1.11.11/dist/html-to-image.min.js'
    ];
    for (const src of cdns) {
      try {
        await new Promise((resolve, reject) => {
          const s = document.createElement('script');
          s.src = src;
          s.onload = resolve;
          s.onerror = reject;
          document.head.appendChild(s);
        });
        if (window.htmlToImage && typeof window.htmlToImage.toBlob === 'function') {
          return window.htmlToImage;
        }
      } catch (e) {
        console.warn('Failed loading htmlToImage from:', src, e);
      }
    }
    return null;
  }

  async function ensureHtml2Canvas() {
    if (typeof window.html2canvas === 'function') {
      return window.html2canvas;
    }
    const cdns = [
      '../assets/js/html2canvas.min.js',
      'assets/js/html2canvas.min.js',
      'https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js'
    ];
    for (const src of cdns) {
      try {
        await new Promise((resolve, reject) => {
          const s = document.createElement('script');
          s.src = src;
          s.onload = resolve;
          s.onerror = reject;
          document.head.appendChild(s);
        });
        if (typeof window.html2canvas === 'function') {
          return window.html2canvas;
        }
      } catch (e) {
        console.warn('Failed loading html2canvas from:', src, e);
      }
    }
    return null;
  }

  function setButtonState(btn, loading, msg) {
    if (!btn) return;
    if (loading) {
      btn.dataset.origHtml = btn.innerHTML;
      btn.disabled = true;
      btn.style.opacity = '0.7';
      btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> ' + (msg || 'جاري تجهيز الصورة...');
    } else {
      btn.disabled = false;
      btn.style.opacity = '';
      if (btn.dataset.origHtml) {
        btn.innerHTML = btn.dataset.origHtml;
      }
    }
  }

  async function waitForImages(element) {
    const images = Array.from(element.querySelectorAll('img'));
    await Promise.all(images.map(img => {
      if (img.complete) return Promise.resolve();
      return new Promise(resolve => {
        let done = false;
        const finish = () => {
          if (!done) {
            done = true;
            resolve();
          }
        };
        img.addEventListener('load', finish, { once: true });
        img.addEventListener('error', finish, { once: true });
        setTimeout(finish, 2000);
      });
    }));
  }

  function sanitizeModernCssColors(clonedDoc) {
    const colorProps = ['color', 'backgroundColor', 'borderColor'];
    clonedDoc.querySelectorAll('*').forEach(node => {
      const computed = clonedDoc.defaultView.getComputedStyle(node);
      colorProps.forEach(prop => {
        const val = computed[prop];
        if (val && /\b(?:color-mix|lab|lch|oklab|oklch|light-dark)\(/i.test(val)) {
          node.style[prop] = '#0f172a';
        }
      });
    });
  }

  function canvasToBlob(canvas) {
    return new Promise((resolve, reject) => {
      if (!canvas || !canvas.width || !canvas.height) {
        reject(new Error('صورة الفاتورة فارغة أو تعذر إنشاؤها.'));
        return;
      }
      canvas.toBlob((blob) => {
        if (!blob) {
          reject(new Error('تعذر تحويل الصورة إلى ملف.'));
        } else {
          resolve(blob);
        }
      }, 'image/png');
    });
  }

  async function generateLandscapeInvoiceBlob() {
    const sheet = document.querySelector('.invoice-sheet');
    if (!sheet) {
      throw new Error('لم يتم العثور على ورقة الفاتورة (.invoice-sheet).');
    }

    if (document.fonts && document.fonts.ready) {
      try {
        await document.fonts.ready;
      } catch (e) {}
    }

    await waitForImages(sheet);

    // Find parent container (.invoice-print-view) to unconstrain any max-width
    const container = sheet.closest('.invoice-print-view') || sheet.parentElement;
    const prevContainerW = container ? container.style.width : '';
    const prevContainerMinW = container ? container.style.minWidth : '';
    const prevContainerMaxW = container ? container.style.maxWidth : '';
    const prevContainerOverflow = container ? container.style.overflow : '';
    const prevContainerPadding = container ? container.style.padding : '';
    const prevContainerMargin = container ? container.style.margin : '';

    // Save inline styles of sheet
    const prevWidth = sheet.style.width;
    const prevMinWidth = sheet.style.minWidth;
    const prevMaxWidth = sheet.style.maxWidth;
    const prevBoxSizing = sheet.style.boxSizing;
    const prevOverflow = sheet.style.overflow;
    const prevOverflowX = sheet.style.overflowX;
    const prevOverflowY = sheet.style.overflowY;
    const prevMargin = sheet.style.margin;
    const prevPadding = sheet.style.padding;

    // Unconstrain container and center it
    if (container) {
      container.style.setProperty('width', CAPTURE_WIDTH + 'px', 'important');
      container.style.setProperty('min-width', CAPTURE_WIDTH + 'px', 'important');
      container.style.setProperty('max-width', CAPTURE_WIDTH + 'px', 'important');
      container.style.setProperty('overflow', 'visible', 'important');
      container.style.setProperty('padding', '0', 'important');
      container.style.setProperty('margin', '0 auto', 'important');
      container.style.setProperty('display', 'flex', 'important');
      container.style.setProperty('flex-direction', 'column', 'important');
      container.style.setProperty('align-items', 'center', 'important');
    }

    // Force exact landscape width for high quality rendering with ample margins
    sheet.style.setProperty('width', CAPTURE_WIDTH + 'px', 'important');
    sheet.style.setProperty('min-width', CAPTURE_WIDTH + 'px', 'important');
    sheet.style.setProperty('max-width', CAPTURE_WIDTH + 'px', 'important');
    sheet.style.setProperty('box-sizing', 'border-box', 'important');
    sheet.style.setProperty('overflow', 'visible', 'important');
    sheet.style.setProperty('overflow-x', 'visible', 'important');
    sheet.style.setProperty('overflow-y', 'visible', 'important');
    sheet.style.setProperty('padding', '32px 36px', 'important');
    sheet.style.setProperty('margin', '0 auto', 'important');

    const tableWraps = Array.from(sheet.querySelectorAll('.table-wrap, .table-container'));
    const prevTwStyles = tableWraps.map(tw => ({
      el: tw,
      overflow: tw.style.overflow,
      overflowX: tw.style.overflowX,
      width: tw.style.width,
      maxWidth: tw.style.maxWidth
    }));
    tableWraps.forEach(tw => {
      tw.style.setProperty('overflow', 'visible', 'important');
      tw.style.setProperty('overflow-x', 'visible', 'important');
      tw.style.setProperty('width', '100%', 'important');
      tw.style.setProperty('max-width', 'none', 'important');
    });

    // Wait for full layout reflow
    await new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r)));

    const captureHeight = Math.ceil(Math.max(sheet.scrollHeight, sheet.offsetHeight, sheet.clientHeight)) + 8;

    try {
      // 1. Try html-to-image (preserves HarfBuzz native Arabic cursive shaping & mixed bidi text 100%)
      const hti = await ensureHtmlToImage();
      if (hti) {
        try {
          const blob = await hti.toBlob(sheet, {
            pixelRatio: CAPTURE_SCALE,
            backgroundColor: '#ffffff',
            width: CAPTURE_WIDTH,
            height: captureHeight,
            canvasWidth: CAPTURE_WIDTH,
            canvasHeight: captureHeight,
            skipFonts: true,
            filter: (node) => {
              if (!node || !node.classList) return true;
              return !node.classList.contains('no-capture') &&
                     !node.classList.contains('no-print') &&
                     !node.classList.contains('actions');
            }
          });
          if (blob && blob.size > 1000) {
            return blob;
          }
        } catch (htiErr) {
          console.warn('html-to-image failed, falling back to html2canvas:', htiErr);
        }
      }

      // 2. Fallback to html2canvas if html-to-image is unavailable or fails
      const h2c = await ensureHtml2Canvas();
      if (!h2c) {
        throw new Error('تعذر تحميل مكتبة معالجة وتصدير الصور.');
      }

      const canvas = await h2c(sheet, {
        scale: CAPTURE_SCALE,
        useCORS: true,
        allowTaint: false,
        foreignObjectRendering: false,
        backgroundColor: '#ffffff',
        logging: false,
        width: CAPTURE_WIDTH,
        windowWidth: CAPTURE_WIDTH + 100,
        height: captureHeight,
        windowHeight: captureHeight + 200,
        scrollX: 0,
        scrollY: 0,
        onclone: (clonedDoc) => {
          sanitizeModernCssColors(clonedDoc);

          const overrideStyle = clonedDoc.createElement('style');
          overrideStyle.textContent = `
            *::-webkit-scrollbar { display: none !important; width: 0 !important; height: 0 !important; }
            .invoice-sheet, .table-wrap, .table-container, table {
              overflow: visible !important;
              overflow-x: visible !important;
              scrollbar-width: none !important;
              max-width: none !important;
            }
          `;
          clonedDoc.head.appendChild(overrideStyle);

          const clonedContainer = clonedDoc.querySelector('.invoice-print-view');
          if (clonedContainer) {
            clonedContainer.style.setProperty('width', CAPTURE_WIDTH + 'px', 'important');
            clonedContainer.style.setProperty('min-width', CAPTURE_WIDTH + 'px', 'important');
            clonedContainer.style.setProperty('max-width', CAPTURE_WIDTH + 'px', 'important');
            clonedContainer.style.setProperty('overflow', 'visible', 'important');
            clonedContainer.style.setProperty('margin', '0 auto', 'important');
            clonedContainer.style.setProperty('padding', '0', 'important');
            clonedContainer.style.setProperty('display', 'flex', 'important');
            clonedContainer.style.setProperty('flex-direction', 'column', 'important');
            clonedContainer.style.setProperty('align-items', 'center', 'important');
          }
          const clonedSheet = clonedDoc.querySelector('.invoice-sheet');
          if (clonedSheet) {
            clonedSheet.style.setProperty('width', CAPTURE_WIDTH + 'px', 'important');
            clonedSheet.style.setProperty('min-width', CAPTURE_WIDTH + 'px', 'important');
            clonedSheet.style.setProperty('max-width', CAPTURE_WIDTH + 'px', 'important');
            clonedSheet.style.setProperty('box-sizing', 'border-box', 'important');
            clonedSheet.style.setProperty('overflow', 'visible', 'important');
            clonedSheet.style.setProperty('margin', '0 auto', 'important');
            clonedSheet.style.setProperty('padding', '32px 36px', 'important');
            clonedSheet.style.setProperty('background', '#ffffff', 'important');
            clonedSheet.style.setProperty('box-shadow', 'none', 'important');
          }
          clonedDoc.querySelectorAll('.no-capture, .no-print, .actions').forEach(el => el.remove());
        }
      });

      return await canvasToBlob(canvas);
    } finally {
      // Restore table wraps
      prevTwStyles.forEach(s => {
        s.el.style.overflow = s.overflow;
        s.el.style.overflowX = s.overflowX;
        s.el.style.width = s.width;
        s.el.style.maxWidth = s.maxWidth;
      });

      // Restore container & sheet styles
      if (container) {
        container.style.width = prevContainerW;
        container.style.minWidth = prevContainerMinW;
        container.style.maxWidth = prevContainerMaxW;
        container.style.overflow = prevContainerOverflow;
        container.style.padding = prevContainerPadding;
        container.style.margin = prevContainerMargin;
      }
      sheet.style.width = prevWidth;
      sheet.style.minWidth = prevMinWidth;
      sheet.style.maxWidth = prevMaxWidth;
      sheet.style.boxSizing = prevBoxSizing;
      sheet.style.overflow = prevOverflow;
      sheet.style.overflowX = prevOverflowX;
      sheet.style.overflowY = prevOverflowY;
      sheet.style.margin = prevMargin;
      sheet.style.padding = prevPadding;
    }
  }

  function getFileName() {
    const rawName = window.INVOICE_CLIENT_NAME || 'عميل';
    const clientName = rawName.replace(/[\\/:*?"<>|]/g, '-').trim();
    const invoiceId = window.INVOICE_ID || '';
    const dateStr = new Date().toISOString().slice(0, 10);
    return `فاتورة_خاصة_${clientName}_#${invoiceId}_${dateStr}.png`;
  }

  function downloadBlob(blob, fileName) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = fileName;
    a.style.display = 'none';
    document.body.appendChild(a);
    a.click();
    setTimeout(() => {
      a.remove();
      URL.revokeObjectURL(url);
    }, 2000);
  }

  // Handle Download Image
  if (downloadBtn) {
    downloadBtn.addEventListener('click', async function () {
      setButtonState(downloadBtn, true, 'جاري إنشاء الصورة (Landscape HD)...');
      try {
        const blob = await generateLandscapeInvoiceBlob();
        const fileName = getFileName();
        downloadBlob(blob, fileName);
      } catch (err) {
        console.error('Download public invoice error:', err);
        alert('حدث خطأ أثناء تنزيل الفاتورة كصورة: ' + (err.message || err));
      } finally {
        setButtonState(downloadBtn, false);
      }
    });
  }

  // Handle Share Image
  if (shareBtn) {
    shareBtn.addEventListener('click', async function () {
      setButtonState(shareBtn, true, 'جاري تجهيز الصورة للمشاركة...');
      try {
        const blob = await generateLandscapeInvoiceBlob();
        const fileName = getFileName();

        // Check if Web Share API with files is available
        const file = new File([blob], fileName, { type: 'image/png' });
        const canShareFiles = navigator.share && navigator.canShare && navigator.canShare({ files: [file] });

        if (canShareFiles) {
          try {
            await navigator.share({
              title: fileName.replace('.png', ''),
              text: `فاتورة مبيعات خاصة معتمدة - ${window.INVOICE_CLIENT_NAME || ''}`,
              files: [file]
            });
            return;
          } catch (shareErr) {
            if (shareErr.name === 'AbortError') {
              return; // User canceled share sheet
            }
            console.warn('Share API error, falling back to download:', shareErr);
          }
        }

        // Fallback for desktop browsers or browsers not supporting file sharing
        downloadBlob(blob, fileName);
        alert('تم تنزيل الفاتورة كصورة أفقية عالية الجودة بنجاح على جهازك (حيث أن متصفح الكمبيوتر لا يدعم المشاركة المباشرة للصور).');
      } catch (err) {
        console.error('Share public invoice error:', err);
        alert('حدث خطأ أثناء معالجة مشاركة الفاتورة: ' + (err.message || err));
      } finally {
        setButtonState(shareBtn, false);
      }
    });
  }
})();

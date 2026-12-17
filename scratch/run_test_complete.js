const http = require('http');
const fs = require('fs');
const { exec } = require('child_process');

const testHtml = `
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<link rel="stylesheet" href="/assets/css/style.css">
<link rel="stylesheet" href="/assets/css/tables.css">
<link rel="stylesheet" href="/assets/css/responsive.css">
<link rel="stylesheet" href="/assets/css/components.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<script src="/assets/js/html-to-image.min.js"></script>
<style>
  .invoice-print-view {
    max-width: 900px;
    margin: 0 auto;
    padding: 24px 16px;
  }
  .invoice-sheet,
  .card.invoice-sheet,
  .card:has(> .table-wrap).invoice-sheet {
    overflow: visible !important;
    overflow-x: visible !important;
    max-width: none !important;
  }
  .invoice-sheet .table-wrap {
    overflow: visible !important;
    overflow-x: visible !important;
    scrollbar-width: none !important;
  }
  .invoice-sheet::-webkit-scrollbar,
  .invoice-sheet *::-webkit-scrollbar {
    display: none !important;
    width: 0 !important;
    height: 0 !important;
  }
  .invoice-sheet {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 32px 30px;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
    color: #0f172a;
    box-sizing: border-box;
    width: 100%;
    direction: rtl;
    text-align: right;
  }
  .invoice-net-total-box {
    background: #f8fafc !important;
    border: 2px solid #0f172a !important;
    border-radius: 8px !important;
    padding: 12px 18px !important;
    display: flex !important;
    justify-content: space-between !important;
    align-items: center !important;
    margin-top: 12px !important;
  }
  bdi, .bidi-text {
    unicode-bidi: isolate !important;
    display: inline-block !important;
  }
  .ltr-text {
    direction: ltr !important;
    unicode-bidi: isolate !important;
    display: inline-block !important;
    font-family: 'Segoe UI', Tahoma, Consolas, sans-serif !important;
  }
</style>
</head>
<body style="background: #f1f5f9; padding: 20px;">

<main class="settings-container invoice-print-view">
  <div class="card invoice-sheet">
    <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 2.5px solid #0284c7; padding-bottom: 18px; margin-bottom: 20px;">
      <div style="display: flex; align-items: center; gap: 16px;">
        <i class="fas fa-industry fa-3x" style="color: #0284c7;"></i>
        <div>
          <h1 style="margin: 0; font-size: 1.6rem; font-weight: 900; color: #1e293b;">
            <bdi class="bidi-text">ساره تكس</bdi>
          </h1>
          <p style="margin: 4px 0 0 0; color: #64748b; font-size: 0.9rem; font-weight: 600;">فاتورة مبيعات نقدية معتمدة</p>
        </div>
      </div>
      <div style="text-align: left;">
        <div style="background: #e0f2fe; color: #0284c7; border: 1px solid #bae6fd; padding: 6px 16px; border-radius: 20px; font-weight: 800; font-size: 1rem; display: inline-block;">
          فاتورة رقم <span class="ltr-text" dir="ltr">#65</span>
        </div>
        <p style="margin: 6px 0 0 0; color: #64748b; font-size: 0.85rem; font-weight: 600;">
          <i class="far fa-calendar-alt"></i> التاريخ: <span class="ltr-text" dir="ltr">2026-10-06</span>
        </p>
      </div>
    </div>

    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px 20px; margin-bottom: 20px; display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px;">
      <div>
        <span style="font-size: 0.8rem; color: #64748b; display: block; margin-bottom: 2px;">العميل المكرم:</span>
        <strong style="font-size: 1.1rem; color: #0f172a;"><bdi class="bidi-text">00000</bdi></strong>
      </div>
      <div>
        <span style="font-size: 0.8rem; color: #64748b; display: block; margin-bottom: 2px;">رقم الهاتف:</span>
        <strong style="font-size: 1.05rem; color: #0f172a;"><span class="ltr-text" dir="ltr">01885588</span></strong>
      </div>
      <div>
        <span style="font-size: 0.8rem; color: #64748b; display: block; margin-bottom: 2px;">تاريخ الإصدار:</span>
        <strong style="font-size: 1.05rem; color: #0f172a;"><span class="ltr-text" dir="ltr">2026-10-06</span></strong>
      </div>
    </div>

    <div class="table-wrap mb-4" style="border: 1px solid #cbd5e1; border-radius: 8px;">
      <table class="data-table" style="width: 100%; border-collapse: collapse;">
        <thead>
          <tr style="background: #f1f5f9; color: #334155;">
            <th style="width: 40px; text-align: center; padding: 9px 8px;">م</th>
            <th style="text-align: right; padding: 9px 8px;">اسم الصنف / الموديل</th>
            <th style="text-align: center; padding: 9px 8px;">عدد الشكاير</th>
            <th style="text-align: center; padding: 9px 8px;">دستة / شكارة</th>
            <th style="text-align: center; padding: 9px 8px;">قطع مفردة</th>
            <th style="text-align: center; padding: 9px 8px;">إجمالي القطع</th>
            <th style="text-align: right; padding: 9px 8px;">سعر القطعة</th>
            <th style="text-align: right; padding: 9px 8px;">إجمالي الصنف</th>
          </tr>
        </thead>
        <tbody>
          <tr><td style="text-align: center;">1</td><td><bdi class="bidi-text">ستان تمارا</bdi></td><td style="text-align: center;">18</td><td style="text-align: center;">4</td><td style="text-align: center;">0</td><td style="text-align: center;"><span class="ltr-text" dir="ltr">864</span></td><td style="text-align: right;"><span class="ltr-text" dir="ltr">117.00</span> ج.م</td><td style="text-align: right; font-weight: bold;"><span class="ltr-text" dir="ltr">101,088.00</span> ج.م</td></tr>
          <tr><td style="text-align: center;">2</td><td><bdi class="bidi-text">جيب بيج سايز</bdi></td><td style="text-align: center;">9</td><td style="text-align: center;">4</td><td style="text-align: center;">0</td><td style="text-align: center;"><span class="ltr-text" dir="ltr">432</span></td><td style="text-align: right;"><span class="ltr-text" dir="ltr">128.00</span> ج.م</td><td style="text-align: right; font-weight: bold;"><span class="ltr-text" dir="ltr">55,296.00</span> ج.م</td></tr>
          <tr><td style="text-align: center;">3</td><td><bdi class="bidi-text">بيج سايز دب</bdi></td><td style="text-align: center;">7</td><td style="text-align: center;">4</td><td style="text-align: center;">0</td><td style="text-align: center;"><span class="ltr-text" dir="ltr">336</span></td><td style="text-align: right;"><span class="ltr-text" dir="ltr">128.00</span> ج.م</td><td style="text-align: right; font-weight: bold;"><span class="ltr-text" dir="ltr">43,008.00</span> ج.م</td></tr>
          <tr><td style="text-align: center;">4</td><td><bdi class="bidi-text">جيب تايجر تمارا فري سايز</bdi></td><td style="text-align: center;">19</td><td style="text-align: center;">4</td><td style="text-align: center;">36</td><td style="text-align: center;"><span class="ltr-text" dir="ltr">948</span></td><td style="text-align: right;"><span class="ltr-text" dir="ltr">117.00</span> ج.م</td><td style="text-align: right; font-weight: bold;"><span class="ltr-text" dir="ltr">110,916.00</span> ج.م</td></tr>
          <tr><td style="text-align: center;">5</td><td><bdi class="bidi-text">ستان AS فري سايز</bdi></td><td style="text-align: center;">8</td><td style="text-align: center;">4</td><td style="text-align: center;">36</td><td style="text-align: center;"><span class="ltr-text" dir="ltr">420</span></td><td style="text-align: right;"><span class="ltr-text" dir="ltr">117.00</span> ج.م</td><td style="text-align: right; font-weight: bold;"><span class="ltr-text" dir="ltr">49,140.00</span> ج.م</td></tr>
        </tbody>
      </table>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
      <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px 18px;">
        <h4 style="margin: 0 0 10px 0; color: #475569; font-weight: 800;">إجمالي كميات الإرسالية</h4>
        <div style="display: flex; justify-content: space-between; padding: 5px 0; border-bottom: 1px dashed #e2e8f0;">
          <span style="color: #64748b;">إجمالي عدد الشكاير:</span>
          <strong>88 شكارة</strong>
        </div>
        <div style="display: flex; justify-content: space-between; padding: 5px 0;">
          <span style="color: #64748b;">إجمالي عدد القطع:</span>
          <strong>4,362 قطعة</strong>
        </div>
      </div>
      <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px 18px;">
        <div style="display: flex; justify-content: space-between; padding: 5px 0; border-bottom: 1px dashed #e2e8f0;">
          <span style="color: #64748b;">إجمالي البضاعة:</span>
          <strong><span class="ltr-text" dir="ltr">509,442.00</span> ج.م</strong>
        </div>
        <div class="invoice-net-total-box">
          <span class="net-label">الصافي النهائي المطلوب:</span>
          <span class="net-value">509,442.00 ج.م</span>
        </div>
      </div>
    </div>

    <div style="margin-top: 36px; display: flex; justify-content: space-between; text-align: center;">
      <div style="flex: 1;"><div style="font-weight: 700; color: #475569; margin-bottom: 40px;">توقيع المستلم (العميل)</div><div style="border-top: 1.5px dashed #94a3b8; width: 70%; margin: 0 auto;"></div></div>
      <div style="flex: 1;"><div style="font-weight: 700; color: #475569; margin-bottom: 40px;">مسؤول المبيعات</div><div style="border-top: 1.5px dashed #94a3b8; width: 70%; margin: 0 auto;"></div></div>
      <div style="flex: 1;"><div style="font-weight: 700; color: #475569; margin-bottom: 40px;">اعتماد إدارة المصنع</div><div style="border-top: 1.5px dashed #94a3b8; width: 70%; margin: 0 auto;"></div></div>
    </div>
  </div>
</main>

<textarea id="output" style="width:100%;height:100px;"></textarea>

<script>
window.addEventListener('DOMContentLoaded', async () => {
  try {
    const sheet = document.querySelector('.invoice-sheet');
    const container = sheet.closest('.invoice-print-view') || sheet.parentElement;
    const CAPTURE_WIDTH = 1200;

    // Apply !important inline styles so no responsive rule can constrain
    if (container) {
      container.style.setProperty('width', (CAPTURE_WIDTH + 60) + 'px', 'important');
      container.style.setProperty('min-width', (CAPTURE_WIDTH + 60) + 'px', 'important');
      container.style.setProperty('max-width', 'none', 'important');
      container.style.setProperty('overflow', 'visible', 'important');
      container.style.setProperty('padding', '0', 'important');
      container.style.setProperty('margin', '0 auto', 'important');
    }

    sheet.style.setProperty('width', CAPTURE_WIDTH + 'px', 'important');
    sheet.style.setProperty('min-width', CAPTURE_WIDTH + 'px', 'important');
    sheet.style.setProperty('max-width', CAPTURE_WIDTH + 'px', 'important');
    sheet.style.setProperty('box-sizing', 'border-box', 'important');
    sheet.style.setProperty('overflow', 'visible', 'important');
    sheet.style.setProperty('overflow-x', 'visible', 'important');
    sheet.style.setProperty('margin', '0 auto', 'important');

    sheet.querySelectorAll('.table-wrap').forEach(el => {
      el.style.setProperty('overflow', 'visible', 'important');
      el.style.setProperty('overflow-x', 'visible', 'important');
      el.style.setProperty('scrollbar-width', 'none', 'important');
    });

    await new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r)));

    const captureHeight = Math.ceil(Math.max(sheet.scrollHeight, sheet.offsetHeight)) + 10;

    const dataUrl = await htmlToImage.toPng(sheet, {
      pixelRatio: 2.5,
      backgroundColor: '#ffffff',
      width: CAPTURE_WIDTH,
      height: captureHeight,
      canvasWidth: CAPTURE_WIDTH,
      canvasHeight: captureHeight,
      skipFonts: true
    });

    document.getElementById('output').textContent = dataUrl;
  } catch(e) {
    document.getElementById('output').textContent = 'ERR:' + e.message;
  }
});
</script>
</body>
</html>
`;

fs.writeFileSync('scratch/test_complete_invoice.html', testHtml);

const server = http.createServer((req, res) => {
  let p = '.' + req.url;
  if (req.url === '/') p = './scratch/test_complete_invoice.html';
  if (fs.existsSync(p)) {
    if (p.endsWith('.js')) res.writeHead(200, { 'Content-Type': 'application/javascript' });
    else if (p.endsWith('.css')) res.writeHead(200, { 'Content-Type': 'text/css' });
    else res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
    res.end(fs.readFileSync(p));
  } else {
    res.writeHead(404); res.end('Not found');
  }
});

server.listen(9890, () => {
  const edgePath = '"C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe"';
  // Simulate small screen (1024x768)
  const cmd = `${edgePath} --headless --window-size=1024,768 --disable-gpu --run-all-compositor-stages-before-draw --virtual-time-budget=3000 --dump-dom http://localhost:9890/scratch/test_complete_invoice.html`;
  exec(cmd, { maxBuffer: 1024 * 1024 * 50 }, (err, stdout) => {
    const m = stdout ? stdout.match(/<textarea id="output"[^>]*>([\s\S]*?)<\/textarea>/) : null;
    if (m && m[1].startsWith('data:image/png;base64,')) {
      const b64 = m[1].replace(/^data:image\/png;base64,/, '');
      fs.writeFileSync('scratch/perfect_complete_invoice.png', b64, 'base64');
      console.log('SUCCESS: Saved scratch/perfect_complete_invoice.png Size:', fs.statSync('scratch/perfect_complete_invoice.png').size);
    } else {
      console.log('OUTPUT:', m ? m[1].substring(0, 200) : 'none');
    }
    server.close();
  });
});

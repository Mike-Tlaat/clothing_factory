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
<script src="/assets/js/html-to-image.min.js"></script>
<style>
  .invoice-print-view {
    max-width: 900px;
    margin: 0 auto;
    padding: 24px 16px;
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
</style>
</head>
<body style="background: #f1f5f9; padding: 20px;">

<main class="settings-container invoice-print-view">
  <div class="card invoice-sheet">
    <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 2.5px solid #0284c7; padding-bottom: 18px; margin-bottom: 20px;">
      <div>
        <h1 style="margin: 0; font-size: 1.6rem; font-weight: 900; color: #1e293b;">ساره تكس</h1>
        <p style="margin: 4px 0 0 0; color: #64748b;">فاتورة مبيعات نقدية معتمدة</p>
      </div>
      <div style="text-align: left;">
        <div style="background: #e0f2fe; color: #0284c7; border: 1px solid #bae6fd; padding: 6px 16px; border-radius: 20px; font-weight: 800; font-size: 1rem; display: inline-block;">
          فاتورة رقم #65
        </div>
        <p style="margin: 6px 0 0 0; color: #64748b; font-size: 0.85rem;">التاريخ: 2026-10-06</p>
      </div>
    </div>

    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px 20px; margin-bottom: 20px; display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px;">
      <div>العميل المكرم: <strong>00000</strong></div>
      <div>رقم الهاتف: <strong>01885588</strong></div>
      <div>تاريخ الإصدار: <strong>2026-10-06</strong></div>
    </div>

    <div class="table-wrap mb-4" style="border: 1px solid #cbd5e1; border-radius: 8px;">
      <table class="data-table" style="width: 100%; border-collapse: collapse;">
        <thead>
          <tr style="background: #f1f5f9;">
            <th>م</th>
            <th>اسم الصنف / الموديل</th>
            <th>عدد الشكاير</th>
            <th>دستة / شكارة</th>
            <th>قطع مفردة</th>
            <th>إجمالي القطع</th>
            <th>سعر القطعة</th>
            <th>إجمالي الصنف</th>
          </tr>
        </thead>
        <tbody>
          <tr><td>1</td><td>ستان تمارا</td><td>18</td><td>4</td><td>0</td><td>864</td><td>117.00 ج.م</td><td>101,088.00 ج.م</td></tr>
          <tr><td>2</td><td>جيب بيج سايز</td><td>9</td><td>4</td><td>0</td><td>432</td><td>128.00 ج.م</td><td>55,296.00 ج.م</td></tr>
          <tr><td>3</td><td>بيج سايز دب</td><td>7</td><td>4</td><td>0</td><td>336</td><td>128.00 ج.م</td><td>43,008.00 ج.م</td></tr>
          <tr><td>4</td><td>جيب تايجر تمارا فري سايز</td><td>19</td><td>4</td><td>36</td><td>948</td><td>117.00 ج.م</td><td>110,916.00 ج.م</td></tr>
          <tr><td>5</td><td>ستان AS فري سايز</td><td>8</td><td>4</td><td>36</td><td>420</td><td>117.00 ج.م</td><td>49,140.00 ج.م</td></tr>
        </tbody>
      </table>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
      <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px 18px;">
        <div>إجمالي عدد الشكاير: <strong>88 شكارة</strong></div>
        <div>إجمالي عدد القطع: <strong>4,362 قطعة</strong></div>
      </div>
      <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px 18px;">
        <div>إجمالي البضاعة: <strong>509,442.00 ج.م</strong></div>
        <div class="invoice-net-total-box">
          <span>الصافي النهائي المطلوب:</span>
          <span>509,442.00 ج.م</span>
        </div>
      </div>
    </div>

    <div style="margin-top: 36px; display: flex; justify-content: space-between; text-align: center;">
      <div style="flex: 1;"><div>توقيع المستلم (العميل)</div><div style="border-top: 1.5px dashed #94a3b8; width: 70%; margin: 20px auto 0;"></div></div>
      <div style="flex: 1;"><div>مسؤول المبيعات</div><div style="border-top: 1.5px dashed #94a3b8; width: 70%; margin: 20px auto 0;"></div></div>
      <div style="flex: 1;"><div>اعتماد إدارة المصنع</div><div style="border-top: 1.5px dashed #94a3b8; width: 70%; margin: 20px auto 0;"></div></div>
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

    if (container) {
      container.style.width = (CAPTURE_WIDTH + 40) + 'px';
      container.style.maxWidth = 'none';
      container.style.overflow = 'visible';
    }

    sheet.style.width = CAPTURE_WIDTH + 'px';
    sheet.style.minWidth = CAPTURE_WIDTH + 'px';
    sheet.style.maxWidth = CAPTURE_WIDTH + 'px';
    sheet.style.boxSizing = 'border-box';
    sheet.style.overflow = 'visible';
    sheet.style.margin = '0 auto';

    await new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r)));

    const captureHeight = Math.ceil(Math.max(sheet.scrollHeight, sheet.offsetHeight)) + 4;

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

fs.writeFileSync('scratch/test_live_page.html', testHtml);

const server = http.createServer((req, res) => {
  let p = '.' + req.url;
  if (req.url === '/') p = './scratch/test_live_page.html';
  if (fs.existsSync(p)) {
    if (p.endsWith('.js')) res.writeHead(200, { 'Content-Type': 'application/javascript' });
    else if (p.endsWith('.css')) res.writeHead(200, { 'Content-Type': 'text/css' });
    else res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
    res.end(fs.readFileSync(p));
  } else {
    res.writeHead(404); res.end('Not found');
  }
});

server.listen(9886, () => {
  const edgePath = '"C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe"';
  const cmd = `${edgePath} --headless --window-size=1000,800 --disable-gpu --run-all-compositor-stages-before-draw --virtual-time-budget=3000 --dump-dom http://localhost:9886/scratch/test_live_page.html`;
  exec(cmd, { maxBuffer: 1024 * 1024 * 50 }, (err, stdout) => {
    const m = stdout ? stdout.match(/<textarea id="output"[^>]*>([\s\S]*?)<\/textarea>/) : null;
    if (m && m[1].startsWith('data:image/png;base64,')) {
      const b64 = m[1].replace(/^data:image\/png;base64,/, '');
      fs.writeFileSync('scratch/reproduced_issue.png', b64, 'base64');
      console.log('SUCCESS: Saved scratch/reproduced_issue.png Size:', fs.statSync('scratch/reproduced_issue.png').size);
    } else {
      console.log('OUTPUT:', m ? m[1].substring(0, 200) : 'none');
    }
    server.close();
  });
});

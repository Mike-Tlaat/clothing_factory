const http = require('http');
const fs = require('fs');
const { exec } = require('child_process');

const testHtml = `
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<script src="/assets/js/html-to-image.min.js"></script>
<style>
body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; direction: rtl; margin: 0; padding: 10px; background: #e2e8f0; }
/* Simulated parent container with max-width: 900px */
.invoice-print-view {
  max-width: 900px;
  margin: 0 auto;
  padding: 10px;
}
.invoice-sheet {
  background: #ffffff;
  border: 1px solid #cbd5e1;
  padding: 24px;
  box-sizing: border-box;
}
.row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 2px solid #0284c7; padding-bottom: 12px; }
table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
th, td { border: 1px solid #cbd5e1; padding: 8px 10px; text-align: right; }
th { background: #f8fafc; }
.net-box { display: flex; justify-content: space-between; padding: 12px 18px; border: 2px solid #0f172a; background: #f8fafc; font-weight: bold; font-size: 1.2rem; }
</style>
</head>
<body>

<div class="invoice-print-view">
  <div class="invoice-sheet">
    <div class="row">
      <h2>مصنع ساره تكس للملابس (Sara Tex)</h2>
      <div style="text-align: left; background: #e0f2fe; padding: 6px 14px; border-radius: 20px; font-weight: bold;">فاتورة رقم #270</div>
    </div>
    
    <div style="display: flex; justify-content: space-between; background: #f8fafc; padding: 12px; border: 1px solid #e2e8f0; margin-bottom: 16px;">
      <div>العميل المكرم: <strong>أ/ أيمن عبد الرحمن (01885588)</strong></div>
      <div>التاريخ: <strong>2026-10-13</strong></div>
    </div>

    <table>
      <thead>
        <tr>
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
        <tr><td>1</td><td>ستان تمارا</td><td>18</td><td>4</td><td>0</td><td>864</td><td>150.00 ج.م</td><td>129,600.00 ج.م</td></tr>
        <tr><td>2</td><td>جيب بيج سايز</td><td>9</td><td>4</td><td>0</td><td>432</td><td>180.00 ج.م</td><td>77,760.00 ج.م</td></tr>
        <tr><td>3</td><td>بيج سايز دب</td><td>7</td><td>4</td><td>0</td><td>336</td><td>190.00 ج.م</td><td>63,840.00 ج.م</td></tr>
        <tr><td>4</td><td>جيب تايجر تمارا فري سايز</td><td>19</td><td>4</td><td>36</td><td>948</td><td>210.00 ج.م</td><td>199,080.00 ج.م</td></tr>
        <tr><td>5</td><td>ستان AS فري سايز</td><td>8</td><td>4</td><td>36</td><td>420</td><td>160.00 ج.م</td><td>67,200.00 ج.م</td></tr>
      </tbody>
    </table>

    <div style="display: flex; justify-content: space-between; gap: 20px;">
      <div style="flex: 1; padding: 12px; background: #f8fafc; border: 1px solid #e2e8f0;">
        <div>إجمالي عدد الشكاير: <strong>61 شكارة</strong></div>
        <div>إجمالي عدد القطع: <strong>2,999 قطعة</strong></div>
      </div>
      <div style="flex: 1; padding: 12px; background: #f8fafc; border: 1px solid #e2e8f0;">
        <div>إجمالي البضاعة: <strong>537,480.00 ج.م</strong></div>
        <div class="net-box" style="margin-top: 8px;">
          <span>الصافي النهائي المطلوب:</span>
          <span style="direction: ltr;">537,480.00 ج.م</span>
        </div>
      </div>
    </div>
  </div>
</div>

<textarea id="output" style="width:100%;height:100px;"></textarea>

<script>
window.addEventListener('DOMContentLoaded', async () => {
  try {
    const sheet = document.querySelector('.invoice-sheet');
    const container = sheet.closest('.invoice-print-view') || sheet.parentElement;
    
    const prevContainerW = container ? container.style.width : '';
    const prevContainerMaxW = container ? container.style.maxWidth : '';
    const prevContainerPadding = container ? container.style.padding : '';
    const prevContainerMargin = container ? container.style.margin : '';

    const prevW = sheet.style.width;
    const prevMinW = sheet.style.minWidth;
    const prevMaxW = sheet.style.maxWidth;
    const prevBoxSizing = sheet.style.boxSizing;
    const prevMargin = sheet.style.margin;

    const CAPTURE_W = 1200;

    // Expand container and sheet
    if (container) {
      container.style.width = CAPTURE_W + 'px';
      container.style.maxWidth = 'none';
      container.style.padding = '0';
      container.style.margin = '0 auto';
    }

    sheet.style.width = CAPTURE_W + 'px';
    sheet.style.minWidth = CAPTURE_W + 'px';
    sheet.style.maxWidth = CAPTURE_W + 'px';
    sheet.style.boxSizing = 'border-box';
    sheet.style.margin = '0 auto';

    await new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r)));

    const captureH = Math.ceil(sheet.scrollHeight || sheet.offsetHeight);

    const dataUrl = await htmlToImage.toPng(sheet, {
      pixelRatio: 2.5,
      backgroundColor: '#ffffff',
      width: CAPTURE_W,
      height: captureH,
      canvasWidth: CAPTURE_W,
      canvasHeight: captureH
    });

    // Restore
    if (container) {
      container.style.width = prevContainerW;
      container.style.maxWidth = prevContainerMaxW;
      container.style.padding = prevContainerPadding;
      container.style.margin = prevContainerMargin;
    }
    sheet.style.width = prevW;
    sheet.style.minWidth = prevMinW;
    sheet.style.maxWidth = prevMaxW;
    sheet.style.boxSizing = prevBoxSizing;
    sheet.style.margin = prevMargin;

    document.getElementById('output').textContent = dataUrl;
  } catch (e) {
    document.getElementById('output').textContent = 'ERR:' + e.message;
  }
});
</script>
</body>
</html>
`;

fs.writeFileSync('scratch/test_container_fix.html', testHtml);

const server = http.createServer((req, res) => {
  let p = '.' + req.url;
  if (req.url === '/') p = './scratch/test_container_fix.html';
  if (fs.existsSync(p)) {
    if (p.endsWith('.js')) res.writeHead(200, { 'Content-Type': 'application/javascript' });
    else res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
    res.end(fs.readFileSync(p));
  } else {
    res.writeHead(404); res.end('Not found');
  }
});

server.listen(9884, () => {
  // Launch with small window size (e.g. 1000x800) to ensure parent was constrained
  const edgePath = '"C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe"';
  const cmd = `${edgePath} --headless --window-size=1000,800 --disable-gpu --run-all-compositor-stages-before-draw --virtual-time-budget=3000 --dump-dom http://localhost:9884/scratch/test_container_fix.html`;
  exec(cmd, { maxBuffer: 1024 * 1024 * 50 }, (err, stdout) => {
    const m = stdout ? stdout.match(/<textarea id="output"[^>]*>([\s\S]*?)<\/textarea>/) : null;
    if (m && m[1].startsWith('data:image/png;base64,')) {
      const b64 = m[1].replace(/^data:image\/png;base64,/, '');
      fs.writeFileSync('scratch/test_container_fix.png', b64, 'base64');
      console.log('SUCCESS: Saved scratch/test_container_fix.png Size:', fs.statSync('scratch/test_container_fix.png').size);
    } else {
      console.log('OUTPUT:', m ? m[1].substring(0, 200) : 'none');
    }
    server.close();
  });
});

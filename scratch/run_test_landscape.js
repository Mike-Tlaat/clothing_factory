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
body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; direction: rtl; margin: 0; padding: 20px; }
.card { width: 900px; padding: 30px; background: #fff; border: 1px solid #cbd5e1; box-sizing: border-box; }
.row { display: flex; justify-content: space-between; margin-bottom: 12px; }
.no-capture { display: block; background: red; color: white; padding: 10px; }
</style>
</head>
<body>
<div class="no-capture">Should be filtered out</div>
<div id="target" class="card">
  <div class="row">
    <h2>فاتورة مبيعات معتمدة #270</h2>
    <div>التاريخ: 2026-10-13</div>
  </div>
  <p>العميل المكرم: <strong>أ/ أيمن محمد & Company (01012345678)</strong></p>
  <table border="1" style="width:100%; border-collapse:collapse; text-align:right;">
    <thead>
      <tr style="background:#f1f5f9;">
        <th>م</th><th>الصنف / الموديل</th><th>الكمية</th><th>السعر</th><th>الإجمالي</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td>1</td>
        <td>تيشرت Polo Shirt صيفي 100% قطن - كود: PRD-001</td>
        <td>120</td>
        <td>250.00 ج.م</td>
        <td>30,000.00 ج.م</td>
      </tr>
      <tr>
        <td>2</td>
        <td>بنطلون جينز Slim Fit #44 - كود: JNZ-880</td>
        <td>50</td>
        <td>400.00 ج.م</td>
        <td>20,000.00 ج.م</td>
      </tr>
    </tbody>
  </table>
  <div style="margin-top:20px; padding:15px; background:#f8fafc; border:2px solid #0f172a; display:flex; justify-content:space-between;">
    <span>الصافي المطلوب:</span>
    <strong style="direction:ltr;">50,000.00 ج.م</strong>
  </div>
</div>
<textarea id="output" style="width:100%;height:300px;"></textarea>
<script>
window.addEventListener('DOMContentLoaded', async () => {
  try {
    const el = document.getElementById('target');
    const prevW = el.style.width;
    const prevMinW = el.style.minWidth;
    const prevMaxW = el.style.maxWidth;
    
    el.style.width = '1200px';
    el.style.minWidth = '1200px';
    el.style.maxWidth = '1200px';
    
    // wait for reflow
    await new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r)));

    const dataUrl = await htmlToImage.toPng(el, {
      pixelRatio: 2.5,
      backgroundColor: '#ffffff',
      filter: (node) => !node.classList || (!node.classList.contains('no-capture') && !node.classList.contains('no-print'))
    });

    el.style.width = prevW;
    el.style.minWidth = prevMinW;
    el.style.maxWidth = prevMaxW;

    document.getElementById('output').textContent = dataUrl;
  } catch(e) {
    document.getElementById('output').textContent = 'ERROR:' + e.message;
  }
});
</script>
</body>
</html>
`;

fs.writeFileSync('scratch/test_landscape.html', testHtml);

const server = http.createServer((req, res) => {
  let filePath = '.' + req.url;
  if (req.url === '/') filePath = './scratch/test_landscape.html';
  if (fs.existsSync(filePath)) {
    if (filePath.endsWith('.js')) res.writeHead(200, { 'Content-Type': 'application/javascript' });
    else res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
    res.end(fs.readFileSync(filePath));
  } else {
    res.writeHead(404);
    res.end('Not found');
  }
});

server.listen(9880, () => {
  const edgePath = '"C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe"';
  const cmd = `${edgePath} --headless --disable-gpu --run-all-compositor-stages-before-draw --virtual-time-budget=3000 --dump-dom http://localhost:9880/scratch/test_landscape.html`;
  
  exec(cmd, (err, stdout, stderr) => {
    const match = stdout ? stdout.match(/<textarea id="output"[^>]*>([\s\S]*?)<\/textarea>/) : null;
    if (match && match[1].startsWith('data:image/png;base64,')) {
      const base64Data = match[1].replace(/^data:image\/png;base64,/, '');
      fs.writeFileSync('scratch/test_landscape_capture.png', base64Data, 'base64');
      console.log('SUCCESS: Saved scratch/test_landscape_capture.png Size:', fs.statSync('scratch/test_landscape_capture.png').size);
    } else {
      console.log('OUTPUT:', match ? match[1].substring(0, 200) : 'none');
    }
    server.close();
  });
});

const http = require('http');
const fs = require('fs');
const { exec } = require('child_process');

let html = fs.readFileSync('scratch/test_final_page.html', 'utf8');
// Replace stylesheet links to avoid Google fonts delay during test
html = html.replace(/<link rel="stylesheet"[^>]*>/g, '');
// Add skipFonts: true to test
html = html.replace('pixelRatio: 2.5,', 'pixelRatio: 2.5, skipFonts: true,');

fs.writeFileSync('scratch/test_final_page.html', html);

const server = http.createServer((req, res) => {
  let p = '.' + req.url;
  if (req.url === '/') p = './scratch/test_final_page.html';
  if (fs.existsSync(p)) {
    if (p.endsWith('.js')) res.writeHead(200, { 'Content-Type': 'application/javascript' });
    else res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
    res.end(fs.readFileSync(p));
  } else {
    res.writeHead(404); res.end('Not found');
  }
});

server.listen(9883, () => {
  const edgePath = '"C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe"';
  const cmd = `${edgePath} --headless --disable-gpu --run-all-compositor-stages-before-draw --virtual-time-budget=3000 --dump-dom http://localhost:9883/scratch/test_final_page.html`;
  exec(cmd, { maxBuffer: 1024 * 1024 * 50 }, (err, stdout) => {
    const m = stdout ? stdout.match(/<textarea id="output"[^>]*>([\s\S]*?)<\/textarea>/) : null;
    if (m && m[1].startsWith('data:image/png;base64,')) {
      const b64 = m[1].replace(/^data:image\/png;base64,/, '');
      fs.writeFileSync('scratch/final_invoice_arabic_check.png', b64, 'base64');
      console.log('SUCCESS: Saved scratch/final_invoice_arabic_check.png Size:', fs.statSync('scratch/final_invoice_arabic_check.png').size);
    } else {
      console.log('OUTPUT:', m ? m[1].substring(0, 200) : 'none');
    }
    server.close();
  });
});

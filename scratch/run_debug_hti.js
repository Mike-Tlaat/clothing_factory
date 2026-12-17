const http = require('http');
const fs = require('fs');
const { exec } = require('child_process');

let html = fs.readFileSync('scratch/debug_hti.html', 'utf8');
html = html.replace('await htmlToImage.toPng(sheet);', 'await htmlToImage.toPng(sheet, { skipFonts: true });');
fs.writeFileSync('scratch/debug_hti.html', html);

const server = http.createServer((req, res) => {
  let p = '.' + req.url;
  if (req.url === '/') p = './scratch/debug_hti.html';
  if (fs.existsSync(p)) {
    if (p.endsWith('.js')) res.writeHead(200, { 'Content-Type': 'application/javascript' });
    else if (p.endsWith('.css')) res.writeHead(200, { 'Content-Type': 'text/css' });
    else res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
    res.end(fs.readFileSync(p));
  } else {
    res.writeHead(404); res.end('Not found');
  }
});

server.listen(9889, () => {
  const edgePath = '"C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe"';
  const cmd = `${edgePath} --headless --disable-gpu --run-all-compositor-stages-before-draw --virtual-time-budget=3000 --dump-dom http://localhost:9889/scratch/debug_hti.html`;
  exec(cmd, (err, stdout) => {
    const m = stdout ? stdout.match(/<div id="log">([\s\S]*?)<\/div>/) : null;
    console.log('RESULT WITH skipFonts:', m ? m[1] : 'NOT_FOUND');
    server.close();
  });
});

import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {PHP} from '@php-wasm/universal';
import {loadNodeRuntime, useHostFilesystem} from '@php-wasm/node';

// ابزار توسعه‌ای برای محیط‌هایی که PHP native ندارند؛ تولید از PHP-FPM/Apache استفاده می‌کند.
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const publicRoot = path.join(root, 'public');
const port = Number(process.env.PORT || 8080);
const php = new PHP(await loadNodeRuntime('8.3'));
useHostFilesystem(php);
const mime = {'.css':'text/css; charset=utf-8','.js':'text/javascript; charset=utf-8','.json':'application/json; charset=utf-8','.webmanifest':'application/manifest+json','.png':'image/png','.jpg':'image/jpeg','.jpeg':'image/jpeg','.webp':'image/webp','.svg':'image/svg+xml','.woff':'font/woff','.woff2':'font/woff2','.ttf':'font/ttf','.mp4':'video/mp4','.webm':'video/webm','.html':'text/html; charset=utf-8'};

function sendText(res, status, text) {
  res.writeHead(status, {'Content-Type':'text/plain; charset=utf-8', 'X-Content-Type-Options':'nosniff'});
  res.end(text);
}

const server = http.createServer(async (req, res) => {
  try {
    const requestUrl = new URL(req.url, 'http://' + (req.headers.host || 'localhost'));
    let pathname;
    try { pathname = decodeURIComponent(requestUrl.pathname); } catch { sendText(res, 400, 'Bad path'); return; }
    if (pathname.includes('\0') || pathname.split('/').includes('..')) { sendText(res, 403, 'Forbidden'); return; }
    if (pathname === '/') pathname = '/index.php';
    if (pathname === '/admin' || pathname === '/admin/') pathname = '/admin/index.php';
    const candidate = path.resolve(publicRoot, '.' + pathname);
    if (!candidate.startsWith(publicRoot + path.sep)) { sendText(res, 403, 'Forbidden'); return; }
    const publicRelative = path.relative(publicRoot, candidate);
    const hiddenSegment = publicRelative.split(path.sep).some((segment) => segment.startsWith('.') && segment !== '.well-known');
    const sensitiveExtension = ['.sqlite', '.sqlite3', '.db', '.log', '.env', '.ini', '.zip', '.sql'].includes(path.extname(candidate).toLowerCase());
    if (hiddenSegment || sensitiveExtension) { sendText(res, 404, 'Not found'); return; }
    if (fs.existsSync(candidate) && fs.statSync(candidate).isFile() && path.extname(candidate) !== '.php') {
      const data = fs.readFileSync(candidate);
      res.writeHead(200, {'Content-Type':mime[path.extname(candidate)] || 'application/octet-stream', 'Content-Length':data.length, 'X-Content-Type-Options':'nosniff'});
      if (req.method === 'HEAD') res.end(); else res.end(data);
      return;
    }
    let script = null;
    if (['/index.php','/install.php','/admin/index.php'].includes(pathname) && fs.existsSync(candidate)) script = candidate;
    else if (['/sitemap.xml','/robots.txt'].includes(pathname)) script = path.join(publicRoot, 'index.php');
    else { sendText(res, 404, 'Not found'); return; }
    const chunks = [];
    for await (const chunk of req) chunks.push(chunk);
    const body = Buffer.concat(chunks);
    const headers = {};
    for (const [key, value] of Object.entries(req.headers)) headers[key.toLowerCase()] = Array.isArray(value) ? value.join(', ') : String(value);
    const response = await php.run({
      scriptPath: script,
      relativeUri: pathname + requestUrl.search,
      method: req.method,
      protocol: 'http',
      env: {HAIR_WASM:'1'},
      headers,
      body: new Uint8Array(body),
      $_SERVER: {
        SCRIPT_NAME: pathname,
        SCRIPT_FILENAME: script,
        DOCUMENT_ROOT: publicRoot,
        REMOTE_ADDR: req.socket.remoteAddress || '127.0.0.1',
        HTTP_HOST: req.headers.host || 'localhost',
        HTTPS: 'off',
      },
    });
    const responseHeaders = {};
    for (const [key, values] of Object.entries(response.headers || {})) responseHeaders[key] = Array.isArray(values) ? values.join(', ') : String(values);
    responseHeaders['X-Content-Type-Options'] = 'nosniff';
    res.writeHead(response.httpStatusCode || 200, responseHeaders);
    if (req.method === 'HEAD') res.end(); else res.end(Buffer.from(response.bytes));
    if (response.errors) console.error('PHP:', response.errors);
  } catch (error) {
    console.error(error);
    if (!res.headersSent) sendText(res, 500, 'Server error: ' + error.message); else res.end();
  }
});
server.listen(port, '0.0.0.0', () => console.log(`PHP-WASM development server: http://0.0.0.0:${port}`));

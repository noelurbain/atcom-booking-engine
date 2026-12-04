const zlib = require('zlib');
const b = require(require('path').resolve(process.argv[2]));
(async () => {
  for (const u of b.logFiles || []) {
    const buf = Buffer.from(await (await fetch(u)).arrayBuffer());
    let t = null;
    for (const f of [x => zlib.brotliDecompressSync(x), x => zlib.gunzipSync(x), x => zlib.inflateSync(x), x => x]) {
      try { t = f(buf).toString('utf8'); if (/[\x00-\x08]/.test(t.slice(0, 200))) { t = null; continue; } break; } catch (e) {}
    }
    console.log('=== LOG', buf.length);
    if (!t) { console.log('undecodable'); continue; }
    const out = t.split('\n').map(l => { try { const j = JSON.parse(l); return `[${j.phase || ''}] ${j.msg || ''}`; } catch (e) { return l; } }).filter(l => !/^\[[A-Z_]*\] *$/.test(l));
    console.log(out.slice(-120).join('\n'));
  }
})();

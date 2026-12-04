import json, sys, urllib.request, gzip, zlib, subprocess
subprocess.run([sys.executable,'-m','pip','install','-q','brotli'])
import brotli
b = json.load(open(sys.argv[1]))
for u in b.get('logFiles') or []:
    d = urllib.request.urlopen(u).read()
    print('=== LOG', len(d), d[:4].hex())
    for f in (brotli.decompress, lambda x: x.decode('utf8'), gzip.decompress, zlib.decompress, lambda x: zlib.decompress(x, -15)):
        try:
            t = f(d)
            t = t.decode('utf8', 'replace') if isinstance(t, bytes) else t
            break
        except Exception:
            t = None
    if t is None:
        print('undecodable'); continue
    out = []
    for line in t.splitlines():
        try:
            j = json.loads(line); out.append(f"[{j.get('phase','')}] {j.get('msg','')}")
        except Exception:
            out.append(line)
    print('\n'.join(out[-120:]))

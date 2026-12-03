"""Blog batch 5 (3 Dec 2026): Isla Mujeres, Bacalar, Cali, Porto Alegre, Brasília + 5 Riviera Maya / travel guides."""
import json, os, re, sys
sys.path.insert(0, os.path.dirname(__file__) or '.')
import posts_a, posts_b
D = os.path.dirname(__file__) or '.'
P = posts_a.P + posts_b.P
for x in P:
    json.dump(x, open(os.path.join(D, '%d.json' % x['id']), 'w'), ensure_ascii=False, indent=1)
    words = len(re.sub('<[^>]+>', ' ', x['content']).split())
    print(x['id'], len(x['title']), len(x['excerpt']), words, x['title'])
json.dump([x['id'] for x in P], open(os.path.join(D, 'index.json'), 'w'))

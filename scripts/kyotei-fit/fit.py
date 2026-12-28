import json, math, os, sys
import numpy as np

SPLIT = sys.argv[1] if len(sys.argv) > 1 else '20261201'
rows = [json.loads(l) for l in open(os.environ.get('KT_RACES', 'races.jsonl'))]
rows = [r for r in rows if all(isinstance(e['place'], int) or e['place'] is not None for e in r['e'])]

def winner(r):
    for e in r['e']:
        if e['place'] == 1:
            return e['b']
    return None

rows = [r for r in rows if winner(r)]
train = [r for r in rows if r['ymd'] < SPLIT]
test = [r for r in rows if r['ymd'] >= SPLIT]

# 場ごとの枠の1着率(学習期間だけ・全国平均へ K=300 で寄せる) = 今のやり方
def lane_rates(rs, key='b'):
    nat = np.zeros(7); natn = np.zeros(7)
    ven = {}
    for r in rs:
        w = winner(r)
        v = ven.setdefault(r['jcd'], [np.zeros(7), np.zeros(7)])
        for e in r['e']:
            c = e[key] if key == 'b' else (e['course'] or e['b'])
            natn[c] += 1; v[1][c] += 1
            if e['b'] == w:
                nat[c] += 1; v[0][c] += 1
    natr = nat / np.maximum(natn, 1)
    out = {}
    for j, (w, n) in ven.items():
        out[j] = (w + 300 * natr) / (n + 300)
    return out, natr

LR, NATR = lane_rates(train)
LRC, _ = lane_rates(train, 'c')
def lr(r, c, table=None):
    t = table or LR
    return t.get(r['jcd'], NATR)[c]

CLS = {'A1': 0.5, 'A2': 0.2, 'B1': 0.0, 'B2': -0.3}
def current_probs(r):
    pw = []
    for e in r['e']:
        loc = e['lw'] - e['nw'] if e['lw'] > 0 else 0
        pw.append(e['nw'] + 0.3 * loc + 0.02 * (e['m2'] - 33) + CLS.get(e['cls'], 0))
    m = sum(pw) / 6
    s = np.array([math.log(max(1e-6, lr(r, e['b']))) + 0.5 * (p - m) for e, p in zip(r['e'], pw)])
    s = np.exp(s - s.max()); return s / s.sum()

# ---- 特徴量 ----
NAMES = []
def feats(r, exhibit=False):
    X = []
    exs = [e['ex'] for e in r['e'] if e['ex']]
    exm = sum(exs) / len(exs) if exs else None
    for e in r['e']:
        b = e['b']
        c = (e['course'] or b) if exhibit else b
        f = {}
        f['loglane'] = math.log(max(1e-4, lr(r, c, LRC if exhibit else LR)))
        for k in range(1, 7):
            f['nw_l%d' % k] = e['nw'] * (1 if c == k else 0)
        f['n2'] = e['n2'] / 10
        f['loc'] = (e['lw'] - e['nw']) if e['lw'] > 0 else 0
        f['l2'] = ((e['l2'] - e['n2']) / 10) if e['lw'] > 0 else 0
        f['m2'] = (e['m2'] - 33) / 10
        f['b2'] = (e['b2'] - 33) / 10
        f['A1'] = 1 if e['cls'] == 'A1' else 0
        f['A2'] = 1 if e['cls'] == 'A2' else 0
        f['B2'] = 1 if e['cls'] == 'B2' else 0
        f['age'] = (e['age'] - 35) / 10
        f['wt'] = (e['wt'] - 52) / 5
        # 過去成績(このデータの中で、その日より前)
        n = e['h_n']
        f['h_win'] = (e['h_win'] + 3 * 0.167) / (n + 3) - 0.167
        f['h_t3'] = (e['h_t3'] + 3 * 0.5) / (n + 3) - 0.5
        st = e['h_st'] if e['h_st'] is not None else 0.16
        sts = (st * e['h_stn'] + 0.16 * 5) / (e['h_stn'] + 5) - 0.16
        for k in range(1, 7):
            f['st_l%d' % k] = sts * 10 * (1 if c == k else 0)
        base = NATR[c]
        hc = e['h_c'].get(str(c)) if isinstance(e['h_c'], dict) else (e['h_c'][c] if len(e['h_c']) > c else None)
        cn, cw = (hc[0], hc[1]) if hc else (0, 0)
        f['h_c'] = (cw + 5 * base) / (cn + 5) - base
        # 今節成績(この節のここまでの着順)
        pl = [int(ch) for ch in e.get('ser', '') if ch.isdigit()]
        nn = len(pl)
        f['s_avg'] = 3.5 - (sum(pl) + 3 * 3.5) / (nn + 3)
        f['s_win'] = (sum(1 for x in pl if x == 1) + 2 * 0.167) / (nn + 2) - 0.167
        f['s_F'] = 1 if 'F' in e.get('ser', '') else 0
        f['s_FxL1'] = f['s_F'] * (1 if c == 1 else 0)
        f['m2x'] = ((e['m2'] - 33) / 10) * (1 if nn == 0 else 0)
        f['b2'] = ((e['b2'] - 33) / 10) if 0 < e['b2'] < 100 else 0
        if exhibit:
            f['ex'] = ((e['ex'] - exm) * 10) if (e['ex'] and exm) else 0
        X.append([f[k] for k in sorted(f)])
        if not NAMES or len(NAMES) != len(f):
            NAMES[:] = sorted(f)
    return np.array(X)

def build(rs, exhibit=False):
    X = np.stack([feats(r, exhibit) for r in rs])
    y = np.array([[1.0 if e['b'] == winner(r) else 0.0 for e in r['e']] for r in rs])
    return X, y

def fit(X, y, l2=1.0, iters=300):
    n, _, d = X.shape
    w = np.zeros(d); w[NAMES.index('loglane')] = 1.0
    for it in range(iters):  # ニュートン法
        s = X @ w
        s -= s.max(1, keepdims=True)
        p = np.exp(s); p /= p.sum(1, keepdims=True)
        g = np.einsum('nk,nkd->d', p - y, X) + l2 * w
        xm = np.einsum('nk,nkd->nd', p, X)
        Xc = X - xm[:, None, :]
        H = np.einsum('nk,nkd,nke->de', p, Xc, Xc) + l2 * np.eye(d)
        step = np.linalg.solve(H, g)
        w -= step
        if np.abs(step).max() < 1e-7:
            break
    return w

def probs(X, w):
    s = X @ w; s -= s.max(1, keepdims=True); p = np.exp(s); return p / p.sum(1, keepdims=True)

def metrics(P, rs, label):
    ll = acc = br = 0
    for p, r in zip(P, rs):
        w = winner(r) - 1
        ll += -math.log(max(1e-9, p[w])); acc += 1 if p.argmax() == w else 0
        br += sum((p[k] - (1 if k == w else 0)) ** 2 for k in range(6))
    n = len(rs)
    # 3連単4点(◎-○▲-○▲△)と単勝◎の回収
    cost = ret = hit = tan = 0
    for p, r in zip(P, rs):
        o = list(np.argsort(-p) + 1)
        a, b, c, d = o[:4]
        bets = {f'{a}-{s}-{t}' for s in (b, c) for t in (b, c, d) if s != t}
        cost += 400
        for t in r['tri']:
            if t['combo'] in bets:
                ret += t['yen']; hit += 1
        for t in r['tan']:
            if t['combo'] == str(a):
                tan += t['yen']
    print(f'{label:28s} n={n} logloss={ll/n:.4f} 的中(◎1着)={acc/n:.3%} brier={br/n:.4f} 3連単4点 的中{hit/n:.1%} 回収{ret/cost:.1%} 単勝回収{tan/(100*n):.1%}')

print('train', len(train), 'test', len(test))
Pc = np.stack([current_probs(r) for r in test])
metrics(Pc, test, 'いまのモデル(朝)')
Xtr, ytr = build(train); Xte, yte = build(test)
for l2 in (1, 10, 30):
    w = fit(Xtr, ytr, l2)
    metrics(probs(Xte, w), test, f'新モデル(朝) l2={l2}')
w = fit(Xtr, ytr, 10)
print(json.dumps(dict(zip(NAMES, [round(x, 4) for x in w])), ensure_ascii=False))
# 直前(展示タイム・進入あり)
Xtr2, _ = build(train, True); Xte2, _ = build(test, True)
w2 = fit(Xtr2, ytr, 10)
metrics(probs(Xte2, w2), test, '新モデル(直前)')
print(json.dumps(dict(zip(NAMES, [round(x, 4) for x in w2])), ensure_ascii=False))
np.save('w_morning.npy', w)
np.save('w_pre.npy', w2)

# ---- いまの直前モデル(展示の進入でコースの強さ + 展示タイムのzスコア×0.3) ----
def current_pre(r):
    pw = []
    for e in r['e']:
        loc = e['lw'] - e['nw'] if e['lw'] > 0 else 0
        pw.append(e['nw'] + 0.3 * loc + 0.02 * (e['m2'] - 33) + CLS.get(e['cls'], 0))
    m = sum(pw) / 6
    s = np.array([math.log(max(1e-6, lr(r, e['course'] or e['b'], LRC))) + 0.5 * (p - m) for e, p in zip(r['e'], pw)])
    ex = [e['ex'] for e in r['e']]
    if all(ex):
        mu = sum(ex) / 6; sd = (sum((x - mu) ** 2 for x in ex) / 6) ** .5 or 1
        s = s - 0.3 * np.array([(x - mu) / sd for x in ex])
    s = np.exp(s - s.max()); return s / s.sum()
metrics(np.stack([current_pre(r) for r in test]), test, 'いまのモデル(直前)')

# ---- 3連単: 2着・3着の選び方 ----
import itertools
def tri_probs(p, lam):
    q = p ** lam
    out = {}
    for a, b, c in itertools.permutations(range(6), 3):
        out[(a, b, c)] = p[a] * q[b] / (q.sum() - q[a]) * q[c] / (q.sum() - q[a] - q[b])
    return out
def actual(r):
    o = {e['place']: e['b'] - 1 for e in r['e'] if isinstance(e['place'], int)}
    return (o.get(1), o.get(2), o.get(3))
Pn = probs(Xte, w)
for lam in (1.0, 0.8, 0.7, 0.6, 0.5):
    ll = 0; hitp = hitb = retp = retb = 0
    for p, r in zip(Pn, test):
        t = tri_probs(p, lam); a = actual(r)
        if None in a: continue
        ll += -math.log(max(1e-9, t[a]))
        top4 = sorted(t, key=lambda k: -t[k])[:4]
        names = {f'{x+1}-{y+1}-{z+1}' for x, y, z in top4}
        for tt in r['tri']:
            if tt['combo'] in names: hitb += 1; retb += tt['yen']
    print(f'λ={lam} 3連単の対数損失={ll/len(test):.4f}  見込み上位4点: 的中{hitb/len(test):.1%} 回収{retb/(400*len(test)):.1%}')

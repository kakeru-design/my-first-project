/**
 * 展開予測のアニメーション(1周目の1マークまで)
 * データは .kt-anim の data-anim(JSON)。決まり手ごとの「型」に、そのレースの進入・ST・見込みをあてはめて描く。
 * 描くのはイメージで、実際のコース取りを再現するものではない。
 */
(function () {
	'use strict';
	var NS = 'http://www.w3.org/2000/svg';
	var COLORS = { 1: ['#ffffff', '#111'], 2: ['#111111', '#fff'], 3: ['#e03131', '#fff'], 4: ['#1c7ed6', '#fff'], 5: ['#fcc419', '#111'], 6: ['#2f9e44', '#fff'] };
	var MARK = { x: 262, y: 96 };
	var DUR = 6200;
	var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	function el(name, attrs, parent) {
		var e = document.createElementNS(NS, name);
		for (var k in attrs) { e.setAttribute(k, attrs[k]); }
		if (parent) { parent.appendChild(e); }
		return e;
	}
	function ease(t) { return -(Math.cos(Math.PI * t) - 1) / 2; }
	function laneY(c) { return 132 + (c - 1) * 16; }

	/**
	 * 筋書きから各艇の線と動き方を作る
	 * sc: { boat, kimarite, order:[艇番...](1着から) }
	 */
	function plan(boats, sc) {
		var byBoat = {}, w = sc.boat, kima = sc.kimarite || '';
		// 結果の筋書きは、実際の進入とSTで描く
		boats = boats.map(function (b) {
			return {
				b: b.b,
				c: (sc.courses && sc.courses[b.b]) || b.c,
				st: sc.st && typeof sc.st[b.b] === 'number' ? sc.st[b.b] : b.st
			};
		});
		boats.forEach(function (b) { byBoat[b.b] = b; });
		var wc = byBoat[w] ? byBoat[w].c : 1;
		var rank = {};
		sc.order.forEach(function (b, i) { rank[b] = i; });
		return boats.map(function (b) {
			var r = 16 + (b.c - 1) * 7, d = 0, early = 1;
			if (b.b === w) {
				if (kima.indexOf('まくり差し') === 0) { r = 20; early = 0.9; }
				else if (kima.indexOf('まくり') === 0) { r = 22; early = 0.88; }
				else if (kima.indexOf('差し') === 0) { r = 16; d = 0.03; early = 0.92; }
				else { r = 17; early = 0.9; }
			} else if (b.c < wc && kima.indexOf('まくり') === 0 && kima.indexOf('まくり差し') !== 0) {
				r += 14; d = 0.07; // 外からかぶせられて流れる
			} else if (kima.indexOf('差し') >= 0 && b.c === 1) {
				r += 18; // 1コースがターンで外へ流れる
			} else if (kima.indexOf('まくり差し') === 0 && b.c < wc) {
				r += 10; d = 0.04;
			}
			var y0 = laneY(b.c);
			var st = typeof b.st === 'number' ? Math.max(-0.05, Math.min(0.45, b.st)) : 0.15;
			var x0 = 46 - st * 160;
			var endX = 30 + (rank[b.b] !== undefined ? rank[b.b] : 5) * 30;
			var ay = MARK.y + r, by = MARK.y - r;
			var dpath = 'M' + x0 + ' ' + y0 + ' L192 ' + y0
				+ ' C226 ' + y0 + ' 240 ' + ay + ' ' + MARK.x + ' ' + ay
				+ ' A' + r + ' ' + r + ' 0 0 0 ' + MARK.x + ' ' + by
				+ ' L' + endX + ' ' + by;
			return { b: b.b, d: dpath, delay: d, early: early };
		});
	}

	function boatShape(g, b) {
		var col = COLORS[b] || COLORS[1];
		el('path', { d: 'M-9 -5 L5 -5 L11 0 L5 5 L-9 5 Z', fill: col[0], stroke: b === 1 ? '#888' : 'rgba(0,0,0,.35)', 'stroke-width': 1 }, g);
		var t = el('text', { x: -1, y: 3.6, 'text-anchor': 'middle', 'font-size': 9, 'font-weight': 700, fill: col[1] }, g);
		t.textContent = b;
	}

	function draw(box, data, sc) {
		var svg = box.querySelector('svg');
		var layer = svg.querySelector('.kt-anim-boats');
		while (layer.firstChild) { layer.removeChild(layer.firstChild); }
		var items = plan(data.boats, sc).map(function (p) {
			var trail = el('path', { d: p.d, fill: 'none', stroke: 'rgba(255,255,255,.45)', 'stroke-width': 1.6, 'stroke-linecap': 'round' }, layer);
			var len = trail.getTotalLength();
			trail.setAttribute('stroke-dasharray', len);
			trail.setAttribute('stroke-dashoffset', len);
			var g = el('g', {}, layer);
			var inner = el('g', {}, g);
			boatShape(inner, p.b);
			return { p: p, trail: trail, len: len, g: g, inner: inner };
		});
		// 1号艇が上に重なるよう、外の艇から描く
		items.slice().reverse().forEach(function (it) { layer.appendChild(it.g); });

		function frame(t) {
			items.forEach(function (it) {
				var u = Math.max(0, Math.min(1, (t - it.p.delay) / (1 - it.p.delay)));
				u = ease(Math.pow(u, it.p.early));
				var s = it.len * u;
				var pt = it.trail.getPointAtLength(s);
				var ah = it.trail.getPointAtLength(Math.min(it.len, s + 2));
				var bk = it.trail.getPointAtLength(Math.max(0, s - 2));
				var ang = Math.atan2(ah.y - bk.y, ah.x - bk.x) * 180 / Math.PI;
				it.g.setAttribute('transform', 'translate(' + pt.x.toFixed(1) + ' ' + pt.y.toFixed(1) + ')');
				it.inner.setAttribute('transform', 'rotate(' + ang.toFixed(1) + ')');
				// 数字が逆さにならないように、左向きのときは上下を反転
				var txt = it.inner.querySelector('text');
				var flip = Math.abs(ang) > 90;
				txt.setAttribute('transform', flip ? 'rotate(180 -1 0)' : '');
				it.trail.setAttribute('stroke-dashoffset', (it.len - s).toFixed(1));
			});
		}
		if (box._raf) { cancelAnimationFrame(box._raf); }
		if (reduce) { frame(1); return; }
		var t0 = null;
		function step(now) {
			if (t0 === null) { t0 = now; }
			var t = Math.min(1, (now - t0) / DUR);
			frame(t);
			if (t < 1) { box._raf = requestAnimationFrame(step); }
		}
		frame(0);
		box._raf = requestAnimationFrame(step);
	}

	function setup(box) {
		var data;
		try { data = JSON.parse(box.getAttribute('data-anim')); } catch (e) { return; }
		if (!data || !data.boats || !data.scenarios || !data.scenarios.length) { return; }
		var svg = el('svg', { viewBox: '0 0 360 232', role: 'img', 'aria-label': '1周目の1マークまでの展開のイメージ' });
		el('rect', { x: 0, y: 0, width: 360, height: 232, rx: 10, fill: '#0b3a73' }, svg);
		for (var i = 0; i < 6; i++) { el('line', { x1: 0, x2: 360, y1: 20 + i * 38, y2: 20 + i * 38, stroke: 'rgba(255,255,255,.05)', 'stroke-width': 10 }, svg); }
		el('line', { x1: 60, y1: 116, x2: 60, y2: 226, stroke: 'rgba(255,255,255,.55)', 'stroke-width': 1.5, 'stroke-dasharray': '4 4' }, svg);
		var sl = el('text', { x: 64, y: 226, 'font-size': 9, fill: 'rgba(255,255,255,.7)' }, svg);
		sl.textContent = 'スタートライン';
		el('circle', { cx: MARK.x, cy: MARK.y, r: 6, fill: '#ff922b', stroke: '#fff', 'stroke-width': 1.5 }, svg);
		var ml = el('text', { x: MARK.x, y: MARK.y + 3.5, 'text-anchor': 'middle', 'font-size': 7, 'font-weight': 700, fill: '#fff' }, svg);
		ml.textContent = '1';
		var gl = el('text', { x: 12, y: 18, 'font-size': 9, fill: 'rgba(255,255,255,.75)' }, svg);
		gl.textContent = '← 2マークへ';
		el('g', { 'class': 'kt-anim-boats' }, svg);
		box.querySelector('.kt-anim-stage').appendChild(svg);

		var btns = box.querySelector('.kt-anim-btns');
		var cap = box.querySelector('.kt-anim-cap');
		var cur = 0;
		function play(i) {
			cur = i;
			btns.querySelectorAll('button').forEach(function (b, j) { b.classList.toggle('is-on', j === i); b.setAttribute('aria-pressed', j === i ? 'true' : 'false'); });
			var sc = data.scenarios[i];
			cap.textContent = sc.label;
			draw(box, data, sc);
		}
		data.scenarios.forEach(function (sc, i) {
			var b = document.createElement('button');
			b.type = 'button';
			b.textContent = sc.short;
			if (sc.result) { b.className = 'is-result'; }
			b.addEventListener('click', function () { play(i); });
			btns.appendChild(b);
		});
		var again = box.querySelector('.kt-anim-again');
		if (again) { again.addEventListener('click', function () { play(cur); }); }
		var first = data.start || 0;
		if ('IntersectionObserver' in window && !reduce) {
			// 画面に入ったら再生(タブで隠れているときは、タブを開いて見えたとき)
			var io = new IntersectionObserver(function (es) {
				es.forEach(function (e) { if (e.isIntersecting && e.target.offsetParent) { io.disconnect(); play(first); } });
			}, { threshold: 0.4 });
			io.observe(box);
		} else {
			play(first);
		}
	}

	function init() { document.querySelectorAll('.kt-anim[data-anim]').forEach(setup); }
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();

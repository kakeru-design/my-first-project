/**
 * 今日のガチャの演出(ファンズピック)
 *
 * 「ガチャを回す」→ 画面いっぱいにガチャマシン → ハンドルが回る → カプセルが落ちる
 * → レア度の色で光って開く → カードが1枚ずつめくれる。
 * レア度は引いたカードのうちいちばん良いもの(大当たり / 当たり / ふつう)。
 * 画面をタップすると演出を飛ばせる。動きを減らす設定のブラウザでは演出なし。
 * 作品ガチャは10連(当たり以上1枚確定)も引ける。
 * 図鑑: 引いたカード(data-gid など)を記録して、集めた作品・女優を一覧で見られる。
 * 引いた回数・図鑑・効果音のオンオフは、このブラウザにだけ保存する(localStorage fz_gacha)。
 */
(function () {
	'use strict';

	var STORE = 'fz_gacha';
	var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var LABEL = { ssr: '大当たり!', sr: '当たり!', n: 'ふつう' };
	var RANK = { n: 0, sr: 1, ssr: 2 };
	var DEX_MAX = 3000;
	var CAPS = ['#ff6b9a', '#ffd43b', '#74c0fc', '#b197fc', '#63e6be', '#ffa94d'];

	function load() {
		try { return JSON.parse(localStorage.getItem(STORE)) || {}; } catch (e) { return {}; }
	}
	function save(d) {
		try { localStorage.setItem(STORE, JSON.stringify(d)); } catch (e) { /* 保存できなくても動く */ }
	}
	function el(tag, cls, html) {
		var e = document.createElement(tag);
		if (cls) e.className = cls;
		if (html) e.innerHTML = html;
		return e;
	}
	function wait(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

	/* ---------- 効果音(Web Audio で合成。ファイルは読み込まない) ---------- */
	var ctx = null;
	function sound(on) {
		if (!on) return null;
		try {
			ctx = ctx || new (window.AudioContext || window.webkitAudioContext)();
			if (ctx.state === 'suspended') ctx.resume();
			return ctx;
		} catch (e) { return null; }
	}
	function tone(c, freq, at, len, type, vol) {
		var o = c.createOscillator(), g = c.createGain(), t = c.currentTime + at;
		o.type = type || 'square';
		o.frequency.setValueAtTime(freq, t);
		g.gain.setValueAtTime(vol || 0.06, t);
		g.gain.exponentialRampToValueAtTime(0.0001, t + len);
		o.connect(g); g.connect(c.destination);
		o.start(t); o.stop(t + len + 0.02);
	}
	var SFX = {
		crank: function (c) { for (var i = 0; i < 8; i++) tone(c, 180 + (i % 2) * 40, i * 0.11, 0.05, 'square', 0.04); },
		drop: function (c) { tone(c, 320, 0, 0.12, 'triangle', 0.1); tone(c, 220, 0.18, 0.1, 'triangle', 0.07); },
		open: function (c, rare) {
			var notes = rare === 'ssr' ? [523, 659, 784, 1047, 1319] : rare === 'sr' ? [523, 659, 784] : [440, 523];
			notes.forEach(function (f, i) { tone(c, f, i * 0.08, 0.25, 'triangle', 0.08); });
		},
		up: function (c) { [784, 988, 1175, 1568].forEach(function (f, i) { tone(c, f, i * 0.05, 0.2, 'sine', 0.07); }); }
	};

	/* ---------- 演出の画面 ---------- */
	function machineHtml() {
		var caps = '';
		for (var i = 0; i < 14; i++) {
			var c = CAPS[i % CAPS.length];
			caps += '<i style="--c:' + c + ';left:' + (8 + (i * 37) % 78) + '%;top:' + (14 + ((i * 53) % 62)) + '%;--r:' + ((i * 47) % 360) + 'deg"></i>';
		}
		return '<div class="fzg-machine">'
			+ '<div class="fzg-dome">' + caps + '</div>'
			+ '<div class="fzg-body"><div class="fzg-handle"><span></span></div><div class="fzg-mouth"></div></div>'
			+ '</div>'
			+ '<div class="fzg-capsule"><span class="fzg-top"></span><span class="fzg-bottom"></span></div>'
			+ '<div class="fzg-burst"></div>'
			+ '<p class="fzg-label"></p><p class="fzg-sub"></p>'
			+ '<p class="fzg-skip">タップでスキップ</p>';
	}

	function rarityOf(area) {
		if (area.querySelector('.fz-gacha-rare.is-ssr, [data-rare="ssr"]')) return 'ssr';
		if (area.querySelector('.fz-gacha-rare.is-sr, [data-rare="sr"]')) return 'sr';
		return 'n';
	}

	function summary(html) {
		var tmp = el('div', '', html || ''), c = { ssr: 0, sr: 0, n: 0 };
		tmp.querySelectorAll('[data-gid]').forEach(function (e) { c[e.dataset.rare in c ? e.dataset.rare : 'n']++; });
		return c;
	}

	function play(rare, fetching, sfxOn, ten) {
		var ov = el('div', 'fzg-overlay' + (ten ? ' is-ten' : ''), machineHtml());
		ov.setAttribute('role', 'dialog');
		ov.setAttribute('aria-label', 'ガチャ');
		document.body.appendChild(ov);
		document.documentElement.classList.add('fzg-lock');
		var skipped = false, c = sound(sfxOn);
		ov.addEventListener('click', function () { skipped = true; ov.classList.add('is-skip'); });
		function step(ms) { return skipped ? Promise.resolve() : wait(ms); }
		function sfx(name, arg) { if (c && !skipped) SFX[name](c, arg); }

		requestAnimationFrame(function () { ov.classList.add('is-on'); });
		return step(250)
			.then(function () { ov.classList.add('is-crank'); sfx('crank'); return Promise.all([step(1000), fetching]); })
			.then(function (res) {
				rare = res[1].rare;
				if (ten) {
					var c = res[1].count;
					ov.querySelector('.fzg-sub').textContent = '大当たり ' + c.ssr + ' / 当たり ' + c.sr + ' / ふつう ' + c.n;
				}
				// 大当たりのときは半分の確率で「当たりの色 → 金色に昇格」を見せる
				var fake = rare === 'ssr' && Math.random() < 0.5;
				ov.dataset.rare = fake ? 'sr' : rare;
				ov.classList.add('is-drop'); sfx('drop');
				return step(900).then(function () {
					if (!fake) return;
					ov.classList.add('is-up'); sfx('up');
					return step(500).then(function () { ov.dataset.rare = 'ssr'; return step(450); });
				});
			})
			.then(function () {
				ov.dataset.rare = rare;
				ov.querySelector('.fzg-label').textContent = (ten ? '10連 ' : '') + LABEL[rare];
				ov.classList.add('is-open'); sfx('open', rare);
				return step(ten ? 1700 : rare === 'n' ? 700 : 1300);
			})
			.then(function () {
				ov.classList.add('is-out');
				return wait(250);
			})
			.then(function () {
				ov.remove();
				document.documentElement.classList.remove('fzg-lock');
				return rare;
			});
	}

	/* ---------- 結果のあと(回数・シェア) ---------- */
	function dexCount(st) { return Object.keys(st.dex || {}).length; }

	function stats(box, st) {
		var d = box.querySelector('.fz-gacha-dex-count');
		if (d) d.textContent = dexCount(st);
		var s = box.querySelector('.fz-gacha-stats');
		if (!s || !st.pulls) return;
		s.hidden = false;
		s.textContent = '引いた回数 ' + st.pulls + '回 / 大当たり ' + (st.ssr || 0) + '回';
	}

	function shareLink(box, block, rare, type, ten) {
		var old = block.querySelector('.fz-gacha-share');
		if (old) old.remove();
		if (rare === 'n') return;
		var what = type === 'actress' ? '女優ガチャ' : '作品ガチャ';
		var text = 'ファンズピックの' + (ten ? '10連ガチャ' : what) + 'で「' + LABEL[rare].replace('!', '') + '」が出た';
		var url = 'https://x.com/intent/post?text=' + encodeURIComponent(text) + '&url=' + encodeURIComponent(box.dataset.share || location.origin + '/');
		var a = el('a', 'fz-gacha-share', '𝕏 結果をシェア');
		a.href = url; a.target = '_blank'; a.rel = 'noopener';
		block.querySelector('.fz-gacha-bar').appendChild(a);
	}

	/* ---------- 図鑑 ---------- */
	// 引いたカードを図鑑に入れる。初めてのカードには NEW を付ける
	function record(area, st) {
		st.dex = st.dex || {};
		var today = new Date().toISOString().slice(0, 10), added = 0;
		area.querySelectorAll('[data-gid]').forEach(function (card) {
			var g = card.dataset.gid, r = card.dataset.rare || 'n', old = st.dex[g];
			if (!old) {
				card.classList.add('fzg-is-new');
				card.appendChild(el('span', 'fzg-new', 'NEW'));
				added++;
			}
			// [タイトル, 画像, URL, いちばん良かったレア度, 初めて引いた日]
			st.dex[g] = [card.dataset.title || '', card.dataset.img || '', card.dataset.url || '', old && RANK[old[3]] > RANK[r] ? old[3] : r, old ? old[4] : today];
		});
		var keys = Object.keys(st.dex);
		if (keys.length > DEX_MAX) {
			keys.sort(function (a, b) { return st.dex[a][4] < st.dex[b][4] ? -1 : 1; });
			keys.slice(0, keys.length - DEX_MAX).forEach(function (k) { delete st.dex[k]; });
		}
		return added;
	}

	function openDex(box, st) {
		var tab = 'i', filter = 'all';
		var total = { i: +box.dataset.totalItems || 0, a: +box.dataset.totalActress || 0 };
		var m = el('div', 'fzg-dex', '<div class="fzg-dex-panel" role="dialog" aria-modal="true" aria-label="図鑑">'
			+ '<div class="fzg-dex-head"><h3>📖 図鑑</h3><button type="button" class="fzg-dex-close" aria-label="閉じる">×</button></div>'
			+ '<div class="fzg-dex-tabs"><button type="button" data-tab="i" class="is-on">作品</button><button type="button" data-tab="a">女優</button></div>'
			+ '<div class="fzg-dex-prog"><p class="fzg-dex-num"></p><div class="fzg-dex-bar"><span></span></div><p class="fzg-dex-break"></p></div>'
			+ '<div class="fzg-dex-filter"><button type="button" data-f="all" class="is-on">全部</button><button type="button" data-f="ssr">大当たり</button><button type="button" data-f="sr">当たり</button><button type="button" data-f="n">ふつう</button></div>'
			+ '<div class="fzg-dex-grid"></div>'
			+ '<p class="fzg-dex-note">図鑑はこのブラウザにだけ保存されます。レア度は引いたときの価格で、いちばん良かったものを残しています。</p>'
			+ '<button type="button" class="fzg-dex-reset">図鑑を消す</button></div>');
		document.body.appendChild(m);
		document.documentElement.classList.add('fzg-lock');

		function draw() {
			var all = Object.keys(st.dex || {}).filter(function (k) { return k.charAt(0) === tab; })
				.sort(function (a, b) { var x = st.dex[a], y = st.dex[b]; return RANK[y[3]] - RANK[x[3]] || (x[4] < y[4] ? 1 : -1); });
			var c = { ssr: 0, sr: 0, n: 0 };
			all.forEach(function (k) { c[st.dex[k][3]]++; });
			var t = Math.max(total[tab], all.length);
			m.querySelector('.fzg-dex-num').textContent = '集めた数 ' + all.length + ' / ' + t;
			m.querySelector('.fzg-dex-bar span').style.width = (t ? Math.min(100, all.length / t * 100) : 0) + '%';
			m.querySelector('.fzg-dex-break').textContent = tab === 'a' ? '大当たり ' + c.ssr + ' / ふつう ' + c.n : '大当たり ' + c.ssr + ' / 当たり ' + c.sr + ' / ふつう ' + c.n;
			m.querySelector('.fzg-dex-filter [data-f="sr"]').hidden = tab === 'a';
			var list = all.filter(function (k) { return filter === 'all' || st.dex[k][3] === filter; });
			var g = m.querySelector('.fzg-dex-grid');
			g.innerHTML = '';
			if (!list.length) { g.appendChild(el('p', 'fzg-dex-empty', 'まだありません。ガチャを回すと、ここに集まります。')); return; }
			list.forEach(function (k) {
				var d = st.dex[k], a = el('a', 'fzg-dex-item is-' + d[3] + (tab === 'a' ? ' is-actress' : ''));
				a.href = d[2];
				if (d[1]) { var img = el('img'); img.src = d[1]; img.alt = ''; img.loading = 'lazy'; a.appendChild(img); }
				a.appendChild(el('span', 'fzg-dex-name')).textContent = d[0];
				g.appendChild(a);
			});
		}
		function esc(e) { if (e.key === 'Escape') close(); }
		function close() { m.remove(); document.documentElement.classList.remove('fzg-lock'); document.removeEventListener('keydown', esc); }
		m.addEventListener('click', function (e) {
			var t = e.target;
			if (t === m || t.closest('.fzg-dex-close')) return close();
			var b = t.closest('[data-tab]');
			if (b) { tab = b.dataset.tab; filter = 'all'; }
			var f = t.closest('[data-f]');
			if (f) filter = f.dataset.f;
			if (b || f) {
				m.querySelectorAll('[data-tab]').forEach(function (x) { x.classList.toggle('is-on', x.dataset.tab === tab); });
				m.querySelectorAll('[data-f]').forEach(function (x) { x.classList.toggle('is-on', x.dataset.f === filter); });
				draw();
			}
			if (t.closest('.fzg-dex-reset') && window.confirm('図鑑と引いた回数を消しますか?')) {
				st.dex = {}; st.pulls = 0; st.ssr = 0; save(st); stats(box, st); draw();
			}
		});
		document.addEventListener('keydown', esc);
		draw();
		m.querySelector('.fzg-dex-close').focus();
	}

	/* ---------- ガチャの箱ごとに設定 ---------- */
	document.querySelectorAll('.fz-gacha').forEach(function (box) {
		var st = load();
		stats(box, st);

		var dexBtn = box.querySelector('.fz-gacha-dex-btn');
		if (dexBtn) dexBtn.addEventListener('click', function () { st = load(); openDex(box, st); });

		var snd = box.querySelector('.fz-gacha-sound');
		function paintSound() {
			if (!snd) return;
			snd.textContent = st.sound ? '🔊' : '🔇';
			snd.setAttribute('aria-pressed', st.sound ? 'true' : 'false');
		}
		paintSound();
		if (snd) snd.addEventListener('click', function () { st.sound = !st.sound; save(st); paintSound(); if (st.sound) sound(true); });

		box.querySelectorAll('.fz-gacha-btn').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var ten = btn.dataset.n === '10',
					type = btn.dataset.type,
					block = btn.closest('.fz-gacha-block'),
					area = box.querySelector('.fz-gacha-result[data-type="' + type + '"]'),
					api = box.dataset.api;
				var btns = block.querySelectorAll('.fz-gacha-btn');
				btns.forEach(function (b) { b.disabled = true; });
				area.classList.add('is-rolling');

				var fetching = fetch(api + (api.indexOf('?') < 0 ? '?' : '&') + 'type=' + type + (ten ? '&n=10' : '') + '&_=' + Date.now(), { credentials: 'same-origin' })
					.then(function (r) { return r.json(); })
					.then(function (d) {
						var tmp = el('div', '', d.html || '');
						return { html: d.html, rare: rarityOf(tmp), count: summary(d.html) };
					});

				var shown = reduce
					? fetching.then(function (r) { return r; })
					: (function () {
						var holder = {};
						var info = fetching.then(function (r) { holder.r = r; return r; });
						return play('n', info, !!st.sound, ten).then(function () { return holder.r; });
					})();

				shown.then(function (r) {
					if (r && r.html) {
						area.innerHTML = r.html;
						area.classList.toggle('is-ten', ten);
						area.querySelectorAll(':scope > *').forEach(function (card, i) {
							var rr = rarityOf(card);
							card.classList.add('fzg-card', 'is-' + rr);
							card.style.animationDelay = (i * (ten ? 0.07 : 0.12)) + 's';
						});
					}
					area.classList.remove('is-rolling');
					area.classList.add('is-new');
					setTimeout(function () { area.classList.remove('is-new'); }, 1200);

					var rare = r ? r.rare : 'n';
					st = load();
					st.pulls = (st.pulls || 0) + (ten ? 10 : 1);
					if (r && r.count) st.ssr = (st.ssr || 0) + r.count.ssr;
					record(area, st);
					save(st);
					stats(box, st);
					shareLink(box, block, rare, type, ten);
					btns.forEach(function (b) { b.disabled = false; });
					if (!reduce) area.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
				}).catch(function () {
					document.querySelectorAll('.fzg-overlay').forEach(function (o) { o.remove(); });
					document.documentElement.classList.remove('fzg-lock');
					area.classList.remove('is-rolling');
					btns.forEach(function (b) { b.disabled = false; });
				});
			});
		});
	});
})();

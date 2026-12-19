/**
 * 今日のガチャの演出(ファンズピック)
 *
 * 「ガチャを回す」→ 画面いっぱいにガチャマシン → ハンドルが回る → カプセルが落ちる
 * → レア度の色で光って開く → カードが1枚ずつめくれる。
 * レア度は引いたカードのうちいちばん良いもの(大当たり / 当たり / ふつう)。
 * 画面をタップすると演出を飛ばせる。動きを減らす設定のブラウザでは演出なし。
 * 引いた回数・大当たりの回数・効果音のオンオフは、このブラウザにだけ保存する。
 */
(function () {
	'use strict';

	var STORE = 'fz_gacha';
	var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var LABEL = { ssr: '大当たり!', sr: '当たり!', n: 'ふつう' };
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
			+ '<p class="fzg-label"></p>'
			+ '<p class="fzg-skip">タップでスキップ</p>';
	}

	function rarityOf(area) {
		if (area.querySelector('.fz-gacha-rare.is-ssr, [data-rare="ssr"]')) return 'ssr';
		if (area.querySelector('.fz-gacha-rare.is-sr, [data-rare="sr"]')) return 'sr';
		return 'n';
	}

	function play(rare, fetching, sfxOn) {
		var ov = el('div', 'fzg-overlay', machineHtml());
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
				rare = res[1];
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
				ov.querySelector('.fzg-label').textContent = LABEL[rare];
				ov.classList.add('is-open'); sfx('open', rare);
				return step(rare === 'n' ? 700 : 1300);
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
	function stats(box, st) {
		var s = box.querySelector('.fz-gacha-stats');
		if (!s || !st.pulls) return;
		s.hidden = false;
		s.textContent = '引いた回数 ' + st.pulls + '回 / 大当たり ' + (st.ssr || 0) + '回';
	}

	function shareLink(box, block, rare, type) {
		var old = block.querySelector('.fz-gacha-share');
		if (old) old.remove();
		if (rare === 'n') return;
		var what = type === 'actress' ? '女優ガチャ' : '作品ガチャ';
		var text = 'ファンズピックの' + what + 'で「' + LABEL[rare].replace('!', '') + '」が出た';
		var url = 'https://x.com/intent/post?text=' + encodeURIComponent(text) + '&url=' + encodeURIComponent(box.dataset.share || location.origin + '/');
		var a = el('a', 'fz-gacha-share', '𝕏 結果をシェア');
		a.href = url; a.target = '_blank'; a.rel = 'noopener';
		block.querySelector('.fz-gacha-bar').appendChild(a);
	}

	/* ---------- ガチャの箱ごとに設定 ---------- */
	document.querySelectorAll('.fz-gacha').forEach(function (box) {
		var st = load();
		stats(box, st);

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
				var type = btn.dataset.type,
					block = btn.closest('.fz-gacha-block'),
					area = box.querySelector('.fz-gacha-result[data-type="' + type + '"]'),
					api = box.dataset.api;
				btn.disabled = true;
				area.classList.add('is-rolling');

				var fetching = fetch(api + (api.indexOf('?') < 0 ? '?' : '&') + 'type=' + type + '&_=' + Date.now(), { credentials: 'same-origin' })
					.then(function (r) { return r.json(); })
					.then(function (d) {
						var tmp = el('div', '', d.html || '');
						return { html: d.html, rare: rarityOf(tmp) };
					});

				var shown = reduce
					? fetching.then(function (r) { return r; })
					: (function () {
						var holder = {};
						var rareOnly = fetching.then(function (r) { holder.r = r; return r.rare; });
						return play('n', rareOnly, !!st.sound).then(function () { return holder.r; });
					})();

				shown.then(function (r) {
					if (r && r.html) {
						area.innerHTML = r.html;
						area.querySelectorAll(':scope > *').forEach(function (card, i) {
							var rr = rarityOf(card);
							card.classList.add('fzg-card', 'is-' + rr);
							card.style.animationDelay = (i * 0.12) + 's';
						});
					}
					area.classList.remove('is-rolling');
					area.classList.add('is-new');
					setTimeout(function () { area.classList.remove('is-new'); }, 1200);

					var rare = r ? r.rare : 'n';
					st.pulls = (st.pulls || 0) + 1;
					if (rare === 'ssr') st.ssr = (st.ssr || 0) + 1;
					save(st);
					stats(box, st);
					shareLink(box, block, rare, type);
					btn.disabled = false;
					if (!reduce) area.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
				}).catch(function () {
					document.querySelectorAll('.fzg-overlay').forEach(function (o) { o.remove(); });
					document.documentElement.classList.remove('fzg-lock');
					area.classList.remove('is-rolling');
					btn.disabled = false;
				});
			});
		});
	});
})();

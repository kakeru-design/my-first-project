/* FANZA Connector: お気に入り・最近見た作品・閲覧の集計・サンプル動画 */
(function () {
	'use strict';
	var conf = window.fzConf || {};
	var FAV = 'fz_favs', HIST = 'fz_hist', SEEN = 'fz_seen';

	function load(key) {
		try { var v = JSON.parse(localStorage.getItem(key) || '[]'); return Array.isArray(v) ? v : []; } catch (e) { return []; }
	}
	function save(key, list) {
		try { localStorage.setItem(key, JSON.stringify(list)); } catch (e) { /* 保存できない環境では何もしない */ }
	}
	function esc(s) {
		return String(s || '').replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
	}
	function safeUrl(u) {
		return /^https:\/\//.test(u || '') || /^\//.test(u || '') ? u : '#';
	}
	function hit(cid, type) {
		if (!conf.hit || !cid || !navigator.sendBeacon) return;
		var fd = new FormData();
		fd.append('cid', cid);
		fd.append('t', type);
		navigator.sendBeacon(conf.hit, fd);
	}

	/* お気に入り */
	function favIds() {
		var o = {};
		load(FAV).forEach(function (f) { o[f.cid] = true; });
		return o;
	}
	function paintFavs() {
		var ids = favIds();
		document.querySelectorAll('.fz-fav').forEach(function (b) {
			var on = !!ids[b.dataset.cid];
			b.setAttribute('aria-pressed', on ? 'true' : 'false');
			b.setAttribute('aria-label', on ? 'お気に入りから外す' : 'お気に入りに追加');
			b.querySelector('.fz-fav-icon').textContent = on ? '♥' : '♡';
		});
		var n = load(FAV).length;
		document.querySelectorAll('.fz-fav-count').forEach(function (el) {
			el.textContent = n ? String(n) : '';
			el.hidden = !n;
		});
	}
	document.addEventListener('click', function (e) {
		var b = e.target.closest('.fz-fav');
		if (b) {
			e.preventDefault();
			var list = load(FAV).filter(function (f) { return f.cid !== b.dataset.cid; });
			if (b.getAttribute('aria-pressed') !== 'true') {
				list.unshift({ cid: b.dataset.cid, t: b.dataset.title, i: b.dataset.img, u: b.dataset.url, at: Date.now() });
				list = list.slice(0, 200);
			}
			save(FAV, list);
			paintFavs();
			renderMylist();
			return;
		}
		var cta = e.target.closest('.fz-item-cta[data-cid]');
		if (cta) hit(cta.dataset.cid, 'c');
		if (e.target.closest('.fz-clear-hist')) {
			save(HIST, []);
			renderMylist();
		}
		var play = e.target.closest('.fz-movie-play');
		if (play) {
			var box = play.closest('.fz-movie');
			var src = box && box.dataset.src;
			if (src && /^https:\/\/www\.dmm\.co\.jp\//.test(src)) {
				var f = document.createElement('iframe');
				f.src = src;
				f.title = 'サンプル動画';
				f.allow = 'autoplay; fullscreen';
				f.setAttribute('allowfullscreen', '');
				f.setAttribute('scrolling', 'no');
				box.innerHTML = '';
				box.appendChild(f);
				box.classList.add('is-playing');
			}
		}
	});

	/* 作品ページ: 最近見た作品に入れる・閲覧を数える(1作品1日1回) */
	var page = document.querySelector('[data-fz-view]');
	if (page) {
		var fb = page.querySelector('.fz-fav');
		var cid = page.dataset.fzView;
		if (fb) {
			var h = load(HIST).filter(function (x) { return x.cid !== cid; });
			h.unshift({ cid: cid, t: fb.dataset.title, i: fb.dataset.img, u: fb.dataset.url, at: Date.now() });
			save(HIST, h.slice(0, 50));
		}
		var today = new Date().toISOString().slice(0, 10);
		var seen = load(SEEN).filter(function (x) { return x.d === today; });
		if (!seen.some(function (x) { return x.cid === cid; })) {
			seen.push({ cid: cid, d: today });
			save(SEEN, seen.slice(-300));
			hit(cid, 'v');
		}
	}

	/* /mylist/ */
	function card(x) {
		var ext = String(x.u || '').indexOf(location.origin) !== 0;
		return '<article class="fz-item"><a class="fz-item-link" href="' + esc(safeUrl(x.u)) + '"' + (ext ? ' rel="sponsored nofollow noopener" target="_blank"' : '') + '>'
			+ '<div class="fz-item-thumb">' + (x.i ? '<img src="' + esc(safeUrl(x.i)) + '" alt="" loading="lazy">' : '') + '</div>'
			+ '<div class="fz-item-body"><h3 class="fz-item-title">' + esc(x.t) + '</h3>'
			+ '<p class="fz-code">' + esc(new Date(x.at).toLocaleDateString('ja-JP')) + '</p></div></a>'
			+ '<button type="button" class="fz-fav" aria-pressed="false" data-cid="' + esc(x.cid) + '" data-title="' + esc(x.t) + '" data-img="' + esc(x.i) + '" data-url="' + esc(x.u) + '"><span class="fz-fav-icon" aria-hidden="true">♡</span></button></article>';
	}
	function renderMylist() {
		[['favs', FAV], ['hist', HIST]].forEach(function (p) {
			var box = document.querySelector('[data-fz-list="' + p[0] + '"]');
			if (!box) return;
			var list = load(p[1]);
			box.innerHTML = list.map(card).join('');
			var empty = document.querySelector('[data-fz-empty="' + p[0] + '"]');
			if (empty) empty.hidden = list.length > 0;
		});
		paintFavsOnly();
	}
	function paintFavsOnly() {
		var ids = favIds();
		document.querySelectorAll('[data-fz-list] .fz-fav').forEach(function (b) {
			var on = !!ids[b.dataset.cid];
			b.setAttribute('aria-pressed', on ? 'true' : 'false');
			b.querySelector('.fz-fav-icon').textContent = on ? '♥' : '♡';
		});
	}

	renderMylist();
	paintFavs();
})();

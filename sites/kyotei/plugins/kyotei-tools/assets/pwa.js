/* 競艇解析: ホーム画面に追加(サービスワーカーの登録)と、通知の申し込みボタン */
(function () {
	var cfg = window.ktPwa;
	if (!cfg || !('serviceWorker' in navigator)) {
		return;
	}
	var reg = navigator.serviceWorker.register(cfg.sw, { scope: cfg.base });

	var btns = document.querySelectorAll('.kt-push-btn');
	if (!btns.length) {
		return;
	}
	function msg(btn, text) {
		var m = btn.parentNode.querySelector('.kt-push-msg');
		if (m) {
			m.textContent = text;
		}
	}
	function keyBytes(b64) {
		var s = (b64 + '===='.slice(b64.length % 4 || 4)).replace(/-/g, '+').replace(/_/g, '/');
		var raw = atob(s);
		var out = new Uint8Array(raw.length);
		for (var i = 0; i < raw.length; i++) {
			out[i] = raw.charCodeAt(i);
		}
		return out;
	}
	var ios = /iPhone|iPad|iPod/.test(navigator.userAgent);
	var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
	var supported = 'PushManager' in window && 'Notification' in window && cfg.key;

	reg.then(function (r) {
		return supported ? r.pushManager.getSubscription() : null;
	}).then(function (sub) {
		btns.forEach(function (btn) {
			if (!supported) {
				if (ios && !standalone) {
					msg(btn, 'iPhoneは「ホーム画面に追加」をしてから、ホーム画面のアイコンで開くと通知を受け取れます。');
				} else {
					msg(btn, 'このブラウザは通知に対応していません。');
				}
				return;
			}
			btn.hidden = false;
			if (sub) {
				btn.textContent = '通知を止める';
				btn.dataset.on = '1';
			}
			btn.addEventListener('click', function () {
				btn.disabled = true;
				reg.then(function (r) {
					if (btn.dataset.on === '1') {
						return r.pushManager.getSubscription().then(function (s) {
							if (!s) {
								return;
							}
							return fetch(cfg.api, { method: 'DELETE', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ endpoint: s.endpoint }) }).then(function () {
								return s.unsubscribe();
							});
						}).then(function () {
							btn.dataset.on = '';
							btn.textContent = '通知を受け取る';
							msg(btn, '通知を止めました。');
						});
					}
					return Notification.requestPermission().then(function (p) {
						if (p !== 'granted') {
							msg(btn, '通知が許可されませんでした。ブラウザの設定から許可できます。');
							return;
						}
						return r.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(cfg.key) }).then(function (s) {
							return fetch(cfg.api, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ endpoint: s.endpoint }) });
						}).then(function (res) {
							if (!res.ok) {
								throw new Error('登録に失敗しました');
							}
							btn.dataset.on = '1';
							btn.textContent = '通知を止める';
							msg(btn, '通知を受け取る設定にしました。チャレンジのレースの締切前にお知らせします。');
						});
					});
				}).catch(function () {
					msg(btn, '設定できませんでした。時間をおいてもう一度お試しください。');
				}).then(function () {
					btn.disabled = false;
				});
			});
		});
	});
})();

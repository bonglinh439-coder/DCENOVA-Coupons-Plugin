/* DCENOVA Coupons 2.14.0 - "Get Code" shows the code first. The shopper copies it, then chooses to go to the store. */
(function () {
	'use strict';

	/* ---------- Settings printed by the page (includes/tracking.php) ---------- */
	var CFG = window.dcnTracking || {};
	var MODE = CFG.mode === 'data_layer' ? 'data_layer' : 'legacy'; // fixed for the life of this page
	var NEW_TAB = CFG.newTab !== false;
	var REVEAL = CFG.reveal === 'inline' ? 'inline' : 'popup';
	var MSG = {
		before: 'Copy this code and apply it at checkout.',
		ok: 'Code copied! Paste it at checkout.',
		fail: 'Could not copy automatically. Please select and copy the code manually.'
	};

	/* ---------- dataLayer events (only in "data_layer" mode) ----------
	 * Every push has the same keys inside "dcn" (null when not used), so a value from one button never sticks to the
	 * next event. No code, no full affiliate URL, no search text, nothing about the visitor. The page never sends
	 * anything itself: Google Tag Manager decides, under the consent settings of WPConsent. */
	var KEYS = ['schema_version', 'tracking_schema', 'plugin_version', 'tracking_mode', 'event_id', 'interaction_id',
		'store_id', 'store_name', 'store_slug', 'coupon_id', 'offer_type', 'discount_type', 'discount_value',
		'discount_currency', 'page_path', 'page_type', 'button_location', 'button_text', 'button_class', 'link_url',
		'destination_domain', 'link_kind', 'target_source', 'copy_method', 'search_action', 'search_result_count', 'expired'];
	var FIXED = { schema_version: 1, tracking_schema: 1, plugin_version: 1, tracking_mode: 1, event_id: 1, page_path: 1, page_type: 1 };

	function uid() {
		try {
			if (window.crypto && window.crypto.randomUUID) {
				return window.crypto.randomUUID();
			}
		} catch (e) {}
		return 'x' + Date.now().toString(36) + Math.random().toString(36).slice(2, 10);
	}

	function clean(v) {
		if (v === undefined || v === null || v === '') {
			return null;
		}
		if (typeof v === 'boolean') {
			return v;
		}
		if (typeof v === 'number') {
			return isFinite(v) ? v : null;
		}
		return String(v).slice(0, 120);
	}

	function track(event, info) {
		if (MODE !== 'data_layer') {
			return;
		}
		try {
			var dl = window.dataLayer = window.dataLayer || [];
			if (!dl || typeof dl.push !== 'function') {
				return; // never replace someone else's dataLayer
			}
			var d = {};
			KEYS.forEach(function (k) {
				d[k] = null;
			});
			d.schema_version = '1';
			d.tracking_schema = 'dcn_v1';
			d.plugin_version = String(CFG.version || '');
			d.tracking_mode = MODE;
			d.event_id = uid();
			d.page_path = window.location.pathname;
			d.page_type = CFG.page || 'other';
			Object.keys(info || {}).forEach(function (k) {
				if (KEYS.indexOf(k) !== -1 && !FIXED[k]) {
					d[k] = clean(info[k]);
				}
			});
			dl.push({ event: event, dcn: d });
		} catch (e) {}
	}

	/** The facts a button carries (data-dcn-track, printed by PHP). */
	function trackInfo(el) {
		var raw = el && el.getAttribute('data-dcn-track');
		if (!raw) {
			return {};
		}
		try {
			var o = JSON.parse(raw);
			return o && typeof o === 'object' ? o : {};
		} catch (e) {
			return {};
		}
	}

	function extend(a, b) {
		var o = {};
		[a, b].forEach(function (src) {
			Object.keys(src || {}).forEach(function (k) {
				o[k] = src[k];
			});
		});
		return o;
	}

	/** Where on the page a button sits (button_location). */
	var PLACES = [
		['.dcn-modal', 'modal'],
		['.dcn-codebox', 'inline'],
		['.dcn-suggest', 'search_suggestions'],
		['.dcn-dotd', 'deal_of_the_day'],
		['.dcn-ebanner, .dcn-htile', 'event_banner'],
		['.dcn-hdeal, .dcn-hstrip', 'home_hero'],
		['.dcn-mini', 'mini_card'],
		['.dcn-product', 'guide'],
		['.dcn-prod', 'product'],
		['.dcn-store-title__cta, .dcn-store-side, .dcn-store-empty, .dcn-store-head', 'store_header']
	];
	var PAGE_PLACES = { home: 'home', store: 'store', category: 'category', search: 'search_results', guide: 'guide', listing: 'listing' };
	function placeOf(el) {
		for (var i = 0; i < PLACES.length; i++) {
			if (el.closest(PLACES[i][0])) {
				return PLACES[i][1];
			}
		}
		return PAGE_PLACES[CFG.page] || 'other';
	}

	/** One stable class for the button (the classes GTM v5 knows), never the text on it. */
	var CLASSES = ['dcn-modal__copy', 'dcn-codebox__copy', 'dcn-modal__go', 'dcn-reveal', 'dcn-mini__btn--deal', 'dcn-store-title__visit', 'dcn-prod', 'dcn-btn'];
	function classOf(el) {
		for (var i = 0; i < CLASSES.length; i++) {
			if (el.classList.contains(CLASSES[i])) {
				return CLASSES[i];
			}
		}
		return null;
	}

	/* ---------- Copy ---------- */

	function execCopy(text) {
		return new Promise(function (resolve, reject) {
			var active = document.activeElement;
			var area = document.createElement('textarea');
			area.value = text;
			area.setAttribute('readonly', '');
			area.style.position = 'fixed';
			area.style.top = '0';
			area.style.opacity = '0';
			document.body.appendChild(area);
			area.select();
			var ok = false;
			try {
				ok = document.execCommand('copy');
			} catch (e) {
				ok = false;
			}
			document.body.removeChild(area);
			if (active && active.focus) {
				active.focus({ preventScroll: true });
			}
			if (ok) {
				resolve('exec_command');
			} else {
				reject(new Error('copy failed'));
			}
		});
	}

	/** Resolves with the method that worked ("clipboard_api" / "exec_command"); rejects when nothing worked. */
	function copyText(text) {
		if (!text) {
			return Promise.reject(new Error('empty'));
		}
		if (navigator.clipboard && navigator.clipboard.writeText && window.isSecureContext) {
			return navigator.clipboard.writeText(text).then(function () {
				return 'clipboard_api';
			}, function () {
				return execCopy(text); // permission denied or not allowed here: try the older way
			});
		}
		return execCopy(text);
	}

	/** Select the code so the shopper can copy it by hand. */
	function selectText(node) {
		if (!node) {
			return;
		}
		try {
			var range = document.createRange();
			range.selectNodeContents(node);
			var sel = window.getSelection();
			sel.removeAllRanges();
			sel.addRange(range);
		} catch (e) {}
	}

	function setNote(note, text, state) {
		if (!note) {
			return;
		}
		note.textContent = text;
		note.classList.toggle('is-ok', state === 'ok');
		note.classList.toggle('is-error', state === 'error');
	}

	function markCopied(button) {
		button.textContent = '✓ Copied!';
		button.classList.add('is-copied');
		setTimeout(function () {
			button.textContent = 'Copy';
			button.classList.remove('is-copied');
		}, 2000);
	}

	/** A click on Copy: the message and the event follow what really happened. */
	function doCopy(button, code, codeEl, note, info) {
		if (button.getAttribute('aria-busy') === 'true') {
			return; // the same click is still being handled
		}
		button.setAttribute('aria-busy', 'true');
		var base = extend(info, { button_location: placeOf(button), button_text: 'Copy', button_class: classOf(button) });
		copyText(code).then(function (method) {
			markCopied(button);
			setNote(note, MSG.ok, 'ok');
			track('dcn_coupon_copy_success', extend(base, { copy_method: method }));
		}, function () {
			selectText(codeEl);
			setNote(note, MSG.fail, 'error');
			track('dcn_coupon_copy_failed', base);
		}).then(function () {
			button.removeAttribute('aria-busy');
		});
	}

	function codeBox(code, info) {
		var wrap = document.createElement('div');
		var box = document.createElement('div');
		box.className = 'dcn-codebox';

		var codeEl = document.createElement('span');
		codeEl.className = 'dcn-codebox__code';
		codeEl.textContent = code;

		var hint = document.createElement('span');
		hint.className = 'dcn-codebox__hint';
		hint.setAttribute('aria-live', 'polite');
		hint.textContent = MSG.before;

		var copy = document.createElement('button');
		copy.type = 'button';
		copy.className = 'dcn-codebox__copy';
		copy.textContent = 'Copy';
		copy.setAttribute('aria-label', 'Copy the code');
		copy.addEventListener('click', function () {
			doCopy(copy, code, codeEl, hint, info);
		});

		box.appendChild(codeEl);
		box.appendChild(copy);
		wrap.appendChild(box);
		wrap.appendChild(hint);
		return { wrap: wrap, copy: copy };
	}

	// All / Codes / Deals filter on store pages.
	document.addEventListener('click', function (event) {
		var tab = event.target.closest('.dcn-tab');
		if (!tab) {
			return;
		}
		var filter = tab.getAttribute('data-filter');
		var scope = tab.closest('[data-dcn-tabs-scope]') || tab.closest('.dcn');
		scope.querySelectorAll('.dcn-tab').forEach(function (t) {
			var on = t === tab;
			t.classList.toggle('is-active', on);
			t.setAttribute('aria-pressed', on ? 'true' : 'false');
		});
		var list = scope.querySelector('.dcn-list');
		if (!list) {
			return;
		}
		list.querySelectorAll('.dcn-card').forEach(function (card) {
			card.hidden = filter !== 'all' && card.getAttribute('data-kind') !== filter;
		});
		list.dispatchEvent(new CustomEvent('dcn:filtered'));
	});

	// "Get Code": the code shows in the card and in a window. Nothing is copied and no store opens by itself.
	var lastTrigger = null;

	function el(tag, cls, text) {
		var node = document.createElement(tag);
		if (cls) {
			node.className = cls;
		}
		if (text) {
			node.textContent = text;
		}
		return node;
	}

	function closeModal() {
		var modal = document.querySelector('.dcn-modal-wrap');
		if (!modal) {
			return;
		}
		modal.remove();
		document.documentElement.classList.remove('dcn-modal-open');
		if (lastTrigger && document.body.contains(lastTrigger)) {
			lastTrigger.focus();
		}
	}

	function openModal(data, info) {
		closeModal();
		var wrap = el('div', 'dcn dcn-modal-wrap');
		var backdrop = el('div', 'dcn-modal__backdrop');
		var box = el('div', 'dcn-modal');
		box.setAttribute('role', 'dialog');
		box.setAttribute('aria-modal', 'true');
		box.setAttribute('aria-labelledby', 'dcn-modal-title');

		var close = el('button', 'dcn-modal__close');
		close.type = 'button';
		close.setAttribute('aria-label', 'Close');
		close.innerHTML = '&times;';
		close.addEventListener('click', closeModal);
		backdrop.addEventListener('click', closeModal);

		var head = el('div', 'dcn-modal__head');
		if (data.logo) {
			var logo = el('span', 'dcn-modal__logo');
			var img = document.createElement('img');
			img.src = data.logo;
			img.alt = '';
			logo.appendChild(img);
			head.appendChild(logo);
		}
		if (data.store) {
			head.appendChild(el('span', 'dcn-modal__store', data.store));
		}

		var title = el('h2', 'dcn-modal__title', data.title || 'Your coupon code');
		title.id = 'dcn-modal-title';

		var codeRow = el('div', 'dcn-modal__code');
		var code = el('span', 'dcn-modal__code-text', data.code);
		var copy = el('button', 'dcn-btn dcn-modal__copy', 'Copy');
		copy.type = 'button';
		copy.setAttribute('aria-label', 'Copy the code');
		codeRow.appendChild(code);
		codeRow.appendChild(copy);

		var note = el('p', 'dcn-modal__note', MSG.before);
		note.setAttribute('aria-live', 'polite');
		copy.addEventListener('click', function () {
			doCopy(copy, data.code, code, note, info);
		});
		var steps = el('ol', 'dcn-modal__steps');
		['Copy the code', 'Go to ' + (data.store || 'the store') + ' and add items to your cart', 'Paste the code at checkout'].forEach(function (t) {
			steps.appendChild(el('li', '', t));
		});

		box.appendChild(close);
		box.appendChild(head);
		box.appendChild(title);
		box.appendChild(codeRow);
		box.appendChild(note);
		box.appendChild(steps);
		if (data.terms) {
			box.appendChild(el('p', 'dcn-modal__terms', data.terms));
		}
		if (data.id) {
			var vote = el('div', 'dcn-vote dcn-modal__vote');
			vote.setAttribute('data-id', data.id);
			vote.appendChild(el('span', 'dcn-vote__q', 'Did it work?'));
			[['up', '👍', 'Yes, this code worked'], ['down', '👎', 'No, this code did not work']].forEach(function (v) {
				var b = el('button', 'dcn-vote__btn', v[1]);
				b.type = 'button';
				b.setAttribute('data-vote', v[0]);
				b.setAttribute('aria-label', v[2]);
				vote.appendChild(b);
			});
			var previous = voted(data.id);
			box.appendChild(vote);
			if (previous) {
				lockVote(vote, previous);
			}
		}
		if (data.go) {
			// Opens the store only when the shopper clicks it (counted by the link listener below).
			var go = el('a', 'dcn-btn dcn-btn--block dcn-modal__go', 'Go to ' + (data.store || 'store') + ' →');
			go.href = data.go;
			if (NEW_TAB) {
				go.target = '_blank';
			}
			go.rel = 'nofollow sponsored noopener';
			go.setAttribute('data-dcn-action', 'go_to_store');
			go.setAttribute('data-dcn-track', JSON.stringify(info || {}));
			box.appendChild(go);
			// 2.14.1: plain disclosure next to the store button.
			box.appendChild(el('p', 'dcn-modal__support', 'Shopping through our link supports DCENOVA at no extra cost to you.'));
		}

		wrap.appendChild(backdrop);
		wrap.appendChild(box);
		document.body.appendChild(wrap);
		document.documentElement.classList.add('dcn-modal-open');
		copy.focus();

		wrap.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') {
				closeModal();
			} else if (e.key === 'Tab') {
				var f = box.querySelectorAll('button:not([disabled]), a[href]');
				if (!f.length) {
					return;
				}
				var first = f[0];
				var lastEl = f[f.length - 1];
				if (e.shiftKey && document.activeElement === first) {
					e.preventDefault();
					lastEl.focus();
				} else if (!e.shiftKey && document.activeElement === lastEl) {
					e.preventDefault();
					first.focus();
				}
			}
		});
	}

	document.addEventListener('click', function (event) {
		var button = event.target.closest('.dcn-reveal');
		if (!button) {
			return;
		}
		event.preventDefault();

		var code = button.getAttribute('data-code') || '';
		var info = trackInfo(button);
		var place = placeOf(button);
		var data = {
			code: code,
			id: button.getAttribute('data-id'),
			title: button.getAttribute('data-title'),
			store: button.getAttribute('data-store'),
			logo: button.getAttribute('data-logo'),
			terms: button.getAttribute('data-terms'),
			go: button.getAttribute('data-store-url') || button.getAttribute('data-go')
		};

		var parts = codeBox(code, info);
		button.replaceWith(parts.wrap);
		lastTrigger = parts.copy;
		if (code) {
			track('dcn_coupon_reveal', extend(info, {
				button_location: place,
				button_text: info.expired ? 'Try Code' : 'Get Code',
				button_class: 'dcn-reveal'
			}));
		}
		if (REVEAL === 'popup') {
			openModal(data, info);
		} else {
			parts.copy.focus();
		}
	});

	/* ---------- Clicks that leave for a store (deal, Go to store, Visit, product) ----------
	 * One listener for the whole page (also for buttons added later). It never stops or delays the link.
	 * get_deal = the shopper chose an offer without a code; affiliate_click = the link is set up as an affiliate link
	 * (that is all it says: the network decides about commission); merchant_click = a plain store website link. */
	if (!NEW_TAB) {
		document.querySelectorAll('a[data-dcn-action][target="_blank"]').forEach(function (a) {
			a.removeAttribute('target');
		});
	}
	var TEXTS = { go_to_store: 'Go to Store', visit_store: 'Visit Store', product: 'Shop Now' };
	function onStoreLink(e) {
		if ((e.type === 'click' && e.button !== 0) || (e.type === 'auxclick' && e.button !== 1)) {
			return;
		}
		var a = e.target.closest && e.target.closest('a[data-dcn-action]');
		if (!a || !a.getAttribute('href')) {
			return;
		}
		var now = Date.now();
		if (a._dcnAt && now - a._dcnAt < 600) {
			return; // a double click is one choice
		}
		a._dcnAt = now;
		var action = a.getAttribute('data-dcn-action');
		var info = trackInfo(a);
		var kind = info.link_kind;
		var base = extend(info, {
			interaction_id: uid(),
			button_location: placeOf(a),
			button_text: action === 'deal' ? (info.label || 'Get Deal') : (TEXTS[action] || null),
			button_class: classOf(a)
		});
		if (action === 'deal') {
			if (kind !== 'affiliate' && kind !== 'merchant') {
				return; // no valid destination: nothing to count
			}
			track('dcn_get_deal', base);
		}
		if (kind === 'affiliate') {
			track('dcn_affiliate_click', base);
		} else if (kind === 'merchant') {
			track('dcn_merchant_click', base);
		}
	}
	document.addEventListener('click', onStoreLink, true);
	document.addEventListener('auxclick', onStoreLink, true);

	/* ---------- Store search (what the shopper chose, never what they typed) ---------- */
	function slugFromUrl(href) {
		var m = /\/store\/([^\/?#]+)/.exec(href || '');
		return m ? decodeURIComponent(m[1]) : null;
	}
	function trackSearchPick(item, count) {
		track('dcn_store_search', {
			search_action: 'suggestion_select',
			store_slug: slugFromUrl(item.getAttribute('href')),
			search_result_count: typeof count === 'number' ? count : null,
			button_location: 'search_suggestions'
		});
	}
	document.addEventListener('click', function (e) {
		var item = e.target.closest && e.target.closest('.dcn-suggest__item');
		if (item) {
			var list = item.closest('.dcn-suggest');
			trackSearchPick(item, list ? list.querySelectorAll('.dcn-suggest__item').length : null);
		}
	}, true);
	document.addEventListener('submit', function (e) {
		var form = e.target;
		if (!form || !form.querySelector) {
			return;
		}
		if (form.matches('[data-dcn-hsearch]')) {
			track('dcn_store_search', { search_action: 'local_filter_submit', button_location: placeOf(form) });
		} else if (form.matches('form[role="search"]')) {
			track('dcn_store_search', { search_action: 'submit', button_location: placeOf(form) });
		}
	}, true);

	// Homepage category tabs.
	document.addEventListener('click', function (event) {
		var tab = event.target.closest('.dcn-ctab');
		if (!tab) {
			return;
		}
		var root = tab.closest('[data-dcn-ctabs]');
		root.querySelectorAll('.dcn-ctab').forEach(function (t) {
			var on = t === tab;
			t.classList.toggle('is-active', on);
			t.setAttribute('aria-selected', on ? 'true' : 'false');
			var panel = document.getElementById(t.getAttribute('aria-controls'));
			if (panel) {
				panel.hidden = !on;
			}
		});
	});
	document.addEventListener('keydown', function (event) {
		var tab = event.target.closest && event.target.closest('.dcn-ctab');
		if (!tab || (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft')) {
			return;
		}
		var tabs = Array.prototype.slice.call(tab.parentNode.querySelectorAll('.dcn-ctab'));
		var i = tabs.indexOf(tab) + (event.key === 'ArrowRight' ? 1 : -1);
		var next = tabs[(i + tabs.length) % tabs.length];
		next.focus();
		next.click();
	});

	// Stores page: filter by name and category.
	document.querySelectorAll('[data-dcn-stores]').forEach(function (root) {
		var input = root.querySelector('.dcn-stores__filter');
		var none = root.querySelector('.dcn-stores__none');
		var cat = '';
		function apply() {
			var q = input ? input.value.trim().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '') : '';
			var shown = 0;
			root.querySelectorAll('.dcn-az-group').forEach(function (group) {
				var any = false;
				group.querySelectorAll('.dcn-store-tile, .dcn-store-row').forEach(function (tile) {
					var okName = !q || (tile.getAttribute('data-name') || '').indexOf(q) !== -1;
					var okCat = !cat || (' ' + (tile.getAttribute('data-cats') || '') + ' ').indexOf(' ' + cat + ' ') !== -1;
					tile.hidden = !(okName && okCat);
					if (!tile.hidden) {
						any = true;
						shown++;
					}
				});
				group.hidden = !any;
			});
			var az = root.querySelector('.dcn-az');
			if (az) {
				az.hidden = !!(q || cat);
			}
			if (none) {
				none.hidden = shown > 0;
			}
		}
		if (input) {
			input.addEventListener('input', apply);
		}
		root.querySelectorAll('.dcn-pill').forEach(function (pill) {
			pill.addEventListener('click', function () {
				cat = pill.getAttribute('data-cat');
				root.querySelectorAll('.dcn-pill').forEach(function (p) {
					p.classList.toggle('is-active', p === pill);
					p.setAttribute('aria-pressed', p === pill ? 'true' : 'false');
				});
				apply();
			});
		});
	});

	// Mobile menu.
	document.addEventListener('click', function (event) {
		var toggle = event.target.closest('.dcn-header__toggle');
		if (!toggle) {
			return;
		}
		var nav = document.getElementById(toggle.getAttribute('aria-controls'));
		if (!nav) {
			return;
		}
		var open = nav.classList.toggle('is-open');
		toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
	});

	// "Did it work?" votes - one per offer per browser.
	function voted(id) {
		try {
			return window.localStorage.getItem('dcn_vote_' + id);
		} catch (e) {
			return null;
		}
	}
	function rememberVote(id, vote) {
		try {
			window.localStorage.setItem('dcn_vote_' + id, vote);
		} catch (e) {}
	}
	function lockVote(box, vote) {
		box.querySelectorAll('.dcn-vote__btn').forEach(function (b) {
			b.disabled = true;
			b.classList.toggle('is-picked', b.getAttribute('data-vote') === vote);
		});
		var q = box.querySelector('.dcn-vote__q');
		if (q) {
			q.textContent = 'Thanks for your feedback!';
			q.className = 'dcn-vote__q dcn-vote__thanks';
		}
	}
	document.querySelectorAll('.dcn-vote').forEach(function (box) {
		var previous = voted(box.getAttribute('data-id'));
		if (previous) {
			lockVote(box, previous);
		}
	});
	document.addEventListener('click', function (event) {
		var button = event.target.closest('.dcn-vote__btn');
		if (!button || button.disabled) {
			return;
		}
		var box = button.closest('.dcn-vote');
		var id = box.getAttribute('data-id');
		var vote = button.getAttribute('data-vote');
		lockVote(box, vote);
		rememberVote(id, vote);
		if (window.dcnVote && window.fetch) {
			fetch(window.dcnVote.url, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({ id: parseInt(id, 10), vote: vote }),
				credentials: 'omit'
			}).catch(function () {});
		}
	});

	// Event countdown.
	document.querySelectorAll('.dcn-countdown[data-target]').forEach(function (box) {
		var target = Date.parse(box.getAttribute('data-target'));
		if (isNaN(target)) {
			return;
		}
		var withSeconds = !!box.querySelector('[data-u="s"]');
		function tick() {
			var left = Math.max(0, target - Date.now());
			var d = Math.floor(left / 86400000);
			var h = Math.floor((left % 86400000) / 3600000);
			var m = Math.floor((left % 3600000) / 60000);
			var sec = Math.floor((left % 60000) / 1000);
			[['d', d], ['h', h], ['m', m], ['s', sec]].forEach(function (pair) {
				var el = box.querySelector('[data-u="' + pair[0] + '"]');
				if (el) {
					el.textContent = withSeconds && pair[0] !== 'd' && pair[1] < 10 ? '0' + pair[1] : pair[1];
				}
			});
		}
		tick();
		setInterval(tick, withSeconds ? 1000 : 30000);
	});
	// Popular stores: a row that moves slowly by itself. Stops while the visitor points at it,
	// touches it or uses the keyboard; never moves for people who turned off motion.
	document.querySelectorAll('[data-dcn-marquee]').forEach(function (box) {
		var track = box.querySelector('.dcn-marquee__track');
		var group = box.querySelector('.dcn-marquee__group');
		if (!track || !group) {
			return;
		}
		var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		if (reduce) {
			return;
		}
		var groupWidth = 0;
		function fill() {
			groupWidth = group.getBoundingClientRect().width;
			if (!groupWidth) {
				return;
			}
			// Enough copies to always cover the visible area while looping.
			while (track.getBoundingClientRect().width < box.clientWidth + groupWidth * 2) {
				var copy = group.cloneNode(true);
				copy.setAttribute('aria-hidden', 'true');
				copy.querySelectorAll('a, button').forEach(function (el) {
					el.setAttribute('tabindex', '-1');
				});
				track.appendChild(copy);
			}
		}
		fill();
		if (!groupWidth) {
			return;
		}
		var speed = 64; // pixels per second
		var pos = box.scrollLeft;
		var paused = false;
		var resumeTimer = null;
		var last = null;
		function pause() {
			paused = true;
			clearTimeout(resumeTimer);
		}
		function resumeSoon(delay) {
			clearTimeout(resumeTimer);
			resumeTimer = setTimeout(function () {
				pos = box.scrollLeft;
				paused = false;
			}, delay);
		}
		box.addEventListener('mouseenter', pause);
		box.addEventListener('mouseleave', function () { resumeSoon(400); });
		box.addEventListener('focusin', pause);
		box.addEventListener('focusout', function () { resumeSoon(400); });
		box.addEventListener('touchstart', pause, { passive: true });
		box.addEventListener('touchend', function () { resumeSoon(2500); }, { passive: true });
		box.addEventListener('wheel', function () { pause(); resumeSoon(2500); }, { passive: true });
		function step(now) {
			if (last === null) {
				last = now;
			}
			var dt = Math.min(64, now - last);
			last = now;
			if (!paused && !document.hidden) {
				pos += speed * dt / 1000;
				if (pos >= groupWidth) {
					pos -= groupWidth;
				}
				box.scrollLeft = pos;
			} else if (box.scrollLeft >= groupWidth * 2) {
				box.scrollLeft -= groupWidth;
			}
			window.requestAnimationFrame(step);
		}
		window.requestAnimationFrame(step);
		window.addEventListener('resize', function () {
			fill();
		});
	});
	// "Load more offers".
	// Height of the sticky header + red bar, so the sticky filter bars sit right under it.
	(function () {
		var part = document.querySelector('header.wp-block-template-part');
		if (!part || !part.querySelector('.dcn-site-header')) {
			return;
		}
		function set() {
			document.documentElement.style.setProperty('--dcn-sticky-h', Math.round(part.getBoundingClientRect().height) + 'px');
		}
		set();
		window.addEventListener('resize', set);
	})();

	// Live store suggestions under every store search box.
	(function () {
		var cfg = window.dcnSuggest;
		if (!cfg || !window.fetch) {
			return;
		}
		var boxes = document.querySelectorAll('#dcn-hs, #dcn-hero-s, .dcn-minibar__search input[type="search"]');
		var uid = 0;
		function esc(t) {
			var d = document.createElement('div');
			d.textContent = t == null ? '' : String(t);
			return d.innerHTML;
		}
		boxes.forEach(function (input) {
			var form = input.closest('form');
			if (!form) {
				return;
			}
			uid++;
			var listId = 'dcn-sug-' + uid;
			var list = document.createElement('div');
			list.className = 'dcn-suggest';
			list.id = listId;
			list.setAttribute('role', 'listbox');
			list.hidden = true;
			form.classList.add('dcn-suggest-host');
			form.appendChild(list);
			input.setAttribute('autocomplete', 'off');
			input.setAttribute('role', 'combobox');
			input.setAttribute('aria-autocomplete', 'list');
			input.setAttribute('aria-controls', listId);
			input.setAttribute('aria-expanded', 'false');
			var timer = null, active = -1, items = [], last = '', ctrl = null;
			function close() {
				list.hidden = true;
				input.setAttribute('aria-expanded', 'false');
				active = -1;
			}
			function mark(i) {
				items.forEach(function (el, k) {
					el.classList.toggle('is-active', k === i);
					el.setAttribute('aria-selected', k === i ? 'true' : 'false');
				});
				active = i;
				if (items[i]) {
					input.setAttribute('aria-activedescendant', items[i].id);
				}
			}
			function render(rows, q) {
				if (!rows.length) {
					list.innerHTML = '<div class="dcn-suggest__none">No store found for "' + esc(q) + '". <a href="' + esc(cfg.stores) + '">Browse all stores</a></div>';
				} else {
					list.innerHTML = rows.map(function (r, i) {
						var logo = r.l ? '<img src="' + esc(r.l) + '" alt="" loading="lazy">' : '<b style="background:' + esc(r.b || '#16a34a') + '">' + esc(r.n.charAt(0).toUpperCase()) + '</b>';
						return '<a class="dcn-suggest__item" role="option" id="' + listId + '-' + i + '" href="' + esc(r.u) + '"><span class="dcn-suggest__logo">' + logo + '</span><span class="dcn-suggest__name">' + esc(r.n) + '</span>' + (r.s ? '<span class="dcn-suggest__deal">' + esc(r.s) + '</span>' : '') + '</a>';
					}).join('') + '<a class="dcn-suggest__all" href="' + esc(cfg.all + encodeURIComponent(q)) + '">See all results for "' + esc(q) + '" &rarr;</a>';
				}
				items = Array.prototype.slice.call(list.querySelectorAll('.dcn-suggest__item'));
				list.hidden = false;
				input.setAttribute('aria-expanded', 'true');
				active = -1;
			}
			function lookup() {
				var q = input.value.trim();
				if (!q) {
					close();
					return;
				}
				if (q === last && !list.hidden) {
					return;
				}
				last = q;
				if (ctrl && ctrl.abort) {
					ctrl.abort();
				}
				ctrl = window.AbortController ? new AbortController() : null;
				fetch(cfg.url + (cfg.url.indexOf('?') > -1 ? '&' : '?') + 'q=' + encodeURIComponent(q), ctrl ? { signal: ctrl.signal } : {})
					.then(function (r) { return r.json(); })
					.then(function (rows) {
						if (input.value.trim() === q && Array.isArray(rows)) {
							render(rows, q);
						}
					})
					.catch(function () {});
			}
			input.addEventListener('input', function () {
				clearTimeout(timer);
				timer = setTimeout(lookup, 140);
			});
			input.addEventListener('focus', function () {
				if (input.value.trim()) {
					last = '';
					lookup();
				}
			});
			input.addEventListener('keydown', function (e) {
				if (list.hidden) {
					return;
				}
				if (e.key === 'ArrowDown') {
					e.preventDefault();
					mark(Math.min(items.length - 1, active + 1));
				} else if (e.key === 'ArrowUp') {
					e.preventDefault();
					mark(Math.max(0, active - 1));
				} else if (e.key === 'Enter' && items[active]) {
					e.preventDefault();
					trackSearchPick(items[active], items.length);
					window.location.href = items[active].href;
				} else if (e.key === 'Escape') {
					close();
				}
			});
			document.addEventListener('click', function (e) {
				if (!form.contains(e.target)) {
					close();
				}
			});
		});
	})();

	// Phones: a slim bar (logo, search, menu) slides in once the big header has scrolled away.
	(function () {
		var bar = document.querySelector('.dcn-minibar');
		var head = document.querySelector('.dcn-site-header') || document.querySelector('.dcn-header');
		if (!bar || !head) {
			return;
		}
		var mq = window.matchMedia('(max-width: 900px)');
		var shown = false;
		var focusables = bar.querySelectorAll('a, button, input');
		var menuBtn = bar.querySelector('.dcn-minibar__menu');
		function set(on) {
			if (on === shown) {
				return;
			}
			shown = on;
			bar.classList.toggle('is-on', on);
			bar.setAttribute('aria-hidden', on ? 'false' : 'true');
			focusables.forEach(function (el) {
				if (on) {
					el.removeAttribute('tabindex');
				} else {
					el.setAttribute('tabindex', '-1');
				}
			});
			if (!on) {
				bar.classList.remove('is-open');
				menuBtn.setAttribute('aria-expanded', 'false');
			}
		}
		function check() {
			var r = head.getBoundingClientRect();
			set(mq.matches && r.bottom < 0);
		}
		window.addEventListener('scroll', check, { passive: true });
		window.addEventListener('resize', check);
		menuBtn.addEventListener('click', function () {
			var open = !bar.classList.contains('is-open');
			bar.classList.toggle('is-open', open);
			menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
		});
		check();
	})();

	// Coupons / Deals pages: filter by category, sort, and show 24 at a time.
	document.querySelectorAll('[data-dcn-tools]').forEach(function (list) {
		var root = list.parentNode;
		var bar = root.querySelector('[data-dcn-ltools]');
		if (!bar) {
			return;
		}
		var per = parseInt(list.getAttribute('data-per'), 10) || 24;
		var cards = Array.prototype.slice.call(list.querySelectorAll(':scope > .dcn-card'));
		cards.forEach(function (card, i) {
			card.setAttribute('data-i', i);
		});
		var select = bar.querySelector('[data-sort-select]') || bar.querySelector('select');
		var regionSel = bar.querySelector('[data-region-select]');
		var region = '';
		var q = '';
		var count = bar.querySelector('.dcn-ltools__count');
		var none = root.querySelector('.dcn-ltools__none');
		var cat = '';
		var limit = per;
		var wrap = document.createElement('p');
		wrap.className = 'dcn-more-wrap';
		wrap.innerHTML = '<button type="button" class="dcn-btn dcn-btn--outline dcn-more">Load more offers (<span></span> more)</button>';
		list.parentNode.insertBefore(wrap, list.nextSibling);
		var sorters = {
			featured: function (a, b) { return a.getAttribute('data-i') - b.getAttribute('data-i'); },
			val: function (a, b) { return (b.getAttribute('data-val') - a.getAttribute('data-val')) || (a.getAttribute('data-i') - b.getAttribute('data-i')); },
			'new': function (a, b) { return (b.getAttribute('data-new') - a.getAttribute('data-new')) || (a.getAttribute('data-i') - b.getAttribute('data-i')); },
			exp: function (a, b) { var x = a.getAttribute('data-exp'), y = b.getAttribute('data-exp'); return x < y ? -1 : (x > y ? 1 : a.getAttribute('data-i') - b.getAttribute('data-i')); }
		};
		function render() {
			var sorted = cards.slice().sort(sorters[select.value] || sorters.featured);
			var match = 0;
			sorted.forEach(function (card) {
				list.appendChild(card);
				var ok = !cat || (' ' + (card.getAttribute('data-cats') || '') + ' ').indexOf(' ' + cat + ' ') !== -1;
				if (ok && region) {
					var reg = ' ' + (card.getAttribute('data-region') || '') + ' ';
					ok = reg === '  ' || reg.indexOf(' ' + region + ' ') !== -1 || ((region === 'de' || region === 'fr') && reg.indexOf(' eu ') !== -1);
				}
				if (ok && q) {
					var hay = card.getAttribute('data-q') || '';
					ok = q.split(/\s+/).every(function (w) { return hay.indexOf(w) !== -1; });
				}
				if (ok) {
					match++;
				}
				card.hidden = !ok;
				card.classList.toggle('dcn-later', ok && match > limit);
			});
			var shown = Math.min(match, limit);
			count.textContent = match ? 'Showing ' + shown + ' of ' + match : '';
			none.hidden = match > 0;
			wrap.hidden = match <= limit;
			wrap.querySelector('span').textContent = match - limit;
		}
		bar.querySelectorAll('.dcn-pill').forEach(function (pill) {
			pill.addEventListener('click', function () {
				cat = pill.getAttribute('data-cat');
				limit = per;
				bar.querySelectorAll('.dcn-pill').forEach(function (p) {
					p.classList.toggle('is-active', p === pill);
					p.setAttribute('aria-pressed', p === pill ? 'true' : 'false');
				});
				render();
			});
		});
		select.addEventListener('change', function () {
			limit = per;
			render();
		});
		if (regionSel) {
			regionSel.addEventListener('change', function () {
				region = regionSel.value;
				limit = per;
				render();
			});
		}
		var moreCats = bar.querySelector('[data-more-cats]');
		if (moreCats) {
			moreCats.addEventListener('click', function () {
				var open = !bar.classList.contains('is-cats-open');
				bar.classList.toggle('is-cats-open', open);
				moreCats.setAttribute('aria-expanded', open ? 'true' : 'false');
				moreCats.textContent = open ? 'Show less' : moreCats.getAttribute('data-label');
			});
			moreCats.setAttribute('data-label', moreCats.textContent);
		}
		var hs = document.querySelector('[data-dcn-hsearch]');
		if (hs) {
			var hin = hs.querySelector('input');
			hin.addEventListener('input', function () {
				q = hin.value.toLowerCase().trim();
				limit = per;
				render();
			});
			hs.addEventListener('submit', function (e) {
				e.preventDefault();
				var top = bar.getBoundingClientRect().top + window.pageYOffset - 90;
				window.scrollTo({ top: top, behavior: 'smooth' });
			});
		}
		wrap.querySelector('button').addEventListener('click', function () {
			var first = list.querySelector(':scope > .dcn-card.dcn-later:not([hidden])');
			limit += per;
			render();
			if (first) {
				var f = first.querySelector('a, button');
				if (f) {
					f.focus({ preventScroll: true });
				}
			}
		});
		var reset = root.querySelector('[data-cat-reset]');
		if (reset) {
			reset.addEventListener('click', function () {
				if (regionSel) {
					regionSel.value = '';
					region = '';
				}
				if (hs) {
					hs.querySelector('input').value = '';
					q = '';
				}
				bar.querySelector('.dcn-pill[data-cat=""]').click();
			});
		}
		render();
	});
	document.querySelectorAll('[data-dcn-more]').forEach(function (list) {
		var per = parseInt(list.getAttribute('data-dcn-more'), 10) || 24;
		var all = list.hasAttribute('data-dcn-more-all'); // 2.14.1 store pages: one click opens all the rest
		var cards = [];
		var wrap = list.parentNode.querySelector('.dcn-more-wrap');
		var button = wrap && wrap.querySelector('.dcn-more');
		var shown = per;
		// Hide by the current order (the country sort may move cards; it sends "dcn:reordered").
		var mark = function () {
			cards = Array.prototype.slice.call(list.querySelectorAll(':scope > .dcn-card'));
			cards.forEach(function (card, i) {
				card.classList.toggle('dcn-later', i >= shown);
			});
		};
		mark();
		list.addEventListener('dcn:reordered', function () {
			if (list.querySelector(':scope > .dcn-later')) {
				mark();
			}
		});
		// The All / Codes / Deals filter shows every matching offer.
		list.addEventListener('dcn:filtered', function () {
			shown = cards.length;
			mark();
			if (wrap && wrap.parentNode) {
				wrap.remove();
			}
		});
		if (!button) {
			return;
		}
		button.addEventListener('click', function () {
			var next = cards.slice(shown, all ? cards.length : shown + per);
			if (all) {
				shown = cards.length - per;
				button.setAttribute('aria-expanded', 'true');
			}
			next.forEach(function (card) {
				card.classList.remove('dcn-later');
			});
			if (next[0]) {
				var focusable = next[0].querySelector('a, button');
				if (focusable) {
					focusable.focus({ preventScroll: true });
				}
			}
			shown += per;
			var left = cards.length - shown;
			if (left <= 0) {
				wrap.remove();
			} else {
				(button.querySelector('.dcn-more__n') || button.querySelector('span')).textContent = left;
			}
		});
	});

	// Rating and "share a code" forms.
	function sendForm(form, url, extra) {
		var msg = form.querySelector('.dcn-form-msg');
		var submit = form.querySelector('[type="submit"]');
		var data = extra || {};
		Array.prototype.forEach.call(form.elements, function (field) {
			if (!field.name || field.type === 'submit') {
				return;
			}
			if ((field.type === 'radio' || field.type === 'checkbox') && !field.checked) {
				return;
			}
			data[field.name] = field.value;
		});
		submit.disabled = true;
		msg.textContent = 'Sending...';
		msg.className = 'dcn-form-msg';
		fetch(url, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify(data),
			credentials: 'omit'
		}).then(function (r) {
			return r.json().then(function (body) {
				return { ok: r.ok, body: body };
			});
		}).then(function (res) {
			msg.textContent = res.body.message || (res.ok ? 'Thank you!' : 'Sorry, please try again.');
			msg.className = 'dcn-form-msg ' + (res.ok ? 'is-ok' : 'is-error');
			if (res.ok) {
				form.reset();
				Array.prototype.forEach.call(form.querySelectorAll('input, textarea, button'), function (el) {
					el.disabled = true;
				});
			} else {
				submit.disabled = false;
			}
		}).catch(function () {
			msg.textContent = 'Sorry, please try again.';
			msg.className = 'dcn-form-msg is-error';
			submit.disabled = false;
		});
	}
	document.addEventListener('submit', function (event) {
		var form = event.target;
		if (!window.dcnForms || !form.matches || !form.matches('[data-dcn-review], [data-dcn-submit]')) {
			return;
		}
		event.preventDefault();
		if (form.hasAttribute('data-dcn-review')) {
			if (!form.querySelector('input[name="rating"]:checked')) {
				var m = form.querySelector('.dcn-form-msg');
				m.textContent = 'Please choose 1 to 5 stars.';
				m.className = 'dcn-form-msg is-error';
				return;
			}
			sendForm(form, window.dcnForms.review, { store: form.getAttribute('data-dcn-review') });
		} else {
			sendForm(form, window.dcnForms.submit, { store: form.getAttribute('data-dcn-submit') });
		}
	});
	// Newsletter sign-up.
	document.addEventListener('submit', function (event) {
		var form = event.target;
		if (!form.matches || !form.matches('[data-dcn-subscribe]') || !window.dcnSubscribe) {
			return;
		}
		event.preventDefault();
		var msg = form.querySelector('.dcn-form-msg');
		var email = form.querySelector('input[name="email"]');
		var consent = form.querySelector('input[name="consent"]');
		if (!email.value || email.value.indexOf('@') < 1) {
			msg.textContent = 'Please enter a valid email address.';
			msg.className = 'dcn-form-msg is-error';
			email.focus();
			return;
		}
		if (!consent.checked) {
			msg.textContent = 'Please tick the box to agree to receive our emails.';
			msg.className = 'dcn-form-msg is-error';
			consent.focus();
			return;
		}
		var button = form.querySelector('button[type="submit"]');
		button.disabled = true;
		msg.textContent = 'Sending...';
		msg.className = 'dcn-form-msg';
		fetch(window.dcnSubscribe, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			credentials: 'omit',
			body: JSON.stringify({
				email: email.value,
				consent: consent.checked ? 1 : 0,
				website: (form.querySelector('input[name="website"]') || {}).value || '',
				source: (form.querySelector('input[name="source"]') || {}).value || window.location.pathname
			})
		}).then(function (r) {
			return r.json().then(function (body) {
				return { ok: r.ok, body: body };
			});
		}).then(function (res) {
			msg.textContent = res.body.message || (res.ok ? 'Thank you!' : 'Sorry, please try again.');
			msg.className = 'dcn-form-msg ' + (res.ok ? 'is-ok' : 'is-error');
			if (res.ok) {
				form.classList.add('is-done');
				email.disabled = true;
				consent.disabled = true;
			} else {
				button.disabled = false;
			}
		}).catch(function () {
			msg.textContent = 'Sorry, please try again.';
			msg.className = 'dcn-form-msg is-error';
			button.disabled = false;
		});
	});

	// Sections appear gently as you scroll (not for people who turned off motion).
	(function () {
		var items = document.querySelectorAll('.dcn-anim');
		var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		if (!items.length) {
			return;
		}
		if (reduce || !('IntersectionObserver' in window)) {
			items.forEach(function (el) {
				el.classList.add('is-in');
			});
			return;
		}
		var io = new IntersectionObserver(function (entries) {
			entries.forEach(function (entry) {
				if (entry.isIntersecting) {
					entry.target.classList.add('is-in');
					io.unobserve(entry.target);
				}
			});
		}, { rootMargin: '0px 0px -8% 0px', threshold: 0.05 });
		items.forEach(function (el) {
			io.observe(el);
		});
		// Printing shows everything.
		window.addEventListener('beforeprint', function () {
			items.forEach(function (el) {
				el.classList.add('is-in');
			});
		});
	})();
	// 2.13: live figures count up once when they come into view (not for people who turned off motion).
	(function () {
		var nums = document.querySelectorAll('[data-dcn-count]');
		var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		if (!nums.length || reduce || !('IntersectionObserver' in window)) {
			return;
		}
		var run = function (el) {
			var end = parseInt(el.getAttribute('data-dcn-count'), 10) || 0;
			if (end < 2) {
				return;
			}
			var t0 = null;
			var step = function (t) {
				if (!t0) {
					t0 = t;
				}
				var p = Math.min(1, (t - t0) / 1100);
				el.textContent = Math.round(end * (1 - Math.pow(1 - p, 3)));
				if (p < 1) {
					window.requestAnimationFrame(step);
				}
			};
			el.textContent = '0';
			window.requestAnimationFrame(step);
		};
		var io = new IntersectionObserver(function (entries) {
			entries.forEach(function (entry) {
				if (entry.isIntersecting) {
					run(entry.target);
					io.unobserve(entry.target);
				}
			});
		}, { threshold: 0.4 });
		nums.forEach(function (el) {
			io.observe(el);
		});
	})();

	// 2.13: the visitor's country (header button, homepage line). It comes from the visitor's own choice, else from
	// Cloudflare (/cdn-cgi/trace), and is kept in this browser only. Lists put offers for that country and stores that
	// ship there first; nothing is hidden. Store pages say whether the store ships there (from its own website).
	(function () {
		var lists = document.querySelectorAll('[data-dcn-geo-sort]');
		var pickers = document.querySelectorAll('[data-cpick]');
		var bar = document.querySelector('[data-dcn-geo]');
		var notes = document.querySelectorAll('[data-dcn-shipnote]');
		if (!lists.length && !pickers.length && !bar && !notes.length) {
			return;
		}
		var EU = ['at', 'be', 'bg', 'hr', 'cy', 'cz', 'dk', 'ee', 'fi', 'fr', 'de', 'gr', 'hu', 'ie', 'it', 'lv', 'lt', 'lu', 'mt', 'nl', 'pl', 'pt', 'ro', 'sk', 'si', 'es', 'se'];
		var key = 'dcn_country';
		var barSelect = bar ? bar.querySelector('[data-geo-select]') : null;
		var codeFromIso = function (iso) {
			iso = (iso || '').toLowerCase();
			return iso === 'gb' ? 'uk' : iso;
		};
		var flag = function (code) {
			var iso = code === 'uk' ? 'gb' : code;
			if (!/^[a-z]{2}$/.test(iso)) {
				return '';
			}
			return String.fromCodePoint(0x1f1e6 + iso.charCodeAt(0) - 97, 0x1f1e6 + iso.charCodeAt(1) - 97);
		};
		var nameOf = function (code) {
			var opt = document.querySelector('[data-cpick] option[value="' + code + '"], [data-geo-select] option[value="' + code + '"]');
			if (opt) {
				return opt.textContent;
			}
			try {
				return new Intl.DisplayNames(['en'], { type: 'region' }).of((code === 'uk' ? 'gb' : code).toUpperCase());
			} catch (e) {
				return code.toUpperCase();
			}
		};
		var words = function (el, attr) {
			var v = (el.getAttribute(attr) || '').trim();
			return v ? v.split(/\s+/) : [];
		};
		// Offer: 3 = made for this country, 2 = works everywhere, 0 = for another country.
		var works = function (el, code) {
			var list = words(el, 'data-region');
			if (!list.length) {
				return 2;
			}
			if (list.indexOf(code) !== -1 || (list.indexOf('eu') !== -1 && EU.indexOf(code) !== -1)) {
				return 3;
			}
			return 0;
		};
		// Store: 'yes' (two sources on its website), 'likely' (one source), 'no' (its shipping page leaves it out), '' (not known).
		var ships = function (el, code) {
			if (words(el, 'data-ship').indexOf(code) !== -1) {
				return 'yes';
			}
			var no = words(el, 'data-ship-no');
			if (no.indexOf(code) !== -1 || (no.indexOf('*') !== -1 && words(el, 'data-ship-only').indexOf(code) === -1)) {
				return 'no';
			}
			var world = el.getAttribute('data-ship-world');
			if (world === '1') {
				return 'yes';
			}
			if (world === 'likely' || words(el, 'data-ship-one').indexOf(code) !== -1) {
				return 'likely';
			}
			return '';
		};
		var rank = function (el, code) {
			var w = works(el, code);
			if (!w) {
				return 0;
			}
			var s = ships(el, code);
			return (s === 'yes' ? 4 : s === 'no' ? 1 : 3) + (w === 3 ? 0.5 : 0);
		};
		lists.forEach(function (list) {
			Array.prototype.forEach.call(list.children, function (c, i) {
				c.setAttribute('data-geo-i', i);
			});
		});
		var apply = function (code) {
			lists.forEach(function (list) {
				if (list.hasAttribute('data-dcn-tools')) {
					return; // lists with their own sort / "Ships to" filter
				}
				var cards = Array.prototype.slice.call(list.children);
				cards.sort(function (a, b) {
					var d = code ? rank(b, code) - rank(a, code) : 0;
					return d || (+a.getAttribute('data-geo-i') - +b.getAttribute('data-geo-i'));
				});
				cards.forEach(function (c) {
					list.appendChild(c);
				});
				list.dispatchEvent(new CustomEvent('dcn:reordered'));
			});
			pickers.forEach(function (sel) {
				if (code && !sel.querySelector('option[value="' + code + '"]')) {
					var o = document.createElement('option');
					o.value = code;
					o.textContent = nameOf(code);
					sel.insertBefore(o, sel.options[1] || null);
				}
				sel.value = code || 'all';
				var box = sel.closest('.dcn-cpick');
				if (box) {
					var f = box.querySelector('[data-cpick-flag]');
					var c = box.querySelector('[data-cpick-code]');
					if (code && flag(code)) {
						f.textContent = flag(code);
					}
					c.textContent = code ? code.toUpperCase() : 'All';
					box.title = code ? 'Deals for ' + nameOf(code) + ' first - change' : 'Choose your country';
				}
			});
			if (bar) {
				var flagEl = bar.querySelector('[data-geo-flag]');
				var nameEl = bar.querySelector('[data-geo-name]');
				if (barSelect && code && !barSelect.querySelector('option[value="' + code + '"]')) {
					var o2 = document.createElement('option');
					o2.value = code;
					o2.textContent = nameOf(code);
					barSelect.insertBefore(o2, barSelect.options[1] || null);
				}
				if (barSelect) {
					barSelect.value = code || '';
				}
				flagEl.textContent = code ? flag(code) : '';
				nameEl.textContent = code ? nameOf(code) : 'all countries';
				bar.hidden = !code;
			}
			notes.forEach(function (n) {
				var s = code ? ships(n, code) : '';
				n.className = 'dcn-ship__you';
				if (!code || !s) {
					n.hidden = true;
					return;
				}
				var name = nameOf(code);
				// 2.13.5: no second line when the country is already in the "Ships to" list above.
				var other = '';
				if (n.parentElement) {
					n.parentElement.childNodes.forEach(function (c) {
						if (c !== n) {
							other += c.textContent || '';
						}
					});
				}
				if (s === 'yes' && other.indexOf(name) !== -1) {
					n.hidden = true;
					return;
				}
				if (s === 'yes') {
					n.textContent = '✓ Ships to ' + name;
					n.classList.add('dcn-ship__you--yes');
				} else if (s === 'likely') {
					n.textContent = 'Lists ' + name + ' on its website';
					n.classList.add('dcn-ship__you--maybe');
				} else {
					n.textContent = 'May not ship to ' + name;
					n.classList.add('dcn-ship__you--no');
				}
				n.hidden = false;
			});
		};
		var choose = function (value) {
			try {
				window.localStorage.setItem(key, value || 'all');
			} catch (e) {}
			apply(value === 'all' ? '' : value);
		};
		pickers.forEach(function (sel) {
			sel.addEventListener('change', function () {
				choose(sel.value);
			});
		});
		if (barSelect) {
			barSelect.addEventListener('change', function () {
				choose(barSelect.value || 'all');
			});
		}
		var saved = '';
		try {
			saved = window.localStorage.getItem(key) || '';
		} catch (e) {}
		if (saved) {
			apply(saved === 'all' ? '' : saved);
			return;
		}
		if (!window.fetch) {
			return;
		}
		window.fetch('/cdn-cgi/trace', { credentials: 'omit' }).then(function (r) {
			return r.ok ? r.text() : '';
		}).then(function (t) {
			var m = /(?:^|\n)loc=([A-Z]{2})/.exec(t || '');
			if (m && m[1] !== 'XX' && m[1] !== 'T1') {
				apply(codeFromIso(m[1]));
			}
		}).catch(function () {});
	})();
})();

/* 2.13.5: when a search box is too narrow for its hint (phones, small laptops), show a shorter hint instead of a cut-off one. */
(function () {
	var canvas = document.createElement('canvas');
	var ctx = canvas.getContext && canvas.getContext('2d');
	if (!ctx) {
		return;
	}
	var fit = function () {
		document.querySelectorAll('input[type="search"][placeholder], input[type="email"][placeholder]').forEach(function (i) {
			if (!i.dataset.ph) {
				i.dataset.ph = i.getAttribute('placeholder');
			}
			var full = i.dataset.ph;
			var cs = window.getComputedStyle(i);
			var room = i.clientWidth - parseFloat(cs.paddingLeft || 0) - parseFloat(cs.paddingRight || 0) - 14; // a little spare room: the hint can render slightly wider than measured
			if (room <= 0) {
				return;
			}
			ctx.font = cs.fontWeight + ' ' + cs.fontSize + ' ' + cs.fontFamily;
			var hint = full;
			if (ctx.measureText(hint).width > room) {
				hint = full.replace(/,?\s*e\.g\..*$/i, '').replace(/^Try:.*$/i, 'Search stores').replace(/\s+or products$/i, '').replace(/\s+address$/i, '');
			}
			if (ctx.measureText(hint).width > room) {
				hint = /mail/i.test(full) ? 'Email' : 'Search';
			}
			i.setAttribute('placeholder', hint);
		});
	};
	var t;
	window.addEventListener('resize', function () {
		clearTimeout(t);
		t = setTimeout(fit, 150);
	});
	if (document.fonts && document.fonts.ready) {
		document.fonts.ready.then(fit);
	}
	fit();
})();

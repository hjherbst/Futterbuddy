(function () {
	'use strict';

	const data = window.FutterbuddyData || {};
	const root = document.getElementById('fb-app');
	if (!root || !data.restUrl) {
		return;
	}

	const state = {
		foods: [],
		active: [],
		history: [],
		selectedFood: null,
		selectedPortion: null,
		disposeServingId: null,
		undoServingId: null,
		undoTimer: null,
		editingFoodId: null,
		pendingImageId: null,
		pendingImageUrl: null,
	};

	const els = {
		activeGrid: document.getElementById('fb-active-grid'),
		historyList: document.getElementById('fb-history-list'),
		historyTitle: document.getElementById('fb-history-title'),
		overlay: document.getElementById('fb-overlay'),
		panelFoods: document.getElementById('fb-panel-foods'),
		panelFoodForm: document.getElementById('fb-panel-food-form'),
		panelPick: document.getElementById('fb-panel-pick'),
		panelPut: document.getElementById('fb-panel-put'),
		sheetDispose: document.getElementById('fb-sheet-dispose'),
		snackbar: document.getElementById('fb-snackbar'),
		snackbarText: document.getElementById('fb-snackbar-text'),
		snackbarUndo: document.getElementById('fb-snackbar-undo'),
		foodsList: document.getElementById('fb-foods-list'),
		pickList: document.getElementById('fb-pick-list'),
		putDetail: document.getElementById('fb-put-detail'),
		putPortions: document.getElementById('fb-put-portions'),
		btnPutOut: document.getElementById('fb-btn-put-out'),
		disposeLevels: document.getElementById('fb-dispose-levels'),
		disposeName: document.getElementById('fb-dispose-food-name'),
		foodForm: document.getElementById('fb-food-form'),
		foodFormTitle: document.getElementById('fb-food-form-title'),
		foodStand: document.getElementById('fb-food-stand'),
		portionChecks: document.getElementById('fb-portion-checks'),
		photoPreview: document.getElementById('fb-photo-preview'),
		photoInput: document.getElementById('fb-food-photo'),
		foodImageId: document.getElementById('fb-food-image-id'),
		foodDelete: document.getElementById('fb-food-delete'),
	};

	const EATEN_LABELS = {
		none: 'Verschmäht',
		nibble: 'Angepickt',
		half: 'Zur Hälfte',
		all: 'Alles weg',
	};

	const BOWL_CLASS = {
		none: 'fb-bowl--full',
		nibble: 'fb-bowl--nibble',
		half: 'fb-bowl--half',
		all: 'fb-bowl--empty',
	};

	function api(path, options = {}) {
		const opts = Object.assign(
			{
				headers: {
					'X-WP-Nonce': data.nonce,
				},
				credentials: 'same-origin',
			},
			options
		);

		if (opts.body && !(opts.body instanceof FormData)) {
			opts.headers['Content-Type'] = 'application/json';
			opts.body = JSON.stringify(opts.body);
		}

		return fetch(data.restUrl + path, opts).then(async (res) => {
			const payload = await res.json().catch(() => ({}));
			if (!res.ok) {
				const message = payload.message || payload.code || 'Anfrage fehlgeschlagen';
				throw new Error(message);
			}
			return payload;
		});
	}

	function setOverlayOpen(isOpen) {
		document.body.classList.toggle('fb-overlay-open', !!isOpen);
	}

	function openPanel(panel) {
		closeAllOverlays();
		els.overlay.hidden = false;
		panel.hidden = false;
		panel.setAttribute('aria-hidden', 'false');
		setOverlayOpen(true);
	}

	function closeAllOverlays() {
		[
			els.panelFoods,
			els.panelFoodForm,
			els.panelPick,
			els.panelPut,
			els.sheetDispose,
		].forEach((panel) => {
			panel.hidden = true;
			panel.setAttribute('aria-hidden', 'true');
		});
		els.overlay.hidden = true;
		setOverlayOpen(false);
	}

	function parseMysqlDate(value) {
		if (!value) {
			return null;
		}
		// Treat WP local mysql datetime as local time.
		const normalized = String(value).replace(' ', 'T');
		const d = new Date(normalized);
		return Number.isNaN(d.getTime()) ? null : d;
	}

	function formatHistoryWhen(value) {
		const d = parseMysqlDate(value);
		if (!d) {
			return '';
		}
		const now = new Date();
		const startToday = new Date(now.getFullYear(), now.getMonth(), now.getDate());
		const startThat = new Date(d.getFullYear(), d.getMonth(), d.getDate());
		const dayDiff = Math.round((startToday - startThat) / 86400000);
		const time = d.toLocaleTimeString('de-DE', {
			hour: '2-digit',
			minute: '2-digit',
		});

		if (dayDiff === 0) {
			return 'heute, ' + time + ' Uhr';
		}
		if (dayDiff === 1) {
			return 'gestern, ' + time + ' Uhr';
		}
		const date = d.toLocaleDateString('de-DE', {
			day: '2-digit',
			month: '2-digit',
		});
		return date + ', ' + time + ' Uhr';
	}

	function progressForServing(serving) {
		const started = parseMysqlDate(serving.started_at);
		const maxMs = (serving.max_stand_minutes || 60) * 60 * 1000;
		if (!started || maxMs <= 0) {
			return { pct: 0, color: 'var(--fb-ok)' };
		}
		const elapsed = Date.now() - started.getTime();
		const pct = Math.max(0, Math.min(100, (elapsed / maxMs) * 100));
		let color = 'var(--fb-ok)';
		if (pct >= 100) {
			color = 'var(--fb-danger)';
		} else if (pct >= 70) {
			color = 'var(--fb-warn)';
		}
		return { pct, color };
	}

	function coverUrl(food) {
		return (food && (food.thumb_url || food.image_url)) || '';
	}

	function renderActive() {
		const grid = els.activeGrid;
		grid.innerHTML = '';

		if (!state.active.length) {
			grid.innerHTML = `<div class="fb-empty">${escapeHtml(data.i18n.emptyActive)}</div>`;
			return;
		}

		state.active.forEach((serving) => {
			const food = serving.food || {};
			const { pct, color } = progressForServing(serving);
			const btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'fb-tile';
			btn.style.setProperty('--fb-progress', pct + '%');
			btn.style.setProperty('--fb-ring-color', color);
			btn.dataset.servingId = String(serving.id);
			btn.innerHTML = `
				<div class="fb-tile__cover" style="background-image:url('${escapeAttr(coverUrl(food))}')"></div>
				<div class="fb-tile__title">
					${escapeHtml(food.name || 'Futter')}
					<span class="fb-tile__meta">${escapeHtml(serving.portion)}</span>
				</div>
			`;
			btn.addEventListener('click', () => openDispose(serving));
			grid.appendChild(btn);
		});
	}

	function renderHistory() {
		els.historyTitle.textContent = data.i18n.historyTitle;
		const list = els.historyList;
		list.innerHTML = '';

		if (!state.history.length) {
			list.innerHTML = `<div class="fb-empty">${escapeHtml(data.i18n.emptyHistory)}</div>`;
			return;
		}

		// Newest first from API; show oldest at bottom by keeping that order in a column flex.
		state.history.forEach((serving) => {
			const food = serving.food || {};
			const item = document.createElement('article');
			item.className = 'fb-history-item';
			item.innerHTML = `
				<div class="fb-history-item__thumb" style="background-image:url('${escapeAttr(coverUrl(food))}')"></div>
				<div>
					<div class="fb-history-item__title">${escapeHtml(food.name || 'Futter')}</div>
					<div class="fb-history-item__meta">Menge ${escapeHtml(serving.portion)} · entfernt ${escapeHtml(formatHistoryWhen(serving.ended_at))}</div>
				</div>
				<div class="fb-history-item__level">${escapeHtml(EATEN_LABELS[serving.eaten_level] || serving.eaten_level || '')}</div>
			`;
			list.appendChild(item);
		});
	}

	function renderFoodsList() {
		const list = els.foodsList;
		list.innerHTML = '';
		if (!state.foods.length) {
			list.innerHTML = `<div class="fb-empty">${escapeHtml(data.i18n.emptyFoods)}</div>`;
			return;
		}
		state.foods.forEach((food) => {
			const btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'fb-food-row';
			btn.innerHTML = `
				<div class="fb-food-row__thumb" style="background-image:url('${escapeAttr(coverUrl(food))}')"></div>
				<div>
					<div class="fb-food-row__title">${escapeHtml(food.name)}</div>
					<div class="fb-food-row__meta">${food.pack_grams} g · ${(food.portion_options || []).join(', ')}</div>
				</div>
			`;
			btn.addEventListener('click', () => openFoodForm(food));
			list.appendChild(btn);
		});
	}

	function renderPickList() {
		const list = els.pickList;
		list.innerHTML = '';
		if (!state.foods.length) {
			list.innerHTML = `<div class="fb-empty">${escapeHtml(data.i18n.emptyFoods)}</div>`;
			return;
		}
		state.foods.forEach((food) => {
			const btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'fb-tile';
			btn.style.setProperty('--fb-progress', '0%');
			btn.style.setProperty('--fb-ring-color', 'transparent');
			btn.innerHTML = `
				<div class="fb-tile__cover" style="background-image:url('${escapeAttr(coverUrl(food))}')"></div>
				<div class="fb-tile__title">${escapeHtml(food.name)}</div>
			`;
			btn.addEventListener('click', () => openPutPanel(food));
			list.appendChild(btn);
		});
	}

	function openPutPanel(food) {
		state.selectedFood = food;
		state.selectedPortion = null;
		els.putDetail.innerHTML = `
			<div class="fb-put-detail__image" style="background-image:url('${escapeAttr(coverUrl(food))}')"></div>
			<div class="fb-put-detail__body">
				<h3 class="fb-put-detail__title">${escapeHtml(food.name)}</h3>
				${food.note ? `<p class="fb-put-detail__note">${escapeHtml(food.note)}</p>` : ''}
				<p class="fb-put-detail__note">${food.pack_grams} g · max. ${food.max_stand_minutes} Min.</p>
			</div>
		`;
		els.putPortions.innerHTML = '';
		(food.portion_options || []).forEach((portion) => {
			const pill = document.createElement('button');
			pill.type = 'button';
			pill.className = 'fb-pill';
			pill.textContent = portion;
			pill.addEventListener('click', () => {
				state.selectedPortion = portion;
				els.putPortions.querySelectorAll('.fb-pill').forEach((el) => el.classList.remove('is-selected'));
				pill.classList.add('is-selected');
				els.btnPutOut.disabled = false;
			});
			els.putPortions.appendChild(pill);
		});
		els.btnPutOut.disabled = true;
		openPanel(els.panelPut);
	}

	function openDispose(serving) {
		state.disposeServingId = serving.id;
		els.disposeName.textContent = (serving.food && serving.food.name) || '';
		els.disposeLevels.innerHTML = '';
		(data.eatenLevels || []).forEach((level) => {
			const card = document.createElement('button');
			card.type = 'button';
			card.className = 'fb-dispose-card';
			card.innerHTML = `
				<div class="fb-bowl ${BOWL_CLASS[level.id] || ''}">
					<div class="fb-bowl__fill"></div>
					<div class="fb-bowl__base"></div>
				</div>
				<strong>${escapeHtml(level.label)}</strong>
				<span>${escapeHtml(level.hint)}</span>
			`;
			card.addEventListener('click', () => finishServing(serving.id, level.id));
			els.disposeLevels.appendChild(card);
		});
		els.overlay.hidden = false;
		els.sheetDispose.hidden = false;
		els.sheetDispose.setAttribute('aria-hidden', 'false');
		setOverlayOpen(true);
	}

	function showUndoSnackbar(servingId) {
		state.undoServingId = servingId;
		els.snackbarText.textContent = data.i18n.removed;
		els.snackbarUndo.textContent = data.i18n.undo;
		els.snackbar.hidden = false;
		if (state.undoTimer) {
			clearTimeout(state.undoTimer);
		}
		state.undoTimer = setTimeout(() => {
			hideSnackbar();
		}, 8000);
	}

	function hideSnackbar() {
		els.snackbar.hidden = true;
		state.undoServingId = null;
		if (state.undoTimer) {
			clearTimeout(state.undoTimer);
			state.undoTimer = null;
		}
	}

	async function finishServing(id, eatenLevel) {
		try {
			await api('/servings/' + id + '/finish', {
				method: 'POST',
				body: { eaten_level: eatenLevel },
			});
			closeAllOverlays();
			showUndoSnackbar(id);
			await refresh();
		} catch (err) {
			alert(err.message);
		}
	}

	async function undoServing() {
		if (!state.undoServingId) {
			return;
		}
		const id = state.undoServingId;
		hideSnackbar();
		try {
			await api('/servings/' + id + '/undo', { method: 'POST', body: {} });
			await refresh();
		} catch (err) {
			alert(err.message);
		}
	}

	function initFormControls() {
		els.foodStand.innerHTML = '';
		(data.standSteps || []).forEach((step) => {
			const opt = document.createElement('option');
			opt.value = String(step.value);
			opt.textContent = step.label;
			els.foodStand.appendChild(opt);
		});

		els.portionChecks.innerHTML = '';
		(data.portions || []).forEach((portion) => {
			const label = document.createElement('label');
			label.className = 'fb-check';
			label.innerHTML = `<input type="checkbox" name="portion_options" value="${escapeAttr(portion)}"> ${escapeHtml(portion)}`;
			els.portionChecks.appendChild(label);
		});
	}

	function openFoodForm(food) {
		state.editingFoodId = food ? food.id : null;
		els.foodFormTitle.textContent = food ? data.i18n.editFood : data.i18n.newFood;
		els.foodForm.reset();
		document.getElementById('fb-food-id').value = food ? String(food.id) : '';
		document.getElementById('fb-food-name').value = food ? food.name : '';
		document.getElementById('fb-food-grams').value = food ? food.pack_grams : '';
		els.foodStand.value = String(food ? food.max_stand_minutes : 60);
		document.getElementById('fb-food-note').value = food ? food.note || '' : '';
		els.foodImageId.value = food && food.image_attachment_id ? String(food.image_attachment_id) : '';
		state.pendingImageId = food && food.image_attachment_id ? food.image_attachment_id : null;
		state.pendingImageUrl = coverUrl(food);
		updatePhotoPreview(state.pendingImageUrl);

		els.portionChecks.querySelectorAll('input[type="checkbox"]').forEach((input) => {
			input.checked = !!(food && (food.portion_options || []).includes(input.value));
		});

		els.foodDelete.hidden = !food;
		openPanel(els.panelFoodForm);
	}

	function updatePhotoPreview(url) {
		if (url) {
			els.photoPreview.style.backgroundImage = `url('${escapeAttr(url)}')`;
			els.photoPreview.classList.add('is-visible');
		} else {
			els.photoPreview.style.backgroundImage = '';
			els.photoPreview.classList.remove('is-visible');
		}
	}

	async function uploadPhoto(file) {
		const form = new FormData();
		form.append('file', file);
		const result = await api('/media', {
			method: 'POST',
			body: form,
		});
		state.pendingImageId = result.id;
		state.pendingImageUrl = result.thumb_url || result.url;
		els.foodImageId.value = String(result.id);
		updatePhotoPreview(state.pendingImageUrl);
	}

	async function saveFood(event) {
		event.preventDefault();
		const portions = Array.from(
			els.portionChecks.querySelectorAll('input[type="checkbox"]:checked')
		).map((el) => el.value);

		const payload = {
			name: document.getElementById('fb-food-name').value.trim(),
			pack_grams: Number(document.getElementById('fb-food-grams').value),
			max_stand_minutes: Number(els.foodStand.value),
			note: document.getElementById('fb-food-note').value.trim(),
			portion_options: portions,
			image_attachment_id: state.pendingImageId || null,
		};

		try {
			if (state.editingFoodId) {
				await api('/foods/' + state.editingFoodId, {
					method: 'PUT',
					body: payload,
				});
			} else {
				await api('/foods', {
					method: 'POST',
					body: payload,
				});
			}
			await loadFoods();
			openPanel(els.panelFoods);
			renderFoodsList();
		} catch (err) {
			alert(err.message);
		}
	}

	async function deleteFood() {
		if (!state.editingFoodId) {
			return;
		}
		if (!window.confirm('Futter wirklich löschen?')) {
			return;
		}
		try {
			await api('/foods/' + state.editingFoodId, { method: 'DELETE' });
			await loadFoods();
			openPanel(els.panelFoods);
			renderFoodsList();
		} catch (err) {
			alert(err.message);
		}
	}

	async function putOutFood() {
		if (!state.selectedFood || !state.selectedPortion) {
			return;
		}
		try {
			await api('/servings', {
				method: 'POST',
				body: {
					food_id: state.selectedFood.id,
					portion: state.selectedPortion,
				},
			});
			closeAllOverlays();
			await refresh();
		} catch (err) {
			alert(err.message);
		}
	}

	async function loadFoods() {
		state.foods = await api('/foods');
	}

	async function loadServings() {
		const result = await api('/servings?hours=48');
		state.active = result.active || [];
		state.history = result.history || [];
	}

	async function refresh() {
		await loadServings();
		renderActive();
		renderHistory();
	}

	function escapeHtml(str) {
		return String(str || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function escapeAttr(str) {
		return escapeHtml(str).replace(/'/g, '&#39;');
	}

	function bindEvents() {
		document.getElementById('fb-btn-settings').addEventListener('click', async () => {
			await loadFoods();
			renderFoodsList();
			openPanel(els.panelFoods);
		});

		document.getElementById('fb-btn-add').addEventListener('click', async () => {
			await loadFoods();
			renderPickList();
			openPanel(els.panelPick);
		});

		document.getElementById('fb-btn-new-food').addEventListener('click', () => openFoodForm(null));
		document.getElementById('fb-food-form-back').addEventListener('click', () => {
			openPanel(els.panelFoods);
			renderFoodsList();
		});
		document.getElementById('fb-put-back').addEventListener('click', () => {
			openPanel(els.panelPick);
		});

		root.querySelectorAll('[data-close]').forEach((btn) => {
			btn.addEventListener('click', closeAllOverlays);
		});
		els.overlay.addEventListener('click', closeAllOverlays);

		els.foodForm.addEventListener('submit', saveFood);
		els.foodDelete.addEventListener('click', deleteFood);
		els.btnPutOut.addEventListener('click', putOutFood);
		els.snackbarUndo.addEventListener('click', undoServing);

		els.photoInput.addEventListener('change', async () => {
			const file = els.photoInput.files && els.photoInput.files[0];
			if (!file) {
				return;
			}
			try {
				await uploadPhoto(file);
			} catch (err) {
				alert(err.message);
			} finally {
				els.photoInput.value = '';
			}
		});
	}

	async function boot() {
		initFormControls();
		bindEvents();
		try {
			await Promise.all([loadFoods(), refresh()]);
		} catch (err) {
			els.activeGrid.innerHTML = `<div class="fb-empty">${escapeHtml(err.message)}</div>`;
		}
		setInterval(() => {
			if (state.active.length) {
				renderActive();
			}
		}, 30000);
	}

	boot();
})();

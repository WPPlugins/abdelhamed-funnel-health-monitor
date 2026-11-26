/* Abdelhamed Funnel Health Monitor Admin Controller JS */
(function () {
	'use strict';

	const cfg = window.AFHM_ADMIN || {};

	function toast(msg, type = 'success') {
		const area = document.getElementById('afhm-toast-area');
		if (!area) return;
		const el = document.createElement('div');
		el.className = 'afhm-toast afhm-toast-' + type;
		el.textContent = msg;
		area.appendChild(el);
		setTimeout(() => el.remove(), 4500);
	}

	async function postAjax(action, data = {}) {
		const fd = new FormData();
		fd.append('action', action);
		fd.append('nonce', cfg.nonce || '');
		Object.keys(data).forEach((k) => fd.append(k, data[k]));

		const res = await fetch(cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
		return res.json();
	}

	// Parse form inputs including nested bracket names like alerts[whatsapp][driver] and list arrays alerts[routing][critical][].
	function serializeNestedForm(form) {
		const out = {};
		const elements = form.querySelectorAll('input[name], select[name], textarea[name]');
		elements.forEach((el) => {
			if (el.disabled) return;
			const isList = el.name.endsWith('[]');
			const cleanName = isList ? el.name.slice(0, -2) : el.name;
			const keys = cleanName.replace(/\]/g, '').split('[');
			let ref = out;
			for (let i = 0; i < keys.length - 1; i++) {
				if (typeof ref[keys[i]] !== 'object' || ref[keys[i]] === null) {
					ref[keys[i]] = {};
				}
				ref = ref[keys[i]];
			}
			const leaf = keys[keys.length - 1];
			if (isList) {
				if (!Array.isArray(ref[leaf])) ref[leaf] = [];
				if (el.type !== 'checkbox' || el.checked) {
					ref[leaf].push(el.value);
				}
				return;
			}
			let val;
			if (el.type === 'checkbox') {
				val = !!el.checked;
			} else if (el.type === 'number') {
				val = el.value === '' ? 0 : Number(el.value);
			} else {
				val = el.value;
			}
			ref[leaf] = val;
		});
		return out;
	}

	// Full Funnel Scan button.
	const fullScanBtn = document.getElementById('afhm-btn-full-scan');
	if (fullScanBtn) {
		fullScanBtn.addEventListener('click', async () => {
			const orig = fullScanBtn.innerHTML;
			fullScanBtn.disabled = true;
			fullScanBtn.textContent = cfg.i18n?.running || 'Running...';
			try {
				const json = await postAjax('afhm_run_full_scan');
				if (json.success) {
					const banner = document.getElementById('afhm-scan-banner');
					if (banner) {
						let html = '<strong>⚡ Scan Results (Health: ' + (json.data.health?.score ?? '--') + '/100)</strong><ul class="afhm-scan-list">';
						Object.entries(json.data.results || {}).forEach(([k, v]) => {
							const st = (v.status || 'ok').toUpperCase();
							html += '<li><span class="afhm-status-pill afhm-st-' + (v.status || 'pass') + '">' + st + '</span> <code>' + k + '</code> — ' + (v.summary || '') + '</li>';
						});
						html += '</ul>';
						banner.innerHTML = html;
						banner.style.display = 'block';
					}
					toast('Full funnel scan completed!');
				} else {
					toast(json.data?.message || cfg.i18n?.error, 'error');
				}
			} catch (e) {
				toast(cfg.i18n?.error || 'Request failed', 'error');
			} finally {
				fullScanBtn.disabled = false;
				fullScanBtn.innerHTML = orig;
			}
		});
	}

	// Quick Diagnostic & Test Alert buttons.
	document.querySelectorAll('[data-afhm-action]').forEach((btn) => {
		btn.addEventListener('click', async () => {
			const act = btn.getAttribute('data-afhm-action');
			const orig = btn.innerHTML;
			btn.disabled = true;
			btn.textContent = cfg.i18n?.running || 'Running...';
			try {
				let res;
				if (act === 'ghost_checkout') {
					res = await postAjax('afhm_run_ghost_checkout');
					toast(res.data?.summary || 'Ghost checkout test done', res.data?.status === 'fail' ? 'error' : 'success');
				} else if (act === 'cache_check') {
					res = await postAjax('afhm_run_cache_check');
					toast(res.data?.summary || 'Cache check done', res.data?.status === 'fail' ? 'error' : 'success');
				} else if (act === 'test_alert') {
					const ch = btn.getAttribute('data-channel') || 'all';
					res = await postAjax('afhm_send_test_alert', { channel: ch });
					const entries = Object.entries(res.data?.results || {});
					if (!entries.length) {
						toast('No enabled/configured channels matched.', 'error');
					} else {
						const okCount = entries.filter(([, r]) => r.ok).length;
						toast((cfg.i18n?.testSent || 'Test sent') + ' (' + okCount + '/' + entries.length + ' OK)', okCount > 0 ? 'success' : 'error');
					}
				}
			} catch (e) {
				toast(cfg.i18n?.error || 'Error', 'error');
			} finally {
				btn.disabled = false;
				btn.innerHTML = orig;
			}
		});
	});

	// Incident Row Actions (Acknowledge / Mute / Resolve / Delete).
	document.querySelectorAll('[data-inc-do]').forEach((btn) => {
		btn.addEventListener('click', async () => {
			const id = btn.getAttribute('data-id');
			const actionDo = btn.getAttribute('data-inc-do');
			btn.disabled = true;
			try {
				const res = await postAjax('afhm_incident_action', { id, do: actionDo });
				if (res.success) {
					toast('Incident updated (' + actionDo + ').');
					setTimeout(() => location.reload(), 650);
				} else {
					toast(res.data?.message || 'Error', 'error');
					btn.disabled = false;
				}
			} catch (e) {
				toast('Error', 'error');
				btn.disabled = false;
			}
		});
	});

	// 1-Click Failed Email Resend.
	document.querySelectorAll('[data-resend-email]').forEach((btn) => {
		btn.addEventListener('click', async () => {
			const id = btn.getAttribute('data-resend-email');
			btn.disabled = true;
			try {
				const res = await postAjax('afhm_resend_email', { id });
				toast(res.data?.message || (res.success ? 'Resent!' : 'Failed'), res.success ? 'success' : 'error');
				if (res.success) setTimeout(() => location.reload(), 800);
			} finally {
				btn.disabled = false;
			}
		});
	});

	// Settings forms save via AJAX.
	document.querySelectorAll('.afhm-settings-form').forEach((form) => {
		form.addEventListener('submit', async (e) => {
			e.preventDefault();
			const payload = serializeNestedForm(form);
			const btn = form.querySelector('button[type="submit"]');
			if (btn) btn.disabled = true;
			try {
				const res = await postAjax('afhm_save_settings', { payload: JSON.stringify(payload) });
				toast(res.data?.message || cfg.i18n?.saved, res.success ? 'success' : 'error');
				if (res.success && payload.general) {
					setTimeout(() => location.reload(), 600);
				}
			} catch (err) {
				toast(cfg.i18n?.error || 'Error saving', 'error');
			} finally {
				if (btn) btn.disabled = false;
			}
		});
	});

	// White-Label form save.
	const wlForm = document.getElementById('afhm-whitelabel-form');
	if (wlForm) {
		wlForm.addEventListener('submit', async (e) => {
			e.preventDefault();
			const payload = serializeNestedForm(wlForm);
			const res = await postAjax('afhm_save_whitelabel', { payload: JSON.stringify(payload) });
			toast(res.data?.message || 'Saved', res.success ? 'success' : 'error');
			if (res.success) setTimeout(() => location.reload(), 700);
		});
	}

	// License form activate / deactivate.
	const licForm = document.getElementById('afhm-license-form');
	if (licForm) {
		licForm.addEventListener('submit', async (e) => {
			e.preventDefault();
			const payload = serializeNestedForm(licForm);
			const res = await postAjax('afhm_license_action', {
				do: 'activate',
				license_key: payload.license_key || '',
				provider: payload.provider || 'custom_api',
				api_url: payload.api_url || '',
			});
			toast(res.data?.message || 'Updated', res.success ? 'success' : 'error');
		});
	}
	const deactBtn = document.getElementById('afhm-btn-deactivate-license');
	if (deactBtn) {
		deactBtn.addEventListener('click', async () => {
			const res = await postAjax('afhm_license_action', { do: 'deactivate' });
			toast(res.data?.message || 'Deactivated');
			setTimeout(() => location.reload(), 700);
		});
	}

	// Import Settings JSON.
	const importBtn = document.getElementById('afhm-btn-import-json');
	if (importBtn) {
		importBtn.addEventListener('click', async () => {
			const txt = (document.getElementById('afhm-import-json')?.value || '').trim();
			if (!txt) return toast('Paste exported JSON first.', 'error');
			const res = await postAjax('afhm_import_settings', { json: txt });
			toast(res.data?.message || 'Imported', res.success ? 'success' : 'error');
			if (res.success) setTimeout(() => location.reload(), 700);
		});
	}

	// Email 7-Day SLA Report Now.
	const emailRepBtn = document.getElementById('afhm-btn-email-report');
	if (emailRepBtn) {
		emailRepBtn.addEventListener('click', async () => {
			emailRepBtn.disabled = true;
			try {
				const res = await postAjax('afhm_send_report_now', { days: 7 });
				toast(res.data?.message || 'Sent', res.success ? 'success' : 'error');
			} finally {
				emailRepBtn.disabled = false;
			}
		});
	}

	// Purge Logs buttons.
	document.querySelectorAll('[data-purge-scope]').forEach((btn) => {
		btn.addEventListener('click', async () => {
			if (!window.confirm(cfg.i18n?.confirmPurge || 'Clean logs?')) return;
			const res = await postAjax('afhm_purge_logs', { scope: btn.getAttribute('data-purge-scope') });
			toast(res.data?.message || 'Cleaned', res.success ? 'success' : 'error');
		});
	});

	// Zero-Dependency Canvas 24h Chart (Conversions vs Errors).
	const canvas = document.getElementById('afhm-timeline-chart');
	if (canvas && canvas.getContext) {
		try {
			const series = JSON.parse(canvas.getAttribute('data-series') || '[]');
			const ctx = canvas.getContext('2d');
			const w = (canvas.width = canvas.parentElement.clientWidth - 40);
			const h = (canvas.height = 210);
			ctx.clearRect(0, 0, w, h);

			if (!series.length) {
				ctx.fillStyle = '#94a3b8';
				ctx.font = '13px sans-serif';
				ctx.textAlign = 'center';
				ctx.fillText('Hourly funnel telemetry populates automatically as visitors browse your store.', w / 2, h / 2);
			} else {
				const pad = 28;
				const maxVal = Math.max(
					5,
					...series.map((r) => Math.max(Number(r.orders_completed || 0) + Number(r.leads_submitted || 0), Number(r.js_errors || 0) + Number(r.orders_failed || 0)))
				);
				const stepX = (w - pad * 2) / Math.max(1, series.length);

				// Horizontal guide lines.
				ctx.strokeStyle = 'rgba(148,163,184,0.22)';
				for (let g = 0; g <= 3; g++) {
					const y = pad + ((h - pad * 2) * g) / 3;
					ctx.beginPath();
					ctx.moveTo(pad, y);
					ctx.lineTo(w - pad, y);
					ctx.stroke();
				}

				series.forEach((row, idx) => {
					const x = pad + idx * stepX;
					const conv = Number(row.orders_completed || 0) + Number(row.leads_submitted || 0);
					const errs = Number(row.js_errors || 0) + Number(row.orders_failed || 0);
					const bw = Math.max(4, stepX * 0.34);

					const convH = (conv / maxVal) * (h - pad * 2);
					ctx.fillStyle = '#10b981';
					ctx.fillRect(x + 2, h - pad - convH, bw, convH);

					const errH = (errs / maxVal) * (h - pad * 2);
					ctx.fillStyle = '#ef4444';
					ctx.fillRect(x + bw + 4, h - pad - errH, bw, errH);
				});

				// Legend (explicit LTR alignment so canvas text never overlaps in Arabic RTL mode).
				ctx.save();
				ctx.direction = 'ltr';
				ctx.textAlign = 'left';
				ctx.font = '11px sans-serif';
				ctx.fillStyle = '#10b981';
				ctx.fillRect(pad, 8, 10, 10);
				ctx.fillStyle = '#64748b';
				ctx.fillText('Orders + Leads', pad + 15, 17);
				ctx.fillStyle = '#ef4444';
				ctx.fillRect(pad + 125, 8, 10, 10);
				ctx.fillStyle = '#64748b';
				ctx.fillText('JS / Payment Errors', pad + 140, 17);
				ctx.restore();
			}
		} catch (e) {
			// Ignore chart draw errors.
		}
	}
})();

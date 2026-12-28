/* =========================================================================
   DBMaster Studio — Inti Aplikasi
   API client, modal, notifikasi, router, autentikasi, koneksi database
   ========================================================================= */
'use strict';

/* ------------------------------ Utilitas ------------------------------ */

const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

/** Elemen HTML teks (aman dari XSS — konten selalu textContent). */
function h(tag, attrs = {}, ...children) {
  const node = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs || {})) {
    if (v === null || v === undefined || v === false) continue;
    if (k === 'class') node.className = v;
    else if (k === 'html') node.innerHTML = v; // HANYA untuk markup statis tepercaya
    else if (k === 'text') node.textContent = v;
    else if (k === 'dataset') Object.assign(node.dataset, v);
    else if (k === 'style' && typeof v === 'object') Object.assign(node.style, v);
    else if (k.startsWith('on') && typeof v === 'function') node.addEventListener(k.slice(2), v);
    else if (v === true) node.setAttribute(k, '');
    else node.setAttribute(k, String(v));
  }
  for (const child of children.flat(Infinity)) {
    if (child === null || child === undefined || child === false) continue;
    node.append(child.nodeType ? child : document.createTextNode(String(child)));
  }
  return node;
}

const ICONS = {
  check: '<svg viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></svg>',
  x: '<svg viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>',
  alert: '<svg viewBox="0 0 24 24"><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/></svg>',
  info: '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 16v-4M12 8h.01"/></svg>',
  help: '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3M12 17h.01"/></svg>',
  db: '<svg viewBox="0 0 24 24"><ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5"/><path d="M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/></svg>',
  table: '<svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 10v10"/></svg>',
  trash: '<svg viewBox="0 0 24 24"><path d="M3 6h18M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>',
  plus: '<svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>',
  edit: '<svg viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>',
  play: '<svg viewBox="0 0 24 24"><path d="m5 3 14 9-14 9V3z"/></svg>',
  download: '<svg viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5M12 15V3"/></svg>',
  upload: '<svg viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 8 5-5 5 5M12 3v12"/></svg>',
  refresh: '<svg viewBox="0 0 24 24"><path d="M21 12a9 9 0 1 1-2.6-6.4"/><path d="M21 3v6h-6"/></svg>',
  search: '<svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>',
  copy: '<svg viewBox="0 0 24 24"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>',
  eye: '<svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>',
  key: '<svg viewBox="0 0 24 24"><circle cx="7.5" cy="15.5" r="4.5"/><path d="m10.7 12.3 8.3-8.3M17 6l3 3M14 9l3 3"/></svg>',
  shield: '<svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
  server: '<svg viewBox="0 0 24 24"><rect x="2" y="3" width="20" height="7" rx="2"/><rect x="2" y="14" width="20" height="7" rx="2"/><path d="M6 6.5h.01M6 17.5h.01"/></svg>',
  clock: '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
  zap: '<svg viewBox="0 0 24 24"><path d="M13 2 3 14h8l-1 8 10-12h-8l1-8z"/></svg>',
  cpu: '<svg viewBox="0 0 24 24"><rect x="5" y="5" width="14" height="14" rx="2"/><rect x="9" y="9" width="6" height="6"/><path d="M9 2v3M15 2v3M9 19v3M15 19v3M2 9h3M2 15h3M19 9h3M19 15h3"/></svg>',
  layers: '<svg viewBox="0 0 24 24"><path d="m12 2 9 5-9 5-9-5 9-5z"/><path d="m3 12 9 5 9-5M3 17l9 5 9-5"/></svg>',
  file: '<svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg>',
  users: '<svg viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/></svg>',
  lock: '<svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
  chevronRight: '<svg viewBox="0 0 24 24"><path d="m9 18 6-6-6-6"/></svg>',
  filter: '<svg viewBox="0 0 24 24"><path d="M22 3H2l8 9.5V19l4 2v-8.5L22 3z"/></svg>',
  save: '<svg viewBox="0 0 24 24"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><path d="M17 21v-8H7v8M7 3v5h8"/></svg>',
  menu: '<svg viewBox="0 0 24 24"><path d="M3 6h18M3 12h18M3 18h18"/></svg>',
};

function fmtBytes(bytes, digits = 1) {
  const n = Number(bytes) || 0;
  if (n === 0) return '0 B';
  const units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
  const i = Math.min(Math.floor(Math.log(Math.abs(n)) / Math.log(1024)), units.length - 1);
  return `${(n / Math.pow(1024, i)).toFixed(i === 0 ? 0 : digits)} ${units[i]}`;
}

function fmtNum(n) {
  const v = Number(n);
  if (!isFinite(v)) return String(n ?? '—');
  return v.toLocaleString('id-ID');
}

function fmtDuration(sec) {
  const s = Number(sec) || 0;
  const d = Math.floor(s / 86400);
  const hh = Math.floor((s % 86400) / 3600);
  const mm = Math.floor((s % 3600) / 60);
  const ss = Math.floor(s % 60);
  if (d > 0) return `${d}h ${hh}m`;
  if (hh > 0) return `${hh}j ${mm}m`;
  if (mm > 0) return `${mm}m ${ss}d`;
  return `${ss}d`;
}

function fmtDate(v) {
  if (!v) return '—';
  const d = new Date(String(v).replace(' ', 'T'));
  if (isNaN(d)) return String(v);
  const pad = (x) => String(x).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
}

function debounce(fn, ms = 300) {
  let t;
  return (...args) => {
    clearTimeout(t);
    t = setTimeout(() => fn(...args), ms);
  };
}

function copyText(text) {
  if (navigator.clipboard && window.isSecureContext) {
    return navigator.clipboard.writeText(text);
  }
  const ta = h('textarea', { style: { position: 'fixed', opacity: '0' } });
  ta.value = text;
  document.body.append(ta);
  ta.select();
  try { document.execCommand('copy'); } catch (e) { /* abaikan */ }
  ta.remove();
  return Promise.resolve();
}

/* ------------------------------ State -------------------------------- */

const state = {
  needsSetup: false,
  loggedIn: false,
  user: null,
  csrf: '',
  connected: false,
  connInfo: null,
  databases: [],
  currentDb: '',
  theme: 'dark',
  view: 'dashboard',
  params: {},
  idleTimeout: 7200,
};

/* ------------------------------ API ---------------------------------- */

let requestCount = 0;

function showProgress() {
  if (requestCount === 0) $('#globalProgress').hidden = false;
  requestCount++;
}
function hideProgress() {
  requestCount = Math.max(0, requestCount - 1);
  if (requestCount === 0) $('#globalProgress').hidden = true;
}

class ApiError extends Error {
  constructor(message, status = 0, payload = {}) {
    super(message);
    this.status = status;
    this.payload = payload;
  }
}

async function api(action, args = {}, opts = {}) {
  showProgress();
  try {
    const res = await fetch(`api.php?action=${encodeURIComponent(action)}`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': state.csrf,
      },
      body: JSON.stringify({ action, ...args }),
      credentials: 'same-origin',
      cache: 'no-store',
    });

    let body = null;
    try { body = await res.json(); } catch (e) { /* bukan JSON */ }

    if (!res.ok || !body || body.ok === false) {
      const msg = body && body.error ? body.error : `Permintaan gagal (HTTP ${res.status})`;
      const err = new ApiError(msg, res.status, body || {});
      if (res.status === 401 && !opts.silent401) {
        handleSessionExpired();
      }
      throw err;
    }
    if (body.message && opts.toast) toast('success', '', body.message);
    return body.data;
  } catch (e) {
    if (e instanceof ApiError) throw e;
    throw new ApiError('Tidak dapat terhubung ke server aplikasi. Periksa koneksi Anda.', 0);
  } finally {
    hideProgress();
  }
}

function handleSessionExpired() {
  if (state.loggedIn) {
    state.loggedIn = false;
    state.connected = false;
    toast('warning', 'Sesi berakhir', 'Silakan masuk kembali untuk melanjutkan.');
    showAuth('login');
  }
}

/* ------------------------------ Toast --------------------------------- */

const TOAST_ICONS = { success: ICONS.check, error: ICONS.alert, warning: ICONS.alert, info: ICONS.info };

function toast(type, title, message, duration) {
  const stack = $('#toastStack');
  const el = h('div', { class: `toast ${type}`, role: 'status' });
  el.append(h('span', { class: 'toast-ic', html: TOAST_ICONS[type] || ICONS.info }));
  const content = h('div', { class: 'toast-content' });
  if (title) content.append(h('div', { class: 'toast-title', text: title }));
  if (message) content.append(h('div', { class: 'toast-msg', text: String(message) }));
  el.append(content);
  const close = h('button', { class: 'toast-close', type: 'button', 'aria-label': 'Tutup', html: ICONS.x });
  const dismiss = () => {
    if (!el.isConnected) return;
    el.classList.add('leaving');
    setTimeout(() => el.remove(), 240);
  };
  close.addEventListener('click', dismiss);
  el.append(close);
  stack.append(el);

  const ms = duration ?? (type === 'error' ? 7000 : type === 'warning' ? 6000 : 3800);
  el.style.setProperty('--dur', `${ms}ms`);
  el.style.setProperty('animation-duration', `${ms}ms`);
  setTimeout(dismiss, ms);
  return dismiss;
}

/* ------------------------------ Modal --------------------------------- */

const Modal = (() => {
  let current = null;
  let escHandler = null;

  function close(result) {
    const layer = $('#modalLayer');
    layer.hidden = true;
    $('#modalBody').replaceChildren();
    $('#modalFoot').replaceChildren();
    $('#modalIcon').hidden = true;
    $('#modalIcon').className = 'modal-icon';
    $('.modal-root').className = 'modal-root';
    if (escHandler) document.removeEventListener('keydown', escHandler);
    escHandler = null;
    const prev = current;
    current = null;
    if (prev && prev.resolve) prev.resolve(result);
    if (lastFocus && lastFocus.isConnected) lastFocus.focus();
  }

  let lastFocus = null;

  function open(config) {
    const {
      title, body, buttons = [], icon = null, iconType = '', size = '',
      closable = true, onOpen = null, onClose = null,
    } = config;

    lastFocus = document.activeElement;
    const layer = $('#modalLayer');
    $('#modalTitle').textContent = title || '';
    const iconEl = $('#modalIcon');
    if (icon) {
      iconEl.hidden = false;
      iconEl.className = `modal-icon ${iconType}`;
      iconEl.innerHTML = icon;
    }

    const root = $('.modal-root');
    root.className = 'modal-root' + (size ? ` ${size}` : '');

    const bodyEl = $('#modalBody');
    bodyEl.replaceChildren();
    if (typeof body === 'string') bodyEl.innerHTML = body;
    else if (body) bodyEl.append(body);

    const footEl = $('#modalFoot');
    footEl.replaceChildren();
    for (const btn of buttons) {
      const b = h('button', {
        class: `btn ${btn.class || 'btn-ghost'}`,
        type: 'button',
        disabled: btn.disabled || false,
      });
      if (btn.icon) b.append(h('span', { html: btn.icon }));
      b.append(h('span', { class: 'btn-label', text: btn.label }));
      if (btn.id) b.dataset.bid = btn.id;
      if (btn.role) b.dataset.role = btn.role;
      b.addEventListener('click', async () => {
        try {
          if (btn.close !== false && !btn.keepOpen) {
            const r = btn.onClick ? await btn.onClick() : undefined;
            if (r === false) return;
            close(r === undefined ? true : r);
          } else if (btn.onClick) {
            await btn.onClick(b);
          }
        } catch (e) {
          // pesan error sudah ditampilkan di dalam modal
        }
      });
      footEl.append(b);
    }

    layer.hidden = false;

    if (escHandler) document.removeEventListener('keydown', escHandler);
    escHandler = (e) => {
      if (e.key === 'Escape' && closable && !layer.hidden) {
        e.preventDefault();
        close(null);
      }
      if (e.key === 'Tab' && !layer.hidden) {
        const focusables = $$('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])', $('.modal-root'))
          .filter((n) => !n.disabled && n.offsetParent !== null);
        if (!focusables.length) return;
        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
      }
    };
    document.addEventListener('keydown', escHandler);

    layer.querySelector('.modal-backdrop').onclick = closable ? () => close(null) : null;
    $$('[data-close]', layer).forEach((n) => { n.onclick = closable ? () => close(null) : null; });

    if (onOpen) onOpen(bodyEl);
    setTimeout(() => {
      const target = $('input:not([type=hidden]), textarea, select, .btn-primary', bodyEl) || $('.modal-foot .btn', footEl);
      if (target) target.focus();
    }, 60);

    return new Promise((resolve) => {
      current = { resolve, onClose };
      const origResolve = resolve;
      current.resolve = (v) => { if (onClose) onClose(v); origResolve(v); };
    });
  }

  function alert({ title, message, icon = ICONS.info, iconType = 'info', detail = null, label = 'Mengerti' }) {
    const body = h('div');
    if (message) {
      for (const line of String(message).split('\n')) body.append(h('p', { text: line }));
    }
    if (detail) body.append(h('pre', { class: 'code', text: detail }));
    return open({ title, body, icon, iconType, buttons: [{ label, class: 'btn-primary' }] });
  }

  function confirm({
    title = 'Konfirmasi', message, confirmLabel = 'Lanjutkan', cancelLabel = 'Batal',
    danger = false, icon = null, iconType = '', requireToken = null, detail = null,
  }) {
    const body = h('div');
    if (message) for (const line of String(message).split('\n')) body.append(h('p', { text: line }));
    if (detail) body.append(h('pre', { class: 'code', text: detail }));
    let input = null;
    if (requireToken) {
      input = h('input', {
        class: 'input', type: 'text', autocomplete: 'off', spellcheck: 'false',
        placeholder: requireToken, style: { width: '100%', fontFamily: 'var(--mono)' },
        oninput: (e) => {
          const btn = $$('.modal-foot .btn').find((b) => b.dataset.role === 'confirm');
          if (btn) btn.disabled = e.target.value !== requireToken;
        },
      });
      body.append(
        h('div', { class: 'field' }, [
          h('label', { text: `Ketik ${requireToken} untuk melanjutkan` }),
          input,
        ])
      );
    }
    return open({
      title,
      body,
      icon: icon || (danger ? ICONS.alert : ICONS.help),
      iconType: iconType || (danger ? 'danger' : 'question'),
      buttons: [
        { label: cancelLabel, class: 'btn-ghost' },
        {
          label: confirmLabel,
          class: danger ? 'btn-danger' : 'btn-primary',
          keepOpen: !!requireToken,
          disabled: !!requireToken,
          role: 'confirm',
          onClick: requireToken ? () => close(true) : undefined,
        },
      ],
    }).then((r) => r === true);
  }

  function prompt({ title, message, value = '', placeholder = '', confirmLabel = 'Simpan', inputType = 'text' }) {
    const wrap = h('div', { class: 'modal-form' });
    if (message) wrap.append(h('p', { text: message, class: 'mb-0' }));
    const input = h('input', {
      class: 'input', type: inputType, value, placeholder, autocomplete: 'off',
      style: { width: '100%' },
    });
    wrap.append(h('div', { class: 'field' }, [input]));
    return open({
      title, body: wrap, icon: ICONS.edit, iconType: '',
      buttons: [
        { label: 'Batal', class: 'btn-ghost' },
        {
          label: confirmLabel, class: 'btn-primary', keepOpen: true,
          onClick: async (btn) => {
            btn.disabled = true;
            const v = input.value;
            close(v);
          },
        },
      ],
    });
  }

  /**
   * Form modal generik.
   * fields: [{name,label,type,value,placeholder,options,hint,required,full,span,attrs}]
   * onSubmit(values) -> boleh throw ApiError (pesan tampil di dalam modal)
   */
  function form({ title, fields = [], submitLabel = 'Simpan', icon = null, iconType = '', onSubmit, width = '' }) {
    const formEl = h('form', { class: 'modal-form', autocomplete: 'off' });
    const inputs = {};
    const errBox = h('div', { class: 'error-text', hidden: true });

    const build = (f) => {
      const wrap = h('div', { class: 'field' + (f.full ? ' full' : '') });
      if (f.label) wrap.append(h('label', { text: f.label + (f.required ? ' *' : '') }));
      let input;
      if (f.type === 'select') {
        input = h('select', { class: 'select', name: f.name });
        for (const opt of (f.options || [])) {
          const o = h('option', { value: opt.value, text: opt.label });
          if (String(opt.value) === String(f.value)) o.selected = true;
          input.append(o);
        }
      } else if (f.type === 'textarea') {
        input = h('textarea', { class: 'textarea', name: f.name, placeholder: f.placeholder || '' });
        input.value = f.value ?? '';
      } else if (f.type === 'checkbox') {
        input = h('input', { type: 'checkbox', name: f.name });
        input.checked = !!f.value;
        return h('label', { class: 'check' }, [input, h('span', { text: f.label })]);
      } else if (f.type === 'custom') {
        input = f.render ? f.render() : h('div');
        input.dataset.name = f.name;
        return h('div', { class: 'field' }, f.label ? [h('label', { text: f.label }), input] : [input]);
      } else {
        input = h('input', {
          class: 'input', type: f.type || 'text', name: f.name,
          placeholder: f.placeholder || '', autocomplete: 'off', spellcheck: 'false',
          style: { width: '100%' },
        });
        input.value = f.value ?? '';
      }
      if (f.required) input.required = true;
      if (f.attrs) for (const [k, v] of Object.entries(f.attrs)) input.setAttribute(k, v);
      if (f.hint) wrap.append(h('div', { class: 'hint', text: f.hint }));
      wrap.append(input);
      inputs[f.name] = input;
      return wrap;
    };

    const rows = [];
    let row = null;
    for (const f of fields) {
      if (f.span === false) {
        rows.push(build(f));
        row = null;
        continue;
      }
      if (!row) { row = h('div', { class: 'form-row' }); rows.push(row); }
      row.append(build(f));
      if (row.children.length >= (f.rowSize || 2)) row = null;
    }
    for (const r of rows) formEl.append(r);
    formEl.append(errBox);

    const submit = async (btn) => {
      errBox.hidden = true;
      const values = {};
      for (const [name, input] of Object.entries(inputs)) {
        values[name] = input.type === 'checkbox' ? input.checked : input.value;
      }
      const primary = $('.modal-foot .btn-primary', $('#modalFoot')) || btn;
      if (primary) primary.disabled = true;
      try {
        const result = onSubmit ? await onSubmit(values) : values;
        close(result === undefined ? values : result);
      } catch (e) {
        errBox.hidden = false;
        errBox.textContent = e && e.message ? e.message : 'Terjadi kesalahan.';
        if (primary) primary.disabled = false;
        throw e;
      }
    };

    formEl.addEventListener('submit', (e) => {
      e.preventDefault();
      const btn = $('.modal-foot .btn-primary');
      submit(btn).catch(() => {});
    });

    return open({
      title, body: formEl, icon, iconType, size: width,
      buttons: [
        { label: 'Batal', class: 'btn-ghost' },
        { label: submitLabel, class: 'btn-primary', keepOpen: true, onClick: submit },
      ],
      onOpen: (body) => {
        const first = $('input:not([type=checkbox]), select, textarea', body);
        if (first) first.focus();
      },
    });
  }

  return { open, close, alert, confirm, prompt, form, isOpen: () => !$('#modalLayer').hidden };
})();

/* --------------------------- Sesi / Auth ------------------------------ */

function showAuth(mode) {
  $('#shell').hidden = true;
  $('#authScreen').hidden = false;
  const isSetup = mode === 'setup';
  $('#authTitle').textContent = isSetup ? 'Buat akun administrator' : 'Selamat datang';
  $('#authSubtitle').textContent = isSetup
    ? 'Atur akun pertama untuk mengakses aplikasi'
    : 'Masuk untuk mengelola server MySQL Anda';
  $('#authSubmit').querySelector('.btn-label').textContent = isSetup ? 'Buat akun & masuk' : 'Masuk';
  $('#confirmField').hidden = !isSetup;
  $('#authPass2').required = isSetup;
  $('#authPass').autocomplete = isSetup ? 'new-password' : 'current-password';
  $('#authError').hidden = true;
  $('#authForm').dataset.mode = mode;
  setTimeout(() => $('#authUser').focus(), 100);
}

function showShell() {
  $('#authScreen').hidden = true;
  $('#shell').hidden = false;
  const name = state.user?.username || 'user';
  $('#userName').textContent = name;
  $('#ddName').textContent = name;
  $('#ddRole').textContent = state.user?.role || '';
  $('#userAvatar').textContent = name.charAt(0).toUpperCase();
}

function authError(msg) {
  const box = $('#authError');
  box.hidden = false;
  box.textContent = msg;
}

async function handleAuthSubmit(e) {
  e.preventDefault();
  const mode = $('#authForm').dataset.mode || 'login';
  const username = $('#authUser').value.trim();
  const password = $('#authPass').value;
  const password2 = $('#authPass2').value;
  const btn = $('#authSubmit');
  $('#authError').hidden = true;

  if (!username) return authError('Nama pengguna wajib diisi.');
  if (password.length < 8) return authError('Kata sandi minimal 8 karakter.');
  if (mode === 'setup' && password !== password2) return authError('Konfirmasi kata sandi tidak sama.');

  btn.disabled = true;
  btn.querySelector('.spinner').hidden = false;
  try {
    const action = mode === 'setup' ? 'auth.setup' : 'auth.login';
    const data = await api(action, { username, password }, { silent401: true });
    state.user = data.user;
    state.csrf = data.csrf;
    state.loggedIn = true;
    $('#authPass').value = '';
    $('#authPass2').value = '';
    showShell();
    toast('success', mode === 'setup' ? 'Akun dibuat' : 'Berhasil masuk', `Selamat datang, ${username}.`);
    await initApp();
  } catch (err) {
    authError(err.message);
  } finally {
    btn.disabled = false;
    btn.querySelector('.spinner').hidden = true;
  }
}

async function logout() {
  const ok = await Modal.confirm({
    title: 'Keluar dari aplikasi?',
    message: 'Sesi Anda akan diakhiri. Kredensial koneksi tidak disimpan di perangkat ini.',
    confirmLabel: 'Keluar',
    danger: true,
  });
  if (!ok) return;
  try { await api('auth.logout', {}, { silent401: true }); } catch (e) { /* abaikan */ }
  state.loggedIn = false;
  state.connected = false;
  state.databases = [];
  showAuth('login');
}

/* --------------------------- Koneksi DB ------------------------------- */

function updateConnPill() {
  const dot = $('#connDot');
  const text = $('#connText');
  if (state.connected) {
    dot.className = 'dot dot-ok dot-pulse';
    const m = state.connInfo || {};
    text.textContent = `${m.username || ''}@${m.host || ''}:${m.port || ''}`;
    $('#connPill').title = `Terhubung · ${state.connInfo?.version || ''}`;
  } else {
    dot.className = 'dot';
    text.textContent = 'Tidak terhubung';
    $('#connPill').title = 'Klik untuk terhubung ke database';
  }
}

function connectDialog() {
  return new Promise((resolve) => {
    const fields = [
      { name: 'name', label: 'Nama profil', placeholder: 'Produksi / Lokal', span: false, full: true },
      { name: 'host', label: 'Host', value: '127.0.0.1', required: true },
      { name: 'port', label: 'Port', value: '3306', type: 'number', required: true },
      { name: 'username', label: 'Username', value: 'root', required: true },
      { name: 'password', label: 'Password', type: 'password', placeholder: '(kosongkan bila tidak ada)' },
      { name: 'database', label: 'Database awal', placeholder: 'opsional', span: false, full: true },
    ];

    const body = h('div', { class: 'modal-form' });
    const savedWrap = h('div');
    body.append(savedWrap);

    const formEl = h('form', { class: 'modal-form', autocomplete: 'off' });
    const inputs = {};
    const errBox = h('div', { class: 'error-text', hidden: true });
    const testBox = h('div', { class: 'hint', hidden: true });

    const addField = (f) => {
      const wrap = h('div', { class: 'field' });
      wrap.append(h('label', { text: f.label }));
      const input = h('input', {
        class: 'input', type: f.type || 'text', placeholder: f.placeholder || '',
        autocomplete: 'off', spellcheck: 'false', style: { width: '100%' },
      });
      input.value = f.value ?? '';
      input.name = f.name;
      inputs[f.name] = input;
      wrap.append(input);
      return wrap;
    };

    const row1 = h('div', { class: 'form-row' }, [addField(fields[1]), addField(fields[2])]);
    const row2 = h('div', { class: 'form-row' }, [addField(fields[3]), addField(fields[4])]);
    const row3 = h('div', { class: 'form-row' }, [addField(fields[0]), addField(fields[5])]);
    formEl.append(row1, row2, row3, errBox, testBox);
    body.append(formEl);

    const err = (msg) => { errBox.hidden = false; errBox.textContent = msg; };

    const doConnect = async () => {
      errBox.hidden = true;
      const values = {};
      for (const [k, v] of Object.entries(inputs)) values[k] = v.value.trim();
      if (!values.host) return err('Host wajib diisi.');
      if (!values.username) return err('Username wajib diisi.');
      const primary = $$('.modal-foot .btn').find((b) => b.classList.contains('btn-primary'));
      if (primary) primary.disabled = true;
      try {
        const data = await api('conn.connect', {
          host: values.host, port: Number(values.port) || 3306,
          username: values.username, password: values.password, database: values.database,
        });
        if (values.name) {
          try {
            await api('conn.save', {
              name: values.name, host: values.host, port: Number(values.port) || 3306,
              username: values.username, password: values.password, database: values.database,
            });
          } catch (e) { /* profil opsional */ }
        }
        applyConnection(data);
        Modal.close(true);
        resolve(true);
      } catch (e) {
        err(e.message);
        if (primary) primary.disabled = false;
      }
    };

    formEl.addEventListener('submit', (e) => { e.preventDefault(); doConnect(); });

    // Profil tersimpan
    api('conn.list', {}).then((d) => {
      if (!d.profiles?.length) return;
      const list = h('div', { class: 'chip-row', style: { marginBottom: '4px' } });
      for (const p of d.profiles) {
        const chip = h('button', {
          class: 'chip', type: 'button',
          onclick: async () => {
            try {
              const data = await api('conn.use', { id: p.id });
              applyConnection(data);
              Modal.close(true);
              resolve(true);
            } catch (e) { err(e.message); }
          },
        }, [h('span', { text: p.name }), h('span', { class: 'muted small', text: `${p.host}:${p.port}` })]);
        list.append(chip);
      }
      savedWrap.append(
        h('div', { class: 'field' }, [
          h('label', { text: 'Profil tersimpan' }), list,
        ])
      );
    }).catch(() => {});

    Modal.open({
      title: 'Hubungkan ke Database',
      icon: ICONS.db, iconType: 'question',
      body,
      buttons: [
        { label: 'Batal', class: 'btn-ghost' },
        { label: 'Uji Koneksi', class: 'btn-outline', keepOpen: true, onClick: async (btn) => {
          btn.disabled = true;
          const orig = btn.textContent;
          btn.textContent = 'Menguji…';
          try {
            const r = await api('conn.test', {
              host: inputs.host.value.trim(), port: Number(inputs.port.value) || 3306,
              username: inputs.username.value.trim(), password: inputs.password.value,
              database: inputs.database.value.trim(),
            });
            testBox.hidden = false;
            testBox.style.color = 'var(--ok)';
            testBox.textContent = `✔ Terhubung — ${r.version} · ${r.latencyMs}ms · ${r.hostname}`;
          } catch (e) {
            testBox.hidden = false;
            testBox.style.color = 'var(--danger)';
            testBox.textContent = `✘ ${e.message}`;
          } finally {
            btn.disabled = false;
            btn.textContent = orig;
          }
        } },
        { label: 'Hubungkan', class: 'btn-primary', keepOpen: true, onClick: doConnect },
      ],
      closable: true,
      onClose: (r) => resolve(!!r),
    });
  });
}

function applyConnection(data) {
  state.connected = true;
  state.connInfo = { ...(data.meta || {}), ...(data.info || {}) };
  state.databases = data.databases || [];
  updateConnPill();
  toast('success', 'Terhubung', `${state.connInfo.hostname || state.connInfo.host || ''} · ${state.connInfo.version || ''}`);
}

async function ensureConnection() {
  if (state.connected) return true;
  try {
    const st = await api('conn.state', {});
    if (st.connected) {
      state.connected = true;
      state.connInfo = st.meta || {};
      updateConnPill();
      return true;
    }
  } catch (e) {
    if (e.status === 401) return false;
  }
  return connectDialog();
}

async function refreshDatabases() {
  try {
    const d = await api('db.list', {});
    state.databases = d.databases || [];
    state.currentDb = d.current || state.currentDb;
    return state.databases;
  } catch (e) {
    return state.databases;
  }
}

/* ------------------------------ Router -------------------------------- */

const Views = {}; // diisi oleh views.js

function setBreadcrumb(items) {
  const bc = $('#breadcrumb');
  bc.replaceChildren();
  items.forEach((item, i) => {
    if (i > 0) bc.append(h('span', { class: 'sep', text: '/' }));
    const isLast = i === items.length - 1;
    const node = isLast
      ? h('span', { class: 'crumb current', text: item.label })
      : h('span', {
        class: 'crumb', text: item.label,
        onclick: item.onClick || (() => navigate(item.view, item.params)),
      });
    bc.append(node);
  });
}

function navigate(view, params = {}, replace = false) {
  const hash = buildHash(view, params);
  if (replace) history.replaceState(null, '', hash);
  else if (location.hash !== hash) { location.hash = hash; return; }
  renderRoute();
}

function buildHash(view, params) {
  const q = new URLSearchParams();
  for (const [k, v] of Object.entries(params || {})) {
    if (v !== '' && v !== null && v !== undefined) q.set(k, v);
  }
  const qs = q.toString();
  return `#/${view}${qs ? `?${qs}` : ''}`;
}

function parseHash() {
  const raw = location.hash.replace(/^#\/?/, '');
  const [path, qs] = raw.split('?');
  const parts = path.split('/').filter(Boolean);
  const params = Object.fromEntries(new URLSearchParams(qs || ''));
  return { view: parts[0] || 'dashboard', parts: parts.slice(1), params };
}

let renderToken = 0;

async function renderRoute() {
  const { view, parts, params } = parseHash();
  const token = ++renderToken;
  state.view = view;
  state.params = params;

  $$('#nav .nav-item').forEach((b) => {
    const v = b.dataset.view;
    const active = v === view || (v === 'databases' && ['db', 'table', 'browse', 'structure'].includes(view));
    b.classList.toggle('active', active);
  });

  const content = $('#content');
  const fn = Views[view] || Views.dashboard;
  if (!fn) return;

  const VIEW_LABELS = {
    dashboard: 'Dashboard', server: 'Server', databases: 'Database', db: 'Database',
    table: 'Tabel', sql: 'SQL Query', backup: 'Backup & Impor', users: 'User MySQL',
    logs: 'Log Aktivitas', settings: 'Pengaturan',
    files: 'File Manager', services: 'Layanan', phpinfo: 'PHP Info',
    compare: 'Bandingkan DB', automation: 'Automasi',
  };
  setBreadcrumb([{ label: VIEW_LABELS[view] || 'Dashboard' }]);

  // Pastikan koneksi untuk view yang membutuhkan DB
  const needsDb = !['settings', 'logs', 'about', 'files', 'services', 'phpinfo', 'automation'].includes(view);
  if (needsDb && !state.connected) {
    const ok = await ensureConnection();
    if (!ok && token === renderToken) {
      content.replaceChildren(needConnectionView());
      return;
    }
  }
  if (token !== renderToken) return;

  try {
    await fn(content, { parts, params, token, isCurrent: () => token === renderToken });
  } catch (e) {
    if (token !== renderToken) return;
    if (e.status === 401) return;
    content.replaceChildren(errorView(e.message || 'Gagal memuat tampilan.'));
    console.error(e);
  }
}

function needConnectionView() {
  return h('div', { class: 'empty' }, [
    h('span', { html: ICONS.db }),
    h('h3', { text: 'Belum ada koneksi database' }),
    h('p', { text: 'Hubungkan ke server MySQL/MariaDB untuk mulai mengelola database Anda.' }),
    h('button', {
      class: 'btn btn-primary', type: 'button',
      onclick: async () => { if (await ensureConnection()) renderRoute(); },
    }, [h('span', { html: ICONS.zap }), h('span', { text: 'Hubungkan Sekarang' })]),
  ]);
}

function errorView(message) {
  return h('div', { class: 'empty' }, [
    h('span', { html: ICONS.alert }),
    h('h3', { text: 'Terjadi kesalahan' }),
    h('p', { text: message }),
    h('button', {
      class: 'btn btn-ghost', type: 'button', onclick: () => renderRoute(),
    }, [h('span', { html: ICONS.refresh }), h('span', { text: 'Coba Lagi' })]),
  ]);
}

/* --------------------------- Shell events ----------------------------- */

function bindShell() {
  // Navigasi
  $('#nav').addEventListener('click', (e) => {
    const btn = e.target.closest('.nav-item');
    if (!btn) return;
    navigate(btn.dataset.view);
    closeSidebar();
  });

  // Sidebar mobile
  const openSidebar = () => { $('#sidebar').classList.add('open'); $('#sidebarScrim').hidden = false; };
  const closeSidebar = () => { $('#sidebar').classList.remove('open'); $('#sidebarScrim').hidden = true; };
  window.closeSidebar = closeSidebar;
  $('#sidebarToggle').addEventListener('click', openSidebar);
  $('#sidebarClose').addEventListener('click', closeSidebar);
  $('#sidebarScrim').addEventListener('click', closeSidebar);

  // Theme
  $('#btnTheme').addEventListener('click', () => toggleTheme());

  // Refresh
  $('#btnRefresh').addEventListener('click', () => renderRoute());

  // Pencarian cepat
  const quick = $('#quickSearch');
  quick.addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
      e.preventDefault();
      const q = quick.value.trim();
      if (!q) return;
      navigate('databases', { q });
      quick.blur();
    }
    if (e.key === 'Escape') { quick.value = ''; quick.blur(); }
  });

  document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
      e.preventDefault();
      quick.focus();
      quick.select();
    }
    if ((e.ctrlKey || e.metaKey) && e.key === 'Enter' && state.view === 'sql') {
      const run = $('#runQueryBtn');
      if (run) run.click();
    }
  });

  // Menu user
  const chip = $('#userChip');
  const dd = $('#userDropdown');
  chip.addEventListener('click', (e) => {
    e.stopPropagation();
    dd.hidden = !dd.hidden;
    chip.setAttribute('aria-expanded', String(!dd.hidden));
  });
  document.addEventListener('click', (e) => {
    if (!dd.hidden && !dd.contains(e.target)) {
      dd.hidden = true;
      chip.setAttribute('aria-expanded', 'false');
    }
  });
  dd.addEventListener('click', async (e) => {
    const item = e.target.closest('[data-action]');
    if (!item) return;
    dd.hidden = true;
    const action = item.dataset.action;
    if (action === 'logout') return logout();
    if (action === 'change-pass') return changePasswordDialog();
    if (action === 'about') return aboutDialog();
  });

  // Pintu koneksi
  $('#connPill').addEventListener('click', async () => {
    if (state.connected) {
      const ok = await Modal.confirm({
        title: 'Putuskan koneksi?',
        message: `Sesi koneksi ke ${state.connInfo?.username || ''}@${state.connInfo?.host || ''} akan diakhiri.`,
        confirmLabel: 'Putuskan',
        danger: true,
      });
      if (!ok) return;
      try { await api('conn.disconnect', {}); } catch (e) { /* abaikan */ }
      state.connected = false;
      state.databases = [];
      updateConnPill();
      toast('info', 'Terputus', 'Koneksi database diputus.');
      renderRoute();
    } else {
      if (await ensureConnection()) renderRoute();
    }
  });

  // Auth form
  $('#authForm').addEventListener('submit', handleAuthSubmit);
  $('#togglePass').addEventListener('click', () => {
    const inp = $('#authPass');
    inp.type = inp.type === 'password' ? 'text' : 'password';
  });

  window.addEventListener('hashchange', renderRoute);
}

function toggleTheme() {
  state.theme = state.theme === 'dark' ? 'light' : 'dark';
  applyTheme();
  api('settings.save', { theme: state.theme }).catch(() => {});
}

function applyTheme() {
  document.documentElement.dataset.theme = state.theme;
  const dark = state.theme === 'dark';
  $('#btnTheme').classList.toggle('active', !dark);
}

async function changePasswordDialog() {
  await Modal.form({
    title: 'Ubah Kata Sandi',
    icon: ICONS.lock, iconType: 'warn',
    fields: [
      { name: 'oldPassword', label: 'Kata sandi lama', type: 'password', required: true, span: false, full: true },
      { name: 'newPassword', label: 'Kata sandi baru', type: 'password', required: true, hint: 'Minimal 8 karakter' },
      { name: 'repeat', label: 'Ulangi kata sandi baru', type: 'password', required: true },
    ],
    submitLabel: 'Ubah Kata Sandi',
    onSubmit: async (v) => {
      if (v.newPassword !== v.repeat) throw new ApiError('Konfirmasi kata sandi tidak sama.');
      if (v.newPassword.length < 8) throw new ApiError('Kata sandi baru minimal 8 karakter.');
      await api('auth.changePass', { oldPassword: v.oldPassword, newPassword: v.newPassword }, { toast: true });
    },
  });
}

function aboutDialog() {
  const body = h('div', { class: 'modal-form' });
  body.append(
    h('p', { text: `${state.appName || 'DBMaster Studio'} — aplikasi manajemen database MySQL/MariaDB yang berjalan lokal di server Anda.` }),
    h('div', { class: 'kv-grid' }, [
      h('div', { class: 'kv' }, [h('span', { class: 'k', text: 'Versi' }), h('span', { class: 'v', text: state.version || '1.0.0' })]),
      h('div', { class: 'kv' }, [h('span', { class: 'k', text: 'PHP' }), h('span', { class: 'v', text: 'PHP ' + (window.PHP_VERSION || '-') })]),
      h('div', { class: 'kv' }, [h('span', { class: 'k', text: 'Server DB' }), h('span', { class: 'v', text: state.connInfo?.version || '—' })]),
      h('div', { class: 'kv' }, [h('span', { class: 'k', text: 'Pengguna' }), h('span', { class: 'v', text: state.user?.username || '—' })]),
    ]),
    h('p', { class: 'hint', text: 'Keamanan: sesi HttpOnly + SameSite=Strict, token CSRF, kredensial terenkripsi AES-256-GCM, prepared statement, pembatasan identitas SQL, dan rate-limit login.' })
  );
  Modal.open({
    title: 'Tentang Aplikasi', body, icon: ICONS.shield, iconType: 'ok',
    buttons: [{ label: 'Tutup', class: 'btn-primary' }],
  });
}

/* ------------------------------ Boot ---------------------------------- */

async function boot() {
  applyTheme();
  bindShell();
  try {
    const st = await api('auth.status', {}, { silent401: true });
    state.needsSetup = st.needsSetup;
    state.loggedIn = st.loggedIn;
    state.user = st.user;
    state.csrf = st.csrf;
    state.idleTimeout = st.idleTimeout || 7200;

    if (st.needsSetup) {
      showAuth('setup');
      return;
    }
    if (!st.loggedIn) {
      showAuth('login');
      return;
    }
    showShell();
    await initApp();
  } catch (e) {
    showAuth('login');
    authError('Tidak dapat memuat status aplikasi: ' + e.message);
  }
}

async function initApp() {
  try {
    const s = await api('settings.get', {});
    if (s.settings?.theme) { state.theme = s.settings.theme; applyTheme(); }
    if (s.csrf) state.csrf = s.csrf;
    if (s.settings?.page_size) state.pageSize = Number(s.settings.page_size);
    state.readonly = !!s.settings?.readonly_session;
  } catch (e) { /* lanjut */ }

  try {
    const info = await api('app.info', {});
    state.appName = info.app?.name;
    state.version = info.app?.version;
    window.PHP_VERSION = info.app?.php;
  } catch (e) { /* lanjut */ }

  await ensureConnection();
  updateConnPill();
  if (!location.hash) history.replaceState(null, '', '#/dashboard');
  renderRoute();
}

document.addEventListener('DOMContentLoaded', boot);

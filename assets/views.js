/* =========================================================================
   DBMaster Studio — Tampilan (Views)
   ========================================================================= */
'use strict';

/* --------------------------- Komponen dasar --------------------------- */

function pageHead(title, subtitle, actions = []) {
  const head = h('div', { class: 'page-head' });
  const t = h('div', { class: 'page-title' });
  t.append(h('h1', { text: title }));
  if (subtitle) t.append(h('p', { text: subtitle }));
  head.append(t);
  if (actions.length) {
    const a = h('div', { class: 'page-actions' });
    for (const act of actions) a.append(act);
    head.append(a);
  }
  return head;
}

function card(title, opts = {}) {
  const c = h('div', { class: 'card' + (opts.class ? ` ${opts.class}` : '') });
  if (title) {
    const head = h('div', { class: 'card-head' });
    const h2 = h('h2');
    if (opts.icon) h2.append(h('span', { html: opts.icon }));
    h2.append(h('span', { text: title }));
    if (opts.sub) h2.append(h('span', { class: 'sub', text: opts.sub }));
    head.append(h2);
    if (opts.actions) {
      const wrap = h('div', { class: 'flex' });
      for (const a of opts.actions) wrap.append(a);
      head.append(wrap);
    }
    c.append(head);
  }
  const body = h('div', { class: 'card-body' + (opts.tight ? ' tight' : '') });
  c.append(body);
  c.body = body;
  return c;
}

function emptyState(icon, title, text, action) {
  const e = h('div', { class: 'empty' });
  e.append(h('span', { html: icon }));
  e.append(h('h3', { text: title }));
  e.append(h('p', { text: text }));
  if (action) e.append(action);
  return e;
}

function loadingView(label = 'Memuat…') {
  return h('div', { class: 'view-loading' }, [
    h('div', { class: 'spinner big' }),
    h('p', { text: label }),
  ]);
}

function btn(label, { icon = null, kind = 'btn-ghost', size = '', onClick = null, title = '', disabled = false } = {}) {
  const b = h('button', {
    class: `btn ${kind}${size ? ` ${size}` : ''}`, type: 'button', title, disabled,
  });
  if (icon) b.append(h('span', { html: icon }));
  b.append(h('span', { class: 'btn-label', text: label }));
  if (onClick) b.addEventListener('click', onClick);
  return b;
}

function iconBtn(icon, { kind = '', title = '', onClick = null, disabled = false } = {}) {
  const b = h('button', {
    class: `icon-btn ${kind}`, type: 'button', title, disabled, 'aria-label': title,
    html: icon,
  });
  if (onClick) b.addEventListener('click', onClick);
  return b;
}

function statCard({ label, value, sub, icon, accent }) {
  const s = h('div', { class: 'stat', style: accent ? { '--accent': accent } : {} });
  s.append(
    h('div', { class: 'stat-top' }, [
      h('span', { class: 'stat-label', text: label }),
      h('span', { class: 'stat-ic', html: icon }),
    ]),
    h('div', { class: 'stat-value', text: String(value) }),
  );
  if (sub) s.append(h('div', { class: 'stat-sub', text: sub }));
  return s;
}

function kv(k, v) {
  return h('div', { class: 'kv' }, [
    h('span', { class: 'k', text: k }),
    h('span', { class: 'v', text: v === null || v === undefined || v === '' ? '—' : String(v) }),
  ]);
}

function codeBlock(text) {
  const pre = h('pre', { class: 'code' });
  pre.textContent = text;
  return pre;
}

function highlightSql(sql) {
  const span = (cls, txt) => { const s = h('span', { class: cls }); s.textContent = txt; return s; };
  const frag = document.createDocumentFragment();
  const keywords = /\b(SELECT|FROM|WHERE|INSERT|INTO|VALUES|UPDATE|SET|DELETE|CREATE|ALTER|DROP|TABLE|DATABASE|INDEX|PRIMARY|KEY|FOREIGN|REFERENCES|NOT|NULL|DEFAULT|AUTO_INCREMENT|ENGINE|CHARSET|COLLATE|UNIQUE|ORDER|BY|GROUP|HAVING|LIMIT|OFFSET|JOIN|LEFT|RIGHT|INNER|OUTER|ON|AS|AND|OR|IN|LIKE|BETWEEN|DISTINCT|COUNT|SUM|AVG|MIN|MAX|SHOW|DESCRIBE|EXPLAIN|TRUNCATE|RENAME|USE|GRANT|REVOKE|IF|EXISTS|COMMENT|CONSTRAINT|CASCADE|RESTRICT|VIEW|TRIGGER|BEGIN|END|PROCEDURE|FUNCTION|RETURN|WHEN|THEN|ELSE|CASE|IS|ASC|DESC|WITH|UNION|ALL|FULL|OUTER|CROSS|NATURAL|USING|CONVERT|CAST|INTERVAL|DAY|MONTH|YEAR|HOUR|MINUTE|SECOND|NOW|CURRENT_TIMESTAMP|CURRENT_DATE|LIMIT)\b/gi;
  let last = 0;
  let m;
  const re = new RegExp(keywords.source + '|(--[^\n]*|#[^\n]*|\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"|`[^`]*`|\\b\\d+(?:\\.\\d+)?\\b)', 'gi');
  while ((m = re.exec(sql)) !== null) {
    if (m.index > last) frag.append(document.createTextNode(sql.slice(last, m.index)));
    const tok = m[0];
    if (tok.startsWith('--') || tok.startsWith('#')) frag.append(span('com', tok));
    else if (tok.startsWith("'") || tok.startsWith('"') || tok.startsWith('`')) frag.append(span('str', tok));
    else if (/^\d/.test(tok)) frag.append(span('num', tok));
    else frag.append(span('kw', tok));
    last = m.index + tok.length;
  }
  if (last < sql.length) frag.append(document.createTextNode(sql.slice(last)));
  const pre = h('pre', { class: 'code' });
  pre.append(frag);
  return pre;
}

function pager({ page, totalPages, total, perPage, onPage }) {
  const p = h('div', { class: 'pager' });
  const from = total === 0 ? 0 : (page - 1) * perPage + 1;
  const to = Math.min(total, page * perPage);
  p.append(h('div', { class: 'info', text: `${fmtNum(total)} baris · menampilkan ${fmtNum(from)}–${fmtNum(to)}` }));

  const pages = h('div', { class: 'pages' });
  const mk = (label, target, opts = {}) => {
    const b = h('button', {
      class: 'pg-btn' + (opts.active ? ' active' : ''), type: 'button', disabled: opts.disabled,
      text: String(label),
      onclick: () => { if (!opts.disabled) onPage(target); },
    });
    pages.append(b);
  };
  mk('‹', page - 1, { disabled: page <= 1 });
  const set = new Set([1, totalPages, page - 1, page, page + 1, page - 2, page + 2]);
  const list = Array.from(set).filter((n) => n >= 1 && n <= totalPages).sort((a, b) => a - b);
  let prev = 0;
  for (const n of list) {
    if (prev && n - prev > 1) pages.append(h('span', { class: 'pg-ellipsis', text: '…' }));
    mk(n, n, { active: n === page });
    prev = n;
  }
  mk('›', page + 1, { disabled: page >= totalPages });
  p.append(pages);
  return p;
}

function tabsBar(items, current, onSelect) {
  const t = h('div', { class: 'tabs' });
  for (const item of items) {
    t.append(h('button', {
      class: 'tab' + (item.id === current ? ' active' : ''), type: 'button', text: item.label,
      onclick: () => onSelect(item.id),
    }));
  }
  return t;
}

function sortableTh(label, col, sort, dir, onSort) {
  const th = h('th', {
    class: 'sortable' + (sort === col ? ' sorted' : ''),
    onclick: () => onSort(col),
    text: label,
  });
  th.append(h('span', { class: 'arrow', text: sort === col ? (dir === 'asc' ? '▲' : '▼' ) : '↕' }));
  return th;
}

function displayCell(value, colDef) {
  if (value === null || value === undefined) return h('span', { class: 'cell-null', text: 'NULL' });
  const s = String(value);
  const isLong = s.length > 90;
  const node = h('span', { class: isLong ? 'cell-long mono' : 'mono', text: s });
  if (isLong) node.title = s;
  if (colDef && /blob|binary|varbinary|bytea/i.test(colDef.type || '')) {
    node.className = 'cell-binary';
    node.textContent = `[${s.length} byte]`;
    node.title = s.slice(0, 400);
  }
  return node;
}

/* ============================== DASHBOARD ============================== */

Views.dashboard = async function (root) {
  root.replaceChildren(loadingView('Memuat ringkasan server…'));
  let data;
  try {
    data = await api('server.overview', {});
  } catch (e) {
    root.replaceChildren(errorView(e.message));
    return;
  }

  const v = data.vars || {};
  const st = data.status || {};
  const dbs = data.databases || [];
  const totalSize = dbs.reduce((a, d) => a + (Number(d.size) || 0), 0);
  const totalTables = dbs.reduce((a, d) => a + (Number(d.tables) || 0), 0);

  const wrap = h('div');
  wrap.append(pageHead(
    'Dashboard',
    `Ringkasan server ${v.hostname || ''} — ${v.version || ''} ${v.version_comment || ''}`,
    [
      btn('Kueri SQL', { icon: ICONS.play, kind: 'btn-primary', onClick: () => navigate('sql') }),
      btn('Muat Ulang', { icon: ICONS.refresh, onClick: () => Views.dashboard(root) }),
    ]
  ));

  const grid = h('div', { class: 'stat-grid' });
  grid.append(
    statCard({ label: 'Versi Server', value: (v.version || '—').split('-')[0], sub: v.version_comment || '', icon: ICONS.server, accent: '#38bdf8' }),
    statCard({ label: 'Uptime', value: fmtDuration(st.Uptime), sub: `${fmtNum(st.Questies || st.Questions)} kueri total`, icon: ICONS.clock, accent: '#34d399' }),
    statCard({ label: 'Koneksi Aktif', value: `${st.Threads_connected ?? '—'}`, sub: `maks terpakai ${st.Max_used_connections ?? '—'} dari ${v.max_connections ?? '—'}`, icon: ICONS.users, accent: '#6366f1' }),
    statCard({ label: 'Kueri Lambat', value: fmtNum(st.Slow_queries), sub: `ambang ${v.long_query_time ?? '—'} dtk`, icon: ICONS.zap, accent: '#fbbf24' }),
    statCard({ label: 'Database', value: fmtNum(dbs.length), sub: `${fmtNum(totalTables)} tabel`, icon: ICONS.db, accent: '#a855f7' }),
    statCard({ label: 'Total Ukuran', value: fmtBytes(totalSize), sub: 'data + indeks', icon: ICONS.layers, accent: '#f87171' }),
  );
  wrap.append(grid);

  // Utilisasi koneksi
  const maxConn = Number(v.max_connections) || 0;
  const usedConn = Number(st.Threads_connected) || 0;
  const pct = maxConn ? Math.round((usedConn / maxConn) * 100) : 0;
  const connCard = card('Utilisasi Koneksi', { icon: ICONS.users });
  connCard.body.append(
    h('div', { class: 'flex' }, [
      h('div', { class: 'meter ' + (pct > 85 ? 'danger' : pct > 60 ? 'warn' : 'ok'), style: { flex: 1 } }, [
        h('i', { style: { width: `${Math.max(pct, 1)}%` } }),
      ]),
      h('span', { class: 'mono small', text: `${usedConn} / ${maxConn} (${pct}%)` }),
    ]),
    h('div', { class: 'kv-grid mt-16' }, [
      kv('Thread berjalan', st.Threads_running),
      kv('Terbuka / dibuka', `${st.Open_tables ?? '—'} / ${st.Opened_tables ?? '—'}`),
      kv('Data terkirim', fmtBytes(st.Bytes_sent)),
      kv('Data diterima', fmtBytes(st.Bytes_received)),
      kv('Query cache', v.query_cache_type ?? '—'),
      kv('Mode SQL', v.sql_mode ?? '—'),
    ])
  );
  wrap.append(connCard);

  // Daftar database
  const dbCard = card('Database di Server', {
    icon: ICONS.db,
    sub: `${dbs.length} database`,
    actions: [btn('Kelola', { kind: 'btn-outline', size: 'btn-sm', onClick: () => navigate('databases') })],
  });
  if (!dbs.length) {
    dbCard.body.append(emptyState(ICONS.db, 'Belum ada database', 'Buat database pertama Anda untuk mulai bekerja.',
      btn('Buat Database', { icon: ICONS.plus, kind: 'btn-primary', onClick: () => createDatabaseDialog(() => Views.dashboard(root)) })));
  } else {
    const list = h('div');
    for (const d of dbs.slice(0, 12)) {
      const item = h('div', { class: 'list-item clickable', style: { cursor: 'pointer' }, onclick: () => navigate('db', { db: d.name }) });
      item.append(h('div', { class: 'db-icon', html: ICONS.db }));
      item.append(h('div', { class: 'li-main' }, [
        h('div', { class: 'li-title' }, [
          h('span', { text: d.name }),
          d.name === state.currentDb ? h('span', { class: 'badge primary', text: 'aktif' }) : null,
        ]),
        h('div', { class: 'li-sub', text: `${fmtNum(d.tables)} tabel · ${fmtNum(d.row_count)} baris · ${fmtBytes(d.size)} · ${d.charset}` }),
      ]));
      item.append(h('span', { class: 'right', html: ICONS.chevronRight, style: { color: 'var(--text-mute)' } }));
      list.append(item);
    }
    dbCard.body.append(list);
    if (dbs.length > 12) {
      dbCard.body.append(h('div', { class: 'flex mt-16' }, [
        btn(`Lihat semua ${dbs.length} database →`, { kind: 'btn-outline', onClick: () => navigate('databases') }),
      ]));
    }
  }
  wrap.append(dbCard);

  // Proses aktif
  const procs = (data.processes || []).filter((p) => Number(p.Id) && String(p.Command || '').toLowerCase() !== 'sleep');
  const procCard = card('Koneksi Aktif', { icon: ICONS.zap, sub: `${procs.length} proses berjalan` });
  if (!procs.length) {
    procCard.body.append(h('p', { class: 'muted mb-0', text: 'Tidak ada kueri yang sedang berjalan.' }));
  } else {
    const table = h('table', { class: 'data' });
    table.append(h('thead', {}, [h('tr', {}, [
      h('th', { text: 'ID' }), h('th', { text: 'User' }), h('th', { text: 'Host' }),
      h('th', { text: 'DB' }), h('th', { text: 'Kueri' }), h('th', { text: 'Waktu' }),
    ])]));
    const tb = h('tbody');
    for (const p of procs.slice(0, 8)) {
      tb.append(h('tr', {}, [
        h('td', { class: 'mono', text: String(p.Id) }),
        h('td', { text: String(p.User || '—') }),
        h('td', { class: 'mono small', text: String(p.Host || '—').slice(0, 24) }),
        h('td', { text: String(p.db || '—') }),
        h('td', { class: 'mono small', text: String(p.Info || p.Command || '').slice(0, 110) }),
        h('td', { class: 'num', text: `${p.Time ?? 0}d` }),
      ]));
    }
    table.append(tb);
    procCard.body.append(h('div', { class: 'table-wrap' }, [table]));
  }
  wrap.append(procCard);

  root.replaceChildren(wrap);
};

/* =============================== SERVER =============================== */

Views.server = async function (root, ctx) {
  const tab = ctx.params.tab || 'variables';
  root.replaceChildren(loadingView('Memuat data server…'));
  let data;
  try {
    data = await api('server.overview', {});
  } catch (e) {
    root.replaceChildren(errorView(e.message));
    return;
  }

  const wrap = h('div');
  wrap.append(pageHead('Server', 'Variabel, status, proses, dan hak akses server MySQL/MariaDB', [
    btn('Muat Ulang', { icon: ICONS.refresh, onClick: () => Views.server(root, ctx) }),
  ]));

  const body = h('div');
  wrap.append(tabsBar([
    { id: 'variables', label: 'Variabel' },
    { id: 'status', label: 'Status Global' },
    { id: 'processes', label: 'Proses' },
    { id: 'engines', label: 'Storage Engine' },
    { id: 'grants', label: 'Hak Akses Saya' },
  ], tab, (id) => navigate('server', { tab: id })));
  wrap.append(body);

  const renderVars = async (kind) => {
    body.replaceChildren(loadingView());
    let rows = [];
    try {
      const d = await api(kind === 'status' ? 'server.statusVars' : 'server.variables', {});
      rows = d.rows || [];
    } catch (e) {
      body.replaceChildren(errorView(e.message));
      return;
    }
    const search = h('input', { class: 'input search', type: 'search', placeholder: `Cari ${kind === 'status' ? 'status' : 'variabel'}…` });
    const table = h('table', { class: 'data' });
    table.append(h('thead', {}, [h('tr', {}, [h('th', { text: 'Nama' }), h('th', { text: 'Nilai' })])]));
    const tb = h('tbody');
    const paint = (filter) => {
      tb.replaceChildren();
      const f = filter.toLowerCase();
      const list = rows.filter((r) => !f || String(r.Variable_name).toLowerCase().includes(f) || String(r.Value).toLowerCase().includes(f));
      for (const r of list) {
        const val = String(r.Value ?? '');
        tb.append(h('tr', {}, [
          h('td', { class: 'mono', text: r.Variable_name }),
          h('td', { class: val.length > 60 ? 'mono small' : 'mono', text: val.length > 140 ? val.slice(0, 140) + '…' : val, title: val }),
        ]));
      }
      if (!list.length) tb.append(h('tr', {}, [h('td', { colspan: '2', class: 'muted', text: 'Tidak ada hasil.' })]));
      count.textContent = `${list.length} dari ${rows.length} entri`;
    };
    const count = h('span', { class: 'muted small' });
    search.addEventListener('input', debounce(() => paint(search.value), 180));

    const bar = h('div', { class: 'toolbar' }, [search, h('span', { class: 'spacer' }), count]);
    const c = card(null);
    c.body.replaceChildren(bar, h('div', { class: 'table-wrap', style: { maxHeight: '62vh' } }, [table]));
    table.append(tb);
    body.replaceChildren(c);
    paint('');
  };

  const renderProcesses = async () => {
    body.replaceChildren(loadingView());
    let rows = [];
    try { rows = (await api('server.processes', {})).rows || []; } catch (e) {
      body.replaceChildren(errorView(e.message)); return;
    }
    const c = card(null);
    if (!rows.length) {
      c.body.append(emptyState(ICONS.zap, 'Tidak ada proses', 'Server tidak memiliki koneksi aktif selain milik Anda.'));
    } else {
      const table = h('table', { class: 'data' });
      table.append(h('thead', {}, [h('tr', {}, [
        h('th', { text: 'ID' }), h('th', { text: 'User' }), h('th', { text: 'Host' }), h('th', { text: 'DB' }),
        h('th', { text: 'Kueri' }), h('th', { text: 'Waktu' }), h('th', { text: 'State' }), h('th', { text: '' }),
      ])]));
      const tb = h('tbody');
      const myId = null;
      for (const p of rows) {
        const q = String(p.Info || '');
        const tr = h('tr', {}, [
          h('td', { class: 'mono', text: String(p.Id) }),
          h('td', { text: String(p.User || '—') }),
          h('td', { class: 'mono small', text: String(p.Host || '—') }),
          h('td', { text: String(p.db || '—') }),
          h('td', { class: 'mono small', text: q.length > 120 ? q.slice(0, 120) + '…' : q || String(p.Command) }),
          h('td', { class: 'num', text: `${p.Time ?? 0}d` }),
          h('td', {}, [h('span', { class: 'badge ' + (String(p.State || '').includes('execut') ? 'warn' : ''), text: String(p.State || p.Command || '—') })]),
        ]);
        const td = h('td');
        if (Number(p.Id) && String(p.Command || '').toLowerCase() !== 'sleep') {
          td.append(btn('Akhiri', {
            kind: 'btn-soft-danger', size: 'btn-sm',
            onClick: async () => {
              const ok = await Modal.confirm({
                title: 'Akhiri proses?',
                message: `Kueri #${p.Id} milik ${p.User} akan dipaksa berhenti.`,
                confirmLabel: 'Akhiri', danger: true,
              });
              if (!ok) return;
              try {
                await api('server.kill', { id: p.Id }, { toast: true });
                renderProcesses();
              } catch (e) { toast('error', 'Gagal', e.message); }
            },
          }));
        }
        tr.append(td);
        tb.append(tr);
      }
      table.append(tb);
      c.body.append(h('div', { class: 'table-wrap' }, [table]));
    }
    body.replaceChildren(c);
  };

  const renderEngines = () => {
    const rows = data.engines || [];
    const c = card(null);
    const table = h('table', { class: 'data' });
    table.append(h('thead', {}, [h('tr', {}, [
      h('th', { text: 'Engine' }), h('th', { text: 'Dukungan' }), h('th', { text: 'Komentar' }),
    ])]));
    const tb = h('tbody');
    for (const r of rows) {
      tb.append(h('tr', {}, [
        h('td', { class: 'mono', text: r.Engine }),
        h('td', {}, [h('span', {
          class: 'badge ' + (r.Support === 'DEFAULT' ? 'ok' : r.Support === 'YES' ? 'info' : 'danger'),
          text: r.Support,
        })]),
        h('td', { class: 'small', text: r.Comment }),
      ]));
    }
    table.append(tb);
    c.body.append(h('div', { class: 'table-wrap' }, [table]));
    body.replaceChildren(c);
  };

  const renderGrants = async () => {
    body.replaceChildren(loadingView());
    try {
      const d = await api('server.grants', {});
      const c = card('Hak Akses Koneksi Aktif', { icon: ICONS.shield });
      const list = h('div');
      for (const row of d.rows || []) {
        const sql = Object.values(row)[0];
        list.append(h('div', { class: 'list-item' }, [
          h('div', { class: 'db-icon', html: ICONS.key }),
          h('div', { class: 'li-main' }, [h('div', { class: 'li-title' }, [h('span', { class: 'mono', text: sql })])]),
        ]));
      }
      c.body.append(list);
      body.replaceChildren(c);
    } catch (e) {
      body.replaceChildren(errorView(e.message));
    }
  };

  if (tab === 'variables') await renderVars('variables');
  else if (tab === 'status') await renderVars('status');
  else if (tab === 'processes') await renderProcesses();
  else if (tab === 'engines') renderEngines();
  else await renderGrants();

  root.replaceChildren(wrap);
};

/* ============================= DATABASES ============================== */

function createDatabaseDialog(onDone) {
  Modal.form({
    title: 'Buat Database Baru',
    icon: ICONS.db, iconType: 'question',
    fields: [
      { name: 'name', label: 'Nama database', placeholder: 'my_database', required: true, span: false, full: true, attrs: { pattern: '[A-Za-z0-9_\\-]+', maxlength: '64' } },
      { name: 'charset', label: 'Character set', type: 'select', value: 'utf8mb4', options: [
        { value: 'utf8mb4', label: 'utf8mb4 (rekomendasi)' }, { value: 'utf8', label: 'utf8' },
        { value: 'latin1', label: 'latin1' }, { value: 'ascii', label: 'ascii' },
        { value: 'utf16', label: 'utf16' }, { value: 'armscii8', label: 'armscii8' },
      ] },
      { name: 'collation', label: 'Collation', type: 'select', value: 'utf8mb4_general_ci', options: [
        { value: 'utf8mb4_general_ci', label: 'utf8mb4_general_ci' },
        { value: 'utf8mb4_unicode_ci', label: 'utf8mb4_unicode_ci' },
        { value: 'utf8mb4_0900_ai_ci', label: 'utf8mb4_0900_ai_ci (MySQL 8+)' },
        { value: 'utf8_general_ci', label: 'utf8_general_ci' },
        { value: 'latin1_swedish_ci', label: 'latin1_swedish_ci' },
      ] },
    ],
    submitLabel: 'Buat Database',
    onSubmit: async (v) => {
      const name = v.name.trim();
      if (!/^[A-Za-z0-9_-]+$/.test(name)) throw new ApiError('Nama database hanya boleh huruf, angka, underscore, dan strip.');
      await api('db.create', { name, charset: v.charset, collation: v.collation }, { toast: true });
      await refreshDatabases();
      if (onDone) onDone(name);
      return name;
    },
  });
}

Views.databases = async function (root, ctx) {
  root.replaceChildren(loadingView('Memuat daftar database…'));
  let data;
  try { data = await api('db.list', {}); } catch (e) { root.replaceChildren(errorView(e.message)); return; }
  state.databases = data.databases || [];
  const q = (ctx.params.q || '').toLowerCase();
  let hits = { databases: [], tables: [] };
  if (q) {
    try { hits = await api('db.search', { q: ctx.params.q }); } catch (e) { /* abaikan */ }
  }

  const wrap = h('div');
  wrap.append(pageHead('Database', `${state.databases.length} database terdaftar di server ini`, [
    btn('Buat Database', { icon: ICONS.plus, kind: 'btn-primary', onClick: () => createDatabaseDialog(() => Views.databases(root, ctx)) }),
    btn('Muat Ulang', { icon: ICONS.refresh, onClick: () => Views.databases(root, ctx) }),
  ]));

  const filtered = state.databases.filter((d) => !q || d.name.toLowerCase().includes(q));
  if (q) {
    wrap.append(h('div', { class: 'flex', style: { marginBottom: '14px' } }, [
      h('span', { class: 'badge info', text: `Filter: “${ctx.params.q}”` }),
      btn('Bersihkan', { kind: 'btn-outline', size: 'btn-sm', onClick: () => navigate('databases') }),
    ]));
  }

  if (filtered.length) {
    const grid = h('div', { class: 'grid-2' });
  for (const d of filtered) {
    const size = Number(d.size) || 0;
    const c = card(d.name, {
      icon: ICONS.db,
      sub: d.charset,
      actions: [
        iconBtn(ICONS.play, { title: 'Buka', onClick: () => navigate('db', { db: d.name }) }),
      ],
    });
    c.body.append(
      h('div', { class: 'kv-grid' }, [
        kv('Tabel', fmtNum(d.tables)),
        kv('Perkiraan baris', fmtNum(d.row_count)),
        kv('Ukuran', fmtBytes(size)),
        kv('Collation', d.collation || '—'),
      ]),
      h('div', { class: 'flex mt-16 flex-wrap' }, [
        btn('Buka', { kind: 'btn-primary', size: 'btn-sm', onClick: () => navigate('db', { db: d.name }) }),
        btn('Ekspor', { kind: 'btn-outline', size: 'btn-sm', onClick: () => exportDatabaseDialog(d.name) }),
        btn('Optimalkan', { kind: 'btn-outline', size: 'btn-sm', onClick: async () => {
          try {
            const r = await api('db.optimize', { db: d.name }, { toast: true });
            toast('success', 'Selesai', `${r.optimized} dari ${r.total} tabel dioptimalkan.`);
          } catch (e) { toast('error', 'Gagal', e.message); }
        } }),
        btn('Hapus', { kind: 'btn-soft-danger', size: 'btn-sm', onClick: () => dropDatabaseDialog(d.name, () => Views.databases(root, ctx)) }),
      ])
    );
    if (d.name === state.currentDb) {
      c.body.prepend(h('div', { class: 'badge primary', style: { marginBottom: '10px' }, text: 'Database aktif sesi ini' }));
    }
    grid.append(c);
  }
    wrap.append(grid);
  } else if (!q) {
    wrap.append(emptyState(
      ICONS.db,
      'Belum ada database',
      'Buat database pertama Anda untuk mulai menyimpan data.',
      btn('Buat Database', { icon: ICONS.plus, kind: 'btn-primary', onClick: () => createDatabaseDialog(() => Views.databases(root, ctx)) })
    ));
  }

  // Hasil pencarian tabel (dari kotak pencarian global)
  if (q && hits.tables.length) {
    const tc = card(`Tabel cocok (${hits.tables.length})`, { icon: ICONS.layers, tight: true });
    const list = h('div');
    for (const t of hits.tables) {
      const item = h('div', {
        class: 'list-item clickable',
        style: { cursor: 'pointer' },
        onclick: () => navigate('table', { db: t.db, table: t.name, tab: 'data' }),
      });
      item.append(h('div', { class: 'db-icon', html: ICONS.table }));
      item.append(h('div', { class: 'li-main' }, [
        h('div', { class: 'li-title' }, [h('span', { text: t.name })]),
        h('div', { class: 'li-sub', text: `${t.db} · ${t.type === 'VIEW' ? 'view' : 'tabel'}` }),
      ]));
      item.append(h('span', { class: 'right', html: ICONS.chevronRight, style: { color: 'var(--text-mute)' } }));
      list.append(item);
    }
    tc.body.append(list);
    wrap.append(tc);
  }

  if (q && !filtered.length && !hits.tables.length) {
    wrap.append(emptyState(
      ICONS.search,
      'Tidak ada hasil',
      `Tidak ada database atau tabel yang cocok dengan “${ctx.params.q}”.`,
      null
    ));
  }

  root.replaceChildren(wrap);
};

function dropDatabaseDialog(name, onDone) {
  Modal.confirm({
    title: 'Hapus Database?',
    message: `Semua tabel, data, indeks, view, dan trigger di “${name}” akan dihapus permanen. Tindakan ini tidak dapat dibatalkan.`,
    confirmLabel: 'Hapus Permanen',
    danger: true,
    requireToken: name,
    detail: `DROP DATABASE \`${name}\`;`,
  }).then(async (ok) => {
    if (!ok) return;
    try {
      await api('db.drop', { name, confirm: name }, { toast: true });
      if (state.currentDb === name) state.currentDb = '';
      await refreshDatabases();
      onDone && onDone();
    } catch (e) {
      toast('error', 'Gagal menghapus', e.message);
    }
  });
}

function exportDatabaseDialog(db) {
  Modal.form({
    title: `Ekspor Database “${db}”`,
    icon: ICONS.download, iconType: 'ok',
    fields: [
      { name: 'includeData', label: 'Sertakan data (INSERT)', type: 'checkbox', value: true },
      { name: 'note', label: 'Format', type: 'select', value: 'sql', options: [{ value: 'sql', label: 'SQL (standar)' }], hint: 'Ekspor seluruh database selalu berformat SQL.' },
    ],
    submitLabel: 'Unduh .sql',
    onSubmit: async (v) => {
      downloadFile('export.database', { db, includeData: v.includeData, format: 'sql' }, `${db}.sql`);
      toast('info', 'Ekspor dimulai', `File ${db}.sql sedang disiapkan…`);
    },
  });
}

function downloadFile(action, args, filename) {
  const q = new URLSearchParams({ action, csrf: state.csrf });
  for (const [k, v] of Object.entries(args || {})) {
    if (v === null || v === undefined) continue;
    q.set(k, typeof v === 'boolean' ? (v ? '1' : '0') : String(v));
  }
  const a = h('a', { href: `api.php?${q.toString()}`, download: filename || '', style: { display: 'none' } });
  document.body.append(a);
  a.click();
  setTimeout(() => a.remove(), 1500);
}

/* =============================== DB =================================== */

Views.db = async function (root, ctx) {
  const db = ctx.params.db || state.currentDb;
  if (!db) { navigate('databases', {}, true); return; }
  state.currentDb = db;
  root.replaceChildren(loadingView(`Memuat tabel di ${db}…`));

  let data;
  try { data = await api('table.list', { db }); } catch (e) { root.replaceChildren(errorView(e.message)); return; }
  const q = (ctx.params.q || '').toLowerCase();
  const tables = (data.tables || []).filter((t) => !q || t.name.toLowerCase().includes(q));

  const wrap = h('div');
  wrap.append(pageHead(
    db,
    `${data.tables.length} objek · klik tabel untuk membuka struktur & data`,
    [
      btn('Buat Tabel', { icon: ICONS.plus, kind: 'btn-primary', onClick: () => createTableDialog(db, () => Views.db(root, ctx)) }),
      btn('Ekspor Database', { icon: ICONS.download, onClick: () => exportDatabaseDialog(db) }),
      btn('Impor SQL', { icon: ICONS.upload, onClick: () => importSqlDialog(db, () => Views.db(root, ctx)) }),
      btn('Muat Ulang', { icon: ICONS.refresh, onClick: () => Views.db(root, ctx) }),
    ]
  ));

  // Tab: Tabel | View | Routine
  const activeTab = ctx.params.tab || 'tables';
  const tabBar = h('div', { class: 'flex gap-8 mb-16', style: { display: 'flex', gap: '8px', marginBottom: '16px' } });
  const tabs = [
    { id: 'tables', label: `📋 Tabel (${data.tables.filter(t => (t.type || '') !== 'VIEW').length})` },
    { id: 'views', label: '👁️ Views' },
    { id: 'routines', label: '⚙️ Routines' },
    { id: 'events', label: '⏰ Events' },
  ];
  for (const t of tabs) {
    tabBar.append(btn(t.label, {
      kind: activeTab === t.id ? 'btn-primary' : 'btn-ghost', size: 'btn-sm',
      onClick: () => navigate('db', { db, tab: t.id }),
    }));
  }
  wrap.append(tabBar);

  if (activeTab === 'views') { renderViewsTab(wrap, db, root, ctx); root.replaceChildren(wrap); return; }
  if (activeTab === 'routines') { renderRoutinesTab(wrap, db, root, ctx); root.replaceChildren(wrap); return; }
  if (activeTab === 'events') { renderEventsTab(wrap, db, root, ctx); root.replaceChildren(wrap); return; }

  const bar = h('div', { class: 'toolbar' });
  const search = h('input', { class: 'input search', type: 'search', placeholder: 'Filter tabel…', value: ctx.params.q || '' });
  search.addEventListener('input', debounce(() => {
    const v = search.value.trim();
    navigate('db', { db, q: v }, true);
    const items = $$('.list-item', root);
    items.forEach((it) => {
      it.style.display = !v || it.dataset.name.toLowerCase().includes(v) ? '' : 'none';
    });
  }, 220));
  bar.append(search, h('span', { class: 'spacer' }));
  bar.append(btn('Optimalkan Semua', {
    kind: 'btn-outline', size: 'btn-sm', onClick: async () => {
      try {
        const r = await api('db.optimize', { db }, { toast: true });
        toast('success', 'Selesai', `${r.optimized} tabel dioptimalkan.`);
      } catch (e) { toast('error', 'Gagal', e.message); }
    },
  }));
  bar.append(btn('Periksa Integritas', {
    kind: 'btn-outline', size: 'btn-sm', onClick: async () => {
      try {
        const r = await api('db.check', { db });
        const bad = (r.results || []).filter((x) => !x.ok);
        Modal.alert({
          title: 'Hasil Pemeriksaan',
          icon: bad.length ? ICONS.alert : ICONS.check,
          iconType: bad.length ? 'warn' : 'ok',
          message: bad.length
            ? `${bad.length} dari ${r.total} tabel bermasalah.`
            : `Semua ${r.total} tabel dalam kondisi baik.`,
          detail: (r.results || []).map((x) => `${x.ok ? '✔' : '✘'} ${x.table} — ${x.status}`).join('\n'),
        });
      } catch (e) { toast('error', 'Gagal', e.message); }
    },
  }));

  const c = card(`Tabel di ${db}`, { icon: ICONS.table, sub: `${tables.length} ditampilkan`, tight: true });
  c.body.replaceChildren(bar);

  if (!tables.length) {
    c.body.append(emptyState(
      ICONS.table, q ? 'Tidak ada tabel cocok' : 'Belum ada tabel',
      q ? 'Coba kata kunci lain.' : `Buat tabel pertama di database ${db}.`,
      q ? null : btn('Buat Tabel', { icon: ICONS.plus, kind: 'btn-primary', onClick: () => createTableDialog(db, () => Views.db(root, ctx)) })
    ));
  } else {
    const list = h('div');
    for (const t of tables) {
      const isView = String(t.type).toUpperCase() === 'VIEW';
      const item = h('div', {
        class: 'list-item', dataset: { name: t.name }, style: { cursor: 'pointer' },
        onclick: () => navigate('table', { db, table: t.name, tab: 'structure' }),
      });
      item.append(h('div', { class: 'db-icon ' + (isView ? 'view' : 'table'), html: isView ? ICONS.eye : ICONS.table }));
      item.append(h('div', { class: 'li-main' }, [
        h('div', { class: 'li-title' }, [
          h('span', { text: t.name }),
          isView ? h('span', { class: 'badge info', text: 'VIEW' }) : h('span', { class: 'badge', text: t.engine || '—' }),
          t.comment ? h('span', { class: 'badge pill', text: t.comment.slice(0, 40) }) : null,
        ]),
        h('div', { class: 'li-sub', text: `${fmtNum(t.row_estimate)} baris · ${fmtBytes(Number(t.data_length || 0) + Number(t.index_length || 0))} · ${t.collation || ''}` }),
      ]));
      const actions = h('div', { class: 'li-actions' });
      if (!isView) {
        actions.append(iconBtn(ICONS.eye, {
          title: 'Jelajahi data', onClick: (e) => { e.stopPropagation(); navigate('table', { db, table: t.name, tab: 'data' }); },
        }));
        actions.append(iconBtn(ICONS.play, {
          title: 'Kueri', onClick: (e) => { e.stopPropagation(); navigate('sql', { db, sql: `SELECT * FROM \`${db}\`.\`${t.name}\` LIMIT 100;` }); },
        }));
      }
      actions.append(iconBtn(ICONS.chevronRight, { title: 'Buka' }));
      item.append(actions);
      list.append(item);
    }
    c.body.append(list);
  }
  wrap.append(c);
  root.replaceChildren(wrap);
};

/* =============================== TABEL ================================ */

const COL_TYPES = [
  'INT', 'BIGINT', 'SMALLINT', 'TINYINT', 'MEDIUMINT', 'DECIMAL(10,2)', 'FLOAT', 'DOUBLE',
  'VARCHAR(255)', 'VARCHAR(100)', 'VARCHAR(50)', 'TEXT', 'MEDIUMTEXT', 'LONGTEXT', 'CHAR(1)',
  'DATE', 'DATETIME', 'TIMESTAMP', 'TIME', 'YEAR', 'BOOLEAN', 'JSON', 'BLOB', 'ENUM(\'a\',\'b\')',
];

function createTableDialog(db, onDone) {
  const cols = [
    { name: 'id', type: 'BIGINT', pk: true, auto: true, nullable: false },
    { name: '', type: 'VARCHAR(255)', nullable: true },
  ];

  const body = h('div', { class: 'modal-form' });
  const nameInput = h('input', { class: 'input', placeholder: 'nama_tabel', style: { width: '100%' } });
  body.append(h('div', { class: 'field' }, [h('label', { text: 'Nama tabel *' }), nameInput]));

  const colWrap = h('div', { class: 'modal-form' });
  body.append(h('div', { class: 'field' }, [h('label', { text: 'Kolom' }), colWrap]));

  const renderCols = () => {
    colWrap.replaceChildren();
    cols.forEach((col, i) => {
      const row = h('div', { class: 'form-row three', style: { marginBottom: '8px', alignItems: 'center' } });
      const nm = h('input', { class: 'input', placeholder: 'nama_kolom', value: col.name, style: { width: '100%' }, oninput: (e) => { col.name = e.target.value; } });
      const ty = h('select', { class: 'select', style: { width: '100%' }, onchange: (e) => { col.type = e.target.value; } });
      for (const t of COL_TYPES) {
        const o = h('option', { value: t, text: t });
        if (t === col.type) o.selected = true;
        ty.append(o);
      }
      if (!COL_TYPES.includes(col.type)) ty.prepend(h('option', { value: col.type, text: col.type, selected: true }));
      const checks = h('div', { class: 'flex', style: { gap: '10px' } });
      const mk = (label, key) => {
        const cb = h('input', { type: 'checkbox', onchange: (e) => { col[key] = e.target.checked; } });
        cb.checked = !!col[key];
        return h('label', { class: 'check', style: { fontSize: '12px' } }, [cb, h('span', { text: label })]);
      };
      checks.append(mk('PK', 'pk'), mk('Auto', 'auto'), mk('Null', 'nullable'));
      const del = iconBtn(ICONS.trash, {
        kind: 'btn-soft-danger', title: 'Hapus kolom',
        onClick: () => { if (cols.length > 1) { cols.splice(i, 1); renderCols(); } },
      });
      row.append(nm, ty, h('div', { class: 'flex' }, [checks, del]));
      colWrap.append(row);
    });
  };
  renderCols();

  body.append(btn('Tambah Kolom', {
    icon: ICONS.plus, kind: 'btn-outline', size: 'btn-sm',
    onClick: () => { cols.push({ name: '', type: 'VARCHAR(255)', nullable: true }); renderCols(); },
  }));

  const errBox = h('div', { class: 'error-text', hidden: true });
  body.append(errBox);

  Modal.open({
    title: `Buat Tabel di ${db}`,
    body, icon: ICONS.table, iconType: 'question', size: 'wide',
    buttons: [
      { label: 'Batal', class: 'btn-ghost' },
      {
        label: 'Buat Tabel', class: 'btn-primary', keepOpen: true,
        onClick: async (b) => {
          errBox.hidden = true;
          const name = nameInput.value.trim();
          if (!/^[A-Za-z0-9_]+$/.test(name)) { errBox.hidden = false; errBox.textContent = 'Nama tabel hanya huruf, angka, dan underscore.'; return; }
          const clean = cols.filter((c) => c.name.trim());
          if (!clean.length) { errBox.hidden = false; errBox.textContent = 'Minimal satu kolom.'; return; }
          b.disabled = true;
          try {
            await api('table.create', {
              db, name,
              columns: clean.map((c) => ({ name: c.name.trim(), type: c.type, pk: c.pk, auto: c.auto, nullable: c.nullable })),
            }, { toast: true });
            Modal.close(true);
            onDone && onDone();
          } catch (e) {
            errBox.hidden = false;
            errBox.textContent = e.message;
            b.disabled = false;
          }
        },
      },
    ],
  });
}

Views.table = async function (root, ctx) {
  const db = ctx.params.db;
  const table = ctx.params.table;
  const tab = ctx.params.tab || 'structure';
  if (!db || !table) { navigate('databases', {}, true); return; }

  const wrap = h('div');
  wrap.append(pageHead(
    table,
    `Database ${db}`,
    [
      btn('Struktur', { kind: tab === 'structure' ? 'btn-primary' : 'btn-ghost', onClick: () => navigate('table', { db, table, tab: 'structure' }) }),
      btn('Data', { kind: tab === 'data' ? 'btn-primary' : 'btn-ghost', onClick: () => navigate('table', { db, table, tab: 'data' }) }),
      btn('SQL', { kind: tab === 'sql' ? 'btn-primary' : 'btn-ghost', onClick: () => navigate('table', { db, table, tab: 'sql' }) }),
      btn('Operasi', { kind: tab === 'ops' ? 'btn-primary' : 'btn-ghost', onClick: () => navigate('table', { db, table, tab: 'ops' }) }),
      btn('← Kembali', { kind: 'btn-outline', onClick: () => navigate('db', { db }) }),
    ]
  ));
  setBreadcrumb([
    { label: 'Database', view: 'databases' },
    { label: db, view: 'db', params: { db } },
    { label: table },
  ]);

  const body = h('div');
  wrap.append(body);
  root.replaceChildren(wrap);

  if (tab === 'structure') return renderStructure(body, db, table, ctx);
  if (tab === 'data') return renderData(body, db, table, ctx);
  if (tab === 'sql') return renderTableSql(body, db, table);
  return renderOps(body, db, table, ctx);
};

async function renderStructure(body, db, table, ctx) {
  body.replaceChildren(loadingView('Memuat struktur tabel…'));
  let d;
  try { d = await api('table.structure', { db, table }); } catch (e) { body.replaceChildren(errorView(e.message)); return; }

  const st = d.status || {};
  const wrap = h('div');

  // Ringkasan
  const info = card('Ringkasan Tabel', { icon: ICONS.info });
  info.body.append(h('div', { class: 'kv-grid' }, [
    kv('Engine', st.Engine || '—'),
    kv('Baris', fmtNum(st.Rows)),
    kv('Ukuran data', fmtBytes(st.Data_length)),
    kv('Ukuran indeks', fmtBytes(st.Index_length)),
    kv('Auto increment', st.Auto_increment || '—'),
    kv('Collation', st.Collation || '—'),
    kv('Dibuat', fmtDate(st.Create_time)),
    kv('Diperbarui', fmtDate(st.Update_time)),
  ]));
  wrap.append(info);

  // Kolom
  const colCard = card(`Kolom (${d.columns.length})`, {
    icon: ICONS.table,
    actions: [btn('Tambah Kolom', { icon: ICONS.plus, kind: 'btn-primary', size: 'btn-sm', onClick: () => alterDialog(db, table, 'ADD_COLUMN', () => renderStructure(body, db, table, ctx)) })],
  });
  const table1 = h('table', { class: 'data' });
  table1.append(h('thead', {}, [h('tr', {}, [
    h('th', { text: '#' }), h('th', { text: 'Nama' }), h('th', { text: 'Tipe' }),
    h('th', { text: 'Null' }), h('th', { text: 'Default' }), h('th', { text: 'Key' }),
    h('th', { text: 'Ekstra' }), h('th', { text: 'Komentar' }), h('th', { text: '' }),
      ])]));
  const tb1 = h('tbody');
  d.columns.forEach((c, i) => {
    tb1.append(h('tr', {}, [
      h('td', { class: 'num', text: String(i + 1) }),
      h('td', { class: 'mono', style: { fontWeight: '600' }, text: c.Field }),
      h('td', { class: 'mono small', text: String(c.Type).toUpperCase() }),
      h('td', {}, [c.Null === 'YES' ? h('span', { class: 'badge ok', text: 'YES' }) : h('span', { class: 'badge', text: 'NO' })]),
      h('td', { class: 'mono small', text: c.Default === null ? (c.Null === 'YES' ? 'NULL' : '—') : String(c.Default) }),
      h('td', {}, [c.Key ? h('span', { class: 'badge ' + (c.Key === 'PRI' ? 'primary' : c.Key === 'UNI' ? 'info' : ''), text: c.Key }) : h('span', { class: 'muted', text: '—' })]),
      h('td', { class: 'small', text: c.Extra || '—' }),
      h('td', { class: 'small muted', text: c.Comment || '—' }),
      h('td', {}, [h('div', { class: 'row-actions' }, [
        iconBtn(ICONS.edit, { title: 'Ubah', onClick: () => alterDialog(db, table, 'MODIFY_COLUMN', () => renderStructure(body, db, table, ctx), c) }),
        iconBtn(ICONS.trash, { title: 'Hapus', onClick: async () => {
          const ok = await Modal.confirm({ title: 'Hapus kolom?', message: `Kolom “${c.Field}” beserta seluruh datanya akan dihapus permanen.`, confirmLabel: 'Hapus', danger: true, requireToken: c.Field });
          if (!ok) return;
          try {
            await api('table.alter', { db, table, ops: [{ action: 'DROP_COLUMN', name: c.Field }] }, { toast: true });
            renderStructure(body, db, table, ctx);
          } catch (e) { toast('error', 'Gagal', e.message); }
        } }),
      ])]),
    ]));
  });
  table1.append(tb1);
  colCard.body.append(h('div', { class: 'table-wrap' }, [table1]));
  wrap.append(colCard);

  // Indeks
  const idxCard = card(`Indeks (${d.indexes.length})`, {
    icon: ICONS.key,
    actions: [btn('Tambah Indeks', { icon: ICONS.plus, kind: 'btn-primary', size: 'btn-sm', onClick: () => alterDialog(db, table, 'ADD_INDEX', () => renderStructure(body, db, table, ctx)) })],
  });
  if (!d.indexes.length) {
    idxCard.body.append(h('p', { class: 'muted mb-0', text: 'Belum ada indeks pada tabel ini.' }));
  } else {
    const table2 = h('table', { class: 'data' });
    table2.append(h('thead', {}, [h('tr', {}, [
      h('th', { text: 'Nama' }), h('th', { text: 'Tipe' }), h('th', { text: 'Kolom' }), h('th', { text: '' }),
    ])]));
    const tb2 = h('tbody');
    for (const ix of d.indexes) {
      tb2.append(h('tr', {}, [
        h('td', { class: 'mono', style: { fontWeight: '600' }, text: ix.name }),
        h('td', {}, [h('span', {
          class: 'badge ' + (ix.primary ? 'primary' : ix.unique ? 'info' : ''),
          text: ix.primary ? 'PRIMARY' : ix.unique ? 'UNIQUE' : 'INDEX',
        }), ix.type ? h('span', { class: 'badge', text: ix.type }) : null]),
        h('td', { class: 'mono small', text: ix.columns.map((c) => c.column).join(', ') }),
        h('td', {}, [ix.primary ? null : iconBtn(ICONS.trash, {
          title: 'Hapus indeks',
          onClick: async () => {
            const ok = await Modal.confirm({ title: 'Hapus indeks?', message: `Indeks “${ix.name}” akan dihapus.`, confirmLabel: 'Hapus', danger: true });
            if (!ok) return;
            try {
              await api('table.alter', { db, table, ops: [{ action: 'DROP_INDEX', name: ix.name }] }, { toast: true });
              renderStructure(body, db, table, ctx);
            } catch (e) { toast('error', 'Gagal', e.message); }
          },
        })]),
      ]));
    }
    table2.append(tb2);
    idxCard.body.append(h('div', { class: 'table-wrap' }, [table2]));
  }
  wrap.append(idxCard);

  // Foreign key
  if ((d.foreignKeys || []).length) {
    const fkCard = card(`Foreign Key (${d.foreignKeys.length})`, { icon: ICONS.shield });
    const ft = h('table', { class: 'data' });
    ft.append(h('thead', {}, [h('tr', {}, [
      h('th', { text: 'Constraint' }), h('th', { text: 'Kolom' }), h('th', { text: 'Referensi' }),
      h('th', { text: 'On Delete' }), h('th', { text: 'On Update' }),
    ])]));
    const ftb = h('tbody');
    for (const fk of d.foreignKeys) {
      ftb.append(h('tr', {}, [
        h('td', { class: 'mono', text: fk.CONSTRAINT_NAME }),
        h('td', { class: 'mono', text: fk.COLUMN_NAME }),
        h('td', { class: 'mono', text: `${fk.REFERENCED_TABLE_NAME}.${fk.REFERENCED_COLUMN_NAME}` }),
        h('td', {}, [h('span', { class: 'badge', text: fk.DELETE_RULE })]),
        h('td', {}, [h('span', { class: 'badge', text: fk.UPDATE_RULE })]),
      ]));
    }
    ft.append(ftb);
    fkCard.body.append(h('div', { class: 'table-wrap' }, [ft]));
    wrap.append(fkCard);
  }

  // DDL
  const ddlCard = card('SQL Pembuatan Tabel', { icon: ICONS.file });
  ddlCard.body.append(highlightSql(d.ddl || '—'));
  ddlCard.body.append(h('div', { class: 'flex mt-16' }, [
    btn('Salin SQL', { icon: ICONS.copy, kind: 'btn-outline', size: 'btn-sm', onClick: () => {
      copyText(d.ddl || '').then(() => toast('success', 'Tersalin', 'SQL disalin ke clipboard.'));
    } }),
    btn('Jalankan di Editor', { kind: 'btn-outline', size: 'btn-sm', onClick: () => navigate('sql', { db, sql: d.ddl + ';' }) }),
  ]));
  wrap.append(ddlCard);

  body.replaceChildren(wrap);
}

function alterDialog(db, table, action, onDone, column = null) {
  const titles = {
    ADD_COLUMN: 'Tambah Kolom', MODIFY_COLUMN: 'Ubah Kolom', ADD_INDEX: 'Tambah Indeks',
    RENAME_COLUMN: 'Ubah Nama Kolom',
  };
  const fields = [];

  if (action === 'ADD_COLUMN' || action === 'MODIFY_COLUMN' || action === 'RENAME_COLUMN') {
    if (action === 'RENAME_COLUMN') fields.push({ name: 'old', label: 'Nama lama', value: column?.Field, required: true });
    if (action !== 'RENAME_COLUMN') fields.push({ name: 'name', label: 'Nama kolom', value: column?.Field || '', required: true, attrs: { readonly: action === 'MODIFY_COLUMN' ? '' : null } });
    else fields.push({ name: 'new', label: 'Nama baru', value: column?.Field || '', required: true });
    fields.push({
      name: 'type', label: 'Tipe data', type: 'select',
      value: String(column?.Type || 'VARCHAR(255)').toUpperCase(),
      options: COL_TYPES.map((t) => ({ value: t, label: t })),
    });
    fields.push({ name: 'nullable', label: 'Boleh NULL', type: 'checkbox', value: column ? column.Null === 'YES' : false });
    fields.push({ name: 'default', label: 'Default', value: column?.Default ?? '', placeholder: '(kosong = tanpa default)' });
    fields.push({ name: 'after', label: 'Setelah kolom', type: 'select', value: '', options: [{ value: '', label: '— posisi akhir —' }] });
  } else if (action === 'ADD_INDEX') {
    fields.push({ name: 'name', label: 'Nama indeks', required: true, placeholder: 'idx_kolom' });
    fields.push({ name: 'unique', label: 'Indeks unik', type: 'checkbox', value: false });
    fields.push({ name: 'columns', label: 'Kolom (pisahkan koma)', required: true, placeholder: 'id, email', span: false, full: true });
  }

  if (['ADD_COLUMN', 'MODIFY_COLUMN', 'RENAME_COLUMN'].includes(action)) {
    // isi opsi "setelah kolom"
    api('table.structure', { db, table }).then((d) => {
      const sel = $('select[name=after]');
      if (!sel) return;
      for (const c of d.columns) sel.append(h('option', { value: c.Field, text: c.Field }));
    }).catch(() => {});
  }

  Modal.form({
    title: titles[action] || action,
    icon: ICONS.edit, iconType: '',
    fields,
    submitLabel: 'Terapkan',
    onSubmit: async (v) => {
      let op;
      if (action === 'ADD_COLUMN') {
        op = { action, name: v.name.trim(), type: v.type, nullable: v.nullable, default: v.default, after: v.after, first: !v.after };
      } else if (action === 'MODIFY_COLUMN') {
        op = { action, name: column.Field, type: v.type, nullable: v.nullable, default: v.default };
      } else if (action === 'RENAME_COLUMN') {
        op = { action, old: v.old, new: v.new, type: v.type, nullable: v.nullable };
      } else if (action === 'ADD_INDEX') {
        op = { action, name: v.name.trim(), unique: v.unique, columns: v.columns.split(',').map((s) => s.trim()).filter(Boolean) };
      }
      await api('table.alter', { db, table, ops: [op] }, { toast: true });
      onDone && onDone();
    },
  });
}

/* ------------------------------ DATA --------------------------------- */

async function renderData(body, db, table, ctx) {
  body.replaceChildren(loadingView('Memuat data…'));
  const page = Number(ctx.params.page || 1);
  const perPage = Number(ctx.params.perPage || state.pageSize || 50);
  const sort = ctx.params.sort || '';
  const dir = ctx.params.dir || 'asc';
  const search = ctx.params.q || '';

  let d;
  try {
    d = await api('data.read', { db, table, page, perPage, sort, dir, search });
  } catch (e) {
    body.replaceChildren(errorView(e.message));
    return;
  }

  const wrap = h('div');
  const tableInfo = card(`${table}`, {
    icon: ICONS.table,
    sub: `${fmtNum(d.total)} baris · ${d.columns.length} kolom`,
    tight: true,
  });

  // Toolbar
  const toolbar = h('div', { class: 'toolbar' });
  const searchInput = h('input', { class: 'input search', type: 'search', placeholder: 'Cari di semua kolom…', value: search });
  let searchTimer;
  searchInput.addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
      navigate('table', { db, table, tab: 'data', q: searchInput.value.trim(), page: 1, perPage, sort, dir }, true);
      renderData(body, db, table, { params: { db, table, tab: 'data', q: searchInput.value.trim(), page: 1, perPage, sort, dir } });
    }, 380);
  });
  toolbar.append(searchInput);
  if (search) {
    toolbar.append(btn('✕ Filter', { kind: 'btn-outline', size: 'btn-sm', onClick: () => {
      navigate('table', { db, table, tab: 'data', page: 1, perPage, sort, dir }, true);
      renderData(body, db, table, { params: { db, table, tab: 'data', page: 1, perPage, sort, dir } });
    } }));
  }
  toolbar.append(h('span', { class: 'spacer' }));

  const perSel = h('select', { class: 'select' });
  for (const n of [10, 25, 50, 100, 200, 500]) {
    const o = h('option', { value: String(n), text: `${n} baris/hal` });
    if (n === perPage) o.selected = true;
    perSel.append(o);
  }
  perSel.addEventListener('change', () => {
    const np = Number(perSel.value);
    navigate('table', { db, table, tab: 'data', page: 1, perPage: np, sort, dir, q: search }, true);
    renderData(body, db, table, { params: { db, table, tab: 'data', page: 1, perPage: np, sort, dir, q: search } });
  });
  toolbar.append(perSel);

  toolbar.append(btn('Tambah Baris', {
    icon: ICONS.plus, kind: 'btn-primary', size: 'btn-sm',
    onClick: () => insertRowDialog(db, table, d, () => renderData(body, db, table, ctx)),
  }));
  toolbar.append(btn('Ekspor', {
    icon: ICONS.download, kind: 'btn-outline', size: 'btn-sm',
    onClick: () => exportTableDialog(db, table),
  }));
  toolbar.append(btn('Muat Ulang', {
    icon: ICONS.refresh, kind: 'btn-outline', size: 'btn-sm',
    onClick: () => renderData(body, db, table, ctx),
  }));
  tableInfo.body.replaceChildren(toolbar);

  // Tabel
  const t = h('table', { class: 'data' });
  const thead = h('thead');
  const hr = h('tr');
  hr.append(h('th', { style: { width: '44px' }, text: '#' }));
  const onSort = (col) => {
    const nd = sort === col && dir === 'asc' ? 'desc' : 'asc';
    navigate('table', { db, table, tab: 'data', page, perPage, sort: col, dir: nd, q: search }, true);
    renderData(body, db, table, { params: { db, table, tab: 'data', page, perPage, sort: col, dir: nd, q: search } });
  };
  for (const col of d.columns) {
    const label = col.name + (col.key ? ` ${col.key === 'PRI' ? '🔑' : ''}` : '');
    hr.append(sortableTh(label, col.name, sort, dir, onSort));
  }
  hr.append(h('th', { style: { width: '130px' }, text: 'Aksi' }));
  thead.append(hr);
  t.append(thead);

  const tbody = h('tbody');
  if (!d.rows.length) {
    tbody.append(h('tr', {}, [h('td', { colspan: String(d.columns.length + 2), style: { padding: '0' } },
      emptyState(ICONS.table, search ? 'Tidak ada baris cocok' : 'Tabel kosong',
        search ? 'Coba kata kunci lain atau bersihkan filter.' : 'Tambahkan baris pertama Anda.',
        search ? null : btn('Tambah Baris', { icon: ICONS.plus, kind: 'btn-primary', onClick: () => insertRowDialog(db, table, d, () => renderData(body, db, table, ctx)) }))
    )]));
  }
  d.rows.forEach((row, idx) => {
    const tr = h('tr');
    tr.append(h('td', { class: 'num muted', text: String((page - 1) * perPage + idx + 1) }));
    for (const col of d.columns) {
      tr.append(h('td', {}, [displayCell(row[col.name], col)]));
    }
    const actions = h('td');
    const rowActions = h('div', { class: 'row-actions' });
    rowActions.append(iconBtn(ICONS.edit, {
      title: 'Ubah baris',
      onClick: () => updateRowDialog(db, table, d, row, () => renderData(body, db, table, ctx)),
    }));
    rowActions.append(iconBtn(ICONS.copy, {
      title: 'Duplikat baris',
      onClick: async () => {
        try {
          await api('data.duplicate', { db, table, original: row }, { toast: true });
          renderData(body, db, table, ctx);
        } catch (e) { toast('error', 'Gagal', e.message); }
      },
    }));
    rowActions.append(iconBtn(ICONS.trash, {
      title: 'Hapus baris',
      onClick: async () => {
        const identity = d.pk.length
          ? d.pk.map((k) => `${k} = ${row[k]}`).join(', ')
          : d.columns.slice(0, 4).map((c) => `${c.name} = ${row[c.name]}`).join(', ');
        const ok = await Modal.confirm({
          title: 'Hapus baris ini?',
          message: 'Baris berikut akan dihapus permanen:',
          detail: identity,
          confirmLabel: 'Hapus', danger: true,
        });
        if (!ok) return;
        try {
          await api('data.delete', { db, table, original: row }, { toast: true });
          renderData(body, db, table, ctx);
        } catch (e) { toast('error', 'Gagal', e.message); }
      },
    }));
    actions.append(rowActions);
    tr.append(actions);
    tbody.append(tr);
  });
  t.append(tbody);

  const scroll = h('div', { class: 'table-wrap', style: { maxHeight: '58vh' } }, [t]);
  tableInfo.body.append(scroll);

  const goPage = (p) => {
    const np = Math.max(1, Math.min(d.totalPages, p));
    navigate('table', { db, table, tab: 'data', page: np, perPage, sort, dir, q: search }, true);
    renderData(body, db, table, { params: { db, table, tab: 'data', page: np, perPage, sort, dir, q: search } });
  };
  tableInfo.body.append(pager({ page: d.page, totalPages: d.totalPages, total: d.total, perPage: d.perPage, onPage: goPage }));

  wrap.append(tableInfo);
  body.replaceChildren(wrap);
}

function rowFormFields(d, row = null) {
  return d.columns.map((col) => {
    const isAuto = /auto_increment/i.test(col.extra || '');
    let value = row ? row[col.name] : '';
    if (value === null) value = '';
    const f = {
      name: col.name,
      label: col.name + (col.key === 'PRI' ? ' 🔑' : ''),
      type: 'text',
      value: value === null ? '' : String(value),
      hint: `${String(col.type).toUpperCase()}${col.null ? ' · NULL diizinkan' : ' · NOT NULL'}${isAuto ? ' · auto increment' : ''}`,
      span: false,
      full: true,
    };
    if (isAuto && !row) f.attrs = { readonly: '' };
    if (/^(TINYINT\(1\)|BOOLEAN|BOOL)$/i.test(col.type)) {
      f.type = 'select';
      f.options = [{ value: '1', label: '1 (true)' }, { value: '0', label: '0 (false)' }];
      f.value = String(value) === '1' ? '1' : '0';
    } else if (/^(DATE)$/i.test(col.type)) {
      f.type = 'date';
      f.value = value ? String(value).slice(0, 10) : '';
    } else if (/^(DATETIME|TIMESTAMP)$/i.test(col.type)) {
      f.type = 'datetime-local';
      f.value = value ? String(value).slice(0, 16).replace(' ', 'T') : '';
    } else if (/^(TEXT|MEDIUMTEXT|LONGTEXT|JSON)$/i.test(col.type)) {
      f.type = 'textarea';
    }
    return f;
  });
}

function valuesFromForm(v, d, original = null) {
  const out = {};
  for (const col of d.columns) {
    let val = v[col.name];
    if (val === undefined) continue;
    const isAuto = /auto_increment/i.test(col.extra || '');
    if (typeof val === 'string') {
      val = val.trim();
      // Kolom auto-increment yang dikosongkan tidak perlu dikirim (biarkan server mengisi)
      if (isAuto && val === '') continue;
      if (/^(DATE|DATETIME|TIMESTAMP|TIME|YEAR)$/i.test(col.type) && val === '') val = null;
      else if (val === '' && col.null) val = null;
      if (typeof val === 'string' && /^[A-Za-z]+T\d{2}:\d{2}/.test(val)) {
        val = val.replace('T', ' '); // datetime-local -> format MySQL
      }
      if (/^(INT|BIGINT|SMALLINT|TINYINT|MEDIUMINT|DECIMAL|FLOAT|DOUBLE|NUMERIC|YEAR)$/i.test(col.type) && val !== null && val !== '') {
        if (!/^-?\d+(\.\d+)?$/.test(val)) throw new ApiError(`Nilai “${col.name}” harus numerik.`);
      }
    }
    out[col.name] = val;
  }
  return out;
}

function insertRowDialog(db, table, d, onDone) {
  Modal.form({
    title: `Tambah Baris ke ${table}`,
    icon: ICONS.plus, iconType: 'ok',
    fields: rowFormFields(d),
    submitLabel: 'Sisipkan Baris',
    width: 'wide',
    onSubmit: async (v) => {
      const values = valuesFromForm(v, d);
      await api('data.insert', { db, table, values }, { toast: true });
      onDone && onDone();
    },
  });
}

function updateRowDialog(db, table, d, row, onDone) {
  Modal.form({
    title: `Ubah Baris #${d.pk.length ? row[d.pk[0]] : ''}`,
    icon: ICONS.edit, iconType: '',
    fields: rowFormFields(d, row),
    submitLabel: 'Simpan Perubahan',
    width: 'wide',
    onSubmit: async (v) => {
      const changes = valuesFromForm(v, d, row);
      const diff = {};
      let any = false;
      for (const [k, val] of Object.entries(changes)) {
        const orig = row[k];
        const a = val === null ? null : String(val);
        const b = orig === null ? null : String(orig);
        if (a !== b) { diff[k] = val; any = true; }
      }
      if (!any) throw new ApiError('Tidak ada perubahan untuk disimpan.');
      await api('data.update', { db, table, original: row, changes: diff }, { toast: true });
      onDone && onDone();
    },
  });
}

function exportTableDialog(db, table) {
  Modal.form({
    title: `Ekspor ${table}`,
    icon: ICONS.download, iconType: 'ok',
    fields: [
      { name: 'format', label: 'Format file', type: 'select', value: 'sql', options: [
        { value: 'sql', label: 'SQL (struktur + data)' },
        { value: 'csv', label: 'CSV (data saja)' },
        { value: 'json', label: 'JSON (data saja)' },
      ] },
      { name: 'limit', label: 'Batas baris', type: 'number', value: '0', hint: '0 = semua baris' },
    ],
    submitLabel: 'Unduh',
    onSubmit: async (v) => {
      downloadFile('export.table', { db, table, format: v.format, limit: Number(v.limit) || 0 }, `${db}_${table}.${v.format}`);
      toast('info', 'Ekspor dimulai', `Menyiapkan ${table}.${v.format}…`);
    },
  });
}

function renderTableSql(body, db, table) {
  const wrap = h('div');
  const c = card(`Editor SQL — ${table}`, { icon: ICONS.play });
  const sql = `SELECT *\nFROM \`${db}\`.\`${table}\`\nLIMIT 100;`;
  const ta = h('textarea', { spellcheck: 'false', placeholder: 'Tulis kueri SQL…' });
  ta.value = sql;
  const editor = h('div', { class: 'sql-editor' }, [ta]);

  const resultBox = h('div');
  const run = async () => {
    resultBox.replaceChildren(h('div', { class: 'view-loading' }, [h('div', { class: 'spinner big' }), h('p', { text: 'Menjalankan kueri…' })]));
    try {
      const r = await api('sql.run', { sql: ta.value, db });
      renderQueryResults(resultBox, r);
    } catch (e) {
      resultBox.replaceChildren(h('div', { class: 'result-error', text: e.message }));
    }
  };

  c.body.append(
    h('div', { class: 'flex flex-wrap', style: { marginBottom: '12px' } }, [
      btn('Jalankan', { icon: ICONS.play, kind: 'btn-primary', size: 'btn-sm', onClick: run }),
      btn('Format', { kind: 'btn-outline', size: 'btn-sm', onClick: async () => {
        try { const r = await api('sql.format', { sql: ta.value }); ta.value = r.sql; } catch (e) { /* abaikan */ }
      } }),
      h('span', { class: 'hint', text: 'Ctrl+Enter untuk menjalankan' }),
    ]),
    editor, resultBox
  );
  wrap.append(c);
  body.replaceChildren(wrap);
  run();
}

function renderQueryResults(container, r) {
  container.replaceChildren();
  const results = r.results || [];
  if (!results.length) {
    container.append(emptyState(ICONS.info, 'Tidak ada hasil', 'Kueri tidak mengembalikan apa pun.'));
    return;
  }
  for (const res of results) {
    const block = h('div', { class: 'result-block' });
    const head = h('div', { class: 'result-head' });
    head.append(h('span', { class: 'badge ' + (res.ok ? 'ok' : 'danger'), text: res.ok ? 'OK' : 'ERROR' }));
    head.append(h('span', { class: 'msg', text: res.ok ? (res.message || '') : res.error }));
    head.append(h('span', { class: 'badge', text: `${res.ms} ms` }));
    if (res.ok && res.type === 'select') {
      head.append(h('span', { class: 'badge info', text: `${fmtNum(res.rowCount)} baris` }));
      const dl = btn('CSV', {
        kind: 'btn-outline', size: 'btn-sm', onClick: () => {
          const csv = toCsv(res.columns.map((c) => c.name), res.rows);
          downloadBlob(csv, `${state.currentDb || 'query'}_hasil.csv`, 'text/csv;charset=utf-8');
        },
      });
      head.append(dl);
    }
    block.append(head);

    if (!res.ok) {
      block.append(h('div', { class: 'result-error', text: res.error }));
    } else if (res.type === 'select' && res.rows && res.rows.length) {
      const t = h('table', { class: 'data' });
      const thead = h('thead');
      const hr = h('tr');
      hr.append(h('th', { style: { width: '44px' }, text: '#' }));
      for (const col of res.columns) hr.append(h('th', { text: col.name }));
      thead.append(hr);
      t.append(thead);
      const tb = h('tbody');
      res.rows.forEach((row, i) => {
        const tr = h('tr');
        tr.append(h('td', { class: 'num muted', text: String(i + 1) }));
        for (const col of res.columns) {
          tr.append(h('td', {}, [displayCell(row[col.name], col)]));
        }
        tb.append(tr);
      });
      t.append(tb);
      block.append(h('div', { class: 'table-wrap', style: { maxHeight: '48vh' } }, [t]));
      if (res.truncated) {
        block.append(h('div', { class: 'result-head', style: { borderTop: '1px solid var(--border-soft)' } }, [
          h('span', { class: 'badge warn', text: 'Dipotong' }),
          h('span', { class: 'msg', text: res.message }),
        ]));
      }
    } else if (res.type === 'select') {
      block.append(h('div', { class: 'result-head' }, [h('span', { class: 'msg', text: '0 baris dikembalikan.' })]));
    }
    container.append(block);
  }
  if (r.totalMs !== undefined) {
    container.append(h('div', { class: 'flex mt-8' }, [
      h('span', { class: 'badge primary', text: `${r.count} statement · ${r.totalMs} ms total` }),
    ]));
  }
}

function toCsv(headers, rows) {
  const esc = (v) => {
    if (v === null || v === undefined) return '';
    const s = String(v);
    return /[",\n\r]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
  };
  const lines = [headers.map(esc).join(',')];
  for (const row of rows) lines.push(headers.map((hh) => esc(row[hh])).join(','));
  return '\uFEFF' + lines.join('\r\n');
}

function downloadBlob(content, filename, mime) {
  const blob = new Blob([content], { type: mime });
  const url = URL.createObjectURL(blob);
  const a = h('a', { href: url, download: filename });
  document.body.append(a);
  a.click();
  setTimeout(() => { a.remove(); URL.revokeObjectURL(url); }, 1200);
}

function renderOps(body, db, table, ctx) {
  const wrap = h('div');

  const ops = [
    { title: 'Ubah Nama Tabel', icon: ICONS.edit, desc: 'Ganti nama tabel tanpa kehilangan data.', run: () => renameTableDialog(db, table, () => Views.table(body.closest('.content'), ctx)) },
    { title: 'Salin Tabel', icon: ICONS.copy, desc: 'Buat salinan struktur, atau struktur + data.', run: () => copyTableDialog(db, table, () => Views.table(body.closest('.content'), ctx)) },
    { title: 'Optimalkan', icon: ICONS.zap, desc: 'Defrag tabel dan perbarui statistik.', run: () => maintain(db, table, 'OPTIMIZE') },
    { title: 'Periksa', icon: ICONS.shield, desc: 'Periksa integritas tabel.', run: () => maintain(db, table, 'CHECK') },
    { title: 'Perbaiki', icon: ICONS.refresh, desc: 'Perbaiki tabel yang rusak.', run: () => maintain(db, table, 'REPAIR') },
    { title: 'Analisis', icon: ICONS.layers, desc: 'Perbarui statistik distribusi data.', run: () => maintain(db, table, 'ANALYZE') },
  ];

  const grid = h('div', { class: 'grid-2' });
  for (const op of ops) {
    const c = card(op.title, { icon: op.icon });
    c.body.append(
      h('p', { class: 'muted', text: op.desc, style: { margin: '0 0 12px' } }),
      btn('Jalankan', { kind: 'btn-outline', size: 'btn-sm', onClick: op.run })
    );
    grid.append(c);
  }
  const opsHead = card('Operasi Tabel', { icon: ICONS.zap });
  opsHead.body.append(grid);
  wrap.append(opsHead);

  const danger = card('Zona Berbahaya', { icon: ICONS.alert });
  danger.body.append(
    h('p', { class: 'muted', text: 'Operasi di bawah ini menghapus data dan tidak dapat dibatalkan.', style: { margin: '0 0 14px' } }),
    h('div', { class: 'flex flex-wrap' }, [
      btn('Kosongkan Data (DELETE)', {
        kind: 'btn-soft-danger', onClick: async () => {
          const ok = await Modal.confirm({
            title: 'Kosongkan semua data?',
            message: `Seluruh baris di “${table}” akan dihapus, tetapi struktur tabel tetap ada.`,
            confirmLabel: 'Hapus Semua Baris', danger: true, requireToken: table,
          });
          if (!ok) return;
          try {
            const r = await api('table.empty', { db, table, confirm: table }, { toast: true });
            toast('success', 'Selesai', `${fmtNum(r.deleted)} baris dihapus.`);
          } catch (e) { toast('error', 'Gagal', e.message); }
        },
      }),
      btn('Truncate Tabel', {
        kind: 'btn-soft-danger', onClick: async () => {
          const ok = await Modal.confirm({
            title: 'Truncate tabel?',
            message: `“${table}” akan dikosongkan dan counter auto-increment direset.`,
            confirmLabel: 'Truncate', danger: true, requireToken: table,
          });
          if (!ok) return;
          try {
            await api('table.truncate', { db, table, confirm: table }, { toast: true });
            Views.table(body.closest('.content'), ctx);
          } catch (e) { toast('error', 'Gagal', e.message); }
        },
      }),
      btn('Hapus Tabel', {
        kind: 'btn-danger', onClick: async () => {
          const ok = await Modal.confirm({
            title: 'Hapus tabel permanen?',
            message: `Tabel “${table}” beserta seluruh data, indeks, dan trigger akan dihapus.`,
            confirmLabel: 'Hapus Tabel', danger: true, requireToken: table,
            detail: `DROP TABLE \`${db}\`.\`${table}\`;`,
          });
          if (!ok) return;
          try {
            await api('table.drop', { db, table, confirm: table }, { toast: true });
            navigate('db', { db });
          } catch (e) { toast('error', 'Gagal', e.message); }
        },
      }),
    ])
  );
  wrap.append(danger);
  body.replaceChildren(wrap);
}

async function maintain(db, table, op) {
  try {
    const r = await api('table.maintenance', { db, table, op });
    Modal.alert({
      title: `${op} TABLE — hasil`,
      icon: ICONS.check, iconType: 'ok',
      message: 'Operasi selesai.',
      detail: (r.rows || []).map((row) => Object.entries(row).map(([k, v]) => `${k}: ${v}`).join('\n')).join('\n---\n'),
    });
  } catch (e) {
    toast('error', 'Gagal', e.message);
  }
}

function renameTableDialog(db, table, onDone) {
  Modal.prompt({
    title: 'Ubah Nama Tabel',
    message: `Masukkan nama baru untuk “${table}”.`,
    value: table,
    confirmLabel: 'Ubah Nama',
  }).then(async (name) => {
    if (!name || name === table) return;
    if (!/^[A-Za-z0-9_]+$/.test(name)) return toast('error', 'Nama tidak valid', 'Hanya huruf, angka, dan underscore.');
    try {
      await api('table.rename', { db, table, new: name }, { toast: true });
      navigate('table', { db, table: name, tab: 'structure' });
    } catch (e) { toast('error', 'Gagal', e.message); }
  });
}

function copyTableDialog(db, table, onDone) {
  Modal.form({
    title: `Salin Tabel ${table}`,
    icon: ICONS.copy, iconType: 'ok',
    fields: [
      { name: 'new', label: 'Nama salinan', required: true, placeholder: `${table}_copy` },
      { name: 'withData', label: 'Sertakan data', type: 'checkbox', value: true },
    ],
    submitLabel: 'Salin',
    onSubmit: async (v) => {
      const name = v.new.trim();
      if (!/^[A-Za-z0-9_]+$/.test(name)) throw new ApiError('Nama salinan tidak valid.');
      await api('table.copy', { db, table, new: name, withData: v.withData }, { toast: true });
      navigate('table', { db, table: name, tab: 'structure' });
    },
  });
}

/* =============================== SQL ================================== */

Views.sql = async function (root, ctx) {
  const wrap = h('div');
  wrap.append(pageHead('SQL Query', 'Tulis dan jalankan kueri SQL langsung ke server', [
    btn('Riwayat', { icon: ICONS.clock, onClick: () => showHistory() }),
    btn('Bersihkan', { kind: 'btn-outline', onClick: () => { $('#sqlInput').value = ''; $('#sqlResults').replaceChildren(); } }),
  ]));

  const c = card('Editor Kueri', { icon: ICONS.play, tight: true });

  const bar = h('div', { class: 'toolbar' });
  const dbSel = h('select', { class: 'select' });
  dbSel.append(h('option', { value: '', text: '— pilih database —' }));
  for (const d of state.databases) {
    const o = h('option', { value: d.name, text: d.name });
    if (d.name === (ctx.params.db || state.currentDb)) o.selected = true;
    dbSel.append(o);
  }
  dbSel.addEventListener('change', () => { state.currentDb = dbSel.value; });
  bar.append(h('span', { class: 'small muted', text: 'Database:' }), dbSel);
  bar.append(h('span', { class: 'spacer' }));
  bar.append(btn('Format', { kind: 'btn-outline', size: 'btn-sm', onClick: async () => {
    try { const r = await api('sql.format', { sql: $('#sqlInput').value }); $('#sqlInput').value = r.sql; } catch (e) { /* abaikan */ }
  } }));

  const ta = h('textarea', { id: 'sqlInput', spellcheck: 'false', placeholder: 'SELECT * FROM …' });
  ta.value = ctx.params.sql || `-- ${APP_NAME_LABEL} — editor SQL\nSELECT VERSION();`;

  // Autocomplete dropdown
  const acBox = h('div', {
    id: 'sqlAcBox',
    style: {
      display: 'none', position: 'absolute', zIndex: '100', background: 'var(--bg2, #1a1a2e)',
      border: '1px solid var(--border)', borderRadius: '8px', maxHeight: '220px', overflowY: 'auto',
      minWidth: '280px', boxShadow: '0 8px 24px rgba(0,0,0,.4)', padding: '4px 0',
    },
  });
  let acItems = [];
  let acIndex = -1;
  let acWord = '';

  function hideAc() { acBox.style.display = 'none'; acIndex = -1; }

  async function showAc(prefix) {
    try {
      const r = await api('sql.suggest', { prefix, db: dbSel.value || state.currentDb, limit: 20 });
      if (!r.suggestions.length) { hideAc(); return; }
      acItems = r.suggestions;
      acIndex = -1;
      acBox.replaceChildren();
      for (const s of r.suggestions) {
        const item = h('div', {
          style: {
            padding: '6px 12px', cursor: 'pointer', display: 'flex', gap: '8px', alignItems: 'center',
            fontSize: '13px', fontFamily: 'var(--mono, monospace)',
          },
        });
        const badge = h('span', {
          text: s.type === 'keyword' ? 'KW' : s.type === 'table' ? 'TBL' : 'COL',
          style: {
            fontSize: '10px', padding: '1px 5px', borderRadius: '4px', fontWeight: 'bold', flexShrink: '0',
            background: s.type === 'keyword' ? '#6366f133' : s.type === 'table' ? '#0ea5e933' : '#22c55e33',
            color: s.type === 'keyword' ? '#818cf8' : s.type === 'table' ? '#38bdf8' : '#4ade80',
          },
        });
        item.append(badge, h('span', { text: s.text }));
        if (s.detail && s.type === 'column') {
          item.append(h('span', { text: s.detail, style: { color: 'var(--muted)', fontSize: '11px', marginLeft: 'auto' } }));
        }
        item.addEventListener('mousedown', (e) => {
          e.preventDefault();
          insertAc(s.text);
        });
        acBox.append(item);
      }
      // Position
      const rect = ta.getBoundingClientRect();
      acBox.style.left = rect.left + 'px';
      acBox.style.top = (rect.bottom + 4) + 'px';
      acBox.style.position = 'fixed';
      acBox.style.display = 'block';
      document.body.append(acBox);
    } catch (e) { hideAc(); }
  }

  function insertAc(text) {
    const pos = ta.selectionStart;
    const before = ta.value.slice(0, pos);
    const after = ta.value.slice(pos);
    // Replace current word
    const wordMatch = before.match(/\w+$/);
    const wordStart = wordMatch ? pos - wordMatch[0].length : pos;
    ta.value = ta.value.slice(0, wordStart) + text + after;
    ta.selectionStart = ta.selectionEnd = wordStart + text.length;
    hideAc();
    ta.focus();
  }

  ta.addEventListener('input', () => {
    const pos = ta.selectionStart;
    const before = ta.value.slice(0, pos);
    const m = before.match(/(\w+)$/);
    if (m && m[1].length >= 2) {
      acWord = m[1];
      showAc(acWord);
    } else {
      hideAc();
    }
  });

  ta.addEventListener('keydown', (e) => {
    if (acBox.style.display === 'block') {
      if (e.key === 'ArrowDown') { e.preventDefault(); acIndex = Math.min(acIndex + 1, acItems.length - 1); highlightAc(); return; }
      if (e.key === 'ArrowUp') { e.preventDefault(); acIndex = Math.max(acIndex - 1, 0); highlightAc(); return; }
      if (e.key === 'Enter' && acIndex >= 0) { e.preventDefault(); insertAc(acItems[acIndex].text); return; }
      if (e.key === 'Escape') { hideAc(); return; }
      if (e.key === 'Tab' && acIndex >= 0) { e.preventDefault(); insertAc(acItems[acIndex].text); return; }
    }
    if (e.key === 'Tab') {
      e.preventDefault();
      const s = ta.selectionStart;
      ta.value = ta.value.slice(0, s) + '  ' + ta.value.slice(ta.selectionEnd);
      ta.selectionStart = ta.selectionEnd = s + 2;
    }
    if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') { e.preventDefault(); runBtn.click(); }
  });

  ta.addEventListener('blur', () => setTimeout(hideAc, 150));

  function highlightAc() {
    const children = acBox.children;
    for (let i = 0; i < children.length; i++) {
      children[i].style.background = i === acIndex ? 'var(--accent, #6366f1)' : '';
      children[i].style.color = i === acIndex ? '#fff' : '';
    }
  }

  const results = h('div', { id: 'sqlResults', style: { padding: '0 16px 16px' } });

  const runBtn = btn('Jalankan Kueri', {
    icon: ICONS.play, kind: 'btn-primary',
    onClick: async () => {
      const sql = ta.value.trim();
      if (!sql) return toast('warning', 'Kosong', 'Tulis kueri terlebih dahulu.');
      runBtn.disabled = true;
      runBtn.querySelector('.btn-label') && (runBtn.querySelector('.btn-label').textContent = 'Menjalankan…');
      results.replaceChildren(h('div', { class: 'view-loading' }, [h('div', { class: 'spinner big' }), h('p', { text: 'Menjalankan kueri…' })]));
      try {
        const r = await api('sql.run', { sql, db: dbSel.value || state.currentDb });
        renderQueryResults(results, r);
        if (r.failed) toast('error', 'Kueri gagal', (r.results.find((x) => !x.ok) || {}).error || '');
        else toast('success', 'Berhasil', `${r.count} statement selesai dalam ${r.totalMs} ms.`);
      } catch (e) {
        results.replaceChildren(h('div', { class: 'result-error', text: e.message }));
        toast('error', 'Gagal', e.message);
      } finally {
        runBtn.disabled = false;
        const lbl = runBtn.querySelector('.btn-label');
        if (lbl) lbl.textContent = 'Jalankan Kueri';
      }
    },
  });
  const explainBtn = btn('EXPLAIN', {
    kind: 'btn-outline',
    onClick: async () => {
      const sql = ta.value.trim();
      if (!sql) return;
      try {
        const r = await api('sql.explain', { sql, db: dbSel.value || state.currentDb });
        const box = h('div', { class: 'result-block' });
        box.append(h('div', { class: 'result-head' }, [
          h('span', { class: 'badge info', text: 'EXPLAIN' }),
          h('span', { class: 'msg', text: 'Rencana eksekusi kueri' }),
        ]));
        const t = h('table', { class: 'data' });
        const hr = h('tr');
        for (const col of r.columns) hr.append(h('th', { text: col }));
        t.append(h('thead', {}, [hr]));
        const tb = h('tbody');
        for (const row of r.rows) {
          const tr = h('tr');
          for (const col of r.columns) tr.append(h('td', { class: 'mono small', text: String(row[col] ?? '—') }));
          tb.append(tr);
        }
        t.append(tb);
        box.append(h('div', { class: 'table-wrap' }, [t]));
        results.replaceChildren(box);
      } catch (e) { toast('error', 'EXPLAIN gagal', e.message); }
    },
  });

  bar.append(runBtn, explainBtn);
  c.body.append(bar, h('div', { class: 'sql-editor', style: { padding: '0 16px' } }, [ta]), results);

  wrap.append(c);

  const tips = card('Tips Keamanan & Pintasan', { icon: ICONS.shield });
  tips.body.append(
    h('div', { class: 'kv-grid' }, [
      kv('Ctrl + Enter', 'Jalankan kueri'),
      kv('Ctrl + K', 'Pencarian cepat'),
      kv('Mode baca-saja', 'Dapat diaktifkan di Pengaturan'),
      kv('Batas hasil', `${APP_MAX_ROWS} baris per kueri`),
    ])
  );
  wrap.append(tips);

  root.replaceChildren(wrap);
  setTimeout(() => ta.focus(), 80);
};

const APP_NAME_LABEL = 'DBMaster Studio';
const APP_MAX_ROWS = 1000;

async function showHistory() {
  try {
    const d = await api('sql.history', {});
    const items = d.items || [];
    const body = h('div');
    if (!items.length) {
      body.append(h('p', { class: 'muted', text: 'Belum ada riwayat kueri pada sesi ini.' }));
    } else {
      for (const it of items) {
        const row = h('div', { class: 'list-item', style: { cursor: 'pointer' }, onclick: () => {
          Modal.close(true);
          const ta = $('#sqlInput');
          if (ta) { ta.value = it.sql; ta.focus(); }
        } });
        row.append(h('div', { class: 'db-icon', html: ICONS.file }));
        row.append(h('div', { class: 'li-main' }, [
          h('div', { class: 'li-title' }, [
            h('span', { class: 'badge ' + (it.failed ? 'danger' : 'ok'), text: it.failed ? 'gagal' : 'ok' }),
            h('span', { class: 'muted small', text: fmtDate(it.at) }),
          ]),
          h('div', { class: 'li-sub', text: it.sql.replace(/\s+/g, ' ').slice(0, 140) }),
        ]));
        body.append(row);
      }
    }
    Modal.open({
      title: 'Riwayat Kueri', body, icon: ICONS.clock, iconType: 'ok', size: 'wide',
      buttons: [{ label: 'Tutup', class: 'btn-primary' }],
    });
  } catch (e) { toast('error', 'Gagal', e.message); }
}

/* =============================== BACKUP =============================== */

Views.backup = async function (root, ctx) {
  root.replaceChildren(loadingView('Memuat daftar backup…'));
  let data;
  try { data = await api('backup.list', {}); } catch (e) { root.replaceChildren(errorView(e.message)); return; }

  const wrap = h('div');
  wrap.append(pageHead('Backup & Impor', 'Cadangkan, pulihkan, dan impor database dalam format SQL', [
    btn('Buat Backup', { icon: ICONS.save, kind: 'btn-primary', onClick: () => createBackupDialog(() => Views.backup(root, ctx)) }),
    btn('Impor SQL', { icon: ICONS.upload, onClick: () => importSqlDialog(state.currentDb, () => Views.backup(root, ctx)) }),
    btn('Muat Ulang', { icon: ICONS.refresh, onClick: () => Views.backup(root, ctx) }),
  ]));

  const stat = h('div', { class: 'stat-grid' });
  stat.append(
    statCard({ label: 'File Backup', value: fmtNum(data.count), sub: 'tersimpan di data/backups', icon: ICONS.file, accent: '#38bdf8' }),
    statCard({ label: 'Total Ukuran', value: fmtBytes(data.totalSize), sub: data.writable ? 'lokasi dapat ditulis' : 'lokasi baca-saja', icon: ICONS.layers, accent: '#6366f1' }),
    statCard({ label: 'Database Aktif', value: state.currentDb || '—', sub: 'tujuan impor default', icon: ICONS.db, accent: '#34d399' }),
  );
  wrap.append(stat);

  const c = card('File Backup', { icon: ICONS.file, tight: true });
  if (!data.items.length) {
    c.body.append(emptyState(
      ICONS.file, 'Belum ada backup',
      'Buat backup pertama untuk melindungi data Anda dari kehilangan.',
      btn('Buat Backup', { icon: ICONS.save, kind: 'btn-primary', onClick: () => createBackupDialog(() => Views.backup(root, ctx)) })
    ));
  } else {
    const list = h('div');
    for (const f of data.items) {
      const item = h('div', { class: 'list-item' });
      item.append(h('div', { class: 'db-icon', html: ICONS.file }));
      item.append(h('div', { class: 'li-main' }, [
        h('div', { class: 'li-title' }, [
          h('span', { class: 'mono', text: f.name }),
          h('span', { class: 'badge ' + (f.gz ? 'info' : ''), text: f.gz ? 'GZIP' : 'SQL' }),
        ]),
        h('div', { class: 'li-sub', text: `${fmtBytes(f.size)} · ${fmtDate(new Date(f.mtime * 1000).toISOString())}` }),
      ]));
      const actions = h('div', { class: 'li-actions' });
      actions.append(btn('Unduh', { kind: 'btn-outline', size: 'btn-sm', icon: ICONS.download, onClick: () => downloadFile('backup.download', { name: f.name }, f.name) }));
      actions.append(btn('Pulihkan', {
        kind: 'btn-soft-danger', size: 'btn-sm',
        onClick: () => restoreBackupDialog(f.name, () => Views.backup(root, ctx)),
      }));
      actions.append(iconBtn(ICONS.trash, {
        title: 'Hapus',
        onClick: async () => {
          const ok = await Modal.confirm({
            title: 'Hapus file backup?',
            message: `“${f.name}” akan dihapus permanen.`,
            confirmLabel: 'Hapus', danger: true,
          });
          if (!ok) return;
          try { await api('backup.delete', { name: f.name }, { toast: true }); Views.backup(root, ctx); }
          catch (e) { toast('error', 'Gagal', e.message); }
        },
      }));
      item.append(actions);
      list.append(item);
    }
    c.body.append(list);
  }
  wrap.append(c);
  root.replaceChildren(wrap);
};

function createBackupDialog(onDone) {
  const dbs = state.databases.length ? state.databases : [];
  Modal.form({
    title: 'Buat Backup Database',
    icon: ICONS.save, iconType: 'ok',
    fields: [
      { name: 'db', label: 'Database', type: 'select', value: state.currentDb || (dbs[0]?.name ?? ''), options: dbs.map((d) => ({ value: d.name, label: d.name })) },
      { name: 'label', label: 'Label (opsional)', placeholder: 'sebelum-update' },
      { name: 'includeData', label: 'Sertakan data', type: 'checkbox', value: true },
      { name: 'gzip', label: 'Kompresi GZIP', type: 'checkbox', value: true },
    ],
    submitLabel: 'Buat Backup',
    onSubmit: async (v) => {
      if (!v.db) throw new ApiError('Pilih database.');
      const r = await api('backup.create', {
        db: v.db, label: v.label, includeData: v.includeData, gzip: v.gzip,
      });
      toast('success', 'Backup berhasil', r.message || `${r.name} · ${fmtBytes(r.size)}`);
      onDone && onDone();
      return r;
    },
  });
}

function restoreBackupDialog(name, onDone) {
  const dbs = state.databases;
  Modal.form({
    title: 'Pulihkan dari Backup',
    icon: ICONS.upload, iconType: 'warn',
    fields: [
      { name: 'file', label: 'File backup', type: 'select', value: name, options: [{ value: name, label: name }] },
      { name: 'db', label: 'Database tujuan', type: 'select', value: state.currentDb || (dbs[0]?.name ?? ''), options: dbs.map((d) => ({ value: d.name, label: d.name })), hint: 'Kosongkan = ikuti isi file' },
      { name: 'confirm', label: `Ketik nama file untuk konfirmasi`, placeholder: name, required: true, span: false, full: true },
    ],
    submitLabel: 'Pulihkan Sekarang',
    onSubmit: async (v) => {
      if (v.confirm.trim() !== name) throw new ApiError('Konfirmasi nama file tidak cocok.');
      const ok = await Modal.confirm({
        title: 'Pemulihan akan menimpa data?',
        message: `Struktur dan data di database “${v.db}” akan ditimpa oleh isi backup. Sebaikkan buat backup terbaru dulu.`,
        confirmLabel: 'Lanjutkan', danger: true,
      });
      if (!ok) throw new ApiError('Dibatalkan.', 400);
      const r = await api('backup.restore', { name, db: v.db, confirm: name });
      const body = h('div');
      body.append(h('p', { text: r.message }));
      body.append(h('div', { class: 'kv-grid' }, [
        kv('Statement', fmtNum(r.total)),
        kv('Berhasil', fmtNum(r.imported)),
        kv('Gagal', fmtNum(r.failed)),
        kv('Waktu', `${r.ms} ms`),
      ]));
      if (r.errors?.length) {
        body.append(h('div', { class: 'result-error', style: { marginTop: '12px' }, text: r.errors.map((e) => `#${e.index}: ${e.error}\n  ${e.sql}`).join('\n\n') }));
      }
      Modal.open({
        title: 'Hasil Pemulihan', body,
        icon: r.failed ? ICONS.alert : ICONS.check, iconType: r.failed ? 'warn' : 'ok',
        buttons: [{ label: 'Selesai', class: 'btn-primary', onClick: () => onDone && onDone() }],
      });
      return false;
    },
  });
}

function importSqlDialog(db, onDone) {
  const dbs = state.databases;
  const body = h('div', { class: 'modal-form' });
  const dbSel = h('select', { class: 'select' });
  for (const d of dbs) {
    const o = h('option', { value: d.name, text: d.name });
    if (d.name === (db || state.currentDb)) o.selected = true;
    dbSel.append(o);
  }
  body.append(h('div', { class: 'field' }, [h('label', { text: 'Database tujuan' }), dbSel]));

  const fileInput = h('input', { type: 'file', accept: '.sql,.txt,text/plain', class: 'input', style: { width: '100%', padding: '9px' } });
  body.append(h('div', { class: 'field' }, [h('label', { text: 'File SQL' }), fileInput]));

  const ta = h('textarea', { class: 'textarea', placeholder: '… atau tempel isi file SQL di sini', style: { minHeight: '150px' } });
  body.append(h('div', { class: 'field' }, [h('label', { text: 'Atau tempel SQL' }), ta]));

  const preview = h('div');
  body.append(preview);
  const errBox = h('div', { class: 'error-text', hidden: true });
  body.append(errBox);

  let content = '';
  fileInput.addEventListener('change', async () => {
    const f = fileInput.files?.[0];
    if (!f) return;
    if (f.size > 64 * 1024 * 1024) { errBox.hidden = false; errBox.textContent = 'File terlalu besar (maks 64 MB).'; return; }
    errBox.hidden = true;
    const text = await f.text();
    content = text;
    ta.value = text.slice(0, 200000);
    preview.replaceChildren(h('div', { class: 'badge info', text: `${f.name} · ${fmtBytes(f.size)} dimuat` }));
  });

  const getSql = () => (content || ta.value).trim();

  Modal.open({
    title: 'Impor File SQL',
    body, icon: ICONS.upload, iconType: 'question', size: 'wide',
    buttons: [
      { label: 'Batal', class: 'btn-ghost' },
      {
        label: 'Uji Dulu (dry-run)', class: 'btn-outline', keepOpen: true,
        onClick: async (b) => {
          errBox.hidden = true;
          const sql = getSql();
          if (!sql) { errBox.hidden = false; errBox.textContent = 'Tidak ada SQL untuk diuji.'; return; }
          b.disabled = true;
          try {
            const r = await api('import.sql', { db: dbSel.value, content: sql, source: 'text', dryRun: true });
            Modal.alert({
              title: 'Hasil Uji Impor',
              icon: ICONS.check, iconType: 'ok',
              message: `Ditemukan ${r.statements} statement untuk database “${r.db}”.`,
              detail: (r.preview || []).map((p) => `#${p.index} [${p.keyword}] ${p.sql}`).join('\n'),
              label: 'Kembali',
            });
          } catch (e) { errBox.hidden = false; errBox.textContent = e.message; }
          finally { b.disabled = false; }
        },
      },
      {
        label: 'Impor Sekarang', class: 'btn-primary', keepOpen: true,
        onClick: async (b) => {
          errBox.hidden = true;
          const sql = getSql();
          if (!sql) { errBox.hidden = false; errBox.textContent = 'Tidak ada SQL untuk diimpor.'; return; }
          const ok = await Modal.confirm({
            title: 'Jalankan SQL ini?',
            message: `Eksekusi SQL ke database “${dbSel.value}”? Beberapa perintah mungkin mengubah atau menghapus data.`,
            confirmLabel: 'Impor', danger: true,
          });
          if (!ok) return;
          b.disabled = true;
          b.textContent = 'Mengimpor…';
          try {
            const r = await api('import.sql', { db: dbSel.value, content: sql, source: 'text' });
            const resBody = h('div');
            resBody.append(h('p', { text: r.message }));
            resBody.append(h('div', { class: 'kv-grid' }, [
              kv('Total statement', fmtNum(r.total)),
              kv('Berhasil', fmtNum(r.imported)),
              kv('Gagal', fmtNum(r.failed)),
              kv('Waktu', `${r.ms} ms`),
            ]));
            if (r.errors?.length) {
              resBody.append(h('div', { class: 'result-error', style: { marginTop: '12px' }, text: r.errors.map((e) => `#${e.index}: ${e.error}`).join('\n') }));
            }
            Modal.close(false);
            Modal.open({
              title: 'Hasil Impor', body: resBody,
              icon: r.failed ? ICONS.alert : ICONS.check, iconType: r.failed ? 'warn' : 'ok',
              buttons: [{ label: 'Selesai', class: 'btn-primary', onClick: () => { Modal.close(true); onDone && onDone(); } }],
            });
          } catch (e) {
            errBox.hidden = false;
            errBox.textContent = e.message;
            b.disabled = false;
            b.textContent = 'Impor Sekarang';
          }
        },
      },
    ],
  });
}

/* ================================ USERS =============================== */

Views.users = async function (root, ctx) {
  root.replaceChildren(loadingView('Memuat user MySQL…'));
  let data;
  try { data = await api('mysqluser.list', {}); } catch (e) { root.replaceChildren(errorView(e.message)); return; }

  const wrap = h('div');
  wrap.append(pageHead('User MySQL', 'Kelola akun server dan hak aksesnya', [
    data.supported === false ? null : btn('Buat User', { icon: ICONS.plus, kind: 'btn-primary', onClick: () => createUserDialog(() => Views.users(root, ctx)) }),
    btn('Muat Ulang', { icon: ICONS.refresh, onClick: () => Views.users(root, ctx) }),
  ].filter(Boolean)));

  if (data.supported === false) {
    wrap.append(emptyState(
      ICONS.users,
      'Manajemen user tidak tersedia',
      'Server ini tidak menyediakan tabel sistem mysql.user (build minimal / tanpa skema mysql). Hak akses yang Anda miliki tetap bisa dilihat di menu Server → Hak Akses Saya.',
      btn('Lihat Hak Akses', { icon: ICONS.shield, kind: 'btn-primary', onClick: () => navigate('server', { tab: 'grants' }) })
    ));
    root.replaceChildren(wrap);
    return;
  }
  const c = card(`User (${data.rows.length})`, { icon: ICONS.users, tight: true });
  const table = h('table', { class: 'data' });
  table.append(h('thead', {}, [h('tr', {}, [
    h('th', { text: 'User' }), h('th', { text: 'Host' }), h('th', { text: 'Plugin' }),
    h('th', { text: 'Status' }), h('th', { text: 'Hak Akses' }), h('th', { text: '' }),
  ])]));
  const tb = h('tbody');
  for (const u of data.rows) {
    const isSelf = u.user === data.currentUser;
    tb.append(h('tr', {}, [
      h('td', { class: 'mono', style: { fontWeight: '600' }, text: u.user + (isSelf ? '  (Anda)' : '') }),
      h('td', { class: 'mono', text: u.host }),
      h('td', { class: 'small', text: u.plugin || '—' }),
      h('td', {}, [
        u.account_locked === 'YES' ? h('span', { class: 'badge danger', text: 'TERKUNCI' }) : h('span', { class: 'badge ok', text: 'AKTIF' }),
        u.password_expired === 'YES' ? h('span', { class: 'badge warn', text: 'SANDI KADALUARSA' }) : null,
      ]),
      h('td', { class: 'small' }, [
        h('span', { class: 'badge', text: `${(u.grants || []).length} grant` }),
      ]),
      h('td', {}, [h('div', { class: 'row-actions' }, [
        iconBtn(ICONS.eye, { title: 'Lihat hak akses', onClick: () => showGrants(u) }),
        iconBtn(ICONS.key, { title: 'Ganti sandi', onClick: () => changeUserPassword(u, () => Views.users(root, ctx)) }),
        iconBtn(ICONS.trash, {
          title: 'Hapus user', disabled: isSelf,
          onClick: async () => {
            const ok = await Modal.confirm({
              title: 'Hapus user MySQL?',
              message: `User “${u.user}”@"${u.host}" akan dihapus beserta seluruh hak aksesnya.`,
              confirmLabel: 'Hapus User', danger: true, requireToken: u.user,
            });
            if (!ok) return;
            try { await api('mysqluser.drop', { user: u.user, host: u.host, confirm: u.user }, { toast: true }); Views.users(root, ctx); }
            catch (e) { toast('error', 'Gagal', e.message); }
          },
        }),
      ])]),
    ]));
  }
  table.append(tb);
  c.body.append(h('div', { class: 'table-wrap' }, [table]));
  wrap.append(c);

  const tip = card('Catatan Keamanan', { icon: ICONS.shield });
  tip.body.append(h('ul', { style: { margin: '0', paddingLeft: '18px', color: 'var(--text-dim)' } }, [
    h('li', { text: 'Gunakan host spesifik (mis. 127.0.0.1) alih-alih % untuk user produksi.' }),
    h('li', { text: 'Berikan hak sesuai kebutuhan — hindari ALL PRIVILEGES pada user aplikasi.' }),
    h('li', { text: 'Kata sandi minimal 8 karakter dan sebaiknya berupa frasa acak.' }),
    h('li', { text: 'Rotasi sandi secara berkala melalui tombol kunci di setiap baris.' }),
  ]));
  wrap.append(tip);

  root.replaceChildren(wrap);
};

function showGrants(u) {
  const body = h('div');
  body.append(h('p', { text: `Hak akses untuk ${u.user}@"${u.host}":` }));
  const list = h('div', { class: 'chip-row' });
  for (const g of u.grants || []) list.append(h('span', { class: 'chip', style: { cursor: 'default' }, text: g }));
  body.append(list);
  Modal.open({
    title: 'Hak Akses (GRANTS)', body, icon: ICONS.key, iconType: 'ok', size: 'wide',
    buttons: [
      { label: 'Tutup', class: 'btn-ghost' },
      { label: 'Salin', class: 'btn-primary', onClick: () => copyText((u.grants || []).join(';\n')) },
    ],
  });
}

function createUserDialog(onDone) {
  const dbs = state.databases;
  Modal.form({
    title: 'Buat User MySQL',
    icon: ICONS.users, iconType: 'ok',
    fields: [
      { name: 'user', label: 'Username', required: true, placeholder: 'app_user' },
      { name: 'host', label: 'Host', value: '%', required: true, hint: '% = dari mana saja, 127.0.0.1 = lokal' },
      { name: 'password', label: 'Kata sandi', type: 'password', required: true, hint: 'Minimal 8 karakter', span: false, full: true },
      { name: 'grantAll', label: 'Hak penuh pada SEMUA database (admin)', type: 'checkbox', value: false },
      { name: 'databases', label: 'Atau pilih database', type: 'select', value: '', options: [{ value: '', label: '— tidak ada —' }, ...dbs.map((d) => ({ value: d.name, label: d.name }))], hint: 'Berikan hak penuh pada database terpilih' },
    ],
    submitLabel: 'Buat User',
    onSubmit: async (v) => {
      if (v.password.length < 8) throw new ApiError('Kata sandi minimal 8 karakter.');
      const args = { user: v.user.trim(), host: v.host.trim(), password: v.password, grantAll: v.grantAll };
      if (!v.grantAll && v.databases) args.databases = [v.databases];
      await api('mysqluser.create', args, { toast: true });
      onDone && onDone();
    },
  });
}

function changeUserPassword(u, onDone) {
  Modal.form({
    title: `Ganti Sandi ${u.user}`,
    icon: ICONS.key, iconType: 'warn',
    fields: [
      { name: 'password', label: 'Kata sandi baru', type: 'password', required: true, hint: 'Minimal 8 karakter', span: false, full: true },
      { name: 'repeat', label: 'Ulangi', type: 'password', required: true, span: false, full: true },
    ],
    submitLabel: 'Simpan Sandi',
    onSubmit: async (v) => {
      if (v.password !== v.repeat) throw new ApiError('Konfirmasi kata sandi tidak sama.');
      await api('mysqluser.password', { user: u.user, host: u.host, password: v.password }, { toast: true });
      onDone && onDone();
    },
  });
}

/* ================================= LOG =============================== */

Views.logs = async function (root, ctx) {
  root.replaceChildren(loadingView('Memuat log…'));
  let data;
  try { data = await api('log.read', { limit: 400 }); } catch (e) { root.replaceChildren(errorView(e.message)); return; }

  const wrap = h('div');
  wrap.append(pageHead('Log Aktivitas', 'Jejak audit operasi aplikasi & database', [
    btn('Muat Ulang', { icon: ICONS.refresh, onClick: () => Views.logs(root, ctx) }),
    btn('Unduh', { icon: ICONS.download, onClick: () => downloadBlob(data.lines.map((l) => l.raw).join('\n'), 'dbmaster.log', 'text/plain') }),
  ]));

  const c = card(`Entri Log (${data.count})`, { icon: ICONS.file, tight: true });
  const filter = h('input', { class: 'input search', type: 'search', placeholder: 'Filter log… (mis. drop, login, error)' });
  const listWrap = h('div', { style: { maxHeight: '64vh', overflow: 'auto' } });

  const paint = (q) => {
    listWrap.replaceChildren();
    const f = q.toLowerCase();
    const items = data.lines.filter((l) => !f || l.raw.toLowerCase().includes(f));
    if (!items.length) {
      listWrap.append(emptyState(ICONS.file, 'Tidak ada entri', 'Belum ada aktivitas tercatat atau filter tidak cocok.'));
      return;
    }
    for (const l of items) {
      listWrap.append(h('div', { class: 'log-line' }, [
        h('span', { class: 't', text: l.time }),
        h('span', { class: `lv ${l.level.toLowerCase()}`, text: l.level }),
        h('span', { class: 'ev', text: l.event }),
        h('span', { class: 'dt', text: l.raw.replace(/^\[[^\]]+\]\s+\S+\s+\S+\s*\|\s*(ip=[^\s|]+\s*\|\s*)?/, '') }),
      ]));
    }
  };
  filter.addEventListener('input', debounce(() => paint(filter.value), 200));

  c.body.append(h('div', { class: 'toolbar' }, [filter, h('span', { class: 'spacer' }), h('span', { class: 'muted small', text: data.file || 'data/app.log' })]));
  c.body.append(listWrap);
  wrap.append(c);
  root.replaceChildren(wrap);
  paint('');
};

/* =============================== SETTINGS ============================ */

Views.settings = async function (root, ctx) {
  root.replaceChildren(loadingView('Memuat pengaturan…'));
  let data;
  try { data = await api('settings.get', {}); } catch (e) { root.replaceChildren(errorView(e.message)); return; }
  const s = data.settings || {};

  const wrap = h('div');
  wrap.append(pageHead('Pengaturan', 'Konfigurasi tampilan, keamanan, dan perilaku aplikasi'));

  // Tampilan
  const appearance = card('Tampilan', { icon: ICONS.eye });
  const themeRow = h('div', { class: 'flex flex-wrap' });
  const mkTheme = (val, label) => btn(label, {
    kind: state.theme === val ? 'btn-primary' : 'btn-ghost',
    onClick: async () => {
      state.theme = val; applyTheme();
      await api('settings.save', { theme: val }).catch(() => {});
      Views.settings(root, ctx);
    },
  });
  themeRow.append(mkTheme('dark', 'Tema Gelap'), mkTheme('light', 'Tema Terang'));
  appearance.body.append(themeRow);

  const sizeRow = h('div', { class: 'flex flex-wrap mt-16' });
  sizeRow.append(h('span', { class: 'small muted', text: 'Baris per halaman:' }));
  const sizeSel = h('select', { class: 'select' });
  for (const n of [10, 25, 50, 100, 200, 500]) {
    const o = h('option', { value: String(n), text: String(n) });
    if (Number(s.page_size) === n) o.selected = true;
    sizeSel.append(o);
  }
  sizeSel.addEventListener('change', async () => {
    await api('settings.save', { page_size: Number(sizeSel.value) }, { toast: true });
  });
  sizeRow.append(sizeSel);
  appearance.body.append(sizeRow);
  wrap.append(appearance);

  // Keamanan
  const security = card('Keamanan', { icon: ICONS.shield });
  const toggles = [
    { key: 'readonly_session', label: 'Mode baca-saja', hint: 'Menolak semua operasi tulis (INSERT/UPDATE/DELETE/DDL) pada sesi ini.' },
    { key: 'allow_multi', label: 'Izinkan multi-statement', hint: 'Memungkinkan beberapa perintah SQL dikirim sekaligus pada editor.' },
    { key: 'confirm_destruct', label: 'Konfirmasi operasi berbahaya', hint: 'Selalu minta konfirmasi sebelum hapus/truncate.' },
  ];
  for (const t of toggles) {
    const cb = h('input', { type: 'checkbox' });
    cb.checked = !!s[t.key];
    cb.addEventListener('change', async () => {
      try {
        await api('settings.save', { [t.key]: cb.checked }, { toast: true });
        if (t.key === 'readonly_session') {
          toast(cb.checked ? 'warning' : 'success', 'Mode baca-saja', cb.checked ? 'Semua operasi tulis dinonaktifkan.' : 'Operasi tulis diaktifkan kembali.');
        }
      } catch (e) { toast('error', 'Gagal', e.message); cb.checked = !cb.checked; }
    });
    security.body.append(h('label', { class: 'check', style: { display: 'flex', alignItems: 'flex-start', marginBottom: '14px' } }, [
      cb,
      h('span', {}, [
        h('strong', { text: t.label, style: { display: 'block', color: 'var(--text)' } }),
        h('span', { class: 'hint', text: t.hint }),
      ]),
    ]));
  }
  security.body.append(h('div', { class: 'divider' }));
  security.body.append(h('div', { class: 'flex flex-wrap' }, [
    btn('Ubah Kata Sandi Aplikasi', { icon: ICONS.lock, kind: 'btn-outline', onClick: () => changePasswordDialog() }),
  ]));
  wrap.append(security);

  // Koneksi
  const conn = card('Koneksi Database', { icon: ICONS.db });
  conn.body.append(h('div', { class: 'kv-grid' }, [
    kv('Status', state.connected ? 'Terhubung' : 'Terputus'),
    kv('Host', state.connInfo ? `${state.connInfo.host || ''}:${state.connInfo.port || ''}` : '—'),
    kv('User', state.connInfo?.username || '—'),
    kv('Database aktif', state.currentDb || '—'),
  ]));
  conn.body.append(h('div', { class: 'flex mt-16 flex-wrap' }, [
    btn('Ganti Koneksi', { kind: 'btn-primary', onClick: async () => { if (await ensureConnection()) Views.settings(root, ctx); } }),
    btn('Daftar Profil', {
      kind: 'btn-outline',
      onClick: async () => {
        try {
          const d = await api('conn.list', {});
          const body = h('div');
          if (!d.profiles.length) body.append(h('p', { class: 'muted', text: 'Belum ada profil tersimpan.' }));
          for (const p of d.profiles) {
            body.append(h('div', { class: 'list-item' }, [
              h('div', { class: 'db-icon', html: ICONS.db }),
              h('div', { class: 'li-main' }, [
                h('div', { class: 'li-title', text: p.name }),
                h('div', { class: 'li-sub', text: `${p.username}@${p.host}:${p.port} ${p.database ? '· ' + p.database : ''}` }),
              ]),
              h('div', { class: 'li-actions' }, [
                btn('Pakai', { kind: 'btn-outline', size: 'btn-sm', onClick: async () => {
                  try { const r = await api('conn.use', { id: p.id }); applyConnection(r); Modal.close(true); Views.settings(root, ctx); }
                  catch (e) { toast('error', 'Gagal', e.message); }
                } }),
                iconBtn(ICONS.trash, { title: 'Hapus', onClick: async () => {
                  try { await api('conn.delete', { id: p.id }, { toast: true }); Modal.close(true); }
                  catch (e) { toast('error', 'Gagal', e.message); }
                } }),
              ]),
            ]));
          }
          Modal.open({
            title: 'Profil Koneksi', body, icon: ICONS.db, iconType: 'ok', size: 'wide',
            buttons: [{ label: 'Tutup', class: 'btn-primary', onClick: () => Views.settings(root, ctx) }],
          });
        } catch (e) { toast('error', 'Gagal', e.message); }
      },
    }),
  ]));
  wrap.append(conn);

  // Tentang & diagnostik
  const about = card('Tentang & Diagnostik', { icon: ICONS.info });
  about.body.append(h('div', { class: 'kv-grid' }, [
    kv('Aplikasi', `${APP_NAME_LABEL} v${state.version || '1.0.0'}`),
    kv('PHP', (window.PHP_VERSION || '-') + ' · ' + (window.PHP_SAPI || '')),
    kv('Direktori data', 'data/ (terlindungi .htaccess)'),
    kv('Backup dir', 'data/backups/'),
  ]));
  about.body.append(h('div', { class: 'flex mt-16 flex-wrap' }, [
    btn('Lihat Log', { kind: 'btn-outline', onClick: () => navigate('logs') }),
    btn('Info Server', { kind: 'btn-outline', onClick: () => navigate('server', { tab: 'variables' }) }),
  ]));
  wrap.append(about);

  // Zona berbahaya
  const danger = card('Zona Berbahaya', { icon: ICONS.alert });
  danger.body.append(
    h('p', { class: 'muted', text: 'Tindakan berikut memengaruhi seluruh aplikasi.', style: { margin: '0 0 14px' } }),
    h('div', { class: 'flex flex-wrap' }, [
      btn('Reset Pengaturan', {
        kind: 'btn-soft-danger', onClick: async () => {
          const ok = await Modal.confirm({ title: 'Reset pengaturan?', message: 'Semua pengaturan aplikasi kembali ke nilai awal.', confirmLabel: 'Reset', danger: true });
          if (!ok) return;
          await api('settings.save', { theme: 'dark', page_size: 50, readonly_session: false, allow_multi: true, confirm_destruct: true, grid_compact: false }, { toast: true });
          Views.settings(root, ctx);
        },
      }),
      btn('Keluar dari Semua Sesi', {
        kind: 'btn-danger', onClick: async () => {
          const ok = await Modal.confirm({ title: 'Keluar sekarang?', message: 'Anda akan keluar dari aplikasi.', confirmLabel: 'Keluar', danger: true });
          if (ok) logout();
        },
      }),
    ])
  );
  wrap.append(danger);

  root.replaceChildren(wrap);
};

/* ======================= FILE MANAGER ======================= */

Views.files = async function (root, ctx) {
  const currentPath = ctx.params.path || '';
  root.replaceChildren(loadingView('Memuat file…'));

  let data;
  try { data = await api('file.list', { path: currentPath }); } catch (e) { root.replaceChildren(errorView(e.message)); return; }

  const wrap = h('div');
  wrap.append(pageHead('File Manager', 'Jelajahi, edit, dan kelola file aplikasi', [
    btn('Folder Baru', { icon: ICONS.plus, kind: 'btn-outline', onClick: () => fileCreateDialog(currentPath, () => Views.files(root, ctx)) }),
    btn('File Baru', { icon: ICONS.plus, kind: 'btn-primary', onClick: () => fileCreateDialog(currentPath, () => Views.files(root, ctx), 'file') }),
    btn('Muat Ulang', { icon: ICONS.refresh, kind: 'btn-ghost', onClick: () => Views.files(root, ctx) }),
  ]));

  // Breadcrumb navigasi
  const bc = h('div', { class: 'flex flex-wrap items-center gap-6 mb-16', style: { marginBottom: '16px', display: 'flex', gap: '4px', alignItems: 'center' } });
  bc.append(btn('📁 Root', { kind: 'btn-ghost', size: 'btn-sm', onClick: () => navigate('files', { path: '' }) }));
  const parts = currentPath ? currentPath.split(/[\\/]+/).filter(Boolean) : [];
  let acc = '';
  parts.forEach((p, i) => {
    acc = acc ? acc + '/' + p : p;
    bc.append(h('span', { text: '›', class: 'muted' }));
    const isLast = i === parts.length - 1;
    if (isLast) {
      bc.append(h('strong', { text: p }));
    } else {
      bc.append(btn(p, { kind: 'btn-ghost', size: 'btn-sm', onClick: () => navigate('files', { path: acc }) }));
    }
  });
  wrap.append(bc);

  if (data.parent !== '' || currentPath !== '') {
    if (data.parent || currentPath) {
      wrap.append(h('div', { class: 'flex mb-8' }, [
        btn('⬆ Kembali', { kind: 'btn-outline', size: 'btn-sm', onClick: () => navigate('files', { path: data.parent }) }),
      ]));
    }
  }

  // Info
  wrap.append(h('p', { class: 'small muted', text: `${data.count} item · ${currentPath || 'root'}`, style: { margin: '0 0 12px' } }));

  if (data.items.length === 0) {
    wrap.append(emptyState(ICONS.file, 'Kosong', 'Tidak ada file atau folder di direktori ini.'));
  } else {
    const list = h('div', { class: 'card' });
    const body = h('div', { class: 'card-body tight' });
    for (const item of data.items) {
      const row = h('div', {
        class: 'list-item' + (item.type === 'dir' ? ' clickable' : ''),
        style: { display: 'flex', alignItems: 'center', gap: '10px', padding: '8px 12px', borderBottom: '1px solid var(--border)' },
      });

      const icon = item.type === 'dir' ? '📁' : fileExtIcon(item.ext);
      row.append(h('span', { text: icon, style: { fontSize: '18px', width: '24px', textAlign: 'center' } }));

      const main = h('div', { class: 'li-main', style: { flex: '1', minWidth: '0' } });
      const title = h('div', { class: 'li-title', text: item.name });
      if (item.type === 'dir') {
        title.style.cursor = 'pointer';
        title.addEventListener('click', () => navigate('files', { path: item.path }));
      } else {
        title.style.cursor = 'pointer';
        title.addEventListener('click', () => fileEditDialog(item.path, () => Views.files(root, ctx)));
      }
      main.append(title);
      main.append(h('div', { class: 'li-sub', text: `${item.type === 'dir' ? 'Folder' : fmtBytes(item.size)} · ${fmtDate(item.mtime * 1000)}` }));
      row.append(main);

      const actions = h('div', { class: 'li-actions', style: { display: 'flex', gap: '4px', flexShrink: '0' } });
      if (item.type === 'file') {
        actions.append(iconBtn(ICONS.eye, { title: 'Edit', onClick: (e) => { e.stopPropagation(); fileEditDialog(item.path, () => Views.files(root, ctx)); } }));
        actions.append(iconBtn(ICONS.download, { title: 'Unduh', onClick: (e) => { e.stopPropagation(); fileDownload(item.path); } }));
      }
      actions.append(iconBtn(ICONS.edit, {
        title: 'Rename', onClick: (e) => {
          e.stopPropagation();
          fileRenameDialog(item.path, item.name, () => Views.files(root, ctx));
        },
      }));
      actions.append(iconBtn(ICONS.trash, {
        title: 'Hapus', kind: 'danger', onClick: async (e) => {
          e.stopPropagation();
          const ok = await Modal.confirm({
            title: `Hapus "${item.name}"?`,
            message: item.type === 'dir' ? 'Direktori dan semua isinya akan dihapus permanen.' : 'File akan dihapus permanen.',
            confirmLabel: 'Hapus', danger: true, typeToConfirm: item.name,
          });
          if (!ok) return;
          try { await api('file.delete', { path: item.path }, { toast: true }); Views.files(root, ctx); }
          catch (err) { toast('error', 'Gagal', err.message); }
        },
      }));
      row.append(actions);
      body.append(row);
    }
    list.append(body);
    wrap.append(list);
  }

  root.replaceChildren(wrap);
};

function fileExtIcon(ext) {
  const map = {
    php: '🐘', js: '📜', css: '🎨', html: '🌐', htm: '🌐', json: '📦', md: '📝',
    txt: '📄', log: '📋', sql: '🗄️', ini: '⚙️', bat: '🖥️', sh: '🖥️', yml: '⚙️', yaml: '⚙️',
    xml: '📄', csv: '📊', gif: '🖼️', jpg: '🖼️', jpeg: '🖼️', png: '🖼️', svg: '🖼️', ico: '🖼️',
    zip: '🗜️', gz: '🗜️', tar: '🗜️', pdf: '📕', doc: '📘', docx: '📘',
  };
  return map[ext] || '📄';
}

function fileCreateDialog(basePath, onDone, type = 'dir') {
  Modal.form({
    title: type === 'dir' ? 'Folder Baru' : 'File Baru',
    icon: ICONS.plus,
    fields: [
      { key: 'name', label: 'Nama', placeholder: type === 'dir' ? 'folder-baru' : 'file-baru.txt', required: true },
    ],
    onSubmit: async (v) => {
      const path = basePath ? basePath + '/' + v.name : v.name;
      try {
        await api('file.create', { path, type }, { toast: true });
        Modal.close(true);
        onDone();
      } catch (e) { toast('error', 'Gagal', e.message); throw e; }
    },
  });
}

function fileRenameDialog(path, oldName, onDone) {
  Modal.form({
    title: 'Rename',
    icon: ICONS.edit,
    fields: [
      { key: 'name', label: 'Nama baru', value: oldName, required: true },
    ],
    onSubmit: async (v) => {
      const dir = path.includes('/') ? path.substring(0, path.lastIndexOf('/')) : '';
      const newPath = dir ? dir + '/' + v.name : v.name;
      try {
        await api('file.rename', { from: path, to: newPath }, { toast: true });
        Modal.close(true);
        onDone();
      } catch (e) { toast('error', 'Gagal', e.message); throw e; }
    },
  });
}

function fileEditDialog(path, onDone) {
  Modal.open({
    title: 'Edit File',
    icon: ICONS.edit,
    size: 'wide',
    body: h('div', { class: 'view-loading' }, [h('div', { class: 'spinner big' }), h('p', { text: 'Memuat file…' })]),
  });

  api('file.read', { path }).then((data) => {
    const body = h('div');
    body.append(h('p', { class: 'small muted', text: `${path} · ${fmtBytes(data.size)}`, style: { margin: '0 0 8px' } }));

    const ta = h('textarea', {
      class: 'sql-editor',
      style: { width: '100%', minHeight: '400px', fontFamily: 'var(--mono, monospace)', fontSize: '13px', padding: '12px', borderRadius: '8px', border: '1px solid var(--border)', background: 'var(--bg2, #1a1a2e)', color: 'var(--text, #e0e0e0)', resize: 'vertical' },
    });
    ta.value = data.content;
    ta.spellcheck = false;
    body.append(ta);

    Modal.open({
      title: `Edit: ${path}`,
      icon: ICONS.edit,
      size: 'wide',
      body,
      buttons: [
        { label: 'Batal', class: 'btn-ghost', onClick: () => Modal.close() },
        {
          label: 'Simpan', class: 'btn-primary', onClick: async () => {
            try {
              await api('file.write', { path, content: ta.value }, { toast: true });
              Modal.close(true);
              onDone();
            } catch (e) { toast('error', 'Gagal', e.message); }
          },
        },
      ],
    });
  }).catch((e) => {
    Modal.close(true);
    toast('error', 'Gagal', e.message);
  });
}

function fileDownload(path) {
  downloadFile('file.download', { path }, path.split('/').pop() || 'download');
}

/* ======================= LAYANAN ======================= */

Views.services = async function (root, ctx) {
  root.replaceChildren(loadingView('Memuat status layanan…'));

  let data;
  try { data = await api('svc.list', {}); } catch (e) { root.replaceChildren(errorView(e.message)); return; }

  const wrap = h('div');
  wrap.append(pageHead('Layanan Sistem', 'Kelola layanan server: MySQL, Apache, Nginx', [
    btn('Segarkan', { icon: ICONS.refresh, kind: 'btn-outline', onClick: () => Views.services(root, ctx) }),
  ]));

  // Info PHP
  wrap.append(h('div', { class: 'stat-grid mb-16', style: { marginBottom: '16px' } }, [
    statCard({ label: 'PHP Version', value: data.php || '—', icon: ICONS.cpu, accent: '#6366f1' }),
    statCard({ label: 'Layanan Terdeteksi', value: data.services.filter(s => s.found).length + ' / ' + data.services.length, icon: ICONS.server, accent: '#0ea5e9' }),
    statCard({ label: 'Layanan Aktif', value: data.services.filter(s => s.running).length, icon: ICONS.zap, accent: '#22c55e' }),
  ]));

  // Daftar layanan
  for (const svc of data.services) {
    const c = card(svc.label, {
      icon: ICONS.server,
      actions: [
        svc.running
          ? btn('Stop', { kind: 'btn-danger', size: 'btn-sm', onClick: async () => {
              const ok = await Modal.confirm({ title: `Stop ${svc.label}?`, message: `Layanan ${svc.label} akan dihentikan.`, confirmLabel: 'Stop', danger: true });
              if (!ok) return;
              try { await api('svc.stop', { service: svc.key }, { toast: true }); Views.services(root, ctx); }
              catch (e) { toast('error', 'Gagal', e.message); }
            } })
          : btn('Start', { kind: 'btn-primary', size: 'btn-sm', disabled: !svc.found, onClick: async () => {
              try { await api('svc.start', { service: svc.key }, { toast: true }); setTimeout(() => Views.services(root, ctx), 1500); }
              catch (e) { toast('error', 'Gagal', e.message); }
            } }),
      ],
    });

    const grid = h('div', { class: 'kv-grid' });
    grid.append(kv('Status', svc.running ? '🟢 Berjalan' : (svc.found ? '🔴 Berhenti' : '⚪ Tidak terpasang')));
    if (svc.service) {
      grid.append(kv('Nama Service', svc.service.name));
      grid.append(kv('Display', svc.service.display));
      grid.append(kv('Status Detail', svc.service.status));
    }

    // Port info
    const ports = Object.entries(svc.ports || {});
    if (ports.length) {
      const portStr = ports.map(([p, active]) => `:${p} ${active ? '🟢' : '🔴'}`).join(' · ');
      grid.append(kv('Port', portStr));
    }

    c.body.append(grid);
    wrap.append(c);
  }

  // Tips
  const tips = card('Tips', { icon: ICONS.info });
  tips.body.append(h('ul', { class: 'small muted', style: { paddingLeft: '20px', margin: 0, lineHeight: '1.8' } }, [
    h('li', { text: 'Start/Stop memerlukan hak administrator.' }),
    h('li', { text: 'Jika service tidak terdeteksi, pastikan sudah terinstal.' }),
    h('li', { text: 'Port 80/443 bisa bentrok dengan layanan lain (IIS, Skype).' }),
    h('li', { text: 'MySQL default port: 3306 · Apache/Nginx: 80/443' }),
  ]));
  wrap.append(tips);

  root.replaceChildren(wrap);
};

/* ======================= PHP INFO ======================= */

Views.phpinfo = async function (root, ctx) {
  root.replaceChildren(loadingView('Memuat info PHP…'));

  let data;
  try { data = await api('php.overview', {}); } catch (e) { root.replaceChildren(errorView(e.message)); return; }

  const wrap = h('div');
  wrap.append(pageHead('PHP Info', 'Informasi konfigurasi PHP & ekstensi', [
    btn('Muat Ulang', { icon: ICONS.refresh, kind: 'btn-outline', onClick: () => Views.phpinfo(root, ctx) }),
  ]));

  // Ringkasan
  wrap.append(h('div', { class: 'stat-grid mb-16', style: { marginBottom: '16px' } }, [
    statCard({ label: 'Versi PHP', value: data.php_version, icon: ICONS.zap, accent: '#6366f1' }),
    statCard({ label: 'SAPI', value: data.sapi, icon: ICONS.server, accent: '#0ea5e9' }),
    statCard({ label: 'Ekstensi', value: data.loaded_ext, icon: ICONS.layers, accent: '#22c55e' }),
    statCard({ label: 'PDO Drivers', value: (data.pdo_drivers || []).join(', ') || '—', icon: ICONS.db, accent: '#f59e0b' }),
  ]));

  // Info umum
  const info = card('Informasi Umum', { icon: ICONS.info });
  info.body.append(h('div', { class: 'kv-grid' }, [
    kv('Versi PHP', data.php_version),
    kv('Zend Version', data.zend_version),
    kv('SAPI', data.sapi),
    kv('OS', data.os),
    kv('Arsitektur', data.arch),
    kv('Zona Waktu', data.timezone),
    kv('Memory Limit', data.memory_limit),
    kv('Max Execution Time', data.max_execution + 's'),
    kv('Upload Max Size', data.upload_max),
    kv('POST Max Size', data.post_max),
    kv('Display Errors', data.display_errors ? '✅ Ya' : '❌ Tidak'),
    kv('Loaded INI', data.loaded_ini || 'default'),
    kv('Scanned INI', data.scanned_ini || '—'),
    kv('Disabled Functions', (data.disable_funcs || []).length ? data.disable_funcs.join(', ') : 'Tidak ada'),
  ]));
  wrap.append(info);

  // Daftar ekstensi
  const extCard = card(`Ekstensi Terpasang (${data.extensions.length})`, { icon: ICONS.layers });
  const extSearch = h('input', {
    type: 'search', class: 'input', placeholder: 'Cari ekstensi…',
    style: { width: '100%', marginBottom: '12px' },
  });
  extCard.body.append(extSearch);

  const extList = h('div', { class: 'flex flex-wrap gap-6', style: { display: 'flex', flexWrap: 'wrap', gap: '6px' } });
  for (const ext of data.extensions) {
    const chip = h('span', {
      class: 'tag',
      text: ext,
      style: {
        padding: '4px 10px', borderRadius: '6px', fontSize: '12px', fontFamily: 'var(--mono, monospace)',
        background: 'var(--bg2, #1a1a2e)', border: '1px solid var(--border)', cursor: 'pointer',
      },
      title: `Klik untuk detail ${ext}`,
    });
    chip.addEventListener('click', () => showExtDetail(ext));
    extList.append(chip);
  }
  extCard.body.append(extList);

  extSearch.addEventListener('input', () => {
    const q = extSearch.value.toLowerCase();
    for (const chip of extList.children) {
      chip.style.display = chip.textContent.toLowerCase().includes(q) ? '' : 'none';
    }
  });
  wrap.append(extCard);

  // Search fungsi
  const funcCard = card('Cari Fungsi PHP', { icon: ICONS.search });
  const funcInput = h('input', { type: 'search', class: 'input', placeholder: 'Ketik nama fungsi… (contoh: array_map)', style: { width: '100%' } });
  const funcResult = h('div', { style: { marginTop: '10px', maxHeight: '300px', overflow: 'auto' } });
  funcCard.body.append(funcInput, funcResult);
  funcInput.addEventListener('input', async () => {
    const q = funcInput.value.trim();
    if (q.length < 2) { funcResult.replaceChildren(); return; }
    try {
      const r = await api('php.search', { q });
      funcResult.replaceChildren();
      if (!r.count) { funcResult.append(h('p', { class: 'muted small', text: 'Tidak ditemukan.' })); return; }
      for (const fn of r.results) {
        funcResult.append(h('div', {
          text: fn,
          style: { padding: '4px 8px', fontFamily: 'var(--mono, monospace)', fontSize: '13px', borderBottom: '1px solid var(--border)', cursor: 'pointer' },
          onclick: () => { funcInput.value = fn; },
        }));
      }
    } catch (e) { /* ignore */ }
  });
  wrap.append(funcCard);

  root.replaceChildren(wrap);

  async function showExtDetail(name) {
    try {
      const d = await api('php.extension', { name });
      const body = h('div');
      body.append(h('div', { class: 'kv-grid' }, [
        kv('Nama', d.name),
        kv('Versi', d.version),
        kv('Fungsi', d.functions.length),
        kv('Konstanta', Object.keys(d.constants || {}).length),
      ]));
      if (d.functions.length) {
        body.append(h('h3', { text: 'Fungsi', style: { margin: '14px 0 8px' } }));
        const fnList = h('div', { style: { maxHeight: '250px', overflow: 'auto' } });
        for (const fn of d.functions) {
          fnList.append(h('div', {
            text: fn,
            style: { padding: '3px 8px', fontFamily: 'var(--mono, monospace)', fontSize: '12px', borderBottom: '1px solid var(--border)' },
          }));
        }
        body.append(fnList);
      }
      if (d.constants && Object.keys(d.constants).length) {
        body.append(h('h3', { text: 'Konstanta', style: { margin: '14px 0 8px' } }));
        for (const [k, v] of Object.entries(d.constants)) {
          body.append(h('div', { text: `${k} = ${v}`, style: { padding: '3px 8px', fontFamily: 'var(--mono, monospace)', fontSize: '12px', borderBottom: '1px solid var(--border)' } }));
        }
      }
      Modal.open({ title: `Ekstensi: ${name}`, icon: ICONS.layers, body, size: 'wide' });
    } catch (e) { toast('error', 'Gagal', e.message); }
  }
};

/* ======================= BANDINGKAN DATABASE ======================= */

Views.compare = async function (root, ctx) {
  root.replaceChildren(loadingView('Memuat daftar database…'));

  let dbs;
  try { dbs = await api('db.list', {}); } catch (e) { root.replaceChildren(errorView(e.message)); return; }

  const wrap = h('div');
  wrap.append(pageHead('Bandingkan Database', 'Perbandingan struktur & data antar database'));

  const dbNames = (dbs.databases || []).map(d => d.name);
  if (dbNames.length < 2) {
    wrap.append(emptyState(ICONS.db, 'Butuh 2 Database', 'Minimal harus ada 2 database untuk dibandingkan.'));
    root.replaceChildren(wrap);
    return;
  }

  // Form pemilihan
  const formCard = card('Pilih Database', { icon: ICONS.db });
  const sel1 = h('select', { class: 'select' });
  const sel2 = h('select', { class: 'select' });
  for (const db of dbNames) {
    sel1.append(h('option', { value: db, text: db }));
    sel2.append(h('option', { value: db, text: db }));
  }
  if (dbNames.length > 1) sel2.selectedIndex = 1;

  formCard.body.append(h('div', { class: 'grid-2', style: { display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '12px' } }, [
    h('div', {}, [h('label', { text: 'Database 1', style: { display: 'block', marginBottom: '4px' } }), sel1]),
    h('div', {}, [h('label', { text: 'Database 2', style: { display: 'block', marginBottom: '4px' } }), sel2]),
  ]));

  const resultArea = h('div', { style: { marginTop: '16px' } });

  formCard.body.append(h('div', { class: 'flex mt-16 gap-8', style: { marginTop: '16px', display: 'flex', gap: '8px' } }, [
    btn('Bandingkan Struktur', {
      kind: 'btn-primary', onClick: async () => {
        resultArea.replaceChildren(loadingView('Membandingkan struktur…'));
        try {
          const r = await api('cmp.structure', { db1: sel1.value, db2: sel2.value });
          renderStructCompare(resultArea, r, sel1.value, sel2.value);
        } catch (e) { resultArea.replaceChildren(errorView(e.message)); }
      },
    }),
    btn('Bandingkan Data', {
      kind: 'btn-outline', onClick: async () => {
        resultArea.replaceChildren(loadingView('Menghitung baris…'));
        try {
          const r = await api('cmp.data', { db1: sel1.value, db2: sel2.value });
          renderDataCompare(resultArea, r, sel1.value, sel2.value);
        } catch (e) { resultArea.replaceChildren(errorView(e.message)); }
      },
    }),
    btn('Generate Sync SQL', {
      kind: 'btn-ghost', onClick: async () => {
        resultArea.replaceChildren(loadingView('Generate SQL…'));
        try {
          const r = await api('cmp.syncSql', { db1: sel1.value, db2: sel2.value });
          renderSyncSql(resultArea, r);
        } catch (e) { resultArea.replaceChildren(errorView(e.message)); }
      },
    }),
  ]));

  wrap.append(formCard, resultArea);
  root.replaceChildren(wrap);
};

function renderStructCompare(container, r, db1, db2) {
  container.replaceChildren();
  const s = r.summary;

  container.append(h('div', { class: 'stat-grid mb-16', style: { marginBottom: '16px' } }, [
    statCard({ label: `${db1}`, value: s.total_db1 + ' tabel', icon: ICONS.db, accent: '#6366f1' }),
    statCard({ label: `${db2}`, value: s.total_db2 + ' tabel', icon: ICONS.db, accent: '#0ea5e9' }),
    statCard({ label: 'Hanya di ' + db1, value: s.only_db1, icon: ICONS.alert, accent: '#f59e0b' }),
    statCard({ label: 'Hanya di ' + db2, value: s.only_db2, icon: ICONS.alert, accent: '#ef4444' }),
    statCard({ label: 'Tabel Berbeda', value: s.diff_tables, icon: ICONS.zap, accent: '#22c55e' }),
  ]));

  if (r.identical) {
    container.append(emptyState(ICONS.check, 'Identik!', 'Struktur kedua database sama persis.'));
    return;
  }

  if (r.tables_only_db1.length) {
    const c1 = card(`Hanya di ${db1} (${r.tables_only_db1.length})`, { icon: ICONS.alert });
    for (const t of r.tables_only_db1) {
      c1.body.append(h('div', { text: '📁 ' + t, style: { padding: '4px 0', fontFamily: 'var(--mono)', fontSize: '13px' } }));
    }
    container.append(c1);
  }

  if (r.tables_only_db2.length) {
    const c2 = card(`Hanya di ${db2} (${r.tables_only_db2.length})`, { icon: ICONS.alert });
    for (const t of r.tables_only_db2) {
      c2.body.append(h('div', { text: '📁 ' + t, style: { padding: '4px 0', fontFamily: 'var(--mono)', fontSize: '13px' } }));
    }
    container.append(c2);
  }

  for (const [table, diff] of Object.entries(r.table_diffs || {})) {
    const tc = card(`📋 ${table}`, { icon: ICONS.table });
    if (diff.columns_only_db1.length) {
      tc.body.append(h('div', { text: `Kolom hanya di ${db1}: ${diff.columns_only_db1.join(', ')}`, class: 'small', style: { color: '#f59e0b', margin: '4px 0' } }));
    }
    if (diff.columns_only_db2.length) {
      tc.body.append(h('div', { text: `Kolom hanya di ${db2}: ${diff.columns_only_db2.join(', ')}`, class: 'small', style: { color: '#ef4444', margin: '4px 0' } }));
    }
    for (const [col, props] of Object.entries(diff.column_diffs || {})) {
      for (const [prop, vals] of Object.entries(props)) {
        tc.body.append(h('div', { text: `Kolom "${col}" ${prop}: ${vals.db1} → ${vals.db2}`, class: 'small', style: { color: '#8b5cf6', margin: '4px 0' } }));
      }
    }
    if (diff.indexes_only_db1.length) {
      tc.body.append(h('div', { text: `Index hanya di ${db1}: ${diff.indexes_only_db1.join(', ')}`, class: 'small', style: { margin: '4px 0' } }));
    }
    if (diff.indexes_only_db2.length) {
      tc.body.append(h('div', { text: `Index hanya di ${db2}: ${diff.indexes_only_db2.join(', ')}`, class: 'small', style: { margin: '4px 0' } }));
    }
    container.append(tc);
  }
}

function renderDataCompare(container, r, db1, db2) {
  container.replaceChildren();

  if (r.identical) {
    container.append(emptyState(ICONS.check, 'Data Identik!', 'Jumlah baris semua tabel sama.'));
    return;
  }

  if (r.tables_only_db1.length || r.tables_only_db2.length) {
    const c = card('Tabel Berbeda', { icon: ICONS.alert });
    for (const t of r.tables_only_db1) c.body.append(h('div', { text: `📁 ${t} (hanya di ${db1})`, class: 'small' }));
    for (const t of r.tables_only_db2) c.body.append(h('div', { text: `📁 ${t} (hanya di ${db2})`, class: 'small' }));
    container.append(c);
  }

  if (Object.keys(r.row_diffs || {}).length) {
    const tc = card('Perbedaan Jumlah Baris', { icon: ICONS.table });
    const tbl = h('table', { class: 'table' });
    tbl.append(h('thead', {}, [h('tr', {}, [
      h('th', { text: 'Tabel' }), h('th', { text: db1 }), h('th', { text: db2 }), h('th', { text: 'Selisih' }),
    ])]));
    const tbody = h('tbody');
    for (const [t, d] of Object.entries(r.row_diffs)) {
      tbody.append(h('tr', {}, [
        h('td', { text: t, style: { fontFamily: 'var(--mono)' } }),
        h('td', { text: fmtNum(d.db1) }),
        h('td', { text: fmtNum(d.db2) }),
        h('td', { text: (d.diff > 0 ? '+' : '') + fmtNum(d.diff), style: { color: d.diff > 0 ? '#22c55e' : '#ef4444', fontWeight: 'bold' } }),
      ]));
    }
    tbl.append(tbody);
    tc.body.append(tbl);
    container.append(tc);
  }
}

function renderSyncSql(container, r) {
  container.replaceChildren();
  if (!r.count) {
    container.append(emptyState(ICONS.check, 'Tidak Ada Selisih!', 'Kedua database sudah identik.'));
    return;
  }
  const c = card(`Sync SQL (${r.count} perintah)`, { icon: ICONS.play });
  const pre = h('pre', { class: 'code', style: { maxHeight: '500px', overflow: 'auto' } });
  pre.textContent = r.statements.join('\n\n');
  c.body.append(pre);
  c.body.append(h('div', { class: 'flex mt-16', style: { marginTop: '12px' } }, [
    btn('Salin SQL', { kind: 'btn-outline', onClick: () => { copyText(r.statements.join('\n\n')); toast('success', 'Disalin', 'SQL disalin ke clipboard.'); } }),
    btn('Jalankan di Editor', { kind: 'btn-primary', onClick: () => navigate('sql', { sql: r.statements.join('\n\n') }) }),
  ]));
  container.append(c);
}

/* ======================= AUTOMASI ======================= */

Views.automation = async function (root, ctx) {
  root.replaceChildren(loadingView('Memuat tugas automasi…'));

  let data;
  try { data = await api('auto.list', {}); } catch (e) { root.replaceChildren(errorView(e.message)); return; }

  const wrap = h('div');
  wrap.append(pageHead('Automasi', 'Backup terjadwal & tugas berulang otomatis', [
    btn('Buat Tugas', { icon: ICONS.plus, kind: 'btn-primary', onClick: () => automationCreateDialog(() => Views.automation(root, ctx)) }),
    btn('Jalankan Semua Due', {
      icon: ICONS.zap, kind: 'btn-outline',
      onClick: async () => {
        try {
          const r = await api('auto.tick', {});
          toast('success', 'Selesai', `${r.count} tugas dijalankan.`);
          Views.automation(root, ctx);
        } catch (e) { toast('error', 'Gagal', e.message); }
      },
    }),
    btn('Muat Ulang', { icon: ICONS.refresh, kind: 'btn-ghost', onClick: () => Views.automation(root, ctx) }),
  ]));

  if (!data.count) {
    wrap.append(emptyState(ICONS.clock, 'Belum Ada Tugas', 'Buat tugas backup terjadwal atau optimasi otomatis.',
      btn('Buat Tugas Pertama', { kind: 'btn-primary', onClick: () => automationCreateDialog(() => Views.automation(root, ctx)) })));
    root.replaceChildren(wrap);
    return;
  }

  // Statistik
  const enabled = data.tasks.filter(t => t.enabled).length;
  const overdue = data.tasks.filter(t => t.overdue).length;
  wrap.append(h('div', { class: 'stat-grid mb-16', style: { marginBottom: '16px' } }, [
    statCard({ label: 'Total Tugas', value: data.count, icon: ICONS.clock, accent: '#6366f1' }),
    statCard({ label: 'Aktif', value: enabled, icon: ICONS.zap, accent: '#22c55e' }),
    statCard({ label: 'Terlambat', value: overdue, icon: ICONS.alert, accent: overdue > 0 ? '#ef4444' : '#22c55e' }),
  ]));

  for (const task of data.tasks) {
    const typeLabel = { backup: '备份 Backup', optimize: '⚙️ Optimasi', check: '🔍 Periksa' }[task.type] || task.type;
    const c = card(`${task.name}`, {
      icon: ICONS.clock,
      actions: [
        btn(task.enabled ? 'Nonaktifkan' : 'Aktifkan', {
          kind: task.enabled ? 'btn-ghost' : 'btn-primary', size: 'btn-sm',
          onClick: async () => {
            try { await api('auto.update', { id: task.id, enabled: !task.enabled }, { toast: true }); Views.automation(root, ctx); }
            catch (e) { toast('error', 'Gagal', e.message); }
          },
        }),
        btn('Jalankan', {
          kind: 'btn-outline', size: 'btn-sm',
          onClick: async () => {
            try {
              const r = await api('auto.run', { id: task.id });
              toast(r.ok ? 'success' : 'error', r.ok ? 'Berhasil' : 'Gagal', r.message);
              Views.automation(root, ctx);
            } catch (e) { toast('error', 'Gagal', e.message); }
          },
        }),
        iconBtn(ICONS.trash, {
          title: 'Hapus', kind: 'danger',
          onClick: async () => {
            const ok = await Modal.confirm({ title: `Hapus "${task.name}"?`, message: 'Tugas akan dihapus permanen.', confirmLabel: 'Hapus', danger: true });
            if (!ok) return;
            try { await api('auto.delete', { id: task.id }, { toast: true }); Views.automation(root, ctx); }
            catch (e) { toast('error', 'Gagal', e.message); }
          },
        }),
      ],
    });

    const grid = h('div', { class: 'kv-grid' });
    grid.append(kv('Tipe', typeLabel));
    grid.append(kv('Database', task.db || 'Semua'));
    grid.append(kv('Interval', `setiap ${task.interval_hours} jam`));
    grid.append(kv('Status', task.enabled ? '🟢 Aktif' : '⚪ Nonaktif'));
    if (task.last_run) {
      grid.append(kv('Terakhir', fmtDate(task.last_run * 1000)));
      grid.append(kv('Hasil', task.last_status === 'ok' ? '✅ ' + (task.last_message || 'OK') : '❌ ' + (task.last_message || 'Error')));
      grid.append(kv('Berjalan', task.run_count + 'x'));
    } else {
      grid.append(kv('Terakhir', 'Belum pernah'));
    }
    if (task.next_in !== null && task.next_in !== undefined) {
      grid.append(kv('Berikutnya', fmtDuration(task.next_in) + ' lagi'));
    }

    c.body.append(grid);
    wrap.append(c);
  }

  root.replaceChildren(wrap);
};

function automationCreateDialog(onDone) {
  Modal.form({
    title: 'Buat Tugas Automasi',
    icon: ICONS.clock,
    fields: [
      { key: 'name', label: 'Nama Tugas', placeholder: 'Backup Harian', required: true },
      {
        key: 'type', label: 'Tipe', type: 'select', required: true,
        options: [
          { value: 'backup', label: 'Backup Database' },
          { value: 'optimize', label: 'Optimasi Tabel' },
          { value: 'check', label: 'Periksa Integritas' },
        ],
      },
      { key: 'db', label: 'Database (kosongkan = semua)', placeholder: 'opsional' },
      { key: 'interval_hours', label: 'Interval (jam)', type: 'number', value: '24', min: 1, required: true },
      { key: 'enabled', label: 'Aktifkan langsung', type: 'checkbox', checked: true },
    ],
    onSubmit: async (v) => {
      try {
        await api('auto.create', {
          name: v.name, type: v.type, db: v.db || '',
          interval_hours: Number(v.interval_hours) || 24,
          enabled: !!v.enabled,
        }, { toast: true });
        Modal.close(true);
        onDone();
      } catch (e) { toast('error', 'Gagal', e.message); throw e; }
    },
  });
}

/* ======================= VIEW TAB ======================= */

async function renderViewsTab(wrap, db, root, ctx) {
  let data;
  try { data = await api('view.list', { db }); } catch (e) { wrap.append(errorView(e.message)); return; }

  const actions = [
    btn('Buat View', {
      icon: ICONS.plus, kind: 'btn-primary',
      onClick: () => viewCreateDialog(db, () => Views.db(root, { ...ctx, params: { db, tab: 'views' } })),
    }),
  ];
  wrap.append(h('div', { class: 'page-actions', style: { marginBottom: '12px', display: 'flex', gap: '8px' } }, actions));

  if (!data.count) {
    wrap.append(emptyState(ICONS.db, 'Belum Ada View', 'Buat view pertama untuk menyimpan query yang sering digunakan.',
      btn('Buat View', { kind: 'btn-primary', onClick: () => viewCreateDialog(db, () => Views.db(root, { ...ctx, params: { db, tab: 'views' } })) })));
    return;
  }

  for (const v of data.views) {
    const c = card(v.name, {
      icon: ICONS.db,
      actions: [
        btn('Lihat', { kind: 'btn-outline', size: 'btn-sm', onClick: () => viewDetailDialog(db, v.name) }),
        btn('Edit', { kind: 'btn-ghost', size: 'btn-sm', onClick: () => viewEditDialog(db, v.name, () => Views.db(root, { ...ctx, params: { db, tab: 'views' } })) }),
        iconBtn(ICONS.trash, {
          title: 'Hapus', kind: 'danger',
          onClick: async () => {
            const ok = await Modal.confirm({ title: `Hapus view "${v.name}"?`, message: 'View akan dihapus permanen.', confirmLabel: 'Hapus', danger: true, typeToConfirm: v.name });
            if (!ok) return;
            try { await api('view.drop', { db, name: v.name, confirm: v.name }, { toast: true }); Views.db(root, { ...ctx, params: { db, tab: 'views' } }); }
            catch (e) { toast('error', 'Gagal', e.message); }
          },
        }),
      ],
    });
    const def = (v.definition || '').substring(0, 200);
    c.body.append(h('pre', { class: 'code', text: def + ((v.definition || '').length > 200 ? '…' : ''), style: { fontSize: '12px', margin: 0 } }));
    c.body.append(h('div', { class: 'flex mt-8', style: { marginTop: '8px', display: 'flex', gap: '8px' } }, [
      btn('Jalankan', { kind: 'btn-outline', size: 'btn-sm', onClick: () => navigate('sql', { db, sql: `SELECT * FROM \`${db}\`.\`${v.name}\` LIMIT 100;` }) }),
    ]));
    wrap.append(c);
  }
}

async function renderRoutinesTab(wrap, db, root, ctx) {
  let data;
  try { data = await api('routine.list', { db }); } catch (e) { wrap.append(errorView(e.message)); return; }

  wrap.append(h('div', { class: 'page-actions', style: { marginBottom: '12px', display: 'flex', gap: '8px' } }, [
    btn('Buat Procedure', { icon: ICONS.plus, kind: 'btn-primary', onClick: () => routineCreateDialog(db, 'PROCEDURE', () => Views.db(root, { ...ctx, params: { db, tab: 'routines' } })) }),
    btn('Buat Function', { icon: ICONS.plus, kind: 'btn-outline', onClick: () => routineCreateDialog(db, 'FUNCTION', () => Views.db(root, { ...ctx, params: { db, tab: 'routines' } })) }),
  ]));

  if (!data.count) {
    wrap.append(emptyState(ICONS.layers, 'Belum Ada Routine', 'Buat stored procedure atau function untuk logika server-side.'));
    return;
  }

  for (const r of data.routines) {
    const typeBadge = r.type === 'FUNCTION' ? '🔵 FUNCTION' : '🟢 PROCEDURE';
    const c = card(`${r.name}`, {
      icon: ICONS.layers,
      actions: [
        btn('Detail', { kind: 'btn-outline', size: 'btn-sm', onClick: () => routineDetailDialog(db, r.name, r.type) }),
        btn('Edit', { kind: 'btn-ghost', size: 'btn-sm', onClick: () => routineEditDialog(db, r.name, r.type, () => Views.db(root, { ...ctx, params: { db, tab: 'routines' } })) }),
        iconBtn(ICONS.trash, {
          title: 'Hapus', kind: 'danger',
          onClick: async () => {
            const ok = await Modal.confirm({ title: `Hapus ${r.type} "${r.name}"?`, message: 'Routine akan dihapus permanen.', confirmLabel: 'Hapus', danger: true, typeToConfirm: r.name });
            if (!ok) return;
            try { await api('routine.drop', { db, name: r.name, type: r.type, confirm: r.name }, { toast: true }); Views.db(root, { ...ctx, params: { db, tab: 'routines' } }); }
            catch (e) { toast('error', 'Gagal', e.message); }
          },
        }),
      ],
    });
    c.body.append(h('div', { class: 'small muted', style: { marginBottom: '6px' } }, [
      h('span', { text: typeBadge, style: { marginRight: '12px' } }),
      r.return_type ? h('span', { text: `Return: ${r.return_type}`, style: { marginRight: '12px' } }) : null,
      h('span', { text: `Modified: ${fmtDate(r.modified)}` }),
    ]));
    const def = (r.definition || '').substring(0, 150);
    c.body.append(h('pre', { class: 'code', text: def + ((r.definition || '').length > 150 ? '…' : ''), style: { fontSize: '11px', margin: 0, maxHeight: '80px', overflow: 'hidden' } }));
    wrap.append(c);
  }
}

async function renderEventsTab(wrap, db, root, ctx) {
  let data;
  try { data = await api('event.list', { db }); } catch (e) { wrap.append(errorView(e.message)); return; }

  wrap.append(h('div', { class: 'page-actions', style: { marginBottom: '12px', display: 'flex', gap: '8px' } }, [
    btn('Buat Event', { icon: ICONS.plus, kind: 'btn-primary', onClick: () => eventCreateDialog(db, () => Views.db(root, { ...ctx, params: { db, tab: 'events' } })) }),
  ]));

  if (!data.count) {
    wrap.append(emptyState(ICONS.clock, 'Belum Ada Event', 'Buat event untuk menjalankan query secara terjadwal.'));
    return;
  }

  for (const ev of data.events) {
    const statusColor = ev.status === 'ENABLED' ? '#22c55e' : ev.status === 'DISABLED' ? '#ef4444' : '#f59e0b';
    const c = card(ev.name, {
      icon: ICONS.clock,
      actions: [
        iconBtn(ICONS.trash, {
          title: 'Hapus', kind: 'danger',
          onClick: async () => {
            const ok = await Modal.confirm({ title: `Hapus event "${ev.name}"?`, message: 'Event akan dihapus permanen.', confirmLabel: 'Hapus', danger: true, typeToConfirm: ev.name });
            if (!ok) return;
            try { await api('event.drop', { db, name: ev.name, confirm: ev.name }, { toast: true }); Views.db(root, { ...ctx, params: { db, tab: 'events' } }); }
            catch (e) { toast('error', 'Gagal', e.message); }
          },
        }),
      ],
    });
    c.body.append(h('div', { class: 'small', style: { marginBottom: '6px' } }, [
      h('span', { text: ev.status, style: { color: statusColor, fontWeight: 'bold', marginRight: '12px' } }),
      h('span', { text: `Type: ${ev.event_type}`, style: { marginRight: '12px' } }),
      ev.execute_at ? h('span', { text: `At: ${fmtDate(ev.execute_at)}` }) : null,
      ev.interval_value ? h('span', { text: `Every ${ev.interval_value} ${ev.interval_field}` }) : null,
    ]));
    const def = (ev.definition || '').substring(0, 150);
    c.body.append(h('pre', { class: 'code', text: def, style: { fontSize: '11px', margin: 0, maxHeight: '60px', overflow: 'hidden' } }));
    wrap.append(c);
  }
}

function viewCreateDialog(db, onDone) {
  Modal.form({
    title: 'Buat View',
    icon: ICONS.db,
    fields: [
      { key: 'name', label: 'Nama View', placeholder: 'v_users_active', required: true },
      { key: 'definition', label: 'Definisi (SELECT query)', type: 'textarea', placeholder: 'SELECT * FROM users WHERE active = 1', required: true, full: true },
      { key: 'or_replace', label: 'CREATE OR REPLACE', type: 'checkbox', checked: false },
    ],
    onSubmit: async (v) => {
      try {
        await api('view.create', { db, name: v.name, definition: v.definition, or_replace: !!v.or_replace }, { toast: true });
        Modal.close(true);
        onDone();
      } catch (e) { toast('error', 'Gagal', e.message); throw e; }
    },
  });
}

async function viewDetailDialog(db, name) {
  try {
    const d = await api('view.structure', { db, name });
    const body = h('div');
    body.append(h('h3', { text: 'Definisi', style: { margin: '0 0 8px' } }));
    body.append(h('pre', { class: 'code', text: d.definition, style: { fontSize: '12px', maxHeight: '300px', overflow: 'auto' } }));
    if (d.columns.length) {
      body.append(h('h3', { text: 'Kolom', style: { margin: '14px 0 8px' } }));
      const tbl = h('table', { class: 'table' });
      tbl.append(h('thead', {}, [h('tr', {}, [h('th', { text: 'Kolom' }), h('th', { text: 'Tipe' }), h('th', { text: 'Null' })])]));
      const tbody = h('tbody');
      for (const c of d.columns) {
        tbody.append(h('tr', {}, [h('td', { text: c.Field }), h('td', { text: c.Type }), h('td', { text: c.Null })]));
      }
      tbl.append(tbody);
      body.append(tbl);
    }
    Modal.open({ title: `View: ${name}`, icon: ICONS.db, body, size: 'wide' });
  } catch (e) { toast('error', 'Gagal', e.message); }
}

async function viewEditDialog(db, name, onDone) {
  try {
    const d = await api('view.structure', { db, name });
    Modal.form({
      title: `Edit View: ${name}`,
      icon: ICONS.edit,
      fields: [
        { key: 'definition', label: 'Definisi', type: 'textarea', value: d.definition, required: true, full: true },
      ],
      onSubmit: async (v) => {
        try {
          await api('view.alter', { db, name, definition: v.definition }, { toast: true });
          Modal.close(true);
          onDone();
        } catch (e) { toast('error', 'Gagal', e.message); throw e; }
      },
    });
  } catch (e) { toast('error', 'Gagal', e.message); }
}

function routineCreateDialog(db, type, onDone) {
  const isFunc = type === 'FUNCTION';
  Modal.form({
    title: `Buat ${type}`,
    icon: ICONS.layers,
    fields: [
      { key: 'name', label: 'Nama', placeholder: isFunc ? 'fn_total' : 'sp_get_users', required: true },
      ...(isFunc ? [{ key: 'return_type', label: 'Return Type', type: 'select', options: [
        { value: 'INT', label: 'INT' }, { value: 'VARCHAR(255)', label: 'VARCHAR(255)' },
        { value: 'DECIMAL(10,2)', label: 'DECIMAL(10,2)' }, { value: 'DATE', label: 'DATE' },
        { value: 'BOOLEAN', label: 'BOOLEAN' }, { value: 'TEXT', label: 'TEXT' },
      ] }] : []),
      { key: 'definition', label: 'Body', type: 'textarea', placeholder: isFunc ? 'RETURN (SELECT COUNT(*) FROM users);' : 'BEGIN\n  SELECT * FROM users;\nEND', required: true, full: true },
    ],
    onSubmit: async (v) => {
      try {
        await api('routine.create', { db, name: v.name, type, definition: v.definition }, { toast: true });
        Modal.close(true);
        onDone();
      } catch (e) { toast('error', 'Gagal', e.message); throw e; }
    },
  });
}

async function routineDetailDialog(db, name, type) {
  try {
    const d = await api('routine.detail', { db, name, type });
    const body = h('div');
    body.append(h('div', { class: 'kv-grid' }, [
      kv('Nama', d.routine.name),
      kv('Tipe', d.routine.type),
      kv('Return', d.routine.return_type || '—'),
      kv('Security', d.routine.security_type || '—'),
      kv('Deterministic', d.routine.deterministic || '—'),
    ]));
    if (d.parameters.length) {
      body.append(h('h3', { text: 'Parameter', style: { margin: '12px 0 6px' } }));
      for (const p of d.parameters) {
        body.append(h('div', { text: `${p.mode || ''} ${p.name || ''} ${p.data_type || ''}`, style: { fontFamily: 'var(--mono)', fontSize: '13px', padding: '3px 0' } }));
      }
    }
    body.append(h('h3', { text: 'Definisi', style: { margin: '12px 0 6px' } }));
    body.append(h('pre', { class: 'code', text: d.routine.definition || '—', style: { fontSize: '12px', maxHeight: '300px', overflow: 'auto' } }));
    Modal.open({ title: `${type}: ${name}`, icon: ICONS.layers, body, size: 'wide' });
  } catch (e) { toast('error', 'Gagal', e.message); }
}

async function routineEditDialog(db, name, type, onDone) {
  try {
    const d = await api('routine.detail', { db, name, type });
    Modal.form({
      title: `Edit ${type}: ${name}`,
      icon: ICONS.edit,
      fields: [
        { key: 'definition', label: 'Body', type: 'textarea', value: d.routine.definition || '', required: true, full: true },
      ],
      onSubmit: async (v) => {
        try {
          await api('routine.alter', { db, name, type, definition: v.definition }, { toast: true });
          Modal.close(true);
          onDone();
        } catch (e) { toast('error', 'Gagal', e.message); throw e; }
      },
    });
  } catch (e) { toast('error', 'Gagal', e.message); }
}

function eventCreateDialog(db, onDone) {
  Modal.form({
    title: 'Buat Event',
    icon: ICONS.clock,
    fields: [
      { key: 'name', label: 'Nama Event', placeholder: 'evt_daily_cleanup', required: true },
      {
        key: 'schedule', label: 'Jadwal', type: 'select', required: true,
        options: [
          { value: 'EVERY 1 HOUR', label: 'Setiap 1 jam' },
          { value: 'EVERY 6 HOUR', label: 'Setiap 6 jam' },
          { value: 'EVERY 1 DAY', label: 'Setiap hari' },
          { value: 'EVERY 1 WEEK', label: 'Setiap minggu' },
          { value: 'EVERY 1 MONTH', label: 'Setiap bulan' },
        ],
      },
      { key: 'definition', label: 'Query (DO)', type: 'textarea', placeholder: 'DELETE FROM logs WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)', required: true, full: true },
      { key: 'enabled', label: 'Aktifkan', type: 'checkbox', checked: true },
    ],
    onSubmit: async (v) => {
      try {
        await api('event.create', { db, name: v.name, schedule: v.schedule, definition: v.definition, status: v.enabled ? 'ENABLE' : 'DISABLE' }, { toast: true });
        Modal.close(true);
        onDone();
      } catch (e) { toast('error', 'Gagal', e.message); throw e; }
    },
  });
}

/* ------------------------- pencarian global --------------------------- */

function bindGlobalSearch() {
  const input = $('#quickSearch');
  if (!input || input.dataset.bound) return;
  input.dataset.bound = '1';
}

document.addEventListener('DOMContentLoaded', () => {
  // dinding pengaman global: view default
  if (!Views.dashboard) console.warn('views.js dimuat sebelum app.js?');
});

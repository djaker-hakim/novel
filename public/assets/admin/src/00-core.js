// Admin screens: translation editor, view editor (field values + preview) and code editor (raw source).
// Every request goes through CMS_api, which sends the CSRF token in a header.

async function CMS_api(path, body) {
  const opt = { headers: { Accept: 'application/json', 'X-CSRF-TOKEN': CMS.csrf } };
  if (body !== undefined) {
    opt.method = 'POST';
    opt.headers['Content-Type'] = 'application/json';
    opt.body = JSON.stringify(body);
  }
  let res;
  try {
    res = await fetch(`${CMS.base}/admin/${path}`, opt);
  } catch (e) {
    return { ok: false, error: 'Network error' };
  }
  let data = {};
  try { data = await res.json(); } catch (e) { /* not JSON */ }
  if (!res.ok) return { ok: false, error: data.error || `Error ${res.status}`, errors: data.errors, ...data };
  return { ok: true, ...data };
}

// ---- shared notifications: one stack in the bottom-right of every admin screen.
window.cmsToasts = function () {
  return {
    items: [], seq: 0,
    labels: { success: 'Success', danger: 'Error', warning: 'Warning', info: 'Notice' },
    icons: { success: '✓', danger: '!', warning: '!', info: 'i' },

    show(text, type = 'info') {
      const kind = Object.prototype.hasOwnProperty.call(this.labels, type) ? type : 'info';
      const id = ++this.seq;
      if (this.items.length >= 4) this.items.shift();
      this.items.push({ id, text: String(text || ''), kind });
      setTimeout(() => this.dismiss(id), kind === 'danger' ? 6000 : 4000);
      return id;
    },

    dismiss(id) {
      this.items = this.items.filter((t) => t.id !== id);
    },
  };
};

window.CMS_toast = function (text, type = 'info') {
  const host = document.getElementById('cms-toasts');
  const data = host && window.Alpine ? window.Alpine.$data(host) : null;
  if (data) data.show(text, type);
};

// Shared by the editors; callers pass 'success', 'danger', 'warning' or 'info'.
window.CMS_flash = function () {
  return {
    flash(text, type = 'info') { CMS_toast(text, type); },
  };
};

// ---- editor state: the URL owns the selected view, the session owns UI preferences.
window.CMS_initialEditorView = function (cfg) {
  const views = Array.isArray(cfg.views) ? cfg.views : [];
  const requested = new URLSearchParams(window.location.search).get('view');
  if (requested && views.includes(requested)) return requested;
  const saved = cfg.prefs && cfg.prefs.view;
  if (saved && views.includes(saved)) return saved;
  return views[0] || '';
};

window.CMS_editorState = function () {
  return {
    setViewParam(name) {
      const url = new URL(window.location.href);
      if (name) url.searchParams.set('view', name);
      else url.searchParams.delete('view');
      window.history.replaceState(window.history.state, '', url.toString());
    },

    savePrefs(editor, prefs) {
      return CMS_api('api/prefs', { editor, prefs });
    },
  };
};


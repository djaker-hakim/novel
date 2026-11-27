// GENERATED FILE - edit files in public/assets/admin/src/ and run: node core/javascript/build-admin-js.mjs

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

// ---- editor state: the URL owns the selected page, the session owns UI preferences.
window.CMS_initialEditorPage = function (cfg) {
  const views = Array.isArray(cfg.views) ? cfg.views : [];
  const params = new URLSearchParams(window.location.search);
  const requested = params.get('page') || params.get('view');
  if (requested && views.includes(requested)) return requested;
  const saved = cfg.prefs && (cfg.prefs.page || cfg.prefs.view);
  if (saved && views.includes(saved)) return saved;
  return views[0] || '';
};
window.CMS_initialEditorView = window.CMS_initialEditorPage;

window.CMS_editorState = function () {
  return {
    setPageParam(name) {
      const url = new URL(window.location.href);
      url.searchParams.delete('view');
      if (name) url.searchParams.set('page', name);
      else url.searchParams.delete('page');
      window.history.replaceState(window.history.state, '', url.toString());
    },
    setViewParam(name) { this.setPageParam(name); },

    savePrefs(editor, prefs) {
      return CMS_api('api/prefs', { editor, prefs });
    },
  };
};

// ---- preview controls (view editor only)
window.CMS_previewPane = function () {
  return {
    width: 'full', rtl: false,

    setW(w) {
      this.width = w;
      if (typeof this.persist === 'function') this.persist();
    },

    toggleRtl() {
      this.rtl = !this.rtl;
      const doc = this.$refs.frame.contentDocument;
      if (doc) doc.documentElement.dir = this.rtl ? 'rtl' : 'ltr';
      if (typeof this.persist === 'function') this.persist();
    },

    drag(ev) {
      const frame = this.$refs.frame;
      const startX = ev.clientX;
      const startW = frame.getBoundingClientRect().width;
      const move = (e) => { this.width = Math.max(320, Math.round(startW + (e.clientX - startX))); };
      const up = () => {
        window.removeEventListener('pointermove', move);
        window.removeEventListener('pointerup', up);
        if (typeof this.persist === 'function') this.persist();
      };
      window.addEventListener('pointermove', move);
      window.addEventListener('pointerup', up);
    },
  };
};

// ---------------------------------------------------------------- ai mode
window.aiMode = function (cfg) {
  return {
    messages: Array.isArray(cfg.messages) ? cfg.messages : [],
    status: cfg.status || { enabled: false, configured: false, model: '', api_base: '', has_key: false },
    input: '',
    sending: false,
    ...CMS_flash(),

    init() {
      this.scrollBottom();
    },

    scrollBottom() {
      this.$nextTick(() => {
        const el = this.$refs.messages;
        if (el) el.scrollTop = el.scrollHeight;
      });
    },

    async send() {
      const message = String(this.input || '').trim();
      if (!message || this.sending) return;
      this.sending = true;
      this.messages.push({ role: 'user', content: message, events: [] });
      this.input = '';
      this.scrollBottom();

      const r = await CMS_api('api/ai/chat', { message });
      this.sending = false;
      if (!r.ok) {
        this.flash(r.error || 'AI request failed.', 'danger');
        this.scrollBottom();
        return;
      }
      this.messages = Array.isArray(r.messages) ? r.messages : this.messages;
      this.scrollBottom();
    },

    async resetChat() {
      if (this.sending) return;
      if (!confirm('Clear this AI Mode conversation?')) return;
      const r = await CMS_api('api/ai/reset', {});
      if (!r.ok) {
        this.flash(r.error || 'Could not reset chat', 'danger');
        return;
      }
      this.messages = [];
      this.error = '';
      this.flash('Conversation cleared', 'success');
    },
  };
};


// ---- shared value modal. Both editors can show it, but only the view editor does.
// Requires: rules, values, lang, flash() and, optionally, afterFieldSave().
window.CMS_fieldModal = function () {
  let quill = null; // kept out of Alpine's reactive state

  return {
    modalOpen: false, modalFields: [], modalIndex: 0,
    modalValue: '', modalHref: '', modalErr: '', modalSaving: false,

    mediaPickerOpen: false, mediaItems: [], mediaLoading: false, mediaError: '',
    mediaQuery: '', mediaUploading: false, _mediaLoaded: false,

    openFieldModal(list) {
      if (!list || !list.length) return this.flash('No editable fields on this element', 'warning');
      this.modalFields = list.map((f) => {
        const kind = f.kind || (this.rules[f.attr] || {}).kind || 'text';
        const inner = typeof this.fieldText === 'function' ? this.fieldText(f) : '';
        const html = typeof this.fieldHtml === 'function' ? this.fieldHtml(f) : inner;
        const src = typeof this.fieldSrc === 'function' ? this.fieldSrc(f) : '';
        const href = typeof this.fieldHref === 'function' ? this.fieldHref(f) : '';
        return { attr: f.attr, key: f.key, kind, cpos: f.cpos, inner, html, src, href };
      });
      this.modalIndex = 0;
      this.modalErr = '';
      this.mediaPickerOpen = false;
      this.mediaError = '';
      this.mediaQuery = '';
      this.loadModalField();
      this.modalOpen = true;
    },

    loadModalField() {
      const f = this.modalFields[this.modalIndex];
      if (!f) return;
      const saved = this.values && this.values[f.key];
      this.modalHref = '';
      this.mediaPickerOpen = false;
      this.mediaError = '';
      this.mediaQuery = '';
      if (f.attr === 'data-btn') {
        this.modalValue = f.inner || (saved !== undefined && saved !== '' ? saved : f.key);
      } else if (f.attr === 'data-href') {
        this.modalValue = f.inner || (saved !== undefined && saved !== '' ? saved : f.key);
        this.modalHref = f.href || '';
      } else if (f.kind === 'image') {
        this.modalValue = f.src || (saved !== undefined && saved !== '' ? saved : '');
      } else if (f.kind === 'rich') {
        this.modalValue = f.html || f.inner || (saved !== undefined && saved !== '' ? saved : '');
      } else {
        this.modalValue = f.inner || (saved !== undefined && saved !== '' ? saved : f.key);
      }
      if (f.kind === 'rich') this.$nextTick(() => this.mountModalQuill());
    },

    mountModalQuill() {
      if (!this.$refs.modalQuill) return;
      if (!quill) {
        quill = new Quill(this.$refs.modalQuill, {
          theme: 'snow',
          modules: { toolbar: [['bold', 'italic', 'underline'], [{ list: 'bullet' }, { list: 'ordered' }], ['link'], ['clean']] },
        });
      }
      quill.clipboard.dangerouslyPasteHTML(this.modalValue || '');
    },

    async saveModal() {
      const f = this.modalFields[this.modalIndex];
      if (!f) return;
      const useQuill = f.kind === 'rich';
      let value = useQuill && quill ? quill.root.innerHTML : this.modalValue;
      if (f.kind === 'image' && value && !/^(?:[a-z]+:|\/\/|\/)/i.test(value)) {
        value = '/' + value.replace(/^\/+/, '');
      }
      this.modalSaving = true;
      this.modalErr = '';
      const payload = { name: this.name, cpos: f.cpos, value };
      if (f.attr === 'data-href') {
        payload.value = this.modalValue;
        payload.href = this.modalHref;
      }
      const r = await CMS_api('api/views/field', payload);
      this.modalSaving = false;
      if (!r.ok) { this.modalErr = r.error; return; }
      this.flash('Saved', 'success');
      if (this.afterFieldSave) await this.afterFieldSave();
    },

    filteredMediaItems() {
      const q = String(this.mediaQuery || '').trim().toLowerCase();
      if (!q) return this.mediaItems;
      return this.mediaItems.filter((it) => String(it.name || '').toLowerCase().includes(q));
    },

    async openMediaPicker() {
      this.mediaPickerOpen = true;
      this.mediaError = '';
      this.mediaQuery = '';
      await this.loadMediaLibrary();
    },

    closeMediaPicker() {
      this.mediaPickerOpen = false;
      this.mediaError = '';
    },

    async loadMediaLibrary(force = false) {
      if (this.mediaLoading) return;
      if (this._mediaLoaded && !force) return;
      this.mediaLoading = true;
      this.mediaError = '';
      const r = await CMS_api('api/media');
      this.mediaLoading = false;
      if (!r.ok) {
        this.mediaError = r.error || 'Could not load media library';
        return;
      }
      this.mediaItems = Array.isArray(r.items) ? r.items : [];
      this._mediaLoaded = true;
    },

    selectMedia(item) {
      if (!item || !item.path) return;
      const path = String(item.path).replace(/^\/+/, '');
      this.modalValue = path ? '/' + path : '';
      this.modalErr = '';
      this.closeMediaPicker();
    },

    onModalEscape() {
      if (this.mediaPickerOpen) {
        this.closeMediaPicker();
        return;
      }
      this.modalOpen = false;
    },

    async uploadMediaPicker(ev) {
      const input = ev.target;
      const files = Array.from(input.files || []);
      if (!files.length) return;
      this.mediaUploading = true;
      this.mediaError = '';
      const fd = new FormData();
      files.forEach((f) => fd.append('files[]', f));
      try {
        const res = await fetch(`${CMS.base}/admin/api/media/upload`, {
          method: 'POST',
          headers: { Accept: 'application/json', 'X-CSRF-TOKEN': CMS.csrf },
          body: fd,
        });
        const r = await res.json().catch(() => ({}));
        const items = Array.isArray(r.items) ? r.items : [];
        if (items.length) {
          items.forEach((item) => {
            const idx = this.mediaItems.findIndex((x) => x.name === item.name);
            if (idx >= 0) this.mediaItems.splice(idx, 1, item);
            else this.mediaItems.unshift(item);
          });
          this.mediaItems.sort((a, b) => (Number(b.mtime) - Number(a.mtime)) || String(a.name).localeCompare(String(b.name)));
          this._mediaLoaded = true;
          this.selectMedia(items[0]);
        }
        if (!r.ok && !items.length) this.mediaError = r.error || 'Upload failed';
        else if (!r.ok) this.mediaError = r.error || 'Some files could not be uploaded';
      } catch (e) {
        this.mediaError = 'Upload failed';
      }
      this.mediaUploading = false;
      if (input) input.value = '';
    },

    formatMediaBytes(bytes) {
      const n = Number(bytes || 0);
      if (n < 1024) return n + ' B';
      const kb = n / 1024;
      if (kb < 1024) return kb.toFixed(kb >= 10 ? 0 : 1) + ' KB';
      return (kb / 1024).toFixed(2) + ' MB';
    },

    async uploadModal(ev) {
      const file = ev.target.files[0];
      if (!file) return;
      const fd = new FormData();
      fd.append('files[]', file);
      this.mediaError = '';
      const res = await fetch(`${CMS.base}/admin/api/media/upload`, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': CMS.csrf },
        body: fd,
      });
      const data = await res.json().catch(() => ({}));
      const items = Array.isArray(data.items) ? data.items : [];
      if (!res.ok && !items.length) { this.modalErr = data.error || 'Upload failed'; return; }
      if (items[0] && items[0].path) {
        const path = String(items[0].path).replace(/^\/+/, '');
        this.modalValue = path ? '/' + path : '';
        this._mediaLoaded = false;
      }
      if (!res.ok) this.modalErr = data.error || 'Upload failed';
    },
  };
};

// ------------------------------------------------------------ translation files
window.langFiles = function (cfg) {
  const files = Array.isArray(cfg.files) ? cfg.files.slice() : [];
  return {
    files,
    defaultLang: cfg.default || 'en',
    code: '',
    saving: false,
    createOpen: false,
    createErr: '',
    importLang: files[0] ? files[0].code : (cfg.default || 'en'),
    importing: false,
    importOpen: false,
    importErr: '',
    ...CMS_flash(),

    openCreate() {
      this.createErr = '';
      this.code = '';
      this.createOpen = true;
    },

    openImport() {
      this.importErr = '';
      if (!this.importLang && this.files[0]) this.importLang = this.files[0].code;
      this.importOpen = true;
    },

    async create() {
      const code = (this.code || '').trim();
      if (!code) { this.createErr = 'Language code is required'; return; }
      this.saving = true;
      this.createErr = '';
      const r = await CMS_api('api/lang-file/create', { code });
      this.saving = false;
      if (!r.ok) { this.createErr = r.error || 'Could not create language file'; return; }
      this.createOpen = false;
      this.flash('Language file created', 'success');
      location.href = CMS.base + '/admin/lang/' + encodeURIComponent(r.code || code);
    },

    async remove(f) {
      if (!f || f.code === this.defaultLang) return;
      if (!confirm(`Delete language "${f.code}"? This removes its translation file.`)) return;
      const r = await CMS_api('api/lang-file/delete', { code: f.code });
      if (!r.ok) return this.flash(r.error, 'danger');
      this.files = this.files.filter((x) => x.code !== f.code);
      if (this.importLang === f.code) this.importLang = this.files[0] ? this.files[0].code : this.defaultLang;
      this.flash('Language file deleted', 'success');
    },

    async importFile() {
      const lang = this.importLang;
      const input = this.$refs.importFile;
      const file = input && input.files ? input.files[0] : null;
      if (!lang) { this.importErr = 'Choose a language'; return; }
      if (!file) { this.importErr = 'Choose a JSON file to import'; return; }
      this.importing = true;
      this.importErr = '';
      const fd = new FormData();
      fd.append('file', file);
      try {
        const res = await fetch(`${CMS.base}/admin/api/lang/${encodeURIComponent(lang)}/import`, {
          method: 'POST',
          headers: { Accept: 'application/json', 'X-CSRF-TOKEN': CMS.csrf },
          body: fd,
        });
        const r = await res.json().catch(() => ({}));
        this.importing = false;
        if (!res.ok) { this.importErr = r.error || 'Import failed'; return; }
        if (input) input.value = '';
        this.importOpen = false;
        this.flash(`Imported ${r.imported || 0} keys into ${lang}`, 'success');
      } catch (e) {
        this.importing = false;
        this.importErr = 'Import failed';
      }
    },
  };
};

// ------------------------------------------------------------ translation editor
window.langEditor = function (cfg) {
  return {
    lang: cfg.lang,
    q: '', page: 1, pages: 1, total: 0, rows: [],
    err: '', saving: false,
    open: false, isNew: false,
    form: { key: '', oldKey: '', value: '' },

    ...CMS_flash(),

    init() { this.load(); },

    async load() {
      const qs = new URLSearchParams({ q: this.q, page: this.page });
      const r = await CMS_api(`api/lang/${this.lang}?${qs}`);
      if (!r.ok) return this.flash(r.error, 'danger');
      this.rows = r.rows || [];
      this.total = r.total || 0;
      this.pages = r.pages || 1;
      this.page = r.page || 1;
    },

    go(delta) {
      this.page = Math.min(Math.max(1, this.page + delta), this.pages);
      this.load();
    },

    openNew() {
      this.isNew = true;
      this.form = { key: '', oldKey: '', value: '' };
      this.err = '';
      this.open = true;
    },

    edit(r) {
      this.isNew = false;
      this.form = { key: r.key || '', oldKey: r.key || '', value: r.value || '' };
      this.err = '';
      this.open = true;
    },

    async save() {
      this.saving = true;
      this.err = '';
      const r = await CMS_api(`api/lang/${this.lang}/save`, {
        key: this.form.key,
        oldKey: this.form.oldKey,
        value: this.form.value,
      });
      this.saving = false;
      if (!r.ok) {
        this.err = r.error || 'Save failed';
        return;
      }
      this.open = false;
      this.flash('Saved', 'success');
      this.load();
    },

    async del(r) {
      if (!confirm(`Delete "${r.key}" from ${this.lang}?`)) return;
      const x = await CMS_api(`api/lang/${this.lang}/delete`, { key: r.key });
      if (!x.ok) return this.flash(x.error, 'danger');
      this.flash('Deleted', 'success');
      this.load();
    },

    async syncKeys() {
      const r = await CMS_api(`api/lang/${this.lang}/sync`, {});
      if (!r.ok) return this.flash(r.error, 'danger');
      const added = Object.values(r.added || {}).reduce((a, b) => a + Number(b || 0), 0);
      this.flash(added ? `Imported ${added} missing keys` : 'No missing keys found', added ? 'success' : 'info');
      this.load();
    },
  };
};

// ------------------------------------------------------------ view editor (field values only)
window.viewEditor = function (cfg) {
  return {
    views: cfg.views,
    rules: cfg.rules,
    lang: cfg.lang || 'en',
    name: CMS_initialEditorPage(cfg),
    fields: [], values: {}, byPos: {},
    saving: false,
    error: '',

    ...CMS_previewPane(),
    ...CMS_fieldModal(),
    ...CMS_flash(),
    ...CMS_editorState(),

    width: (cfg.prefs && cfg.prefs.width) || 'full',
    rtl: !!(cfg.prefs && cfg.prefs.rtl),
    sideOpen: !!(cfg.prefs && cfg.prefs.panel),

    init() { this.open(this.name); },

    persist() {
      return this.savePrefs('views', {
        page: this.name,
        width: this.width,
        rtl: this.rtl,
        panel: this.sideOpen,
      });
    },

    togglePanel() {
      this.sideOpen = !this.sideOpen;
      this.persist();
    },

    fieldText(f) {
      const doc = this.$refs.frame && this.$refs.frame.contentDocument;
      if (!doc || !f || f.cpos === undefined) return '';
      const el = doc.querySelector('[data-cms-pos="' + this.name + '@' + f.cpos + '"]');
      return el ? (el.textContent || '').trim() : '';
    },

    fieldHtml(f) {
      const doc = this.$refs.frame && this.$refs.frame.contentDocument;
      if (!doc || !f || f.cpos === undefined) return '';
      const el = doc.querySelector('[data-cms-pos="' + this.name + '@' + f.cpos + '"]');
      return el ? (el.innerHTML || '').trim() : '';
    },

    fieldSrc(f) {
      const doc = this.$refs.frame && this.$refs.frame.contentDocument;
      if (!doc || !f || f.cpos === undefined) return '';
      const el = doc.querySelector('[data-cms-pos="' + this.name + '@' + f.cpos + '"]');
      if (!el) return '';
      return el.getAttribute('src') || '';
    },

    fieldHref(f) {
      const doc = this.$refs.frame && this.$refs.frame.contentDocument;
      if (!doc || !f || f.cpos === undefined) return '';
      const el = doc.querySelector('[data-cms-pos="' + this.name + '@' + f.cpos + '"]');
      return el ? (el.getAttribute('href') || '') : '';
    },

    async open(name) {
      const r = await CMS_api(`api/views/show?name=${encodeURIComponent(name)}`);
      if (!r.ok) {
        this.error = r.error;
        return this.flash(r.error, 'danger');
      }
      this.name = name;
      this.setPageParam(name);
      this.fields = r.fields || [];
      this.values = r.values || {};
      this.byPos = r.byPos || {};
      this.error = '';
      this.showPreview(r.html || '');
      this.persist();
    },

    showPreview(html) {
      const frame = this.$refs.frame;
      frame.onload = () => {
        const doc = frame.contentDocument;
        if (!doc) return;
        doc.documentElement.dir = this.rtl ? 'rtl' : 'ltr';
        const hl = doc.createElement('style');
        hl.textContent = '.cms-editable{outline:2px dashed #2563eb !important;outline-offset:2px;background:rgba(37,99,235,.08) !important;border-radius:6px;cursor:pointer !important}a,button,input,textarea,select{cursor:default !important}';
        doc.head.appendChild(hl);
        doc.querySelectorAll('[data-cms-pos]').forEach((el) => {
          const [view, pos] = el.getAttribute('data-cms-pos').split('@');
          if (view === this.name && this.byPos[pos]) el.classList.add('cms-editable');
        });

        // The preview is read-only: stop every click before the page can follow a
        // link or run its own handlers. Only declared fields open the edit modal.
        const block = (e) => {
          e.preventDefault();
          e.stopImmediatePropagation();
        };
        doc.addEventListener('click', (e) => {
          block(e);
          const el = e.target && e.target.closest ? e.target.closest('[data-cms-pos].cms-editable') : null;
          if (el) {
            const [view, pos] = el.getAttribute('data-cms-pos').split('@');
            if (view === this.name) {
              this.openFieldModal(this.byPos[pos] || []);
              return;
            }
          }
          this.flash('This element is not editable', 'info');
        }, true);
        doc.addEventListener('auxclick', block, true);
        doc.addEventListener('submit', block, true);
        doc.addEventListener('contextmenu', block, true);
      };
      frame.srcdoc = html;
    },

    /** Fields are hardcoded individually from the field modal. */
    async save() {
      this.flash('Open a field and click Save changes to hardcode it into the view.', 'info');
    },

    async afterFieldSave() { await this.open(this.name); },
  };
};

// ------------------------------------------------------------ code editor (raw source)
window.codeEditor = function (cfg) {
  let editor = null;

  return {
    views: cfg.views,
    lang: cfg.lang || 'en',
    name: CMS_initialEditorPage(cfg),
    source: '', lastSaved: '', dirty: false,
    tab: ((cfg.prefs && cfg.prefs.tab) === 'php' ? 'view' : (cfg.prefs && cfg.prefs.tab)) || 'view',
    assets: {
      css: { exists: false, url: '', source: '' },
      js:  { exists: false, url: '', source: '' },
    },
    assetLast: { css: '', js: '' },
    script: { exists: false, handler: '', source: '', page_id: null },
    scriptLast: '',
    errors: [], fields: [], vars: [], backups: [],
    parse: null, line: null,
    timer: null,

    ...CMS_flash(),
    ...CMS_editorState(),

    init() { this.open(this.name); },

    persist() {
      return this.savePrefs('code', { page: this.name, tab: this.tab });
    },

    currentText() {
      if (this.tab === 'view') return this.source;
      if (this.tab === 'script') return this.script.source || '';
      return this.assets[this.tab]?.source || '';
    },

    languageFor(tab) {
      if (tab === 'view' || tab === 'script') return 'php';
      return tab === 'css' ? 'css' : 'javascript';
    },

    syncDirty() {
      const assetsDirty = ['css', 'js'].some(t => (this.assets[t]?.source || '') !== (this.assetLast[t] || ''));
      const scriptDirty = (this.script.source || '') !== (this.scriptLast || '');
      this.dirty = this.source !== this.lastSaved || scriptDirty || assetsDirty;
    },

    switchTab(tab) {
      this.tab = tab;
      this.parse = null;
      this.line = null;
      this.persist();
      clearTimeout(this.timer);
      if (tab === 'view' || tab === 'script') this.timer = setTimeout(() => this.refresh(), 100);
      this.$nextTick(() => this.syncEditor());
    },

    relayout() {
      const host = this.$refs.code;
      if (editor && host && host.clientWidth && host.clientHeight) editor.layout();
    },

    syncEditor() {
      if (!this.$refs.code || !window.monaco) return;
      if ((this.tab === 'css' || this.tab === 'js') && !this.assets[this.tab]?.exists) return;
      if (this.tab === 'script' && !this.script.page_id) return;
      if (this.tab === 'script' && !this.script.exists) return;
      const host = this.$refs.code;
      if (!editor) {
        editor = window.monaco.editor.create(host, {
          value: this.currentText(),
          language: this.languageFor(this.tab),
          theme: 'vs',
          automaticLayout: false,
          minimap: { enabled: true },
          fontSize: 13,
        });
        editor.onDidChangeModelContent(() => {
          const text = editor.getValue();
          if (this.tab === 'view') this.source = text;
          else if (this.tab === 'script') this.script.source = text;
          else this.assets[this.tab].source = text;
          this.schedule();
        });
        editor.addCommand(window.monaco.editor.KeyMod.CtrlCmd | window.monaco.editor.KeyCode.KeyS, () => { this.save(); });
      }
      window.monaco.editor.setModelLanguage(editor.getModel(), this.languageFor(this.tab));
      editor.setValue(this.currentText());
      editor.layout();
      editor.focus();
    },

    async open(name) {
      if (this.dirty && !confirm('Discard unsaved changes?')) return;
      const r = await CMS_api(`api/code/read?name=${encodeURIComponent(name)}`);
      if (!r.ok) return this.flash(r.error, 'danger');
      this.name = name;
      this.source = r.source;
      this.lastSaved = r.source;
      this.assets = {
        css: { exists: !!(r.assets?.css?.exists), url: r.assets?.css?.url || '', source: r.assets?.css?.source || '' },
        js:  { exists: !!(r.assets?.js?.exists),  url: r.assets?.js?.url  || '', source: r.assets?.js?.source  || '' },
      };
      this.assetLast = { css: this.assets.css.source, js: this.assets.js.source };
      this.script = {
        exists: !!(r.script?.exists),
        handler: r.script?.handler || '',
        source: r.script?.source || '',
        page_id: r.script?.page_id || null,
      };
      this.scriptLast = this.script.source;
      const allowed = ['view', 'script', 'css', 'js'];
      this.tab = allowed.includes(this.tab) ? this.tab : 'view';
      if (this.tab === 'script' && !this.script.page_id) this.tab = 'view';
      this.setPageParam(name);
      this.syncDirty();
      this.apply(r);
      this.backups = r.backups;
      await this.refresh();
      this.$nextTick(() => this.syncEditor());
      this.persist();
    },

    apply(r) {
      this.errors = r.errors || [];
      this.fields = r.fields || [];
      this.vars = r.vars || [];
    },

    schedule() {
      this.syncDirty();
      if (this.tab !== 'view' && this.tab !== 'script') return;
      clearTimeout(this.timer);
      this.timer = setTimeout(() => this.refresh(), 400);
    },

    async refresh() {
      if (this.tab === 'script') return this.refreshScript();
      const r = await CMS_api('api/code/draft', { name: this.name, source: this.source });
      if (!r.ok) return this.flash(r.error, 'danger');
      this.apply(r);
      this.parse = r.parse || null;
      this.line = r.line || null;
    },

    async refreshScript() {
      if (!this.script.page_id) { this.parse = null; this.line = null; return; }
      const r = await CMS_api('api/code/script/draft', { name: this.name, source: this.script.source || '' });
      if (!r.ok) return this.flash(r.error, 'danger');
      this.parse = r.parse || null;
      this.line = r.line || null;
    },

    goto(line) {
      if (!editor) return this.flash('Editor not ready', 'warning');
      editor.setPosition({ lineNumber: line, column: 1 });
      editor.revealLineInCenter(line);
      editor.focus();
    },

    async save() {
      if (this.tab === 'view') return this.saveCode();
      if (this.tab === 'script') return this.saveScript();
      return this.saveAsset();
    },

    async saveCode() {
      const r = await CMS_api('api/code/save', { name: this.name, source: this.source });
      if (!r.ok) {
        this.apply({ errors: r.errors || this.errors });
        return this.flash(r.error, 'danger');
      }
      this.lastSaved = this.source;
      this.syncDirty();
      this.backups = r.backups;
      this.flash('View saved. A backup of the previous version is kept.', 'success');
    },

    async saveScript() {
      if (!this.script.page_id) return this.flash('No page uses this view', 'warning');
      const r = await CMS_api('api/code/script/save', { name: this.name, source: this.script.source || '' });
      if (!r.ok) return this.flash(r.error, 'danger');
      this.script.exists = true;
      this.script.handler = r.handler || this.script.handler;
      this.script.source = r.source;
      this.scriptLast = r.source;
      this.syncDirty();
      this.flash('PHP saved. A backup of the previous version is kept.', 'success');
    },

    async saveAsset() {
      const type = this.tab;
      if (type !== 'css' && type !== 'js') return;
      const source = this.assets[type].source || '';
      const r = await CMS_api('api/code/asset/save', { name: this.name, type, source });
      if (!r.ok) return this.flash(r.error, 'danger');
      this.assets[type].exists = true;
      this.assets[type].url = r.url;
      this.assets[type].source = r.source;
      this.assetLast[type] = r.source;
      this.syncDirty();
      this.flash(type.toUpperCase() + ' saved. A backup of the previous version is kept.', 'success');
    },

    async createAsset() {
      const type = this.tab;
      if (type === 'script') return this.createScript();
      if (type !== 'css' && type !== 'js') return;
      const r = await CMS_api('api/code/asset/save', { name: this.name, type, source: this.assets[type].source || '' });
      if (!r.ok) return this.flash(r.error, 'danger');
      this.assets[type].exists = true;
      this.assets[type].url = r.url;
      this.assets[type].source = r.source;
      this.assetLast[type] = r.source;
      this.syncDirty();
      this.flash(type.toUpperCase() + ' file created', 'success');
      this.$nextTick(() => this.syncEditor());
    },

    async createScript() {
      if (!this.script.page_id) return this.flash('No page uses this view', 'warning');
      const source = this.script.source || "<?php\n\nreturn function (\\Novel\\Core\\Request $request, array $page): array {\n    return [];\n};\n";
      const r = await CMS_api('api/code/script/save', { name: this.name, source });
      if (!r.ok) return this.flash(r.error, 'danger');
      this.script.exists = true;
      this.script.handler = r.handler || this.script.handler;
      this.script.source = r.source;
      this.scriptLast = r.source;
      this.syncDirty();
      this.flash('PHP file created', 'success');
      this.$nextTick(() => this.syncEditor());
    },

    async restore(file) {
      if (!confirm('Restore this version? The current file is backed up first.')) return;
      const r = await CMS_api('api/code/restore', { name: this.name, file });
      if (!r.ok) return this.flash(r.error, 'danger');
      this.tab = 'view';
      this.persist();
      this.source = r.source;
      this.lastSaved = r.source;
      this.syncDirty();
      this.backups = r.backups;
      await this.refresh();
      this.$nextTick(() => this.syncEditor());
      this.flash('Version restored', 'success');
    },
  };
};

// ----------------------------------------------------------------- pages
window.pagesEditor = function (cfg) {
  return {
    all: Array.isArray(cfg.pages) ? cfg.pages.slice() : [],
    langs: cfg.langs || [],
    q: '',
    statusFilter: 'all',
    methodFilter: 'all',
    perPage: 10,
    page: 1,

    open: false,
    saving: false,
    err: '',
    slugTouched: false,
    routeTouched: false,
    viewTouched: false,
    scriptTouched: false,
    form: emptyPageForm(),

    deleteOpen: false,
    deleting: false,
    deleteErr: '',
    deleteFiles: false,
    deleteTarget: null,

    ...CMS_flash(),

    init() {
      this.page = 1;
    },

    filtered() {
      const q = this.q.trim().toLowerCase();
      return this.all.filter((p) => {
        if (this.statusFilter === 'enabled' && !p.enabled) return false;
        if (this.statusFilter === 'disabled' && p.enabled) return false;
        if (this.methodFilter !== 'all' && !(p.methods || []).includes(this.methodFilter)) return false;
        if (!q) return true;
        const hay = [p.title, p.slug, p.route, p.view, p.handler].join(' ').toLowerCase();
        return hay.includes(q);
      });
    },

    pagesTotal() {
      return Math.max(1, Math.ceil(this.filtered().length / Number(this.perPage || 10)));
    },

    paged() {
      const per = Number(this.perPage || 10);
      const total = this.pagesTotal();
      if (this.page > total) this.page = total;
      if (this.page < 1) this.page = 1;
      const start = (this.page - 1) * per;
      return this.filtered().slice(start, start + per);
    },

    go(delta) {
      this.page = Math.min(Math.max(1, this.page + delta), this.pagesTotal());
    },

    openCreate() {
      this.form = emptyPageForm();
      this.slugTouched = false;
      this.routeTouched = false;
      this.viewTouched = false;
      this.scriptTouched = false;
      this.err = '';
      this.open = true;
    },

    openEdit(p) {
      this.form = {
        id: p.id || '',
        title: p.title || '',
        slug: p.slug || '',
        route: p.route || '',
        view: p.view || '',
        script: p.handler || '',
        methods: Array.isArray(p.methods) ? p.methods.slice() : ['GET'],
        enabled: !!p.enabled,
      };
      this.slugTouched = true;
      this.routeTouched = true;
      this.viewTouched = true;
      this.scriptTouched = true;
      this.err = '';
      this.open = true;
    },

    closeModal() {
      if (this.saving) return;
      this.open = false;
    },

    titleChanged() {
      if (this.form.id) return;
      if (!this.slugTouched) {
        this.form.slug = slugify(this.form.title);
      }
      this.syncDefaults();
    },

    slugChanged() {
      this.slugTouched = true;
      this.form.slug = slugify(this.form.slug);
      this.syncDefaults();
    },

    syncDefaults() {
      if (this.form.id) return;
      const slug = this.form.slug || slugify(this.form.title);
      if (!this.routeTouched) this.form.route = slug ? '/{lang}/' + slug : '/{lang}/';
      if (!this.viewTouched) this.form.view = slug ? slug : '';
      if (!this.scriptTouched) this.form.script = slug ? slug + '.php' : '';
    },

    toggleMethod(method) {
      const has = this.form.methods.includes(method);
      if (has) this.form.methods = this.form.methods.filter((m) => m !== method);
      else this.form.methods = this.form.methods.concat([method]);
    },

    async save() {
      this.err = '';
      if (!this.form.title.trim()) return this.err = 'Title is required.';
      if (!this.form.slug.trim()) return this.err = 'Slug is required.';
      if (!this.form.route.trim()) return this.err = 'Route is required.';
      if (!this.form.view.trim()) return this.err = 'View is required.';
      if (!this.form.script.trim()) return this.err = 'Script is required.';
      if (!this.form.methods.length) return this.err = 'Select at least one method.';

      this.saving = true;
      const payload = {
        id: this.form.id || undefined,
        title: this.form.title,
        slug: this.form.slug,
        route: this.form.route,
        view: this.form.view,
        handler: this.form.script,
        methods: this.form.methods,
        enabled: !!this.form.enabled,
      };
      const r = await CMS_api('api/pages/save', payload);
      this.saving = false;
      if (!r.ok) {
        this.err = r.error || 'Save failed.';
        return;
      }
      const page = r.page;
      const idx = this.all.findIndex((p) => p.id === page.id);
      if (idx >= 0) this.all.splice(idx, 1, page);
      else this.all.push(page);
      this.all.sort((a, b) => String(a.route || '').localeCompare(String(b.route || '')));
      this.open = false;
      this.flash(this.form.id ? 'Page updated' : 'Page created', 'success');
    },

    confirmDelete(p) {
      this.deleteTarget = p;
      this.deleteFiles = false;
      this.deleteErr = '';
      this.deleteOpen = true;
    },

    async doDelete() {
      if (!this.deleteTarget) return;
      this.deleting = true;
      this.deleteErr = '';
      const r = await CMS_api('api/pages/delete', {
        id: this.deleteTarget.id,
        delete_files: !!this.deleteFiles,
      });
      this.deleting = false;
      if (!r.ok) {
        this.deleteErr = r.error || 'Delete failed.';
        return;
      }
      this.all = this.all.filter((p) => p.id !== this.deleteTarget.id);
      this.deleteOpen = false;
      this.flash('Page deleted', 'success');
    },
  };
};

function emptyPageForm() {
  return {
    id: '',
    title: '',
    slug: '',
    route: '/{lang}/',
    view: '',
    script: '',
    methods: ['GET'],
    enabled: true,
  };
}

function slugify(value) {
  return String(value || '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/-+/g, '-')
    .replace(/^-|-$/g, '');
}

// ----------------------------------------------------------------- users
window.usersEditor = function (cfg) {
  return {
    all: Array.isArray(cfg.users) ? cfg.users.slice() : [],
    currentUserId: cfg.currentUserId || '',
    q: '',
    roleFilter: 'all',
    perPage: 10,
    page: 1,

    open: false,
    saving: false,
    err: '',
    form: emptyUserForm(),

    deleteOpen: false,
    deleting: false,
    deleteErr: '',
    deleteTarget: null,

    ...CMS_flash(),

    init() {
      this.page = 1;
    },

    filtered() {
      const q = this.q.trim().toLowerCase();
      return this.all.filter((u) => {
        if (this.roleFilter !== 'all' && u.role !== this.roleFilter) return false;
        if (!q) return true;
        const hay = [u.username, u.email, u.role].join(' ').toLowerCase();
        return hay.includes(q);
      });
    },

    pagesTotal() {
      return Math.max(1, Math.ceil(this.filtered().length / Number(this.perPage || 10)));
    },

    paged() {
      const per = Number(this.perPage || 10);
      const total = this.pagesTotal();
      if (this.page > total) this.page = total;
      if (this.page < 1) this.page = 1;
      const start = (this.page - 1) * per;
      return this.filtered().slice(start, start + per);
    },

    go(delta) {
      this.page = Math.min(Math.max(1, this.page + delta), this.pagesTotal());
    },

    openCreate() {
      this.form = emptyUserForm();
      this.err = '';
      this.open = true;
    },

    openEdit(u) {
      this.form = {
        id: u.id || '',
        username: u.username || '',
        email: u.email || '',
        role: u.role || 'editor',
        password: '',
      };
      this.err = '';
      this.open = true;
    },

    closeModal() {
      if (this.saving) return;
      this.open = false;
    },

    async save() {
      this.err = '';
      if (!this.form.username.trim()) return this.err = 'Username is required.';
      if (!this.form.id && !this.form.password) return this.err = 'Password is required.';
      if (this.form.password && this.form.password.length < 8) return this.err = 'Password must have at least 8 characters.';

      this.saving = true;
      const payload = {
        id: this.form.id || undefined,
        username: this.form.username,
        email: this.form.email,
        role: this.form.role,
        password: this.form.password,
      };
      const r = await CMS_api('api/users/save', payload);
      this.saving = false;
      if (!r.ok) {
        this.err = r.error || 'Save failed.';
        return;
      }
      const user = r.user;
      const idx = this.all.findIndex((u) => u.id === user.id);
      if (idx >= 0) this.all.splice(idx, 1, user);
      else this.all.push(user);
      this.all.sort((a, b) => String(a.username || '').localeCompare(String(b.username || ''), undefined, { sensitivity: 'base' }));
      this.open = false;
      this.flash(this.form.id ? 'User updated' : 'User created', 'success');
    },

    confirmDelete(u) {
      this.deleteTarget = u;
      this.deleteErr = '';
      this.deleteOpen = true;
    },

    async doDelete() {
      if (!this.deleteTarget) return;
      this.deleting = true;
      this.deleteErr = '';
      const r = await CMS_api('api/users/delete', { id: this.deleteTarget.id });
      this.deleting = false;
      if (!r.ok) {
        this.deleteErr = r.error || 'Delete failed.';
        return;
      }
      this.all = this.all.filter((u) => u.id !== this.deleteTarget.id);
      this.deleteOpen = false;
      this.flash('User deleted', 'success');
    },

    fmtDate(value) {
      if (!value) return '—';
      const d = new Date(value);
      if (Number.isNaN(d.getTime())) return String(value);
      return d.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
    },
  };
};

function emptyUserForm() {
  return {
    id: '',
    username: '',
    email: '',
    role: 'editor',
    password: '',
  };
}

// ---------------------------------------------------------------- profile
window.profileEditor = function (cfg) {
  const user = cfg.user || {};
  return {
    saving: false,
    err: '',
    form: {
      username: user.username || '',
      email: user.email || '',
      role: user.role || 'editor',
      password: '',
      current_password: '',
    },

    ...CMS_flash(),

    async save() {
      this.err = '';
      const username = this.form.username.trim();
      const email = this.form.email.trim();
      const password = this.form.password;
      const currentPassword = this.form.current_password;

      if (!username) {
        this.err = 'Username is required.';
        return;
      }
      if (password && password.length < 8) {
        this.err = 'New password must have at least 8 characters.';
        return;
      }
      if (password && !currentPassword) {
        this.err = 'Current password is required to set a new password.';
        return;
      }

      this.saving = true;
      const r = await CMS_api('api/profile/save', {
        username,
        email,
        password,
        current_password: currentPassword,
      });
      this.saving = false;

      if (!r.ok) {
        this.err = r.error || 'Save failed.';
        return;
      }

      const u = r.user || {};
      this.form.username = u.username || username;
      this.form.email = u.email || '';
      this.form.role = u.role || this.form.role;
      this.form.password = '';
      this.form.current_password = '';
      this.syncSidebar(u);
      this.flash(r.message || 'Profile updated', 'success');
    },

    syncSidebar(user) {
      const name = user.username || this.form.username;
      const role = user.role || this.form.role;
      const initial = (name || '?').charAt(0).toUpperCase();

      document.querySelectorAll('.side-avatar').forEach((el) => { el.textContent = initial; });
      document.querySelectorAll('.side-user-info strong').forEach((el) => { el.textContent = name; });
      document.querySelectorAll('.side-user-info small').forEach((el) => { el.textContent = role; });
    },
  };
};

// ----------------------------------------------------------------- media
window.mediaEditor = function (cfg) {
  return {
    all: Array.isArray(cfg.items) ? cfg.items.slice() : [],
    q: '',
    selected: [],
    active: null,
    uploading: false,
    previewOpen: false,
    dragover: false,

    deleteOpen: false,
    deleting: false,
    deleteErr: '',
    deleteNames: [],

    renameOpen: false,
    renaming: false,
    renameErr: '',
    renameValue: '',

    ...CMS_flash(),

    init() {
      if (this.all.length) this.active = this.all[0];
    },

    filtered() {
      const q = this.q.trim().toLowerCase();
      const items = !q ? this.all : this.all.filter((it) => String(it.name || '').toLowerCase().includes(q));
      if (this.active && !items.find((it) => it.name === this.active.name)) {
        this.active = items[0] || null;
      }
      return items;
    },

    isSelected(name) {
      return this.selected.includes(name);
    },

    toggle(name) {
      if (this.isSelected(name)) this.selected = this.selected.filter((n) => n !== name);
      else this.selected = this.selected.concat([name]);
    },

    clearSelection() {
      this.selected = [];
    },

    activate(item, evt) {
      if (evt && evt.target && evt.target.closest('.media-check')) return;
      this.active = item;
    },

    onDragLeave(event) {
      const next = event.relatedTarget;
      if (next && event.currentTarget.contains(next)) return;
      this.dragover = false;
    },

    onDrop(event) {
      this.dragover = false;
      const files = Array.from(event.dataTransfer?.files || []).filter((f) => /^image\/(jpeg|png|gif|webp)$/.test(f.type));
      if (!files.length) return;
      this.uploadFileList(files);
    },

    async uploadFileList(files) {
      if (!files.length) return;
      this.uploading = true;
      const fd = new FormData();
      files.forEach((f) => fd.append('files[]', f));
      try {
        const res = await fetch(CMS.base + '/admin/api/media/upload', {
          method: 'POST',
          headers: { 'X-CSRF-TOKEN': CMS.csrf, 'Accept': 'application/json' },
          body: fd,
        });
        const r = await res.json();
        const items = Array.isArray(r.items) ? r.items : [];
        items.forEach((item) => {
          const idx = this.all.findIndex((x) => x.name === item.name);
          if (idx >= 0) this.all.splice(idx, 1, item);
          else this.all.unshift(item);
        });
        this.all.sort((a, b) => (Number(b.mtime) - Number(a.mtime)) || String(a.name).localeCompare(String(b.name)));
        if (items.length) this.active = items[0];
        if (r.ok) this.flash(items.length + ' image' + (items.length === 1 ? '' : 's') + ' uploaded', 'success');
        else this.flash(r.error || 'Some files could not be uploaded', 'warning');
      } catch (e) {
        this.flash('Upload failed', 'danger');
      }
      this.uploading = false;
    },

    async uploadFiles(event) {
      const input = event.target;
      const files = Array.from(input.files || []);
      await this.uploadFileList(files);
      input.value = '';
    },

    confirmDelete(names) {
      this.deleteNames = Array.isArray(names) && names.length ? names.slice() : this.selected.slice();
      if (!this.deleteNames.length) return;
      this.deleteErr = '';
      this.deleteOpen = true;
    },

    async doDelete() {
      if (!this.deleteNames.length) return;
      this.deleting = true;
      this.deleteErr = '';
      const r = await CMS_api('api/media/delete', { names: this.deleteNames });
      this.deleting = false;
      if (!r.ok && !(Array.isArray(r.deleted) && r.deleted.length)) {
        this.deleteErr = r.error || 'Delete failed.';
        return;
      }
      const deleted = Array.isArray(r.deleted) ? r.deleted : this.deleteNames;
      this.all = this.all.filter((it) => !deleted.includes(it.name));
      this.selected = this.selected.filter((n) => !deleted.includes(n));
      if (this.active && deleted.includes(this.active.name)) this.active = this.all[0] || null;
      this.deleteOpen = false;
      if (r.ok) this.flash(deleted.length + ' image' + (deleted.length === 1 ? '' : 's') + ' deleted', 'success');
      else this.flash(r.error || 'Some files could not be deleted', 'warning');
    },

    openRename() {
      if (!this.active) return;
      this.renameValue = this.active.name || '';
      this.renameErr = '';
      this.renameOpen = true;
      this.$nextTick(() => {
        const input = this.$refs.renameInput;
        if (!input) return;
        input.focus();
        const dot = this.renameValue.lastIndexOf('.');
        input.setSelectionRange(0, dot > 0 ? dot : this.renameValue.length);
      });
    },

    closeRename() {
      if (this.renaming) return;
      this.renameOpen = false;
      this.renameErr = '';
    },

    async doRename() {
      if (!this.active) return;
      const newName = this.renameValue.trim();
      if (!newName) {
        this.renameErr = 'A new file name is required.';
        return;
      }
      this.renaming = true;
      this.renameErr = '';
      const oldName = this.active.name;
      const r = await CMS_api('api/media/rename', { name: oldName, new_name: newName });
      this.renaming = false;
      if (!r.ok) {
        this.renameErr = r.error || 'Rename failed.';
        return;
      }
      const item = r.item;
      const idx = this.all.findIndex((it) => it.name === oldName);
      if (idx >= 0) this.all.splice(idx, 1, item);
      else this.all.unshift(item);
      this.selected = this.selected.map((n) => n === oldName ? item.name : n);
      this.active = item;
      this.renameOpen = false;
      this.flash('Image renamed', 'success');
    },

    absoluteUrl(path) {
      const value = String(path || '');
      if (!value) return '';
      if (/^[a-z][a-z0-9+.\-]*:/i.test(value) || value.startsWith('//')) return value;
      return window.location.origin + (value.startsWith('/') ? value : '/' + value);
    },

    async copyUrl(text) {
      const value = String(text || '');
      try {
        await navigator.clipboard.writeText(value);
        this.flash('Copied to clipboard', 'success');
      } catch (e) {
        const ta = document.createElement('textarea');
        ta.value = value; document.body.appendChild(ta); ta.select();
        document.execCommand('copy'); document.body.removeChild(ta);
        this.flash('Copied to clipboard', 'success');
      }
    },

    formatBytes(bytes) {
      const n = Number(bytes || 0);
      if (n < 1024) return n + ' B';
      const kb = n / 1024;
      if (kb < 1024) return kb.toFixed(kb >= 10 ? 0 : 1) + ' KB';
      return (kb / 1024).toFixed(2) + ' MB';
    },

    fmtDate(ts) {
      const n = Number(ts || 0);
      if (!n) return '—';
      const d = new Date(n * 1000);
      if (Number.isNaN(d.getTime())) return '—';
      return d.toLocaleString(undefined, { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
    },
  };
};

// ---------------------------------------------------------------- settings
window.settingsEditor = function (cfg) {
  const initial = cfg.settings || {};
  const toList = (v) => Array.isArray(v) ? v.join(', ') : String(v || '');

  return {
    saving: false,
    error: '',
    form: {
      app_name: String(initial.app_name || ''),
      db_name: String(initial.db_name || ''),
      session_name: String(initial.session_name || ''),
      default_lang: String(initial.default_lang || 'en'),
      langs: toList(initial.langs),
      rtl: toList(initial.rtl),
      debug: !!initial.debug,
      backups: Number(initial.backups || 10),
      per_page: Number(initial.per_page || 25),
      upload_max_mb: Number(initial.upload_max_mb || 5),
      upload_width: Number(initial.upload_width || 2000),
      agent_enabled: !!initial.agent_enabled,
      agent_api_base: String(initial.agent_api_base || 'https://api.openai.com/v1'),
      agent_model: String(initial.agent_model || ''),
      agent_api_key: '',
      agent_api_key_configured: !!initial.agent_api_key_configured,
      agent_max_steps: Number(initial.agent_max_steps || 8),
      agent_timeout: Number(initial.agent_timeout || 60),
    },

    ...CMS_flash(),

    init() {},

    applySettings(settings) {
      const s = settings || {};
      this.form.app_name = String(s.app_name || '');
      this.form.db_name = String(s.db_name || this.form.db_name || '');
      this.form.session_name = String(s.session_name || this.form.session_name || '');
      this.form.default_lang = String(s.default_lang || 'en');
      this.form.langs = toList(s.langs);
      this.form.rtl = toList(s.rtl);
      this.form.debug = !!s.debug;
      this.form.backups = Number(s.backups || 10);
      this.form.per_page = Number(s.per_page || 25);
      this.form.upload_max_mb = Number(s.upload_max_mb || 5);
      this.form.upload_width = Number(s.upload_width || 2000);
      this.form.agent_enabled = !!s.agent_enabled;
      this.form.agent_api_base = String(s.agent_api_base || 'https://api.openai.com/v1');
      this.form.agent_model = String(s.agent_model || '');
      this.form.agent_api_key = '';
      this.form.agent_api_key_configured = !!s.agent_api_key_configured;
      this.form.agent_max_steps = Number(s.agent_max_steps || 8);
      this.form.agent_timeout = Number(s.agent_timeout || 60);
    },

    async save() {
      this.saving = true;
      this.error = '';
      const payload = {
        app_name: this.form.app_name,
        default_lang: this.form.default_lang,
        langs: this.form.langs,
        rtl: this.form.rtl,
        debug: !!this.form.debug,
        backups: Number(this.form.backups),
        per_page: Number(this.form.per_page),
        upload_max_mb: Number(this.form.upload_max_mb),
        upload_width: Number(this.form.upload_width),
        agent_enabled: !!this.form.agent_enabled,
        agent_api_base: this.form.agent_api_base,
        agent_model: this.form.agent_model,
        agent_api_key: this.form.agent_api_key,
        agent_max_steps: Number(this.form.agent_max_steps),
        agent_timeout: Number(this.form.agent_timeout),
      };
      const r = await CMS_api('api/settings/save', payload);
      this.saving = false;
      if (!r.ok) {
        this.error = r.error || 'Save failed.';
        this.flash(this.error, 'danger');
        return;
      }
      this.applySettings(r.settings || {});
      this.flash('Settings saved', 'success');
    },
  };
};

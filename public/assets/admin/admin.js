// Admin screens: translation editor and view editor. Loaded before Alpine.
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

// ------------------------------------------------------------ translations
window.langEditor = function (cfg) {
  let quill = null; // kept out of Alpine's reactive state

  return {
    lang: cfg.lang,
    q: '', filter: '', page: 1, pages: 1, total: 0, rows: [],
    msg: '', err: '', saving: false,
    open: false, isNew: false, rich: false,
    form: { key: '', oldKey: '', value: '', kind: 'text' },

    init() { this.load(); },

    flash(text) {
      this.msg = text;
      setTimeout(() => { if (this.msg === text) this.msg = ''; }, 4000);
    },

    async load() {
      const qs = new URLSearchParams({ q: this.q, filter: this.filter, page: this.page });
      const r = await CMS_api(`api/lang/${this.lang}?${qs}`);
      if (!r.ok) return this.flash(r.error);
      this.rows = r.rows;
      this.total = r.total;
      this.pages = r.pages;
      this.page = r.page;
    },

    go(delta) {
      this.page = Math.min(Math.max(1, this.page + delta), this.pages);
      this.load();
    },

    openNew() { this.isNew = true; this.setForm({ key: '', value: '', kind: 'text' }); },
    edit(r) { this.isNew = false; this.setForm(r); },

    setForm(r) {
      this.form = { key: r.key, oldKey: this.isNew ? '' : r.key, value: r.value || '', kind: r.kind || 'text' };
      this.rich = !!r.rich && r.kind !== 'image';
      this.err = '';
      this.open = true;
      if (this.rich) this.$nextTick(() => this.mountQuill());
    },

    toggleRich() {
      if (this.rich) {
        // leaving rich text: keep what Quill has as the plain value
        if (quill) this.form.value = quill.root.innerHTML;
        this.rich = false;
      } else {
        this.rich = true;
        this.$nextTick(() => this.mountQuill());
      }
    },

    mountQuill() {
      if (!quill) {
        quill = new Quill(this.$refs.quill, {
          theme: 'snow',
          modules: { toolbar: [['bold', 'italic', 'underline'], [{ list: 'bullet' }, { list: 'ordered' }], ['link'], ['clean']] },
        });
      }
      quill.clipboard.dangerouslyPasteHTML(this.form.value || '');
    },

    async save() {
      this.saving = true;
      this.err = '';
      const value = this.rich && quill ? quill.root.innerHTML : this.form.value;
      const r = await CMS_api(`api/lang/${this.lang}/save`, { key: this.form.key, oldKey: this.form.oldKey, value });
      this.saving = false;
      if (!r.ok) { this.err = r.error; return; }
      this.open = false;
      this.flash('Saved');
      this.load();
    },

    async del(r) {
      if (!confirm(`Delete "${r.key}" from ${this.lang}?`)) return;
      const x = await CMS_api(`api/lang/${this.lang}/delete`, { key: r.key });
      if (!x.ok) return this.flash(x.error);
      this.flash('Deleted');
      this.load();
    },

    async sync() {
      const r = await CMS_api(`api/lang/${this.lang}/sync`, {});
      if (!r.ok) return this.flash(r.error);
      const added = Object.values(r.added).reduce((a, b) => a + b, 0);
      this.flash(added ? `Added ${added} missing keys` : 'Nothing missing');
      this.load();
    },

    async upload(ev) {
      const file = ev.target.files[0];
      if (!file) return;
      const fd = new FormData();
      fd.append('file', file);
      const res = await fetch(`${CMS.base}/admin/api/upload`, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': CMS.csrf },
        body: fd,
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok) { this.err = data.error || 'Upload failed'; return; }
      this.form.value = data.path;
    },
  };
};

// ------------------------------------------------------------ view editor
window.viewEditor = function (cfg) {
  let editor = null;

  return {
    views: cfg.views,
    rules: cfg.rules,
    lang: cfg.lang || 'en',
    values: {},
    name: cfg.views[0] || '',
    source: '', lastSaved: '', dirty: false,
    errors: [], fields: [], values: {}, tags: [], vars: [], backups: [],
    modalOpen: false, modalFields: [], modalIndex: 0, modalValue: '', modalRich: false, modalErr: '', modalSaving: false,
    sideOpen: false,
    parse: null, line: null,
    tab: 'code', width: 'full', rtl: false,
    picked: null, pickAttr: '', pickKey: '',
    msg: '', timer: null,

    init() { this.open(this.name); },

    syncEditor() {
      if (!this.$refs.code || !window.monaco) return;
      const host = this.$refs.code;
      if (!editor) {
        editor = window.monaco.editor.create(host, {
          value: this.source || '',
          language: 'php',
          theme: 'vs',
          automaticLayout: true,
          minimap: { enabled: true },
          fontSize: 13,
        });
        editor.onDidChangeModelContent(() => {
          this.source = editor.getValue();
          this.schedule();
        });
        editor.addCommand(window.monaco.editor.KeyMod.CtrlCmd | window.monaco.editor.KeyCode.KeyS, () => { this.save(); });
      }
      editor.setValue(this.source);
      editor.focus();
    },

    editorOffset(pos, value) {
      const lines = value.split('\n');
      let off = 0;
      for (let i = 0; i < pos.lineNumber - 1 && i < lines.length; i++) off += lines[i].length + 1;
      return off + (pos.column - 1);
    },

    selectedEditorText() {
      if (!editor) return '';
      const sel = editor.getSelection();
      const start = sel ? sel.active : editor.getPosition();
      const end = sel ? sel.anchor : start;
      const first = start.lineNumber < end.lineNumber || (start.lineNumber === end.lineNumber && start.column <= end.column) ? start : end;
      const last = start.lineNumber < end.lineNumber || (start.lineNumber === end.lineNumber && start.column > end.column) ? end : start;
      const value = editor.getValue();
      const startOff = this.editorOffset(first, value);
      const endOff = this.editorOffset(last, value);
      return value.slice(startOff, endOff);
    },

    editorRange() {
      const sel = editor.getSelection();
      const start = sel ? sel.active : editor.getPosition();
      const end = sel ? sel.anchor : start;
      const first = start.lineNumber < end.lineNumber || (start.lineNumber === end.lineNumber && start.column <= end.column) ? start : end;
      const last = start.lineNumber < end.lineNumber || (start.lineNumber === end.lineNumber && start.column > end.column) ? end : start;
      return {
        startLineNumber: first.lineNumber,
        startColumn: first.column,
        endLineNumber: last.lineNumber,
        endColumn: last.column,
      };
    },

    flash(text) {
      this.msg = text;
      setTimeout(() => { if (this.msg === text) this.msg = ''; }, 4000);
    },

    async open(name) {
      if (this.dirty && !confirm('Discard unsaved changes?')) return;
      const r = await CMS_api(`api/views/read?name=${encodeURIComponent(name)}`);
      if (!r.ok) return this.flash(r.error);
      this.name = name;
      this.source = r.source;
      this.lastSaved = r.source;
      this.dirty = false;
      this.picked = null;
      this.apply(r);
      this.backups = r.backups;
      await this.refresh();
      this.syncEditor();
    },

    apply(r) {
      this.errors = r.errors || [];
      this.fields = r.fields || [];
      this.values = r.values || {};
      this.tags = r.tags || [];
      this.vars = r.vars || [];
    },

    schedule() {
      this.dirty = this.source !== this.lastSaved;
      clearTimeout(this.timer);
      this.timer = setTimeout(() => this.refresh(), 400);
    },

    async refresh() {
      const r = await CMS_api('api/views/draft', { name: this.name, source: this.source });
      if (!r.ok) return this.flash(r.error);
      this.apply(r);
      this.parse = r.parse || null;
      this.line = r.line || null;
      if (r.html !== undefined && r.ok) this.showPreview(r.html);
    },

    showPreview(html) {
      const frame = this.$refs.frame;
      frame.onload = () => {
        const doc = frame.contentDocument;
        if (!doc) return;
        doc.documentElement.dir = this.rtl ? 'rtl' : 'ltr';
        const hl = doc.createElement('style');
        hl.textContent = '.cms-editable{outline:2px dashed #2563eb !important;outline-offset:2px;background:rgba(37,99,235,.08) !important;border-radius:6px;cursor:pointer}';
        doc.head.appendChild(hl);
        const rules = this.rules || {};
        const isEditable = (node, attr) => {
          const rule = rules[attr];
          if (!rule) return false;
          const tag = (node.tagName || '').toLowerCase();
          const allow = Array.isArray(rule.allow) ? rule.allow : [];
          const deny = Array.isArray(rule.deny) ? rule.deny : [];
          return allow.includes(tag) || (!deny.includes(tag) && allow.length === 0);
        };
        doc.querySelectorAll('[data-cms-pos]').forEach((el) => {
          const add = (node) => {
            const attrs = node.attributes;
            if (attrs) {
              for (let i = 0; i < attrs.length; i++) {
                const name = attrs[i].name;
                if (name && name.indexOf('data-') === 0 && name !== 'data-cms-pos' && isEditable(node, name)) { node.classList.add('cms-editable'); break; }
              }
            }
            Array.from(node.children || []).forEach(add);
          };
          add(el);
        });
        doc.addEventListener('click', (e) => {
          const el = e.target.closest('[data-cms-pos].cms-editable');
          if (!el) return;
          e.preventDefault();
          e.stopPropagation();
          const [view, pos] = el.getAttribute('data-cms-pos').split('@');
          if (view !== this.name) return this.flash(`This element comes from ${view}. Open that view to edit it.`);
          this.pick(Number(pos));
        }, true);
      };
      frame.srcdoc = html;
    },

    // ---- click an element in the preview: show only the data-* fields that fit its tag
    pick(cpos) {
      const t = this.tags.find((x) => x.cpos === cpos);
      if (!t) return this.flash('Element not found in the source');
      this.picked = t;
      this.pickAttr = '';
      this.pickKey = '';
      try { this.openModal(t); } catch (e) { this.flash(e && e.message ? e.message : 'Error'); }
    },

    attrList() {
      return this.picked ? Object.entries(this.picked.attrs) : [];
    },

    addable() {
      if (!this.picked) return [];
      return this.picked.allowed.filter((a) => !(a in this.picked.attrs));
    },

    addAttr() {
      const t = this.picked;
      const key = this.pickKey.trim();
      if (!t || !this.pickAttr || !key) return this.flash('Choose a field and enter its key');
      if (/["<>]/.test(key)) return this.flash('The key cannot contain quotes or < >');
      const at = t.cpos + 1 + t.name.length;
      this.source = this.source.slice(0, at) + ` ${this.pickAttr}="${key}"` + this.source.slice(at);
      this.picked = null;
      this.dirty = true;
      this.refresh();
      this.flash('Field added');
    },

    removeAttr(attr) {
      const t = this.picked;
      if (!t) return;
      const end = this.source.indexOf('>', t.cpos);
      const seg = this.source.slice(t.cpos, end + 1);
      const re = new RegExp(`\\s${attr}\\s*=\\s*(?:"[^"]*"|'[^']*'|[^\\s>]+)`, 'i');
      this.source = this.source.slice(0, t.cpos) + seg.replace(re, '') + this.source.slice(end + 1);
      this.picked = null;
      this.dirty = true;
      this.refresh();
    },

    // ---- editing helpers
    insert(text) {
      if (!editor) return this.flash('Editor not ready');
      const sel = editor.getSelection();
      const start = sel ? sel.active : editor.getPosition();
      const end = sel ? sel.anchor : start;
      const range = {
        startLineNumber: Math.min(start.lineNumber, end.lineNumber),
        startColumn: Math.min(start.column, end.column),
        endLineNumber: Math.max(start.lineNumber, end.lineNumber),
        endColumn: Math.max(start.column, end.column),
      };
      editor.executeEdits('insert', [{ range, text }]);
      this.source = editor.getValue();
      this.schedule();
    },

    insertVar(v) { this.insert(`<?= e($${v}) ?>`); },

    wrapT() {
      if (!editor) return this.flash('Editor not ready');
      const selected = this.selectedEditorText();
      if (!selected) return this.flash('Select the text to translate first');
      if (/[<>]/.test(selected)) return this.flash('Select plain text, not HTML');
      const escaped = selected.replace(/\\/g, '\\\\').replace(/'/g, "\\'");
      this.insert(`<?= __('${escaped}') ?>`);
    },

    goto(line) {
      if (!editor) return this.flash('Editor not ready');
      const value = editor.getValue();
      const lines = value.split('\n');
      let off = 0;
      for (let i = 0; i < line - 1 && i < lines.length; i++) off += lines[i].length + 1;
      let lineStart = 0;
      for (let i = 0; i < line - 1 && i < lines.length; i++) lineStart += (lines[i] || '').length + 1;
      editor.setPosition({ lineNumber: line, column: off - lineStart + 1 });
      editor.revealLineInCenter(line);
    },

    openModal(t) {
      if (!t) { this.flash('Element not found'); return; }
      const attrs = t.attrs || {};
      const list = Object.keys(attrs).filter((a) => this.rules[a]);
      if (!list.length) return this.flash('No editable fields on this element');
      this.modalFields = list.map((a) => ({ attr: a, key: attrs[a] }));
      this.modalIndex = 0;
      this.loadModalField();
      this.modalErr = '';
      this.modalOpen = true;
    },

    loadModalField() {
      const f = this.modalFields[this.modalIndex];
      if (!f) return;
      const rule = this.rules[f.attr] || {};
      f.kind = rule.kind || 'text';
      this.modalValue = (this.values && this.values[f.key]) ? this.values[f.key] : f.key;
      this.modalRich = f.kind === 'rich';
      if (this.modalRich) this.$nextTick(() => this.mountModalQuill());
    },

    mountModalQuill() {
      if (!this.$refs.modalQuill) return;
      if (this._modalQuill) {
        this._modalQuill.clipboard.dangerouslyPasteHTML(this.modalValue || '');
        return;
      }
      this._modalQuill = new Quill(this.$refs.modalQuill, {
        theme: 'snow',
        modules: { toolbar: [['bold', 'italic', 'underline'], [{ list: 'bullet' }, { list: 'ordered' }], ['link'], ['clean']] },
      });
      this._modalQuill.clipboard.dangerouslyPasteHTML(this.modalValue || '');
    },

    toggleModalRich() {
      if (this.modalRich) {
        if (this._modalQuill) this.modalValue = this._modalQuill.root.innerHTML;
        this.modalRich = false;
      } else {
        this.modalRich = true;
        this.$nextTick(() => this.mountModalQuill());
      }
    },
    modalPrev() { if (this.modalIndex > 0) { this.modalIndex--; this.loadModalField(); } },
    modalNext() { if (this.modalIndex < this.modalFields.length - 1) { this.modalIndex++; this.loadModalField(); } },

    async saveModal() {
      const f = this.modalFields[this.modalIndex];
      if (!f) return;
      const value = this.modalRich && this._modalQuill ? this._modalQuill.root.innerHTML : this.modalValue;
      this.modalSaving = true;
      this.modalErr = '';
      const r = await CMS_api(`api/lang/${this.lang}/save`, { key: f.key, oldKey: f.key, value });
      this.modalSaving = false;
      if (!r.ok) { this.modalErr = r.error; return; }
      this.values[f.key] = value;
      this.flash('Saved');
      await this.refresh();
    },

    async uploadModal(ev) {
      const file = ev.target.files[0];
      if (!file) return;
      const fd = new FormData();
      fd.append('file', file);
      const res = await fetch(`${CMS.base}/admin/api/upload`, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': CMS.csrf },
        body: fd,
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok) { this.modalErr = data.error || 'Upload failed'; return; }
      this.modalValue = data.path;
    },
    setW(w) { this.width = w; },

    toggleRtl() {
      this.rtl = !this.rtl;
      const doc = this.$refs.frame.contentDocument;
      if (doc) doc.documentElement.dir = this.rtl ? 'rtl' : 'ltr';
    },

    drag(ev) {
      const frame = this.$refs.frame;
      const startX = ev.clientX;
      const startW = frame.getBoundingClientRect().width;
      const move = (e) => { this.width = Math.max(320, Math.round(startW + (e.clientX - startX))); };
      const up = () => {
        window.removeEventListener('pointermove', move);
        window.removeEventListener('pointerup', up);
      };
      window.addEventListener('pointermove', move);
      window.addEventListener('pointerup', up);
    },

    // ---- save and history
    async save() {
      const r = await CMS_api('api/views/save', { name: this.name, source: this.source });
      if (!r.ok) {
        this.apply({ errors: r.errors || this.errors });
        return this.flash(r.error);
      }
      this.lastSaved = this.source;
      this.dirty = false;
      this.backups = r.backups;
      this.flash('Saved. A backup of the previous version is kept.');
    },

    async restore(file) {
      if (!confirm('Restore this version? The current file is backed up first.')) return;
      const r = await CMS_api('api/views/restore', { name: this.name, file });
      if (!r.ok) return this.flash(r.error);
      this.source = r.source;
      this.lastSaved = r.source;
      this.dirty = false;
      this.backups = r.backups;
      await this.refresh();
      this.flash('Version restored');
    },
  };
};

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

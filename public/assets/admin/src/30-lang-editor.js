// ------------------------------------------------------------ translations
window.langEditor = function (cfg) {
  let quill = null; // kept out of Alpine's reactive state

  return {
    lang: cfg.lang,
    q: '', filter: '', page: 1, pages: 1, total: 0, rows: [],
    err: '', saving: false,
    open: false, isNew: false, rich: false,
    form: { key: '', oldKey: '', value: '', kind: 'text' },

    ...CMS_flash(),

    init() { this.load(); },

    async load() {
      const qs = new URLSearchParams({ q: this.q, filter: this.filter, page: this.page });
      const r = await CMS_api(`api/lang/${this.lang}?${qs}`);
      if (!r.ok) return this.flash(r.error, 'danger');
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

    async sync() {
      const r = await CMS_api(`api/lang/${this.lang}/sync`, {});
      if (!r.ok) return this.flash(r.error, 'danger');
      const added = Object.values(r.added).reduce((a, b) => a + b, 0);
      this.flash(added ? `Added ${added} missing keys` : 'Nothing missing', added ? 'success' : 'info');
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

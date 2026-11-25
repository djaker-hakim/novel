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

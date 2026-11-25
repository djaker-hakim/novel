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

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

    fieldHref(f) {
      const doc = this.$refs.frame && this.$refs.frame.contentDocument;
      if (!doc || !f || f.cpos === undefined) return '';
      const el = doc.querySelector('[data-cms-pos="' + this.name + '@' + f.cpos + '"]');
      return el ? (el.getAttribute('href') || el.getAttribute('data-href') || '') : '';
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

    /** Save translation-backed values. Button/link text is hardcoded from its modal. */
    async save() {
      if (!this.fields.length) return this.flash('This page has no editable fields', 'warning');
      this.saving = true;
      const failed = [];
      let saved = 0;
      for (const f of this.fields) {
        if (f.attr === 'data-btn' || f.attr === 'data-href') continue; // hardcoded from their modals
        const value = (this.values && this.values[f.key]) || f.key;
        const r = await CMS_api(`api/lang/${this.lang}/save`, { key: f.key, oldKey: f.key, value });
        if (r.ok) saved++;
        else failed.push(`${f.key}: ${r.error}`);
      }
      this.saving = false;
      if (failed.length) return this.flash(failed.join(' · '), 'danger');
      this.flash(`Saved ${saved} field${saved === 1 ? '' : 's'}`, 'success');
      await this.open(this.name);
    },

    async afterFieldSave() { await this.open(this.name); },
  };
};

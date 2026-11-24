
// ---- shared value modal. Both editors can show it, but only the view editor does.
// Requires: rules, values, lang, flash() and, optionally, afterFieldSave().
window.CMS_fieldModal = function () {
  let quill = null; // kept out of Alpine's reactive state

  return {
    modalOpen: false, modalFields: [], modalIndex: 0,
    modalValue: '', modalHref: '', modalErr: '', modalSaving: false,

    openFieldModal(list) {
      if (!list || !list.length) return this.flash('No editable fields on this element', 'warning');
      this.modalFields = list.map((f) => ({
        attr: f.attr,
        key: f.key,
        kind: f.kind || (this.rules[f.attr] || {}).kind || 'text',
        cpos: f.cpos,
        inner: (f.attr === 'data-btn' || f.attr === 'data-href') && typeof this.fieldText === 'function'
          ? this.fieldText(f)
          : '',
        href: f.attr === 'data-href' && typeof this.fieldHref === 'function' ? this.fieldHref(f) : '',
      }));
      this.modalIndex = 0;
      this.modalErr = '';
      this.loadModalField();
      this.modalOpen = true;
    },

    loadModalField() {
      const f = this.modalFields[this.modalIndex];
      if (!f) return;
      const saved = this.values && this.values[f.key];
      this.modalHref = '';
      if (f.attr === 'data-btn') {
        this.modalValue = f.inner || f.key;
      } else if (f.attr === 'data-href') {
        this.modalValue = f.inner || f.key;
        this.modalHref = f.href || f.key;
      } else {
        this.modalValue = saved !== undefined && saved !== '' ? saved : f.key;
      }
      if (f.kind === 'rich' || f.kind === 'text') this.$nextTick(() => this.mountModalQuill());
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
      const useQuill = f.kind === 'rich' || f.kind === 'text';
      const value = useQuill && quill ? quill.root.innerHTML : this.modalValue;
      this.modalSaving = true;
      this.modalErr = '';
      let r;
      if (f.attr === 'data-btn') {
        r = await CMS_api('api/views/button', { name: this.name, cpos: f.cpos, value });
      } else if (f.attr === 'data-href') {
        r = await CMS_api('api/views/link', { name: this.name, cpos: f.cpos, text: this.modalValue, href: this.modalHref });
      } else {
        r = await CMS_api(`api/lang/${this.lang}/save`, { key: f.key, oldKey: f.key, value });
      }
      this.modalSaving = false;
      if (!r.ok) { this.modalErr = r.error; return; }
      if (f.attr !== 'data-btn' && f.attr !== 'data-href') this.values[f.key] = value;
      this.flash('Saved', 'success');
      if (this.afterFieldSave) await this.afterFieldSave();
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
  };
};

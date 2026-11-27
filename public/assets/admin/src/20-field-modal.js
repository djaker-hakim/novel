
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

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

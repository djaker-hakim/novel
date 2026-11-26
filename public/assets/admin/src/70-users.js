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

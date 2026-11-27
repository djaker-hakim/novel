// ---------------------------------------------------------------- profile
window.profileEditor = function (cfg) {
  const user = cfg.user || {};
  return {
    saving: false,
    err: '',
    form: {
      username: user.username || '',
      email: user.email || '',
      role: user.role || 'editor',
      password: '',
      current_password: '',
    },

    ...CMS_flash(),

    async save() {
      this.err = '';
      const username = this.form.username.trim();
      const email = this.form.email.trim();
      const password = this.form.password;
      const currentPassword = this.form.current_password;

      if (!username) {
        this.err = 'Username is required.';
        return;
      }
      if (password && password.length < 8) {
        this.err = 'New password must have at least 8 characters.';
        return;
      }
      if (password && !currentPassword) {
        this.err = 'Current password is required to set a new password.';
        return;
      }

      this.saving = true;
      const r = await CMS_api('api/profile/save', {
        username,
        email,
        password,
        current_password: currentPassword,
      });
      this.saving = false;

      if (!r.ok) {
        this.err = r.error || 'Save failed.';
        return;
      }

      const u = r.user || {};
      this.form.username = u.username || username;
      this.form.email = u.email || '';
      this.form.role = u.role || this.form.role;
      this.form.password = '';
      this.form.current_password = '';
      this.syncSidebar(u);
      this.flash(r.message || 'Profile updated', 'success');
    },

    syncSidebar(user) {
      const name = user.username || this.form.username;
      const role = user.role || this.form.role;
      const initial = (name || '?').charAt(0).toUpperCase();

      document.querySelectorAll('.side-avatar').forEach((el) => { el.textContent = initial; });
      document.querySelectorAll('.side-user-info strong').forEach((el) => { el.textContent = name; });
      document.querySelectorAll('.side-user-info small').forEach((el) => { el.textContent = role; });
    },
  };
};

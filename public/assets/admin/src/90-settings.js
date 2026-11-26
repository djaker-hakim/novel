// ---------------------------------------------------------------- settings
window.settingsEditor = function (cfg) {
  const initial = cfg.settings || {};
  const toList = (v) => Array.isArray(v) ? v.join(', ') : String(v || '');

  return {
    saving: false,
    error: '',
    form: {
      app_name: String(initial.app_name || ''),
      db_name: String(initial.db_name || ''),
      session_name: String(initial.session_name || ''),
      default_lang: String(initial.default_lang || 'en'),
      langs: toList(initial.langs),
      rtl: toList(initial.rtl),
      debug: !!initial.debug,
      backups: Number(initial.backups || 10),
      per_page: Number(initial.per_page || 25),
      upload_max_mb: Number(initial.upload_max_mb || 5),
      upload_width: Number(initial.upload_width || 2000),
      agent_enabled: !!initial.agent_enabled,
      agent_api_base: String(initial.agent_api_base || 'https://api.openai.com/v1'),
      agent_model: String(initial.agent_model || ''),
      agent_api_key: '',
      agent_api_key_configured: !!initial.agent_api_key_configured,
      agent_max_steps: Number(initial.agent_max_steps || 8),
      agent_timeout: Number(initial.agent_timeout || 60),
    },

    ...CMS_flash(),

    init() {},

    applySettings(settings) {
      const s = settings || {};
      this.form.app_name = String(s.app_name || '');
      this.form.db_name = String(s.db_name || this.form.db_name || '');
      this.form.session_name = String(s.session_name || this.form.session_name || '');
      this.form.default_lang = String(s.default_lang || 'en');
      this.form.langs = toList(s.langs);
      this.form.rtl = toList(s.rtl);
      this.form.debug = !!s.debug;
      this.form.backups = Number(s.backups || 10);
      this.form.per_page = Number(s.per_page || 25);
      this.form.upload_max_mb = Number(s.upload_max_mb || 5);
      this.form.upload_width = Number(s.upload_width || 2000);
      this.form.agent_enabled = !!s.agent_enabled;
      this.form.agent_api_base = String(s.agent_api_base || 'https://api.openai.com/v1');
      this.form.agent_model = String(s.agent_model || '');
      this.form.agent_api_key = '';
      this.form.agent_api_key_configured = !!s.agent_api_key_configured;
      this.form.agent_max_steps = Number(s.agent_max_steps || 8);
      this.form.agent_timeout = Number(s.agent_timeout || 60);
    },

    async save() {
      this.saving = true;
      this.error = '';
      const payload = {
        app_name: this.form.app_name,
        default_lang: this.form.default_lang,
        langs: this.form.langs,
        rtl: this.form.rtl,
        debug: !!this.form.debug,
        backups: Number(this.form.backups),
        per_page: Number(this.form.per_page),
        upload_max_mb: Number(this.form.upload_max_mb),
        upload_width: Number(this.form.upload_width),
        agent_enabled: !!this.form.agent_enabled,
        agent_api_base: this.form.agent_api_base,
        agent_model: this.form.agent_model,
        agent_api_key: this.form.agent_api_key,
        agent_max_steps: Number(this.form.agent_max_steps),
        agent_timeout: Number(this.form.agent_timeout),
      };
      const r = await CMS_api('api/settings/save', payload);
      this.saving = false;
      if (!r.ok) {
        this.error = r.error || 'Save failed.';
        this.flash(this.error, 'danger');
        return;
      }
      this.applySettings(r.settings || {});
      this.flash('Settings saved', 'success');
    },
  };
};

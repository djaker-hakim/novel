// ---------------------------------------------------------------- ai mode
window.aiMode = function (cfg) {
  return {
    messages: Array.isArray(cfg.messages) ? cfg.messages : [],
    status: cfg.status || { enabled: false, configured: false, model: '', api_base: '', has_key: false },
    input: '',
    sending: false,
    ...CMS_flash(),

    init() {
      this.scrollBottom();
    },

    scrollBottom() {
      this.$nextTick(() => {
        const el = this.$refs.messages;
        if (el) el.scrollTop = el.scrollHeight;
      });
    },

    async send() {
      const message = String(this.input || '').trim();
      if (!message || this.sending) return;
      this.sending = true;
      this.messages.push({ role: 'user', content: message, events: [] });
      this.input = '';
      this.scrollBottom();

      const r = await CMS_api('api/ai/chat', { message });
      this.sending = false;
      if (!r.ok) {
        this.flash(r.error || 'AI request failed.', 'danger');
        this.scrollBottom();
        return;
      }
      this.messages = Array.isArray(r.messages) ? r.messages : this.messages;
      this.scrollBottom();
    },

    async resetChat() {
      if (this.sending) return;
      if (!confirm('Clear this AI Mode conversation?')) return;
      const r = await CMS_api('api/ai/reset', {});
      if (!r.ok) {
        this.flash(r.error || 'Could not reset chat', 'danger');
        return;
      }
      this.messages = [];
      this.error = '';
      this.flash('Conversation cleared', 'success');
    },
  };
};

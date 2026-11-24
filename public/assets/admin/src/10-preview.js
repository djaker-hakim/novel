// ---- preview controls (view editor only)
window.CMS_previewPane = function () {
  return {
    width: 'full', rtl: false,

    setW(w) {
      this.width = w;
      if (typeof this.persist === 'function') this.persist();
    },

    toggleRtl() {
      this.rtl = !this.rtl;
      const doc = this.$refs.frame.contentDocument;
      if (doc) doc.documentElement.dir = this.rtl ? 'rtl' : 'ltr';
      if (typeof this.persist === 'function') this.persist();
    },

    drag(ev) {
      const frame = this.$refs.frame;
      const startX = ev.clientX;
      const startW = frame.getBoundingClientRect().width;
      const move = (e) => { this.width = Math.max(320, Math.round(startW + (e.clientX - startX))); };
      const up = () => {
        window.removeEventListener('pointermove', move);
        window.removeEventListener('pointerup', up);
        if (typeof this.persist === 'function') this.persist();
      };
      window.addEventListener('pointermove', move);
      window.addEventListener('pointerup', up);
    },
  };
};

<script>
(function(){
  var body = document.body;
  var mobile = document.getElementById('mobileToggle');
  if (mobile) mobile.addEventListener('click', function(){
    body.classList.toggle('sidebar-open');
  });
})();
</script>
<?php if (($bodyClass ?? '') === 'admin code'): ?>
<script src="https://unpkg.com/monaco-editor@0.52.2/min/vs/loader.js"></script>
<script>
  require.config({ paths: { vs: "https://unpkg.com/monaco-editor@0.52.2/min/vs" } });
  window.MonacoEnvironment = {
    getWorkerUrl: function () {
      return "self.MonacoEnvironment = { baseUrl: 'https://unpkg.com/monaco-editor@0.52.2/min/' }; importScripts('https://unpkg.com/monaco-editor@0.52.2/min/vs/base/worker/workerMain.js');";
    },
  };
  require(["vs/editor/editor.main"], function () {
    window.monaco = monaco;
  });
</script>
<?php endif ?>
<script src="<?= e(asset('vendor/quill.js')) ?>"></script>
<script src="<?= e(asset('admin/admin.js')) ?>"></script>
<script defer src="<?= e(asset('vendor/alpine.min.js')) ?>"></script>
</div>
</body>
</html>
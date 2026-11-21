<script>
(function(){
  var body = document.body;
  var mobile = document.getElementById('mobileToggle');
  if (mobile) mobile.addEventListener('click', function(){
    body.classList.toggle('sidebar-open');
  });
})();
</script>
<script src="<?= e(asset('vendor/quill.js')) ?>"></script>
<script src="<?= e(asset('admin/admin.js')) ?>"></script>
<script defer src="<?= e(asset('vendor/alpine.min.js')) ?>"></script>
</div>
</body>
</html>
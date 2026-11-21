<script>
(function(){
  var body = document.body;
  var key = 'novel.sidebar.collapsed';
  if (localStorage.getItem(key) === '1') body.classList.add('sidebar-collapsed');
  var icon = document.getElementById('sidebarToggleIcon');
  function syncIcon(){ if (icon) icon.textContent = body.classList.contains('sidebar-collapsed') ? '▶' : '◀'; }
  syncIcon();
  var toggle = document.getElementById('sidebarToggle');
  if (toggle) toggle.addEventListener('click', function(){
    var c = body.classList.toggle('sidebar-collapsed');
    localStorage.setItem(key, c ? '1' : '0');
    syncIcon();
  });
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
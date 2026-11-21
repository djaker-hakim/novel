<?php partial('_head', ['title' => $lang ? "Translations · $lang" : 'Translations', 'bodyClass' => 'admin']) ?>
<main class="wrap">
<?php if ($lang === null): ?>
  <h1>Translation files</h1>
  <p class="hint">Each language is one JSON file in <code>lang/</code>. Choose one to edit it.</p>
  <table class="grid">
    <thead><tr><th>Language</th><th>Keys</th><th>Untranslated</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($files as $f): ?>
      <tr>
        <td><code><?= e($f['code']) ?></code></td>
        <td><?= (int) $f['count'] ?></td>
        <td><?= (int) $f['untranslated'] ?></td>
        <td><a href="<?= e(url('admin/lang/' . $f['code'])) ?>">Edit</a></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
<?php else: ?>
  <div x-data="langEditor(<?= e(json_encode($cfg, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE)) ?>)" x-init="init()" x-cloak>
    <div class="bar">
      <select x-model="lang" @change="location.href = CMS.base + '/admin/lang/' + lang">
        <?php foreach ($langs as $l): ?><option value="<?= e($l) ?>"><?= e($l) ?></option><?php endforeach ?>
      </select>
      <input type="search" placeholder="Search key or text…" x-model="q" @input.debounce.300ms="page = 1; load()">
      <select x-model="filter" @change="page = 1; load()">
        <option value="">All keys</option>
        <option value="untranslated">Untranslated only</option>
      </select>
      <button type="button" @click="openNew()">+ Add key</button>
      <button type="button" class="ghost" @click="sync()">Sync from views</button>
      <span class="count" x-text="total + ' keys'"></span>
    </div>
    <p class="msg" x-show="msg" x-text="msg"></p>

    <table class="grid">
      <thead><tr><th>Key (source text)</th><th>Translation · <span x-text="lang"></span></th><th></th></tr></thead>
      <tbody>
        <template x-for="r in rows" :key="r.key">
          <tr>
            <td><code x-text="r.key"></code></td>
            <td :class="r.untranslated ? 'missing' : ''">
              <template x-if="r.kind === 'image' && r.value"><img class="thumb" :src="CMS.base + '/' + r.value" alt=""></template>
              <span x-text="r.text || '— missing —'"></span>
            </td>
            <td class="actions">
              <button type="button" @click="edit(r)">Edit</button>
              <button type="button" class="danger" @click="del(r)">Delete</button>
            </td>
          </tr>
        </template>
      </tbody>
    </table>
    <p class="empty" x-show="rows.length === 0">Nothing matches.</p>
    <nav class="pager">
      <button type="button" @click="go(-1)" :disabled="page <= 1">‹ Prev</button>
      <span x-text="'Page ' + page + ' / ' + pages"></span>
      <button type="button" @click="go(1)" :disabled="page >= pages">Next ›</button>
    </nav>

    <div class="modal" x-show="open" @keydown.escape.window="open = false">
      <div class="box">
        <h2 x-text="isNew ? 'New key' : 'Edit translation'"></h2>
        <label>Key (source text)
          <input x-model="form.key" placeholder="Welcome to our site">
        </label>
        <p class="hint">Use <code>:name</code> for values the code fills in. Renaming a key here changes this language file only: update the views too.</p>

        <div x-show="form.kind !== 'image' && form.kind !== 'link'">
          <label class="inline"><input type="checkbox" :checked="rich" @change="toggleRich()"> Rich text</label>
          <textarea x-show="!rich" x-model="form.value" rows="5"></textarea>
          <div x-show="rich" x-ref="quill" class="quill"></div>
        </div>

        <div x-show="form.kind === 'link'" class="linkfield">
          <label>URL <input type="url" x-model="form.value" placeholder="/contact or https://..."></label>
        </div>

        <div x-show="form.kind === 'image'" class="imgfield">
          <template x-if="form.kind === 'image' && form.value"><img class="thumb big" :src="CMS.base + '/' + form.value" alt=""></template>
          <input type="file" accept="image/*" @change="upload($event)">
          <input x-model="form.value" placeholder="uploads/…">
        </div>

        <p class="err" x-show="err" x-text="err"></p>
        <div class="row">
          <button type="button" class="primary" @click="save()" :disabled="saving">Save</button>
          <button type="button" class="ghost" @click="open = false">Cancel</button>
        </div>
      </div>
    </div>
  </div>
<?php endif ?>
</main>
<?php partial('_foot') ?>

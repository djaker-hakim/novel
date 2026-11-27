<?php partial('_head', ['title' => $lang ? "Translations · $lang" : 'Translations', 'bodyClass' => 'admin']) ?>
<main class="wrap">
<?php if ($lang === null): ?>
  <div x-data="langFiles(<?= e(json_encode(['files' => $files, 'default' => $default], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE)) ?>)" x-cloak>
    <div class="bar">
      <div>
        <h1>Translation files</h1>
        <p class="hint">Create a language file, then add the keys and values that should be translated.</p>
      </div>
      <div class="row" style="margin-inline-start:auto;gap:.5rem;">
        <button type="button" class="primary" @click="openCreate()">New language file</button>
        <button type="button" class="ghost" @click="openImport()">Import</button>
      </div>
    </div>

    <table class="grid">
      <thead><tr><th>Language</th><th>Keys</th><th></th></tr></thead>
      <tbody>
        <template x-for="f in files" :key="f.code">
          <tr>
            <td>
              <code x-text="f.code"></code>
              <span class="pill" x-show="f.code === defaultLang">default</span>
            </td>
            <td x-text="f.count"></td>
            <td class="actions">
              <button type="button" @click="location.href = CMS.base + '/admin/lang/' + encodeURIComponent(f.code)">Edit</button>
              <button type="button" class="ghost" @click="location.href = CMS.base + '/admin/api/lang/' + encodeURIComponent(f.code) + '/export'">Export</button>
              <button type="button" class="danger" @click="remove(f)" :disabled="f.code === defaultLang">Delete</button>
            </td>
          </tr>
        </template>
      </tbody>
    </table>
    <p class="empty" x-show="files.length === 0">No language files yet.</p>

    <div class="modal field-modal" x-show="createOpen"
         x-transition:enter="fm-enter" x-transition:enter-start="fm-enter-start" x-transition:enter-end="fm-enter-end"
         x-transition:leave="fm-leave" x-transition:leave-start="fm-leave-start" x-transition:leave-end="fm-leave-end"
         @keydown.escape.window="createOpen = false" @click.self="createOpen = false">
      <div class="dialog" role="dialog" aria-modal="true" aria-labelledby="createLangTitle">
        <header class="dialog-head">
          <span class="dialog-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>
          </span>
          <div class="dialog-title">
            <h2 id="createLangTitle">New language file</h2>
            <p class="dialog-sub">Create a new translation JSON file</p>
          </div>
          <button type="button" class="icon-btn" @click="createOpen = false" aria-label="Close">×</button>
        </header>
        <div class="dialog-body">
          <div class="field-form">
            <label>Language code
              <input type="text" x-model="code" placeholder="fr" maxlength="10">
            </label>
            <p class="hint" style="margin-top:-.25rem;">Use a language code like <code>fr</code>, <code>en</code>, or <code>pt-BR</code>.</p>
          </div>
        </div>
        <footer class="dialog-foot">
          <p class="err" x-show="createErr" x-text="createErr"></p>
          <span class="spacer"></span>
          <button type="button" class="ghost" @click="createOpen = false">Cancel</button>
          <button type="button" class="primary" @click="create()" :disabled="saving" x-text="saving ? 'Creating…' : 'Create file'"></button>
        </footer>
      </div>
    </div>

    <div class="modal field-modal" x-show="importOpen"
         x-transition:enter="fm-enter" x-transition:enter-start="fm-enter-start" x-transition:enter-end="fm-enter-end"
         x-transition:leave="fm-leave" x-transition:leave-start="fm-leave-start" x-transition:leave-end="fm-leave-end"
         @keydown.escape.window="importOpen = false" @click.self="importOpen = false">
      <div class="dialog" role="dialog" aria-modal="true" aria-labelledby="importLangTitle">
        <header class="dialog-head">
          <span class="dialog-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M7 10l5 5 5-5"/><path d="M12 15V3"/></svg>
          </span>
          <div class="dialog-title">
            <h2 id="importLangTitle">Import translations</h2>
            <p class="dialog-sub">Merge a JSON file into an existing language</p>
          </div>
          <button type="button" class="icon-btn" @click="importOpen = false" aria-label="Close">×</button>
        </header>
        <div class="dialog-body">
          <div class="field-form">
            <label>Language
              <select x-model="importLang">
                <template x-for="f in files" :key="'import-' + f.code">
                  <option :value="f.code" x-text="f.code"></option>
                </template>
              </select>
            </label>
            <label>JSON file
              <input type="file" accept=".json,application/json" x-ref="importFile">
            </label>
            <p class="hint" style="margin-top:-.25rem;">Imported keys are merged: matching keys overwrite, other keys are kept.</p>
          </div>
        </div>
        <footer class="dialog-foot">
          <p class="err" x-show="importErr" x-text="importErr"></p>
          <span class="spacer"></span>
          <button type="button" class="ghost" @click="importOpen = false">Cancel</button>
          <button type="button" class="primary" @click="importFile()" :disabled="importing" x-text="importing ? 'Importing…' : 'Import'"></button>
        </footer>
      </div>
    </div>
  </div>
<?php else: ?>
  <div x-data="langEditor(<?= e(json_encode($cfg, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE)) ?>)" x-init="init()" x-cloak>
    <div class="bar">
      <a class="btn ghost back-btn" href="<?= e(url('admin/lang')) ?>" aria-label="Back to translation files">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
        <span>Back</span>
      </a>
      <strong>Language: <code><?= e($lang) ?></code></strong>
      <input type="search" placeholder="Search key or value…" x-model="q" @input.debounce.300ms="page = 1; load()">
      <button type="button" @click="openNew()">+ Add key</button>
      <button type="button" class="ghost" @click="syncKeys()">Import keys from views</button>
      <span class="count" x-text="total + ' keys'"></span>
    </div>

    <table class="grid">
      <thead><tr><th>Key</th><th>Value</th><th></th></tr></thead>
      <tbody>
        <template x-for="r in rows" :key="r.key">
          <tr>
            <td><code x-text="r.key"></code></td>
            <td><span x-text="r.text || '— empty —'"></span></td>
            <td class="actions">
              <button type="button" @click="edit(r)">Edit</button>
              <button type="button" class="danger" @click="del(r)">Delete</button>
            </td>
          </tr>
        </template>
      </tbody>
    </table>
    <p class="empty" x-show="rows.length === 0">No keys found.</p>

    <nav class="pager">
      <button type="button" @click="go(-1)" :disabled="page <= 1">‹ Prev</button>
      <span x-text="'Page ' + page + ' / ' + pages"></span>
      <button type="button" @click="go(1)" :disabled="page >= pages">Next ›</button>
    </nav>

    <div class="modal field-modal" x-show="open"
         x-transition:enter="fm-enter" x-transition:enter-start="fm-enter-start" x-transition:enter-end="fm-enter-end"
         x-transition:leave="fm-leave" x-transition:leave-start="fm-leave-start" x-transition:leave-end="fm-leave-end"
         @keydown.escape.window="open = false" @click.self="open = false">
      <div class="dialog" role="dialog" aria-modal="true" aria-labelledby="langModalTitle">
        <header class="dialog-head">
          <span class="dialog-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
          </span>
          <div class="dialog-title">
            <h2 id="langModalTitle" x-text="isNew ? 'Add key' : 'Edit key'"></h2>
            <p class="dialog-sub" x-text="form.key || 'Translation key/value'"></p>
          </div>
          <button type="button" class="icon-btn" @click="open = false" aria-label="Close">×</button>
        </header>

        <div class="dialog-body">
          <div class="field-form">
            <label>Key
              <input type="text" x-model="form.key" placeholder="Welcome to our site">
            </label>
            <p class="hint" style="margin-top:-.25rem;margin-bottom:1rem;">Use <code>:name</code> for values the code fills in. Keys are matched by exact text.</p>
            <label>Value
              <textarea x-model="form.value" rows="8" placeholder="Translation value"></textarea>
            </label>
          </div>
        </div>

        <footer class="dialog-foot">
          <p class="err" x-show="err" x-text="err"></p>
          <span class="spacer"></span>
          <button type="button" class="ghost" @click="open = false">Cancel</button>
          <button type="button" class="primary" @click="save()" :disabled="saving" x-text="saving ? 'Saving…' : 'Save'"></button>
        </footer>
      </div>
    </div>
  </div>
<?php endif ?>
</main>
<?php partial('_foot') ?>

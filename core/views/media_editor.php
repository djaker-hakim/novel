<?php partial('_head', ['title' => 'Media', 'bodyClass' => 'admin media']) ?>
<main class="wrap" x-data="mediaEditor(<?= e(json_encode(['items' => $items], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE)) ?>)" x-init="init()" x-cloak>
  <div class="page-head">
    <div>
      <h1>Media</h1>
      <p class="hint">Upload and manage images in <code>public/media</code>.</p>
    </div>
    <div class="row" style="margin:0">
      <input x-ref="fileInput" type="file" accept="image/jpeg,image/png,image/gif,image/webp,.jpg,.jpeg,.png,.gif,.webp" multiple style="display:none" @change="uploadFiles($event)">
      <button type="button" class="primary" @click="$refs.fileInput.click()" :disabled="uploading" x-text="uploading ? 'Uploading…' : 'Upload images'"></button>
      <button type="button" class="danger" @click="confirmDelete()" :disabled="selected.length === 0">Delete selected</button>
    </div>
  </div>

  <div class="bar pages-bar">
    <input type="search" placeholder="Search images by name…" x-model="q">
    <span class="count" x-text="filtered().length + ' image' + (filtered().length === 1 ? '' : 's')"></span>
    <span class="count" x-show="selected.length" x-text="selected.length + ' selected'" style="margin-inline-start:.5rem;color:var(--brand)"></span>
    <button type="button" class="ghost" x-show="selected.length" @click="clearSelection()">Clear selection</button>
  </div>

  <div class="media-layout">
    <div class="media-main" :class="{ 'is-dragover': dragover }" @dragenter.prevent="dragover = true" @dragover.prevent="dragover = true" @dragleave.prevent="onDragLeave($event)" @drop.prevent="onDrop($event)">
      <div class="media-grid" x-show="filtered().length">
        <template x-for="item in filtered()" :key="item.name">
          <article class="media-card" :class="{ 'is-selected': isSelected(item.name), 'is-active': active && active.name === item.name }" @click="activate(item, $event)">
            <label class="media-check" @click.stop>
              <input type="checkbox" :checked="isSelected(item.name)" @change="toggle(item.name)">
            </label>
            <div class="media-thumb">
              <img :src="item.url" :alt="item.name" loading="lazy">
            </div>
            <div class="media-meta">
              <strong x-text="item.name" :title="item.name"></strong>
              <span x-text="formatBytes(item.size)"></span>
            </div>
          </article>
        </template>
      </div>
      <div class="empty media-empty" x-show="filtered().length === 0" @click="$refs.fileInput.click()" role="button" tabindex="0" @keydown.enter.prevent="$refs.fileInput.click()" @keydown.space.prevent="$refs.fileInput.click()">
        <strong>No images found</strong>
        <span>Click here to upload images</span>
      </div>
    </div>

    <aside class="media-info" x-show="active">
      <template x-if="active">
        <div>
          <div class="media-info-head">
            <h2>Image info</h2>
            <button type="button" class="icon-btn" @click="active = null" aria-label="Close info">×</button>
          </div>
          <div class="media-preview" @click="previewOpen = true" role="button" title="Preview image">
            <img :src="active.url" :alt="active.name">
          </div>
          <dl class="media-details">
            <div><dt>Name</dt><dd x-text="active.name"></dd></div>
            <div><dt>Path</dt><dd><code x-text="active.path"></code></dd></div>
            <div><dt>URL</dt><dd><code x-text="absoluteUrl(active.url)"></code></dd></div>
            <div><dt>Size</dt><dd x-text="formatBytes(active.size)"></dd></div>
            <div><dt>Resolution</dt><dd x-text="active.width && active.height ? active.width + ' × ' + active.height : '—'"></dd></div>
            <div><dt>Type</dt><dd x-text="active.mime || '—'"></dd></div>
            <div><dt>Modified</dt><dd x-text="fmtDate(active.mtime)"></dd></div>
          </dl>
          <div class="row" style="margin-top:1rem">
            <button type="button" @click="copyUrl(absoluteUrl(active.url))">Copy URL</button>
            <button type="button" @click="openRename()">Rename</button>
            <button type="button" class="danger" @click="confirmDelete([active.name])">Delete</button>
          </div>
        </div>
      </template>
    </aside>
  </div>

  <div class="modal" x-show="previewOpen" @keydown.escape.window="previewOpen = false" @click.self="previewOpen = false">
    <div class="box media-preview-modal">
      <div class="modal-head">
        <h2 x-text="active ? active.name : 'Preview'"></h2>
        <button type="button" class="icon-btn" @click="previewOpen = false" aria-label="Close">×</button>
      </div>
      <div class="media-preview-body" x-if="active">
        <img :src="active.url" :alt="active.name">
      </div>
    </div>
  </div>

  <div class="modal" x-show="renameOpen" @keydown.escape.window="closeRename()" @click.self="closeRename()">
    <div class="box pages-modal pages-modal-sm">
      <div class="modal-head">
        <h2>Rename image</h2>
        <button type="button" class="icon-btn" @click="closeRename()" aria-label="Close">×</button>
      </div>
      <label>New file name
        <input type="text" x-model="renameValue" x-ref="renameInput" @keydown.enter.prevent="doRename()" autocomplete="off" spellcheck="false">
      </label>
      <p class="hint">The file extension is kept automatically. References in views/content are not updated.</p>
      <p class="err" x-show="renameErr" x-text="renameErr"></p>
      <div class="row">
        <button type="button" class="primary" @click="doRename()" :disabled="renaming" x-text="renaming ? 'Renaming…' : 'Rename'"></button>
        <button type="button" class="ghost" @click="closeRename()">Cancel</button>
      </div>
    </div>
  </div>

  <div class="modal" x-show="deleteOpen" @keydown.escape.window="deleteOpen = false" @click.self="deleteOpen = false">
    <div class="box pages-modal pages-modal-sm">
      <div class="modal-head">
        <h2>Delete images</h2>
        <button type="button" class="icon-btn" @click="deleteOpen = false" aria-label="Close">×</button>
      </div>
      <p x-text="deleteNames.length === 1 ? 'Delete this image?' : ('Delete ' + deleteNames.length + ' selected images?')"></p>
      <p class="hint">Files will be permanently deleted from <code>public/media</code>.</p>
      <p class="err" x-show="deleteErr" x-text="deleteErr"></p>
      <div class="row">
        <button type="button" class="danger" @click="doDelete()" :disabled="deleting" x-text="deleting ? 'Deleting…' : 'Delete'"></button>
        <button type="button" class="ghost" @click="deleteOpen = false">Cancel</button>
      </div>
    </div>
  </div>
</main>
<?php partial('_foot', ['bodyClass' => 'admin media']) ?>

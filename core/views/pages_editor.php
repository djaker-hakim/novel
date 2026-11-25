<?php partial('_head', ['title' => 'Pages', 'bodyClass' => 'admin pages']) ?>
<main class="wrap" x-data="pagesEditor(<?= e(json_encode(['pages' => $pages, 'langs' => $langs], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE)) ?>)" x-init="init()" x-cloak>
  <div class="page-head">
    <div>
      <h1>Pages</h1>
      <p class="hint">Create and manage CMS pages. Views and assets are edited in the Code editor.</p>
    </div>
    <button type="button" class="primary" @click="openCreate()">+ New page</button>
  </div>

  <div class="bar pages-bar">
    <input type="search" placeholder="Search title, slug, route, view, script…" x-model="q" @input="page = 1">
    <select x-model="statusFilter" @change="page = 1">
      <option value="all">All statuses</option>
      <option value="enabled">Enabled</option>
      <option value="disabled">Disabled</option>
    </select>
    <select x-model="methodFilter" @change="page = 1">
      <option value="all">All methods</option>
      <option value="GET">GET</option>
      <option value="POST">POST</option>
    </select>
    <select x-model="perPage" @change="page = 1">
      <option :value="10">10 / page</option>
      <option :value="20">20 / page</option>
      <option :value="50">50 / page</option>
    </select>
    <span class="count" x-text="filtered().length + ' page' + (filtered().length === 1 ? '' : 's')"></span>
  </div>

  <div class="table-wrap">
    <table class="grid pages-grid">
      <thead>
        <tr>
          <th>Title</th>
          <th>Route</th>
          <th>Methods</th>
          <th>View</th>
          <th>Script</th>
          <th>Status</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <template x-for="p in paged()" :key="p.id">
          <tr>
            <td>
              <strong x-text="p.title"></strong>
              <div class="cell-sub"><code x-text="p.slug"></code></div>
            </td>
            <td>
              <code x-text="'/{lang}' + p.route"></code>
            </td>
            <td>
              <div class="method-pills">
                <template x-for="m in (p.methods || [])" :key="m">
                  <span class="pill" :class="'pill-' + m.toLowerCase()" x-text="m"></span>
                </template>
              </div>
            </td>
            <td><code x-text="p.view"></code></td>
            <td><code x-text="p.handler"></code></td>
            <td>
              <span class="status-pill" :class="p.enabled ? 'is-on' : 'is-off'" x-text="p.enabled ? 'Enabled' : 'Disabled'"></span>
            </td>
            <td class="actions">
              <button type="button" @click="openEdit(p)">Edit</button>
              <a class="btn-link" :href="CMS.base + '/admin/code?view=' + encodeURIComponent(p.view)">Open view</a>
              <button type="button" class="danger" @click="confirmDelete(p)">Delete</button>
            </td>
          </tr>
        </template>
      </tbody>
    </table>
  </div>
  <p class="empty" x-show="filtered().length === 0">No pages match.</p>

  <nav class="pager" x-show="pagesTotal() > 1">
    <button type="button" @click="go(-1)" :disabled="page <= 1">‹ Prev</button>
    <span x-text="'Page ' + page + ' / ' + pagesTotal()"></span>
    <button type="button" @click="go(1)" :disabled="page >= pagesTotal()">Next ›</button>
  </nav>

  <div class="modal" x-show="open" @keydown.escape.window="closeModal()" @click.self="closeModal()">
    <div class="box pages-modal">
      <h2 x-text="form.id ? 'Edit page' : 'New page'"></h2>

      <label>Title
        <input type="text" x-model="form.title" @input="titleChanged()" placeholder="Pricing">
      </label>

      <label>Slug
        <input type="text" x-model="form.slug" @input="slugChanged()" placeholder="pricing">
      </label>

      <label class="inline toggle-row">
        <span>Enabled</span>
        <input type="checkbox" x-model="form.enabled">
      </label>

      <div class="form-break">
        <div class="form-break-title">Advanced</div>
        <p class="hint">Route is relative to the language prefix. <code>/{lang}</code> is added automatically (e.g. <code>/pricing</code> becomes <code>/en/pricing</code>, <code>/fr/pricing</code>).</p>
      </div>

      <label>Route
        <div class="input-prefix">
          <span>/{lang}</span>
          <input type="text" x-model="form.route" @input="routeTouched = true" placeholder="/pricing">
        </div>
      </label>

      <label>View
        <input type="text" x-model="form.view" @input="viewTouched = true" placeholder="pages/pricing">
      </label>

      <label>Script
        <input type="text" x-model="form.script" @input="scriptTouched = true" placeholder="pricing.php">
        <span class="hint">Path under <code>pages/</code>. No script code editor in this modal.</span>
      </label>

      <div class="field-group">
        <span class="field-label">Methods</span>
        <div class="method-pills method-pills-select">
          <label class="pill-option">
            <input type="checkbox" value="GET" :checked="form.methods.includes('GET')" @change="toggleMethod('GET')">
            <span class="pill pill-get">GET</span>
          </label>
          <label class="pill-option">
            <input type="checkbox" value="POST" :checked="form.methods.includes('POST')" @change="toggleMethod('POST')">
            <span class="pill pill-post">POST</span>
          </label>
        </div>
      </div>

      <p class="err" x-show="err" x-text="err"></p>
      <div class="row">
        <button type="button" class="primary" @click="save()" :disabled="saving" x-text="saving ? 'Saving…' : (form.id ? 'Save changes' : 'Create page')"></button>
        <button type="button" class="ghost" @click="closeModal()">Cancel</button>
      </div>
    </div>
  </div>

  <div class="modal" x-show="deleteOpen" @keydown.escape.window="deleteOpen = false" @click.self="deleteOpen = false">
    <div class="box pages-modal pages-modal-sm">
      <h2>Delete page</h2>
      <p>Delete <strong x-text="deleteTarget ? deleteTarget.title : ''"></strong> <code x-text="deleteTarget ? deleteTarget.route : ''"></code>?</p>
      <label class="inline">
        <input type="checkbox" x-model="deleteFiles">
        <span>Also delete view and script files</span>
      </label>
      <p class="hint">Page metadata will be removed from <code>storage/pages.json</code>. Files are kept unless you choose to delete them.</p>
      <p class="err" x-show="deleteErr" x-text="deleteErr"></p>
      <div class="row">
        <button type="button" class="danger" @click="doDelete()" :disabled="deleting" x-text="deleting ? 'Deleting…' : 'Delete page'"></button>
        <button type="button" class="ghost" @click="deleteOpen = false">Cancel</button>
      </div>
    </div>
  </div>
</main>
<?php partial('_foot', ['bodyClass' => 'admin pages']) ?>
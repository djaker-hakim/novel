<?php partial('_head', ['title' => 'Users', 'bodyClass' => 'admin users']) ?>
<main class="wrap" x-data="usersEditor(<?= e(json_encode(['users' => $users, 'currentUserId' => \Novel\Core\Auth::user()['id'] ?? ''], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE)) ?>)" x-init="init()" x-cloak>
  <div class="page-head">
    <div>
      <h1>Users</h1>
      <p class="hint">Manage admin accounts. Admins have full access; designers can manage content but not users or settings; editors can edit translations, media, and page content.</p>
    </div>
    <button type="button" class="primary" @click="openCreate()">+ New user</button>
  </div>

  <div class="bar pages-bar">
    <input type="search" placeholder="Search username, email, role…" x-model="q" @input="page = 1">
    <select x-model="roleFilter" @change="page = 1">
      <option value="all">All roles</option>
      <option value="admin">Admin</option>
      <option value="designer">Designer</option>
      <option value="editor">Editor</option>
    </select>
    <select x-model="perPage" @change="page = 1">
      <option :value="10">10 / page</option>
      <option :value="20">20 / page</option>
      <option :value="50">50 / page</option>
    </select>
    <span class="count" x-text="filtered().length + ' user' + (filtered().length === 1 ? '' : 's')"></span>
  </div>

  <div class="table-wrap">
    <table class="grid pages-grid">
      <thead>
        <tr>
          <th>User</th>
          <th>Email</th>
          <th>Role</th>
          <th>Updated</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <template x-for="u in paged()" :key="u.id">
          <tr>
            <td>
              <strong x-text="u.username"></strong>
              <template x-if="u.id === currentUserId"><span class="pill" style="margin-inline-start:.4rem">You</span></template>
            </td>
            <td><span x-text="u.email || '—'"></span></td>
            <td>
              <span class="status-pill" :class="u.role === 'admin' ? 'is-admin' : (u.role === 'designer' ? 'is-on' : 'is-off')" x-text="u.role"></span>
            </td>
            <td><span class="cell-sub" x-text="fmtDate(u.updated_at || u.created_at)"></span></td>
            <td class="actions">
              <button type="button" @click="openEdit(u)">Edit</button>
              <button type="button" class="danger" @click="confirmDelete(u)" :disabled="u.id === currentUserId">Delete</button>
            </td>
          </tr>
        </template>
      </tbody>
    </table>
  </div>
  <p class="empty" x-show="filtered().length === 0">No users match.</p>

  <nav class="pager" x-show="pagesTotal() > 1">
    <button type="button" @click="go(-1)" :disabled="page <= 1">← Prev</button>
    <span x-text="'Page ' + page + ' / ' + pagesTotal()"></span>
    <button type="button" @click="go(1)" :disabled="page >= pagesTotal()">Next →</button>
  </nav>

  <div class="modal" x-show="open" @keydown.escape.window="closeModal()" @click.self="closeModal()">
    <div class="box pages-modal pages-modal-sm">
      <div class="modal-head">
        <h2 x-text="form.id ? 'Edit user' : 'New user'"></h2>
        <button type="button" class="icon-btn" @click="closeModal()" aria-label="Close">×</button>
      </div>

      <label>Username
        <input type="text" x-model="form.username" autocomplete="off" placeholder="jane">
      </label>

      <label>Email <span class="hint" style="display:inline;margin:0">(optional)</span>
        <input type="email" x-model="form.email" autocomplete="off" placeholder="jane@example.com">
      </label>

      <label>Role
        <select x-model="form.role">
          <option value="admin">Admin</option>
          <option value="designer">Designer</option>
          <option value="editor">Editor</option>
        </select>
      </label>

      <label><span x-text="form.id ? 'New password (leave blank to keep)' : 'Password (8+ characters)'"></span>
        <input type="password" x-model="form.password" :required="!form.id" minlength="8" autocomplete="new-password">
      </label>

      <p class="err" x-show="err" x-text="err"></p>
      <div class="row">
        <button type="button" class="primary" @click="save()" :disabled="saving" x-text="saving ? 'Saving…' : (form.id ? 'Save changes' : 'Create user')"></button>
        <button type="button" class="ghost" @click="closeModal()">Cancel</button>
      </div>
    </div>
  </div>

  <div class="modal" x-show="deleteOpen" @keydown.escape.window="deleteOpen = false" @click.self="deleteOpen = false">
    <div class="box pages-modal pages-modal-sm">
      <div class="modal-head">
        <h2>Delete user</h2>
        <button type="button" class="icon-btn" @click="deleteOpen = false" aria-label="Close">×</button>
      </div>
      <p>Delete user <strong x-text="deleteTarget ? deleteTarget.username : ''"></strong>?</p>
      <p class="hint">This removes the account from the database. This cannot be undone.</p>
      <p class="err" x-show="deleteErr" x-text="deleteErr"></p>
      <div class="row">
        <button type="button" class="danger" @click="doDelete()" :disabled="deleting" x-text="deleting ? 'Deleting…' : 'Delete user'"></button>
        <button type="button" class="ghost" @click="deleteOpen = false">Cancel</button>
      </div>
    </div>
  </div>
</main>
<?php partial('_foot', ['bodyClass' => 'admin users']) ?>

<?php partial('_head', ['title' => 'View editor', 'bodyClass' => 'admin views']) ?>
<div class="ve visual" x-data="viewEditor(<?= e(json_encode(['views' => $views, 'rules' => $rules, 'lang' => $lang, 'prefs' => $prefs], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE)) ?>)" x-init="init()" x-cloak :style="sideOpen ? '' : 'grid-template-columns: 1fr'">
  <section class="main">
    <div class="bar editor-bar">
      <div class="bar-col view-picker">
        <label for="viewSelect">View</label>
        <div class="select-wrap">
          <select id="viewSelect" x-model="name" @change="open(name)">
            <template x-for="v in views" :key="v"><option :value="v" x-text="v" :selected="v === name"></option></template>
          </select>
        </div>
      </div>

      <div class="bar-col media-group" role="group" aria-label="Preview size and direction">
        <span class="bar-label">Preview</span>
        <div class="segmented">
          <button type="button" class="seg" :class="{ active: width === 375 }" :aria-pressed="width === 375 ? 'true' : 'false'" @click="setW(375)" title="Mobile · 375px">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/></svg>
            <span>375</span>
          </button>
          <button type="button" class="seg" :class="{ active: width === 768 }" :aria-pressed="width === 768 ? 'true' : 'false'" @click="setW(768)" title="Tablet · 768px">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="2" width="14" height="20" rx="2"/><path d="M11 18h2"/></svg>
            <span>768</span>
          </button>
          <button type="button" class="seg" :class="{ active: width === 'full' }" :aria-pressed="width === 'full' ? 'true' : 'false'" @click="setW('full')" title="Full width">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="4" width="20" height="14" rx="2"/><path d="M8 21h8M12 18v3"/></svg>
            <span>Full</span>
          </button>
        </div>
        <button type="button" class="seg rtl-toggle" :class="{ active: rtl }" :aria-pressed="rtl ? 'true' : 'false'" @click="toggleRtl()" title="Toggle right-to-left">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h13l-3-3M20 17H7l3 3"/></svg>
          <span>RTL</span>
        </button>
        <span class="custom-width" x-show="width !== 375 && width !== 768 && width !== 'full'" x-text="width + 'px'"></span>
      </div>

      <div class="bar-col actions">
        <button type="button" class="ghost panel-toggle" :class="{ active: sideOpen }" :aria-pressed="sideOpen ? 'true' : 'false'" :title="sideOpen ? 'Hide editable fields' : 'Show editable fields'" :aria-label="sideOpen ? 'Hide editable fields' : 'Show editable fields'" @click="togglePanel()">
          <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M15 4v16"/></svg>
          <span>Panel</span>
        </button>
        <button type="button" class="primary save-btn" @click="save()" :disabled="saving">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h11l3 3v13H5z"/><path d="M8 4v6h8V4M8 20v-6h8v6"/></svg>
          <span>Save view</span>
        </button>
      </div>
    </div>
    <div class="preview-only">
      <div class="frame-wrap">
        <iframe x-ref="frame" sandbox="allow-same-origin" :style="{ width: width === 'full' ? '100%' : width + 'px' }" title="Preview"></iframe>
        <span class="handle" @pointerdown="drag($event)" title="Drag to resize"></span>
      </div>
    </div>
  </section>

  <aside class="side" x-show="sideOpen">
    <div class="side-head"><span>Editable fields</span></div>
    <p class="hint">Click a highlighted area in the preview, or use Edit below. Only these fields can be changed here; layout and PHP live in the code editor.</p>
    <ul class="list">
      <template x-for="(f, i) in fields" :key="i">
        <li>
          <code x-text="f.attr"></code> <span x-text="f.key"></span> <small x-text="f.kind"></small>
          <button type="button" class="link" @click="openFieldModal([f])">Edit</button>
        </li>
      </template>
    </ul>
    <p class="hint" x-show="!fields.length">This view has no editable fields yet. Add a data-* field in the code editor first.</p>
  </aside>

  <div class="modal field-modal" x-show="modalOpen"
       x-transition:enter="fm-enter" x-transition:enter-start="fm-enter-start" x-transition:enter-end="fm-enter-end"
       x-transition:leave="fm-leave" x-transition:leave-start="fm-leave-start" x-transition:leave-end="fm-leave-end"
       @keydown.escape.window="modalOpen = false" @click.self="modalOpen = false">
    <div class="dialog" role="dialog" aria-modal="true" aria-labelledby="fieldModalTitle">
      <header class="dialog-head">
        <span class="dialog-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
        </span>
        <div class="dialog-title">
          <h2 id="fieldModalTitle">Edit field value</h2>
          <p class="dialog-sub" x-text="modalFields[modalIndex] ? modalFields[modalIndex].key : ''"></p>
        </div>
        <button type="button" class="icon-btn" @click="modalOpen = false" aria-label="Close">×</button>
      </header>

      <div class="dialog-body">
        <template x-if="modalFields.length">
          <div>
            <template x-if="modalFields[modalIndex]">
              <div class="field-form">
                <div class="field-meta">
                  <span class="chip" x-text="modalFields[modalIndex].attr"></span>
                  <span class="kind" x-text="modalFields[modalIndex].kind"></span>
                </div>

                <div x-show="modalFields[modalIndex].kind === 'image'" class="imgfield">
                  <div class="image-preview">
                    <template x-if="modalValue"><img class="preview-img" :src="CMS.base + '/' + modalValue" alt=""></template>
                    <template x-if="!modalValue"><span class="empty-image">No image selected yet</span></template>
                  </div>
                  <label>Upload image
                    <input type="file" accept="image/*" @change="uploadModal($event)">
                  </label>
                  <label>Or paste a path
                    <input type="text" x-model="modalValue" placeholder="uploads/…">
                  </label>
                </div>

                <div x-show="modalFields[modalIndex].kind === 'link'">
                  <label>Link text
                    <input type="text" x-model="modalValue" placeholder="Visible text">
                  </label>
                  <label>URL
                    <input type="text" x-model="modalHref" placeholder="/contact or https://...">
                  </label>
                </div>

                <div x-show="modalFields[modalIndex].kind === 'input'">
                  <label>Button text
                    <input type="text" x-model="modalValue" placeholder="Button text">
                  </label>
                </div>

                <div x-show="modalFields[modalIndex].kind === 'text' || modalFields[modalIndex].kind === 'rich'">
                  <label>Value</label>
                  <div x-ref="modalQuill" class="quill"></div>
                </div>
              </div>
            </template>
          </div>
        </template>
      </div>

      <footer class="dialog-foot">
        <p class="err" x-show="modalErr" x-text="modalErr"></p>
        <span class="spacer"></span>
        <button type="button" class="ghost" @click="modalOpen = false">Cancel</button>
        <button type="button" class="primary" @click="saveModal()" :disabled="modalSaving" x-text="modalSaving ? 'Saving…' : 'Save changes'"></button>
      </footer>
    </div>
  </div>
</div>
<?php partial('_foot', ['bodyClass' => 'admin views']) ?>

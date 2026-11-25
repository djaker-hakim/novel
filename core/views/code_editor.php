<?php partial('_head', ['title' => 'Code editor', 'bodyClass' => 'admin code']) ?>
<div class="ve" x-data="codeEditor(<?= e(json_encode(['views' => $views, 'lang' => $lang, 'prefs' => $prefs], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE)) ?>)" x-init="init()" @resize.window="relayout()" x-cloak>
  <section class="main">
    <div class="bar editor-bar">
      <div class="bar-col view-picker">
        <label for="codePageSelect">Page</label>
        <div class="select-wrap">
          <select id="codePageSelect" x-model="name" @change="open(name)">
            <template x-for="v in views" :key="v"><option :value="v" x-text="v" :selected="v === name"></option></template>
          </select>
        </div>
      </div>
      <div class="bar-col actions">
        <button type="button" class="primary save-btn" @click="save()">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h11l3 3v13H5z"/><path d="M8 4v6h8V4M8 20v-6h8v6"/></svg>
          <span x-text="tab === 'view' ? 'Save view' : (tab === 'script' ? 'Save PHP' : 'Save ' + tab.toUpperCase())">Save view</span>
        </button>
      </div>
    </div>
    <p class="err" x-show="parse" x-text="parse ? (line ? 'Line ' + line + ': ' : '') + parse : ''"></p>
    <div class="split">
      <div class="pane code">
        <div class="asset-tabs" role="tablist" aria-label="Page files">
          <button type="button" role="tab" :aria-selected="tab === 'view'" :class="{on: tab === 'view'}" @click="switchTab('view')">View</button>
          <button type="button" role="tab" :aria-selected="tab === 'script'" :class="{on: tab === 'script'}" @click="switchTab('script')">
            PHP <span class="asset-dot" x-show="script.exists" title="File exists"></span>
          </button>
          <button type="button" role="tab" :aria-selected="tab === 'css'" :class="{on: tab === 'css'}" @click="switchTab('css')">
            CSS <span class="asset-dot" x-show="assets.css.exists" title="File exists"></span>
          </button>
          <button type="button" role="tab" :aria-selected="tab === 'js'" :class="{on: tab === 'js'}" @click="switchTab('js')">
            JS <span class="asset-dot" x-show="assets.js.exists" title="File exists"></span>
          </button>
        </div>
        <div class="asset-empty" x-show="tab === 'script' && !script.page_id">
          <p>No CMS page uses this view, so there is no PHP script to edit.</p>
        </div>
        <div class="asset-empty" x-show="tab === 'script' && script.page_id && !script.exists">
          <p>No PHP file for this page yet.</p>
          <button type="button" class="primary" @click="createScript()">Create</button>
        </div>
        <div class="asset-empty" x-show="(tab === 'css' || tab === 'js') && (!assets[tab] || !assets[tab].exists)">
          <p>No <span x-text="tab.toUpperCase()"></span> file for this page yet.</p>
          <button type="button" class="primary" @click="createAsset()">Create</button>
        </div>
        <div class="editor-host" x-show="tab === 'view' || (tab === 'script' && script.exists) || ((tab === 'css' || tab === 'js') && assets[tab] && assets[tab].exists)" x-ref="code"></div>
      </div>
    </div>
  </section>
</div>
<?php partial('_foot', ['bodyClass' => 'admin code']) ?>

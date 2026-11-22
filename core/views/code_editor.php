<?php partial('_head', ['title' => 'Code editor', 'bodyClass' => 'admin code']) ?>
<div class="ve" x-data="codeEditor(<?= e(json_encode(['views' => $views, 'lang' => $lang], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE)) ?>)" x-init="init()" @resize.window="relayout()" x-cloak>
  <section class="main">
    <div class="bar">
      <div class="bar-col">
        <label>View
          <select x-model="name" @change="open(name)">
            <template x-for="v in views" :key="v"><option :value="v" x-text="v" :selected="v === name"></option></template>
          </select>
        </label>
      </div>
      <div class="bar-col actions">
        <a class="link" href="<?= e(url('admin/views')) ?>">Edit fields →</a>
        <button type="button" class="primary" @click="save()" x-text="tab === 'php' ? 'Save code' : 'Save ' + tab.toUpperCase()">Save code</button>
      </div>
    </div>
    <p class="msg" x-show="msg" x-text="msg"></p>
    <p class="err" x-show="parse" x-text="parse ? (line ? 'Line ' + line + ': ' : '') + parse : ''"></p>
    <div class="split">
      <div class="pane code">
        <div class="asset-tabs" role="tablist" aria-label="View files">
          <button type="button" role="tab" :aria-selected="tab === 'php'" :class="{on: tab === 'php'}" @click="switchTab('php')">PHP</button>
          <button type="button" role="tab" :aria-selected="tab === 'css'" :class="{on: tab === 'css'}" @click="switchTab('css')">
            CSS <span class="asset-dot" x-show="assets.css.exists" title="File exists"></span>
          </button>
          <button type="button" role="tab" :aria-selected="tab === 'js'" :class="{on: tab === 'js'}" @click="switchTab('js')">
            JS <span class="asset-dot" x-show="assets.js.exists" title="File exists"></span>
          </button>
        </div>
        <div class="asset-empty" x-show="tab !== 'php' && (!assets[tab] || !assets[tab].exists)">
          <p>No <span x-text="tab.toUpperCase()"></span> file for this view yet.</p>
          <button type="button" class="primary" @click="createAsset()">Create</button>
        </div>
        <div class="editor-host" x-show="tab === 'php' || (assets[tab] && assets[tab].exists)" x-ref="code"></div>
      </div>
    </div>
  </section>
</div>
<?php partial('_foot', ['bodyClass' => 'admin code']) ?>

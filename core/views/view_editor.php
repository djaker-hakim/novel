<?php partial('_head', ['title' => 'Views', 'bodyClass' => 'admin views']) ?>
<div class="ve" x-data="viewEditor(<?= e(json_encode(['views' => $views, 'rules' => $rules], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE)) ?>)" x-init="init()" x-cloak>
  <aside class="side">
    <label>View
      <select @change="open($event.target.value)">
        <template x-for="v in views" :key="v"><option :value="v" x-text="v" :selected="v === name"></option></template>
      </select>
    </label>
    <p class="hint" x-show="dirty">Unsaved changes</p>

    <div class="panel" x-show="picked">
      <h4>Element &lt;<span x-text="picked ? picked.name : ''"></span>&gt;</h4>
      <ul class="list">
        <template x-for="[k, v] in attrList()" :key="k">
          <li><code x-text="k + '="' + v + '"'"></code> <button type="button" class="link" @click="removeAttr(k)">remove</button></li>
        </template>
      </ul>
      <template x-if="addable().length">
        <div class="add">
          <select x-model="pickAttr">
            <option value="">Add a field…</option>
            <template x-for="a in addable()" :key="a"><option :value="a" x-text="a"></option></template>
          </select>
          <p class="hint" x-show="pickAttr" x-text="rules[pickAttr] ? rules[pickAttr].hint : ''"></p>
          <input x-model="pickKey" placeholder="key, e.g. home.title" x-show="pickAttr">
          <button type="button" class="primary" @click="addAttr()" x-show="pickAttr">Add</button>
        </div>
      </template>
      <p class="hint" x-show="picked && !addable().length">No more fields apply to this element.</p>
      <button type="button" class="link" @click="picked = null">close</button>
    </div>

    <h4>Problems <span class="badge" x-show="errors.length" x-text="errors.length"></span></h4>
    <ul class="list errs" x-show="errors.length">
      <template x-for="(e, i) in errors" :key="i">
        <li><button type="button" class="link" @click="goto(e.line)" x-text="'Line ' + e.line"></button> <span x-text="e.message"></span></li>
      </template>
    </ul>
    <p class="ok" x-show="!errors.length">No data-* problems.</p>

    <h4>Editable fields</h4>
    <ul class="list">
      <template x-for="(f, i) in fields" :key="i">
        <li><button type="button" class="link" @click="goto(f.line)"><code x-text="f.attr"></code></button> <span x-text="f.key"></span> <small x-text="f.kind"></small></li>
      </template>
    </ul>

    <h4>Insert</h4>
    <div class="chips">
      <template x-for="v in vars" :key="v"><button type="button" @click="insertVar(v)" x-text="'$' + v"></button></template>
      <button type="button" @click="wrapT()">Wrap selection in __()</button>
    </div>

    <h4>Backups</h4>
    <ul class="list">
      <template x-for="b in backups" :key="b.file"><li><small x-text="b.time"></small> <button type="button" class="link" @click="restore(b.file)">restore</button></li></template>
    </ul>
  </aside>

  <section class="main">
    <div class="bar">
      <div class="tabs">
        <button type="button" :class="{on: tab === 'code'}" @click="tab = 'code'">Code</button>
        <button type="button" :class="{on: tab === 'preview'}" @click="tab = 'preview'">Preview</button>
      </div>
      <div class="sizes">
        <button type="button" @click="setW(375)">375</button>
        <button type="button" @click="setW(768)">768</button>
        <button type="button" @click="setW('full')">Full</button>
        <button type="button" :class="{on: rtl}" @click="toggleRtl()">RTL</button>
      </div>
      <button type="button" class="primary" @click="save()">Save view</button>
    </div>
    <p class="msg" x-show="msg" x-text="msg"></p>
    <p class="err" x-show="parse" x-text="parse ? (line ? 'Line ' + line + ': ' : '') + parse : ''"></p>
    <div class="split" :class="'tab-' + tab">
      <div class="pane code">
        <textarea x-ref="code" x-model="source" @input="schedule()" spellcheck="false"></textarea>
      </div>
      <div class="pane prev">
        <div class="frame-wrap">
          <iframe x-ref="frame" :style="{ width: width === 'full' ? '100%' : width + 'px' }" title="Preview"></iframe>
          <span class="handle" @pointerdown="drag($event)" title="Drag to resize"></span>
        </div>
      </div>
    </div>
  </section>
</div>
<?php partial('_foot') ?>

<?php partial('_head', ['title' => 'Views', 'bodyClass' => 'admin views']) ?>
<div class="ve" x-data="viewEditor(<?= e(json_encode(['views' => $views, 'rules' => $rules, 'lang' => $lang], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE)) ?>)" x-init="init()" x-cloak :style="sideOpen ? '' : 'grid-template-columns: 1fr'">
  <section class="main">
    <div class="bar">
      <select x-model="name" @change="open(name)">
        <template x-for="v in views" :key="v"><option :value="v" x-text="v" :selected="v === name"></option></template>
      </select>
      <div class="sizes">
        <button type="button" @click="setW(375)">375</button>
        <button type="button" @click="setW(768)">768</button>
        <button type="button" @click="setW('full')">Full</button>
        <button type="button" :class="{on: rtl}" @click="toggleRtl()">RTL</button>
      </div>
      <button type="button" class="primary" @click="save()">Save view</button>
      <button type="button" @click="sideOpen = !sideOpen">Panel</button>
    </div>
    <p class="msg" x-show="msg" x-text="msg"></p>
    <p class="err" x-show="parse" x-text="parse ? (line ? 'Line ' + line + ': ' : '') + parse : ''"></p>
    <div class="preview-only">
      <div class="frame-wrap">
        <iframe x-ref="frame" :style="{ width: width === 'full' ? '100%' : width + 'px' }" title="Preview"></iframe>
        <span class="handle" @pointerdown="drag($event)" title="Drag to resize"></span>
      </div>
    </div>
  </section>

  <aside class="side" x-show="sideOpen">
    <div class="side-head">
      <span>Views</span>
      <button type="button" class="side-toggle" @click="sideOpen = !sideOpen" aria-label="Toggle view panel">›</button>
    </div>
    <div x-show="sideOpen">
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
          <li><code x-text="k + '=&quot;' + v + '&quot;'"></code> <button type="button" class="link" @click="removeAttr(k)">remove</button></li>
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
      <button type="button" class="primary" @click="openModal(picked || tags[0])">Edit values</button>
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
        <li><button type="button" class="link" @click="goto(f.line)"><code x-text="f.attr"></code></button> <span x-text="f.key"></span> <small x-text="f.kind"></small> <button type="button" class="link" @click="openModal(tags.find(t => Object.values(t.attrs||{}).includes(f.key)) || tags.find(t => t.cpos === f.cpos))">Edit</button></li>
      </template>
    </ul>

    <h4>Backups</h4>
    <ul class="list">
      <template x-for="b in backups" :key="b.file"><li><small x-text="b.time"></small> <button type="button" class="link" @click="restore(b.file)">restore</button></li></template>
    </ul>
    </div>
  </aside>

  <div class="modal" x-show="modalOpen" @keydown.escape.window="modalOpen = false" x-cloak>
    <div class="box">
      <h2>Edit field</h2>
      <template x-if="modalFields.length">
        <div>
          <div class="row" style="justify-content:space-between;align-items:center">
            <button type="button" class="ghost" @click="modalPrev()" :disabled="modalIndex <= 0">‹ Prev</button>
            <span x-text="(modalIndex+1) + ' / ' + modalFields.length"></span>
            <button type="button" class="ghost" @click="modalNext()" :disabled="modalIndex >= modalFields.length-1">Next ›</button>
          </div>
          <template x-if="modalFields[modalIndex]">
            <div>
              <p><code x-text="modalFields[modalIndex].attr"></code> → <code x-text="modalFields[modalIndex].key"></code></p>
              <div x-show="modalFields[modalIndex].kind === 'image'" class="imgfield">
                <template x-if="modalValue"><img class="thumb big" :src="CMS.base + '/' + modalValue" alt=""></template>
                <input type="file" accept="image/*" @change="uploadModal($event)">
                <input x-model="modalValue" placeholder="uploads/…">
              </div>
              <div x-show="modalFields[modalIndex].kind === 'link'">
                <label>URL <input type="url" x-model="modalValue" placeholder="/contact or https://..."></label>
              </div>
              <div x-show="modalFields[modalIndex].kind !== 'image' && modalFields[modalIndex].kind !== 'link'">
                <label class="inline"><input type="checkbox" :checked="modalRich" @change="toggleModalRich()"> Rich text</label>
                <textarea x-show="!modalRich" x-model="modalValue" rows="6"></textarea>
                <div x-show="modalRich" x-ref="modalQuill" class="quill"></div>
              </div>
              <p class="err" x-show="modalErr" x-text="modalErr"></p>
              <div class="row">
                <button type="button" class="primary" @click="saveModal()" :disabled="modalSaving">Save</button>
                <button type="button" class="ghost" @click="modalOpen = false">Close</button>
              </div>
            </div>
          </template>
        </div>
      </template>
    </div>
  </div>
</div>
<?php partial('_foot') ?>
<?php partial('_head', ['title' => 'AI Mode', 'bodyClass' => 'admin ai-mode']) ?>
<main class="wrap" x-data="aiMode(<?= e(json_encode(['messages' => $messages, 'status' => $status], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE)) ?>)" x-init="init()" x-cloak>
  <div class="page-head">
    <div>
      <h1>AI Mode</h1>
      <p class="hint">Build and manage your site with an AI agent. It can only use Novel tools: pages, views, scripts, CSS/JS assets, media, and translations.</p>
    </div>
    <div class="row" style="margin:0">
      <span class="status-pill" :class="status.configured && status.enabled ? 'is-on' : 'is-off'" x-text="status.configured && status.enabled ? 'Ready' : (status.enabled ? 'Needs config' : 'Disabled')"></span>
      <button type="button" class="ghost" @click="resetChat()" :disabled="sending">Reset chat</button>
    </div>
  </div>

  <div class="ai-layout">
    <section class="ai-chat settings-card">
      <div class="ai-chat-head">
        <div>
          <strong x-text="status.model ? status.model : 'No model configured'"></strong>
          <div class="hint" x-text="status.api_base"></div>
        </div>
        <template x-if="!status.enabled || !status.configured">
          <a class="btn-link" href="<?= e(url('admin/settings')) ?>">Open Settings</a>
        </template>
      </div>

      <div class="ai-messages" x-ref="messages">
        <template x-if="!messages.length">
          <div class="ai-empty">
            <strong>Start building</strong>
            <p class="hint">Ask the agent to create a page, update a view, add translations, or use gallery images. Example: “Create a services page with a hero, three cards, and translations.”</p>
          </div>
        </template>
        <template x-for="(m, i) in messages" :key="i">
          <article class="ai-msg" :class="'is-' + m.role">
            <div class="ai-msg-role" x-text="m.role === 'user' ? 'You' : 'AI Mode'"></div>
            <div class="ai-msg-body" x-text="m.content"></div>
            <template x-if="m.events && m.events.length">
              <details class="ai-events">
                <summary x-text="m.events.length + ' tool action' + (m.events.length === 1 ? '' : 's')"></summary>
                <div class="ai-events-list">
                  <template x-for="(ev, j) in m.events" :key="j">
                    <div class="ai-event">
                      <span class="ai-event-name" x-text="ev.name"></span>
                      <span class="ai-event-status" :class="ev.ok ? 'ok' : 'err'" x-text="ev.ok ? 'ok' : 'error'"></span>
                      <template x-if="ev.error"><div class="err" x-text="ev.error"></div></template>
                    </div>
                  </template>
                </div>
              </details>
            </template>
          </article>
        </template>
        <div x-show="sending" class="ai-msg is-assistant is-thinking">
          <div class="ai-msg-role">AI Mode</div>
          <div class="ai-msg-body">Thinking and using tools…</div>
        </div>
      </div>

      <form class="ai-input" @submit.prevent="send()">
        <textarea x-model="input" rows="3" placeholder="Ask AI Mode to create or update your website..." @keydown.ctrl.enter.prevent="send()" @keydown.meta.enter.prevent="send()"></textarea>
        <div class="ai-input-actions">
          <span class="hint">Ctrl/Cmd+Enter to send</span>
          <button type="submit" class="primary" :disabled="sending || !input.trim()" x-text="sending ? 'Working…' : 'Send'"></button>
        </div>
      </form>
    </section>

    <aside class="ai-side settings-card">
      <h2>Allowed tools</h2>
      <ul class="ai-tools">
        <li>Create and update pages</li>
        <li>Read and write view templates</li>
        <li>Read and write page PHP scripts</li>
        <li>Read and write per-view CSS/JS assets</li>
        <li>Add/edit valid data-* editable fields in views</li>
        <li>List media gallery images</li>
        <li>Add/update translations</li>
        <li>Sync translation keys</li>
      </ul>
      <p class="hint">AI Mode cannot run shell commands, access secrets/users/settings, or write arbitrary files outside allowed Novel tools.</p>
    </aside>
  </div>
</main>
<?php partial('_foot', ['bodyClass' => 'admin ai-mode']) ?>

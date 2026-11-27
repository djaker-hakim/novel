<?php
namespace Novel\Core\Agent;

use Novel\Core\Auth;
use Novel\Core\HttpException;

class AgentRunner
{
    public function __construct(
        private readonly OpenAiCompatibleClient $client = new OpenAiCompatibleClient(),
        private readonly ToolRegistry $tools = new ToolRegistry(),
    ) {}

    /** @return array<string,mixed> */
    public function run(string $userMessage): array
    {
        $user = Auth::user();
        $userId = is_array($user) ? (string) ($user['id'] ?? 'admin') : 'admin';
        $store = new ConversationStore($userId);

        $enabled = (bool) config('agent_enabled', false);
        $base = rtrim((string) config('agent_api_base', 'https://api.openai.com/v1'), '/');
        $model = trim((string) config('agent_model', ''));
        $key = trim((string) Secrets::get('agent_api_key', ''));
        $maxSteps = max(1, min(25, (int) config('agent_max_steps', 8)));
        $timeout = max(5, min(180, (int) config('agent_timeout', 60)));

        if (!$enabled) {
            throw new HttpException(422, 'AI Mode is disabled. Enable it in Settings.');
        }
        if ($model === '' || $key === '') {
            throw new HttpException(422, 'AI Mode is not configured. Set API base, model, and key in Settings.');
        }

        $messages = $store->messages();
        $messages[] = ['role' => 'user', 'content' => $userMessage];

        $toolDefs = $this->tools->definitions();
        $events = [];
        $steps = 0;
        $final = '';

        $llmMessages = array_merge([$this->systemMessage()], $this->trimMessages($messages));

        while ($steps < $maxSteps) {
            $steps++;
            $response = $this->client->chat($llmMessages, $toolDefs, $model, $base, $key, $timeout);
            $choice = $response['choices'][0]['message'] ?? null;
            if (!is_array($choice)) {
                throw new HttpException(502, 'Invalid AI response: missing message');
            }

            $llmMessages[] = $choice;
            $toolCalls = $choice['tool_calls'] ?? null;
            if (is_array($toolCalls) && $toolCalls) {
                foreach ($toolCalls as $call) {
                    $toolName = (string) ($call['function']['name'] ?? '');
                    $argsRaw = (string) ($call['function']['arguments'] ?? '{}');
                    $args = json_decode($argsRaw, true);
                    if (!is_array($args)) {
                        $args = [];
                    }
                    $event = ['type' => 'tool', 'name' => $toolName, 'args' => $this->summarizeArgs($args)];
                    try {
                        $result = $this->tools->call($toolName, $args);
                        $event['ok'] = true;
                        $event['result'] = $this->summarizeResult($result);
                    } catch (\Throwable $e) {
                        $result = ['ok' => false, 'error' => $e->getMessage()];
                        $event['ok'] = false;
                        $event['error'] = $e->getMessage();
                    }
                    $events[] = $event;
                    $llmMessages[] = [
                        'role' => 'tool',
                        'tool_call_id' => (string) ($call['id'] ?? ''),
                        'content' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ];
                }
                continue;
            }

            $content = $choice['content'] ?? '';
            $final = is_string($content) ? trim($content) : '';
            break;
        }

        if ($final === '' && $steps >= $maxSteps) {
            $final = 'I reached the maximum number of tool steps. Please ask me to continue.';
        }

        $messages[] = ['role' => 'assistant', 'content' => $final, 'events' => $events];
        $store->save($messages);

        return [
            'ok' => true,
            'reply' => $final,
            'events' => $events,
            'messages' => $this->publicMessages($store->messages()),
        ];
    }

    /** @return array<string,mixed> */
    private function systemMessage(): array
    {
        $langs = implode(', ', config('langs', ['en']));
        $default = (string) config('default_lang', 'en');
        $text = "You are Novel AI Mode, an assistant that builds and manages websites in Novel CMS.\n"
            . "You MUST only use the provided tools. You cannot run shell commands, read/write arbitrary files, access secrets/settings/users, or execute arbitrary code.\n"
            . "Available capabilities: list site, read/write views, create/update pages, read/write page scripts, read/write per-view CSS/JS assets, list media, set translations, sync translations.\n"
            . "When editing views, keep editable data-* attributes valid (data-title on h1-h6, data-text on div/p, data-img on img, data-href on a, data-btn on button). Translation files are key/value JSON strings managed with set_translation/sync_translations.\n"
            . "When using gallery images, use list_media and set image paths like media/filename.ext.\n"
            . "Default language is {$default}; configured languages: {$langs}.\n"
            . "Be concise, report what you changed, and if a tool fails, explain the error and next step.";
        return ['role' => 'system', 'content' => $text];
    }

    /** @param array<int,array<string,mixed>> $messages */
    /** @return array<int,array<string,mixed>> */
    private function trimMessages(array $messages): array
    {
        $messages = array_values($messages);
        $clean = [];
        foreach ($messages as $m) {
            $role = (string) ($m['role'] ?? '');
            if (!in_array($role, ['user', 'assistant'], true)) {
                continue;
            }
            $clean[] = ['role' => $role, 'content' => (string) ($m['content'] ?? '')];
        }
        if (count($clean) <= 24) {
            return $clean;
        }
        return array_slice($clean, -24);
    }

    /** @param array<string,mixed> $args */
    /** @return array<string,mixed> */
    private function summarizeArgs(array $args): array
    {
        $out = [];
        foreach ($args as $k => $v) {
            if (is_string($v) && mb_strlen($v) > 300) {
                $out[$k] = mb_substr($v, 0, 300) . '…';
            } elseif (is_array($v)) {
                $out[$k] = $v;
            } else {
                $out[$k] = $v;
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $result */
    /** @return array<string,mixed> */
    private function summarizeResult(array $result): array
    {
        $out = [];
        foreach ($result as $k => $v) {
            if ($k === 'source') {
                $out[$k] = '[source omitted]';
                continue;
            }
            if (is_string($v) && mb_strlen($v) > 300) {
                $out[$k] = mb_substr($v, 0, 300) . '…';
            } else {
                $out[$k] = $v;
            }
        }
        return $out;
    }

    /** @param array<int,array<string,mixed>> $messages */
    /** @return array<int,array<string,mixed>> */
    private function publicMessages(array $messages): array
    {
        $out = [];
        foreach ($messages as $m) {
            $role = (string) ($m['role'] ?? '');
            if (!in_array($role, ['user', 'assistant'], true)) {
                continue;
            }
            $out[] = [
                'role' => $role,
                'content' => (string) ($m['content'] ?? ''),
                'events' => is_array($m['events'] ?? null) ? $m['events'] : [],
            ];
        }
        return $out;
    }
}

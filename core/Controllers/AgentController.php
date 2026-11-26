<?php
namespace Novel\Controllers;

use Novel\Core\Agent\AgentRunner;
use Novel\Core\Agent\ConversationStore;
use Novel\Core\Agent\Secrets;
use Novel\Core\Auth;
use Novel\Core\HttpException;
use Novel\Core\Request;
use Novel\Core\Response;
use Novel\Core\View;

class AgentController
{
    public function index(Request $r): Response
    {
        $user = Auth::user();
        $userId = is_array($user) ? (string) ($user['id'] ?? 'admin') : 'admin';
        $store = new ConversationStore($userId);
        $messages = $this->publicMessages($store->messages());

        return new Response(View::core('ai_mode', [
            'title' => 'AI Mode',
            'bodyClass' => 'admin ai-mode',
            'messages' => $messages,
            'status' => $this->statusData(),
        ]));
    }

    public function status(Request $r): Response
    {
        return Response::json(['ok' => true] + $this->statusData());
    }

    public function chat(Request $r): Response
    {
        $message = trim((string) $r->input('message', ''));
        if ($message === '') {
            throw new HttpException(422, 'Message is required');
        }
        if (mb_strlen($message) > 8000) {
            throw new HttpException(422, 'Message is too long');
        }

        $runner = new AgentRunner();
        $result = $runner->run($message);
        return Response::json($result);
    }

    public function reset(Request $r): Response
    {
        $user = Auth::user();
        $userId = is_array($user) ? (string) ($user['id'] ?? 'admin') : 'admin';
        $store = new ConversationStore($userId);
        $store->reset();
        return Response::json(['ok' => true, 'messages' => []]);
    }

    /** @return array<string,mixed> */
    private function statusData(): array
    {
        $key = trim((string) Secrets::get('agent_api_key', ''));
        $model = trim((string) config('agent_model', ''));
        $base = rtrim((string) config('agent_api_base', 'https://api.openai.com/v1'), '/');
        return [
            'enabled' => (bool) config('agent_enabled', false),
            'configured' => $key !== '' && $model !== '',
            'model' => $model,
            'api_base' => $base,
            'has_key' => $key !== '',
        ];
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

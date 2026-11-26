<?php
namespace Novel\Core\Agent;

use Novel\Core\HttpException;
use Novel\Core\Store;

class ConversationStore
{
    private string $file;

    public function __construct(string $userId)
    {
        $safe = preg_replace('/[^a-zA-Z0-9_-]/', '', $userId);
        if ($safe === '') {
            $safe = 'anonymous';
        }
        $dir = STORAGE . '/agent/conversations';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $this->file = $dir . '/' . $safe . '.json';
    }

    /** @return array<int,array<string,mixed>> */
    public function messages(): array
    {
        $data = Store::readJson($this->file);
        $messages = $data['messages'] ?? [];
        return is_array($messages) ? array_values($messages) : [];
    }

    /** @param array<int,array<string,mixed>> $messages */
    public function save(array $messages): void
    {
        $messages = array_values($messages);
        // Keep conversation bounded.
        if (count($messages) > 60) {
            $messages = array_slice($messages, -60);
        }
        Store::mutateJson($this->file, fn() => [
            'updated_at' => date('c'),
            'messages' => $messages,
        ], 'agent-conversation');
    }

    public function reset(): void
    {
        if (is_file($this->file)) {
            @unlink($this->file);
        }
    }
}

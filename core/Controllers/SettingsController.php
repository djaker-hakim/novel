<?php
namespace Novel\Controllers;

use Novel\Core\Agent\Secrets;
use Novel\Core\AppConfig;
use Novel\Core\Auth;
use Novel\Core\HttpException;
use Novel\Core\Request;
use Novel\Core\Response;
use Novel\Core\View;

class SettingsController
{
    /** @var list<string> */
    private const EDITABLE = [
        'app_name',
        'default_lang',
        'langs',
        'rtl',
        'debug',
        'backups',
        'per_page',
        'upload_max',
        'upload_width',
        'agent_enabled',
        'agent_api_base',
        'agent_model',
        'agent_max_steps',
        'agent_timeout',
    ];

    public function index(Request $r): Response
    {
        return new Response(View::core('settings_editor', [
            'title'     => 'Settings',
            'bodyClass' => 'admin settings',
            'settings'  => $this->current(),
        ]));
    }

    public function save(Request $r): Response
    {
        $input = $r->post;
        if (!is_array($input)) {
            throw new HttpException(422, 'Invalid settings payload');
        }

        $current = $this->current();
        $settings = [];

        $settings['app_name'] = $this->str($input, 'app_name', $current['app_name']);
        if ($settings['app_name'] === '') {
            throw new HttpException(422, 'App name is required');
        }
        if (mb_strlen($settings['app_name']) > 80) {
            throw new HttpException(422, 'App name is too long');
        }

        $settings['langs'] = $this->langs($input['langs'] ?? $current['langs']);
        if (!$settings['langs']) {
            throw new HttpException(422, 'At least one language is required');
        }

        $defaultLang = $this->str($input, 'default_lang', $current['default_lang']);
        $defaultLang = $this->langCode($defaultLang);
        if ($defaultLang === '' || !in_array($defaultLang, $settings['langs'], true)) {
            throw new HttpException(422, 'Default language must be one of the configured languages');
        }
        $settings['default_lang'] = $defaultLang;

        $settings['rtl'] = $this->rtl($input['rtl'] ?? $current['rtl']);
        $settings['debug'] = $this->bool($input, 'debug', (bool) $current['debug']);
        $settings['backups'] = $this->int($input, 'backups', (int) $current['backups'], 1, 200, 'Backups');
        $settings['per_page'] = $this->int($input, 'per_page', (int) $current['per_page'], 1, 500, 'Rows per page');

        $uploadMaxMb = $this->float($input, 'upload_max_mb', ((int) $current['upload_max']) / (1024 * 1024), 0.1, 100, 'Upload max size');
        $settings['upload_max'] = (int) round($uploadMaxMb * 1024 * 1024);

        $settings['upload_width'] = $this->int($input, 'upload_width', (int) $current['upload_width'], 100, 10000, 'Upload max width');

        $settings['agent_enabled'] = $this->bool($input, 'agent_enabled', (bool) $current['agent_enabled']);
        $settings['agent_api_base'] = rtrim($this->str($input, 'agent_api_base', (string) $current['agent_api_base']), '/');
        $settings['agent_model'] = $this->str($input, 'agent_model', (string) $current['agent_model']);
        $settings['agent_max_steps'] = $this->int($input, 'agent_max_steps', (int) $current['agent_max_steps'], 1, 25, 'AI max steps');
        $settings['agent_timeout'] = $this->int($input, 'agent_timeout', (int) $current['agent_timeout'], 5, 180, 'AI timeout');

        if ($settings['agent_api_base'] === '') {
            $settings['agent_api_base'] = 'https://api.openai.com/v1';
        }
        if (!$this->validApiBase($settings['agent_api_base'])) {
            throw new HttpException(422, 'AI API base must be a valid http(s) URL (HTTPS required for remote hosts)');
        }
        if (mb_strlen($settings['agent_model']) > 200) {
            throw new HttpException(422, 'AI model name is too long');
        }

        $apiKey = $this->str($input, 'agent_api_key', '');
        $hasKey = trim((string) Secrets::get('agent_api_key', '')) !== '';
        if ($settings['agent_enabled']) {
            if ($settings['agent_model'] === '') {
                throw new HttpException(422, 'AI model is required when AI Mode is enabled');
            }
            if ($apiKey === '' && !$hasKey) {
                throw new HttpException(422, 'AI API key is required when AI Mode is enabled');
            }
        }

        if ($apiKey !== '') {
            if (mb_strlen($apiKey) > 4096) {
                throw new HttpException(422, 'AI API key is too long');
            }
            Secrets::merge(['agent_api_key' => $apiKey]);
        }

        // Only persist whitelisted keys. db_name/session_name and secrets are managed elsewhere.
        $save = [];
        foreach (self::EDITABLE as $key) {
            $save[$key] = $settings[$key];
        }

        AppConfig::merge($save);

        // Refresh runtime config for this request.
        foreach ($save as $key => $value) {
            $GLOBALS['config'][$key] = $value;
        }

        return Response::json(['ok' => true, 'settings' => $this->current()]);
    }

    /** @return array<string,mixed> */
    private function current(): array
    {
        $langs = config('langs', ['en']);
        if (!is_array($langs) || !$langs) {
            $langs = ['en'];
        }
        $langs = array_values(array_filter(array_map([$this, 'langCode'], $langs)));

        $rtl = config('rtl', []);
        if (!is_array($rtl)) {
            $rtl = [];
        }
        $rtl = array_values(array_filter(array_map([$this, 'langCode'], $rtl)));

        $default = $this->langCode((string) config('default_lang', 'en'));
        if ($default === '' || !in_array($default, $langs, true)) {
            $default = $langs[0] ?? 'en';
        }

        $uploadMax = max(1, (int) config('upload_max', 5 * 1024 * 1024));
        $apiBase = rtrim((string) config('agent_api_base', 'https://api.openai.com/v1'), '/');
        if ($apiBase === '') {
            $apiBase = 'https://api.openai.com/v1';
        }

        return [
            'app_name'              => (string) config('app_name', 'Novel'),
            'db_name'               => (string) config('db_name', 'novel'),
            'session_name'          => (string) config('session_name', 'novel'),
            'default_lang'          => $default,
            'langs'                 => $langs,
            'rtl'                   => $rtl,
            'debug'                 => (bool) config('debug', false),
            'backups'               => max(1, (int) config('backups', 10)),
            'per_page'              => max(1, (int) config('per_page', 25)),
            'upload_max'            => $uploadMax,
            'upload_max_mb'         => round($uploadMax / (1024 * 1024), 2),
            'upload_width'          => max(1, (int) config('upload_width', 2000)),
            'agent_enabled'         => (bool) config('agent_enabled', false),
            'agent_api_base'        => $apiBase,
            'agent_model'           => (string) config('agent_model', ''),
            'agent_max_steps'       => max(1, min(25, (int) config('agent_max_steps', 8))),
            'agent_timeout'         => max(5, min(180, (int) config('agent_timeout', 60))),
            'agent_api_key_configured' => trim((string) Secrets::get('agent_api_key', '')) !== '',
        ];
    }

    /** @param array<string,mixed> $input */
    private function str(array $input, string $key, string $default): string
    {
        if (!array_key_exists($key, $input)) {
            return $default;
        }
        $value = $input[$key];
        return is_string($value) || is_numeric($value) ? trim((string) $value) : $default;
    }

    /** @param array<string,mixed> $input */
    private function bool(array $input, string $key, bool $default): bool
    {
        if (!array_key_exists($key, $input)) {
            return $default;
        }
        $value = $input[$key];
        if (is_bool($value)) return $value;
        if (is_int($value)) return $value === 1;
        $v = strtolower(trim((string) $value));
        if (in_array($v, ['1', 'true', 'yes', 'on'], true)) return true;
        if (in_array($v, ['0', 'false', 'no', 'off', ''], true)) return false;
        return $default;
    }

    /** @param array<string,mixed> $input */
    private function int(array $input, string $key, int $default, int $min, int $max, string $label): int
    {
        $raw = $input[$key] ?? $default;
        if (!is_numeric($raw)) {
            throw new HttpException(422, $label . ' must be a number');
        }
        $value = (int) $raw;
        if ($value < $min || $value > $max) {
            throw new HttpException(422, $label . " must be between {$min} and {$max}");
        }
        return $value;
    }

    /** @param array<string,mixed> $input */
    private function float(array $input, string $key, float $default, float $min, float $max, string $label): float
    {
        $raw = $input[$key] ?? $default;
        if (!is_numeric($raw)) {
            throw new HttpException(422, $label . ' must be a number');
        }
        $value = (float) $raw;
        if ($value < $min || $value > $max) {
            throw new HttpException(422, $label . " must be between {$min} and {$max}");
        }
        return $value;
    }

    private function langCode(mixed $value): string
    {
        $code = strtolower(trim((string) $value));
        if ($code === '' || !preg_match('/^[a-z]{2,8}(?:-[a-z0-9]{2,8})*$/', $code)) {
            return '';
        }
        return $code;
    }

    /** @param mixed $value @return list<string> */
    private function langs(mixed $value): array
    {
        $items = $this->stringList($value);
        $out = [];
        foreach ($items as $item) {
            if ($item === '') {
                continue;
            }
            $code = $this->langCode($item);
            if ($code === '') {
                throw new HttpException(422, 'Invalid language code: ' . $item);
            }
            if (!in_array($code, $out, true)) {
                $out[] = $code;
            }
        }
        return $out;
    }

    /** @param mixed $value @return list<string> */
    private function rtl(mixed $value): array
    {
        $items = $this->stringList($value);
        $out = [];
        foreach ($items as $item) {
            if ($item === '') {
                continue;
            }
            $code = $this->langCode($item);
            if ($code === '') {
                throw new HttpException(422, 'Invalid RTL language code: ' . $item);
            }
            if (!in_array($code, $out, true)) {
                $out[] = $code;
            }
        }
        return $out;
    }

    private function validApiBase(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return false;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');
        if ($host === '' || !in_array($scheme, ['http', 'https'], true)) {
            return false;
        }
        if ($scheme === 'http' && !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return false;
        }
        return true;
    }

    /** @param mixed $value @return list<string> */
    private function stringList(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\s,]+/', $value) ?: [];
        }
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $item) {
            if (is_string($item) || is_numeric($item)) {
                $out[] = trim((string) $item);
            }
        }
        return $out;
    }
}

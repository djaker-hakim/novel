<?php
namespace Novel\Core\Agent;

use Novel\Core\HttpException;

class OpenAiCompatibleClient
{
    /** @param array<int,array<string,mixed>> $messages */
    /** @param array<int,array<string,mixed>> $tools */
    /** @return array<string,mixed> */
    public function chat(array $messages, array $tools, string $model, string $baseUrl, string $apiKey, int $timeout = 60): array
    {
        $url = rtrim($baseUrl, '/') . '/chat/completions';
        $payload = [
            'model' => $model,
            'messages' => array_values($messages),
            'temperature' => 0.2,
        ];
        if ($tools) {
            $payload['tools'] = array_values($tools);
            $payload['tool_choice'] = 'auto';
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new HttpException(500, 'Could not encode AI request');
        }

        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Bearer ' . $apiKey,
        ];

        $responseBody = null;
        $status = 0;
        $err = '';

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $json,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => max(5, $timeout),
                CURLOPT_CONNECTTIMEOUT => 10,
            ]);
            $responseBody = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($responseBody === false) {
                $err = curl_error($ch);
            }
            curl_close($ch);
        } else {
            $ctx = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => implode("\r\n", $headers),
                    'content' => $json,
                    'timeout' => max(5, $timeout),
                    'ignore_errors' => true,
                ],
            ]);
            $responseBody = @file_get_contents($url, false, $ctx);
            $statusLine = $http_response_header[0] ?? '';
            if (preg_match('/\s(\d{3})\s/', $statusLine, $m)) {
                $status = (int) $m[1];
            }
            if ($responseBody === false) {
                $err = 'HTTP request failed';
            }
        }

        if ($responseBody === false || $responseBody === null) {
            throw new HttpException(502, 'AI request failed: ' . ($err !== '' ? $err : 'no response'));
        }

        $decoded = json_decode((string) $responseBody, true);
        if ($status < 200 || $status >= 300) {
            $msg = 'AI request failed';
            if (is_array($decoded)) {
                $msg = (string) ($decoded['error']['message'] ?? $decoded['error'] ?? $decoded['message'] ?? $msg);
            }
            $msg = $this->redact($msg, $apiKey);
            throw new HttpException(502, mb_substr($msg, 0, 500));
        }

        if (!is_array($decoded)) {
            throw new HttpException(502, 'Invalid AI response');
        }

        return $decoded;
    }

    private function redact(string $message, string $apiKey): string
    {
        if ($apiKey !== '' && str_contains($message, $apiKey)) {
            $message = str_replace($apiKey, '[redacted]', $message);
        }
        return $message;
    }
}

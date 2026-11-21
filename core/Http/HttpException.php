<?php
namespace Novel\Core;
class HttpException extends \RuntimeException
{
    public int $status;

    public function __construct(int $status, string $message = '')
    {
        parent::__construct($message !== '' ? $message : self::reason($status), $status);
        $this->status = $status;
    }

    public static function reason(int $status): string
    {
        return [
            400 => 'Bad request', 401 => 'Please sign in', 403 => 'Forbidden',
            404 => 'Page not found', 405 => 'Method not allowed',
            419 => 'Session expired, reload the page and try again',
            422 => 'Invalid data', 429 => 'Too many attempts, try again later',
            500 => 'Server error',
        ][$status] ?? 'Error';
    }
}

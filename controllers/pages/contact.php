<?php

return function (\Novel\Core\Request $request, array $page): array {
    return [
        'sent' => $request->method === 'POST',
    ];
};

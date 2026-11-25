<?php

return function (\Novel\Core\Request $request, array $page): array {
    return [
        'plans' => ['Starter', 'Pro', 'Business'],
    ];
};

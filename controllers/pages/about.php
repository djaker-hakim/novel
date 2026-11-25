<?php

return function (\Novel\Core\Request $request, array $page): array {
    return ['year' => (int) date('Y')];
};

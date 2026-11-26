<?php
return [
    'app_name'     => 'Novel',
    'db_name'      => 'novel',       // SQLite database name in database/ (overridden by storage/app.json)
    'default_lang' => 'en',
    'langs'        => ['en', 'fr', 'ar'],
    'rtl'          => ['ar', 'he', 'fa', 'ur'],
    'debug'        => true,          // set to false in production
    'session_name' => 'novel',
    'backups'      => 10,            // versions kept per file
    'per_page'     => 25,            // rows per page in the lang editor
    'upload_max'   => 5 * 1024 * 1024,
    'upload_width' => 2000,          // images wider than this are scaled down (needs GD)
];

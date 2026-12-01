<?php

return [
    // Blade creates the directory when compiling its first view in a fresh storage tree.
    'compiled' => env('VIEW_COMPILED_PATH', storage_path('framework/views')),
];

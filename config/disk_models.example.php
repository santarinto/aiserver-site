<?php

// Copy this file to config/disk_models.local.php on the server and list the
// model directories that should appear in the disk table. Fields:
// name, params_b (billions), engine, vision (bool), hidden (bool).
// The local file is ignored by git and must not be committed.
return [
    'example-model-dir' => [
        'name' => 'Example Model',
        'params_b' => 35,
        'engine' => 'llama.cpp',
        'vision' => false,
    ],
];

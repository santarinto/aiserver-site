<?php

// Copy this file to config/bench_aliases.local.php on the server and replace
// the example aliases with the real runtime model -> speedbench model mapping.
// The local file is ignored by git and must not be committed.
return [
    'example-runtime-model' => [
        'name' => 'Example Bench Model',
        'quant' => 'Q4_K_M',
        'engine' => 'llama-server',
    ],
];

<?php

// Copy this file to config/model_params.local.php on the server and add the
// models whose parameter count cannot be read from Postgres metadata or parsed
// from the model name. Values are billions of parameters. The local file is
// ignored by git and must not be committed.
return [
    'example-runtime-model' => 35,
];

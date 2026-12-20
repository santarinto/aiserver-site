<?php

// Copy this file to config/client_rules.local.php on the server and replace
// the example names/patterns with the real client rules. The local file is
// ignored by git and must not be committed. Patterns use shell-style * and are
// matched case-insensitively; ignore has priority over chat and agent.
return [
    'ignore' => [
        'example-bench',
        '*-bench',
        '*probe*',
        '*smoke*',
        '*check*',
        '*verify*',
        '*acceptance*',
        '*-test',
        'test-*',
        'stress-*',
        'example-technical-client*',
    ],
    'chat' => [
        'example-web-chat',
    ],
    'chat_sources' => [
        'chat_history',
    ],
];

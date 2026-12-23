<?php

return [
    // Comma-separated IDE keys (see JuggleGaming\OpenInIde\Enums\Ide) that users may choose from.
    'enabled' => env('OPEN_IN_IDE_ENABLED', 'vscode,idea,phpstorm,webstorm,pycharm,goland,clion,rider,rubymine,rustrover'),

    // How long the one-time code in the link can be exchanged for an API key, in seconds.
    'code_ttl' => (int) env('OPEN_IN_IDE_CODE_TTL', 120),

    // Name of the API keys the IDEs receive. {ide} is the IDE's name, {device} the computer's name.
    'key_memo' => env('OPEN_IN_IDE_KEY_MEMO', '{ide} ({device})'),
];

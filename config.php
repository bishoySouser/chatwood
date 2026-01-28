<?php
// config.php - Configuration file

return [
    // Chatwoot Configuration
    'chatwoot' => [
        'url' => 'https://your-chatwoot-domain.com',
        'api_token' => 'your_chatwoot_api_token',
        'account_id' => 'your_account_id'
    ],

    // Dialogflow CX Configuration
    'dialogflow' => [
        'project_id' => 'fleet-codex-475109-a9',
        'location' => 'us-central1',
        'agent_id' => 'your-agent-id',
        'credentials_path' => __DIR__ . '/service-account-key.json',
        'language_code' => 'en'
    ],

    // Logging
    'log_file' => __DIR__ . '/webhook.log',
    'debug' => true
];

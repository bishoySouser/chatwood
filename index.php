<?php
// index.php - Health check endpoint

header('Content-Type: application/json');

$config = require_once __DIR__ . '/config.php';

// Ensure log file location is correct even if file doesn't exist yet
$logPath = $config['log_file'];
if (!file_exists($logPath)) {
    // Try to create it to test writability of directory if file missing
    @touch($logPath);
}

echo json_encode([
    'status' => 'healthy',
    'service' => 'Chatwoot-Dialogflow Webhook',
    'timestamp' => date('Y-m-d H:i:s'),
    'php_version' => PHP_VERSION,
    'log_file_writable' => is_writable($logPath) || is_writable(dirname($logPath)),
    'composer_autoload_exists' => file_exists(__DIR__ . '/vendor/autoload.php')
], JSON_PRETTY_PRINT);

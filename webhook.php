<?php
// webhook.php - Main webhook handler

// Load configuration and helpers
$config = require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';

// Set JSON response header
header('Content-Type: application/json');

// Enable error logging for debugging
if ($config['debug'] ?? false) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
}

// Log incoming request
logMessage("=== New webhook received ===", $config);
logMessage("Method: " . $_SERVER['REQUEST_METHOD'], $config);
logMessage("URI: " . $_SERVER['REQUEST_URI'], $config);

// Get incoming webhook data
$input = file_get_contents('php://input');
logMessage("Raw input: " . substr($input, 0, 500), $config);

// Decode JSON
$data = json_decode($input, true);

if (!$data) {
    logMessage("ERROR: Invalid JSON received", $config);
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON', 'raw_input' => substr($input, 0, 100)]);
    exit;
}

// Log parsed data
logMessage("Parsed data - Event: " . ($data['event'] ?? 'none') . ", Type: " . ($data['message_type'] ?? 'none'), $config);

// Check if this is an incoming message
if (!isset($data['message_type']) || $data['message_type'] !== 'incoming') {
    logMessage("Ignoring non-incoming message", $config);
    http_response_code(200);
    echo json_encode(['status' => 'ignored', 'reason' => 'not incoming message']);
    exit;
}

// Check if event is message_created
if (!isset($data['event']) || $data['event'] !== 'message_created') {
    logMessage("Ignoring event: " . ($data['event'] ?? 'unknown'), $config);
    http_response_code(200);
    echo json_encode(['status' => 'ignored', 'reason' => 'not message_created event']);
    exit;
}

// Extract required data
$conversationId = $data['conversation']['id'] ?? null;
$messageContent = $data['content'] ?? '';
$senderId = $data['sender']['id'] ?? 'unknown';

if (!$conversationId || !$messageContent) {
    logMessage("ERROR: Missing conversation ID or message content", $config);
    http_response_code(400);
    echo json_encode(['error' => 'Missing required data']);
    exit;
}

logMessage("Processing message from sender {$senderId}: {$messageContent}", $config);

// Get response from Dialogflow CX
$botResponse = getDialogflowResponse($messageContent, $senderId, $config);
logMessage("Dialogflow response: {$botResponse}", $config);

// Send response back to Chatwoot
$success = sendToChatwoot($conversationId, $botResponse, $config);

if ($success) {
    logMessage("SUCCESS: Message sent to Chatwoot", $config);
    http_response_code(200);
    echo json_encode(['status' => 'success', 'response' => $botResponse]);
} else {
    logMessage("ERROR: Failed to send message to Chatwoot", $config);
    http_response_code(500);
    echo json_encode(['error' => 'Failed to send to Chatwoot']);
}

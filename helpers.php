<?php
// helpers.php - Helper functions

require_once __DIR__ . '/vendor/autoload.php';

use Google\Cloud\Dialogflow\Cx\V3\Client\SessionsClient;
use Google\Cloud\Dialogflow\Cx\V3\DetectIntentRequest;
use Google\Cloud\Dialogflow\Cx\V3\QueryInput;
use Google\Cloud\Dialogflow\Cx\V3\TextInput;

/**
 * Log message to file
 */
function logMessage($message, $config)
{
    // Ensure log file path is configured
    $logFile = $config['log_file'] ?? __DIR__ . '/webhook.log';

    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[{$timestamp}] {$message}\n";
    file_put_contents($logFile, $logEntry, FILE_APPEND);
}

/**
 * Send message to Chatwoot
 */
function sendToChatwoot($conversationId, $message, $config)
{
    if (!isset($config['chatwoot']['url']) || !isset($config['chatwoot']['account_id'])) {
        logMessage("Error: Missing Chatwoot configuration", $config);
        return false;
    }

    $url = $config['chatwoot']['url'] . '/api/v1/accounts/' .
        $config['chatwoot']['account_id'] . '/conversations/' .
        $conversationId . '/messages';

    $data = [
        'content' => $message,
        'message_type' => 'outgoing',
        'private' => false
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'api_access_token: ' . ($config['chatwoot']['api_token'] ?? '')
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        logMessage("Chatwoot cURL error: {$error}", $config);
        return false;
    }

    logMessage("Chatwoot response: HTTP {$httpCode} - {$response}", $config);

    return $httpCode == 200;
}

/**
 * Get response from Dialogflow CX
 */
function getDialogflowResponse($message, $sessionId, $config)
{
    try {
        // Create temporary credentials file
        // Prefer 'credentials_json' if available (content), otherwise fall back to loading from 'credentials_path'
        $credentialsJson = $config['dialogflow']['credentials_json'] ?? null;

        if (empty($credentialsJson) && !empty($config['dialogflow']['credentials_path'])) {
            if (file_exists($config['dialogflow']['credentials_path'])) {
                $credentialsJson = file_get_contents($config['dialogflow']['credentials_path']);
            }
        }

        if (empty($credentialsJson)) {
            logMessage("ERROR: Google credentials not available", $config);
            return "Configuration error: Missing Google credentials";
        }

        $tempCredFile = sys_get_temp_dir() . '/google-credentials-' . uniqid() . '.json';
        file_put_contents($tempCredFile, $credentialsJson);

        // Set credentials
        putenv('GOOGLE_APPLICATION_CREDENTIALS=' . $tempCredFile);

        // Create client
        // Note: Check namespace in installed package if ClassNotFoundException occurs
        $sessionsClient = new SessionsClient();

        // Prepare session name
        $session = $sessionsClient->sessionName(
            $config['dialogflow']['project_id'],
            $config['dialogflow']['location'],
            $config['dialogflow']['agent_id'],
            $sessionId
        );

        // Prepare query input
        $textInput = (new TextInput())
            ->setText($message);

        $queryInput = (new QueryInput())
            ->setText($textInput)
            ->setLanguageCode($config['dialogflow']['language_code']);

        // Create request
        $request = (new DetectIntentRequest())
            ->setSession($session)
            ->setQueryInput($queryInput);

        // Detect intent
        $response = $sessionsClient->detectIntent($request);

        // Extract response text
        $queryResult = $response->getQueryResult();
        $responseMessages = $queryResult->getResponseMessages();

        $botResponse = 'No response available';

        foreach ($responseMessages as $responseMessage) {
            if ($responseMessage->hasText()) {
                $textMessages = $responseMessage->getText()->getText();
                if (count($textMessages) > 0) {
                    $botResponse = $textMessages[0];
                    break;
                }
            }
        }

        // Clean up temp file
        @unlink($tempCredFile);

        return $botResponse;
    } catch (Exception $e) {
        logMessage("Dialogflow error: " . $e->getMessage(), $config);

        // Clean up temp file on error
        if (isset($tempCredFile)) {
            @unlink($tempCredFile);
        }

        return "Sorry, I'm having trouble processing your message right now.";
    } finally {
        if (isset($sessionsClient) && method_exists($sessionsClient, 'close')) {
            $sessionsClient->close();
        }
    }
}

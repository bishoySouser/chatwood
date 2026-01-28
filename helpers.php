<?php
// helpers.php - Helper functions

require_once __DIR__ . '/vendor/autoload.php';

use Google\Cloud\Dialogflow\Cx\V3\SessionsClient;
use Google\Cloud\Dialogflow\Cx\V3\QueryInput;
use Google\Cloud\Dialogflow\Cx\V3\TextInput;

/**
 * Log message to file
 */
function logMessage($message, $config)
{
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[{$timestamp}] {$message}\n";
    file_put_contents($config['log_file'], $logEntry, FILE_APPEND);
}

/**
 * Send message to Chatwoot
 */
function sendToChatwoot($conversationId, $message, $config)
{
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
        'api_access_token: ' . $config['chatwoot']['api_token']
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    logMessage("Chatwoot response: HTTP {$httpCode} - {$response}", $config);

    return $httpCode == 200;
}

/**
 * Get response from Dialogflow CX
 */
function getDialogflowResponse($message, $sessionId, $config)
{
    try {
        // Set credentials
        putenv('GOOGLE_APPLICATION_CREDENTIALS=' . $config['dialogflow']['credentials_path']);

        // Create client
        $sessionsClient = new SessionsClient();

        // Prepare session name
        $session = $sessionsClient->sessionName(
            $config['dialogflow']['project_id'],
            $config['dialogflow']['location'],
            $config['dialogflow']['agent_id'],
            $sessionId
        );

        // Prepare query input
        $textInput = new TextInput();
        $textInput->setText($message);

        $queryInput = new QueryInput();
        $queryInput->setText($textInput);
        $queryInput->setLanguageCode($config['dialogflow']['language_code']);

        // Detect intent
        $response = $sessionsClient->detectIntent($session, $queryInput);

        // Extract response text
        $queryResult = $response->getQueryResult();
        $responseMessages = $queryResult->getResponseMessages();

        if (count($responseMessages) > 0) {
            $firstMessage = $responseMessages[0];
            if ($firstMessage->hasText()) {
                $textArray = iterator_to_array($firstMessage->getText()->getText());
                return $textArray[0] ?? 'No response';
            }
        }

        return 'No response available';
    } catch (Exception $e) {
        logMessage("Dialogflow error: " . $e->getMessage(), $config);
        return "Sorry, I'm having trouble processing your message right now.";
    } finally {
        if (isset($sessionsClient)) {
            $sessionsClient->close();
        }
    }
}

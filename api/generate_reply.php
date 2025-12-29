<?php
/**
 * Generate Reply API - Uses AI to generate email replies
 */
// Increase execution time for AI processing
set_time_limit(180);
ini_set('max_execution_time', 180);
ini_set('max_input_time', 180);

header('Content-Type: application/json');
require_once '../config.php';
require_once '../includes/AIService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$originalEmail = $data['originalEmail'] ?? null;
$prompt = $data['prompt'] ?? '';

if (!$originalEmail || empty($prompt)) {
    echo json_encode(['success' => false, 'message' => 'Original email and prompt are required']);
    exit;
}

try {
    $aiConfig = getAIConfig();
    $aiService = new AIService($aiConfig);
    
    // Create AI prompt for reply generation
    $emailContext = "Original Email:\n";
    $emailContext .= "From: {$originalEmail['from']}\n";
    $emailContext .= "Subject: {$originalEmail['subject']}\n";
    $emailContext .= "Date: {$originalEmail['date']}\n";
    $emailContext .= "Body: " . strip_tags($originalEmail['body']) . "\n\n";
    
    $aiPrompt = "{$emailContext}User Requirement: {$prompt}\n\n";
    $aiPrompt .= "Please generate a professional email reply based on the user's requirement. ";
    $aiPrompt .= "The reply should be appropriate, polite, and address the original email. ";
    $aiPrompt .= "Format it as a proper email (you can include greeting and closing). ";
    $aiPrompt .= "IMPORTANT: Do NOT include a subject line in the reply body. ";
    $aiPrompt .= "Only write the email body content (greeting, message, closing).";
    
    $reply = $aiService->generateResponse($aiPrompt);
    
    // Clean up the reply - remove any subject line that might have been included
    $reply = trim($reply);
    
    // Remove common subject line patterns
    $reply = preg_replace('/^(Subject|SUBJECT|Re:|RE:)[\s:]*.*?\n\n?/i', '', $reply);
    $reply = preg_replace('/^Subject:.*?\n/i', '', $reply);
    
    // Extract subject if AI generated one (look for "Subject:" at the start)
    $generatedSubject = null;
    if (preg_match('/^Subject:\s*(.+?)\n\n/i', $reply, $matches)) {
        $generatedSubject = trim($matches[1]);
        $reply = preg_replace('/^Subject:\s*.+?\n\n?/i', '', $reply);
    }
    
    // Use generated subject if available, otherwise use default "Re: " format
    $subject = $generatedSubject ? $generatedSubject : 'Re: ' . $originalEmail['subject'];
    
    // Clean up any remaining subject references
    $reply = preg_replace('/^Re:\s*.+?\n\n?/i', '', $reply);
    $reply = trim($reply);
    
    echo json_encode([
        'success' => true,
        'data' => [
            'reply' => $reply,
            'subject' => $subject,
            'to' => $originalEmail['from']
        ]
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error generating reply: ' . $e->getMessage()
    ]);
}

function getAIConfig() {
    // Read directly from config.php
    return [
        'provider' => AI_PROVIDER,
        'api_key' => AI_API_KEY,
        'model' => AI_MODEL,
        'base_url' => AI_BASE_URL
    ];
}
?>


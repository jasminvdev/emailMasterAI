<?php
/**
 * Generate Email API - Uses AI to generate email content (subject and body)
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
$to = $data['to'] ?? '';
$prompt = $data['prompt'] ?? '';

if (empty($prompt)) {
    echo json_encode(['success' => false, 'message' => 'Prompt is required']);
    exit;
}

try {
    $aiConfig = getAIConfig();
    $aiService = new AIService($aiConfig);
    
    // Create AI prompt for email generation
    $aiPrompt = "User Requirement: {$prompt}\n\n";
    $aiPrompt .= "Please generate a professional email with the following:\n";
    $aiPrompt .= "1. A clear and concise subject line\n";
    $aiPrompt .= "2. A well-written email body that addresses the requirement\n\n";
    $aiPrompt .= "Format your response as follows:\n";
    $aiPrompt .= "Subject: [subject line here]\n\n";
    $aiPrompt .= "[email body content here]\n\n";
    $aiPrompt .= "IMPORTANT: Start with 'Subject:' on the first line, followed by the subject text. ";
    $aiPrompt .= "Then add a blank line, then the email body. Do not include 'Subject:' in the body content.";
    
    $response = $aiService->generateResponse($aiPrompt);
    
    // Parse the response to extract subject and body
    $subject = '';
    $body = '';
    
    // Look for "Subject:" at the start
    if (preg_match('/^Subject:\s*(.+?)(?:\n\n|\n$)/i', $response, $matches)) {
        $subject = trim($matches[1]);
        // Remove subject line from response
        $body = preg_replace('/^Subject:\s*.+?(?:\n\n|\n$)/i', '', $response);
        $body = trim($body);
    } else {
        // If no subject found, try to extract it or use a default
        // Split by double newline
        $parts = preg_split('/\n\n+/', $response, 2);
        if (count($parts) >= 2) {
            $firstLine = trim($parts[0]);
            // Check if first line looks like a subject (short, no punctuation at end, or ends with colon)
            if (strlen($firstLine) < 100 && !preg_match('/[.!?]$/', $firstLine)) {
                $subject = $firstLine;
                $body = trim($parts[1]);
            } else {
                // Use first line as subject anyway, rest as body
                $subject = $firstLine;
                $body = trim($parts[1]);
            }
        } else {
            // No clear separation, use first line as subject, rest as body
            $lines = explode("\n", $response, 2);
            $subject = trim($lines[0]);
            $body = isset($lines[1]) ? trim($lines[1]) : '';
        }
    }
    
    // Clean up subject - remove "Subject:" if still present
    $subject = preg_replace('/^Subject:\s*/i', '', $subject);
    $subject = trim($subject);
    
    // If subject is empty or too long, generate a simple one
    if (empty($subject) || strlen($subject) > 200) {
        $subject = 'Email from ' . SMTP_FROM_NAME;
    }
    
    // Clean up body - remove any remaining subject references
    $body = preg_replace('/^Subject:\s*.+?\n\n?/i', '', $body);
    $body = trim($body);
    
    // If body is empty, use the full response
    if (empty($body)) {
        $body = $response;
    }
    
    echo json_encode([
        'success' => true,
        'data' => [
            'subject' => $subject,
            'body' => $body
        ]
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error generating email: ' . $e->getMessage()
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


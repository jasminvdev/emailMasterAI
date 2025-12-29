<?php
/**
 * Analyze Emails API - Uses AI to analyze emails based on user prompt
 */
// Increase execution time for email reading and AI processing
set_time_limit(300); // 5 minutes
ini_set('max_execution_time', 300);
ini_set('max_input_time', 300);

header('Content-Type: application/json');
require_once '../config.php';
require_once '../includes/EmailReader.php';
require_once '../includes/AIService.php';
require_once '../includes/MimeDecoder.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$prompt = $data['prompt'] ?? '';
$daysBack = $data['daysBack'] ?? DEFAULT_DAYS_BACK;
$emailFilename = $data['emailFilename'] ?? null;

if (empty($prompt)) {
    echo json_encode(['success' => false, 'message' => 'Prompt is required']);
    exit;
}

try {
    // Get emails from saved files instead of IMAP
    $emailsDir = __DIR__ . '/../emails';
    $emails = [];
    
    if (is_dir($emailsDir)) {
        if ($emailFilename) {
            // Analyze single email
            // Security: Only allow email_*.json files
            if (!preg_match('/^email_\d+_.+\.json$/', $emailFilename)) {
                echo json_encode(['success' => false, 'message' => 'Invalid email filename']);
                exit;
            }
            
            $filepath = $emailsDir . '/' . $emailFilename;
            if (file_exists($filepath)) {
                $emailData = json_decode(file_get_contents($filepath), true);
                if ($emailData) {
                    // Decode MIME-encoded fields
                    $emailData = MimeDecoder::decodeEmail($emailData);
                    
                    // Use plain_text for AI analysis if available and not empty, otherwise use body
                    // If body is HTML, convert it to plain text
                    $bodyForAI = '';
                    
                    // First try plain_text
                    if (!empty($emailData['plain_text']) && trim($emailData['plain_text']) !== '') {
                        $bodyForAI = trim($emailData['plain_text']);
                    } 
                    // Then try body
                    elseif (!empty($emailData['body']) && trim($emailData['body']) !== '') {
                        $bodyForAI = $emailData['body'];
                        
                        // If it's HTML, convert to plain text
                        $isHtml = isset($emailData['is_html']) ? $emailData['is_html'] : false;
                        // Also check if body contains HTML tags
                        if (!$isHtml && strip_tags($bodyForAI) !== $bodyForAI) {
                            $isHtml = true;
                        }
                        
                        if ($isHtml) {
                            // Remove HTML tags and decode entities
                            $bodyForAI = strip_tags($bodyForAI);
                            $bodyForAI = html_entity_decode($bodyForAI, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                            // Clean up extra whitespace but preserve line breaks
                            $bodyForAI = preg_replace('/[ \t]+/', ' ', $bodyForAI); // Multiple spaces/tabs to single space
                            $bodyForAI = preg_replace('/\n\s*\n\s*\n+/', "\n\n", $bodyForAI); // Multiple newlines to double
                            $bodyForAI = trim($bodyForAI);
                        } else {
                            // Already plain text, just trim
                            $bodyForAI = trim($bodyForAI);
                        }
                    }
                    
                    // Log warning if body is still empty
                    if (empty($bodyForAI)) {
                        error_log("Warning: Email body is empty for email file: {$emailFilename}, ID: " . ($emailData['id'] ?? 'unknown'));
                    }
                    
                    $emails[] = [
                        'id' => $emailData['id'] ?? basename($filepath),
                        'from' => $emailData['from'] ?? '',
                        'to' => $emailData['to'] ?? '',
                        'subject' => $emailData['subject'] ?? '',
                        'date' => $emailData['date'] ?? '',
                        'body' => $bodyForAI
                    ];
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'Email file not found']);
                exit;
            }
        } else {
            // Analyze all emails with days filter
            $files = glob($emailsDir . '/email_*.json');
            
            foreach ($files as $file) {
                $emailData = json_decode(file_get_contents($file), true);
                if ($emailData) {
                    // Filter by days back
                    $emailDate = isset($emailData['date']) ? strtotime($emailData['date']) : 0;
                    $cutoffDate = strtotime("-{$daysBack} days");
                    
                    if ($emailDate >= $cutoffDate) {
                        // Decode MIME-encoded fields
                        $emailData = MimeDecoder::decodeEmail($emailData);
                        
                        // Use plain_text for AI analysis if available and not empty, otherwise use body
                        // If body is HTML, convert it to plain text
                        $bodyForAI = '';
                        
                        // First try plain_text
                        if (!empty($emailData['plain_text']) && trim($emailData['plain_text']) !== '') {
                            $bodyForAI = trim($emailData['plain_text']);
                        } 
                        // Then try body
                        elseif (!empty($emailData['body']) && trim($emailData['body']) !== '') {
                            $bodyForAI = $emailData['body'];
                            
                            // If it's HTML, convert to plain text
                            $isHtml = isset($emailData['is_html']) ? $emailData['is_html'] : false;
                            // Also check if body contains HTML tags
                            if (!$isHtml && strip_tags($bodyForAI) !== $bodyForAI) {
                                $isHtml = true;
                            }
                            
                            if ($isHtml) {
                                // Remove HTML tags and decode entities
                                $bodyForAI = strip_tags($bodyForAI);
                                $bodyForAI = html_entity_decode($bodyForAI, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                                // Clean up extra whitespace but preserve line breaks
                                $bodyForAI = preg_replace('/[ \t]+/', ' ', $bodyForAI); // Multiple spaces/tabs to single space
                                $bodyForAI = preg_replace('/\n\s*\n\s*\n+/', "\n\n", $bodyForAI); // Multiple newlines to double
                                $bodyForAI = trim($bodyForAI);
                            } else {
                                // Already plain text, just trim
                                $bodyForAI = trim($bodyForAI);
                            }
                        }
                        
                        $emails[] = [
                            'id' => $emailData['id'] ?? basename($file),
                            'from' => $emailData['from'] ?? '',
                            'to' => $emailData['to'] ?? '',
                            'subject' => $emailData['subject'] ?? '',
                            'date' => $emailData['date'] ?? '',
                            'body' => $bodyForAI
                        ];
                    }
                }
            }
            
            // Sort by date (newest first)
            usort($emails, function($a, $b) {
                return strtotime($b['date']) - strtotime($a['date']);
            });
            
            // Limit to MAX_EMAILS_TO_READ
            $emails = array_slice($emails, 0, MAX_EMAILS_TO_READ);
        }
    }
    
    if (empty($emails)) {
        echo json_encode([
            'success' => false, 
            'message' => 'No saved emails found for the specified period. Please load emails first using the "Load Emails" tab.'
        ]);
        exit;
    }

    
    // Prepare email data for AI (limit total size to prevent token limits)
    if ($emailFilename) {
        // Single email analysis
        $emailData = "Here is the email to analyze:\n\n";
    } else {
        // Multiple emails analysis
        $emailData = "Here are the emails from the last {$daysBack} days:\n\n";
    }
    $maxTotalSize = 50000; // Limit total email data to ~50KB
    $currentSize = strlen($emailData);
    $emailCount = 0;
    
    foreach ($emails as $index => $email) {
        $emailText = "Email " . ($index + 1) . ":\n";
        $emailText .= "From: " . (isset($email['from']) ? $email['from'] : 'Unknown') . "\n";
        $emailText .= "Subject: " . (isset($email['subject']) ? $email['subject'] : '(No Subject)') . "\n";
        $emailText .= "Date: " . (isset($email['date']) ? $email['date'] : 'Unknown') . "\n";
        
        // Body is already converted to plain text in the email array
        $body = isset($email['body']) ? trim($email['body']) : '';
        
        // If body is still empty, log a warning but continue
        if (empty($body)) {
            error_log("Warning: Email body is empty for email ID: " . ($email['id'] ?? 'unknown'));
        }
        
        $bodyLength = strlen($body);
        $maxBodyLength = (int)min(20000, (50000 - $currentSize - strlen($emailText)) / 2); // Increased limit for single email
        
        if ($bodyLength > $maxBodyLength) {
            $body = substr($body, 0, $maxBodyLength) . '... [truncated]';
        }
        
        // Sanitize UTF-8 encoding before adding to email text
        $body = sanitizeUtf8($body);
        $emailText = sanitizeUtf8($emailText);
        
        $emailText .= "Body: " . ($body ?: '(No body content)') . "\n\n";
        
        // Check if adding this email would exceed the limit
        if ($currentSize + strlen($emailText) > $maxTotalSize && $emailCount > 0) {
            $emailData .= "... [showing first {$emailCount} emails due to size limit]\n";
            break;
        }
        
        $emailData .= $emailText;
        $currentSize += strlen($emailText);
        $emailCount++;
    }
    
    // Validate that we have email data to analyze
    // Check if emailData only contains the prefix without actual email content
    $emailDataWithoutPrefix = $emailData;
    if (strpos($emailData, "Here is the email to analyze:") === 0) {
        $emailDataWithoutPrefix = trim(str_replace("Here is the email to analyze:\n\n", "", $emailData));
    } elseif (strpos($emailData, "Here are the emails from the last") === 0) {
        $emailDataWithoutPrefix = trim(str_replace("Here are the emails from the last {$daysBack} days:\n\n", "", $emailData));
    }
    
    // Ensure we have actual email content (not just empty)
    if (empty($emailData) || trim($emailData) === '' || empty($emailDataWithoutPrefix) || strlen(trim($emailDataWithoutPrefix)) < 10) {
        echo json_encode([
            'success' => false,
            'message' => 'No email content found to analyze. Please ensure emails are loaded and contain content. Found ' . $emailCount . ' email(s) but no analyzable content.'
        ]);
        exit;
    }
    
    // Get AI configuration
    $aiConfig = getAIConfig();
    $aiService = new AIService($aiConfig);
    
    // Sanitize email data and prompt before creating AI prompt
    $emailData = sanitizeUtf8($emailData);
    $prompt = sanitizeUtf8($prompt);
    
    // Create AI prompt
    $aiPrompt = "User Requirement: {$prompt}\n\n{$emailData}\n\nPlease analyze the emails according to the user's requirement and provide a detailed response.";
    
    // Validate final prompt is not empty
    if (empty(trim($aiPrompt))) {
        echo json_encode([
            'success' => false,
            'message' => 'Generated prompt is empty. Cannot analyze emails.'
        ]);
        exit;
    }
    
    // Get AI response
    $analysis = $aiService->generateResponse($aiPrompt);
    
    echo json_encode([
        'success' => true,
        'data' => $analysis,
        'emailsCount' => count($emails)
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error analyzing emails: ' . $e->getMessage()
    ]);
}

function getConfig() {
    // Read directly from config.php
    return [
        'imap_host' => IMAP_HOST,
        'imap_port' => IMAP_PORT,
        'imap_encryption' => IMAP_ENCRYPTION,
        'imap_username' => IMAP_USERNAME,
        'imap_password' => IMAP_PASSWORD
    ];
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

/**
 * Sanitize UTF-8 string to remove invalid characters
 */
function sanitizeUtf8($text) {
    if (empty($text) || !is_string($text)) {
        return $text;
    }
    
    // First, try to fix encoding using mb_convert_encoding
    if (function_exists('mb_convert_encoding')) {
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
    }
    
    // Use iconv to remove invalid characters (more reliable)
    if (function_exists('iconv')) {
        $text = @iconv('UTF-8', 'UTF-8//IGNORE//TRANSLIT', $text);
        if ($text === false) {
            // If iconv fails, try without TRANSLIT
            $text = @iconv('UTF-8', 'UTF-8//IGNORE', $text);
        }
    }
    
    // Remove any remaining invalid UTF-8 sequences using regex
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
    
    // Final validation - ensure it's valid UTF-8
    if (function_exists('mb_check_encoding') && !mb_check_encoding($text, 'UTF-8')) {
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
    }
    
    return $text;
}
?>


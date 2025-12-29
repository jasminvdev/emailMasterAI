<?php
/**
 * Send Reply API - Sends email reply via SMTP
 */
// Increase execution time for email sending
set_time_limit(120);
ini_set('max_execution_time', 120);
ini_set('max_input_time', 120);

header('Content-Type: application/json');
require_once '../config.php';
require_once '../includes/EmailSender.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$originalEmail = $data['originalEmail'] ?? null;
$reply = $data['reply'] ?? '';

if (!$originalEmail || empty($reply)) {
    echo json_encode(['success' => false, 'message' => 'Original email and reply are required']);
    exit;
}

try {
    $config = getConfig();
    $sender = new EmailSender($config);
    
    // Extract email address from "from" field (might be "Name <email@domain.com>" or just "email@domain.com")
    $fromField = $originalEmail['from'] ?? '';
    $to = $fromField;
    
    // Extract email address if it's in format "Name <email@domain.com>"
    if (preg_match('/<([^>]+)>/', $fromField, $matches)) {
        $to = $matches[1];
    } elseif (preg_match('/([a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,})/', $fromField, $matches)) {
        $to = $matches[1];
    }
    
    // Clean up the email address
    $to = trim($to);
    
    if (empty($to) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        echo json_encode([
            'success' => false,
            'message' => 'Invalid recipient email address: ' . htmlspecialchars($fromField)
        ]);
        exit;
    }
    
    // Use provided subject if available, otherwise generate from original email
    if (isset($data['subject']) && !empty($data['subject'])) {
        $subject = $data['subject'];
    } else {
        $originalSubject = $originalEmail['subject'] ?? '(No Subject)';
        $subject = preg_replace('/^(Re:\s*)+/i', '', $originalSubject);
        $subject = 'Re: ' . $subject;
    }
    
    $body = $reply;
    
    $result = $sender->sendEmail($to, $subject, $body);
    
    if ($result) {
        echo json_encode([
            'success' => true,
            'message' => 'Reply sent successfully to ' . htmlspecialchars($to)
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Failed to send reply. Please check SMTP configuration.'
        ]);
    }
    
} catch (Exception $e) {
    error_log('Send Reply Error: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Error sending reply: ' . $e->getMessage()
    ]);
}

function getConfig() {
    // Read directly from config.php
    return [
        'smtp_host' => SMTP_HOST,
        'smtp_port' => SMTP_PORT,
        'smtp_encryption' => SMTP_ENCRYPTION,
        'smtp_username' => SMTP_USERNAME,
        'smtp_password' => SMTP_PASSWORD,
        'from_email' => SMTP_FROM_EMAIL,
        'from_name' => SMTP_FROM_NAME
    ];
}
?>


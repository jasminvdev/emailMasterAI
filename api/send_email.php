<?php
/**
 * Send Email API - Sends new email via SMTP with CC and BCC support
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
$to = $data['to'] ?? '';
$cc = $data['cc'] ?? '';
$bcc = $data['bcc'] ?? '';
$subject = $data['subject'] ?? '';
$body = $data['body'] ?? '';

if (empty($to) || empty($subject) || empty($body)) {
    echo json_encode(['success' => false, 'message' => 'To, subject, and body are required']);
    exit;
}

// Validate email addresses
function validateEmails($emailString) {
    if (empty($emailString)) {
        return [];
    }
    
    $emails = array_map('trim', explode(',', $emailString));
    $validEmails = [];
    
    foreach ($emails as $email) {
        $email = trim($email);
        if (!empty($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $validEmails[] = $email;
        }
    }
    
    return $validEmails;
}

// Extract email from "Name <email>" format
function extractEmail($emailString) {
    if (preg_match('/<([^>]+)>/', $emailString, $matches)) {
        return $matches[1];
    } elseif (preg_match('/([a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,})/', $emailString, $matches)) {
        return $matches[1];
    }
    return trim($emailString);
}

try {
    $config = getConfig();
    $sender = new EmailSender($config);
    
    // Extract and validate To email
    $toEmail = extractEmail($to);
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        echo json_encode([
            'success' => false,
            'message' => 'Invalid recipient email address: ' . htmlspecialchars($to)
        ]);
        exit;
    }
    
    // Validate and parse CC emails
    $ccEmails = validateEmails($cc);
    
    // Validate and parse BCC emails
    $bccEmails = validateEmails($bcc);
    
    $result = $sender->sendEmail($toEmail, $subject, $body, false, $ccEmails, $bccEmails);
    
    if ($result) {
        $message = 'Email sent successfully to ' . htmlspecialchars($toEmail);
        if (!empty($ccEmails)) {
            $message .= ', CC: ' . implode(', ', $ccEmails);
        }
        if (!empty($bccEmails)) {
            $message .= ' (BCC recipients included)';
        }
        
        echo json_encode([
            'success' => true,
            'message' => $message
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Failed to send email. Please check SMTP configuration.'
        ]);
    }
    
} catch (Exception $e) {
    error_log('Send Email Error: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Error sending email: ' . $e->getMessage()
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


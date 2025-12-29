<?php
/**
 * Load Emails Worker - Background process that actually loads emails
 * This script runs in the background and updates a status file
 */
// Disable time limits for background process
set_time_limit(0);
ini_set('max_execution_time', 0);
ini_set('max_input_time', 0);

// Suppress output
ob_start();

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/EmailReader.php';
require_once __DIR__ . '/../includes/MimeDecoder.php';

$lockFile = __DIR__ . '/../emails/.load_emails.lock';
$statusFile = __DIR__ . '/../emails/.load_emails_status.json';

// Get parameters from command line or status file
$daysBack = isset($argv[1]) ? (int)$argv[1] : 30;

// Update status: starting
file_put_contents($statusFile, json_encode([
    'status' => 'running',
    'progress' => 0,
    'message' => 'Starting email loading process...',
    'started_at' => date('Y-m-d H:i:s'),
    'days_back' => $daysBack,
    'total' => 0,
    'processed' => 0,
    'saved' => 0
]));

try {
    // Create emails directory if it doesn't exist
    $emailsDir = __DIR__ . '/../emails';
    if (!is_dir($emailsDir)) {
        if (!mkdir($emailsDir, 0755, true)) {
            throw new Exception('Failed to create emails directory');
        }
    }
    
    // Update status: connecting
    file_put_contents($statusFile, json_encode([
        'status' => 'running',
        'progress' => 5,
        'message' => 'Connecting to IMAP server...',
        'started_at' => date('Y-m-d H:i:s'),
        'days_back' => $daysBack,
        'total' => 0,
        'processed' => 0,
        'saved' => 0
    ]));
    
    // Get emails from IMAP
    $config = [
        'imap_host' => IMAP_HOST,
        'imap_port' => IMAP_PORT,
        'imap_encryption' => IMAP_ENCRYPTION,
        'imap_username' => IMAP_USERNAME,
        'imap_password' => IMAP_PASSWORD
    ];
    
    $reader = new EmailReader($config);
    $emails = $reader->getEmails($daysBack, MAX_EMAILS_TO_READ);
    
    $totalEmails = count($emails);
    
    if (empty($emails)) {
        file_put_contents($statusFile, json_encode([
            'status' => 'completed',
            'progress' => 100,
            'message' => 'No emails found for the specified period',
            'started_at' => date('Y-m-d H:i:s'),
            'completed_at' => date('Y-m-d H:i:s'),
            'days_back' => $daysBack,
            'total' => 0,
            'processed' => 0,
            'saved' => 0
        ]));
        @unlink($lockFile);
        exit(0);
    }
    
    // Save each email to a separate file
    $savedEmails = [];
    $processed = 0;
    
    foreach ($emails as $email) {
        $processed++;
        $progress = min(95, 10 + (($processed / $totalEmails) * 85));
        
        // Update status: processing
        file_put_contents($statusFile, json_encode([
            'status' => 'running',
            'progress' => (int)$progress,
            'message' => "Processing email {$processed} of {$totalEmails}...",
            'started_at' => date('Y-m-d H:i:s'),
            'days_back' => $daysBack,
            'total' => $totalEmails,
            'processed' => $processed,
            'saved' => count($savedEmails)
        ]));
        
        // Create filename from email ID and date
        $date = isset($email['date']) ? date('Y-m-d_H-i-s', strtotime($email['date'])) : date('Y-m-d_H-i-s');
        $emailId = isset($email['id']) ? $email['id'] : uniqid();
        $filename = $emailsDir . '/email_' . $emailId . '_' . $date . '.json';
        
        // Prepare email data for storage
        $emailData = [
            'id' => $emailId,
            'from' => $email['from'] ?? '',
            'to' => $email['to'] ?? '',
            'subject' => $email['subject'] ?? '',
            'date' => $email['date'] ?? '',
            'body' => $email['body'] ?? '',
            'is_html' => $email['is_html'] ?? false,
            'plain_text' => $email['plain_text'] ?? ($email['body'] ?? ''),
            'loaded_date' => date('Y-m-d H:i:s'),
            'days_back' => $daysBack
        ];
        
        // Save to file
        if (file_put_contents($filename, json_encode($emailData, JSON_PRETTY_PRINT))) {
            $savedEmails[] = [
                'id' => $emailId,
                'filename' => basename($filename),
                'from' => $email['from'] ?? '',
                'subject' => $email['subject'] ?? '',
                'date' => $email['date'] ?? ''
            ];
        }
    }
    
    // Update status: completed
    $savedCount = count($savedEmails);
    file_put_contents($statusFile, json_encode([
        'status' => 'completed',
        'progress' => 100,
        'message' => "Successfully loaded and saved {$savedCount} emails",
        'started_at' => date('Y-m-d H:i:s'),
        'completed_at' => date('Y-m-d H:i:s'),
        'days_back' => $daysBack,
        'total' => $totalEmails,
        'processed' => $processed,
        'saved' => $savedCount,
        'emails' => $savedEmails
    ]));
    
    // Remove lock file
    @unlink($lockFile);
    
    exit(0);
    
} catch (Exception $e) {
    // Update status: error
    file_put_contents($statusFile, json_encode([
        'status' => 'error',
        'progress' => 0,
        'message' => 'Error: ' . $e->getMessage(),
        'started_at' => date('Y-m-d H:i:s'),
        'error_at' => date('Y-m-d H:i:s'),
        'days_back' => $daysBack,
        'error' => $e->getMessage()
    ]));
    
    // Remove lock file
    @unlink($lockFile);
    
    exit(1);
}
?>


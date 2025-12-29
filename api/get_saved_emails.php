<?php
/**
 * Get Saved Emails API - Returns list of saved email files
 */
header('Content-Type: application/json');
require_once '../config.php';
require_once '../includes/MimeDecoder.php';

$emailsDir = __DIR__ . '/../emails';

if (!is_dir($emailsDir)) {
    echo json_encode([
        'success' => true,
        'emails' => [],
        'count' => 0
    ]);
    exit;
}

$emails = [];
$files = glob($emailsDir . '/email_*.json');

foreach ($files as $file) {
    $content = json_decode(file_get_contents($file), true);
    if ($content) {
        // Decode MIME-encoded fields for display
        $content = MimeDecoder::decodeEmail($content);
        
        $emails[] = [
            'id' => $content['id'] ?? basename($file),
            'filename' => basename($file),
            'from' => $content['from'] ?? '',
            'subject' => $content['subject'] ?? '',
            'date' => $content['date'] ?? '',
            'loaded_date' => $content['loaded_date'] ?? ''
        ];
    }
}

// Sort by date (newest first)
usort($emails, function($a, $b) {
    return strtotime($b['date']) - strtotime($a['date']);
});

echo json_encode([
    'success' => true,
    'emails' => $emails,
    'count' => count($emails)
]);
?>


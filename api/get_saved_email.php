<?php
/**
 * Get Saved Email API - Returns a specific saved email
 */
header('Content-Type: application/json');
require_once '../config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$filename = $data['filename'] ?? '';

if (empty($filename)) {
    echo json_encode(['success' => false, 'message' => 'Filename is required']);
    exit;
}

// Security: Only allow email_*.json files
if (!preg_match('/^email_\d+_.+\.json$/', $filename)) {
    echo json_encode(['success' => false, 'message' => 'Invalid filename']);
    exit;
}

$emailsDir = __DIR__ . '/../emails';
$filepath = $emailsDir . '/' . $filename;

if (!file_exists($filepath)) {
    echo json_encode(['success' => false, 'message' => 'Email file not found']);
    exit;
}

$content = json_decode(file_get_contents($filepath), true);

if (!$content) {
    echo json_encode(['success' => false, 'message' => 'Failed to read email file']);
    exit;
}

// Decode MIME-encoded fields (subject, from) for display
require_once __DIR__ . '/../includes/MimeDecoder.php';
$content = MimeDecoder::decodeEmail($content);

echo json_encode([
    'success' => true,
    'email' => $content
]);
?>


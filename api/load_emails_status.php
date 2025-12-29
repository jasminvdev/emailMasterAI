<?php
/**
 * Load Emails Status API - Returns the current status of email loading process
 */
header('Content-Type: application/json');
require_once '../config.php';

$lockFile = __DIR__ . '/../emails/.load_emails.lock';
$statusFile = __DIR__ . '/../emails/.load_emails_status.json';

// Check if process is running (lock file exists)
$isRunning = file_exists($lockFile);

// Read status file if it exists
$status = null;
if (file_exists($statusFile)) {
    $statusData = file_get_contents($statusFile);
    $status = json_decode($statusData, true);
    
    // Check if process is actually running (check if PID in lock file is still alive)
    if ($isRunning && $status) {
        $lockData = file_get_contents($lockFile);
        $lockInfo = json_decode($lockData, true);
        
        if (isset($lockInfo['pid'])) {
            // Check if process is still running
            $pid = $lockInfo['pid'];
            if (!file_exists("/proc/{$pid}")) {
                // Process died, clean up
                $isRunning = false;
                if ($status['status'] === 'running') {
                    $status['status'] = 'error';
                    $status['message'] = 'Process terminated unexpectedly';
                    $status['error_at'] = date('Y-m-d H:i:s');
                    file_put_contents($statusFile, json_encode($status));
                }
                @unlink($lockFile);
            }
        }
    }
    
    // If status is completed or error and lock file exists, remove lock
    if (!$isRunning && isset($status['status']) && in_array($status['status'], ['completed', 'error'])) {
        @unlink($lockFile);
    }
}

if (!$status) {
    echo json_encode([
        'success' => true,
        'running' => false,
        'status' => 'idle',
        'message' => 'No email loading process running'
    ]);
    exit;
}

echo json_encode([
    'success' => true,
    'running' => $isRunning && $status['status'] === 'running',
    'status' => $status['status'] ?? 'unknown',
    'progress' => $status['progress'] ?? 0,
    'message' => $status['message'] ?? '',
    'started_at' => $status['started_at'] ?? null,
    'completed_at' => $status['completed_at'] ?? null,
    'days_back' => $status['days_back'] ?? null,
    'total' => $status['total'] ?? 0,
    'processed' => $status['processed'] ?? 0,
    'saved' => $status['saved'] ?? 0,
    'emails' => $status['emails'] ?? []
]);
?>


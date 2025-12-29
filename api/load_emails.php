<?php
/**
 * Load Emails API - Starts background process to load emails from IMAP
 */
header('Content-Type: application/json');
require_once '../config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$daysBack = $data['daysBack'] ?? 30;

$lockFile = __DIR__ . '/../emails/.load_emails.lock';
$statusFile = __DIR__ . '/../emails/.load_emails_status.json';

// Check if process is already running
if (file_exists($lockFile)) {
    $lockData = file_get_contents($lockFile);
    $lockInfo = json_decode($lockData, true);
    
    // Check if process is still alive
    if (isset($lockInfo['pid'])) {
        $pid = $lockInfo['pid'];
        if (file_exists("/proc/{$pid}")) {
            echo json_encode([
                'success' => false,
                'message' => 'Email loading process is already running. Please wait for it to complete.',
                'running' => true
            ]);
            exit;
        } else {
            // Process died, clean up
            @unlink($lockFile);
        }
    } else {
        // Old lock file without PID, remove it
        @unlink($lockFile);
    }
}

try {
    // Create emails directory if it doesn't exist
    $emailsDir = __DIR__ . '/../emails';
    if (!is_dir($emailsDir)) {
        if (!mkdir($emailsDir, 0755, true)) {
            throw new Exception('Failed to create emails directory');
        }
    }
    
    // Create lock file
    $lockInfo = [
        'pid' => getmypid(),
        'started_at' => date('Y-m-d H:i:s'),
        'days_back' => $daysBack
    ];
    file_put_contents($lockFile, json_encode($lockInfo));
    
    // Start background process
    $workerScript = __DIR__ . '/load_emails_worker.php';
    
    // Use nohup to ensure process continues even if parent dies
    // Redirect output to /dev/null and run in background, capture PID
    $command = "nohup php " . escapeshellarg($workerScript) . " " . escapeshellarg($daysBack) . " > /dev/null 2>&1 & echo $!";
    
    // Execute in background and get PID
    $pid = null;
    if (function_exists('exec')) {
        exec($command, $output);
        $pid = isset($output[0]) ? trim($output[0]) : null;
    } elseif (function_exists('shell_exec')) {
        $output = shell_exec($command);
        $pid = trim($output);
    } else {
        // Fallback: use popen
        $handle = popen($command, 'r');
        $pid = trim(fgets($handle));
        pclose($handle);
    }
    
    // Update lock file with actual PID
    if ($pid) {
        $lockInfo['pid'] = (int)$pid;
        file_put_contents($lockFile, json_encode($lockInfo));
    }
    
    // Small delay to let process start
    usleep(500000); // 0.5 seconds
    
    // Check if process started
    if (file_exists($lockFile)) {
        echo json_encode([
            'success' => true,
            'message' => 'Email loading process started in background',
            'running' => true
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Failed to start background process'
        ]);
    }
    
} catch (Exception $e) {
    @unlink($lockFile);
    echo json_encode([
        'success' => false,
        'message' => 'Error starting email loading: ' . $e->getMessage()
    ]);
}
?>


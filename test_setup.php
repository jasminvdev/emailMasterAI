<?php
/**
 * Setup Verification Script
 * Run this file to verify your EmailMasterAI setup
 */
// Increase execution time for tests
set_time_limit(120); // 2 minutes
ini_set('max_execution_time', 120);
ini_set('max_input_time', 120);

require_once __DIR__ . '/config.php';
?>
<!DOCTYPE html>
<html>
<head>
    <title>EmailMasterAI - Setup Verification</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 40px; background: #f5f5f5; }
        .container { max-width: 900px; margin: 0 auto; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        h1 { color: #667eea; }
        h2 { color: #667eea; margin-top: 30px; }
        .test-item { margin: 20px 0; padding: 15px; border-left: 4px solid #ddd; }
        .test-item.pass { border-color: #28a745; background: #d4edda; }
        .test-item.fail { border-color: #dc3545; background: #f8d7da; }
        .test-item.warning { border-color: #ffc107; background: #fff3cd; }
        .test-item.info { border-color: #17a2b8; background: #d1ecf1; }
        .status { font-weight: bold; }
        .pass .status { color: #28a745; }
        .fail .status { color: #dc3545; }
        .warning .status { color: #856404; }
        .info .status { color: #0c5460; }
        .info-box { margin: 20px 0; padding: 15px; background: #e7f3ff; border-left: 4px solid #2196F3; border-radius: 4px; }
        .info-box strong { color: #1976D2; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔍 EmailMasterAI Setup Verification</h1>
        
        <?php
        $tests = [];
        
        // Test 1: PHP Version
        $phpVersion = phpversion();
        $phpOk = version_compare($phpVersion, '7.4.0', '>=');
        $tests[] = [
            'name' => 'PHP Version',
            'status' => $phpOk ? 'pass' : 'fail',
            'message' => $phpOk ? "PHP $phpVersion (OK)" : "PHP $phpVersion (Need 7.4+)"
        ];
        
        // Test 2: PHP Timeout Settings
        $maxExecutionTime = ini_get('max_execution_time');
        $maxInputTime = ini_get('max_input_time');
        $postMaxSize = ini_get('post_max_size');
        $uploadMaxFilesize = ini_get('upload_max_filesize');
        
        $executionTimeMinutes = $maxExecutionTime > 0 ? round($maxExecutionTime / 60, 2) : 'Unlimited';
        $inputTimeMinutes = $maxInputTime > 0 ? round($maxInputTime / 60, 2) : 'Unlimited';
        
        $tests[] = [
            'name' => 'PHP Timeout Settings',
            'status' => 'info',
            'message' => "Max Execution Time: {$executionTimeMinutes} minutes | Max Input Time: {$inputTimeMinutes} minutes | POST Max Size: {$postMaxSize} | Upload Max: {$uploadMaxFilesize}"
        ];
        
        // Test 3: IMAP Extension
        $imapOk = extension_loaded('imap');
        $tests[] = [
            'name' => 'IMAP Extension',
            'status' => $imapOk ? 'pass' : 'fail',
            'message' => $imapOk ? 'IMAP extension is installed' : 'IMAP extension is NOT installed. Install it: sudo apt-get install php-imap'
        ];
        
        // Test 4: cURL Extension
        $curlOk = extension_loaded('curl');
        $tests[] = [
            'name' => 'cURL Extension',
            'status' => $curlOk ? 'pass' : 'fail',
            'message' => $curlOk ? 'cURL extension is installed' : 'cURL extension is NOT installed'
        ];
        
        // Test 5: OpenSSL Extension
        $opensslOk = extension_loaded('openssl');
        $tests[] = [
            'name' => 'OpenSSL Extension',
            'status' => $opensslOk ? 'pass' : 'fail',
            'message' => $opensslOk ? 'OpenSSL extension is installed' : 'OpenSSL extension is NOT installed'
        ];
        
        // Test 6: Config File
        $configExists = file_exists(__DIR__ . '/config.php');
        $tests[] = [
            'name' => 'Config File',
            'status' => $configExists ? 'pass' : 'fail',
            'message' => $configExists ? 'config.php exists' : 'config.php is missing'
        ];
        
        // Test 7: Required Directories
        $dirsOk = is_dir(__DIR__ . '/api') && is_dir(__DIR__ . '/includes') && is_dir(__DIR__ . '/assets');
        $tests[] = [
            'name' => 'Directory Structure',
            'status' => $dirsOk ? 'pass' : 'fail',
            'message' => $dirsOk ? 'All required directories exist' : 'Some directories are missing'
        ];
        
        // Test 8: File Permissions
        $writable = is_writable(__DIR__);
        $tests[] = [
            'name' => 'File Permissions',
            'status' => $writable ? 'pass' : 'warning',
            'message' => $writable ? 'Directory is writable' : 'Directory may not be writable. Run: chmod 755 ' . __DIR__
        ];
        
        // Test 9: Database Connection (if enabled)
        if (defined('DB_ENABLED') && DB_ENABLED) {
            $dbConnected = false;
            $dbError = '';
            
            try {
                $conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
                if ($conn->connect_error) {
                    $dbError = $conn->connect_error;
                } else {
                    $dbConnected = true;
                    $conn->close();
                }
            } catch (Exception $e) {
                $dbError = $e->getMessage();
            }
            
            if ($dbConnected) {
                $tests[] = [
                    'name' => 'Database Connection',
                    'status' => 'pass',
                    'message' => "Successfully connected to database: " . DB_NAME . " on " . DB_HOST
                ];
            } else {
                $tests[] = [
                    'name' => 'Database Connection',
                    'status' => 'fail',
                    'message' => "Failed to connect to database: " . ($dbError ?: 'Unknown error') . " | Host: " . DB_HOST . " | Database: " . DB_NAME
                ];
            }
        } else {
            $tests[] = [
                'name' => 'Database Connection',
                'status' => 'warning',
                'message' => 'Database is disabled in config.php (DB_ENABLED = false)'
            ];
        }
        
        // Test 10: Config Values (if config exists)
        if ($configExists) {
            $configOk = defined('IMAP_HOST') && defined('AI_API_KEY');
            $tests[] = [
                'name' => 'Config Values',
                'status' => $configOk ? 'pass' : 'warning',
                'message' => $configOk ? 'Config values are defined' : 'Please update config.php with your settings'
            ];
            
            // Test IMAP connection (if credentials are set and IMAP extension is loaded)
            if (defined('IMAP_USERNAME') && IMAP_USERNAME !== 'your-email@gmail.com' && !empty(IMAP_USERNAME)) {
                if (function_exists('imap_open')) {
                    // Set timeout for IMAP connection
                    $timeout = 10; // 10 seconds timeout
                    $startTime = microtime(true);
                    
                    // Use stream context for timeout
                    $imapTest = @imap_open(
                        '{' . IMAP_HOST . ':' . IMAP_PORT . '/' . IMAP_ENCRYPTION . '/imap}INBOX',
                        IMAP_USERNAME,
                        IMAP_PASSWORD,
                        OP_HALFOPEN,
                        1, // Retry count
                        ['DISABLE_AUTHENTICATOR' => 'GSSAPI']
                    );
                    
                    $connectionTime = round((microtime(true) - $startTime) * 1000, 2);
                    
                    if ($imapTest) {
                        imap_close($imapTest);
                        $tests[] = [
                            'name' => 'IMAP Connection',
                            'status' => 'pass',
                            'message' => 'Successfully connected to IMAP server: ' . IMAP_HOST . ' (took ' . $connectionTime . 'ms)'
                        ];
                    } else {
                        $error = imap_last_error();
                        if ($connectionTime > ($timeout * 1000 - 1000)) {
                            $errorMsg = 'Connection timeout (took ' . $connectionTime . 'ms). Check network or server settings.';
                        } else {
                            $errorMsg = $error ? $error : 'Unknown error';
                        }
                        $tests[] = [
                            'name' => 'IMAP Connection',
                            'status' => 'fail',
                            'message' => 'Failed to connect: ' . $errorMsg . ' | Check host: ' . IMAP_HOST
                        ];
                    }
                } else {
                    $tests[] = [
                        'name' => 'IMAP Connection',
                        'status' => 'fail',
                        'message' => 'IMAP extension is not installed. Install it first: sudo apt-get install php-imap'
                    ];
                }
            } else {
                $tests[] = [
                    'name' => 'IMAP Connection',
                    'status' => 'warning',
                    'message' => 'IMAP credentials not configured yet'
                ];
            }
        }
        
        // Test 11: AI Connection (if configured)
        if ($configExists && defined('AI_API_KEY') && defined('AI_PROVIDER')) {
            $aiApiKey = AI_API_KEY;
            $aiProvider = strtolower(AI_PROVIDER);
            $aiModel = defined('AI_MODEL') ? AI_MODEL : 'default';
            
            if (!empty($aiApiKey) && $aiApiKey !== 'your-api-key-here') {
                // Test AI connection
                require_once __DIR__ . '/includes/AIService.php';
                
                try {
                    $aiConfig = [
                        'provider' => $aiProvider,
                        'api_key' => $aiApiKey,
                        'model' => $aiModel,
                        'base_url' => defined('AI_BASE_URL') ? AI_BASE_URL : ''
                    ];
                    
                    $aiService = new AIService($aiConfig);
                    
                    // Make a test API call with timeout handling
                    $testPrompt = "Say 'EmailMasterAI test successful' in one sentence.";
                    $startTime = microtime(true);
                    
                    // Set a timeout for the test (30 seconds max)
                    $maxTestTime = 30;
                    $testStart = time();
                    
                    try {
                        $response = $aiService->generateResponse($testPrompt, 30); // Reduced to 30 tokens for faster response
                    } catch (Exception $e) {
                        // Check if it's a timeout
                        if (strpos($e->getMessage(), 'timeout') !== false || (time() - $testStart) > $maxTestTime) {
                            throw new Exception('AI API call timed out after ' . (time() - $testStart) . ' seconds');
                        }
                        throw $e;
                    }
                    
                    $endTime = microtime(true);
                    $duration = round(($endTime - $startTime) * 1000, 2);
                    
                    if (!empty($response)) {
                        $tests[] = [
                            'name' => 'AI Connection (' . ucfirst($aiProvider) . ')',
                            'status' => 'pass',
                            'message' => "Successfully connected to {$aiProvider} API | Model: {$aiModel} | Response time: {$duration}ms | Response: " . substr(strip_tags($response), 0, 100)
                        ];
                    } else {
                        $tests[] = [
                            'name' => 'AI Connection (' . ucfirst($aiProvider) . ')',
                            'status' => 'fail',
                            'message' => "Connected but received empty response from {$aiProvider}"
                        ];
                    }
                } catch (Exception $e) {
                    $errorMsg = $e->getMessage();
                    
                    // Provide helpful error messages
                    if (strpos($errorMsg, 'quota') !== false || strpos($errorMsg, 'limit') !== false) {
                        $status = 'warning';
                        $errorMsg .= ' | You may have exceeded rate limits or quota';
                    } elseif (strpos($errorMsg, 'not found') !== false || strpos($errorMsg, 'NOT_FOUND') !== false) {
                        $status = 'fail';
                        $errorMsg .= ' | Model may not be available. Try a different model.';
                    } elseif (strpos($errorMsg, 'API key') !== false || strpos($errorMsg, 'authentication') !== false) {
                        $status = 'fail';
                        $errorMsg .= ' | Check your API key is correct';
                    } else {
                        $status = 'fail';
                    }
                    
                    $tests[] = [
                        'name' => 'AI Connection (' . ucfirst($aiProvider) . ')',
                        'status' => $status,
                        'message' => "Failed to connect: {$errorMsg}"
                    ];
                }
            } else {
                $tests[] = [
                    'name' => 'AI Connection',
                    'status' => 'warning',
                    'message' => 'AI API key not configured yet'
                ];
            }
        }
        
        // Display results
        foreach ($tests as $test) {
            echo '<div class="test-item ' . $test['status'] . '">';
            echo '<div class="status">' . strtoupper($test['status']) . '</div>';
            echo '<strong>' . $test['name'] . ':</strong> ' . htmlspecialchars($test['message']);
            echo '</div>';
        }
        
        // Summary
        $passCount = count(array_filter($tests, fn($t) => $t['status'] === 'pass'));
        $failCount = count(array_filter($tests, fn($t) => $t['status'] === 'fail'));
        $warningCount = count(array_filter($tests, fn($t) => $t['status'] === 'warning'));
        $infoCount = count(array_filter($tests, fn($t) => $t['status'] === 'info'));
        
        echo '<div style="margin-top: 30px; padding: 20px; background: #e9ecef; border-radius: 6px;">';
        echo '<h2>Summary</h2>';
        echo "<p><strong>Passed:</strong> $passCount | <strong>Failed:</strong> $failCount | <strong>Warnings:</strong> $warningCount | <strong>Info:</strong> $infoCount</p>";
        
        if ($failCount === 0 && $warningCount === 0) {
            echo '<p style="color: #28a745; font-weight: bold;">✅ All tests passed! Your setup looks good.</p>';
        } elseif ($failCount === 0) {
            echo '<p style="color: #856404; font-weight: bold;">⚠️ Setup is mostly complete, but check the warnings above.</p>';
        } else {
            echo '<p style="color: #dc3545; font-weight: bold;">❌ Please fix the failed tests before using EmailMasterAI.</p>';
        }
        
        echo '<p><a href="index.html" style="color: #667eea; text-decoration: none; font-weight: bold;">→ Go to EmailMasterAI</a></p>';
        echo '</div>';
        
        // PHP Configuration Info Box
        echo '<div class="info-box">';
        echo '<h2>📋 PHP Configuration Information</h2>';
        echo '<p><strong>POST Data Timeout:</strong> ';
        if ($maxInputTime > 0) {
            echo round($maxInputTime / 60, 2) . ' minutes';
        } else {
            echo 'Unlimited (no timeout)';
        }
        echo '</p>';
        echo '<p><strong>Max Execution Time:</strong> ';
        if ($maxExecutionTime > 0) {
            echo round($maxExecutionTime / 60, 2) . ' minutes';
        } else {
            echo 'Unlimited (no timeout)';
        }
        echo '</p>';
        echo '<p><strong>POST Max Size:</strong> ' . $postMaxSize . '</p>';
        echo '<p><strong>Upload Max Filesize:</strong> ' . $uploadMaxFilesize . '</p>';
        echo '<p><em>Note: These settings affect how long your requests can run and how much data can be sent via POST.</em></p>';
        echo '</div>';
        ?>
    </div>
</body>
</html>

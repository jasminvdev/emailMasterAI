<?php
/**
 * Debug Script - Load Single Email
 * Usage: load_email.php?email_id=123
 * Or: load_email.php (will load the most recent email)
 */
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/EmailReader.php';

// Get email ID from query parameter, or use 1 (most recent)
$emailId = isset($_GET['email_id']) ? (int)$_GET['email_id'] : null;
$daysBack = isset($_GET['days']) ? (int)$_GET['days'] : 1;

echo "<!DOCTYPE html>
<html>
<head>
    <title>Email Debug - Load Single Email</title>
    <style>
        body { font-family: monospace; margin: 20px; background: #f5f5f5; }
        .container { max-width: 1200px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        h1 { color: #667eea; border-bottom: 2px solid #667eea; padding-bottom: 10px; }
        h2 { color: #764ba2; margin-top: 30px; }
        .section { margin: 20px 0; padding: 15px; background: #f8f9fa; border-left: 4px solid #667eea; border-radius: 4px; }
        .info { background: #e7f3ff; border-left-color: #2196F3; }
        .success { background: #e8f5e9; border-left-color: #4CAF50; }
        .warning { background: #fff3e0; border-left-color: #FF9800; }
        .error { background: #ffebee; border-left-color: #f44336; }
        pre { background: #2d2d2d; color: #f8f8f2; padding: 15px; border-radius: 4px; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        th, td { padding: 10px; text-align: left; border-bottom: 1px solid #ddd; }
        th { background: #667eea; color: white; }
        .email-body { max-width: 100%; overflow-x: auto; }
        .html-preview { border: 1px solid #ddd; padding: 15px; background: white; margin: 10px 0; }
        .plain-text { white-space: pre-wrap; font-family: monospace; background: #f8f9fa; padding: 15px; border-radius: 4px; }
        a { color: #667eea; text-decoration: none; }
        a:hover { text-decoration: underline; }
    </style>
</head>
<body>
<div class='container'>";

try {
    // Get configuration
    $config = [
        'imap_host' => IMAP_HOST,
        'imap_port' => IMAP_PORT,
        'imap_encryption' => IMAP_ENCRYPTION,
        'imap_username' => IMAP_USERNAME,
        'imap_password' => IMAP_PASSWORD
    ];
    
    echo "<h1>📧 Email Debug - Single Email Loader</h1>";
    echo "<div class='section info'>";
    echo "<strong>Configuration:</strong><br>";
    echo "IMAP Host: " . htmlspecialchars($config['imap_host']) . "<br>";
    echo "IMAP Port: " . htmlspecialchars($config['imap_port']) . "<br>";
    echo "IMAP Encryption: " . htmlspecialchars($config['imap_encryption']) . "<br>";
    echo "IMAP Username: " . htmlspecialchars($config['imap_username']) . "<br>";
    echo "Days Back: {$daysBack}<br>";
    if ($emailId) {
        echo "Requested Email ID: {$emailId}<br>";
    } else {
        echo "Email ID: Will load most recent email<br>";
    }
    echo "</div>";
    
    // Connect and get emails
    $reader = new EmailReader($config);
    $emails = $reader->getEmails($daysBack, 10); // Get up to 10 emails
    
    if (empty($emails)) {
        echo "<div class='section error'>";
        echo "<h2>❌ No Emails Found</h2>";
        echo "<p>No emails found for the last {$daysBack} days.</p>";
        echo "</div>";
        echo "</div></body></html>";
        exit;
    }
    
    // Select email to debug
    if ($emailId) {
        $email = null;
        foreach ($emails as $e) {
            if ($e['id'] == $emailId) {
                $email = $e;
                break;
            }
        }
        if (!$email) {
            echo "<div class='section warning'>";
            echo "<h2>⚠️ Email ID Not Found</h2>";
            echo "<p>Email ID {$emailId} not found. Available email IDs:</p>";
            echo "<ul>";
            foreach ($emails as $e) {
                echo "<li><a href='?email_id={$e['id']}&days={$daysBack}'>Email ID: {$e['id']} - " . htmlspecialchars($e['subject']) . "</a></li>";
            }
            echo "</ul>";
            echo "</div>";
            echo "</div></body></html>";
            exit;
        }
    } else {
        $email = $emails[0]; // Most recent
    }
    
    echo "<div class='section success'>";
    echo "<h2>✅ Email Loaded Successfully</h2>";
    echo "<p><strong>Email ID:</strong> {$email['id']}</p>";
    echo "<p><a href='?email_id={$email['id']}&days={$daysBack}'>Direct Link to This Email</a></p>";
    echo "</div>";
    
    // Email Details
    echo "<div class='section'>";
    echo "<h2>📋 Email Details</h2>";
    echo "<table>";
    echo "<tr><th>Field</th><th>Value</th></tr>";
    echo "<tr><td><strong>ID</strong></td><td>{$email['id']}</td></tr>";
    echo "<tr><td><strong>From</strong></td><td>" . htmlspecialchars($email['from']) . "</td></tr>";
    echo "<tr><td><strong>To</strong></td><td>" . htmlspecialchars($email['to']) . "</td></tr>";
    echo "<tr><td><strong>Subject</strong></td><td>" . htmlspecialchars($email['subject']) . "</td></tr>";
    echo "<tr><td><strong>Date</strong></td><td>" . htmlspecialchars($email['date']) . "</td></tr>";
    echo "<tr><td><strong>Is HTML</strong></td><td>" . ($email['is_html'] ? '✅ YES' : '❌ NO') . "</td></tr>";
    if (isset($email['plain_text'])) {
        echo "<tr><td><strong>Has Plain Text</strong></td><td>" . (!empty($email['plain_text']) ? '✅ YES' : '❌ NO') . "</td></tr>";
    }
    echo "<tr><td><strong>Body Length</strong></td><td>" . strlen($email['body']) . " characters</td></tr>";
    if (isset($email['plain_text'])) {
        echo "<tr><td><strong>Plain Text Length</strong></td><td>" . strlen($email['plain_text']) . " characters</td></tr>";
    }
    echo "</table>";
    echo "</div>";
    
    // Check if HTML
    $hasHtmlTags = strip_tags($email['body']) !== $email['body'];
    echo "<div class='section " . ($hasHtmlTags ? 'success' : 'warning') . "'>";
    echo "<h2>" . ($hasHtmlTags ? '✅' : '⚠️') . " HTML Detection</h2>";
    echo "<p><strong>Email reports is_html:</strong> " . ($email['is_html'] ? 'YES' : 'NO') . "</p>";
    echo "<p><strong>Body contains HTML tags:</strong> " . ($hasHtmlTags ? 'YES' : 'NO') . "</p>";
    if ($email['is_html'] && !$hasHtmlTags) {
        echo "<p class='warning'><strong>⚠️ Warning:</strong> Email is marked as HTML but contains no HTML tags!</p>";
    } elseif (!$email['is_html'] && $hasHtmlTags) {
        echo "<p class='warning'><strong>⚠️ Warning:</strong> Email is marked as plain text but contains HTML tags!</p>";
    }
    echo "</div>";
    
    // Body Preview
    echo "<div class='section'>";
    echo "<h2>📄 Email Body Preview</h2>";
    
    if ($email['is_html']) {
        echo "<h3>HTML Version (Rendered):</h3>";
        echo "<div class='html-preview email-html-content'>";
        echo $email['body'];
        echo "</div>";
        
        echo "<h3>HTML Source Code:</h3>";
        echo "<pre>" . htmlspecialchars($email['body']) . "</pre>";
    } else {
        echo "<h3>Plain Text Version:</h3>";
        echo "<div class='plain-text'>" . htmlspecialchars($email['body']) . "</div>";
    }
    echo "</div>";
    
    // Plain Text Version (if available)
    if (isset($email['plain_text']) && !empty($email['plain_text']) && $email['plain_text'] !== $email['body']) {
        echo "<div class='section'>";
        echo "<h2>📝 Plain Text Version (for AI processing)</h2>";
        echo "<div class='plain-text'>" . htmlspecialchars($email['plain_text']) . "</div>";
        echo "</div>";
    }
    
    // Raw Email Structure (if we can get it)
    echo "<div class='section'>";
    echo "<h2>🔍 Email Structure Analysis</h2>";
    echo "<p><strong>Body Preview (first 500 chars):</strong></p>";
    echo "<pre>" . htmlspecialchars(substr($email['body'], 0, 500)) . "...</pre>";
    
    if ($hasHtmlTags) {
        echo "<p><strong>HTML Tags Found:</strong></p>";
        preg_match_all('/<[^>]+>/', $email['body'], $matches);
        $uniqueTags = array_unique($matches[0]);
        echo "<ul>";
        foreach (array_slice($uniqueTags, 0, 20) as $tag) {
            echo "<li>" . htmlspecialchars($tag) . "</li>";
        }
        if (count($uniqueTags) > 20) {
            echo "<li>... and " . (count($uniqueTags) - 20) . " more tags</li>";
        }
        echo "</ul>";
    }
    echo "</div>";
    
    // Available Emails List
    echo "<div class='section info'>";
    echo "<h2>📬 Available Emails (Last {$daysBack} days)</h2>";
    echo "<table>";
    echo "<tr><th>ID</th><th>From</th><th>Subject</th><th>Date</th><th>Is HTML</th><th>Action</th></tr>";
    foreach ($emails as $e) {
        $isCurrent = isset($email['id']) && $e['id'] == $email['id'];
        $rowClass = $isCurrent ? "style='background: #e8f5e9;'" : "";
        echo "<tr {$rowClass}>";
        echo "<td>{$e['id']}</td>";
        echo "<td>" . htmlspecialchars(substr($e['from'], 0, 30)) . "...</td>";
        echo "<td>" . htmlspecialchars(substr($e['subject'], 0, 50)) . "...</td>";
        echo "<td>" . htmlspecialchars($e['date']) . "</td>";
        echo "<td>" . ($e['is_html'] ? '✅' : '❌') . "</td>";
        echo "<td><a href='?email_id={$e['id']}&days={$daysBack}'>View</a></td>";
        echo "</tr>";
    }
    echo "</table>";
    echo "</div>";
    
} catch (Exception $e) {
    echo "<div class='section error'>";
    echo "<h2>❌ Error</h2>";
    echo "<p><strong>Error Message:</strong> " . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p><strong>File:</strong> " . htmlspecialchars($e->getFile()) . "</p>";
    echo "<p><strong>Line:</strong> " . $e->getLine() . "</p>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
    echo "</div>";
}

echo "</div></body></html>";
?>


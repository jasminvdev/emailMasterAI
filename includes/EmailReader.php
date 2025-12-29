<?php
/**
 * EmailReader Class - Handles reading emails via IMAP
 */
class EmailReader {
    private $config;
    private $connection;
    
    public function __construct($config) {
        $this->config = $config;
    }
    
    /**
     * Connect to IMAP server
     */
    private function connect() {
        $host = $this->config['imap_host'];
        $port = $this->config['imap_port'];
        $encryption = $this->config['imap_encryption'];
        $username = $this->config['imap_username'];
        $password = $this->config['imap_password'];
        
        $encryptionFlag = ($encryption === 'ssl') ? '/ssl' : '/tls';
        $mailbox = "{{$host}:{$port}{$encryptionFlag}/imap}INBOX";
        
        // Set IMAP timeout options
        $options = [
            OP_HALFOPEN => false,
            OP_READONLY => false,
            CL_EXPUNGE => false
        ];
        
        $this->connection = @imap_open($mailbox, $username, $password, 0, 1, $options);
        
        if (!$this->connection) {
            $error = imap_last_error();
            throw new Exception('Failed to connect to IMAP server: ' . ($error ? $error : 'Unknown error'));
        }
        
        return true;
    }
    
    /**
     * Get emails from the last N days
     */
    public function getEmails($daysBack = 30, $limit = 100) {
        if (!$this->connection) {
            $this->connect();
        }
        
        $emails = [];
        $date = date('d-M-Y', strtotime("-{$daysBack} days"));
        
        // Search for emails since the date
        $search = 'SINCE "' . $date . '"';
        $messageIds = @imap_search($this->connection, $search);
        
        if (!$messageIds) {
            return $emails;
        }
        
        // Sort by date (newest first)
        rsort($messageIds);
        
        // Limit the number of emails
        $messageIds = array_slice($messageIds, 0, $limit);
        
        foreach ($messageIds as $messageId) {
            try {
                $email = $this->getEmailDetails($messageId);
                if ($email) {
                    $emails[] = $email;
                }
            } catch (Exception $e) {
                // Skip emails that can't be read
                continue;
            }
        }
        
        return $emails;
    }
    
    /**
     * Get details of a specific email
     */
    private function getEmailDetails($messageId) {
        $header = imap_headerinfo($this->connection, $messageId);
        
        if (!$header) {
            return null;
        }
        
        // Get from address (handle MIME encoding)
        $from = 'Unknown';
        if (isset($header->from[0])) {
            $fromName = isset($header->from[0]->personal) ? $header->from[0]->personal : '';
            $fromEmail = $header->from[0]->mailbox . '@' . $header->from[0]->host;
            
            if (!empty($fromName)) {
                $fromName = $this->decodeMimeHeader($fromName);
                $from = $fromName . ' <' . $fromEmail . '>';
            } else {
                $from = $fromEmail;
            }
        }
        
        $to = isset($header->to[0]) ? 
            $header->to[0]->mailbox . '@' . $header->to[0]->host : 
            'Unknown';
        
        // Decode MIME-encoded subject
        $subject = isset($header->subject) ? $this->decodeMimeHeader($header->subject) : '(No Subject)';
        $date = isset($header->date) ? $header->date : date('Y-m-d H:i:s');
        
        // Get email body (returns array with body, is_html, and plain_text)
        $bodyData = $this->getEmailBody($messageId);
        
        return [
            'id' => $messageId,
            'from' => $from,
            'to' => $to,
            'subject' => $subject,
            'date' => $date,
            'body' => $bodyData['body'],
            'is_html' => $bodyData['is_html'],
            'plain_text' => $bodyData['plain_text'] ?? $bodyData['body'] // For AI processing
        ];
    }
    
    /**
     * Get email body (text and HTML)
     * Returns array with 'body' and 'is_html' flag
     */
    private function getEmailBody($messageId) {
        $structure = @imap_fetchstructure($this->connection, $messageId);
        $body = '';
        $isHtml = false;
        $plainText = '';
        
        if (!$structure) {
            return ['body' => '', 'is_html' => false];
        }
        
        // Limit body size to prevent memory issues (max 50KB per email)
        $maxBodySize = 50000;
        
        // Check if email is multipart
        if (isset($structure->parts) && is_array($structure->parts)) {
            // Handle nested multipart structures (e.g., multipart/alternative)
            $this->processMultipart($messageId, $structure->parts, '', $body, $isHtml, $plainText, $maxBodySize);
        } else {
            // Single part email
            $data = @imap_body($this->connection, $messageId);
            if ($data) {
                $encoding = $structure->encoding;
                
                switch ($encoding) {
                    case 3: // BASE64
                        $body = @base64_decode($data, true);
                        if ($body === false) {
                            $body = $data;
                        }
                        break;
                    case 4: // QUOTED-PRINTABLE
                        $body = @quoted_printable_decode($data);
                        break;
                    default:
                        $body = $data;
                }
                
                // Limit body size
                if (strlen($body) > $maxBodySize) {
                    $body = substr($body, 0, $maxBodySize) . '... [truncated]';
                }
                
                // Check if it's HTML
                if (strip_tags($body) !== $body) {
                    $isHtml = true;
                }
            }
        }
        
        // Prefer HTML if available, otherwise use plain text
        if (empty($body) && !empty($plainText)) {
            $body = $plainText;
            $isHtml = false;
        }
        
        return [
            'body' => trim($body),
            'is_html' => $isHtml,
            'plain_text' => trim($plainText) // Keep plain text for AI processing
        ];
    }
    
    /**
     * Process multipart email structure (handles nested parts)
     */
    private function processMultipart($messageId, $parts, $prefix, &$body, &$isHtml, &$plainText, $maxBodySize) {
        foreach ($parts as $partNum => $part) {
            if (strlen($body) > $maxBodySize && strlen($plainText) > $maxBodySize) {
                break; // Stop if we've reached the limit
            }
            
            $partId = $prefix . ($partNum + 1);
            
            // Check if this part itself is multipart (nested structure)
            if (isset($part->parts) && is_array($part->parts)) {
                // Recursively process nested multipart
                $this->processMultipart($messageId, $part->parts, $partId . '.', $body, $isHtml, $plainText, $maxBodySize);
                continue;
            }
            
            // Get part data
            $data = @imap_fetchbody($this->connection, $messageId, $partId);
            
            if (!$data) {
                continue;
            }
            
            // Decode based on encoding
            $encoding = isset($part->encoding) ? $part->encoding : 0;
            switch ($encoding) {
                case 0: // 7BIT
                case 1: // 8BIT
                    $decoded = $data;
                    break;
                case 2: // BINARY
                    $decoded = @imap_binary($data);
                    break;
                case 3: // BASE64
                    $decoded = @base64_decode($data, true);
                    if ($decoded === false) {
                        $decoded = $data;
                    }
                    break;
                case 4: // QUOTED-PRINTABLE
                    $decoded = @quoted_printable_decode($data);
                    break;
                default:
                    $decoded = $data;
            }
            
            // Limit decoded size
            if (strlen($decoded) > $maxBodySize) {
                $decoded = substr($decoded, 0, $maxBodySize) . '... [truncated]';
            }
            
            // Check if this is HTML or text
            if (isset($part->subtype)) {
                $subtype = strtoupper($part->subtype);
                if ($subtype == 'HTML') {
                    // Always prefer HTML over plain text
                    $body = $decoded;
                    $isHtml = true;
                } elseif ($subtype == 'PLAIN' && empty($plainText)) {
                    // Only set plain text if we don't have HTML yet
                    $plainText = $decoded;
                }
            } elseif (empty($body)) {
                // If no subtype but looks like HTML, try to detect it
                if (strip_tags($decoded) !== $decoded) {
                    $body = $decoded;
                    $isHtml = true;
                } elseif (empty($plainText)) {
                    $plainText = $decoded;
                }
            }
        }
    }
    
    /**
     * Decode MIME-encoded header (subject, from name, etc.)
     * Uses the shared MimeDecoder class
     */
    private function decodeMimeHeader($header) {
        require_once __DIR__ . '/MimeDecoder.php';
        return MimeDecoder::decode($header);
    }
    
    /**
     * Close IMAP connection
     */
    public function __destruct() {
        if ($this->connection) {
            @imap_close($this->connection);
        }
    }
}
?>


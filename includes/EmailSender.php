<?php
/**
 * EmailSender Class - Handles sending emails via SMTP
 * Uses PHPMailer if available, otherwise uses mail() function
 */
class EmailSender {
    private $config;
    
    public function __construct($config) {
        $this->config = $config;
    }
    
    /**
     * Send email via SMTP
     */
    public function sendEmail($to, $subject, $body, $isHTML = false, $cc = [], $bcc = []) {
        // Check if PHPMailer is available
        if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
            return $this->sendWithPHPMailer($to, $subject, $body, $isHTML, $cc, $bcc);
        } else {
            // Use SMTP method as fallback (better than mail() for SMTP servers)
            try {
                return $this->sendWithSMTP($to, $subject, $body, $cc, $bcc);
            } catch (Exception $e) {
                // If SMTP fails, try mail() as last resort
                return $this->sendWithMail($to, $subject, $body, $cc, $bcc);
            }
        }
    }
    
    /**
     * Send email using PHPMailer (if available)
     */
    private function sendWithPHPMailer($to, $subject, $body, $isHTML, $cc = [], $bcc = []) {
        try {
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            
            // SMTP configuration
            $mail->isSMTP();
            $mail->Host = $this->config['smtp_host'];
            $mail->SMTPAuth = true;
            $mail->Username = $this->config['smtp_username'];
            $mail->Password = $this->config['smtp_password'];
            $mail->SMTPSecure = $this->config['smtp_encryption'];
            $mail->Port = $this->config['smtp_port'];
            
            // Email content
            $mail->setFrom($this->config['from_email'], $this->config['from_name']);
            $mail->addAddress($to);
            
            // Add CC recipients
            if (!empty($cc) && is_array($cc)) {
                foreach ($cc as $ccEmail) {
                    $mail->addCC($ccEmail);
                }
            }
            
            // Add BCC recipients
            if (!empty($bcc) && is_array($bcc)) {
                foreach ($bcc as $bccEmail) {
                    $mail->addBCC($bccEmail);
                }
            }
            
            $mail->Subject = $subject;
            $mail->Body = $body;
            $mail->isHTML($isHTML);
            
            return $mail->send();
        } catch (Exception $e) {
            throw new Exception('PHPMailer Error: ' . $mail->ErrorInfo);
        }
    }
    
    /**
     * Send email using PHP's mail() function (fallback)
     */
    private function sendWithMail($to, $subject, $body, $cc = [], $bcc = []) {
        $headers = [];
        $headers[] = 'From: ' . $this->config['from_name'] . ' <' . $this->config['from_email'] . '>';
        $headers[] = 'Reply-To: ' . $this->config['from_email'];
        $headers[] = 'X-Mailer: PHP/' . phpversion();
        $headers[] = 'MIME-Version: 1.0';
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        
        // Add CC
        if (!empty($cc) && is_array($cc)) {
            $headers[] = 'Cc: ' . implode(', ', $cc);
        }
        
        // Add BCC
        if (!empty($bcc) && is_array($bcc)) {
            $headers[] = 'Bcc: ' . implode(', ', $bcc);
        }
        
        $headersString = implode("\r\n", $headers);
        
        return @mail($to, $subject, $body, $headersString);
    }
    
    /**
     * Send email using cURL and SMTP (alternative method)
     */
    public function sendWithSMTP($to, $subject, $body, $cc = [], $bcc = []) {
        $host = $this->config['smtp_host'];
        $port = (int)$this->config['smtp_port'];
        $username = $this->config['smtp_username'];
        $password = $this->config['smtp_password'];
        $from = $this->config['from_email'];
        $fromName = $this->config['from_name'];
        $encryption = strtolower($this->config['smtp_encryption'] ?? 'tls');
        
        // Determine connection method based on port
        // Port 465 = SSL/TLS from start (ssl://)
        // Port 587 = STARTTLS (plain connection then upgrade)
        $useSSL = ($port == 465);
        $useTLS = ($port == 587 && $encryption === 'tls');
        
        // Create connection string
        $connectionString = ($useSSL ? 'ssl://' : '') . $host . ':' . $port;
        
        // Open socket
        $context = stream_context_create();
        if ($useSSL) {
            stream_context_set_option($context, 'ssl', 'verify_peer', false);
            stream_context_set_option($context, 'ssl', 'verify_peer_name', false);
            stream_context_set_option($context, 'ssl', 'allow_self_signed', true);
        }
        
        $socket = @stream_socket_client($connectionString, $errno, $errstr, 30, STREAM_CLIENT_CONNECT, $context);
        if (!$socket) {
            throw new Exception("Failed to connect to SMTP server: $errstr ($errno)");
        }
        
        // Enable crypto for SSL connections
        if ($useSSL) {
            stream_set_blocking($socket, true);
            stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        }
        
        // Read initial response
        $response = fgets($socket, 515);
        if (substr($response, 0, 3) != '220') {
            fclose($socket);
            throw new Exception("SMTP server error: $response");
        }
        
        // EHLO
        fputs($socket, "EHLO $host\r\n");
        $response = '';
        while ($line = fgets($socket, 515)) {
            $response .= $line;
            if (substr($line, 3, 1) == ' ') break; // End of response
        }
        
        // STARTTLS if needed (for port 587)
        if ($useTLS && !$useSSL) {
            fputs($socket, "STARTTLS\r\n");
            $response = fgets($socket, 515);
            if (substr($response, 0, 3) != '220') {
                fclose($socket);
                throw new Exception("STARTTLS failed: $response");
            }
            
            // Enable crypto
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($socket);
                throw new Exception("Failed to enable TLS encryption");
            }
            
            // Send EHLO again after TLS
            fputs($socket, "EHLO $host\r\n");
            $response = '';
            while ($line = fgets($socket, 515)) {
                $response .= $line;
                if (substr($line, 3, 1) == ' ') break;
            }
        }
        
        // AUTH LOGIN
        fputs($socket, "AUTH LOGIN\r\n");
        $response = fgets($socket, 515);
        if (substr($response, 0, 3) != '334') {
            fclose($socket);
            throw new Exception("AUTH LOGIN not accepted: $response");
        }
        
        fputs($socket, base64_encode($username) . "\r\n");
        $response = fgets($socket, 515);
        if (substr($response, 0, 3) != '334') {
            fclose($socket);
            throw new Exception("Username not accepted: $response");
        }
        
        fputs($socket, base64_encode($password) . "\r\n");
        $response = fgets($socket, 515);
        
        if (substr($response, 0, 3) != '235') {
            fclose($socket);
            throw new Exception("SMTP authentication failed: $response");
        }
        
        // MAIL FROM
        fputs($socket, "MAIL FROM: <$from>\r\n");
        $response = fgets($socket, 515);
        if (substr($response, 0, 3) != '250') {
            fclose($socket);
            throw new Exception("MAIL FROM failed: $response");
        }
        
        // RCPT TO
        fputs($socket, "RCPT TO: <$to>\r\n");
        $response = fgets($socket, 515);
        if (substr($response, 0, 3) != '250') {
            fclose($socket);
            throw new Exception("RCPT TO failed: $response");
        }
        
        // Add CC recipients
        if (!empty($cc) && is_array($cc)) {
            foreach ($cc as $ccEmail) {
                fputs($socket, "RCPT TO: <$ccEmail>\r\n");
                $response = fgets($socket, 515);
                // CC might not be supported, but continue anyway
            }
        }
        
        // Add BCC recipients
        if (!empty($bcc) && is_array($bcc)) {
            foreach ($bcc as $bccEmail) {
                fputs($socket, "RCPT TO: <$bccEmail>\r\n");
                $response = fgets($socket, 515);
                // BCC might not be supported, but continue anyway
            }
        }
        
        // DATA
        fputs($socket, "DATA\r\n");
        $response = fgets($socket, 515);
        if (substr($response, 0, 3) != '354') {
            fclose($socket);
            throw new Exception("DATA not accepted: $response");
        }
        
        // Email content
        $emailContent = "From: $fromName <$from>\r\n";
        $emailContent .= "To: <$to>\r\n";
        
        // Add CC header if present
        if (!empty($cc) && is_array($cc)) {
            $emailContent .= "Cc: " . implode(', ', array_map(function($e) { return "<$e>"; }, $cc)) . "\r\n";
        }
        
        $emailContent .= "Subject: $subject\r\n";
        $emailContent .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $emailContent .= "\r\n";
        $emailContent .= $body . "\r\n";
        $emailContent .= ".\r\n";
        
        fputs($socket, $emailContent);
        $response = fgets($socket, 515);
        
        $success = (substr($response, 0, 3) == '250');
        
        // QUIT
        fputs($socket, "QUIT\r\n");
        fclose($socket);
        
        if (!$success) {
            throw new Exception("Email sending failed: $response");
        }
        
        return true;
    }
}
?>


<?php
/**
 * MimeDecoder Class - Utility for decoding MIME-encoded headers
 */
class MimeDecoder {
    /**
     * Decode MIME-encoded header (subject, from name, etc.)
     * Handles formats like: =?UTF-8?Q?encoded_text?= or =?UTF-8?B?encoded_text?=
     */
    public static function decode($header) {
        if (empty($header)) {
            return $header;
        }
        
        // Use PHP's built-in imap_mime_header_decode if available (more reliable)
        if (function_exists('imap_mime_header_decode')) {
            $decodedParts = imap_mime_header_decode($header);
            $decoded = '';
            foreach ($decodedParts as $part) {
                $decoded .= $part->text;
            }
            return $decoded;
        }
        
        // Fallback: manual decoding
        // Check if header is MIME encoded
        if (preg_match_all('/=\?([^?]+)\?([QB])\?([^?]+)\?=/i', $header, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            $decoded = '';
            $lastPos = 0;
            
            foreach ($matches as $match) {
                $matchStart = $match[0][1];
                $matchLength = strlen($match[0][0]);
                
                // Add text before this match
                if ($matchStart > $lastPos) {
                    $decoded .= substr($header, $lastPos, $matchStart - $lastPos);
                }
                
                $charset = $match[1][0];
                $encoding = strtoupper($match[2][0]);
                $encodedText = $match[3][0];
                
                // Decode based on encoding type
                if ($encoding === 'Q') {
                    // Quoted-printable decoding (replace _ with space, then decode)
                    $decodedText = quoted_printable_decode(str_replace('_', ' ', $encodedText));
                } elseif ($encoding === 'B') {
                    // Base64 decoding
                    $decodedText = base64_decode($encodedText, true);
                    if ($decodedText === false) {
                        $decodedText = $encodedText; // Fallback if decoding fails
                    }
                } else {
                    $decodedText = $encodedText;
                }
                
                // Convert to UTF-8 if needed
                if (strtoupper($charset) !== 'UTF-8' && function_exists('mb_convert_encoding')) {
                    $decodedText = @mb_convert_encoding($decodedText, 'UTF-8', $charset);
                    if ($decodedText === false) {
                        // If conversion fails, try with iconv
                        if (function_exists('iconv')) {
                            $decodedText = @iconv($charset, 'UTF-8//IGNORE', $decodedText);
                        }
                    }
                }
                
                $decoded .= $decodedText;
                $lastPos = $matchStart + $matchLength;
            }
            
            // Add remaining text
            if ($lastPos < strlen($header)) {
                $decoded .= substr($header, $lastPos);
            }
            
            return $decoded;
        }
        
        // Not MIME encoded, return as is
        return $header;
    }
    
    /**
     * Decode email data (subject and from fields)
     */
    public static function decodeEmail($emailData) {
        if (!is_array($emailData)) {
            return $emailData;
        }
        
        // Decode subject
        if (isset($emailData['subject'])) {
            $emailData['subject'] = self::decode($emailData['subject']);
        }
        
        // Decode from field (may contain encoded name)
        if (isset($emailData['from'])) {
            $emailData['from'] = self::decode($emailData['from']);
        }
        
        return $emailData;
    }
}
?>


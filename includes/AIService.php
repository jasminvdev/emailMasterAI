<?php
/**
 * AIService Class - Handles AI API integration (OpenAI, DeepSeek, Anthropic, Google Gemini, xAI Grok)
 */
class AIService {
    private $config;
    
    public function __construct($config) {
        $this->config = $config;
    }
    
    /**
     * Generate AI response based on prompt
     */
    public function generateResponse($prompt, $maxTokens = 2000) {
        // Validate prompt before processing
        if (empty($prompt) || trim($prompt) === '') {
            throw new Exception('Prompt cannot be empty');
        }
        
        $provider = $this->config['provider'] ?? 'openai';
        
        switch (strtolower($provider)) {
            case 'openai':
            case 'deepseek':
                // DeepSeek is OpenAI-compatible, uses the same API format
                return $this->callOpenAI($prompt, $maxTokens);
            case 'anthropic':
                return $this->callAnthropic($prompt, $maxTokens);
            case 'gemini':
            case 'google':
                return $this->callGemini($prompt, $maxTokens);
            case 'grok':
            case 'xai':
                return $this->callGrok($prompt, $maxTokens);
            default:
                throw new Exception("Unsupported AI provider: $provider");
        }
    }
    
    /**
     * Call OpenAI API (also supports DeepSeek API as it's OpenAI-compatible)
     */
    private function callOpenAI($prompt, $maxTokens) {
        $apiKey = $this->config['api_key'] ?? '';
        $model = $this->config['model'] ?? 'gpt-3.5-turbo';
        $baseUrl = $this->config['base_url'] ?? 'https://api.openai.com/v1';
        
        // Determine provider name for error messages
        $providerName = (strpos($baseUrl, 'deepseek.com') !== false) ? 'DeepSeek' : 'OpenAI';
        
        if (empty($apiKey)) {
            throw new Exception("{$providerName} API key is not configured");
        }
        
        $url = $baseUrl . '/chat/completions';
        
        $data = [
            'model' => $model,
            'messages' => [
                [
                    'role' => 'system',
                    'content' => 'You are a helpful email assistant that analyzes emails and generates professional replies.'
                ],
                [
                    'role' => 'user',
                    'content' => $prompt
                ]
            ],
            'max_tokens' => $maxTokens,
            'temperature' => 0.7
        ];
        
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new Exception("cURL Error: $error");
        }
        
        if ($httpCode !== 200) {
            $errorData = json_decode($response, true);
            if (json_last_error() === JSON_ERROR_NONE && isset($errorData['error'])) {
                $errorMessage = $errorData['error']['message'] ?? "HTTP Error $httpCode";
                if (isset($errorData['error']['type'])) {
                    $errorMessage .= ' (Type: ' . $errorData['error']['type'] . ')';
                }
                if (isset($errorData['error']['code'])) {
                    $errorMessage .= ' (Code: ' . $errorData['error']['code'] . ')';
                }
                throw new Exception("{$providerName} API Error: $errorMessage");
            } else {
                // Non-JSON error response or malformed JSON
                $errorMessage = "HTTP Error $httpCode";
                if (!empty($response)) {
                    $errorMessage .= ': ' . substr($response, 0, 200);
                }
                throw new Exception("{$providerName} API Error: $errorMessage");
            }
        }
        
        // Validate JSON response
        $result = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("Invalid JSON response from {$providerName} API: " . json_last_error_msg());
        }
        
        // Check for error field even in HTTP 200 responses
        if (isset($result['error'])) {
            $errorMsg = $result['error']['message'] ?? 'Unknown error';
            if (isset($result['error']['type'])) {
                $errorMsg .= ' (Type: ' . $result['error']['type'] . ')';
            }
            if (isset($result['error']['code'])) {
                $errorMsg .= ' (Code: ' . $result['error']['code'] . ')';
            }
            throw new Exception("{$providerName} API Error: $errorMsg");
        }
        
        // Validate response structure
        if (!isset($result['choices']) || !is_array($result['choices'])) {
            throw new Exception("Invalid response from {$providerName} API: missing or invalid choices array");
        }
        
        if (empty($result['choices'])) {
            throw new Exception("Invalid response from {$providerName} API: choices array is empty");
        }
        
        $choice = $result['choices'][0];
        
        // Check finish_reason to handle edge cases
        if (isset($choice['finish_reason'])) {
            $finishReason = $choice['finish_reason'];
            if ($finishReason === 'content_filter') {
                throw new Exception("{$providerName} API: Response was filtered due to content policy violations");
            } elseif ($finishReason === 'length') {
                // Response was cut off, but we can still return what we got
                // Log a warning but don't throw - partial response is better than nothing
            } elseif ($finishReason === 'null') {
                // Incomplete response - might indicate an issue
                // Continue to check content anyway
            }
            // 'stop' is the normal completion reason, no action needed
        }
        
        // Validate message structure
        if (!isset($choice['message']) || !is_array($choice['message'])) {
            throw new Exception("Invalid response from {$providerName} API: missing or invalid message object");
        }
        
        // Check if content exists and is not null
        if (!isset($choice['message']['content'])) {
            // Check if there's a function call or tool call instead
            if (isset($choice['message']['function_call'])) {
                throw new Exception("{$providerName} API returned a function call instead of text content. Function calling is not supported in this implementation.");
            }
            if (isset($choice['message']['tool_calls'])) {
                throw new Exception("{$providerName} API returned tool calls instead of text content. Tool calls are not supported in this implementation.");
            }
            throw new Exception("Invalid response from {$providerName} API: missing content in message");
        }
        
        $content = $choice['message']['content'];
        
        // Handle null content
        if ($content === null) {
            throw new Exception("{$providerName} API returned null content. This may indicate an incomplete response or content filtering.");
        }
        
        return $content;
    }
    
    /**
     * Call Anthropic API (Claude)
     */
    private function callAnthropic($prompt, $maxTokens) {
        $apiKey = $this->config['api_key'] ?? '';
        $model = $this->config['model'] ?? 'claude-3-sonnet-20240229';
        
        if (empty($apiKey)) {
            throw new Exception('Anthropic API key is not configured');
        }
        
        $url = 'https://api.anthropic.com/v1/messages';
        
        $data = [
            'model' => $model,
            'max_tokens' => $maxTokens,
            'messages' => [
                [
                    'role' => 'user',
                    'content' => $prompt
                ]
            ]
        ];
        
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'x-api-key: ' . $apiKey,
            'anthropic-version: 2023-06-01'
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new Exception("cURL Error: $error");
        }
        
        if ($httpCode !== 200) {
            $errorData = json_decode($response, true);
            if (json_last_error() === JSON_ERROR_NONE && isset($errorData['error'])) {
                $errorMessage = $errorData['error']['message'] ?? "HTTP Error $httpCode";
                if (isset($errorData['error']['type'])) {
                    $errorMessage .= ' (Type: ' . $errorData['error']['type'] . ')';
                }
                throw new Exception("Anthropic API Error: $errorMessage");
            } else {
                // Non-JSON error response or malformed JSON
                $errorMessage = "HTTP Error $httpCode";
                if (!empty($response)) {
                    $errorMessage .= ': ' . substr($response, 0, 200);
                }
                throw new Exception("Anthropic API Error: $errorMessage");
            }
        }
        
        // Validate JSON response
        $result = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Invalid JSON response from Anthropic API: ' . json_last_error_msg());
        }
        
        // Check for error field even in HTTP 200 responses
        if (isset($result['error'])) {
            $errorMsg = $result['error']['message'] ?? 'Unknown error';
            if (isset($result['error']['type'])) {
                $errorMsg .= ' (Type: ' . $result['error']['type'] . ')';
            }
            throw new Exception("Anthropic API Error: $errorMsg");
        }
        
        // Validate response structure
        if (!isset($result['content']) || !is_array($result['content'])) {
            throw new Exception('Invalid response from Anthropic API: missing or invalid content array');
        }
        
        if (empty($result['content'])) {
            throw new Exception('Invalid response from Anthropic API: content array is empty');
        }
        
        // Check stop_reason to handle edge cases
        if (isset($result['stop_reason'])) {
            $stopReason = $result['stop_reason'];
            switch ($stopReason) {
                case 'end_turn':
                    // Normal completion, continue processing
                    break;
                case 'max_tokens':
                    // Response was cut off, but we can still return what we got
                    // Log a warning but don't throw - partial response is better than nothing
                    break;
                case 'stop_sequence':
                    // Stopped due to stop sequence, continue processing
                    break;
                case 'tool_use':
                    throw new Exception('Anthropic API: Response contains tool use instead of text content. Tool use is not supported in this implementation.');
                case 'content_blocked':
                    throw new Exception('Anthropic API: Response was blocked due to content policy violations');
                default:
                    // Unknown stop reason, log but continue
                    break;
            }
        }
        
        // Process content array - look for text content blocks
        $textContent = '';
        foreach ($result['content'] as $contentBlock) {
            if (!is_array($contentBlock)) {
                continue;
            }
            
            $contentType = $contentBlock['type'] ?? '';
            
            if ($contentType === 'text') {
                if (isset($contentBlock['text'])) {
                    $textContent .= $contentBlock['text'];
                }
            } elseif ($contentType === 'tool_use') {
                throw new Exception('Anthropic API: Response contains tool use instead of text content. Tool use is not supported in this implementation.');
            } elseif ($contentType === 'tool_result') {
                // Tool results are not text content, skip
                continue;
            } elseif ($contentType === 'thinking') {
                // Thinking blocks are for reasoning, not final output - skip
                continue;
            } else {
                // Unknown content type, log but continue
                continue;
            }
        }
        
        // Validate we got text content
        if (empty($textContent)) {
            // Check if there were any content blocks at all
            if (empty($result['content'])) {
                throw new Exception('Invalid response from Anthropic API: no content blocks found');
            } else {
                $contentTypes = array_map(function($block) {
                    return isset($block['type']) ? $block['type'] : 'unknown';
                }, $result['content']);
                throw new Exception('Invalid response from Anthropic API: no text content found. Content types: ' . implode(', ', $contentTypes));
            }
        }
        
        // Handle null or empty text
        if ($textContent === null) {
            throw new Exception('Anthropic API returned null text. This may indicate an incomplete response or content filtering.');
        }
        
        if (!is_string($textContent)) {
            throw new Exception('Anthropic API returned non-string text. Expected string but got: ' . gettype($textContent));
        }
        
        return $textContent;
    }
    
    /**
     * Call Google Gemini API
     */
    private function callGemini($prompt, $maxTokens) {
        $apiKey = $this->config['api_key'] ?? '';
        $model = $this->config['model'] ?? 'gemini-1.5-pro';
        
        if (empty($apiKey)) {
            throw new Exception('Google Gemini API key is not configured');
        }
        
        // Validate prompt is not empty
        if (empty($prompt) || trim($prompt) === '') {
            throw new Exception('Prompt cannot be empty for Gemini API call');
        }
        
        // Remove 'models/' prefix if present (user might have included it)
        $model = str_replace('models/', '', $model);
        
        // Map model names to actual available models
        // Some models might not be available, so we'll try alternatives
        $modelMap = [
            'gemini-1.5-pro' => 'gemini-pro',  // Fallback to gemini-pro if 1.5-pro not available
            'gemini-1.5-flash' => 'gemini-pro', // Fallback to gemini-pro
        ];
        
        if (isset($modelMap[$model])) {
            // Try the requested model first, but have fallback ready
            $originalModel = $model;
        }
        
        // Prepare the text content
        $promptText = trim($prompt);
        if (empty($promptText)) {
            throw new Exception('Prompt cannot be empty for Gemini API call');
        }
        
        // Sanitize UTF-8 encoding - remove invalid characters
        $promptText = $this->sanitizeUtf8($promptText);
        
        $textContent = 'You are a helpful email assistant that analyzes emails and generates professional replies.' . "\n\n" . $promptText;
        
        // Ensure text content is not empty
        if (empty($textContent) || trim($textContent) === '') {
            throw new Exception('Text content cannot be empty for Gemini API call');
        }
        
        // Sanitize the final text content
        $textContent = $this->sanitizeUtf8($textContent);
        
        // Try v1beta API (most models use this)
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
        
        // Build the request data structure
        $data = [
            'contents' => [
                [
                    'parts' => [
                        [
                            'text' => $textContent
                        ]
                    ]
                ]
            ],
            'generationConfig' => [
                'maxOutputTokens' => (int)$maxTokens,
                'temperature' => 0.7
            ]
        ];
        
        // Validate data structure before encoding
        if (empty($data['contents']) || !is_array($data['contents']) || 
            empty($data['contents'][0]) || !is_array($data['contents'][0]) ||
            empty($data['contents'][0]['parts']) || !is_array($data['contents'][0]['parts']) ||
            empty($data['contents'][0]['parts'][0]) || !is_array($data['contents'][0]['parts'][0]) ||
            empty($data['contents'][0]['parts'][0]['text'])) {
            throw new Exception('Invalid data structure for Gemini API. Contents field is malformed.');
        }
        
        // Encode to JSON
        $jsonData = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($jsonData === false) {
            $jsonError = json_last_error_msg();
            throw new Exception('Failed to encode request data to JSON: ' . $jsonError);
        }
        
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonData);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json'
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new Exception("cURL Error: $error");
        }
        
        if ($httpCode !== 200) {
            $errorData = json_decode($response, true);
            if (json_last_error() === JSON_ERROR_NONE && isset($errorData['error'])) {
                $errorMessage = $errorData['error']['message'] ?? "HTTP Error $httpCode";
                if (isset($errorData['error']['status'])) {
                    $errorMessage .= ' (Status: ' . $errorData['error']['status'] . ')';
                }
                if (isset($errorData['error']['code'])) {
                    $errorMessage .= ' (Code: ' . $errorData['error']['code'] . ')';
                }
                
                // For INVALID_ARGUMENT errors, try v1 API as fallback
                if (isset($errorData['error']['status']) && $errorData['error']['status'] === 'INVALID_ARGUMENT' && 
                    strpos($url, 'v1beta') !== false) {
                    // Try v1 API instead
                    $urlV1 = "https://generativelanguage.googleapis.com/v1/models/{$model}:generateContent?key={$apiKey}";
                    
                    $ch = curl_init($urlV1);
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch, CURLOPT_POST, true);
                    curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonData);
                    curl_setopt($ch, CURLOPT_HTTPHEADER, [
                        'Content-Type: application/json'
                    ]);
                    
                    $response = curl_exec($ch);
                    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    $error = curl_error($ch);
                    curl_close($ch);
                    
                    if ($error) {
                        throw new Exception("cURL Error: $error");
                    }
                    
                    if ($httpCode === 200) {
                        // Success with v1 API, continue processing
                    } else {
                        // Still failed, throw original error
                        $errorData = json_decode($response, true);
                        if (json_last_error() === JSON_ERROR_NONE && isset($errorData['error'])) {
                            $errorMessage = $errorData['error']['message'] ?? "HTTP Error $httpCode";
                            if (isset($errorData['error']['status'])) {
                                $errorMessage .= ' (Status: ' . $errorData['error']['status'] . ')';
                            }
                            if (isset($errorData['error']['code'])) {
                                $errorMessage .= ' (Code: ' . $errorData['error']['code'] . ')';
                            }
                        } else {
                            $errorMessage = "HTTP Error $httpCode";
                            if (!empty($response)) {
                                $errorMessage .= ': ' . substr($response, 0, 200);
                            }
                        }
                        throw new Exception("Google Gemini API Error: $errorMessage");
                    }
                } else {
                    throw new Exception("Google Gemini API Error: $errorMessage");
                }
            } else {
                // Non-JSON error response or malformed JSON
                $errorMessage = "HTTP Error $httpCode";
                if (!empty($response)) {
                    $errorMessage .= ': ' . substr($response, 0, 200);
                }
                throw new Exception("Google Gemini API Error: $errorMessage");
            }
        }
        
        // Validate JSON response
        $result = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Invalid JSON response from Google Gemini API: ' . json_last_error_msg());
        }
        
        // Check for errors in response (even with HTTP 200)
        if (isset($result['error'])) {
            $errorMsg = $result['error']['message'] ?? 'Unknown error';
            if (isset($result['error']['status'])) {
                $errorMsg .= ' (Status: ' . $result['error']['status'] . ')';
            }
            if (isset($result['error']['code'])) {
                $errorMsg .= ' (Code: ' . $result['error']['code'] . ')';
            }
            throw new Exception("Google Gemini API Error: $errorMsg");
        }
        
        // Check for promptFeedback (indicates if prompt was blocked)
        if (isset($result['promptFeedback'])) {
            $promptFeedback = $result['promptFeedback'];
            if (isset($promptFeedback['blockReason'])) {
                $blockReason = $promptFeedback['blockReason'];
                $safetyRatings = isset($promptFeedback['safetyRatings']) ? $promptFeedback['safetyRatings'] : [];
                $errorMsg = "Prompt was blocked by Gemini API. Reason: $blockReason";
                if (!empty($safetyRatings)) {
                    $errorMsg .= ' (Safety ratings: ' . json_encode($safetyRatings) . ')';
                }
                throw new Exception("Google Gemini API Error: $errorMsg");
            }
        }
        
        // Check if we have candidates
        if (!isset($result['candidates']) || !is_array($result['candidates'])) {
            throw new Exception('Invalid response from Google Gemini API: missing or invalid candidates array');
        }
        
        if (empty($result['candidates'])) {
            throw new Exception('Invalid response from Google Gemini API: candidates array is empty');
        }
        
        $candidate = $result['candidates'][0];
        
        // Validate candidate structure
        if (!is_array($candidate)) {
            throw new Exception('Invalid response from Google Gemini API: candidate is not an array');
        }
        
        // Check for finish reason to handle edge cases
        if (isset($candidate['finishReason'])) {
            $finishReason = $candidate['finishReason'];
            switch ($finishReason) {
                case 'STOP':
                    // Normal completion, continue processing
                    break;
                case 'MAX_TOKENS':
                    // Response was cut off, but we can still return what we got
                    // Log a warning but don't throw - partial response is better than nothing
                    break;
                case 'SAFETY':
                    throw new Exception('Google Gemini API: Response was blocked due to safety filters');
                case 'RECITATION':
                    throw new Exception('Google Gemini API: Response was blocked due to recitation detection');
                case 'OTHER':
                    // Unknown finish reason, but continue to check content
                    break;
                default:
                    // Unknown finish reason, log but continue
                    break;
            }
        }
        
        // Check for safety ratings in candidate
        if (isset($candidate['safetyRatings']) && is_array($candidate['safetyRatings'])) {
            foreach ($candidate['safetyRatings'] as $rating) {
                if (isset($rating['probability']) && 
                    ($rating['probability'] === 'HIGH' || $rating['probability'] === 'MEDIUM')) {
                    $category = $rating['category'] ?? 'UNKNOWN';
                    throw new Exception("Google Gemini API: Response blocked due to safety rating. Category: $category, Probability: " . $rating['probability']);
                }
            }
        }
        
        // Validate content structure
        if (!isset($candidate['content']) || !is_array($candidate['content'])) {
            throw new Exception('Invalid response from Google Gemini API: missing or invalid content object');
        }
        
        if (!isset($candidate['content']['parts']) || !is_array($candidate['content']['parts'])) {
            throw new Exception('Invalid response from Google Gemini API: missing or invalid parts array in content');
        }
        
        if (empty($candidate['content']['parts'])) {
            throw new Exception('Invalid response from Google Gemini API: parts array is empty');
        }
        
        $part = $candidate['content']['parts'][0];
        
        // Validate part structure
        if (!is_array($part)) {
            throw new Exception('Invalid response from Google Gemini API: part is not an array');
        }
        
        // Check for text in part
        if (isset($part['text'])) {
            $text = $part['text'];
            if ($text === null) {
                throw new Exception('Google Gemini API returned null text. This may indicate an incomplete response or content filtering.');
            }
            if (!is_string($text)) {
                throw new Exception('Google Gemini API returned non-string text. Expected string but got: ' . gettype($text));
            }
            return $text;
        }
        
        // Check for function call (not supported in this implementation)
        if (isset($part['functionCall'])) {
            throw new Exception('Google Gemini API returned a function call instead of text content. Function calling is not supported in this implementation.');
        }
        
        // Check for other part types (e.g., inlineData, fileData)
        if (isset($part['inlineData']) || isset($part['fileData'])) {
            throw new Exception('Google Gemini API returned non-text content (image/file data). Only text responses are supported in this implementation.');
        }
        
        // If we get here, the response structure is unexpected
        $debugInfo = json_encode($result, JSON_PRETTY_PRINT);
        $debugInfo = substr($debugInfo, 0, 500); // Limit debug info length
        throw new Exception('Invalid response from Google Gemini API. Expected text in candidates[0].content.parts[0].text but structure is: ' . $debugInfo);
    }
    
    /**
     * Call xAI Grok API
     */
    private function callGrok($prompt, $maxTokens) {
        $apiKey = $this->config['api_key'] ?? '';
        $model = $this->config['model'] ?? 'grok-4';
        $baseUrl = $this->config['base_url'] ?? 'https://api.x.ai/v1';
        
        if (empty($apiKey)) {
            throw new Exception('xAI Grok API key is not configured');
        }
        
        // Validate prompt is not empty
        if (empty($prompt) || trim($prompt) === '') {
            throw new Exception('Prompt cannot be empty for Grok API call');
        }
        
        $url = $baseUrl . '/responses';
        
        // Grok API uses 'input' instead of 'messages'
        $data = [
            'model' => $model,
            'input' => [
                [
                    'role' => 'system',
                    'content' => 'You are a helpful email assistant that analyzes emails and generates professional replies.'
                ],
                [
                    'role' => 'user',
                    'content' => $prompt
                ]
            ],
            'max_tokens' => $maxTokens,
            'temperature' => 0.7
        ];
        
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new Exception("cURL Error: $error");
        }
        
        if ($httpCode !== 200) {
            $errorData = json_decode($response, true);
            if (json_last_error() === JSON_ERROR_NONE && isset($errorData['error'])) {
                $errorMessage = $errorData['error']['message'] ?? "HTTP Error $httpCode";
                if (isset($errorData['error']['type'])) {
                    $errorMessage .= ' (Type: ' . $errorData['error']['type'] . ')';
                }
                if (isset($errorData['error']['code'])) {
                    $errorMessage .= ' (Code: ' . $errorData['error']['code'] . ')';
                }
                throw new Exception("xAI Grok API Error: $errorMessage");
            } else {
                // Non-JSON error response or malformed JSON
                $errorMessage = "HTTP Error $httpCode";
                if (!empty($response)) {
                    $errorMessage .= ': ' . substr($response, 0, 200);
                }
                throw new Exception("xAI Grok API Error: $errorMessage");
            }
        }
        
        // Validate JSON response
        $result = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Invalid JSON response from xAI Grok API: ' . json_last_error_msg());
        }
        
        // Check for error field even in HTTP 200 responses
        if (isset($result['error'])) {
            $errorMsg = $result['error']['message'] ?? 'Unknown error';
            if (isset($result['error']['type'])) {
                $errorMsg .= ' (Type: ' . $result['error']['type'] . ')';
            }
            if (isset($result['error']['code'])) {
                $errorMsg .= ' (Code: ' . $result['error']['code'] . ')';
            }
            throw new Exception("xAI Grok API Error: $errorMsg");
        }
        
        // Grok API response structure - check for 'output' or 'content' field
        // The response might have different structures, so we'll check multiple possibilities
        $content = null;
        
        // Check for 'output' field (common in Grok responses)
        if (isset($result['output']) && is_string($result['output'])) {
            $content = $result['output'];
        } elseif (isset($result['output']) && is_array($result['output'])) {
            // If output is an array, look for text content
            if (isset($result['output']['text'])) {
                $content = $result['output']['text'];
            } elseif (isset($result['output']['content'])) {
                $content = $result['output']['content'];
            } elseif (isset($result['output'][0]) && is_string($result['output'][0])) {
                $content = $result['output'][0];
            }
        }
        
        // Check for 'content' field
        if ($content === null && isset($result['content'])) {
            if (is_string($result['content'])) {
                $content = $result['content'];
            } elseif (is_array($result['content']) && isset($result['content']['text'])) {
                $content = $result['content']['text'];
            } elseif (is_array($result['content']) && isset($result['content'][0])) {
                $contentItem = $result['content'][0];
                if (is_string($contentItem)) {
                    $content = $contentItem;
                } elseif (is_array($contentItem) && isset($contentItem['text'])) {
                    $content = $contentItem['text'];
                } elseif (is_array($contentItem) && isset($contentItem['content'])) {
                    $content = $contentItem['content'];
                }
            }
        }
        
        // Check for OpenAI-compatible structure (choices array)
        if ($content === null && isset($result['choices']) && is_array($result['choices']) && !empty($result['choices'])) {
            $choice = $result['choices'][0];
            if (isset($choice['message']['content'])) {
                $content = $choice['message']['content'];
            } elseif (isset($choice['text'])) {
                $content = $choice['text'];
            }
        }
        
        // Validate we got content
        if ($content === null) {
            $debugInfo = json_encode($result, JSON_PRETTY_PRINT);
            $debugInfo = substr($debugInfo, 0, 500); // Limit debug info length
            throw new Exception('Invalid response from xAI Grok API: could not find content in response. Response structure: ' . $debugInfo);
        }
        
        // Validate content type
        if (!is_string($content)) {
            throw new Exception('xAI Grok API returned non-string content. Expected string but got: ' . gettype($content));
        }
        
        return $content;
    }
    
    /**
     * Sanitize UTF-8 string to remove invalid characters
     */
    private function sanitizeUtf8($text) {
        if (empty($text) || !is_string($text)) {
            return $text;
        }
        
        // First, try to fix encoding using mb_convert_encoding
        if (function_exists('mb_convert_encoding')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }
        
        // Use iconv to remove invalid characters (more reliable)
        if (function_exists('iconv')) {
            $text = @iconv('UTF-8', 'UTF-8//IGNORE//TRANSLIT', $text);
            if ($text === false) {
                // If iconv fails, try without TRANSLIT
                $text = @iconv('UTF-8', 'UTF-8//IGNORE', $text);
            }
        }
        
        // Remove any remaining invalid UTF-8 sequences
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
        
        // Remove any invalid UTF-8 bytes that might remain
        $text = filter_var($text, FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW | FILTER_FLAG_STRIP_HIGH);
        
        // Final validation - ensure it's valid UTF-8
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }
        
        return $text;
    }
}
?>


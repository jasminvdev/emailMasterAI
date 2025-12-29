# EmailMasterAI - Developer Documentation

## Table of Contents
1. [Project Overview](#project-overview)
2. [Project Structure](#project-structure)
3. [Core Components](#core-components)
4. [API Endpoints](#api-endpoints)
5. [Frontend Architecture](#frontend-architecture)
6. [Configuration](#configuration)
7. [How to Modify](#how-to-modify)
8. [Adding New Features](#adding-new-features)
9. [Troubleshooting](#troubleshooting)

---

## Project Overview

EmailMasterAI is a PHP-based email management system that uses AI to analyze emails, generate replies, and send new emails. The system supports multiple AI providers (OpenAI, DeepSeek, Anthropic, Google Gemini, xAI Grok) and handles email operations via IMAP (reading) and SMTP (sending).

**Technology Stack:**
- **Backend:** PHP 8.3+
- **Frontend:** HTML5, CSS3, Vanilla JavaScript
- **Email:** IMAP (reading), SMTP (sending)
- **AI:** OpenAI, DeepSeek, Anthropic Claude, Google Gemini, xAI Grok
- **Server:** Nginx with PHP-FPM

---

## Project Structure

```
emailMasterAi/
├── api/                    # API endpoints (RESTful)
│   ├── analyze_emails.php  # Analyze emails using AI
│   ├── generate_email.php  # Generate new email content
│   ├── generate_reply.php  # Generate email reply
│   ├── get_saved_email.php # Get single saved email
│   ├── get_saved_emails.php # List all saved emails
│   ├── load_emails.php     # Start background email loading
│   ├── load_emails_worker.php # Background worker for loading emails
│   ├── load_emails_status.php # Check email loading status
│   ├── send_email.php      # Send new email
│   └── send_reply.php      # Send email reply
│
├── includes/               # Core PHP classes
│   ├── AIService.php       # AI API integration (OpenAI, DeepSeek, Anthropic, Gemini, Grok)
│   ├── EmailReader.php     # IMAP email reading
│   ├── EmailSender.php     # SMTP email sending
│   └── MimeDecoder.php     # MIME header decoding
│
├── assets/                 # Frontend assets
│   ├── css/
│   │   └── style.css       # Application styles
│   └── js/
│       └── app.js          # Main JavaScript application logic
│
├── emails/                 # Saved email storage (JSON files)
│   └── email_*.json        # Individual email files
│
├── config.php              # Main configuration file
├── index.html              # Main UI
├── test_setup.php         # Setup verification script
└── load_email.php         # Debug script for single email
```

---

## Core Components

### 1. Configuration (`config.php`)

**Purpose:** Central configuration file containing all system settings.

**Key Constants:**
- `IMAP_*` - Email reading configuration (IMAP server settings)
- `SMTP_*` - Email sending configuration (SMTP server settings)
- `AI_*` - AI provider configuration (API keys, models)
- `DB_*` - Database configuration (optional)
- `MAX_EMAILS_TO_READ` - Limit for email processing
- `DEFAULT_DAYS_BACK` - Default email date range

**How to Modify:**
- Edit directly in `config.php`
- All changes require server restart (if using PHP-FPM)
- Never commit `config.php` to version control (contains sensitive data)

---

### 2. AI Service (`includes/AIService.php`)

**Purpose:** Handles all AI API integrations.

**Supported Providers:**
- OpenAI (GPT models)
- DeepSeek (OpenAI-compatible)
- Anthropic (Claude models)
- Google Gemini
- xAI Grok

**Key Methods:**
- `generateResponse($prompt, $maxTokens)` - Main method to get AI response
- `callOpenAI($prompt, $maxTokens)` - OpenAI/DeepSeek API call (OpenAI-compatible)
- `callAnthropic($prompt, $maxTokens)` - Anthropic API call
- `callGemini($prompt, $maxTokens)` - Gemini/Google API call
- `callGrok($prompt, $maxTokens)` - xAI Grok API call
- `sanitizeUtf8($text)` - UTF-8 encoding sanitization

**How to Modify:**
- To add a new AI provider:
  1. Add provider case in `generateResponse()` switch statement
  2. Create new `call[Provider]()` method with proper error handling
  3. Implement JSON validation and response parsing
  4. Handle edge cases (null content, errors, etc.)
  5. Update `config.php` with provider constants
  6. Test with `test_setup.php`

**Provider Aliases:**
- `'openai'` and `'deepseek'` both use `callOpenAI()` (OpenAI-compatible)
- `'gemini'` and `'google'` both use `callGemini()`
- `'grok'` and `'xai'` both use `callGrok()`

**Example - Adding a new provider:**
```php
// In generateResponse() switch statement:
case 'newprovider':
    return $this->callNewProvider($prompt, $maxTokens);

// New method implementation:
private function callNewProvider($prompt, $maxTokens) {
    $apiKey = $this->config['api_key'] ?? '';
    $model = $this->config['model'] ?? 'default-model';
    $baseUrl = $this->config['base_url'] ?? 'https://api.newprovider.com/v1';
    
    if (empty($apiKey)) {
        throw new Exception('NewProvider API key is not configured');
    }
    
    // Validate prompt
    if (empty($prompt) || trim($prompt) === '') {
        throw new Exception('Prompt cannot be empty');
    }
    
    // Make API call
    $url = $baseUrl . '/endpoint';
    $data = [/* request data */];
    
    $ch = curl_init($url);
    // ... curl setup ...
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    // Error handling
    if ($httpCode !== 200) {
        // Handle errors
    }
    
    // Validate JSON
    $result = json_decode($response, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('Invalid JSON response');
    }
    
    // Parse response and return content
    // ... response parsing ...
    
    return $content;
}
```

---

### 3. Email Reader (`includes/EmailReader.php`)

**Purpose:** Reads emails from IMAP server.

**Key Methods:**
- `getEmails($daysBack, $limit)` - Fetch emails from IMAP
- `getEmailDetails($messageId)` - Get single email details
- `getEmailBody($messageId)` - Extract email body (HTML/plain text)
- `decodeMimeHeader($header)` - Decode MIME-encoded headers
- `processMultipart()` - Handle multipart email structures

**How to Modify:**
- To change email filtering: Modify `getEmails()` method
- To change body extraction: Modify `getEmailBody()` and `processMultipart()`
- To add new email fields: Update `getEmailDetails()` return array

---

### 4. Email Sender (`includes/EmailSender.php`)

**Purpose:** Sends emails via SMTP.

**Key Methods:**
- `sendEmail($to, $subject, $body, $isHTML, $cc, $bcc)` - Main send method
- `sendWithPHPMailer()` - Send using PHPMailer (if available)
- `sendWithSMTP()` - Send using custom SMTP implementation
- `sendWithMail()` - Fallback using PHP mail() function

**How to Modify:**
- To change SMTP settings: Update `config.php`
- To add email attachments: Extend `sendEmail()` method
- To change email format: Modify body construction in send methods

---

### 5. MIME Decoder (`includes/MimeDecoder.php`)

**Purpose:** Decodes MIME-encoded email headers and content.

**Key Methods:**
- `decode($header)` - Decode MIME header (subject, from, etc.)
- `decodeEmail($emailData)` - Decode entire email data array

**How to Modify:**
- Usually no modifications needed
- If encoding issues occur, check `mb_convert_encoding()` and `iconv()` usage

---

## API Endpoints

All API endpoints are in the `api/` directory and follow RESTful conventions.

### Email Loading

**`load_emails.php`** (POST)
- Starts background process to load emails
- Parameters: `daysBack` (number)
- Returns: `{success: true, message: "...", running: true}`
- **How to modify:** Change `MAX_EMAILS_TO_READ` limit or add filtering

**`load_emails_worker.php`** (Background Process)
- Worker script that actually loads emails
- Runs in background using `nohup`
- Updates status file with progress
- **How to modify:** Change email saving logic or add preprocessing

**`load_emails_status.php`** (GET)
- Returns current loading status
- Returns: `{success: true, running: false, status: "...", progress: 0}`
- **How to modify:** Add more status fields or change polling interval

### Email Retrieval

**`get_saved_emails.php`** (GET)
- Lists all saved emails
- Returns: `{success: true, emails: [...], count: 0}`
- **How to modify:** Add filtering, sorting, or pagination

**`get_saved_email.php`** (POST)
- Gets single email by filename
- Parameters: `filename` (string)
- Returns: `{success: true, email: {...}}`
- **How to modify:** Add caching or additional fields

### Email Analysis

**`analyze_emails.php`** (POST)
- Analyzes emails using AI
- Parameters: `prompt` (required), `emailFilename` (optional), `daysBack` (optional)
- Returns: `{success: true, data: "...", emailsCount: 0}`
- **How to modify:**
  - Change prompt structure in line 251
  - Modify email data preparation (lines 194-226)
  - Adjust token limits or email size limits

### Email Generation

**`generate_reply.php`** (POST)
- Generates email reply using AI
- Parameters: `emailFilename`, `prompt`
- Returns: `{success: true, data: {reply: "...", to: "...", subject: "..."}}`
- **How to modify:** Change AI prompt (line 30) or response parsing

**`generate_email.php`** (POST)
- Generates new email content
- Parameters: `prompt`
- Returns: `{success: true, data: {subject: "...", body: "..."}}`
- **How to modify:** Change AI prompt or subject extraction logic

### Email Sending

**`send_reply.php`** (POST)
- Sends email reply
- Parameters: `originalEmail`, `subject`, `reply`
- Returns: `{success: true, message: "..."}`
- **How to modify:** Add attachments or change recipient logic

**`send_email.php`** (POST)
- Sends new email
- Parameters: `to`, `cc`, `bcc`, `subject`, `body`
- Returns: `{success: true, message: "..."}`
- **How to modify:** Add validation, attachments, or templates

---

## Frontend Architecture

### Main HTML (`index.html`)

**Structure:**
- Tab-based interface
- Four main tabs: Load Emails, Read & Analyze, Reply to Emails, Send Email
- Each tab has its own form and result area

**How to Modify:**
- Add new tab: Add button in `.tabs` div and content in `.tab-content` div
- Change UI: Modify HTML structure and add corresponding CSS
- Add new fields: Add form groups with proper IDs

### JavaScript (`assets/js/app.js`)

**Key Functions:**

**Tab Management:**
- Tab switching handled by event listeners
- Auto-loads data when tabs are opened

**Email Loading:**
- `loadEmails()` - Starts background email loading
- `startLoadEmailsPolling()` - Polls for loading status
- `refreshLoadedEmailsList()` - Refreshes email list display
- `viewEmail(filename)` - Opens email in modal

**Email Analysis:**
- `analyzeEmails()` - Sends analysis request
- `loadSavedEmailsForAnalysis()` - Populates analysis dropdown
- `onEmailSelectionChange()` - Handles email selection
- `formatResult(text)` - Formats AI response with clickable links
- `openEmailFromAnalysis(emailIndex)` - Opens email from analysis result

**Email Reply:**
- `loadSavedEmailsForReply()` - Loads emails for reply dropdown
- `loadEmailDetails()` - Loads selected email details
- `generateReply()` - Generates reply using AI
- `sendReply()` - Sends the reply
- `replyToEmail(filename)` - Switches to reply tab with email selected

**Email Sending:**
- `generateNewEmail()` - Generates new email content
- `sendNewEmail()` - Sends new email

**How to Modify:**
- Add new feature: Create new function and wire it to UI
- Change API calls: Update fetch URLs and request bodies
- Modify UI behavior: Update event handlers or DOM manipulation

### CSS (`assets/css/style.css`)

**Structure:**
- Responsive design
- Card-based layout
- Status message styling
- Tab navigation styling

**How to Modify:**
- Change colors: Update CSS variables or color values
- Modify layout: Update flexbox/grid properties
- Add animations: Add CSS transitions or keyframes

---

## Configuration

### Environment Setup

**Required PHP Extensions:**
- `php-imap` - For IMAP email reading
- `php-curl` - For API calls
- `php-mbstring` - For UTF-8 handling
- `php-iconv` - For character encoding
- `php-json` - For JSON processing

**Install extensions:**
```bash
sudo apt-get install php8.3-imap php8.3-curl php8.3-mbstring php8.3-iconv
sudo phpenmod -v 8.3 imap curl mbstring iconv
sudo systemctl restart php8.3-fpm
```

**Nginx Configuration:**
- Increase timeouts for long-running operations
- Set `fastcgi_read_timeout 300;`
- Set `fastcgi_send_timeout 300;`

**PHP Configuration:**
- Increase `max_execution_time` in `php.ini`
- Increase `max_input_time`
- Increase `post_max_size` and `upload_max_filesize` if needed

---

## How to Modify

### Adding a New AI Provider

1. **Update `config.php`:**
   ```php
   define('AI_PROVIDER', 'newprovider');
   define('AI_API_KEY', 'your-api-key');
   define('AI_MODEL', 'model-name');
   ```

2. **Add provider in `AIService.php`:**
   ```php
   case 'newprovider':
       return $this->callNewProvider($prompt, $maxTokens);
   ```

3. **Implement `callNewProvider()` method:**
   ```php
   private function callNewProvider($prompt, $maxTokens) {
       // API call implementation
       // Return response text
   }
   ```

4. **Test with `test_setup.php`**

### Adding Email Attachments

1. **Modify `EmailSender.php`:**
   - Add `$attachments` parameter to `sendEmail()`
   - Implement attachment handling in `sendWithPHPMailer()` or `sendWithSMTP()`

2. **Update API endpoints:**
   - `send_reply.php` - Accept attachment files
   - `send_email.php` - Accept attachment files

3. **Update frontend:**
   - Add file input in `index.html`
   - Handle file upload in `app.js`

### Adding Database Support

1. **Create database schema:**
   ```sql
   CREATE TABLE emails (
       id INT PRIMARY KEY AUTO_INCREMENT,
       email_id VARCHAR(255),
       from_email VARCHAR(255),
       subject TEXT,
       body TEXT,
       date DATETIME,
       created_at TIMESTAMP
   );
   ```

2. **Create database class:**
   - Add `includes/Database.php`
   - Implement connection and query methods

3. **Update email loading:**
   - Save to database in `load_emails_worker.php`
   - Read from database in `get_saved_emails.php`

### Customizing Email Analysis

1. **Modify prompt structure in `analyze_emails.php`:**
   ```php
   $aiPrompt = "Custom instruction: {$prompt}\n\n{$emailData}";
   ```

2. **Change email data format:**
   - Modify email text construction (lines 194-226)
   - Add or remove email fields

3. **Adjust token limits:**
   - Change `$maxTotalSize` variable
   - Modify `MAX_BODY_SIZE_FOR_AI` constant

---

## Adding New Features

### Example: Adding Email Search

1. **Create API endpoint (`api/search_emails.php`):**
   ```php
   <?php
   header('Content-Type: application/json');
   require_once '../config.php';
   
   $data = json_decode(file_get_contents('php://input'), true);
   $query = $data['query'] ?? '';
   
   // Search logic here
   echo json_encode(['success' => true, 'emails' => $results]);
   ?>
   ```

2. **Add UI in `index.html`:**
   ```html
   <div class="form-group">
       <input type="text" id="searchQuery" placeholder="Search emails...">
       <button onclick="searchEmails()">Search</button>
   </div>
   ```

3. **Add JavaScript function in `app.js`:**
   ```javascript
   async function searchEmails() {
       const query = document.getElementById('searchQuery').value;
       const response = await fetch('api/search_emails.php', {
           method: 'POST',
           headers: {'Content-Type': 'application/json'},
           body: JSON.stringify({query: query})
       });
       // Handle response
   }
   ```

---

## Troubleshooting

### Common Issues

**1. IMAP Connection Failed**
- Check `IMAP_HOST`, `IMAP_PORT`, `IMAP_USERNAME`, `IMAP_PASSWORD` in `config.php`
- Verify `php-imap` extension is installed
- Check firewall settings

**2. SMTP Sending Failed**
- Verify SMTP credentials
- Check if "Less secure app access" is enabled (Gmail)
- Use App Password instead of regular password
- Check port and encryption settings

**3. AI API Errors**
- Verify API key is correct in `config.php`
- Check API quota/limits (especially for free tiers like Gemini)
- Verify model name is correct for the provider
- Check `AI_BASE_URL` is correct (for DeepSeek, Grok, or custom endpoints)
- Verify provider name matches supported providers
- Check internet connectivity
- Review API response structure if errors persist

**4. UTF-8 Encoding Errors**
- Ensure `mbstring` and `iconv` extensions are installed
- Check `sanitizeUtf8()` function is working
- Verify database charset is UTF-8

**5. Background Process Not Working**
- Check file permissions on `emails/` directory
- Verify `nohup` command is available
- Check PHP `exec()` function is not disabled
- Review error logs

### Debug Mode

Enable debug mode in `config.php`:
```php
define('DEBUG_MODE', true);
```

Check error logs:
```bash
tail -f /var/log/nginx/error.log
tail -f /var/log/php8.3-fpm.log
```

### Testing

Use `test_setup.php` to verify:
- PHP extensions
- IMAP connection
- Database connection
- AI API connection

Access: `http://your-domain/emailMasterAi/test_setup.php`

---

## Best Practices

1. **Security:**
   - Never commit `config.php` to version control
   - Use environment variables for sensitive data
   - Sanitize all user inputs
   - Use prepared statements for database queries

2. **Performance:**
   - Use background processes for long operations
   - Implement caching for frequently accessed data
   - Limit email body size for AI processing
   - Use pagination for large email lists

3. **Code Quality:**
   - Follow PSR coding standards
   - Add error handling to all API endpoints
   - Use meaningful variable and function names
   - Add comments for complex logic

4. **Maintenance:**
   - Keep dependencies updated
   - Regularly check error logs
   - Monitor API usage and quotas
   - Backup email data regularly

---

## Version History

- **v2.0** - Added support for DeepSeek and xAI Grok
  - DeepSeek integration (OpenAI-compatible)
  - xAI Grok integration
  - Enhanced error handling for all providers
  - Improved response validation
  - Better edge case handling

- **v1.0** - Initial release with basic email reading, analysis, and reply functionality
  - Background email loading with progress tracking
  - Support for OpenAI, Anthropic, and Google Gemini
  - HTML email rendering
  - MIME decoding
  - UTF-8 sanitization

---

## Support

For issues or questions:
1. Check this documentation
2. Review error logs
3. Test with `test_setup.php`
4. Check API provider documentation

---

**Last Updated:** December 2024

**Supported AI Providers:**
- ✅ OpenAI (GPT models) - `/chat/completions` endpoint
- ✅ DeepSeek (OpenAI-compatible) - Uses OpenAI implementation
- ✅ Anthropic (Claude models) - `/v1/messages` endpoint
- ✅ Google Gemini - `/v1beta/models/:generateContent` endpoint
- ✅ xAI Grok - `/v1/responses` endpoint


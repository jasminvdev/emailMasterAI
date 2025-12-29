// Tab switching functionality
document.addEventListener('DOMContentLoaded', function() {
    const tabButtons = document.querySelectorAll('.tab-btn');
    const tabContents = document.querySelectorAll('.tab-content');

    tabButtons.forEach(button => {
        button.addEventListener('click', () => {
            const targetTab = button.getAttribute('data-tab');
            
            // Remove active class from all tabs and contents
            tabButtons.forEach(btn => btn.classList.remove('active'));
            tabContents.forEach(content => content.classList.remove('active'));
            
            // Add active class to clicked tab and corresponding content
            button.classList.add('active');
            document.getElementById(targetTab).classList.add('active');
            
            // Load saved emails when Reply tab is opened
            if (targetTab === 'reply') {
                loadSavedEmailsForReply();
            }
            // Load saved emails when Read & Analyze tab is opened
            if (targetTab === 'read') {
                loadSavedEmailsForAnalysis();
            }
            // Clear send email form when Send Email tab is opened
            if (targetTab === 'send') {
                clearSendEmailForm();
            }
        });
    });
    
    // Load saved emails list on page load
    refreshLoadedEmailsList();
    
    // Check if email loading is already in progress
    checkLoadEmailsStatus();
    
    // Also load if Reply tab is already active on page load
    if (document.getElementById('reply').classList.contains('active')) {
        loadSavedEmailsForReply();
    }
    
    // Also load if Read & Analyze tab is already active on page load
    if (document.getElementById('read').classList.contains('active')) {
        loadSavedEmailsForAnalysis();
    }
});

// Check if email loading is already in progress on page load
async function checkLoadEmailsStatus() {
    try {
        const response = await fetch('api/load_emails_status.php');
        const result = await response.json();
        
        if (result.success && result.running) {
            // Resume polling if process is running
            startLoadEmailsPolling();
        }
    } catch (error) {
        // Ignore errors on page load
    }
}

// Load emails from IMAP and save to files (background process)
let loadEmailsPollInterval = null;

async function loadEmails() {
    const daysBack = document.getElementById('loadDaysBack').value;
    
    if (!daysBack || daysBack < 1) {
        showStatus('loadStatus', 'error', 'Please enter a valid number of days');
        return;
    }
    
    // Check if already running
    try {
        const statusResponse = await fetch('api/load_emails_status.php');
        const statusResult = await statusResponse.json();
        
        if (statusResult.running) {
            showStatus('loadStatus', 'warning', 'Email loading process is already running. Please wait for it to complete.');
            startLoadEmailsPolling();
            return;
        }
    } catch (error) {
        // Continue anyway
    }
    
    showStatus('loadStatus', 'info', 'Starting email loading process in background...');
    document.getElementById('loadedEmailsList').classList.remove('show');
    
    // Disable button
    const loadButton = document.querySelector('button[onclick="loadEmails()"]');
    const originalText = loadButton.textContent;
    loadButton.disabled = true;
    loadButton.textContent = 'Loading...';
    
    try {
        const response = await fetch('api/load_emails.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                daysBack: parseInt(daysBack)
            })
        });
        
        const result = await response.json();
        
        if (result.success) {
            // Start polling for status
            startLoadEmailsPolling();
        } else {
            loadButton.disabled = false;
            loadButton.textContent = originalText;
            if (result.running) {
                showStatus('loadStatus', 'warning', result.message || 'Email loading process is already running.');
                startLoadEmailsPolling();
            } else {
                showStatus('loadStatus', 'error', result.message || 'Failed to start email loading');
            }
        }
    } catch (error) {
        loadButton.disabled = false;
        loadButton.textContent = originalText;
        showStatus('loadStatus', 'error', 'Error: ' + error.message);
    }
}

// Poll for email loading status
function startLoadEmailsPolling() {
    // Clear any existing polling
    if (loadEmailsPollInterval) {
        clearInterval(loadEmailsPollInterval);
    }
    
    const loadButton = document.querySelector('button[onclick="loadEmails()"]');
    const originalText = loadButton.textContent;
    loadButton.disabled = true;
    loadButton.textContent = 'Loading...';
    
    // Poll every 2 seconds
    loadEmailsPollInterval = setInterval(async () => {
        try {
            const response = await fetch('api/load_emails_status.php');
            const result = await response.json();
            
            if (result.success) {
                if (result.running) {
                    // Update status with progress
                    const progress = result.progress || 0;
                    const message = result.message || 'Loading emails...';
                    const processed = result.processed || 0;
                    const total = result.total || 0;
                    
                    showStatus('loadStatus', 'info', 
                        `${message} (${processed}/${total} emails) - ${progress}% complete`);
                    
                    // Update button text
                    loadButton.textContent = `Loading... ${progress}%`;
                    
                    // Show and update progress bar
                    const progressDiv = document.getElementById('loadProgress');
                    const progressBar = document.getElementById('loadProgressBar');
                    const progressText = document.getElementById('loadProgressText');
                    
                    if (progressDiv) {
                        progressDiv.style.display = 'block';
                        if (progressBar) progressBar.style.width = progress + '%';
                        if (progressText) progressText.textContent = progress + '%';
                    }
                } else {
                    // Hide progress bar
                    const progressDiv = document.getElementById('loadProgress');
                    if (progressDiv) {
                        progressDiv.style.display = 'none';
                    }
                    // Process completed or stopped
                    clearInterval(loadEmailsPollInterval);
                    loadEmailsPollInterval = null;
                    loadButton.disabled = false;
                    loadButton.textContent = originalText;
                    
                    if (result.status === 'completed') {
                        const saved = result.saved || 0;
                        showStatus('loadStatus', 'success', 
                            `Successfully loaded and saved ${saved} emails!`);
                        refreshLoadedEmailsList();
                    } else if (result.status === 'error') {
                        showStatus('loadStatus', 'error', result.message || 'Error loading emails');
                    } else {
                        showStatus('loadStatus', 'info', 'Email loading process stopped');
                    }
                }
            }
        } catch (error) {
            console.error('Error polling status:', error);
        }
    }, 2000); // Poll every 2 seconds
}

// Refresh the list of loaded emails
async function refreshLoadedEmailsList() {
    try {
        const response = await fetch('api/get_saved_emails.php');
        const result = await response.json();
        
        const listDiv = document.getElementById('loadedEmailsList');
        
        if (result.success && result.count > 0) {
            let html = '<h3>Loaded Emails (' + result.count + ')</h3><div style="max-height: 400px; overflow-y: auto;">';
            
            result.emails.forEach((email, index) => {
                html += '<div style="padding: 10px; margin: 5px 0; background: #f8f9fa; border-radius: 4px; border-left: 3px solid #667eea;">';
                html += '<strong>' + (email.subject || '(No Subject)') + '</strong><br>';
                html += '<small style="color: #666;">From: ' + (email.from || 'Unknown') + ' | Date: ' + (email.date || 'Unknown') + '</small><br>';
                html += '<button class="btn btn-secondary" style="margin-top: 5px; padding: 5px 15px; font-size: 14px;" onclick="viewEmail(\'' + 
                        encodeURIComponent(email.filename) + '\')">View</button>';
                html += '</div>';
            });
            
            html += '</div>';
            listDiv.innerHTML = html;
            listDiv.classList.add('show');
        } else {
            listDiv.innerHTML = '<p style="color: #666; font-style: italic;">No emails loaded yet. Click "Load Emails" to start.</p>';
            listDiv.classList.remove('show');
        }
    } catch (error) {
        console.error('Error loading emails list:', error);
    }
}

// View a specific saved email
async function viewEmail(filename) {
    try {
        const response = await fetch('api/get_saved_email.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                filename: decodeURIComponent(filename)
            })
        });
        
        const result = await response.json();
        
        if (result.success && result.email) {
            const email = result.email;
            const isHtml = email.is_html || false;
            
            // Create a modal or display area for the email
            const modal = document.createElement('div');
            modal.style.cssText = 'position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.7); z-index: 1000; display: flex; align-items: center; justify-content: center;';
            
            // Prepare email body content
            let emailBodyContent = '';
            if (isHtml && email.body) {
                // For HTML emails, render in a sanitized container
                // Note: We'll sanitize dangerous scripts but allow styling and links
                const sanitizedHtml = sanitizeHtml(email.body);
                emailBodyContent = `
                    <div style="border: 1px solid #ddd; border-radius: 4px; padding: 20px; background: #fff; max-width: 100%;">
                        <div class="email-html-content">${sanitizedHtml}</div>
                    </div>
                `;
            } else {
                // For plain text emails
                emailBodyContent = `<div style="white-space: pre-wrap; line-height: 1.6; font-family: monospace; padding: 15px; background: #f8f9fa; border-radius: 4px;">${escapeHtml(email.body || 'No content')}</div>`;
            }
            
            modal.innerHTML = `
                <div style="background: white; padding: 30px; border-radius: 8px; max-width: 900px; max-height: 90vh; overflow-y: auto; position: relative; margin: 20px; box-shadow: 0 10px 30px rgba(0,0,0,0.3);">
                    <button onclick="this.parentElement.parentElement.remove()" style="position: absolute; top: 10px; right: 10px; background: #dc3545; color: white; border: none; border-radius: 4px; padding: 8px 15px; cursor: pointer; font-weight: bold; z-index: 1001;">✕ Close</button>
                    <h2 style="margin-top: 0; color: #667eea; margin-right: 60px;">${escapeHtml(email.subject || '(No Subject)')}</h2>
                    <div style="background: #f8f9fa; padding: 15px; border-radius: 4px; margin: 15px 0;">
                        <p style="margin: 5px 0;"><strong>From:</strong> ${escapeHtml(email.from || 'Unknown')}</p>
                        <p style="margin: 5px 0;"><strong>To:</strong> ${escapeHtml(email.to || 'Unknown')}</p>
                        <p style="margin: 5px 0;"><strong>Date:</strong> ${escapeHtml(email.date || 'Unknown')}</p>
                        ${isHtml ? '<p style="margin: 5px 0; color: #28a745;"><strong>Format:</strong> HTML Email</p>' : ''}
                    </div>
                    <div style="margin: 15px 0;">
                        <button onclick="replyToEmail('${encodeURIComponent(filename)}')" style="background: #667eea; color: white; border: none; border-radius: 4px; padding: 10px 20px; cursor: pointer; font-weight: bold; font-size: 14px;">📧 Reply</button>
                    </div>
                    <hr style="margin: 20px 0;">
                    <div style="margin-top: 20px;">
                        ${emailBodyContent}
                    </div>
                </div>
            `;
            document.body.appendChild(modal);
            
            // Close on outside click
            modal.addEventListener('click', function(e) {
                if (e.target === modal) {
                    modal.remove();
                }
            });
            
            // Close on Escape key
            const closeHandler = function(e) {
                if (e.key === 'Escape') {
                    modal.remove();
                    document.removeEventListener('keydown', closeHandler);
                }
            };
            document.addEventListener('keydown', closeHandler);
        } else {
            alert('Failed to load email: ' + (result.message || 'Unknown error'));
        }
    } catch (error) {
        alert('Error loading email: ' + error.message);
    }
}

// Escape HTML to prevent XSS
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// Sanitize HTML for safe display (allows styling, links, images but removes scripts)
function sanitizeHtml(html) {
    if (!html) return '';
    
    // Create a temporary container
    const temp = document.createElement('div');
    temp.innerHTML = html;
    
    // Remove script tags and dangerous content
    const scripts = temp.querySelectorAll('script, iframe[src*="javascript:"], object, embed');
    scripts.forEach(script => script.remove());
    
    // Remove style tags with javascript
    const styles = temp.querySelectorAll('style');
    styles.forEach(style => {
        if (style.textContent && style.textContent.includes('javascript:')) {
            style.remove();
        }
    });
    
    // Remove event handlers from all elements
    const allElements = temp.querySelectorAll('*');
    allElements.forEach(el => {
        // Remove all event handler attributes
        Array.from(el.attributes).forEach(attr => {
            if (attr.name.startsWith('on') || attr.value && attr.value.toLowerCase().includes('javascript:')) {
                el.removeAttribute(attr.name);
            }
        });
        
        // Ensure links open in new tab for security and are safe
        if (el.tagName === 'A' && el.href) {
            const href = el.getAttribute('href');
            if (href && !href.toLowerCase().startsWith('javascript:')) {
                el.target = '_blank';
                el.rel = 'noopener noreferrer';
            } else {
                el.removeAttribute('href');
            }
        }
        
        // Ensure images have proper attributes and handle broken images
        if (el.tagName === 'IMG' && el.src) {
            const src = el.getAttribute('src');
            if (src && !src.toLowerCase().startsWith('javascript:')) {
                el.loading = 'lazy';
                el.style.maxWidth = '100%';
                el.style.height = 'auto';
                // Handle broken images
                el.onerror = function() {
                    this.alt = 'Image could not be loaded';
                    this.style.border = '1px dashed #ccc';
                };
            } else {
                el.remove();
            }
        }
        
        // Remove dangerous protocols
        ['src', 'href', 'action', 'formaction'].forEach(attr => {
            const value = el.getAttribute(attr);
            if (value && (value.toLowerCase().startsWith('javascript:') || value.toLowerCase().startsWith('data:text/html'))) {
                el.removeAttribute(attr);
            }
        });
    });
    
    return temp.innerHTML;
}

// Load saved emails for analysis dropdown
async function loadSavedEmailsForAnalysis() {
    try {
        const response = await fetch('api/get_saved_emails.php');
        const result = await response.json();
        
        const select = document.getElementById('emailToAnalyze');
        const currentSelection = select.value; // Preserve current selection
        
        // Keep the "Analyze All Emails" option
        select.innerHTML = '<option value="">-- Analyze All Emails --</option>';
        
        if (result.success && result.count > 0) {
            result.emails.forEach((emailInfo, index) => {
                const option = document.createElement('option');
                option.value = emailInfo.filename;
                option.textContent = `${emailInfo.from || 'Unknown'} - ${emailInfo.subject || '(No Subject)'} (${emailInfo.date || 'Unknown'})`;
                select.appendChild(option);
            });
            
            // Restore previous selection if it still exists
            if (currentSelection) {
                select.value = currentSelection;
            }
            
            // Trigger change event to update UI
            onEmailSelectionChange();
        }
    } catch (error) {
        console.error('Error loading emails for analysis:', error);
    }
}

// Handle email selection change
function onEmailSelectionChange() {
    const select = document.getElementById('emailToAnalyze');
    const daysBackGroup = document.getElementById('daysBackGroup');
    
    if (select.value) {
        // Email selected - hide Days to Look Back
        daysBackGroup.style.display = 'none';
    } else {
        // No email selected - show Days to Look Back
        daysBackGroup.style.display = 'block';
    }
}

// Analyze emails
async function analyzeEmails() {
    const prompt = document.getElementById('analysisPrompt').value;
    const selectedEmail = document.getElementById('emailToAnalyze').value;
    const daysBack = document.getElementById('daysBack').value;

    if (!prompt.trim()) {
        showStatus('analysisStatus', 'error', 'Please enter your requirement/prompt');
        return;
    }

    // If email is selected, don't require daysBack
    if (!selectedEmail && !daysBack) {
        showStatus('analysisStatus', 'error', 'Please enter days to look back or select a specific email');
        return;
    }

    showStatus('analysisStatus', 'info', selectedEmail ? 'Analyzing selected email... Please wait.' : 'Reading and analyzing emails... Please wait.');
    document.getElementById('analysisResult').classList.remove('show');

    try {
        const requestBody = {
            prompt: prompt
        };
        
        if (selectedEmail) {
            // Analyze single email
            requestBody.emailFilename = selectedEmail;
        } else {
            // Analyze all emails with days filter
            requestBody.daysBack = parseInt(daysBack);
        }
        
        const response = await fetch('api/analyze_emails.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(requestBody)
        });

        const result = await response.json();
        
        if (result.success) {
            // Store the email list for clickable references
            // We need to get the emails that were analyzed
            if (selectedEmail) {
                // Single email analysis - store that email
                analysisEmailList = [{
                    filename: selectedEmail
                }];
            } else {
                // Multiple emails - we need to get the list from saved emails
                try {
                    const emailListResponse = await fetch('api/get_saved_emails.php');
                    const emailListResult = await emailListResponse.json();
                    if (emailListResult.success && emailListResult.emails) {
                        // Filter by days back if needed
                        const cutoffDate = new Date();
                        cutoffDate.setDate(cutoffDate.getDate() - parseInt(daysBack));
                        
                        analysisEmailList = emailListResult.emails
                            .filter(email => {
                                if (!email.date) return false;
                                const emailDate = new Date(email.date);
                                return emailDate >= cutoffDate;
                            })
                            .map(email => ({
                                filename: email.filename
                            }));
                    }
                } catch (error) {
                    console.error('Error loading email list for analysis:', error);
                    analysisEmailList = [];
                }
            }
            
            showStatus('analysisStatus', 'success', 'Analysis completed successfully!');
            document.getElementById('analysisResult').innerHTML = 
                '<h3>Analysis Result:</h3><div>' + formatResult(result.data) + '</div>';
            document.getElementById('analysisResult').classList.add('show');
        } else {
            showStatus('analysisStatus', 'error', result.message || 'Failed to analyze emails');
        }
    } catch (error) {
        showStatus('analysisStatus', 'error', 'Error: ' + error.message);
    }
}

// Load saved emails for reply dropdown
async function loadSavedEmailsForReply() {
    try {
        const response = await fetch('api/get_saved_emails.php');
        const result = await response.json();
        
        const select = document.getElementById('emailToReply');
        select.innerHTML = '<option value="">-- Select an email --</option>';
        
        if (result.success && result.count > 0) {
            // Load full email data for each email
            const emailPromises = result.emails.map(async (emailInfo) => {
                try {
                    const emailResponse = await fetch('api/get_saved_email.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({
                            filename: emailInfo.filename
                        })
                    });
                    const emailResult = await emailResponse.json();
                    return emailResult.success ? emailResult.email : null;
                } catch (error) {
                    console.error('Error loading email:', error);
                    return null;
                }
            });
            
            const emails = await Promise.all(emailPromises);
            const validEmails = emails.filter(email => email !== null);
            
            validEmails.forEach((email, index) => {
                const option = document.createElement('option');
                option.value = index;
                option.textContent = `${email.from || 'Unknown'} - ${email.subject || '(No Subject)'} (${email.date || 'Unknown'})`;
                option.dataset.emailData = JSON.stringify(email);
                select.appendChild(option);
            });
            
            if (validEmails.length > 0) {
                showStatus('replyStatus', 'success', `Loaded ${validEmails.length} saved emails`);
            } else {
                showStatus('replyStatus', 'warning', 'No saved emails found. Please load emails first using the "Load Emails" tab.');
            }
        } else {
            showStatus('replyStatus', 'warning', 'No saved emails found. Please load emails first using the "Load Emails" tab.');
        }
    } catch (error) {
        showStatus('replyStatus', 'error', 'Error: ' + error.message);
    }
}

// Legacy function name for backward compatibility (now loads from saved emails)
async function loadRecentEmails() {
    await loadSavedEmailsForReply();
}

// Load email details
function loadEmailDetails() {
    const select = document.getElementById('emailToReply');
    const selectedOption = select.options[select.selectedIndex];
    
    if (!selectedOption.value) {
        document.getElementById('emailDetails').classList.remove('show');
        return;
    }

    const email = JSON.parse(selectedOption.dataset.emailData);
    const detailsDiv = document.getElementById('emailDetails');
    const isHtml = email.is_html || false;
    
    // Prepare email body content
    let emailBodyContent = '';
    if (isHtml && email.body) {
        const sanitizedHtml = sanitizeHtml(email.body);
        emailBodyContent = `<div class="email-html-content">${sanitizedHtml}</div>`;
    } else {
        emailBodyContent = `<div style="white-space: pre-wrap; line-height: 1.6; font-family: monospace;">${escapeHtml(email.body || 'No content')}</div>`;
    }
    
    detailsDiv.innerHTML = `
        <h4>Email Details</h4>
        <p><strong>From:</strong> ${escapeHtml(email.from || 'Unknown')}</p>
        <p><strong>To:</strong> ${escapeHtml(email.to || 'Unknown')}</p>
        <p><strong>Subject:</strong> ${escapeHtml(email.subject || '(No Subject)')}</p>
        <p><strong>Date:</strong> ${escapeHtml(email.date || 'Unknown')}</p>
        <div class="email-body" style="margin-top: 15px; padding: 15px; background: #f8f9fa; border-radius: 4px; border: 1px solid #ddd;">
            ${emailBodyContent}
        </div>
    `;
    
    detailsDiv.classList.add('show');
}

// Generate and send reply
async function generateReply() {
    const select = document.getElementById('emailToReply');
    const selectedOption = select.options[select.selectedIndex];
    const replyPrompt = document.getElementById('replyPrompt').value;

    if (!selectedOption.value) {
        showStatus('replyStatus', 'error', 'Please select an email to reply to');
        return;
    }

    if (!replyPrompt.trim()) {
        showStatus('replyStatus', 'error', 'Please enter your requirement for the reply');
        return;
    }

    const email = JSON.parse(selectedOption.dataset.emailData);
    showStatus('replyStatus', 'info', 'Generating reply... Please wait.');
    document.getElementById('replyPreview').classList.remove('show');

    try {
        const response = await fetch('api/generate_reply.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                originalEmail: email,
                prompt: replyPrompt
            })
        });

        const result = await response.json();
        
        if (result.success) {
            // Store the generated data for editing and sending
            window.generatedReplyData = {
                originalEmail: email,
                reply: result.data.reply,
                subject: result.data.subject || ('Re: ' + email.subject)
            };
            
            document.getElementById('replyPreview').innerHTML = 
                '<h3>Generated Reply:</h3>' +
                '<div class="form-group" style="margin-top: 15px;">' +
                '<label><strong>Subject:</strong></label>' +
                '<input type="text" id="replySubject" class="form-control" value="' + escapeHtml(window.generatedReplyData.subject) + '" style="width: 100%; padding: 8px; margin-top: 5px; border: 1px solid #ddd; border-radius: 4px;">' +
                '</div>' +
                '<div class="form-group" style="margin-top: 15px;">' +
                '<label><strong>Reply Body (Editable):</strong></label>' +
                '<textarea id="replyBody" rows="10" class="form-control" style="width: 100%; padding: 8px; margin-top: 5px; border: 1px solid #ddd; border-radius: 4px; font-family: inherit;">' + escapeHtml(result.data.reply) + '</textarea>' +
                '</div>' +
                '<button class="btn btn-primary" style="margin-top: 15px;" onclick="sendReplyFromPreview()">Send Reply</button>';
            document.getElementById('replyPreview').classList.add('show');
            showStatus('replyStatus', 'success', 'Reply generated successfully! You can edit it before sending.');
        } else {
            showStatus('replyStatus', 'error', result.message || 'Failed to generate reply');
        }
    } catch (error) {
        showStatus('replyStatus', 'error', 'Error: ' + error.message);
    }
}

// Send reply from preview (with editable subject and body)
async function sendReplyFromPreview() {
    if (!window.generatedReplyData) {
        showStatus('replyStatus', 'error', 'No reply data found. Please generate a reply first.');
        return;
    }
    
    const subject = document.getElementById('replySubject')?.value || window.generatedReplyData.subject;
    const replyBody = document.getElementById('replyBody')?.value || window.generatedReplyData.reply;
    
    if (!replyBody.trim()) {
        showStatus('replyStatus', 'error', 'Reply body cannot be empty');
        return;
    }
    
    const data = {
        originalEmail: window.generatedReplyData.originalEmail,
        reply: replyBody,
        subject: subject
    };
    
    await sendReply(data);
}

// Send reply (legacy function for backward compatibility)
async function sendReply(dataOrString) {
    let data;
    
    // Handle both string (legacy) and object formats
    if (typeof dataOrString === 'string') {
        data = JSON.parse(decodeURIComponent(dataOrString));
    } else {
        data = dataOrString;
    }
    
    showStatus('replyStatus', 'info', 'Sending reply...');
    
    try {
        const response = await fetch('api/send_reply.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(data)
        });

        const result = await response.json();
        
        if (result.success) {
            showStatus('replyStatus', 'success', result.message || 'Reply sent successfully!');
            document.getElementById('replyPreview').innerHTML = 
                '<div style="color: green; padding: 15px; border-radius: 4px; background: #e8f5e9;">' +
                '<strong>✓ Reply sent successfully!</strong><br>' +
                '<small>' + (result.message || 'Your reply has been sent.') + '</small>' +
                '</div>';
            // Clear the stored data
            window.generatedReplyData = null;
        } else {
            showStatus('replyStatus', 'error', result.message || 'Failed to send reply');
            // Keep the reply preview visible so user can see what they tried to send
            if (document.getElementById('replyPreview').innerHTML) {
                const currentContent = document.getElementById('replyPreview').innerHTML;
                document.getElementById('replyPreview').innerHTML = 
                    currentContent + 
                    '<div style="color: red; padding: 15px; margin-top: 15px; border-radius: 4px; background: #ffebee;">' +
                    '<strong>✗ Error:</strong> ' + (result.message || 'Failed to send reply') +
                    '</div>';
            }
        }
    } catch (error) {
        showStatus('replyStatus', 'error', 'Error: ' + error.message);
        console.error('Send reply error:', error);
    }
}

// Clear send email form
function clearSendEmailForm() {
    document.getElementById('sendEmailTo').value = '';
    document.getElementById('sendEmailCC').value = '';
    document.getElementById('sendEmailBCC').value = '';
    document.getElementById('sendEmailPrompt').value = '';
    document.getElementById('sendEmailPreview').innerHTML = '';
    document.getElementById('sendEmailPreview').classList.remove('show');
    document.getElementById('sendEmailStatus').textContent = '';
}

// Generate email content
async function generateNewEmail() {
    const to = document.getElementById('sendEmailTo').value.trim();
    const prompt = document.getElementById('sendEmailPrompt').value.trim();

    if (!to) {
        showStatus('sendEmailStatus', 'error', 'Please enter recipient email address');
        return;
    }

    if (!prompt) {
        showStatus('sendEmailStatus', 'error', 'Please enter your requirement/prompt');
        return;
    }

    // Validate email format
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailRegex.test(to)) {
        showStatus('sendEmailStatus', 'error', 'Please enter a valid email address');
        return;
    }

    showStatus('sendEmailStatus', 'info', 'Generating email content... Please wait.');
    document.getElementById('sendEmailPreview').classList.remove('show');

    try {
        const response = await fetch('api/generate_email.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                to: to,
                prompt: prompt
            })
        });

        const result = await response.json();
        
        if (result.success) {
            // Store the generated data
            window.generatedEmailData = {
                to: to,
                cc: document.getElementById('sendEmailCC').value.trim(),
                bcc: document.getElementById('sendEmailBCC').value.trim(),
                subject: result.data.subject || '',
                body: result.data.body || ''
            };
            
            document.getElementById('sendEmailPreview').innerHTML = 
                '<h3>Generated Email:</h3>' +
                '<div class="form-group" style="margin-top: 15px;">' +
                '<label><strong>Subject:</strong></label>' +
                '<input type="text" id="emailSubject" class="form-control" value="' + escapeHtml(window.generatedEmailData.subject) + '" style="width: 100%; padding: 8px; margin-top: 5px; border: 1px solid #ddd; border-radius: 4px;">' +
                '</div>' +
                '<div class="form-group" style="margin-top: 15px;">' +
                '<label><strong>Email Body (Editable):</strong></label>' +
                '<textarea id="emailBody" rows="12" class="form-control" style="width: 100%; padding: 8px; margin-top: 5px; border: 1px solid #ddd; border-radius: 4px; font-family: inherit;">' + escapeHtml(result.data.body) + '</textarea>' +
                '</div>' +
                '<button class="btn btn-primary" style="margin-top: 15px;" onclick="sendEmailFromPreview()">Send Email</button>';
            document.getElementById('sendEmailPreview').classList.add('show');
            showStatus('sendEmailStatus', 'success', 'Email content generated successfully! You can edit it before sending.');
        } else {
            showStatus('sendEmailStatus', 'error', result.message || 'Failed to generate email content');
        }
    } catch (error) {
        showStatus('sendEmailStatus', 'error', 'Error: ' + error.message);
    }
}

// Send email from preview
async function sendEmailFromPreview() {
    if (!window.generatedEmailData) {
        showStatus('sendEmailStatus', 'error', 'No email data found. Please generate email content first.');
        return;
    }
    
    const to = document.getElementById('sendEmailTo')?.value.trim() || window.generatedEmailData.to;
    const cc = document.getElementById('sendEmailCC')?.value.trim() || window.generatedEmailData.cc;
    const bcc = document.getElementById('sendEmailBCC')?.value.trim() || window.generatedEmailData.bcc;
    const subject = document.getElementById('emailSubject')?.value || window.generatedEmailData.subject;
    const body = document.getElementById('emailBody')?.value || window.generatedEmailData.body;
    
    if (!to) {
        showStatus('sendEmailStatus', 'error', 'Recipient email is required');
        return;
    }
    
    if (!subject.trim()) {
        showStatus('sendEmailStatus', 'error', 'Subject cannot be empty');
        return;
    }
    
    if (!body.trim()) {
        showStatus('sendEmailStatus', 'error', 'Email body cannot be empty');
        return;
    }
    
    const data = {
        to: to,
        cc: cc,
        bcc: bcc,
        subject: subject,
        body: body
    };
    
    await sendNewEmail(data);
}

// Send new email
async function sendNewEmail(data) {
    showStatus('sendEmailStatus', 'info', 'Sending email...');
    
    try {
        const response = await fetch('api/send_email.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(data)
        });

        const result = await response.json();
        
        if (result.success) {
            showStatus('sendEmailStatus', 'success', result.message || 'Email sent successfully!');
            document.getElementById('sendEmailPreview').innerHTML = 
                '<div style="color: green; padding: 15px; border-radius: 4px; background: #e8f5e9;">' +
                '<strong>✓ Email sent successfully!</strong><br>' +
                '<small>' + (result.message || 'Your email has been sent.') + '</small>' +
                '</div>';
            // Clear the stored data
            window.generatedEmailData = null;
            // Clear form after successful send
            setTimeout(() => {
                clearSendEmailForm();
            }, 2000);
        } else {
            showStatus('sendEmailStatus', 'error', result.message || 'Failed to send email');
            // Keep the preview visible on error
        }
    } catch (error) {
        showStatus('sendEmailStatus', 'error', 'Error: ' + error.message);
        console.error('Send email error:', error);
    }
}

// Helper functions
function showStatus(elementId, type, message) {
    const element = document.getElementById(elementId);
    element.className = 'status-message ' + type;
    element.textContent = message;
}

function formatResult(text) {
    // Convert markdown-like formatting to HTML
    let formatted = text
        .replace(/\n/g, '<br>')
        .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
        .replace(/\*(.*?)\*/g, '<em>$1</em>');
    
    // Make "Email 1", "Email 2", etc. clickable
    formatted = formatted.replace(/Email (\d+)/gi, function(match, emailNum) {
        const emailIndex = parseInt(emailNum) - 1; // Convert to 0-based index
        return `<a href="#" onclick="openEmailFromAnalysis(${emailIndex}); return false;" style="color: #667eea; text-decoration: underline; cursor: pointer;">${match}</a>`;
    });
    
    return formatted;
}

// Store email list for analysis results
let analysisEmailList = [];

// Open email from analysis result
async function openEmailFromAnalysis(emailIndex) {
    if (!analysisEmailList || !analysisEmailList[emailIndex]) {
        alert('Email not found. Please analyze emails again.');
        return;
    }
    
    const emailInfo = analysisEmailList[emailIndex];
    await viewEmail(emailInfo.filename);
}

// Reply to email from View Email modal
async function replyToEmail(filename) {
    // Close the modal first
    const modals = document.querySelectorAll('div[style*="position: fixed"]');
    modals.forEach(modal => {
        if (modal.style.zIndex === '1000') {
            modal.remove();
        }
    });
    
    // Switch to Reply tab
    const replyTab = document.querySelector('button[data-tab="reply"]');
    if (replyTab) {
        replyTab.click();
    }
    
    // Wait a bit for tab to switch, then select the email
    setTimeout(async () => {
        // Load emails for reply dropdown
        await loadSavedEmailsForReply();
        
        // Find and select the email by filename
        const select = document.getElementById('emailToReply');
        if (select) {
            // Load the target email to get its details
            try {
                const response = await fetch('api/get_saved_email.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        filename: decodeURIComponent(filename)
                    })
                });
                const result = await response.json();
                
                if (result.success && result.email) {
                    const targetEmail = result.email;
                    
                    // Find the option that matches this email
                    for (let i = 0; i < select.options.length; i++) {
                        const option = select.options[i];
                        if (option.value !== '') {
                            try {
                                const emailData = JSON.parse(option.dataset.emailData || '{}');
                                // Match by subject, from, and date
                                if (emailData.subject === targetEmail.subject && 
                                    emailData.from === targetEmail.from &&
                                    emailData.date === targetEmail.date) {
                                    select.value = option.value;
                                    select.dispatchEvent(new Event('change'));
                                    // Scroll to the reply section
                                    document.getElementById('reply').scrollIntoView({ behavior: 'smooth', block: 'start' });
                                    break;
                                }
                            } catch (error) {
                                console.error('Error parsing email data:', error);
                            }
                        }
                    }
                }
            } catch (error) {
                console.error('Error loading email for reply:', error);
                alert('Error loading email. Please select it manually from the dropdown.');
            }
        }
    }, 500);
}


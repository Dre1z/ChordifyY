<?php
// Email utility functions

/**
 * Send an email
 * 
 * @param string $to Recipient email
 * @param string $subject Email subject
 * @param string $message Email message
 * @param array $headers Additional headers
 * @return bool Whether email was sent
 */
function sendEmail($to, $subject, $message, $headers = []) {
    // Set default headers
    $defaultHeaders = [
        'From' => 'Chordify <noreply@yourwebsite.com>',
        'Reply-To' => 'support@yourwebsite.com',
        'X-Mailer' => 'PHP/' . phpversion(),
        'MIME-Version' => '1.0',
        'Content-Type' => 'text/plain; charset=utf-8'
    ];
    
    // Merge with custom headers
    $headers = array_merge($defaultHeaders, $headers);
    
    // Format headers for mail() function
    $headerString = '';
    foreach ($headers as $key => $value) {
        $headerString .= "$key: $value\r\n";
    }
    
    // Send email
    return mail($to, $subject, $message, $headerString);
}

/**
 * Send HTML email
 * 
 * @param string $to Recipient email
 * @param string $subject Email subject
 * @param string $htmlMessage HTML email message
 * @param string $textMessage Plain text alternative
 * @return bool Whether email was sent
 */
function sendHTMLEmail($to, $subject, $htmlMessage, $textMessage = '') {
    // Generate boundary
    $boundary = md5(time());
    
    // Set headers for multipart email
    $headers = [
        'MIME-Version' => '1.0',
        'Content-Type' => 'multipart/alternative; boundary="' . $boundary . '"'
    ];
    
    // Create message with both text and HTML versions
    $message = "--$boundary\r\n" .
               "Content-Type: text/plain; charset=utf-8\r\n" .
               "Content-Transfer-Encoding: base64\r\n\r\n" .
               chunk_split(base64_encode($textMessage ?: strip_tags($htmlMessage))) . "\r\n";
    
    $message .= "--$boundary\r\n" .
                "Content-Type: text/html; charset=utf-8\r\n" .
                "Content-Transfer-Encoding: base64\r\n\r\n" .
                chunk_split(base64_encode($htmlMessage)) . "\r\n";
    
    $message .= "--$boundary--";
    
    // Send email
    return sendEmail($to, $subject, $message, $headers);
}
?>

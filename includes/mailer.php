<?php

use PHPMailer\PHPMailer\PHPMailer;

/**
 * Send an email through the private SMTP configuration.
 * Returns false and logs a server-side diagnostic if delivery fails.
 */
function samms_send_email(
    string $recipientEmail,
    string $recipientName,
    string $subject,
    string $htmlBody,
    string $plainTextBody
): bool {
    try {
        $autoloadPath = dirname(__DIR__) . '/vendor/autoload.php';

        if (!is_file($autoloadPath)) {
            throw new RuntimeException('Composer autoload file was not found.');
        }

        require_once $autoloadPath;

        if (!class_exists(PHPMailer::class)) {
            throw new RuntimeException('PHPMailer is not installed or could not be loaded.');
        }

        $config = require dirname(__DIR__) . '/config/mail.php';

        if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Recipient email address is invalid.');
        }

        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $config['smtp_host'];
        $mail->SMTPAuth = true;
        $mail->Username = $config['smtp_username'];
        $mail->Password = $config['smtp_password'];
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = (int) $config['smtp_port'];
        $mail->SMTPAutoTLS = true;
        $mail->SMTPDebug = 0;
        $mail->Timeout = 20;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;

        $mail->setFrom($config['from_email'], $config['from_name']);
        $mail->addAddress($recipientEmail, $recipientName);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;
        $mail->AltBody = $plainTextBody;

        return $mail->send();

    } catch (Throwable $exception) {
        // Do not display SMTP details or credentials to the website visitor.
        error_log('SAMMS SMTP delivery error: ' . $exception->getMessage());
        return false;
    }
}

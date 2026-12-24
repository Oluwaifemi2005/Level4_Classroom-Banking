<?php

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Reusable PHPMailer SMTP helper for Classroom Bank.
 *
 * Security rules:
 * - Never exposes SMTP credentials, raw SMTP errors, message bodies, or tokens in logs or responses.
 * - Reads configuration exclusively from config/mail.php (populated from .env).
 * - Uses strict timeouts and supports STARTTLS (port 587) as well as SMTPS (port 465).
 */

/**
 * Load the normalized mail configuration array.
 *
 * @return array{
 *     app_url: string,
 *     host: string,
 *     port: int,
 *     username: string,
 *     password: string,
 *     encryption: string,
 *     from_address: string,
 *     from_name: string,
 *     timeout: int
 * }
 */
function getMailConfig(): array
{
    return require __DIR__ . '/../config/mail.php';
}

/**
 * Return the validated application base URL from APP_URL, or null if missing/invalid.
 * Never falls back to $_SERVER['HTTP_HOST'].
 */
function getConfiguredAppUrl(): ?string
{
    $config = getMailConfig();
    return $config['app_url'] !== '' ? $config['app_url'] : null;
}

/**
 * Validate required SMTP configuration fields and return a list of missing or invalid env variable names.
 * Never includes actual credential values in the returned list.
 *
 * @return string[]
 */
function validateMailConfig(array $config): array
{
    $missingOrInvalid = [];

    if (empty($config['host']) || !is_string($config['host'])) {
        $missingOrInvalid[] = 'MAIL_HOST';
    }

    if (empty($config['port']) || !is_int($config['port']) || $config['port'] < 1 || $config['port'] > 65535) {
        $missingOrInvalid[] = 'MAIL_PORT';
    }

    if (empty($config['username']) || !is_string($config['username'])) {
        $missingOrInvalid[] = 'MAIL_USERNAME';
    }

    if (!isset($config['password']) || !is_string($config['password']) || $config['password'] === '') {
        $missingOrInvalid[] = 'MAIL_PASSWORD';
    }

    if (
        empty($config['encryption']) ||
        !in_array($config['encryption'], ['tls', 'ssl'], true)
    ) {
        $missingOrInvalid[] = 'MAIL_ENCRYPTION';
    }

    if (
        empty($config['from_address']) ||
        !is_string($config['from_address']) ||
        filter_var($config['from_address'], FILTER_VALIDATE_EMAIL) === false
    ) {
        $missingOrInvalid[] = 'MAIL_FROM_ADDRESS';
    }

    return $missingOrInvalid;
}

/**
 * Log a sanitized mailer error without exposing credentials, recipients, message contents, or tokens.
 */
function mailerLogError(string $context, string $detail): void
{
    error_log(sprintf('Classroom Bank Mailer [%s] %s', $context, $detail));
}

/**
 * Send an HTML and plain-text email via configured SMTP credentials.
 *
 * @return array{success: bool, error: string}
 */
function sendEmail(
    string $toEmail,
    string $toName,
    string $subject,
    string $htmlBody,
    string $plainTextBody = ''
): array {
    $recipientEmail = trim($toEmail);
    $recipientName = trim($toName);

    if ($recipientEmail === '' || filter_var($recipientEmail, FILTER_VALIDATE_EMAIL) === false) {
        mailerLogError('recipient', 'Invalid recipient email address.');
        return [
            'success' => false,
            'error' => 'Unable to send email at this time.',
        ];
    }

    if (!class_exists(PHPMailer::class)) {
        mailerLogError('init', 'PHPMailer class is not available.');
        return [
            'success' => false,
            'error' => 'Email service is currently unavailable.',
        ];
    }

    $config = getMailConfig();
    $invalidFields = validateMailConfig($config);

    if (!empty($invalidFields)) {
        mailerLogError(
            'config',
            'Missing or invalid mail configuration: ' . implode(', ', $invalidFields) . '.'
        );
        return [
            'success' => false,
            'error' => 'Email service is currently unavailable.',
        ];
    }

    try {
        $mail = new PHPMailer(true);

        $mail->isSMTP();
        $mail->SMTPDebug = 0;
        $mail->Host = $config['host'];
        $mail->Port = $config['port'];
        $mail->SMTPAuth = true;
        $mail->Username = $config['username'];
        $mail->Password = $config['password'];
        $mail->Timeout = $config['timeout'];
        $mail->CharSet = PHPMailer::CHARSET_UTF8;

        if ($config['encryption'] === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } else {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->SMTPAutoTLS = true;
        }

        $mail->setFrom($config['from_address'], $config['from_name']);
        $mail->addAddress($recipientEmail, $recipientName);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;
        $mail->AltBody = $plainTextBody !== '' ? $plainTextBody : trim(strip_tags($htmlBody));

        $mail->send();

        return [
            'success' => true,
            'error' => '',
        ];
    } catch (PHPMailerException $e) {
        mailerLogError('send', 'SMTP delivery failed (PHPMailerException).');
        return [
            'success' => false,
            'error' => 'Unable to send email at this time.',
        ];
    } catch (Throwable $e) {
        mailerLogError('send', 'Unexpected mailer failure (' . get_class($e) . ').');
        return [
            'success' => false,
            'error' => 'Unable to send email at this time.',
        ];
    }
}

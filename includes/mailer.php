<?php
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;

function sendOtpEmail(string $recipient, string $name, string $subject, string $purpose, string $otp): void
{
    $mailConfig = require __DIR__ . '/../config/mail.php';
    if ($mailConfig['host'] === '' || $mailConfig['username'] === '' || $mailConfig['password'] === '' || $mailConfig['from_email'] === '') {
        throw new RuntimeException('Email delivery is not configured. Set SMTP_HOST, SMTP_PORT, SMTP_USERNAME, SMTP_PASSWORD, and SMTP_FROM_EMAIL.');
    }

    $smtpPassword = str_replace(' ', '', $mailConfig['password']);
    if (strcasecmp($mailConfig['host'], 'smtp.gmail.com') === 0 && strlen($smtpPassword) !== 16) {
        throw new RuntimeException('Configure a valid 16-character Gmail app password in SMTP_PASSWORD.');
    }

    $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $safePurpose = htmlspecialchars($purpose, ENT_QUOTES, 'UTF-8');
    $safeOtp = htmlspecialchars($otp, ENT_QUOTES, 'UTF-8');

    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $mailConfig['host'];
    $mail->Port = $mailConfig['port'];
    $mail->SMTPAuth = true;
    $mail->Username = $mailConfig['username'];
    $mail->Password = $smtpPassword;
    $mail->SMTPSecure = $mailConfig['encryption'] === 'ssl'
        ? PHPMailer::ENCRYPTION_SMTPS
        : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom($mailConfig['from_email'], $mailConfig['from_name']);
    $mail->addAddress($recipient, $name);
    $mail->Subject = $subject;
    $mail->isHTML(true);
    $mail->Body = '<p>Hello ' . $safeName . ',</p><p>Your ' . $safePurpose . ' OTP is:</p><h2>' . $safeOtp . '</h2><p>This OTP expires in 5 minutes.</p>';
    $mail->AltBody = "Hello {$name},\n\nYour {$purpose} OTP is {$otp}\n\nThis OTP expires in 5 minutes.";
    $mail->send();
}

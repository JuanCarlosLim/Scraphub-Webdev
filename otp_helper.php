<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function loadMailerFiles() {
  $baseDir = __DIR__ . '/phpmailer';
  if (file_exists($baseDir . '/src/PHPMailer.php')) {
    require_once $baseDir . '/src/Exception.php';
    require_once $baseDir . '/src/PHPMailer.php';
    require_once $baseDir . '/src/SMTP.php';
    return true;
  }
  if (file_exists($baseDir . '/PHPMailer.php')) {
    require_once $baseDir . '/Exception.php';
    require_once $baseDir . '/PHPMailer.php';
    require_once $baseDir . '/SMTP.php';
    return true;
  }
  return false;
}

function sendOtpEmail($toEmail, $toName, $otpCode, &$errorMsg) {
  $errorMsg = '';
  if (!file_exists(__DIR__ . '/mail_config.php')) {
    $errorMsg = 'Missing mail_config.php file.';
    return false;
  }
  $cfg = require __DIR__ . '/mail_config.php';

  if (empty($cfg['smtp_user']) || empty($cfg['smtp_pass'])) {
    $errorMsg = 'SMTP credentials are missing in mail_config.php.';
    return false;
  }

  if (!loadMailerFiles()) {
    $errorMsg = 'PHPMailer files were not found inside the phpmailer/ folder.';
    return false;
  }

  $mail = new PHPMailer(true);
  try {
    $mail->isSMTP();
    $mail->Host       = $cfg['smtp_host'];
    $mail->SMTPAuth   = true;
    $mail->Username   = $cfg['smtp_user'];
    $mail->Password   = str_replace(' ', '', $cfg['smtp_pass']);
    $mail->SMTPSecure = ($cfg['smtp_secure'] === 'ssl') ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = (int)$cfg['smtp_port'];

    $mail->SMTPOptions = [
      'ssl' => [
        'verify_peer'       => false,
        'verify_peer_name'  => false,
        'allow_self_signed' => true,
      ],
    ];

    $mail->setFrom($cfg['from_email'], $cfg['from_name']);
    $mail->addAddress($toEmail, $toName);

    $mail->isHTML(false);
    $mail->Subject = 'Your ScrapHub Verification Code: ' . $otpCode;
    $mail->Body    = "Hi " . $toName . ",\n\n"
                   . "Your 6-digit ScrapHub verification code is: " . $otpCode . "\n"
                   . "This code expires in 5 minutes.\n\n"
                   . "If you did not request this code, you can ignore this email.";

    $mail->send();
    return true;
  } catch (Exception $e) {
    $errorMsg = 'Could not send OTP email: ' . $mail->ErrorInfo;
    return false;
  }
}

function issueOtpChallenge($name, $email, &$errorMsg) {
  $code = (string)random_int(100000, 999999);
  $sent = sendOtpEmail($email, $name, $code, $errorMsg);
  if (!$sent) {
    return false;
  }

  $_SESSION['pending_otp'] = [
    'name'       => $name,
    'email'      => $email,
    'code_hash'  => password_hash($code, PASSWORD_DEFAULT),
    'expires_at' => time() + 300,
    'last_sent'  => time(),
    'attempts'   => 0
  ];
  return true;
}
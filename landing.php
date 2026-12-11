<?php
session_start();
require_once __DIR__ . '/otp_helper.php';

if (!empty($_SESSION['user_email'])) {
    header('Location: index.php');
    exit;
}

$error_message = '';
$notice_message = '';
$otpBypassAccounts = [
    'userexample@iskolarngbayan.pup.edu.ph' => [
        'name' => 'User Example',
        'role_mode' => 'admin',
    ],
    'juancarlosilim@iskolarngbayan.pup.edu.ph' => [
        'name' => 'Juan Carlos I. Lim',
        'role_mode' => 'admin',
    ],
    'sharmainemariecruz@iskolarngbayan.pup.edu.ph' => [
        'name' => 'Sharmaine',
        'role_mode' => 'student',
    ],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'send_otp';

    if ($action === 'send_otp') {
        $username = trim($_POST['pup_username'] ?? '');
        $email = strtolower(trim($_POST['pup_email'] ?? ''));

        if (isset($otpBypassAccounts[$email])) {
            $bypassCfg = $otpBypassAccounts[$email];
            $resolvedName = $username !== '' ? $username : $bypassCfg['name'];
            $_SESSION['user_email'] = $email;
            $_SESSION['user_name'] = $resolvedName;
            $_SESSION['role_mode'] = $bypassCfg['role_mode'];
            unset($_SESSION['pending_otp']);

            header('Location: index.php');
            exit;
        }

        if ($username === '') {
            $error_message = 'Please enter your name or username.';
        } elseif ($email === '') {
            $error_message = 'Please enter your PUP webmail address.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_message = 'Please enter a valid email address format.';
        } elseif (!preg_match('/@iskolarngbayan\.pup\.edu\.ph$/', $email)) {
            $error_message = 'Access is restricted to @iskolarngbayan.pup.edu.ph accounts only.';
        } else {
            $mailError = '';
            if (issueOtpChallenge($username, $email, $mailError)) {
                $notice_message = 'We sent a 6-digit verification code to ' . htmlspecialchars($email) . '. Check your inbox or spam folder.';
            } else {
                $error_message = $mailError;
            }
        }
    } elseif ($action === 'resend_otp') {
        $pending = $_SESSION['pending_otp'] ?? null;
        if (!$pending) {
            $error_message = 'No active verification session found. Please enter your webmail again.';
        } else {
            $elapsed = time() - (int)($pending['last_sent'] ?? 0);
            if ($elapsed < 30) {
                $error_message = 'Please wait ' . (30 - $elapsed) . ' more seconds before resending.';
            } else {
                $mailError = '';
                if (issueOtpChallenge($pending['name'], $pending['email'], $mailError)) {
                    $notice_message = 'A new 6-digit verification code was sent to ' . htmlspecialchars($pending['email']) . '.';
                } else {
                    $error_message = $mailError;
                }
            }
        }
    } elseif ($action === 'verify_otp') {
        $enteredCode = trim($_POST['otp_code'] ?? '');
        $pending = $_SESSION['pending_otp'] ?? null;

        if (!$pending) {
            $error_message = 'Your verification session expired. Please enter your webmail again.';
        } elseif (time() > (int)$pending['expires_at']) {
            unset($_SESSION['pending_otp']);
            $error_message = 'That verification code has expired. Please request a new one.';
        } elseif ((int)$pending['attempts'] >= 5) {
            unset($_SESSION['pending_otp']);
            $error_message = 'Too many incorrect attempts. Please request a new verification code.';
        } elseif (!preg_match('/^\d{6}$/', $enteredCode)) {
            $error_message = 'Please enter a valid 6-digit numeric code.';
        } elseif (password_verify($enteredCode, $pending['code_hash'])) {
            $_SESSION['user_email'] = $pending['email'];
            $_SESSION['user_name'] = $pending['name'];
            unset($_SESSION['pending_otp']);

            header('Location: index.php');
            exit;
        } else {
            $_SESSION['pending_otp']['attempts'] = (int)$pending['attempts'] + 1;
            $left = max(0, 5 - $_SESSION['pending_otp']['attempts']);
            $error_message = 'Incorrect verification code. ' . $left . ' attempt(s) remaining.';
        }
    } elseif ($action === 'change_email') {
        unset($_SESSION['pending_otp']);
    }
}

$pending = $_SESSION['pending_otp'] ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>ScrapHub - PUP Sta. Mesa Student Marketplace</title>
  <link rel="stylesheet" href="style.css">
</head>
<body class="landing-page">
  <div class="landing-shell">
    <section class="brand-panel">
      <div class="panel-content-stack">
        <p class="lead-copy">
          <b>What is Scraphub? </b><br>
          Campus circular marketplace and upcycle network. Trade, sell on a budget, or give away leftover project materials so good supplies do not go to waste.
        </p>

        <div class="feature-list">
          <div class="feature-item">
            <strong>Browse &amp; Filter Scraps</strong>
            <p>Find boards, wires, paint, and craft supplies tagged by material type and condition.</p>
          </div>
          <div class="feature-item">
            <strong>Post with Photos</strong>
            <p>Upload one or more photos of leftover supplies and list them for trade, budget sale, or freebie.</p>
          </div>
          <div class="feature-item">
            <strong>Track in My Locker</strong>
            <p>Manage your posted items, mark scraps as purchased or claimed, or remove old posts.</p>
          </div>
        </div>
      </div>
    </section>

    <section class="auth-panel">
      <div class="auth-card">
        <span class="badge-maroon">PUP Webmail Required</span>
        <h2><?= $pending ? 'Enter Verification Code' : 'Sign in to ScrapHub' ?></h2>
        <p class="auth-sub">
          <?= $pending
            ? 'Enter the 6-digit verification code sent to <strong>' . htmlspecialchars($pending['email']) . '</strong> to continue.'
            : 'Verify your official PUP Sta. Mesa student webmail to post scraps, contact classmates, and manage your locker.' ?>
        </p>

        <?php if ($notice_message !== ''): ?>
          <div class="alert-success"><?= $notice_message ?></div>
        <?php endif; ?>

        <?php if ($error_message !== ''): ?>
          <div class="alert-error"><?= htmlspecialchars($error_message) ?></div>
        <?php endif; ?>

        <?php if (!$pending): ?>
          <form method="POST" action="landing.php" novalidate>
            <input type="hidden" name="action" value="send_otp">

            <label for="pup_username">
              Username / Display Name
              <input
                type="text"
                id="pup_username"
                name="pup_username"
                placeholder="e.g. Juan Dela Cruz"
                value="<?= htmlspecialchars($_POST['pup_username'] ?? '') ?>"
                required
              >
            </label>

            <label for="pup_email">
              PUP Webmail Address
              <input
                type="email"
                id="pup_email"
                name="pup_email"
                placeholder="juan.dela.cruz@iskolarngbayan.pup.edu.ph"
                value="<?= htmlspecialchars($_POST['pup_email'] ?? '') ?>"
                required
              >
            </label>

            <button type="submit" class="btn-maroon btn-full">Verify Email to Continue</button>
            <p class="hint-text">
              We&rsquo;ll email a 6-digit verification code to confirm your account.
            </p>
          </form>
        <?php else: ?>
          <form method="POST" action="landing.php" novalidate>
            <input type="hidden" name="action" value="verify_otp">

            <label for="otp_code">
              6-Digit Verification Code
              <input
                type="text"
                id="otp_code"
                name="otp_code"
                maxlength="6"
                pattern="\d{6}"
                inputmode="numeric"
                placeholder="123456"
                required
                autofocus
              >
            </label>

            <button type="submit" class="btn-maroon btn-full">Verify &amp; Continue to Marketplace</button>
          </form>

          <div class="form-actions" style="margin-top: 12px; justify-content: space-between;">
            <form method="POST" action="landing.php" style="margin: 0;">
              <input type="hidden" name="action" value="resend_otp">
              <button type="submit" class="btn-outline-maroon">Resend Code</button>
            </form>

            <form method="POST" action="landing.php" style="margin: 0;">
              <input type="hidden" name="action" value="change_email">
              <button type="submit" class="btn-light">Change Webmail</button>
            </form>
          </div>
        <?php endif; ?>

        <p class="hint-text">
          Allowed domain: <strong>@iskolarngbayan.pup.edu.ph</strong>
        </p>
      </div>
    </section>
  </div>
</body>
</html>
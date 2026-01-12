<?php
session_start();
require_once '../../config/db.php';
require '../../vendor/autoload.php';

// If already logged in, redirect
if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    header('Location: ../dashboard.php');
    exit();
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if (empty($email)) {
        $error = "Please enter your email address.";
    } else {
        // Check if email exists
        $stmt = $pdo->prepare("SELECT id, username, full_name FROM users WHERE email = :email LIMIT 1");
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            // Generate Token
            $token = bin2hex(random_bytes(32));

            // Save to DB using MySQL time to ensure consistency
            $update = $pdo->prepare("UPDATE users SET reset_token = :t, reset_expires = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = :id");
            $update->execute(['t' => $token, 'id' => $user['id']]);

            // Send Email
            $resetLink = "http://" . $_SERVER['HTTP_HOST'] . "/e-tallying%20v2/pages/auth/reset_password.php?token=" . $token;

            if (file_exists('../../config/mail_config.php')) {
                require '../../config/mail_config.php';
            }

            // Defaults if config missing
            if (!defined('SMTP_HOST'))
                define('SMTP_HOST', 'smtp.gmail.com');
            if (!defined('SMTP_PORT'))
                define('SMTP_PORT', 587);
            if (!defined('SMTP_FROM_NAME'))
                define('SMTP_FROM_NAME', 'e-Tallying System');

            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            try {
                $mail->isSMTP();
                $mail->Host = SMTP_HOST;
                $mail->SMTPAuth = true;
                $mail->Username = SMTP_USER;
                $mail->Password = SMTP_PASS;
                $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port = SMTP_PORT;

                $mail->setFrom(SMTP_USER, SMTP_FROM_NAME);
                $mail->addAddress($email, $user['full_name']);

                $mail->isHTML(true);
                $mail->Subject = "Password Reset Request - e-Tallying System";

                $body = "<p>Hello {$user['full_name']},</p>";
                $body .= "<p>We received a request to reset your password. Click the link below to set a new password:</p>";
                $body .= "<p><a href='$resetLink'>$resetLink</a></p>";
                $body .= "<p>This link will expire in 1 hour.</p>";
                $body .= "<p>If you didn't request this, please ignore this email.</p>";

                $mail->Body = $body;
                $mail->AltBody = strip_tags($body);

                $mail->send();
                $success = "If an account exists with that email, a password reset link has been sent.";
            } catch (Exception $e) {
                $error = "Could not send email. Verify mail settings.";
            }

        } else {
            // Security: Don't reveal if email exists or not, OR just say sent to maintain ambiguity? 
            // For internal enterprise apps, usually okay to say "Email not found" but "Check your email" is safer.
            // Let's stick to helpful message for now as requested "do it quick".
            $success = "If an account exists with that email, a password reset link has been sent.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Forgot Password — e-Tallying System</title>
    <link rel="icon" type="image/png" href="../../assets/images/dp-world-logo.png">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        :root {
            --bg: #f7f8fc;
            --card: rgba(255, 255, 255, 0.75);
            --stroke: #ccbdf4;
            --primary: #6a5cff;
            --primary-600: #5a4be6;
            --text: #2b2f43;
            --muted: #667085;
            --radius-xl: 24px;
            --radius-md: 12px;
            --shadow: 0 12px 24px rgba(62, 55, 146, 0.12);
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: ui-sans-serif, system-ui, -apple-system, sans-serif;
            color: var(--text);
            background: radial-gradient(1200px 600px at 10% 20%, #fbfbff 0%, #f1f4ff 35%, #f7f8fc 100%);
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 20px;
        }

        .scene {
            position: fixed;
            inset: 0;
            pointer-events: none;
            background: linear-gradient(rgba(92, 99, 255, 0.08) 1px, transparent 1px) 0 0 / 90px 90px,
                linear-gradient(90deg, rgba(92, 99, 255, 0.08) 1px, transparent 1px) 0 0 / 90px 90px;
        }

        .card {
            width: 100%;
            max-width: 440px;
            background: var(--card);
            backdrop-filter: blur(10px);
            border: 2px solid var(--stroke);
            border-radius: var(--radius-xl);
            box-shadow: var(--shadow);
            padding: 30px;
            text-align: center;
        }

        .company-logo {
            width: 80px;
            height: 80px;
            margin: 0 auto 20px;
            border-radius: 50%;
            border: 3px solid rgba(255, 255, 255, 0.65);
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 10px 18px rgba(62, 55, 146, 0.18);
        }

        .company-logo img {
            width: 70%;
            height: 70%;
            object-fit: contain;
        }

        .title {
            margin: 0 0 8px;
            font-size: 24px;
            font-weight: 800;
            color: var(--primary-600);
        }

        .subtitle {
            margin: 0 0 24px;
            font-size: 14px;
            color: var(--muted);
        }

        .input {
            display: flex;
            align-items: center;
            gap: 10px;
            border: 1.8px solid #d9d6f5;
            border-radius: var(--radius-md);
            background: white;
            padding: 12px 14px;
            margin: 16px 0;
            text-align: left;
        }

        .input input {
            border: 0;
            outline: none;
            width: 100%;
            font-size: 15px;
            color: var(--text);
        }

        .input svg {
            width: 20px;
            height: 20px;
            color: var(--muted);
        }

        .btn-primary {
            width: 100%;
            border: 0;
            border-radius: var(--radius-md);
            padding: 14px;
            font-weight: 700;
            font-size: 15px;
            color: white;
            background: linear-gradient(180deg, var(--primary), #5848e0);
            box-shadow: 0 10px 16px rgba(106, 92, 255, 0.28);
            cursor: pointer;
        }

        .back-link {
            display: block;
            margin-top: 20px;
            color: var(--primary-600);
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
        }
    </style>
</head>

<body>
    <div class="scene"></div>
    <div class="card">
        <div class="company-logo"><img src="../../assets/images/dp-world-logo.png" alt="Logo"></div>
        <h1 class="title">Forgot Password?</h1>
        <p class="subtitle">Enter your email address to reset your password.</p>

        <form method="POST">
            <label class="input">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                    <path d="M4 4h16v16H4z" />
                    <path d="M4 7l8 6 8-6" />
                </svg>
                <input type="email" name="email" placeholder="Enter your email" required autofocus />
            </label>
            <button class="btn-primary" type="submit">Send Reset Link</button>
        </form>
        <a href="login.php" class="back-link">Back to Sign In</a>
    </div>
    <script>
        <?php if ($error): ?>
            Swal.fire({ icon: 'error', title: 'Error', text: <?php echo json_encode($error); ?> });
        <?php endif; ?>
        <?php if ($success): ?>
            Swal.fire({ icon: 'success', title: 'Check your email', text: <?php echo json_encode($success); ?> });
        <?php endif; ?>
    </script>
</body>

</html>
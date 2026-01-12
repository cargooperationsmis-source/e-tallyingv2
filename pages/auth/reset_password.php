<?php
session_start();
require_once '../../config/db.php';

$token = $_GET['token'] ?? '';
$error = '';
$success = '';

if (empty($token)) {
    $_SESSION['error'] = 'Invalid reset link.';
    header('Location: login.php');
    exit();
}

// Verify token
$stmt = $pdo->prepare("SELECT id FROM users WHERE reset_token = :t AND reset_expires > NOW() LIMIT 1");
$stmt->execute(['t' => $token]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    $error = 'This reset link is invalid or has expired.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error) {
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($new === '' || $confirm === '') {
        $error = 'All fields are required.';
    } elseif ($new !== $confirm) {
        $error = 'Passwords do not match.';
    } elseif (strlen($new) < 8) {
        $error = 'Password must be at least 8 characters.';
    } else {
        // Update password
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $upd = $pdo->prepare("UPDATE users SET password = :p, reset_token = NULL, reset_expires = NULL, force_password_change = 0 WHERE id = :id");
        $upd->execute(['p' => $hash, 'id' => $user['id']]);

        $_SESSION['success'] = 'Password reset successfully. You can now sign in.';
        header('Location: login.php');
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Reset Password — e-Tallying System</title>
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
            --danger: #ef4444;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: sans-serif;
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
        }

        .input input {
            border: 0;
            outline: none;
            width: 100%;
            font-size: 15px;
            color: var(--text);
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

        .alert {
            padding: 12px;
            border-radius: 8px;
            background: rgba(239, 68, 68, 0.1);
            color: var(--danger);
            margin-bottom: 20px;
            font-size: 14px;
        }
    </style>
</head>

<body>
    <div class="scene"></div>
    <div class="card">
        <div class="company-logo"><img src="../../assets/images/dp-world-logo.png" alt="Logo"></div>
        <h1 class="title">Reset Password</h1>

        <?php if ($error): ?>
            <div class="alert">
                <?php echo htmlspecialchars($error); ?>
            </div>
            <p><a href="forgot_password.php" style="color: var(--primary-600); text-decoration: none;">Request a new
                    link</a></p>
        <?php else: ?>
            <p class="subtitle">Enter your new password below.</p>
            <form method="POST">
                <div class="input">
                    <input type="password" name="new_password" placeholder="New Password (min 8 chars)" required
                        minlength="8">
                </div>
                <div class="input">
                    <input type="password" name="confirm_password" placeholder="Confirm New Password" required
                        minlength="8">
                </div>
                <button class="btn-primary" type="submit">Update Password</button>
            </form>
        <?php endif; ?>
    </div>
</body>

</html>
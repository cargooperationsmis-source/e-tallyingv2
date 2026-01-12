<?php
session_start();
require_once '../../config/db.php';

// Check role access
$allowed_roles = ['Administrator', 'Super User', 'Managing Director'];
if (!isset($_SESSION['logged_in']) || !in_array($_SESSION['role'], $allowed_roles)) {
    header("Location: ../auth/login.php");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Retrieve and sanitize inputs
    $fullName = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $role = $_POST['role'] ?? '';
    $formStatus = $_POST['status'] ?? 'Inactive'; // Fallback to Inactive

    // Basic Validation
    if (empty($fullName) || empty($username) || empty($email) || empty($role)) {
        $_SESSION['error'] = "Please fill in all required fields.";
        header("Location: users.php");
        exit();
    }

    // Check for duplicates
    try {
        $check = $pdo->prepare("SELECT id FROM users WHERE username = :u OR email = :e LIMIT 1");
        $check->execute(['u' => $username, 'e' => $email]);
        if ($check->fetch()) {
            $_SESSION['error'] = "Username or Email already exists.";
            header("Location: users.php");
            exit();
        }

        // Generate Default Creds & Token
        $defaultPassword = "password123";
        $passwordHash = password_hash($defaultPassword, PASSWORD_DEFAULT);

        $activationToken = bin2hex(random_bytes(32));
        $activationExpires = date('Y-m-d H:i:s', strtotime('+24 hours'));

        $finalStatus = 'Inactive';
        $isActivated = 0;
        $forcePasswordChange = 1;

        // Insert User
        $sql = "INSERT INTO users (full_name, username, email, password, role, status, activation_token, activation_expires, is_activated, force_password_change, created_at) 
                VALUES (:name, :user, :email, :pass, :role, :status, :token, :expires, :is_active, :force_pass, NOW())";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            'name' => $fullName,
            'user' => $username,
            'email' => $email,
            'pass' => $passwordHash,
            'role' => $role,
            'status' => $finalStatus,
            'token' => $activationToken,
            'expires' => $activationExpires,
            'is_active' => $isActivated,
            'force_pass' => $forcePasswordChange
        ]);

        // Send Email
        $activationLink = "http://" . $_SERVER['HTTP_HOST'] . "/e-tallying%20v2/pages/auth/activate.php?token=" . $activationToken;

        $subject = "Welcome to e-Tallying System - Account Activation";
        $message = "Hello $fullName,\n\n";
        $message .= "Your account has been created by the administrator.\n\n";
        $message .= "Here are your login credentials:\n";
        $message .= "Username: $username\n";
        $message .= "Default Password: $defaultPassword\n\n";
        $message .= "Please click the link below to activate your account:\n";
        $message .= "$activationLink\n\n";
        $message .= "After activation, please log in and change your password immediately.\n\n";
        $message .= "Regards,\nDP World Kigali Team";

        // *** PHPMailer MIGRATION START ***
        require '../../vendor/autoload.php';
        if (file_exists('../../config/mail_config.php')) {
            require '../../config/mail_config.php';
        }

        $mail = new PHPMailer\PHPMailer\PHPMailer(true);

        try {
            // Server settings
            // If config is missing, define defaults to avoid crash, but it won't work
            if (!defined('SMTP_HOST'))
                define('SMTP_HOST', 'smtp.gmail.com');
            if (!defined('SMTP_USER'))
                define('SMTP_USER', '');
            if (!defined('SMTP_PASS'))
                define('SMTP_PASS', '');
            if (!defined('SMTP_PORT'))
                define('SMTP_PORT', 587);
            if (!defined('SMTP_FROM_NAME'))
                define('SMTP_FROM_NAME', 'e-Tallying System');

            $mail->isSMTP();
            $mail->Host = SMTP_HOST;
            $mail->SMTPAuth = true;
            $mail->Username = SMTP_USER;
            $mail->Password = SMTP_PASS;
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = SMTP_PORT;

            // Recipients
            $mail->setFrom(SMTP_USER, SMTP_FROM_NAME);
            $mail->addAddress($email, $fullName);
            // $mail->addReplyTo(SMTP_USER, 'Support');

            // Content
            $mail->isHTML(false); // Plain text is better for credentials/links validation
            $mail->Subject = $subject;
            $mail->Body = $message;

            $mail->send();
            $_SESSION['success'] = "User created successfully. Activation email sent to $email.";
        } catch (Exception $e) {
            $_SESSION['success'] = "User created, but email could not be sent. Mailer Error: {$mail->ErrorInfo}";
        }
        // *** PHPMailer MIGRATION END ***

        header("Location: users.php");
        exit();

    } catch (PDOException $e) {
        $_SESSION['error'] = "Database Error: " . $e->getMessage();
        header("Location: users.php");
        exit();
    }
} else {
    header("Location: users.php");
    exit();
}
?>
<?php
session_start();
require_once '../../config/db.php';

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $_SESSION['error'] = "All fields are required.";
        header("Location: login.php");
        exit();
    }

    try {
        // Ensure PDO fetches associative arrays
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = :username LIMIT 1");
        $stmt->execute(['username' => $username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if (strtolower(trim($user['status'])) !== 'active') {
                $_SESSION['error'] = "Your account is deactivated. Contact Admin.";
                header("Location: login.php");
                exit();
            }

            // Activation and first-login password change enforcement (when columns exist)
            $isActivated = isset($user['is_activated']) ? (int) $user['is_activated'] : 1; // default allow if column missing
            $forceChange = isset($user['force_password_change']) ? (int) $user['force_password_change'] : 0;

            if ($isActivated === 0) {
                $_SESSION['error'] = "Your account is not activated. Please check your email for the activation link.";
                header("Location: login.php");
                exit();
            }

            if ($forceChange === 1) {
                // Minimal session to allow password reset page
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['must_change_password'] = true;
                header("Location: change_password.php");
                exit();
            }

            // Normal login
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['logged_in'] = true;

            // Normalize role for comparison
            $role = strtolower(trim($user['role']));

            // Role-based redirect
            switch ($role) {
                case 'administrator':
                    header("Location: ../admin/dashboard.php");
                    break;

                case 'managing director':
                    header("Location: ../managing_director/dashboard.php");
                    break;

                case 'cfs team leader':
                    header("Location: ../team_leader/dashboard.php");
                    break;

                case 'documentation clerk':
                    header("Location: ../doc_clerk/dashboard.php");
                    break;

                case 'tally clerk':
                    header("Location: ../tally_clerk/dashboard.php");
                    break;

                case 'security controller':
                    header("Location: ../security/dashboard.php");
                    break;

                default:
                    // DEBUG: Show the actual role so we can fix the case statement
                    die("Your role is: '" . htmlspecialchars($role) . "'. This role is not linked to a dashboard. Please report this to the developer.");
                    break;
            }
            exit();

        } else {
            $_SESSION['error'] = "Invalid Username or Password.";
            header("Location: login.php");
            exit();
        }
    } catch (PDOException $e) {
        // Avoid leaking system error details in production
        $_SESSION['error'] = "System Error. Please try again.";
        // Optionally log $e->getMessage() to a file instead
        header("Location: login.php");
        exit();
    }
} else {
    header("Location: login.php");
    exit();
}

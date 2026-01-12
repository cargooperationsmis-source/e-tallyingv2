<?php
session_start();
require_once '../../config/db.php';

// If not logged in, go to login
if (!isset($_SESSION['user_id'])) {
  $_SESSION['error'] = 'Please sign in.';
  header('Location: login.php');
  exit();
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $new = $_POST['new_password'] ?? '';
  $confirm = $_POST['confirm_password'] ?? '';

  if ($new === '' || $confirm === '') {
    $error = 'All fields are required.';
  } elseif ($new !== $confirm) {
    $error = 'Passwords do not match.';
  } elseif (strlen($new) < 8) {
    $error = 'Password must be at least 8 characters.';
  } else {
    try {
      $hash = password_hash($new, PASSWORD_DEFAULT);
      $pdo->prepare('UPDATE users SET password = :p WHERE id = :id')->execute(['p' => $hash, 'id' => $_SESSION['user_id']]);

      // Clear force flag
      $pdo->prepare('UPDATE users SET force_password_change = 0 WHERE id = :id')->execute(['id' => $_SESSION['user_id']]);

      // Ensure full login session
      $stmt = $pdo->prepare('SELECT role FROM users WHERE id = :id');
      $stmt->execute(['id' => $_SESSION['user_id']]);
      $u = $stmt->fetch(PDO::FETCH_ASSOC);
      $_SESSION['logged_in'] = true;
      $_SESSION['last_activity'] = time();
      if ($u && isset($u['role'])) {
        $_SESSION['role'] = $u['role'];
      }
      unset($_SESSION['must_change_password']);

      $_SESSION['success'] = "Password changed successfully.";

      // Redirect by role
      $roleKey = strtolower(trim($_SESSION['role'] ?? ''));
      $roleRedirects = [
        'administrator' => '../admin/dashboard.php',
        'team leader' => '../team_leader/dashboard.php',
        'tally clerk' => '../tally_clerk/dashboard.php',
        'documentation clerk' => '../doc_clerk/dashboard.php',
      ];
      header('Location: ' . ($roleRedirects[$roleKey] ?? '../dashboard.php'));
      exit();
    } catch (PDOException $e) {
      $error = 'System error, please try again.';
    }
  }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Change Password — e-Tallying System</title>
  <link rel="icon" type="image/png" href="../../assets/images/dp-world-logo.png">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    :root {
      /* Theme matches login.php */
      --bg: #f7f8fc;
      --grid: rgba(92, 99, 255, 0.08);
      --card: rgba(255, 255, 255, 0.75);
      --stroke: #ccbdf4;
      --primary: #6a5cff;
      --primary-600: #5a4be6;
      --accent: #7ae3f0;
      --text: #2b2f43;
      --muted: #667085;
      --success: #17b26a;
      --danger: #ef4444;
      --shadow: 0 12px 24px rgba(62, 55, 146, 0.12);
      --radius-xl: 24px;
      --radius-md: 12px;
    }

    /* Base */
    * {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
      color: var(--text);
      background: radial-gradient(1200px 600px at 10% 20%, #fbfbff 0%, #f1f4ff 35%, #f7f8fc 100%);
      min-height: 100vh;
      overflow-x: hidden;
    }

    /* Subtle 3D grid background */
    .scene {
      position: fixed;
      inset: 0;
      pointer-events: none;
      background:
        linear-gradient(var(--grid) 1px, transparent 1px) 0 0 / 90px 90px,
        linear-gradient(90deg, var(--grid) 1px, transparent 1px) 0 0 / 90px 90px;
      filter: drop-shadow(0 1px 0 rgba(255, 255, 255, 0.35));
    }

    /* Center wrapper */
    .wrap {
      display: grid;
      place-items: center;
      min-height: 100vh;
      padding: 48px 20px;
    }

    /* Glass card */
    .card {
      width: 100%;
      max-width: 440px;
      background: var(--card);
      backdrop-filter: blur(10px);
      border: 2px solid var(--stroke);
      border-radius: var(--radius-xl);
      box-shadow: var(--shadow);
      padding: 30px;
      position: relative;
    }

    .title {
      margin-top: 0;
      margin-bottom: 8px;
      font-size: 24px;
      font-weight: 800;
      text-align: center;
      color: var(--primary-600);
    }

    .subtitle {
      margin-top: 0;
      margin-bottom: 24px;
      font-size: 14px;
      text-align: center;
      color: var(--muted);
      line-height: 1.5;
    }

    /* Form */
    form {
      margin-top: 20px;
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

    .input:focus-within {
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(106, 92, 255, 0.1);
    }

    .input input {
      border: 0;
      outline: none;
      width: 100%;
      font-size: 15px;
      color: var(--text);
      background: transparent;
    }

    .input svg {
      width: 20px;
      height: 20px;
      color: var(--muted);
    }

    .btn-primary {
      margin-top: 24px;
      width: 100%;
      border: 0;
      border-radius: var(--radius-md);
      padding: 14px 16px;
      font-weight: 700;
      font-size: 15px;
      color: white;
      background: linear-gradient(180deg, var(--primary), #5848e0);
      box-shadow: 0 10px 16px rgba(106, 92, 255, 0.28);
      cursor: pointer;
      transition: transform 0.1s;
    }

    .btn-primary:active {
      transform: translateY(1px);
    }

    .company-logo {
      width: 80px;
      height: 80px;
      margin: 0 auto 20px;
      border-radius: 50%;
      border: 3px solid rgba(255, 255, 255, 0.65);
      box-shadow: 0 10px 18px rgba(62, 55, 146, 0.18);
      background: white;
      display: flex;
      align-items: center;
      justify-content: center;
      overflow: hidden;
    }

    .company-logo img {
      width: 70%;
      height: 70%;
      object-fit: contain;
    }
  </style>
</head>

<body>
  <div class="scene"></div>

  <main class="wrap">
    <section class="card">
      <div class="company-logo">
        <img src="../../assets/images/dp-world-logo.png" alt="DP World">
      </div>
      <h1 class="title">Secure Your Account</h1>
      <p class="subtitle">Since this is your first login (or a reset), you must change your password to continue.</p>

      <form method="POST" autocomplete="off">
        <label class="input">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
          </svg>
          <input type="password" name="new_password" placeholder="New Password (min 8 chars)" required minlength="8"
            autofocus />
        </label>

        <label class="input">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
            <path d="M8 11v4"></path>
          </svg>
          <input type="password" name="confirm_password" placeholder="Confirm New Password" required minlength="8" />
        </label>

        <button class="btn-primary" type="submit">Set New Password</button>
      </form>
    </section>
  </main>

  <script>
    (function () {
      <?php if ($error): ?>
        Swal.fire({
          icon: 'error',
          title: 'Error',
          text: <?php echo json_encode($error); ?>
        });
      <?php endif; ?>
    })();
  </script>
</body>

</html>
<?php include '../../includes/footer.php'; ?>
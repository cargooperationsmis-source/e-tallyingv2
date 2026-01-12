<?php
session_start();
require_once '../../config/db.php';

if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
  $roleKey = strtolower(trim($_SESSION['role'] ?? ''));
  $roleRedirects = [
    'administrator' => '../admin/dashboard.php',
    'managing director' => '../managing_director/dashboard.php',
    'cfs team leader' => '../team_leader/dashboard.php',
    'tally clerk' => '../tally_clerk/dashboard.php',
    'documentation clerk' => '../doc_clerk/dashboard.php',
    'security controller' => '../security/dashboard.php',
  ];

  header('Location: ' . ($roleRedirects[$roleKey] ?? '../dashboard.php'));
  exit();
}

$errorMessage = '';
$successMessage = '';
$usernameInput = '';
$loginSuccess = false;
$loginRedirect = '';

if (isset($_SESSION['success'])) {
  $successMessage = $_SESSION['success'];
  unset($_SESSION['success']);
}

if (isset($_SESSION['error'])) {
  $errorMessage = $_SESSION['error'];
  unset($_SESSION['error']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $usernameInput = trim($_POST['username'] ?? '');
  $password = $_POST['password'] ?? '';

  if ($usernameInput === '' || $password === '') {
    $errorMessage = 'Please fill in both fields.';
  } else {
    try {
      $stmt = $pdo->prepare(
        'SELECT id, username, email, password, role, status, force_password_change FROM users WHERE username = :username OR email = :email LIMIT 1'
      );
      $stmt->execute([
        'username' => $usernameInput,
        'email' => $usernameInput,
      ]);
      $user = $stmt->fetch();

      if ($user && password_verify($password, $user['password'])) {
        $status = $user['status'] ?? '';
        if (strcasecmp($status, 'Active') !== 0) {
          $errorMessage = 'Your account is deactivated. Please contact the administrator.';
        } else {
          $_SESSION['user_id'] = $user['id'];
          $_SESSION['username'] = $user['username'];
          $_SESSION['role'] = $user['role'];
          $_SESSION['logged_in'] = true;
          $_SESSION['last_activity'] = time();

          // Check for forced password change
          if (!empty($user['force_password_change'])) {
            $_SESSION['must_change_password'] = true;
            header('Location: change_password.php');
            exit();
          }

          $roleKey = strtolower(trim($user['role'] ?? ''));
          $roleRedirects = [
            'administrator' => '../admin/dashboard.php',
            'managing director' => '../managing_director/dashboard.php',
            'cfs team leader' => '../team_leader/dashboard.php',
            'tally clerk' => '../tally_clerk/dashboard.php',
            'documentation clerk' => '../doc_clerk/dashboard.php',
            'security controller' => '../security/dashboard.php',
          ];

          $loginRedirect = $roleRedirects[$roleKey] ?? '../dashboard.php';
          $successMessage = 'Welcome back, ' . $user['username'] . '!';
          $loginSuccess = true;
        }
      } else {
        $errorMessage = 'Invalid username/email or password.';
      }
    } catch (PDOException $exception) {
      $errorMessage = 'System error. Please try again later.';
    }
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>e-Tallying System V 2 — Sign In</title>
  <link rel="icon" type="image/png"
    href="<?php echo 'http://' . $_SERVER['HTTP_HOST'] . '/e-tallying%20v2/assets/images/dp-world-logo.png'; ?>">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    :root {
      /* Theme */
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
      --radius-sm: 10px;
    }

    /* Base */
    * {
      box-sizing: border-box;
    }

    body {
      margin: 0;
      font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, "Noto Sans", "Liberation Sans", sans-serif;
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
      padding: 26px 24px 16px;
      position: relative;
    }

    /* Top pill brand */
    .brand-pill {
      position: absolute;
      top: -18px;
      left: 50%;
      transform: translateX(-50%);
      background: white;
      border: 2px solid var(--stroke);
      border-radius: 999px;
      padding: 8px 16px;
      display: flex;
      align-items: center;
      gap: 10px;
      box-shadow: var(--shadow);
      font-weight: 600;
      color: var(--primary-600);
    }

    .brand-pill svg {
      height: 20px;
      width: 20px;
    }

    .title {
      margin-top: 18px;
      font-size: 24px;
      font-weight: 800;
      text-align: center;
      color: var(--primary-600);
    }

    .subtitle {
      margin-top: 6px;
      font-size: 14px;
      text-align: center;
      color: var(--muted);
    }

    .alert {
      margin-top: 16px;
      padding: 12px 14px;
      border-radius: var(--radius-md);
      background: rgba(239, 68, 68, 0.12);
      color: var(--danger);
      font-size: 14px;
      text-align: center;
    }

    .alert-success {
      background: rgba(23, 178, 106, 0.12);
      color: var(--success);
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
      margin: 10px 0;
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

    .right-icon {
      cursor: pointer;
      padding: 6px;
      border-radius: 8px;
    }

    .right-icon:hover {
      background: #f2f1ff;
    }

    .links {
      display: flex;
      justify-content: space-between;
      margin-top: 8px;
      font-size: 13px;
    }

    .links a {
      color: var(--primary-600);
      text-decoration: none;
    }

    .links a:hover {
      text-decoration: underline;
    }

    .btn-primary {
      margin-top: 12px;
      width: 100%;
      border: 0;
      border-radius: var(--radius-md);
      padding: 12px 16px;
      font-weight: 700;
      font-size: 15px;
      color: white;
      background: linear-gradient(180deg, var(--primary), #5848e0);
      box-shadow: 0 10px 16px rgba(106, 92, 255, 0.28);
      cursor: pointer;
    }

    .btn-primary:active {
      transform: translateY(1px);
    }

    .agreement {
      margin-top: 10px;
      text-align: center;
      font-size: 12px;
      color: var(--muted);
    }

    .divider {
      margin: 18px 0 10px;
      display: grid;
      grid-template-columns: 1fr auto 1fr;
      align-items: center;
      gap: 10px;
      color: var(--muted);
      font-size: 12px;
    }

    .divider::before,
    .divider::after {
      content: "";
      height: 1px;
      background: #e4e0fb;
    }

    /* Social row */
    .providers {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 14px;
      margin-bottom: 8px;
    }

    .provider {
      border: 1.8px solid #d9d6f5;
      border-radius: var(--radius-md);
      background: white;
      padding: 12px 10px;
      text-align: center;
      cursor: pointer;
      transition: transform 120ms ease;
    }

    .provider:hover {
      transform: translateY(-2px);
    }

    .provider svg {
      width: 28px;
      height: 28px;
    }

    .provider .label {
      margin-top: 6px;
      font-size: 12px;
      color: var(--text);
    }

    /* Bottom membership pill */
    .member-pill {
      margin: 14px auto 4px;
      width: max-content;
      border: 2px solid var(--stroke);
      background: white;
      border-radius: 999px;
      padding: 8px 14px;
      font-size: 12px;
      color: var(--muted);
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .member-pill svg {
      width: 18px;
      height: 18px;
    }

    /* Floating concept chips — logistics */
    .chip {
      position: absolute;
      background: white;
      border: 1.6px solid #e6e3fb;
      border-radius: 999px;
      padding: 8px 12px;
      display: inline-flex;
      align-items: center;
      gap: 8px;
      box-shadow: var(--shadow);
      font-size: 13px;
      color: var(--text);
      animation: float 9s ease-in-out infinite;
    }

    .chip svg {
      width: 18px;
      height: 18px;
    }

    @keyframes float {
      0% {
        transform: translateY(0)
      }

      50% {
        transform: translateY(-8px)
      }

      100% {
        transform: translateY(0)
      }
    }

    /* Positions for chips (adjust as you like) */
    .chip.inbound {
      top: 12%;
      left: 8%;
      animation-delay: 0s;
    }

    .chip.outbound {
      top: 18%;
      right: 6%;
      animation-delay: 0.6s;
    }

    .chip.inventory {
      top: 58%;
      left: 12%;
      animation-delay: 1.2s;
    }

    .chip.tracking {
      top: 70%;
      right: 10%;
      animation-delay: 1.8s;
    }

    .chip.qr {
      top: 34%;
      left: 18%;
      animation-delay: 2.4s;
    }

    .chip.bol {
      top: 44%;
      right: 18%;
      animation-delay: 3.0s;
    }

    .chip.eta {
      bottom: 10%;
      left: 6%;
      animation-delay: 3.6s;
    }

    .chip.kpi {
      bottom: 12%;
      right: 8%;
      animation-delay: 4.2s;
    }

    /* Responsive */
    @media (max-width: 640px) {
      .chip {
        display: none;
      }

      /* hide chips on very small screens */
      .card {
        max-width: 360px;
        padding: 22px 18px;
      }
    }

    .company-logo {
      width: 96px;
      height: 96px;
      margin: 18px auto 10px;
      border-radius: 50%;
      border: 4px solid rgba(255, 255, 255, 0.65);
      box-shadow: 0 10px 18px rgba(62, 55, 146, 0.18);
      background: white;
      display: flex;
      align-items: center;
      justify-content: center;
      overflow: hidden;
    }

    .company-logo img {
      width: 80%;
      height: 80%;
      object-fit: contain;
    }
  </style>
</head>

<body>
  <div class="scene"></div>

  <!-- Floating logistics concept chips -->
  <div class="chip inbound" aria-hidden="true">
    <!-- inbound icon -->
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
      <path d="M4 7h16M6 10v7a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-7" />
      <path d="M12 3v9m0 0l-3-3m3 3l3-3" />
    </svg>
    Inbound
  </div>
  <div class="chip outbound" aria-hidden="true">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
      <path d="M4 7h16M6 10v7a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2v-7" />
      <path d="M12 3v9m0 0l3-3m-3 3l-3-3" />
    </svg>
    Outbound
  </div>
  <div class="chip inventory" aria-hidden="true">
    <!-- pallet/boxes -->
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
      <rect x="3" y="4" width="8" height="6" />
      <rect x="13" y="4" width="8" height="6" />
      <rect x="6" y="12" width="12" height="8" />
      <path d="M3 22h18" />
    </svg>
    Inventory
  </div>
  <div class="chip tracking" aria-hidden="true">
    <!-- track/truck -->
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
      <path d="M3 15h10l3-4h3v4" />
      <circle cx="7" cy="19" r="2" />
      <circle cx="17" cy="19" r="2" />
    </svg>
    Tracking
  </div>
  <div class="chip qr" aria-hidden="true">
    <!-- QR/Barcode -->
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
      <path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4z" />
      <path d="M14 14h3v3h-3zM17 17h3v3" />
    </svg>
    QR / Barcode
  </div>
  <div class="chip bol" aria-hidden="true">
    <!-- bill of lading -->
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
      <path d="M7 3h8l4 4v14H7z" />
      <path d="M15 3v4h4" />
      <path d="M9 10h6M9 14h6M9 18h4" />
    </svg>
    Bill of Lading
  </div>
  <div class="chip eta" aria-hidden="true">
    <!-- clock -->
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
      <circle cx="12" cy="12" r="9" />
      <path d="M12 7v5l3 2" />
    </svg>
    ETA
  </div>
  <div class="chip kpi" aria-hidden="true">
    <!-- chart -->
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
      <path d="M3 20h18" />
      <rect x="5" y="12" width="3" height="6" />
      <rect x="10" y="9" width="3" height="9" />
      <rect x="15" y="6" width="3" height="12" />
    </svg>
    KPIs
  </div>

  <main class="wrap">
    <section class="card" role="dialog" aria-labelledby="title" aria-describedby="subtitle">
      <div class="brand-pill" aria-hidden="true">
        <!-- Simple logo -->
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
          <circle cx="7" cy="12" r="3" />
          <circle cx="17" cy="12" r="3" />
          <path d="M10 12h4" />
        </svg>
        e-Tallying
      </div>

      <!--<h1 id="title" class="title">Welcome!</h1>-->
      <div class="company-logo" role="img" aria-label="DP World Kigali logo">
        <img src="../../assets/images/DP Logo.gif" alt="DP World Kigali" />
      </div>
      <!--<p id="subtitle" class="subtitle">Sign in to manage warehouse ops, shipments, and real‑time tracking.</p>-->

      <form method="POST" autocomplete="off" novalidate>
        <!-- Email/Username -->
        <label class="input" aria-label="Email or Username">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
            <path d="M4 4h16v16H4z" />
            <path d="M4 7l8 6 8-6" />
          </svg>
          <input type="text" name="username" autocomplete="username" placeholder="Email ID / Username"
            value="<?php echo htmlspecialchars($usernameInput); ?>" required />
        </label>

        <!-- Password -->
        <label class="input" aria-label="Password">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
            <rect x="4" y="10" width="16" height="10" rx="2" />
            <path d="M8 10V7a4 4 0 0 1 8 0v3" />
          </svg>
          <input type="password" name="password" autocomplete="current-password" placeholder="Password" required />
        </label>

        <div class="links">
          <a href="forgot_password.php">Forgot Password?</a>
          <a href="#" id="helpLink">Need Help?</a>
        </div>

        <button class="btn-primary" type="submit">Sign In</button>

        <p class="agreement">
          By signing in, you agree to the <a href="/privacy" class="link" aria-disabled="true">Privacy Statement</a> and
          <a href="/terms" class="link" aria-disabled="true">Terms of Service</a>.
        </p>

        <div class="divider"><span>or sign in with</span></div>

        <div class="providers">
          <!-- QR / Badge -->
          <a href="#" class="provider" id="qrLogin" role="button" aria-label="Sign in with QR/Badge"
            onclick="return false;">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
              <path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4z" />
              <path d="M14 14h3v3h-3zM17 17h3v3" />
            </svg>
            <div class="label">QR / Badge</div>
          </a>
          <!-- Google -->
          <a href="#" class="provider" id="googleLogin" role="button" aria-label="Sign in with Google"
            onclick="return false;">
            <!-- simple multi-color ring (neutral placeholder) -->
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
              <circle cx="12" cy="12" r="9" stroke="#4285F4" />
              <path d="M12 3a9 9 0 1 1 0 18" stroke="#EA4335" />
              <path d="M3 12a9 9 0 0 1 9-9" stroke="#FBBC05" />
              <path d="M12 21a9 9 0 0 1-9-9" stroke="#34A853" />
            </svg>
            <div class="label">Google</div>
          </a>
          <!-- Microsoft -->
          <a href="#" class="provider" id="msLogin" role="button" aria-label="Sign in with Microsoft"
            onclick="return false;">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
              <rect x="4" y="4" width="8" height="8" fill="#f35325" stroke="none" />
              <rect x="12" y="4" width="8" height="8" fill="#81bc06" stroke="none" />
              <rect x="4" y="12" width="8" height="8" fill="#05a6f0" stroke="none" />
              <rect x="12" y="12" width="8" height="8" fill="#ffba08" stroke="none" />
            </svg>
            <div class="label">Microsoft</div>
          </a>
        </div>
      </form>

      <div class="member-pill" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
          <circle cx="12" cy="12" r="9" />
          <path d="M8 12h8M12 8v8" />
        </svg>
        Member of Kigali Logistics Platform
      </div>
    </section>
  </main>

  <script>
    // Reserved for future provider integrations

    // Help Modal Logic
    document.getElementById('helpLink').addEventListener('click', function (e) {
      e.preventDefault();
      Swal.fire({
        title: '<strong>e-Tallying System Overview</strong>',
        icon: 'info',
        html:
          '<div style="text-align: left; font-size: 14px; line-height: 1.6;">' +
          '<p>Welcome to the <strong>DP World Kigali e-Tallying System (V2.0)</strong>.</p>' +
          '<p>This platform manages the end-to-end cargo handling process, including:</p>' +
          '<ul style="margin-bottom: 15px;">' +
          '<li><strong>Roster Management:</strong> Scheduling and team allocation.</li>' +
          '<li><strong>Tallying Operations:</strong> Real-time container and cargo tracking.</li>' +
          '<li><strong>Documentation:</strong> Automated reporting and approval workflows.</li>' +
          '</ul>' +
          '<p><strong>Login Instructions:</strong></p>' +
          '<p>Enter your assigned <strong>Username</strong> or <strong>Email ID</strong> and <strong>Password</strong> to access the system.</p>' +
          '<hr style="margin: 15px 0; border-top: 1px solid #eee;">' +
          '<p style="font-size: 13px; color: #666;">For technical support or account issues, please contact the System Administrator at <a href="mailto:support@dpworld.com">support@dpworld.com</a>.</p>' +
          '</div>',
        width: 600,
        showCloseButton: true,
        focusConfirm: false,
        confirmButtonText: 'Got it!',
        confirmButtonColor: '#6a5cff'
      });
    });
  </script>

  <script>
    (function () {
      <?php if ($errorMessage): ?>
        Swal.fire({
          icon: 'error',
          title: 'Login failed',
          text: <?php echo json_encode($errorMessage); ?>
        });
      <?php endif; ?>

      <?php if ($loginSuccess): ?>
        Swal.fire({
          icon: 'success',
          title: 'Welcome!',
          text: <?php echo json_encode($successMessage ?: 'Login successful.'); ?>,
          timer: 1800,
          showConfirmButton: false
        }).then(() => {
          window.location.href = <?php echo json_encode($loginRedirect ?: '../dashboard.php'); ?>;
        });
      <?php elseif ($successMessage): ?>
        Swal.fire({
          icon: 'success',
          title: 'Success',
          text: <?php echo json_encode($successMessage); ?>
        });
      <?php endif; ?>
    })();
  </script>

</body>

</html>

<?php include '../../includes/footer.php'; ?>
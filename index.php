<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect to dashboard/login if already logged in or checking session
if (isset($_SESSION['user_id'])) {
    // Optional: Add a small delay or check validity effectively
    header('Location: ./pages/auth/login.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DP World Kigali - E-Tallying System</title>
    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="assets/icons/app-icon.svg">

    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --primary: #1e3a8a;
            /* Deep Blue */
            --secondary: #3b82f6;
            /* Bright Blue */
            --accent: #60a5fa;
            --white: #ffffff;
            --text-muted: #94a3b8;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            height: 100vh;
            width: 100vw;
            overflow: hidden;
            background: radial-gradient(circle at top right, #1e3a8a, #0f172a);
            display: flex;
            justify-content: center;
            align-items: center;
            color: var(--white);
            position: relative;
        }

        /* Abstract Background Shapes */
        .bg-shape {
            position: absolute;
            border-radius: 50%;
            filter: blur(80px);
            opacity: 0.4;
            z-index: 0;
        }

        .shape-1 {
            width: 400px;
            height: 400px;
            background: var(--secondary);
            top: -100px;
            right: -100px;
            animation: float 6s ease-in-out infinite;
        }

        .shape-2 {
            width: 300px;
            height: 300px;
            background: #4f46e5;
            bottom: -50px;
            left: -50px;
            animation: float 8s ease-in-out infinite reverse;
        }

        /* Glassmorphism Card */
        .splash-card {
            position: relative;
            z-index: 10;
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 24px;
            padding: 3rem 4rem;
            text-align: center;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            max-width: 450px;
            width: 90%;
            animation: slideUp 0.8s cubic-bezier(0.16, 1, 0.3, 1);
        }

        .logo-container {
            margin-bottom: 2rem;
            position: relative;
        }

        .logo {
            width: 180px;
            height: auto;
            object-fit: contain;
            filter: drop-shadow(0 4px 6px rgba(0, 0, 0, 0.1));
        }

        .app-title {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            letter-spacing: -0.025em;
            background: linear-gradient(135deg, #fff 0%, #cbd5e1 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .app-subtitle {
            font-size: 0.875rem;
            color: var(--text-muted);
            margin-bottom: 2.5rem;
            font-weight: 300;
            letter-spacing: 0.05em;
        }

        /* Custom Loader */
        .loader-container {
            width: 100%;
            height: 4px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 2px;
            overflow: hidden;
            position: relative;
        }

        .loader-bar {
            position: absolute;
            top: 0;
            left: 0;
            height: 100%;
            width: 100%;
            background: linear-gradient(90deg, var(--secondary), var(--accent));
            border-radius: 2px;
            transform-origin: left;
            animation: load 25s cubic-bezier(0.65, 0, 0.35, 1) forwards;
        }

        .status-text {
            margin-top: 1rem;
            font-size: 0.75rem;
            color: rgba(255, 255, 255, 0.5);
            animation: pulse 2s infinite;
        }

        .footer {
            position: absolute;
            bottom: 20px;
            font-size: 0.75rem;
            color: rgba(255, 255, 255, 0.3);
            text-transform: uppercase;
            letter-spacing: 0.1em;
            text-align: center;
            width: 100%;
            padding: 0 20px;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .splash-card {
                padding: 2.5rem 2rem;
                width: 85%;
            }

            .logo {
                width: 150px;
            }

            .app-title {
                font-size: 1.25rem;
            }

            .shape-1 {
                width: 250px;
                height: 250px;
                top: -50px;
                right: -50px;
            }

            .shape-2 {
                width: 200px;
                height: 200px;
                bottom: -30px;
                left: -30px;
            }
        }

        @media (max-width: 480px) {
            .splash-card {
                padding: 2rem 1.5rem;
                width: 90%;
            }

            .logo {
                width: 130px;
            }

            .app-title {
                font-size: 1.1rem;
            }

            .app-subtitle {
                font-size: 0.8rem;
                margin-bottom: 2rem;
            }

            .shape-1 {
                width: 180px;
                height: 180px;
                filter: blur(60px);
            }

            .shape-2 {
                width: 150px;
                height: 150px;
                filter: blur(60px);
            }
        }

        /* Animations */
        @keyframes float {

            0%,
            100% {
                transform: translate(0, 0);
            }

            50% {
                transform: translate(30px, 20px);
            }
        }

        @keyframes slideUp {
            from {
                transform: translateY(40px);
                opacity: 0;
            }

            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        @keyframes load {
            0% {
                transform: scaleX(0);
            }

            100% {
                transform: scaleX(1);
            }
        }

        @keyframes pulse {

            0%,
            100% {
                opacity: 0.5;
            }

            50% {
                opacity: 0.8;
            }
        }
    </style>
</head>

<body>

    <div class="bg-shape shape-1"></div>
    <div class="bg-shape shape-2"></div>

    <div class="splash-card">
        <div class="logo-container">
            <img src="assets/images/DP_World_2021_logo.png" alt="DP World Logo" class="logo">
        </div>

        <h1 class="app-title">E-Tallying System</h1>
        <p class="app-subtitle">Tech on Freight, Speed is Matter</p>

        <div class="loader-container">
            <div class="loader-bar"></div>
        </div>
        <div class="status-text">Initializing Secure Connection...</div>
    </div>

    <div class="footer"> Copyright &copy;
        <?php echo date('Y'); ?> DP World Kigali
    </div>

    <script>
        // Simulate loading time, then redirect
        document.addEventListener('DOMContentLoaded', () => {
            const statusText = document.querySelector('.status-text');

            setTimeout(() => {
                statusText.textContent = "Loading Resources...";
            }, 5000);

            setTimeout(() => {
                statusText.textContent = "Ready...";
            }, 24000);

            setTimeout(() => {
                window.location.href = './pages/auth/login.php';
            }, 15000);
        });
    </script>

</body>

</html>
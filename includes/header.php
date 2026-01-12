<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DP World Kigali - E-Tallying System</title>

    <link rel="icon" type="image/png"
        href="<?php echo 'http://' . $_SERVER['HTTP_HOST'] . '/e-tallying%20v2/assets/images/DP Logo.png'; ?>">

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <!-- Custom CSS -->
    <link rel="stylesheet"
        href="<?php echo 'http://' . $_SERVER['HTTP_HOST'] . '/e-tallying%20v2/assets/css/style.css'; ?>">

    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const logoutLinks = document.querySelectorAll('[data-logout-confirm]');
            if (!logoutLinks.length) {
                return;
            }

            if (!document.getElementById('logout-confirm-styles')) {
                const head = document.head || document.getElementsByTagName('head')[0];
                if (head) {
                    const style = document.createElement('style');
                    style.id = 'logout-confirm-styles';
                    style.textContent = `
                        .logout-confirm-popup {
                            border-radius: 18px !important;
                            padding: 2.75rem 2.15rem 2.25rem !important;
                            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.18) !important;
                        }

                        .logout-confirm-icon {
                            display: flex;
                            justify-content: center;
                            margin-bottom: 1.5rem;
                        }

                        .logout-confirm-icon-circle {
                            width: 82px;
                            height: 82px;
                            border-radius: 50%;
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            border: 3px solid #0f172a;
                            background: #f8fafc;
                            color: #2563eb;
                            font-size: 32px;
                        }

                        .logout-confirm-title {
                            font-size: 1.7rem !important;
                            font-weight: 700 !important;
                            color: #1f2937 !important;
                            margin-top: 0.35rem !important;
                        }

                        .logout-confirm-text,
                        .logout-confirm-description {
                            color: #4b5563 !important;
                            font-size: 1rem !important;
                            margin-top: 0.85rem !important;
                        }

                        .logout-confirm-btn,
                        .logout-cancel-btn {
                            border: none !important;
                            border-radius: 12px !important;
                            padding: 0.75rem 1.85rem !important;
                            font-weight: 600 !important;
                            font-size: 0.95rem !important;
                            transition: transform 0.2s ease, box-shadow 0.2s ease !important;
                        }

                        .logout-confirm-btn {
                            background: #ef4444 !important;
                            color: #ffffff !important;
                            box-shadow: 0 16px 30px rgba(239, 68, 68, 0.25) !important;
                        }

                        .logout-confirm-btn:hover {
                            transform: translateY(-1px) !important;
                            box-shadow: 0 20px 38px rgba(239, 68, 68, 0.28) !important;
                        }

                        .logout-cancel-btn {
                            background: #e5e7eb !important;
                            color: #6b7280 !important;
                        }

                        .logout-cancel-btn:hover {
                            transform: translateY(-1px) !important;
                            background: #d1d5db !important;
                        }

                        .logout-confirm-popup .swal2-close,
                        .logout-confirm-close {
                            color: #b0b8c5 !important;
                            transition: color 0.2s ease;
                        }

                        .logout-confirm-popup .swal2-close:hover,
                        .logout-confirm-close:hover {
                            color: #111827 !important;
                        }

                        @media (max-width: 575px) {
                            .logout-confirm-popup {
                                padding: 2.25rem 1.7rem 2rem !important;
                            }

                            .logout-confirm-btn,
                            .logout-cancel-btn {
                                width: 100% !important;
                                margin: 0.25rem 0 !important;
                            }
                        }
                    `;
                    head.appendChild(style);
                }
            }

            logoutLinks.forEach(function (link) {
                link.addEventListener('click', function (event) {
                    event.preventDefault();

                    Swal.fire({
                        width: 420,
                        title: 'Confirm Logout',
                        html: '<p class="logout-confirm-description">Are you sure you want to log out of your account?</p>',
                        iconHtml: '<div class="logout-confirm-icon"><div class="logout-confirm-icon-circle"><i class="fa fa-arrow-right-from-bracket"></i></div></div>',
                        showCancelButton: true,
                        confirmButtonText: '<i class="fa fa-arrow-right-from-bracket me-2"></i>Logout',
                        cancelButtonText: '<i class="fa fa-times me-2"></i>Cancel',
                        buttonsStyling: false,
                        reverseButtons: true,
                        focusCancel: true,
                        showCloseButton: true,
                        customClass: {
                            popup: 'logout-confirm-popup',
                            title: 'logout-confirm-title',
                            htmlContainer: 'logout-confirm-text',
                            confirmButton: 'logout-confirm-btn',
                            cancelButton: 'logout-cancel-btn',
                            closeButton: 'logout-confirm-close'
                        }
                    }).then(function (result) {
                        if (result.isConfirmed) {
                            window.location.href = link.href;
                        }
                    });
                });
            });
        });
    </script>
</head>

<body>
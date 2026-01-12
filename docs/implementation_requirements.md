# e-Tallying v2: System Implementation Requirements

To ensure optimal performance and security of the Warehouse Management System, the following requirements must be met.

## 1. Server-Side Requirements (Backend)
*   **Operating System**: Linux (Ubuntu 20.04+ recommended) or Windows Server with XAMPP/WAMP.
*   **Web Server**: Apache 2.4+ or Nginx.
*   **PHP Version**: 7.3 or higher (PHP 8.x recommended).
    *   *Required Extensions*: PDO, PDO_MYSQL, MBSTRING, GD (for image processing).
*   **Database**: MySQL 5.7+ or MariaDB 10.3+.

## 2. Security Requirements (Network)
*   **SSL Certificate**: **CRITICAL** for live video scanning. A valid SSL (HTTPS) is required to enable integrated browser camera access.
*   **Firewall**: Ports 80 (HTTP) and 443 (HTTPS) must be open.

## 3. Client-Side Requirements (Devices)
*   **Browser**: Modern versions of Google Chrome (recommended), Safari (iOS), or Firefox.
*   **Tally & Security Devices**: 
    *   Mobile smartphones or tablets with at least an 8MP rear camera.
    *   Internet connectivity (Wi-Fi or 4G/5G).
*   **Printing**: Thermal label printers supported via browser print dialog.

## 4. Storage Requirements
*   **Disk Space**: Initial 2GB for code and database, plus scalable storage for cargo photo attachments (recommend minimum 50GB for production).

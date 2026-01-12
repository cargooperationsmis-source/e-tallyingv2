# e-Tallying v2: Technical Implementation Requirements ⚙️

To ensure the e-Tallying v2 system operates with maximum efficiency and reliability, the following hardware and software requirements must be met.

---

## 🖥️ 1. Software Environment (Server-Side)
The application is built on a modern LAMP/WAMP stack.

- **Operating System**: Linux (Ubuntu 20.04+ recommended) or Windows Server (using XAMPP/WAMP).
- **Web Server**: Apache 2.4+
- **PHP Version**: 7.4 or higher (Compatible with PHP 8.x)
    - *Required Extensions*: PDO, OpenSSL, GD (for image/barcode processing).
- **Database**: MySQL 5.7+ or MariaDB 10.4+
- **SSL Certificate**: Required for camera access (HTTPS is mandatory for the `Html5Qrcode` library).

---

## 📱 2. Hardware Requirements (Client-Side)
The system is optimized for mobile/tablet usage on the warehouse floor.

#### 1. Operations Tablets (Tally Clerks)
- **Device**: Android or iOS Tablet (10" screen recommended).
- **Camera**: Rear camera with at least 8MP and Auto-focus.
- **Usage**: Cargo reception, offloading, and pallet assignment.

#### 2. Zebra Handhelds (Cargo Security)
- **Device**: **Zebra Rugged Mobile Computer** (e.g., TC21/TC26 or TC52/TC57).
- **Scanner**: Integrated industrial 1D/2D scan engine for high-volume scanning.
- **Usage**: **Real-time cargo movement monitoring**, gate control, and floor patrols.
- **Durability**: IP67 rated for dust and water resistance; drop-tested for warehouse concrete.

#### 3. General Connectivity
- **Connectivity**: Stable Wi-Fi 5/6 or LTE with seamless roaming.
- **Battery**: Minimum 5000mAh for full-shift operation (Hot-swappable batteries recommended for Zebra devices).

### 🖨️ Barcode Printing (Doc Clerk / Office)
- **Printer**: Thermal Barcode Printer (e.g., Zebra, Honeywell, or TSC).
- **Connectivity**: Network-enabled (LAN/Wi-Fi) or USB connected to a workstation.
- **Labels**: Standard 50mm x 25mm (or 2" x 1") adhesive thermal labels.

---

## 🌐 3. Networking & Connectivity
High-performance warehouse operations require consistent network availability.

- **Warehouse Wi-Fi**: Full coverage (mesh network) across all aisles to prevent scanning drops.
- **Internal Network**: 100Mbps/1Gbps LAN for the server connection.
- **Internet Access**: Required for initial library loading (CDN) and potential cloud backups.

---

## 🛡️ 4. Security & Compliance
- **Authentication**: Role-based access control (RBAC) enforced via PHP sessions.
- **Data Protection**: Regular backup of the `e_tallying_v2` database (Recommended every 24 hours).
- **Device Locking**: Tablets should be locked to a "Kiosk Mode" or specific browser to prevent unauthorized system usage.

---
*For infrastructure setup assistance, please consult the DP World IT Infrastructure Team.*

# 📦 e-Tallying v2 - DP World Kigali

**e-Tallying v2** is a professional, web-based Warehouse Management System (WMS) designed to modernize cargo reception, tracking, and security operations at DP World Kigali.

## 🚀 Key Features
- **Integrated Camera Scanning**: High-speed barcode scanning directly on tablets/Zebra mobiles via `Html5Qrcode`.
- **Real-Time Dashboards**: Automatic 10-second data synchronization for all operational roles.
- **Role-Based Access Control (RBAC)**: Specialized interfaces for MD, Ops Manager, Tally Clerks, Doc Clerks, and Security.
- **Smart Capacity Management**: Visual floor-space monitoring and automatic location recovery on exit.
- **Premium UI/UX**: Designed with a focus on speed, clarity, and industrial reliability.

## 🛠️ Technology Stack
- **Frontend**: HTML5, Vanilla CSS, JavaScript (ES6+), Bootstrap 5.
- **Backend**: PHP 7.4+
- **Database**: MySQL / MariaDB
- **Libraries**: 
    - [Html5Qrcode](https://github.com/mebjas/html5-qrcode) (Scanning)
    - [Font Awesome 6](https://fontawesome.com/) (Icons)
    - [SweetAlert2](https://sweetalert2.github.io/) (Alerts)

## 📂 Project Structure
```text
e-tallying v2/
├── assets/          # CSS, JS, and Image assets
├── config/          # Database configuration (db.php)
├── includes/        # Global header/footer and shared components
├── pages/
│   ├── auth/        # Login and Authentication
│   ├── tally_clerk/ # Offloading and Reception
│   ├── doc_clerk/   # Pallet and Capacity Management
│   ├── security/    # Movement and Exit Verification
│   └── team_leader/ # Approvals and Roster Management
└── README.md        # Technical Documentation
```

## ⚙️ Quick Start / Installation
1.  **Clone the Repository**: Place the project folder in your local web server root (e.g., `htdocs` for XAMPP).
2.  **Database Setup**:
    - Create a database named `e_tallying_v2`.
    - Import the provided SQL schema (if available).
3.  **Configuration**: 
    - Edit `config/db.php` with your local database credentials.
4.  **HTTPS (Required)**: 
    - Camera scanning requires a secure context. Ensure your server uses HTTPS or access via `localhost` for development.

## 🔮 Future Roadmap
- **Client Portal**: Self-service tracking for cargo owners.
- **SMS Notifications**: Automated real-time alerts via **Intouch Communications** or **MISTA LLC**.

---
*Developed for DP World Kigali - Advanced Agentic Coding Project.*

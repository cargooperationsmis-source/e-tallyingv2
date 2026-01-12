# e-Tallying v2: Comprehensive User Manual 📘

Welcome to the official User Manual for the **DP World Kigali e-Tallying System (Version 2.0)**. This system is designed to streamline warehouse operations through digital cargo tracking, real-time capacity management, and camera-based barcode verification.

---

## 👥 User Roles & Permissions

| Role | Primary Responsibility | Key Features |
| :--- | :--- | :--- |
| **Administrator** | System Oversight | User management, performance audits, system configuration. |
| **Managing Director** | Strategic Oversight | **Real-time executive dashboard**, multi-site monitoring, business KPIs. |
| **Operation Manager** | Tactical Monitoring | **Live operations wallboard**, throughput tracking, capacity alerts. |
| **Team Leader** | Operational Coordination | Roster scheduling, tally sheet approvals, cargo assignment. |
| **Tally Clerk** | Cargo Reception | Barcode generation, offloading cargo, consignee assignment. |
| **Doc Clerk** | Inventory Management | Pallet location assignment, capacity monitoring. |
| **Security** | Movement Verification | Placement confirmation, physical verification control, exit cargo release. |

---

## 📦 1. Tally Clerk: Offloading & Reception
The Tally Clerk is the first point of contact for incoming cargo.

### Step-by-Step Workflow:
1.  **Dashboard**: Monitor active offloading sessions.
2.  **Add Container**: Register master container details and consignee information.
3.  **Cargo Scanning**: Generate and print barcodes for individual cargo items.
4.  **Offloading**: Use the `offloading.php` interface to record weight, package types, and cleaning agency requirements.
5.  **Submission**: Complete the tally sheet and submit it for Team Leader approval.

---

## 🏗️ 2. Doc Clerk: Pallet & Capacity Management
Ensures optimal utilization of warehouse floor space.

### Key Workflows:
1.  **Pallet Management**: Assign offloaded cargo to specific pallet bins (e.g., A1, B4).
2.  **Live Capacity**: Monitor the "Live Capacity" card to identify available floor space at a glance.
3.  **Release Capacity**: Manually clear space when cargo is consolidated or moved.

---

## 🛡️ 3. Security: Verification & Control
The final gatekeeper for cargo accuracy and security.

### 📷 Placement Verification
- **Purpose**: Confirms cargo is in the correct pallet bin assigned by the Doc Clerk.
- **Action**: Click "Verify" to open the **Zebra handheld scanner** (or tablet camera), scan the cargo barcode, and confirm placement.

### 🛡️ Physical Verification Control
- **Purpose**: Tracks cargo moving out for physical inspection and its return.
- **Scanning**: Use the "Sent for Verification" or "Returned" pill-inputs to update status instantly.

### 🚛 Exit Cargo Control
- **Purpose**: The final step before cargo leaves the warehouse.
- **Action**: Scan the barcode at the gate. This automatically marks the cargo as 'Exited' and **frees up the pallet position** in the system.

---

## 📋 4. Team Leader: Approvals & Roster
Manages the workforce and validates operational data.

### Approvals:
- Review submitted Tally Sheets.
- Check for discrepancies in weight or package count.
- Approve/Reject entries to trigger finalized inventory records.

### Roster Management:
- Assign Clerks to specific shifts (Morning/Evening).
- Color-coded schedule view for easy workforce visibility.

---

## 📈 5. Executive & Operational Oversight
Designed for the **Managing Director** and **Operation Manager**.

### Real-Time Monitoring Dashboards:
- **Executive View**: High-level summaries of total cargo volume, revenue-impacting KPIs, and daily throughput.
- **Operations Wallboard**: Live tracking of current offloading sessions, security verification speed, and critical capacity alerts.
- **Visual Analytics**: Interactive charts showing warehouse utilization trends over time.

---

## 💡 Pro-Tips for all Users
- **Smart Refresh**: The system refreshes every 10 seconds automatically. It will pause if you are typing or have a scanner open.
- **Industrial Scanning**: Use the **Zebra handheld scanner** (or tablet camera) for all barcode entries to for maximum speed and accuracy.
- **Sidebar**: Use the sidebar to toggle between different modules quickly.

---
*For technical support, please contact the IT Administrator.*

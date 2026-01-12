# e-Tallying v2: Implementation Calendar & Roles Matrix

> **Proposal for Management Approval**
>
> **Project Goal:** Seamless transition to e-Tallying v2 with zero operational downtime.
> **Total Duration:** 4 Weeks + Post-Launch Support

---

## 📅 Implementation Calendar

### **Week 1: Infrastructure & Data Setup**

**Goal:** Prepare the technical and physical foundation.

| Day     | Task                                                                    | Primary Responsibility | Support Required                             |
| :------ | :---------------------------------------------------------------------- | :--------------------- | :------------------------------------------- |
| **Mon** | **Server Deployment**: Finalize LAMP stack & Database setup.            | **IT Support**         | Verify `e_tallying_v2` database access.      |
| **Tue** | **Hardware Procurement**: Approve purchase of Tablets & Zebra Scanners. | **Procurement**        | **Finance Manager** (Budget release).        |
| **Wed** | **Network Audit**: Stress-test Warehouse Wi-Fi (Mesh coverage).         | **IT Support**         | **Ops Manager** (Access to warehouse areas). |
| **Thu** | **Device Configuration**: Install Kiosk Mode & Printers.                | **IT Support**         | **Procurement** (Asset tagging).             |
| **Fri** | **Data Migration**: Import existing cargo/pallet data.                  | **IT Support**         | **Ops Manager** (Data validation).           |

---

### **Week 2: Staff Training & Simulation**

**Goal:** Empower the workforce and validate workflows.

| Day     | Task                                                            | Primary Responsibility | Support Required                          |
| :------ | :-------------------------------------------------------------- | :--------------------- | :---------------------------------------- |
| **Mon** | **Training Materials**: Print guides & set up demo environment. | **Ops Manager**        | **Admin** (Logistics).                    |
| **Tue** | **Clerk Training**: Workshops for Tally & Doc Clerks.           | **Ops Manager**        | **HR** (Scheduling).                      |
| **Wed** | **Security Training**: Scanner usage & gate control flows.      | **Security Chief**     | **IT Support** (Demo devices).            |
| **Thu** | **Dry Run 1**: "Mock" offloading in controlled area.            | **Ops Manager**        | **IT Support** (On-site troubleshooting). |
| **Fri** | **Dry Run 2**: Full team simulation & issue logging.            | **Ops Manager**        | **MD** (Observation/Approval).            |

---

### **Week 3: Pilot Launch (Hybrid Mode)**

**Goal:** Live validation with 25% of volume.

| Day         | Task                                                           | Primary Responsibility | Support Required                   |
| :---------- | :------------------------------------------------------------- | :--------------------- | :--------------------------------- |
| **Mon**     | **Go-Live (Pilot)**: Process 25% of containers on v2.          | **Ops Manager**        | **IT Support** (Standby).          |
| **Tue-Thu** | **Feedback Loop**: Daily briefing with Team Leaders.           | **Ops Manager**        | **IT Support** (Quick fixes).      |
| **Fri**     | **Performance Review**: Data accuracy check vs Physical Stock. | **Ops Manager**        | **Finance Manager** (Audit check). |

---

### **Week 4: Full System Rollout**

**Goal:** 100% digital operations.

| Day         | Task                                                   | Primary Responsibility | Support Required                    |
| :---------- | :----------------------------------------------------- | :--------------------- | :---------------------------------- |
| **Mon**     | **Full Cutover**: Stop legacy logs; v2 is sole source. | **MD**                 | **All Departments**.                |
| **Tue-Thu** | **Monitoring**: Real-time dashboard checks.            | **Ops Manager**        | **IT Support** (Server monitoring). |
| **Fri**     | **Project Closure**: Final Report & celebration.       | **MD**                 | **HR** (Team recognition).          |

---

## 👥 Roles & Responsibilities Matrix

This matrix defines the specific support required from each key stakeholder to ensure project success.

### 1. Managing Director (MD)

- **Role:** Project Sponsor & Final Authority.
- **Key Actions:**
  - Approve the final budget and implementation timeline.
  - Observe the "Dry Run" in Week 2 to give the "Go" signal for Pilot.
  - Announce Full Cutover in Week 4 to enforce adoption.

### 2. Operations Manager

- **Role:** Project Owner (Functional).
- **Key Actions:**
  - Validate migrated data (Week 1).
  - Lead all training workshops and dry runs (Week 2).
  - Manage the daily feedback loop during Pilot (Week 3).
  - Ensure physical stock aligns with the new digital "Live Capacity" dashboard.

### 3. Finance Manager

- **Role:** Budget & Audit Control.
- **Key Actions:**
  - **Week 1**: Expedite approval for hardware purchases (Tablets/Scanners) to avoid delays.
  - **Week 3**: detailed audit of the pilot data to ensure the digital tally matches financial billing records.

### 4. IT Support Team

- **Role:** Technical Enabler.
- **Key Actions:**
  - **Week 1**: Deploy Server, SSL Certificates, and Wi-Fi Stress Test.
  - **Week 1**: Configure Hardware (Kiosk mode, Barcode Printers).
  - **All Weeks**: Provide on-site standby support during Training and Go-Live.
  - **Ongoing**: Database backups (every 24h) and Security updates.

### 5. Procurement

- **Role:** Asset Acquisition.
- **Key Actions:**
  - Source quoted hardware (Samsung Tablets / Zebra Scanners) immediately upon approval (Week 1).
  - Manage warranties and asset tagging for all new devices.
  - Maintain a stock of spare batteries and thermal paper.

# e-Tallying v2: System Process Workflow

This document outlines the standard operating procedures and data journey within the e-Tallying v2 Warehouse Management System.

## 1. Container Arrival & Assignment

- **Documentation Clerk**: Enters the container manifest details into the system (Container No, Declaration No, Load Type, etc.).
- **CFS Team Leader**: Reviews pending containers and assigns them to an available **Tally Clerk** based on the roster.

## 2. Offloading Process

- **Tally Clerk**:
  - Accesses "My Containers" to see assigned tasks.
  - Initiates offloading.
  - Scans **Warehouse Bin Locations** to verify storage area.
  - Enters **Cargo Details**: Consignee Name, Description, Quantity, Weight, and Package Type.
  - **Print Barcode Labels**: Prints barcode labels for labelling a pallet to enable cargo locating and tracing in the warehouse.
  - Captures **Attachments**: Take photos or upload documents for each cargo item.
  - Submits the cargo record for approval.

## 3. Review & Approval

- **CFS Team Leader**:
  - Monitors real-time offloading progress.
  - Reviews submitted cargo entries.
  - Approves or rejects entries based on accuracy and physical evidence (attachments).

## 4. Security Verification (Scanner-Driven)

- **Security Controller**:
  - **Verify Placement**: Scans cargo barcodes to confirm they are stored in the correct assigned bin.
  - **Physical Verification**: Periodic checks using the scanner to ensure cargo integrity.
  - **Exit Verification**: Final scanner check before cargo is dispatched from the warehouse.

## 5. Oversight & Reporting

- **Managing Director**: Accesses high-level dashboards for operational insights, container turnaround times, and staff performance.
- **Operations Manager**: Enables real-time control and identification of bottleneck points in offloading and security workflows to optimize throughput.
- **Administrator**: Manages users, roles, roster schedules, and warehouse location configurations.

---

> [!NOTE]
> All scanning actions (Bin Verification, Cargo Check) support an automatic "Take Photo" fallback for use on public servers without SSL certificates.

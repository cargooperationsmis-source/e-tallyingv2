# e-Tallying v2: System Flow Charts

## 1. End-To-End Container Lifecycle

```mermaid
graph TD
    A[Container Arrival] --> B[Doc Clerk Enters Manifest]
    B --> C{Team Leader}
    C -->|Assigns| D[Tally Clerk]
    D --> E[Scan Bin Location]
    E --> F[Offload Cargo & Capture Photos]
    F --> G[Submit Tally Sheet]
    G --> H{Team Leader Approval}
    H -->|Rejected| F
    H -->|Approved| I[Stored in Warehouse]
    I --> J[Security Placement Scan]
    J --> K[Security Exit Scan]
    K --> L[Cargo Dispatched]
```

## 2. Smart Scanner Logic (with Fallback)

```mermaid
flowchart TD
    Start[Click 'Scan / Verify'] --> Context{Secure Context?}
    Context -->|Yes| LiveCam[Start Live Video Scanner]
    Context -->|No| Fallback[Open Device Camera App]
    
    LiveCam -->|Error| Fallback
    LiveCam -->|Success| Decode[Decode Barcode]
    
    Fallback -->|Take Photo| ScanPhoto[Scan Image File]
    ScanPhoto -->|Success| Decode
    ScanPhoto -->|Fail| Retry[Try Clearer Photo]
    
    Decode --> Submit[Auto-Submit Form]
```

## 3. Role-Based Access Control (RBAC)

```mermaid
mindmap
  root((e-Tallying v2))
    Administrator
      User Management
      Global Settings
      Roster Config
    Managing Director
      Strategic Reports
      Performance KPI
    CFS Team Leader
      Assignment
      Approval
      Roster Monitoring
    Tally Clerk
      Cargo Entry
      Bin Verification
      Attachments
    Security Controller
      Placement Check
      Exit Verification
```

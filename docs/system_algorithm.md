# e-Tallying v2: System Algorithms & Logic

This document describes the core technical logic that powers the system's most critical functions.

## 1. LCL Client Limit Validation Algorithm
For **LCL (Less than Container Load)** containers, the system must prevent over-entry of cargo for unmanifested clients.

**Logic Flow:**
1.  **Input**: New Cargo Entry (Consignee Name).
2.  **Check**: Is the container type `LCL`?
3.  **Check**: Does the container have a defined `expected_clients` count?
4.  **Count**: Total unique `client_name` records already in the `cargos` table for this container.
5.  **Decision**:
    *   If `New Client` AND `Count >= Expected`: **REJECT** (Client Limit Reached).
    *   If `Existing Client` OR `Count < Expected`: **ALLOW** (Add/Update Cargo).

## 2. Smart Scanner Fallback Protocol
Ensures barcode scanning works regardless of the server's security protocol (HTTPS/HTTP).

**Algorithm:**
1.  **Initialize**: User clicks "Scan".
2.  **Environment Check**: Is the connection `SecureContext` (HTTPS)?
    *   **IF YES**: Attempt to start `Html5Qrcode` live video stream.
    *   **IF NO**: Skip to Step 4 (Automatic Fallback).
3.  **Error Handling**: If `live stream` fails (Permission Denied/Hardware Error):
4.  **Fallback**: Trigger a hidden `<input type="file" capture>` element.
5.  **Execution**: User takes a photo -> Browser passes the file to `html5QrCode.scanFile()`.
6.  **Decode**: Parse image for barcode data -> Auto-submit form on success.

## 3. Container Status Progression
Automation of the container lifecycle based on task completion.

*   `Pending`: Manifest created by Doc Clerk.
*   `Assigned`: Team Leader linked container to a Tally Clerk.
*   `Offloading`: Tally Clerk has started entering cargo.
*   `Completed`: Tally Sheet submitted and all expected clients tallied.

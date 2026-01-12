<?php
session_start();
if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'Documentation Clerk' && $_SESSION['role'] !== 'Administrator')) {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../../config/db.php';

$sheet_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($sheet_id <= 0) {
    http_response_code(400);
    exit('Invalid tally sheet id');
}

$stmt = $pdo->prepare("
    SELECT ts.*, c.container_no, c.declaration_no, c.master_consignee, c.load_type, u.username as clerk_name
    FROM tally_sheets ts
    JOIN containers c ON ts.container_id = c.id
    JOIN users u ON ts.tally_clerk_id = u.id
    WHERE ts.id = :id
    LIMIT 1
");
$stmt->execute([':id' => $sheet_id]);
$sheet = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$sheet) {
    http_response_code(404);
    exit('Tally sheet not found');
}

$teamLeaderName = '';
$docClerkApproverName = '';

try {
    $approverStmt = $pdo->prepare(
        "SELECT tl.username AS team_leader_name, dc.username AS doc_clerk_name
         FROM tally_sheets ts
         LEFT JOIN users tl ON ts.tl_approved_by = tl.id
         LEFT JOIN users dc ON ts.doc_approved_by = dc.id
         WHERE ts.id = :id
         LIMIT 1"
    );
    $approverStmt->execute([':id' => $sheet_id]);
    $approvers = $approverStmt->fetch(PDO::FETCH_ASSOC);

    if (is_array($approvers)) {
        $teamLeaderName = (string) ($approvers['team_leader_name'] ?? '');
        $docClerkApproverName = (string) ($approvers['doc_clerk_name'] ?? '');
    }
} catch (PDOException $e) {
    $teamLeaderName = '';
    $docClerkApproverName = '';
}

if ($teamLeaderName === '' && isset($sheet['container_id'])) {
    try {
        $fallbackTlStmt = $pdo->prepare(
            "SELECT u.username
             FROM container_assignments ca
             JOIN users u ON ca.assigned_by = u.id
             WHERE ca.container_id = :cid
             ORDER BY ca.assigned_at DESC
             LIMIT 1"
        );
        $fallbackTlStmt->execute([':cid' => (int) $sheet['container_id']]);
        $fallbackTlName = $fallbackTlStmt->fetchColumn();
        if ($fallbackTlName !== false) {
            $teamLeaderName = (string) $fallbackTlName;
        }
    } catch (PDOException $e) {
        $teamLeaderName = '';
    }
}

if ($docClerkApproverName === '' && (string) ($sheet['doc_approval_status'] ?? '') === 'Approved') {
    $docClerkApproverName = (string) ($_SESSION['username'] ?? '');
}

$items = json_decode($sheet['details'] ?? '', true);
if (!is_array($items)) {
    $items = [];
}

$cleaningAgency = '';
$cleaningAgencySet = [];
foreach ($items as $item) {
    if (!is_array($item)) {
        continue;
    }
    $candidate = '';
    foreach (['cleaning_agency', 'clearing_agency', 'cleaningAgency', 'clearingAgency'] as $key) {
        if (isset($item[$key]) && trim((string) $item[$key]) !== '') {
            $candidate = trim((string) $item[$key]);
            break;
        }
    }
    if ($candidate !== '') {
        $cleaningAgencySet[$candidate] = true;
    }
}
if (!empty($cleaningAgencySet)) {
    $cleaningAgency = implode(', ', array_keys($cleaningAgencySet));
}

$deriveWarehouse = static function (?string $locationBin): string {
    $locationBin = trim((string) $locationBin);
    if ($locationBin === '') {
        return 'N/A';
    }
    if (strpos($locationBin, '-') !== false) {
        $parts = explode('-', $locationBin);
        $first = trim((string) ($parts[0] ?? ''));
        return $first !== '' ? $first : 'N/A';
    }
    if (preg_match('/^([A-Z]{2}\d+)/', $locationBin, $m)) {
        return $m[1];
    }
    return substr($locationBin, 0, 6);
};

$toFloat = static function ($value): ?float {
    if ($value === null || $value === '' || $value === false) {
        return null;
    }
    if (!is_numeric($value)) {
        return null;
    }
    return (float) $value;
};

$toInt = static function ($value): ?int {
    if ($value === null || $value === '' || $value === false) {
        return null;
    }
    if (!is_numeric($value)) {
        return null;
    }
    return (int) $value;
};

$destuffStart = null;
$destuffEnd = null;
$totalPallets = 0;
$totalPackages = 0;
$totalWeight = 0.0;

foreach ($items as $item) {
    if (!is_array($item)) {
        continue;
    }

    $createdAt = isset($item['created_at']) ? (string) $item['created_at'] : '';
    if ($createdAt !== '') {
        $ts = strtotime($createdAt);
        if ($ts !== false) {
            $destuffStart = $destuffStart === null ? $ts : min($destuffStart, $ts);
            $destuffEnd = $destuffEnd === null ? $ts : max($destuffEnd, $ts);
        }
    }

    $pallets = $toInt($item['number_of_pallet'] ?? ($item['pallet_count'] ?? null));
    if ($pallets !== null) {
        $totalPallets += max(0, $pallets);
    }

    $packages = $toInt($item['destuffed_package'] ?? null);
    if ($packages !== null) {
        $totalPackages += max(0, $packages);
    }

    $weight = $toFloat($item['weight'] ?? null);
    if ($weight !== null) {
        $totalWeight += max(0.0, $weight);
    }

    $endDestuffRaw = isset($item['end_destuffed']) ? (string) $item['end_destuffed'] : '';
    if ($endDestuffRaw !== '') {
        $endTs = strtotime($endDestuffRaw);
        if ($endTs !== false) {
            $destuffEnd = $destuffEnd === null ? $endTs : max($destuffEnd, $endTs);
        }
    }
}

$formatDateTime = static function ($timestamp): string {
    if ($timestamp === null) {
        return 'N/A';
    }
    return date('Y-m-d H:i', $timestamp);
};

$formattedStart = $formatDateTime($destuffStart);
$formattedEnd = $formatDateTime($destuffEnd);

$generatedBy = isset($_SESSION['username']) ? (string) $_SESSION['username'] : 'System';

?><!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tally Sheet Report</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 10mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: "Times New Roman", Times, serif;
            color: #000;
            background: #fff;
            margin: 0;
        }

        .sheet {
            width: 100%;
            border: 1px solid #333;
        }

        .sheet-inner {
            padding: 0;
        }

        .header {
            border-bottom: 1px solid #333;
            padding: 10px 10px 6px;
        }

        .logo-wrap {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .logo-wrap img {
            max-height: 42px;
        }

        .title {
            text-align: center;
            font-weight: 700;
            font-size: 12px;
            padding: 6px 10px;
            border-top: 1px solid #333;
            border-bottom: 1px solid #333;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            border: 1px solid #333;
            padding: 4px 5px;
            font-size: 10px;
            vertical-align: middle;
        }

        th {
            font-weight: 700;
            text-align: center;
        }

        td {
            text-align: left;
        }

        .small {
            font-size: 9px;
        }

        .center {
            text-align: center;
        }

        .right {
            text-align: right;
        }

        .totals {
            font-weight: 700;
            font-size: 10px;
            padding: 6px 8px;
            text-align: center;
        }

        .sign-table td {
            height: 32px;
        }

        .sign-title {
            font-weight: 700;
            width: 110px;
        }

        .attachments ul {
            margin: 0;
            padding-left: 16px;
            font-size: 10px;
        }

        .footer {
            text-align: center;
            font-size: 9px;
            padding: 8px 10px;
            border-top: 1px solid #333;
        }

        .generated {
            text-align: center;
            font-size: 9px;
            padding: 6px 10px 12px;
        }

        @media print {
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>

<body>
    <div class="sheet">
        <div class="sheet-inner">
            <div class="header">
                <div class="logo-wrap">
                    <img src="../../assets/images/DP_World_2021_logo.png" alt="DP World">
                </div>
            </div>

            <div class="title">TALLY SHEET REPORT OF CARGO</div>

            <table>
                <thead>
                    <tr>
                        <th>Declaration No</th>
                        <th>TIN No</th>
                        <th>Consignee</th>
                        <th>Container No</th>
                        <th>Warehouse</th>
                        <th>Item No</th>
                        <th>Cargo Description</th>
                        <th>Destuff Start</th>
                        <th>Destuff End</th>
                        <th>Number of Pallets</th>
                        <th>Destuffed Package</th>
                        <th>Destuffed Weight(KGS)</th>
                        <th>Package Type</th>
                        <th>Remarks</th>
                        <th>Container load</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($items) > 0): ?>
                        <?php $rowNo = 0; ?>
                        <?php foreach ($items as $item): ?>
                            <?php if (!is_array($item))
                                continue; ?>
                            <?php $rowNo++; ?>
                            <?php
                            $tinValue = '';
                            if (isset($item['tin_number']) && trim((string) $item['tin_number']) !== '') {
                                $tinValue = (string) $item['tin_number'];
                            } elseif (isset($item['tin_no']) && trim((string) $item['tin_no']) !== '') {
                                $tinValue = (string) $item['tin_no'];
                            }

                            $tin = $tinValue !== '' ? $tinValue : 'N/A';
                            $client = isset($item['client_name']) ? (string) $item['client_name'] : '';
                            $desc = isset($item['description']) ? (string) $item['description'] : '';
                            $bin = isset($item['location_bin']) ? (string) $item['location_bin'] : '';
                            $warehouse = $deriveWarehouse($bin);
                            $pallets = $toInt($item['number_of_pallet'] ?? ($item['pallet_count'] ?? null));
                            $packages = $toInt($item['destuffed_package'] ?? null);
                            $weight = $toFloat($item['weight'] ?? null);
                            $packageType = isset($item['package_type']) ? (string) $item['package_type'] : '';
                            $remarks = isset($item['remarks']) ? (string) $item['remarks'] : '';

                            $rowStartValue = $formattedStart;
                            $rowEndValue = $formattedEnd;

                            $rowCreatedAt = isset($item['created_at']) ? (string) $item['created_at'] : '';
                            if ($rowCreatedAt !== '') {
                                $rowCreatedTs = strtotime($rowCreatedAt);
                                if ($rowCreatedTs !== false) {
                                    $rowStartValue = date('Y-m-d H:i', $rowCreatedTs);
                                }
                            }

                            $rowEndRaw = isset($item['end_destuffed']) ? (string) $item['end_destuffed'] : '';
                            if ($rowEndRaw !== '') {
                                $rowEndTs = strtotime($rowEndRaw);
                                if ($rowEndTs !== false) {
                                    $rowEndValue = date('Y-m-d H:i', $rowEndTs);
                                }
                            }
                            ?>
                            <tr>
                                <td class="small center">
                                    <?php echo htmlspecialchars((string) ($sheet['declaration_no'] ?? '')); ?></td>
                                <td class="small center"><?php echo htmlspecialchars($tin); ?></td>
                                <td class="small"><?php echo htmlspecialchars($client); ?></td>
                                <td class="small center">
                                    <?php echo htmlspecialchars((string) ($sheet['container_no'] ?? '')); ?></td>
                                <td class="small center"><?php echo htmlspecialchars($warehouse); ?></td>
                                <td class="small center"><?php echo $rowNo; ?></td>
                                <td class="small"><?php echo htmlspecialchars($desc); ?></td>
                                <td class="small center"><?php echo htmlspecialchars($rowStartValue); ?></td>
                                <td class="small center"><?php echo htmlspecialchars($rowEndValue); ?></td>
                                <td class="small center"><?php echo $pallets === null ? '' : (int) $pallets; ?></td>
                                <td class="small center"><?php echo $packages === null ? '' : (int) $packages; ?></td>
                                <td class="small center">
                                    <?php echo $weight === null ? '' : number_format((float) $weight, 2); ?></td>
                                <td class="small center"><?php echo htmlspecialchars($packageType); ?></td>
                                <td class="small"><?php echo htmlspecialchars($remarks); ?></td>
                                <td class="small center"><?php echo htmlspecialchars((string) ($sheet['load_type'] ?? '')); ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="15" class="center">No cargo items found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <div class="totals">
                Total Destuffed Packages: <?php echo (int) $totalPackages; ?>
                &nbsp;&nbsp;|&nbsp;&nbsp;
                Total Destuff Weights: <?php echo number_format((float) $totalWeight, 2); ?> KGS
            </div>

            <table class="sign-table">
                <tr>
                    <td class="sign-title">Tally Clerk</td>
                    <td><?php echo htmlspecialchars((string) ($sheet['clerk_name'] ?? '')); ?></td>
                    <td class="sign-title">Teamleader</td>
                    <td><?php echo htmlspecialchars($teamLeaderName); ?></td>
                    <td class="sign-title">Clearing Agency</td>
                    <td><?php echo htmlspecialchars($cleaningAgency); ?></td>
                </tr>
                <tr>
                    <td class="sign-title">Date &amp; Signature</td>
                    <td></td>
                    <td class="sign-title">Date,Signature &amp; Stamp</td>
                    <td></td>
                    <td class="sign-title">Date &amp; Signature</td>
                    <td></td>
                </tr>
                <tr>
                    <td class="sign-title">Documentation Clerk</td>
                    <td><?php echo htmlspecialchars($docClerkApproverName); ?></td>
                    <td colspan="2" class="attachments">
                        <span class="sign-title">Attachments required:</span>
                        <ul>
                            <li>Gate Pass</li>
                            <li>Work Order</li>
                            <li>T1</li>
                            <li>Packing list</li>
                            <li>BL</li>
                        </ul>
                    </td>
                    <td colspan="2"></td>
                </tr>
                <tr>
                    <td class="sign-title">Date &amp; Signature</td>
                    <td></td>
                    <td colspan="4"></td>
                </tr>
            </table>

            <div class="footer">
                Copyright © <?php echo date('Y'); ?> | All Rights Reserved |DP World Logistics Limited-Kigali
            </div>
            <div class="generated">
                ------------------------------<br>
                Generated by © <?php echo htmlspecialchars($generatedBy); ?>
            </div>
        </div>
    </div>

    <script>
        window.addEventListener('load', function () {
            setTimeout(function () {
                window.print();
            }, 200);
        });
        window.addEventListener('afterprint', function () {
            setTimeout(function () {
                window.close();
            }, 50);
        });
    </script>
</body>

</html>
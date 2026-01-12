<?php
session_start();
require_once '../../config/db.php';

if (!isset($_GET['id']))
    exit("No ID specified");

$sheet_id = $_GET['id'];

// Get Data
$stmt = $pdo->prepare("
    SELECT ts.*, c.container_no, c.declaration_no, c.master_consignee, u.username as clerk_name
    FROM tally_sheets ts
    JOIN containers c ON ts.container_id = c.id
    JOIN users u ON ts.tally_clerk_id = u.id
    WHERE ts.id = :id
");
$stmt->execute(['id' => $sheet_id]);
$sheet = $stmt->fetch();

if (!$sheet)
    exit("Sheet not found");

$items = json_decode($sheet['details'], true);

// Set Headers for Download
header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="Destuff_' . $sheet['master_consignee'] . '.csv"');

$output = fopen('php://output', 'w');

// Table Headers matching the image
fputcsv($output, [
    'SR NO',
    'ITEM NO',
    'WH LOCATION',
    'START DATE',
    'START TIME',
    'END DATE',
    'END TIME',
    'REMARK',
    'PACKAGE',
    'WEIGHT',
    'AREA',
    'VALUME',
    'WH TYPE',
    'MODE',
    'Pallet Id'
]);

// 1. Calculate Global Start/End Times (Logic from print_tally_sheet.php)
$destuffStart = null;
$destuffEnd = null;

if ($items) {
    foreach ($items as $item) {
        $createdAt = isset($item['created_at']) ? (string) $item['created_at'] : '';
        if ($createdAt !== '') {
            $ts = strtotime($createdAt);
            if ($ts !== false) {
                $destuffStart = $destuffStart === null ? $ts : min($destuffStart, $ts);
                $destuffEnd = $destuffEnd === null ? $ts : max($destuffEnd, $ts);
            }
        }

        $endDestuffRaw = isset($item['end_destuffed']) ? (string) $item['end_destuffed'] : '';
        if ($endDestuffRaw !== '') {
            $endTs = strtotime($endDestuffRaw);
            if ($endTs !== false) {
                $destuffEnd = $destuffEnd === null ? $endTs : max($destuffEnd, $endTs);
            }
        }
    }
}

$srNo = 1;
if ($items) {
    foreach ($items as $item) {
        // Prepare Start Date/Time
        // Default to global, override with item specific
        $rowStartTs = $destuffStart;
        if (!empty($item['created_at'])) {
            $ts = strtotime($item['created_at']);
            if ($ts !== false) {
                $rowStartTs = $ts;
            }
        }

        $startDate = '';
        $startTime = '';
        if ($rowStartTs !== null) {
            $startDate = date('d/m/Y', $rowStartTs);
            $startTime = date('H:i:s', $rowStartTs);
        }

        // Prepare End Date/Time
        // Default to global, override with item specific
        $rowEndTs = $destuffEnd;
        if (!empty($item['end_destuffed'])) {
            $ts = strtotime($item['end_destuffed']);
            if ($ts !== false) {
                $rowEndTs = $ts;
            }
        }

        $endDate = '';
        $endTime = '';
        if ($rowEndTs !== null) {
            $endDate = date('d/m/Y', $rowEndTs);
            $endTime = date('H:i:s', $rowEndTs);
        }

        // Warehouse Type & Location are now both the bin location
        $whLocation = $item['location_bin'] ?? '';
        $whType = $whLocation;

        fputcsv($output, [
            '', // SR NO
            $item['id'] ?? '',
            $whLocation,
            $startDate,
            $startTime,
            $endDate,
            $endTime,
            $item['remarks'] ?? '',
            $item['quantity'] ?? '',
            $item['weight'] ?? '',
            '', // AREA
            '', // VALUME
            $whType,
            '', // MODE
            $item['number_of_pallet'] ?? $item['pallet_count'] ?? ''
        ]);
        $srNo++;
    }
}

fclose($output);
exit();
?>
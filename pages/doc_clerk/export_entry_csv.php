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
header('Content-Disposition: attachment; filename="Entry_' . $sheet['master_consignee'] . '.csv"');

$output = fopen('php://output', 'w');

// Table Headers matching the requested format
fputcsv($output, [
    'ITEM NO',
    'Commodity',
    'Container No',
    'HS Code',
    'Weight',
    'Package',
    'Good Desc',
    'Remark',
    'Package Type'
]);

if ($items) {
    foreach ($items as $item) {
        fputcsv($output, [
            $item['id'] ?? '',
            '', // Commodity - Placeholder as requested
            $sheet['container_no'] ?? '',
            '', // HS Code - Placeholder as requested
            $item['weight'] ?? '',
            $item['quantity'] ?? '',
            $item['description'] ?? '',
            $item['remarks'] ?? '',
            $item['package_type'] ?? ''
        ]);
    }
}

fclose($output);
exit();
?>
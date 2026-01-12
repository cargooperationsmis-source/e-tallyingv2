<?php
session_start();
if (!isset($_SESSION['logged_in'])) {
    header("Location: ../auth/login.php");
    exit();
}

// Define the filename
$filename = "location_upload_template.csv";

// Set headers to force download
header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

// Open output stream
$output = fopen('php://output', 'w');

// Add CSV Header (The format expected by the upload logic)
fputcsv($output, ['Location Code', 'Section', 'Capacity']);

// Add a sample row to guide the user
fputcsv($output, ['WH1-1-A1', 'WH1', '1']);
fputcsv($output, ['WH1-1-A2', 'WH1', '1']);

fclose($output);
exit();

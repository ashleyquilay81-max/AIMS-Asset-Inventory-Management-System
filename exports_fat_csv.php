<?php
session_start();
date_default_timezone_set('Asia/Manila');
include 'db_conn.php';

$db = $pdoAsset ?? $pdo ?? null;

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=asset_transfers_' . date("Ymd_His") . '.csv');

$output = fopen('php://output', 'w');

// CSV headers (correct order)
fputcsv($output, [
    'Original Asset Tag',
    'Description',
    'Latest Asset Tag',
    'Original Transfer Date',
    'Transfer History',
    'Latest Location',
    'Latest Transfer Date',
    'Status History'
]);

$query = $db->prepare("
    SELECT asset_tag AS original_tag,
           MAX(description) AS asset_description,
           MAX(asset_tag_transfer) AS latest_tag,
           MIN(transfer_date) AS original_date,
           GROUP_CONCAT(CONCAT(transfer_from, ' → ', transfer_to, ' (', transfer_date, ')') 
                        ORDER BY transfer_date ASC SEPARATOR ' | ') AS history,
           MAX(transfer_to) AS latest_location,
           MAX(transfer_date) AS latest_date,
           GROUP_CONCAT(status ORDER BY transfer_date ASC SEPARATOR ' | ') AS status_history
    FROM asset_transfers
    GROUP BY asset_tag
");
$query->execute();

while ($row = $query->fetch(PDO::FETCH_ASSOC)) {

    // Write each field in the correct CSV order
    fputcsv($output, [
        $row['original_tag'],
        $row['asset_description'],
        $row['latest_tag'],
        $row['original_date'],
        $row['history'],
        $row['latest_location'],
        $row['latest_date'],
        $row['status_history']
    ]);
}

fclose($output);
exit;
?>

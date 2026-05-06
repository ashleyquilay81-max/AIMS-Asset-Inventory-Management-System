<?php
session_start();
date_default_timezone_set('Asia/Manila'); 

if (
    !isset($_SESSION['LoginID']) ||
    !isset($_SESSION['what_system']) ||
    $_SESSION['what_system'] !== 'TRACKSYNC'
) {
    header('Location: login.php');
    exit;
}
include 'db_conn.php';

$db = $pdoAsset ?? $pdo ?? null;
if (!$db) {
    die("Database connection not found.");
}

$stmt = $db->prepare("
    SELECT asset_tag AS original_tag,
           MAX(asset_tag_transfer) AS latest_tag,
           MIN(transfer_date) AS original_date,
           MAX(description) AS asset_description,
           GROUP_CONCAT(CONCAT(transfer_from, ' → ', transfer_to, ' (', transfer_date, ')') 
                        ORDER BY transfer_date ASC SEPARATOR ' | ') AS history,
           MAX(transfer_to) AS latest_location,
           MAX(transfer_date) AS latest_date,
           GROUP_CONCAT(status ORDER BY transfer_date ASC SEPARATOR ' | ') AS status_history
    FROM asset_transfers
    GROUP BY asset_tag
    ORDER BY asset_tag
");
$stmt->execute();
$transfers = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>View Asset Transfers - FAT</title>

<!-- Font Awesome -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css" integrity="sha512-dN4xO8QNjcxQlIc/2V1ki1Nw31bFjS/hZ8Z4GrQJ+N9X+Z3Z9V8rUcE2ZQ6C0/4XZ4t5fRn0k70Aaxc8qS01g==" crossorigin="anonymous" referrerpolicy="no-referrer" />

<!-- Google Fonts -->
<link href="https://fonts.googleapis.com/css?family=Nunito:200,300,400,600,700,800,900" rel="stylesheet">

<!-- Bootstrap 4 -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-Ga7eHTZt+I3/8O/wlXrAqghN1Yl7+qXK+MDlQJ0L4oC/EJAK+KQokHzkMeRHFQ3P" crossorigin="anonymous">

<!-- DataTables -->
<link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap4.min.css" rel="stylesheet">

<!-- SB Admin 2 -->
<link href="https://cdn.jsdelivr.net/gh/BlackrockDigital/startbootstrap-sb-admin-2@4.1.4/css/sb-admin-2.min.css" rel="stylesheet">

<style>
#assetTransfersTable td,
#assetTransfersTable th {
    text-transform: uppercase;
}
.collapse-box {
    max-height: 150px;
    overflow-y: auto;
    border: 1px solid #dee2e6;
    padding: 5px;
    background-color: #f8f9fa;
    margin-top: 5px;
}
</style>
</head>
<body id="page-top">
<div id="wrapper">

<?php include 'sidebar.php'; ?>

<div id="content-wrapper" class="d-flex flex-column">
    <div id="content">
        <div class="container-fluid">
            <h1 class="h3 mb-4 text-gray-800">Asset Transfers</h1>

            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-info text-white">
                    <h6 class="m-0 font-weight-bold">All Asset Transfers (Full History)</h6>
                </div>
                <div class="card-body">

                    <div class="mb-3">
                        <a href="transfer.php" class="btn btn-primary btn-sm">
                            <i class="fas fa-plus-circle"></i> Create New Transfer
                        </a>

                        <a href="exports_fat_csv.php" class="btn btn-success btn-sm">
                            <i class="fas fa-file-csv"></i> Download CSV
                        </a>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-bordered table-hover" id="assetTransfersTable" width="100%" cellspacing="0">
                            <thead>
                                <tr>
                                    <th>Original Asset Tag</th>
                                    <th>Description</th>
                                    <th>Latest Asset Tag</th>
                                    <th>Original Transfer Date</th>
                                    <th>Transfer History</th>
                                    <th>Latest Location</th>
                                    <th>Latest Transfer Date</th>
                                    <th>Status History</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($transfers as $t): 
                                    $history = htmlspecialchars($t['history']);
                                    $shortHistory = mb_strimwidth($history, 0, 50, '...');
                                    $collapseId = 'collapse_' . htmlspecialchars($t['original_tag']);
                                ?>
                                <tr>
                                    <td><?= htmlspecialchars($t['original_tag']) ?></td>
                                    <td><?= htmlspecialchars($t['asset_description']) ?></td>
                                    <td><?= htmlspecialchars($t['latest_tag']) ?></td>
                                    <td><?= htmlspecialchars($t['original_date']) ?></td>

                                    <td>
                                        <span><?= $shortHistory ?></span>
                                        <?php if (strlen($history) > 50): ?>
                                            <a data-toggle="collapse" href="#<?= $collapseId ?>">Show More</a>
                                            <div class="collapse" id="<?= $collapseId ?>">
                                                <div class="collapse-box"><?= $history ?></div>
                                            </div>
                                        <?php endif; ?>
                                    </td>

                                    <td><?= htmlspecialchars($t['latest_location']) ?></td>
                                    <td><?= htmlspecialchars($t['latest_date']) ?></td>
                                    <td><?= htmlspecialchars($t['status_history']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                </div>
            </div>

        </div>
    </div>

    <footer class="sticky-footer bg-white text-center">
        <span>COPYRIGHT &copy; AIMS V1</span>
    </footer>
</div>

</div>

<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.6.4.min.js" crossorigin="anonymous"></script>

<!-- Bootstrap Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>

<!-- DataTables -->
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap4.min.js"></script>

<script>
$(document).ready(function() {
    $('#assetTransfersTable').DataTable({
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        order: [[0, 'asc']],
        paging: true,
        searching: true,
        info: true,
        responsive: true
    });
});
</script>
</body>
</html>

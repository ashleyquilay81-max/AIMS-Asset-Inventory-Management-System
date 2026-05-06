<?php
session_start();

if (
    !isset($_SESSION['LoginID']) || 
    !isset($_SESSION['what_system']) || 
    $_SESSION['what_system'] !== 'TRACKSYNC'
) {
    header('Location: login.php');
    exit;
}

include 'db_conn.php'; // $pdoAsset

// Implement caching (file-based cache)
$cacheFile = 'cache/approved_transfers.json';
$cacheDuration = 600; // Cache for 10 minutes

if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $cacheDuration) {
    $allTransfers = json_decode(file_get_contents($cacheFile), true);
} else {
    $limit = 10;
    $offset = isset($_GET['page']) ? ($_GET['page'] - 1) * $limit : 0;

    $sql = "
        SELECT at.id, at.asset_tag_transfer, at.description, at.quantity, at.transfer_from, at.transfer_to, m.area
        FROM asset_transfers at
        LEFT JOIN monitoring m ON m.asset_tag_number = at.asset_tag_transfer
        ORDER BY at.id DESC
        LIMIT $limit OFFSET $offset
    ";

    $stmt = $pdoAsset->prepare($sql);
    $stmt->execute();
    $allTransfers = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Select Asset Transfers to Print</title>

<link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
<link href="css/sb-admin-2.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<link href="https://fonts.googleapis.com/css?family=Nunito:200,300,400,600,700,800,900" rel="stylesheet">

<style>
body { font-size:0.85rem; background-color:#f8f9fc; }
.container-fluid { padding:20px; }
h3 { font-size:1.15rem; font-weight:700; color:#2e59d9; margin-bottom:1rem; text-align:center; }
.table td, .table th { vertical-align: middle; font-size:0.82rem; }
</style>
</head>

<body id="page-top">
<div id="wrapper">
<?php include 'sidebar.php'; ?>

<div class="container-fluid">
    <h3>Select Asset Transfers to Print</h3>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <form method="POST" id="transferForm" action="print_fat.php" target="_blank">
                <div class="table-responsive mb-3">
                    <table id="transfersTable" class="table table-bordered table-striped">
                        <thead>
                            <tr>
                                <th>Select</th>
                                <th>Asset Tag</th>
                                <th>Description</th>
                                <th>Quantity</th>
                                <th>Transfer From</th>
                                <th>Transfer To</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allTransfers as $t): ?>
                            <tr>
                                <td class="text-center">
                                    <input type="checkbox" name="transfer_ids[]" value="<?= $t['id'] ?>" class="transfer-checkbox">
                                </td>
                                <td><?= htmlspecialchars($t['asset_tag_transfer']) ?></td>
                                <td><?= htmlspecialchars(strtoupper($t['description'])) ?></td>
                                <td class="text-center"><?= htmlspecialchars($t['quantity']) ?></td>
                                <td><?= htmlspecialchars($t['transfer_from']) ?></td>
                                <td><?= htmlspecialchars($t['transfer_to'] . (!empty($t['area']) ? ' - ' . $t['area'] : '')) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="text-right">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-print mr-1"></i> Print Selected Transfers
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
</div>

<!-- Confirmation Modal -->
<div class="modal fade" id="confirmPrintModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">
          <i class="fas fa-print mr-1"></i> Confirm Print
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        Are you sure you want to print the selected asset transfer(s)?
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
          Cancel
        </button>
        <button type="button" id="confirmPrintBtn" class="btn btn-primary">
          Yes, Print
        </button>
      </div>
    </div>
  </div>
</div>

<script>
$(document).ready(function() {

    var $table = $('#transfersTable');

    // Initialize DataTable
    $table.DataTable({
        pageLength: 10,
        order: [[1, "desc"]]
    });

    var confirmModal = new bootstrap.Modal(
        document.getElementById('confirmPrintModal')
    );

    let allowSubmit = false;

    $('#transferForm').on('submit', function(e) {

        if (allowSubmit) {
            return true;
        }

        e.preventDefault();

        if ($table.find('.transfer-checkbox:checked').length === 0) {
            alert('Please select at least one transfer to print.');
            return;
        }

        confirmModal.show();
    });

    $('#confirmPrintBtn').on('click', function () {
        allowSubmit = true;
        confirmModal.hide();
        $('#transferForm').submit();
    });

});
</script>

</body>
</html>
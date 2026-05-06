<?php
session_start();
date_default_timezone_set('Asia/Manila'); // PH time

// --- SESSION CHECK ---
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

// -------------------- FILTERS --------------------
$filter_description = $_GET['description'] ?? '';
$filter_method = $_GET['method'] ?? '';
$filter_date = $_GET['date'] ?? '';

$query = "SELECT * FROM disposal WHERE 1";
$params = [];

// Description filter
if (!empty($filter_description)) {
    $query .= " AND description LIKE ?";
    $params[] = "%$filter_description%";
}

// Method filter
if (!empty($filter_method)) {
    $query .= " AND method = ?";
    $params[] = $filter_method;
}

// Date filter
if (!empty($filter_date)) {
    $query .= " AND DATE(disposal_date) = ?";
    $params[] = $filter_date;
}

$query .= " ORDER BY id DESC";

// Execute main query
$stmt = $db->prepare($query);
$stmt->execute($params);
$disposals = $stmt->fetchAll(PDO::FETCH_ASSOC);

// -------------------- TOTAL SOLD PRICE --------------------
$totalSellingPrice = 0;
if (!empty($disposals)) {
    $sumQuery = "SELECT SUM(selling_price) as total_price FROM disposal WHERE 1";
    $sumParams = [];

    if (!empty($filter_description)) {
        $sumQuery .= " AND description LIKE ?";
        $sumParams[] = "%$filter_description%";
    }
    if (!empty($filter_method)) {
        $sumQuery .= " AND method = ?";
        $sumParams[] = $filter_method;
    }
    if (!empty($filter_date)) {
        $sumQuery .= " AND DATE(disposal_date) = ?";
        $sumParams[] = $filter_date;
    }

    $stmtSum = $db->prepare($sumQuery);
    $stmtSum->execute($sumParams);
    $totalSellingPrice = $stmtSum->fetchColumn() ?? 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>View Asset Disposals - DIP</title>

<!-- Font Awesome -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css" crossorigin="anonymous" />

<!-- Google Fonts -->
<link href="https://fonts.googleapis.com/css?family=Nunito:200,300,400,600,700,800,900" rel="stylesheet">

<!-- Bootstrap 4 -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css" rel="stylesheet">

<!-- DataTables -->
<link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap4.min.css" rel="stylesheet">

<!-- SB Admin 2 -->
<link href="https://cdn.jsdelivr.net/gh/BlackrockDigital/startbootstrap-sb-admin-2@4.1.4/css/sb-admin-2.min.css" rel="stylesheet">

<style>
.viewAttachment { display:inline-block; margin-right:5px; margin-bottom:2px; }
</style>

</head>
<body id="page-top">
<div id="wrapper">

<?php include 'sidebar.php'; ?>

<div id="content-wrapper" class="d-flex flex-column">
    <div id="content">
        <div class="container-fluid">
            <h1 class="h3 mb-4 text-gray-800">Asset Disposals</h1>

            <!-- ======================= FILTER FORM ======================= -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-info text-white">
                    <h6 class="m-0 font-weight-bold">Filter Disposals</h6>
                </div>
                <div class="card-body">
                    <form method="GET">
                        <div class="form-row">
                            <div class="col-md-3">
                                <label>Description</label>
                                <input type="text" name="description" value="<?= htmlspecialchars($filter_description) ?>" class="form-control" placeholder="Enter description">
                            </div>
                            <div class="col-md-3">
                                <label>Disposal Method</label>
                                <select name="method" class="form-control">
                                    <option value="">All</option>
                                    <option value="Scrapped" <?= $filter_method=='Scrapped'?'selected':'' ?>>Scrapped</option>
                                    <option value="Sold" <?= $filter_method=='Sold'?'selected':'' ?>>Sold</option>
                                    <option value="Transfer" <?= $filter_method=='Transfer'?'selected':'' ?>>Transfer</option>
                                    <option value="Other" <?= $filter_method=='Other'?'selected':'' ?>>Other</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label>Disposal Date</label>
                                <input type="date" name="date" value="<?= htmlspecialchars($filter_date) ?>" class="form-control">
                            </div>
                        </div>
                        <button class="btn btn-primary btn-sm mt-3"><i class="fas fa-filter"></i> Apply Filters</button>
                        <a href="viewdisposal.php" class="btn btn-secondary btn-sm mt-3">Reset</a>
                    </form>
                </div>
            </div>

            <!-- ======================= TOTAL SOLD PRICE ======================= -->
            <?php if($totalSellingPrice > 0): ?>
                <div class="alert alert-success mb-3">
                    <strong>Total Sold Price:</strong> ₱ <?= number_format($totalSellingPrice, 2) ?>
                </div>
            <?php endif; ?>

            <!-- ======================= TABLE ======================= -->
            <div class="card shadow mb-4">
                <div class="card-header py-3 bg-info text-white">
                    <h6 class="m-0 font-weight-bold">All Asset Disposals</h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover" id="disposalTable" width="100%" cellspacing="0">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Asset Tag</th>
                                    <th>Description</th>
                                    <th>Method</th>
                                    <th>Disposal Date</th>
                                    <th>Reason</th>
                                    <th>Status</th>
                                    <th>Attachments</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($disposals)): ?>
                                    <?php foreach ($disposals as $d): 
                                        $imageFile = $d['pictures'] ?? '';
                                        $pdfFile = $d['pdf_file'] ?? '';
                                    ?>
                                        <tr>
                                            <td><?= strtoupper(htmlspecialchars($d['id'])) ?></td>
                                            <td><?= strtoupper(htmlspecialchars($d['asset_tag'])) ?></td>
                                            <td><?= strtoupper(htmlspecialchars($d['description'])) ?></td>
                                            <td><?= strtoupper(htmlspecialchars($d['method'])) ?></td>
                                            <td><?= strtoupper(htmlspecialchars($d['disposal_date'])) ?></td>
                                            <td><?= strtoupper(htmlspecialchars($d['reason'])) ?></td>
                                            <td><?= strtoupper(htmlspecialchars($d['status'])) ?></td>
                                            <td>
                                                <?php if($imageFile || $pdfFile): ?>
                                                    <?php if($imageFile): ?>
                                                        <a href="#" class="viewAttachment" data-file="attached_pictures_fad/<?= htmlspecialchars($imageFile) ?>">
                                                            <i class="fas fa-image"></i> Image
                                                        </a>
                                                    <?php endif; ?>
                                                    <?php if($pdfFile): ?>
                                                        <a href="#" class="viewAttachment" data-file="attached_pdf_fad/<?= htmlspecialchars($pdfFile) ?>">
                                                            <i class="fas fa-file-pdf"></i> PDF
                                                        </a>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-muted">No attachments</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-3">
                        <a href="disposal.php" class="btn btn-primary btn-sm">
                            <i class="fas fa-plus-circle"></i> Create New Disposal
                        </a>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <footer class="sticky-footer bg-white">
        <div class="container my-auto text-center">
            <span>Copyright &copy; APFADS V1</span>
        </div>
    </footer>

</div>
</div>

<!-- Attachment Modal -->
<div class="modal fade" id="attachmentModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Attachment Preview</h5>
        <button type="button" class="close" data-dismiss="modal">&times;</button>
      </div>
      <div class="modal-body text-center">
        <!-- JS will load image or PDF here -->
      </div>
    </div>
  </div>
</div>

<!-- Scripts -->

<script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-easing/1.4.1/jquery.easing.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap4.min.js"></script>
<script src="https://cdn.jsdelivr.net/gh/BlackrockDigital/startbootstrap-sb-admin-2@4.1.4/js/sb-admin-2.min.js"></script>

<script>
$(document).ready(function() {
    $('#disposalTable').DataTable({
        autoWidth: false,
        responsive: false,
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        order: [[0, "desc"]],
        language: {
            search: "Search:",
            lengthMenu: "Show _MENU_ entries",
            info: "Showing _START_ to _END_ of _TOTAL_ disposals",
            infoEmpty: "No disposals available",
            emptyTable: "No asset disposals found",
            paginate: {
                first: "First",
                last: "Last",
                next: "Next",
                previous: "Previous"
            }
        }
    });

    // Attachment modal
    $('.viewAttachment').on('click', function(e){
        e.preventDefault();
        var file = $(this).data('file');
        var ext = file.split('.').pop().toLowerCase();

        if(ext === 'pdf'){
            $('#attachmentModal .modal-body').html('<iframe src="'+file+'" style="width:100%;height:500px;" frameborder="0"></iframe>');
        } else {
            $('#attachmentModal .modal-body').html('<img src="'+file+'" class="img-fluid" alt="Attachment">');
        }

        $('#attachmentModal').modal('show');
    });
});
</script>
</body>
</html>
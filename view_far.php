<?php
session_start();
date_default_timezone_set('Asia/Manila'); // PH time

// --- Enable error reporting ---
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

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

// Fetch all FAR requests with items
$stmt = $db->prepare("
    SELECT 
        fr.*,
        GROUP_CONCAT(fi.description SEPARATOR ', ') AS item_descriptions
    FROM far_requests fr
    LEFT JOIN far_items fi 
        ON fr.id = fi.far_id
    GROUP BY fr.id
    ORDER BY fr.id DESC
");
$stmt->execute();
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Filter only approved requests for totals
$approvedRequests = array_filter($requests, function($r) {
    return strtolower(trim($r['status'])) === 'approved';
});

// Calculate totals for approved only
$totalApprovedAmount = array_sum(array_map(function($r) {
    return (float)($r['total'] ?? 0);
}, $approvedRequests));
$totalApprovedCount = count($approvedRequests);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>View FAR - Fixed Asset Requests</title>

<!-- CSS CDNs -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
<link href="https://fonts.googleapis.com/css?family=Nunito:200,300,400,600,700,800,900" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap4.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.bootstrap4.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/gh/BlackrockDigital/startbootstrap-sb-admin-2@4.1.4/css/sb-admin-2.min.css" rel="stylesheet">

<style>
#farTable tbody tr:hover { background-color: #f1f5f9; cursor: default; }
#farTable td.text-right { text-align: right; }
a.viewAttachment { display: inline-block; margin-bottom: 2px; }
</style>
</head>
<body id="page-top">
<div id="wrapper">
    <?php include 'sidebar.php'; ?>

    <div id="content-wrapper" class="d-flex flex-column">
        <div id="content">
            <div class="container-fluid">
                <h1 class="h3 mb-4 text-gray-800">Fixed Asset Requests</h1>

                <!-- Filters & Totals -->
                <div class="row mb-3">
                    <div class="col-md-3">
                        <select id="filterDepartment" class="form-control form-control-sm">
                            <option value="">All Departments</option>
                            <?php 
                            $departments = array_unique(array_column($requests, 'department'));
                            foreach($departments as $dept): ?>
                                <option value="<?= htmlspecialchars($dept) ?>"><?= htmlspecialchars($dept) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select id="filterStatus" class="form-control form-control-sm">
                            <option value="">All Status</option>
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="declined">Declined</option>
                        </select>
                    </div>
                    <div class="col-md-6 text-right font-weight-bold">
                        Total Approved Requests: <?= $totalApprovedCount ?> | Total Approved Amount: ₱ <?= number_format($totalApprovedAmount,2) ?>
                    </div>
                </div>

                <div class="card shadow mb-4">
                    <div class="card-header py-3 bg-info text-white">
                        <h6 class="m-0 font-weight-bold">All Fixed Asset Requests</h6>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover table-sm" id="farTable" width="100%">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Courier</th>
                                        <th>Supplier</th>
                                        <th>Delivery Place</th>
                                        <th>Transfer To</th>
                                        <th>Acquisition Date</th>
                                        <th>Description</th>
                                        <th>Terms</th>
                                        <th>Mode</th>
                                        <th>Others</th>
                                        <th>Department</th>
                                        <th>Total</th>
                                        <th>Status</th>
                                        <th>Attachments</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($requests)): ?>
                                        <?php foreach ($requests as $req): 
                                            $status = strtolower(trim($req['status']));
                                            switch($status) {
                                                case 'approved': $statusClass = 'badge-success'; break;
                                                case 'declined': $statusClass = 'badge-danger'; break;
                                                case 'pending':  $statusClass = 'badge-warning'; break;
                                                default:         $statusClass = 'badge-secondary'; break;
                                            }
                                            $imageFile = $req['image'] ?? '';
                                            $pdfFile = $req['pdf'] ?? '';
                                        ?>
                                        <tr>
                                            <td><?= htmlspecialchars($req['date']) ?></td>
                                            <td><?= htmlspecialchars($req['courier']) ?></td>
                                            <td><?= htmlspecialchars(strtoupper($req['supplier_name'])) ?></td>
                                            <td><?= htmlspecialchars($req['place_delivery']) ?></td>
                                            <td><?= htmlspecialchars($req['transfer_to']) ?></td>
                                            <td><?= htmlspecialchars($req['delivery_date']) ?></td>
                                            <td><?= htmlspecialchars(strtoupper($req['item_descriptions'] ?? '')) ?></td>
                                            <td><?= htmlspecialchars($req['terms']) ?></td>
                                            <td><?= htmlspecialchars($req['mode']) ?></td>
                                            <td><?= htmlspecialchars(strtoupper($req['others'])) ?></td>
                                            <td><span class="badge badge-primary"><?= htmlspecialchars($req['department']) ?></span></td>
                                            <td class="text-right"><?= number_format((float)($req['total'] ?? 0), 2) ?></td>
                                            <td><span class="badge <?= $statusClass ?>"><?= ucfirst($req['status']) ?></span></td>
                                            <td>
                                                <?php if($imageFile || $pdfFile): ?>
                                                    <?php if($imageFile): ?>
                                                        <a href="#" class="viewAttachment mr-2" data-file="attached_pictures_far/<?= htmlspecialchars($imageFile) ?>">
                                                            <i class="fas fa-image"></i> Image
                                                        </a>
                                                    <?php endif; ?>
                                                    <?php if($pdfFile): ?>
                                                        <a href="#" class="viewAttachment" data-file="attached_pictures_far/<?= htmlspecialchars($pdfFile) ?>">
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
                            <a href="request.php" class="btn btn-primary btn-sm">
                                <i class="fas fa-plus-circle"></i> Create New FAR
                            </a>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        <footer class="sticky-footer bg-white">
            <div class="container my-auto text-center">
                <span>Copyright &copy; AIMS V1</span>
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

<!-- JS CDNs -->
<script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@4.6.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-easing/1.4.1/jquery.easing.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap4.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.bootstrap4.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>
<script src="https://cdn.jsdelivr.net/gh/BlackrockDigital/startbootstrap-sb-admin-2@4.1.4/js/sb-admin-2.min.js"></script>

<script>
$(document).ready(function() {
    var table = $('#farTable').DataTable({
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        order: [[0, 'desc']],
        paging: true,
        searching: true,
        info: true,
        responsive: true,
        dom: 'Bflrtip',
        buttons: ['copy', 'csv', 'excel', 'pdf'],
        language: {
            search: "Search:",
            lengthMenu: "Show _MENU_ entries",
            info: "Showing _START_ to _END_ of _TOTAL_ requests",
            infoEmpty: "No requests available",
            emptyTable: "No FAR requests found",
            paginate: {
                first: "First",
                last: "Last",
                next: "Next",
                previous: "Previous"
            }
        }
    });

    // Filters
    $('#filterDepartment').on('change', function() {
        table.column(10).search(this.value).draw();
    });
    $('#filterStatus').on('change', function() {
        table.column(12).search(this.value).draw();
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
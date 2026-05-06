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

include 'db_conn.php'; // $pdoAsset and $pdoUser

// ----------------------
// FETCH LOGGED IN USER
// ----------------------
$stmt = $pdoUser->prepare("SELECT EmployeeName FROM kane_users_login WHERE LoginID = ?");
$stmt->execute([$_SESSION['LoginID']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
$loggedInName = $user['EmployeeName'] ?? 'Unknown User';
$upperName = strtoupper($loggedInName);

// ----------------------
// APPROVER LIST
// ----------------------
$approvers = ["GRACE", "EVANGELINE", "SEIGO"];

// ----------------------
// COUNT PENDING FAR
// ----------------------
$sql = "SELECT COUNT(*) AS total_pending FROM far_requests WHERE LOWER(status) = 'pending'";
$stmt = $pdoAsset->prepare($sql);
$stmt->execute();
$row_pending = $stmt->fetch(PDO::FETCH_ASSOC);

// ----------------------
// COUNT APPROVED FAR
// ----------------------
$sql = "SELECT COUNT(*) AS total_far FROM far_requests WHERE LOWER(status) = 'approved'";
$stmt = $pdoAsset->prepare($sql);
$stmt->execute();
$row_total = $stmt->fetch(PDO::FETCH_ASSOC);

// ----------------------
// COUNT DISPOSED ASSETS
// ----------------------
$sql = "SELECT COUNT(*) AS total_fad FROM monitoring WHERE asset_status = 'DISPOSED'";
$stmt = $pdoAsset->prepare($sql);
$stmt->execute();
$row_totalfad = $stmt->fetch(PDO::FETCH_ASSOC);

// ----------------------
// TOTAL USD THIS YEAR
// ----------------------
$current_year = date('Y');
$sql = "
    SELECT 
        COALESCE(SUM(CAST(REPLACE(fi.price_usd, ',', '') AS DECIMAL(12,2))), 0) AS total_usd 
    FROM far_items fi
    INNER JOIN far_requests fr ON fi.far_id = fr.id
    WHERE YEAR(fr.date) = :year 
      AND fi.price_usd IS NOT NULL 
      AND fi.price_usd != ''
      AND fr.status = 'Approved'
";
$stmt = $pdoAsset->prepare($sql);
$stmt->execute(['year' => $current_year]);
$row_totalusd = $stmt->fetch(PDO::FETCH_ASSOC);

// ----------------------
// LATEST TRANSACTIONS
// ----------------------
$latest_far = $latest_fat = $latest_fad = null;
if (!in_array($upperName, $approvers)) {

    // ----------------- Latest FAR -----------------
    // Get the latest approved FAR request
    $stmt_far = $pdoAsset->prepare("
        SELECT fr.id, fr.date, GROUP_CONCAT(fi.asset_tag SEPARATOR ', ') AS asset_tags
        FROM far_requests fr
        JOIN far_items fi ON fi.far_id = fr.id
        WHERE fr.status = 'Approved'
        GROUP BY fr.id
        ORDER BY fr.date DESC
        LIMIT 1
    ");
    $stmt_far->execute();
    $far = $stmt_far->fetch(PDO::FETCH_ASSOC);
    if ($far) {
        $latest_far = [
            'title' => 'FAR Approved for Asset(s): ' . $far['asset_tags'],
            'date' => $far['date']
        ];
    }

    // ----------------- Latest FAT -----------------
    $stmt_fat = $pdoAsset->prepare("
        SELECT asset_tag_transfer AS ref_no, request_date AS date
        FROM asset_transfers
        WHERE status = 'Approved'
        ORDER BY transfer_date DESC
        LIMIT 1
    ");
    $stmt_fat->execute();
    $fat = $stmt_fat->fetch(PDO::FETCH_ASSOC);
    if ($fat) {
        $latest_fat = [
            'title' => 'Transfer Approved for Asset: ' . $fat['ref_no'],
            'date' => $fat['date']
        ];
    }

    // ----------------- Latest FAD -----------------
    $stmt_fad = $pdoAsset->prepare("
        SELECT asset_tag AS ref_no, disposal_date AS date
        FROM disposal
        ORDER BY disposal_date DESC
        LIMIT 1
    ");
    $stmt_fad->execute();
    $fad = $stmt_fad->fetch(PDO::FETCH_ASSOC);
    if ($fad) {
        $latest_fad = [
            'title' => 'Asset Disposed: ' . $fad['ref_no'],
            'date' => $fad['date']
        ];
    }
}

// Safe values
$total_pending = $row_pending['total_pending'] ?? 0;
$total_far = $row_total['total_far'] ?? 0;
$total_fad = $row_totalfad['total_fad'] ?? 0;
$total_usd = $row_totalusd['total_usd'] ?? 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>AIMS</title>
    <link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
    <link href="assets/plugins/fontawesome-free/css/all.min.css" rel="stylesheet">
    <link href="css/sb-admin-2.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,300,400,600,700,800,900" rel="stylesheet">
    <style>
        .dropdown-list { max-height: 300px; overflow-y: auto; }
        .notification-item { display: flex; align-items: center; padding: 8px; border-bottom: 1px solid #e3e6f0; text-decoration: none; color: inherit; }
        .notification-item:hover { background-color: #f8f9fc; }
        .notification-icon { width: 40px; height: 40px; border-radius: 50%; background-color: #1cc88a; color: white; display: flex; align-items: center; justify-content: center; margin-right: 10px; }
        .notification-text { font-size: 0.85rem; }
        .notification-date { font-size: 0.7rem; color: gray; }
    </style>
</head>
<body id="page-top">
<div id="wrapper">

    <!-- Sidebar -->
    <?php include 'sidebar.php'; ?>

    <div id="content-wrapper" class="d-flex flex-column">
        <div id="content">

            <!-- Topbar -->
            <nav class="navbar navbar-expand navbar-light bg-white topbar mb-4 static-top shadow">

                <button id="sidebarToggleTop" class="btn btn-link d-md-none rounded-circle mr-3">
                    <i class="fa fa-bars"></i>
                </button>

 <ul class="navbar-nav ml-auto">

<!-- FAR Notification -->
<?php if($latest_far): ?>
<li class="nav-item dropdown no-arrow mx-1">
    <a class="nav-link dropdown-toggle" href="javascript:void(0);" id="farDropdown" role="button"
       data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
        <i class="fas fa-file-alt fa-fw text-primary"></i>
        <span class="badge badge-danger badge-counter">1</span>
    </a>
    <div class="dropdown-list dropdown-menu dropdown-menu-right shadow animated--grow-in" aria-labelledby="farDropdown">
        <h6 class="dropdown-header">Latest FAR</h6>
        <a class="dropdown-item d-flex align-items-center" href="#">
            <div>
                <span class="font-weight-bold"><?= strtoupper($latest_far['title']) ?></span>
                <div class="notification-date"><?= date('M d, Y', strtotime($latest_far['date'])) ?></div>
            </div>
        </a>
    </div>
</li>
<?php endif; ?>

<!-- FAT Notification -->
<?php if($latest_fat): ?>
<li class="nav-item dropdown no-arrow mx-1">
    <a class="nav-link dropdown-toggle" href="javascript:void(0);" id="fatDropdown" role="button"
       data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
        <i class="fas fa-exchange-alt fa-fw text-warning"></i>
        <span class="badge badge-danger badge-counter">1</span>
    </a>
    <div class="dropdown-list dropdown-menu dropdown-menu-right shadow animated--grow-in" aria-labelledby="fatDropdown">
        <h6 class="dropdown-header">Latest FAT</h6>
        <a class="dropdown-item d-flex align-items-center" href="#">
            <div>
                <span class="font-weight-bold"><?= strtoupper($latest_fat['title']) ?></span>
                <div class="notification-date"><?= date('M d, Y', strtotime($latest_fat['date'])) ?></div>
            </div>
        </a>
    </div>
</li>
<?php endif; ?>

<!-- FAD Notification -->
<?php if($latest_fad): ?>
<li class="nav-item dropdown no-arrow mx-1">
    <a class="nav-link dropdown-toggle" href="javascript:void(0);" id="fadDropdown" role="button"
       data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
        <i class="fas fa-trash-alt fa-fw text-danger"></i>
        <span class="badge badge-danger badge-counter">1</span>
    </a>
    <div class="dropdown-list dropdown-menu dropdown-menu-right shadow animated--grow-in" aria-labelledby="fadDropdown">
        <h6 class="dropdown-header">Latest FAD</h6>
        <a class="dropdown-item d-flex align-items-center" href="#">
            <div>
                <span class="font-weight-bold"><?= strtoupper($latest_fad['title']) ?></span>
                <div class="notification-date"><?= date('M d, Y', strtotime($latest_fad['date'])) ?></div>
            </div>
        </a>
    </div>
</li>
<?php endif; ?>

                    <div class="topbar-divider d-none d-sm-block"></div>

                    <!-- USER -->
                    <li class="nav-item dropdown no-arrow">
                        <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button"
                           data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                            <span class="mr-2 d-none d-lg-inline text-gray-600 small">GOOD DAY <?= htmlspecialchars($upperName) ?></span>
                            <img class="img-profile rounded-circle" src="img/undraw_profile.svg">
                        </a>
                        <div class="dropdown-menu dropdown-menu-right shadow animated--grow-in" aria-labelledby="userDropdown">
                            <a class="dropdown-item" href="#" data-toggle="modal" data-target="#logoutModal"><i class="fas fa-sign-out-alt fa-sm fa-fw mr-2 text-gray-400"></i>Logout</a>
                        </div>
                    </li>

                </ul>
            </nav>
            <!-- End of Topbar -->

            <!-- DASHBOARD CONTENT -->
            <div class="container-fluid">
                <div class="d-sm-flex align-items-center justify-content-between mb-4">
                    <h1 class="h3 mb-0 text-gray-800">DASHBOARD</h1>
                </div>

<div class="row justify-content-center">

    <!-- Total Asset Requests -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-left-success shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Total Asset Requests</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $total_far ?></div>
                    </div>
                    <div class="col-auto"><i class="fas fa-clipboard-list fa-3x"></i></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Pending FAR Approval Request -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-left-warning shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Pending FAR Approval Request</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $total_pending ?></div>
                    </div>
                    <div class="col-auto"><i class="fas fa-bell fa-3x"></i></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total USD This Year -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-left-info shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Total USD (<?= $current_year ?>)</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">$<?= number_format($total_usd, 2) ?></div>
                    </div>
                    <div class="col-auto"><i class="fas fa-dollar-sign fa-3x"></i></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Total Asset Disposal -->
    <div class="col-xl-3 col-md-6 mb-4">
        <div class="card border-left-primary shadow h-100 py-2">
            <div class="card-body">
                <div class="row no-gutters align-items-center">
                    <div class="col mr-2">
                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Asset Disposal</div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $total_fad ?></div>
                    </div>
                    <div class="col-auto"><i class="fas fa-trash fa-3x"></i></div>
                </div>
            </div>
        </div>
    </div>

</div>
                <!-- Recent Asset Requests Table -->
                <div class="row">
                    <div class="col-lg-12 mb-4">
                        <div class="card shadow mb-4">
                            <div class="card-header py-3">
                                <h6 class="m-0 font-weight-bold text-primary">Recent Asset Requests</h6>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-bordered table-hover" width="100%" cellspacing="0">
                                        <thead class="thead-light">
                                        <tr>
                                            <th>FAR No</th>
                                            <th>Requested By</th>
                                            <th>Location</th>
                                            <th>Status</th>
                                            <th>Date</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        <?php
                                        $sql_recent = "SELECT far_no, prepared_by, place_delivery, status, date 
                                                       FROM far_requests 
                                                       ORDER BY date DESC 
                                                       LIMIT 5";
                                        $stmt_recent = $pdoAsset->prepare($sql_recent);
                                        $stmt_recent->execute();
                                        $recent_requests = $stmt_recent->fetchAll(PDO::FETCH_ASSOC);

                                        if ($recent_requests) {
                                            foreach ($recent_requests as $request) {
                                                $status_class = '';
                                                switch(strtolower($request['status'])) {
                                                    case 'approved':
                                                        $status_class = 'badge-success';
                                                        break;
                                                    case 'pending':
                                                        $status_class = 'badge-warning';
                                                        break;
                                                    case 'rejected':
                                                        $status_class = 'badge-danger';
                                                        break;
                                                    default:
                                                        $status_class = 'badge-secondary';
                                                }
                                                echo "<tr>
                                                        <td>{$request['far_no']}</td>
                                                        <td>{$request['prepared_by']}</td>
                                                        <td>{$request['place_delivery']}</td>
                                                        <td><span class='badge {$status_class}'>" . strtoupper($request['status']) . "</span></td>
                                                        <td>" . date('M d, Y', strtotime($request['date'])) . "</td>
                                                      </tr>";
                                            }
                                        } else {
                                            echo "<tr><td colspan='5' class='text-center'>No recent requests found.</td></tr>";
                                        }
                                        ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
            <!-- End container-fluid -->

            <!-- Footer -->
            <footer class="sticky-footer bg-white">
                <div class="container my-auto">
                    <div class="copyright text-center my-auto">
                        <span>Copyright &copy; AIMS V1</span>
                    </div>
                </div>
            </footer>

        </div>
        <!-- End Content Wrapper -->

    </div>
    <!-- End Page Wrapper -->

    <a class="scroll-to-top rounded" href="#page-top"><i class="fas fa-angle-up"></i></a>

    <!-- Logout Modal -->
    <div class="modal fade" id="logoutModal" tabindex="-1" role="dialog">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Ready to Leave?</h5>
                    <button class="close" type="button" data-dismiss="modal"><span>&times;</span></button>
                </div>
                <div class="modal-body">Select "Logout" below if you are ready to end your current session.</div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" type="button" data-dismiss="modal">Cancel</button>
                    <a class="btn btn-primary" href="logout.php">Logout</a>
                </div>
            </div>
        </div>
    </div>

<!-- JS -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-easing/1.4.1/jquery.easing.min.js"></script>
<script src="asset_tag_system/asset_tag_system/js/sb-admin-2.min.js"></script>

</body>
</html>
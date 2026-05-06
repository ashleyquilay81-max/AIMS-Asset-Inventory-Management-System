<?php
// Detect the current active page
$current_page = basename($_SERVER['PHP_SELF']);

// ------------------
// Asset DB Connection (already in db_conn.php)
// ------------------
include 'db_conn.php'; // makes $pdoAsset and $pdoUser available

$currentLoginID = $_SESSION['LoginID'] ?? '';
$currentUser = $_SESSION['user_name'] ?? 'Unknown';

// ------------------
// Map users to their roles for turn-based approvals
// ------------------
require_once 'approvers_helper.php';

// Get approver role from database
$userRole = getUserApproverRole($pdoAsset, $currentLoginID);

// ------------------
// Check user type
// ------------------
$restrictedLoginIDs = ['15-002','yagi','11-010', '02-711'];
$isRestricted = in_array($currentLoginID, $restrictedLoginIDs);
$isJenniferGallos = ($currentLoginID === '02-711');

// ------------------
// Determine dynamic labels based on user role
// ------------------
$farApprovalLabel = $userRole ? "FAR Approval" : "FAR Tracker";
$fatApprovalLabel = $userRole ? "FAT Approval" : "FAT Tracker";
$fadApprovalLabel = $userRole ? "FAD Approval" : "FAD Tracker";

// ------------------
// Fetch pending counts for turn-based approvals
// ------------------
$pending_far_count = 0;
$declined_far_count = 0;
$pending_fat_count = 0;
$pending_fad_count = 0;

if ($userRole) {
    // ===== FAR Pending Count =====
    if ($userRole === 'grace') {
        $far_stmt = $pdoAsset->query("
            SELECT COUNT(DISTINCT id) as total FROM far_requests 
            WHERE status='Pending' AND (forward_to IS NULL OR forward_to='' OR forward_to='grace')
        ");
    } elseif ($userRole === 'evangeline' || $userRole === 'seigo') {
        $far_stmt = $pdoAsset->query("
            SELECT COUNT(DISTINCT id) as total FROM far_requests 
            WHERE status='Pending' AND forward_to='$userRole'
        ");
    } else {
        $far_stmt = $pdoAsset->query("
            SELECT COUNT(DISTINCT id) as total FROM far_requests 
            WHERE status='Pending'
        ");
    }
    $pending_far_count = $far_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

    // ===== Declined FAR Count =====
    $declined_far_stmt = $pdoAsset->query("SELECT COUNT(DISTINCT id) as total FROM far_requests WHERE status = 'Declined'");
    $declined_far_count = $declined_far_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

    // ===== FAT Pending Count =====
    if ($userRole === 'grace') {
        $fat_stmt = $pdoAsset->query("
            SELECT COUNT(DISTINCT id) as total FROM asset_transfers 
            WHERE status='Pending' AND (forward_to IS NULL OR forward_to='' OR forward_to='grace')
        ");
    } elseif ($userRole === 'evangeline' || $userRole === 'seigo') {
        $fat_stmt = $pdoAsset->query("
            SELECT COUNT(DISTINCT id) as total FROM asset_transfers 
            WHERE status='Pending' AND forward_to='$userRole'
        ");
    } else {
        $fat_stmt = $pdoAsset->query("
            SELECT COUNT(DISTINCT id) as total FROM asset_transfers 
            WHERE status='Pending'
        ");
    }
    $pending_fat_count = $fat_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

    // ===== FAD Pending Count (4-Approver System) =====
    if ($userRole === 'grace') {
        $fad_stmt = $pdoAsset->query("
            SELECT COUNT(DISTINCT disposal_batch_id) as total FROM disposal 
            WHERE status='Pending' AND (forward_to IS NULL OR forward_to='' OR forward_to='grace')
        ");
    } elseif ($userRole === 'jeniffer') {
        $fad_stmt = $pdoAsset->query("
            SELECT COUNT(DISTINCT disposal_batch_id) as total FROM disposal 
            WHERE status='Pending' AND forward_to='jeniffer'
        ");
    } elseif ($userRole === 'evangeline') {
        $fad_stmt = $pdoAsset->query("
            SELECT COUNT(DISTINCT disposal_batch_id) as total FROM disposal 
            WHERE status='Pending' AND forward_to='evangeline'
        ");
    } elseif ($userRole === 'seigo') {
        $fad_stmt = $pdoAsset->query("
            SELECT COUNT(DISTINCT disposal_batch_id) as total FROM disposal 
            WHERE status='Pending' AND forward_to='seigo'
        ");
    } else {
        $fad_stmt = $pdoAsset->query("
            SELECT COUNT(DISTINCT disposal_batch_id) as total FROM disposal 
            WHERE status='Pending'
        ");
    }
    $pending_fad_count = $fad_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
} else {
    // Non-restricted users (view all pending)
    $far_stmt = $pdoAsset->query("SELECT COUNT(DISTINCT id) as total FROM far_requests WHERE status='Pending'");
    $pending_far_count = $far_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

    $declined_far_stmt = $pdoAsset->query("SELECT COUNT(DISTINCT id) as total FROM far_requests WHERE status = 'Declined'");
    $declined_far_count = $declined_far_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

    $fat_stmt = $pdoAsset->query("SELECT COUNT(DISTINCT id) as total FROM asset_transfers WHERE status='Pending'");
    $pending_fat_count = $fat_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;

    $fad_stmt = $pdoAsset->query("SELECT COUNT(DISTINCT disposal_batch_id) as total FROM disposal WHERE asset_status='Pending'");
    $pending_fad_count = $fad_stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
}
?>

<ul class="navbar-nav bg-gradient-primary sidebar sidebar-dark accordion" id="accordionSidebar">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
        <!-- Sidebar - Brand -->
        <a class="sidebar-brand d-flex align-items-center justify-content-center py-3" href="dashboard.php">
            <img src="img/AIMS.png" alt="TrackSync Logo" style="width:100px; height:50px; object-fit:cover;">
        </a>


    <hr class="sidebar-divider my-1">

    <?php if (!$isRestricted && !$isJenniferGallos): ?>
        <!-- Dashboard -->
        <li class="nav-item <?= $current_page == 'dashboard.php' ? 'active' : '' ?>">
            <a class="nav-link" href="dashboard.php">
                <i class="fas fa-fw fa-tachometer-alt"></i>
                <span>Dashboard</span>
            </a>
        </li>

        <hr class="sidebar-divider">

        <!-- FAR Section -->
        <div class="sidebar-heading">FIXED ASSET REQUEST</div>

        <li class="nav-item <?= $current_page == 'request.php' ? 'active' : '' ?>">
            <a class="nav-link nav-link-subitem" href="request.php">
                <i class="fas fa-plus"></i>
                <span>Request</span>
            </a>
        </li>

        <li class="nav-item <?= $current_page == 'view_far.php' ? 'active' : '' ?>">
            <a class="nav-link nav-link-subitem" href="view_far.php">
                <i class="fas fa-eye"></i>
                <span>View Request</span>
            </a>
        </li>
        <li class="nav-item <?= $current_page == 'select_print_far.php' ? 'active' : '' ?>">
            <a class="nav-link nav-link-subitem" href="select_print_far.php">
                <i class="fas fa-print"></i>
                <span>Print FAR</span>
            </a>
        </li>
    <?php endif; ?>

    <!-- Approval FAR Item (shown to restricted users but NOT to Jeniffer) -->
    <?php if (!$isJenniferGallos): ?>
        <li class="nav-item <?= $current_page == 'approval_far.php' ? 'active' : '' ?>">
            <a class="nav-link nav-link-subitem d-flex justify-content-between align-items-center" href="approval_far.php">
                <span>
                    <i class="fas fa-check"></i>
                    <span><?= $farApprovalLabel ?></span>
                </span>
                <?php if ($pending_far_count > 0): ?>
                    <span class="badge badge-danger"><?= $pending_far_count ?></span>
                <?php endif; ?>
            </a>
        </li>

        <!-- Declined FAR Item (shown to restricted users but NOT to Jeniffer) -->
        <li class="nav-item <?= $current_page == 'declined_far.php' ? 'active' : '' ?>">
            <a class="nav-link nav-link-subitem d-flex justify-content-between align-items-center" href="declined_far.php">
                <span>
                    <i class="fas fa-times"></i>
                    <span>Declined FAR</span>
                </span>
                <?php if ($declined_far_count > 0): ?>
                    <span class="badge badge-danger"><?= $declined_far_count ?></span>
                <?php endif; ?>
            </a>
        </li>

        <hr class="sidebar-divider">
    <?php endif; ?>

    <?php if (!$isRestricted && !$isJenniferGallos): ?>
        <!-- FAT Section -->
        <div class="sidebar-heading">FIXED ASSET TRANSFER</div>
        <li class="nav-item <?= $current_page == 'transfer.php' ? 'active' : '' ?>">
            <a class="nav-link nav-link-subitem" href="transfer.php">
                <i class="fas fa-arrow-right"></i>
                <span>Transfer</span>
            </a>
        </li>

        <li class="nav-item <?= $current_page == 'select_print_fat.php' ? 'active' : '' ?>">
            <a class="nav-link nav-link-subitem" href="select_print_fat.php">
                <i class="fas fa-print"></i>
                <span>Print FAT</span>
            </a>
        </li>

        <!-- View FAT Item (added to sidebar under FAT section) -->
        <li class="nav-item <?= $current_page == 'viewfat.php' ? 'active' : '' ?>">
            <a class="nav-link nav-link-subitem" href="viewfat.php">
                <i class="fas fa-eye"></i>
                <span>View FAT</span>
            </a>
        </li>
    <?php endif; ?>

    <!-- Approval FAT Item (shown to all users except Jeniffer) -->
    <?php if (!$isJenniferGallos): ?>
        <li class="nav-item <?= $current_page == 'status.php' ? 'active' : '' ?>">
            <a class="nav-link nav-link-subitem d-flex justify-content-between align-items-center" href="status.php">
                <span>
                    <i class="fas fa-check"></i>
                    <span><?= $fatApprovalLabel ?></span>
                </span>
                <?php if ($pending_fat_count > 0): ?>
                    <span class="badge badge-danger"><?= $pending_fat_count ?></span>
                <?php endif; ?>
            </a>
        </li>

        <hr class="sidebar-divider">
    <?php endif; ?>

    <?php if (!$isRestricted && !$isJenniferGallos): ?>
        <!-- FAD Section -->
        <div class="sidebar-heading">FIXED ASSET DISPOSAL</div>
        <li class="nav-item <?= $current_page == 'disposal.php' ? 'active' : '' ?>">
            <a class="nav-link nav-link-subitem" href="disposal.php">
                <i class="fas fa-minus"></i>
                <span>Disposal</span>
            </a>
        </li>

        <!-- View Disposal Item (added to sidebar under FAD section) -->
        <li class="nav-item <?= $current_page == 'viewdisposal.php' ? 'active' : '' ?>">
            <a class="nav-link nav-link-subitem" href="viewdisposal.php">
                <i class="fas fa-eye"></i>
                <span>View Disposal</span>
            </a>
        </li>
        <li class="nav-item <?= $current_page == 'select_print_fad.php' ? 'active' : '' ?>">
            <a class="nav-link nav-link-subitem" href="select_print_fad.php ">
                <i class="fas fa-print"></i>
                <span>Print FAD</span>
            </a>
        </li>
    <?php endif; ?>

    <!-- Approval FAD Item (shown to all users including Jeniffer) -->
    <li class="nav-item <?= $current_page == 'disposal_approval.php' ? 'active' : '' ?>">
        <a class="nav-link nav-link-subitem d-flex justify-content-between align-items-center" href="disposal_approval.php">
            <span>
                <i class="fas fa-check"></i>
                <span><?= $fadApprovalLabel ?></span>
            </span>
            <?php if ($pending_fad_count > 0): ?>
                <span class="badge badge-danger"><?= $pending_fad_count ?></span>
            <?php endif; ?>
        </a>
    </li>

    <hr class="sidebar-divider">
    
    <!-- Monitoring (always shown) -->
    <li class="nav-item <?= $current_page == 'monitoring.php' ? 'active' : '' ?>">
        <a class="nav-link" href="monitoring.php">
            <i class="fas fa-eye"></i>
            <span>Monitoring</span>
        </a>
    </li>
    
    <?php if (!$isRestricted): ?>
        <li class="nav-item <?= $current_page == 'print_sticker.php' ? 'active' : '' ?>">
            <a class="nav-link" href="print_sticker.php">
                <i class="fas fa-sticky-note"></i>
                <span>Print Sticker</span>
            </a>
        </li>
    <?php endif; ?>

    <!-- Sidebar Footer -->
    <div class="sidebar-footer text-center text-white-50 small mb-3">
        <span>AIMS v1.0.0<br>© <?= date('Y') ?> KANEPACKAGE PHILIPPINE, INC.</span>
    </div>

    <!-- Sidebar Toggler -->
    <div class="text-center d-none d-md-inline">
        <button class="rounded-circle border-0" id="sidebarToggle"></button>
    </div>
</ul>

<!-- Sidebar Styles -->
<style>
/* ===== Sidebar Background ===== */
.bg-gradient-primary {
    background: linear-gradient(to bottom, #1e3c72, #2a5298) !important;
}

/* ===== Sidebar Brand ===== */
.sidebar-brand {
    padding: 0.2rem 0.4rem !important;
    font-size: 0.7rem;
}
.sidebar-brand i {
    font-size: 1rem;
    margin-right: 3px;
}

/* ===== Sidebar Headings ===== */
.sidebar-heading {
    text-transform: uppercase;
    font-weight: 700;
    font-size: 0.55rem;
    color: #fff;
    padding: 0.15rem 0.5rem;
    margin-top: 0.15rem;
}

/* ===== Sidebar Items ===== */
.sidebar .nav-item .nav-link {
    color: #fff;
    padding: 0.25rem 0.5rem;
    display: flex;
    align-items: center;
    font-size: 0.7rem;
    transition: background 0.2s;
}
.sidebar .nav-item .nav-link:hover {
    background-color: #3456a1;
    color: #fff;
}
.sidebar .nav-item.active > .nav-link {
    background-color: #4b7bcf;
    font-weight: 700;
}

/* ===== Sidebar Sub-Items ===== */
.nav-link-subitem {
    padding-left: 0.8rem !important;
    font-size: 0.65rem;
    color: rgba(255,255,255,0.85);
}
.nav-link-subitem:hover {
    background-color: #3456a1 !important;
    color: #fff !important;
}
.nav-item.active > .nav-link-subitem {
    background-color: #4b7bcf !important;
    color: #fff !important;
    font-weight: 700;
}

/* ===== Badge Styles ===== */
.badge-danger {
    background-color: #dc3545 !important;
    color: #fff !important;
    padding: 0.1rem 0.25rem;
    border-radius: 7px;
    font-size: 0.6rem;
    font-weight: 700;
    margin-left: 0.15rem;
}
.nav-item.active > .nav-link-subitem .badge-danger {
    background-color: #ff6b6b !important;
}

/* ===== Icons ===== */
.sidebar i {
    margin-right: 3px;
}

/* ===== Sidebar Footer ===== */
.sidebar-footer {
    font-size: 0.5rem;
    color: #fff;
    text-align: center;
    padding: 0.1rem 0.4rem;
}

/* ===== Divider ===== */
.sidebar-divider {
    border-top: 1px solid rgba(255,255,255,0.2);
    margin: 0.1rem 0;
}

/* ===== Sidebar Toggle Button ===== */
#sidebarToggle {
    width: 2.5rem;
    height: 2.5rem;
    text-align: center;
    margin-bottom: 1rem;
    cursor: pointer;
    background-color: rgba(255, 255, 255, 0.2);
}

#sidebarToggle:hover {
    background-color: rgba(255, 255, 255, 0.25);
}

#sidebarToggle:active {
    background-color: rgba(255, 255, 255, 0.3);
}

#sidebarToggle::after {
    font-weight: 900;
    content: '\f104';
    font-family: 'Font Awesome 6 Free';
    margin-right: 0.1rem;
}

/* ===== Sidebar Toggled State ===== */
.sidebar.toggled {
    overflow: hidden;
    width: 0 !important;
}

.sidebar.toggled #sidebarToggle::after {
    content: '\f105';
    font-family: 'Font Awesome 6 Free';
    margin-left: 0.25rem;
}

.sidebar.toggled .sidebar-brand {
    display: none;
}

.sidebar.toggled .nav-item .nav-link {
    text-align: center;
    padding: 0.75rem 1rem;
    width: 6.5rem;
}

.sidebar.toggled .nav-item .nav-link span {
    font-size: 0.65rem;
    display: block;
}

.sidebar.toggled .sidebar-heading {
    text-align: center;
}

/* ===== Responsive Sidebar Behavior ===== */
@media (min-width: 768px) {
    .sidebar {
        width: 14rem !important;
    }
    
    .sidebar.toggled {
        overflow: visible;
        width: 6.5rem !important;
    }
    
    .sidebar.toggled .nav-item .nav-link {
        display: block;
    }
    
    .sidebar.toggled .nav-item .collapse,
    .sidebar.toggled .nav-item .collapsing {
        display: none;
    }
    
    .sidebar.toggled .sidebar-heading {
        display: none;
    }
}

@media (max-width: 767.98px) {
    .sidebar {
        width: 0 !important;
    }
    
    .sidebar.toggled {
        width: 14rem !important;
    }
    
    #sidebarToggle::after {
        display: none;
    }
}
</style>

<!-- Sidebar Toggle JavaScript -->
<script>
(function() {
    "use strict";

    // Toggle the side navigation
    const sidebarToggle = document.getElementById("sidebarToggle");
    
    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function(e) {
            e.preventDefault();
            document.body.classList.toggle("sidebar-toggled");
            document.querySelector(".sidebar").classList.toggle("toggled");
            
            // Close all collapse elements when sidebar is toggled
            if (document.querySelector(".sidebar").classList.contains("toggled")) {
                const collapseElements = document.querySelectorAll('.sidebar .collapse');
                collapseElements.forEach(function(collapse) {
                    if (collapse.classList.contains('show')) {
                        collapse.classList.remove('show');
                    }
                });
            }
        });
    }

    // Close any open menu accordions when window is resized below 768px
    window.addEventListener('resize', function() {
        if (window.innerWidth < 768) {
            const collapseElements = document.querySelectorAll('.sidebar .collapse');
            collapseElements.forEach(function(collapse) {
                if (collapse.classList.contains('show')) {
                    collapse.classList.remove('show');
                }
            });
        }
    });

    // Prevent the content wrapper from scrolling when the fixed side navigation hovered over
    const fixedPlugins = document.querySelector('body.fixed-nav .sidebar');
    if (fixedPlugins) {
        fixedPlugins.addEventListener('mousewheel', function(e) {
            if (window.innerWidth > 768) {
                const delta = e.deltaY || -e.wheelDelta || e.detail;
                this.scrollTop += delta;
                e.preventDefault();
            }
        });
    }
})();
</script>
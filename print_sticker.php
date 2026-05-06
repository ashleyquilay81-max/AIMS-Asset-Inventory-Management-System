<?php
session_start();

// --- SESSION CHECK ---
if (
    !isset($_SESSION['LoginID']) ||
    !isset($_SESSION['what_system']) ||
    $_SESSION['what_system'] !== 'TRACKSYNC'
) {
    header('Location: login.php');
    exit;
}

include 'db_conn.php'; // $pdoAsset, $pdoUser

$error_message = "";

// --- Configs ---
$perPage = 5;
$currentPage = max(1, (int)($_GET['page'] ?? 1));
$searchQuery = trim($_GET['search'] ?? '');

// --- Helper functions ---
function getStickerConfig($size) {
    $configs = [
        'small' => ['width'=>'3in','height'=>'2.5in','fontSize'=>'10px','ctrlValueFontSize'=>'12px','logoWidth'=>'49px','headerPadding'=>'8px','logoTop'=>'0','logoLeft'=>'0','orientation'=>'landscape','stickersPerPage'=>9,'grid'=>'grid-template-columns: repeat(3, 3in); grid-template-rows: repeat(3, 2.5in);','contentPadding'=>'5px','qrCodeWidth'=>'50px','paragraphMargin'=>'2px','footerPadding'=>'5px','footerFontSize'=>'10px'],
        'medium'=> ['width'=>'5in','height'=>'3.5in','fontSize'=>'15px','ctrlValueFontSize'=>'16px','logoWidth'=>'69px','headerPadding'=>'8px','logoTop'=>'0','logoLeft'=>'0','orientation'=>'landscape','stickersPerPage'=>4,'grid'=>'grid-template-columns: repeat(2, 5in); grid-template-rows: repeat(2, 3.5in);','contentPadding'=>'10px','qrCodeWidth'=>'90px','paragraphMargin'=>'1px','footerPadding'=>'10px','footerFontSize'=>'20px'],
        'large' => ['width'=>'6.7in','height'=>'4.7in','fontSize'=>'20px','ctrlValueFontSize'=>'22px','logoWidth'=>'85px','headerPadding'=>'8px','logoTop'=>'0','logoLeft'=>'0','orientation'=>'portrait','stickersPerPage'=>2,'grid'=>'grid-template-columns: 6.7in; grid-template-rows: repeat(2, 4.7in);','contentPadding'=>'5px','qrCodeWidth'=>'110px','paragraphMargin'=>'2px','footerPadding'=>'20px','footerFontSize'=>'25px']
    ];
    return $configs[$size] ?? $configs['small'];
}

function getLocationColor($code) {
    $colors = ['02'=>'#51a949','04'=>'#ea7c32','05'=>'#A020F0','01'=>'#0072BC'];
    return $colors[$code] ?? '#0072BC';
}

function getCurrencySymbol($currency) {
    // Normalize currency value
    $currency = strtolower(trim($currency));
    
    $symbols = [
        'peso' => '₱',
        'php' => '₱',
        'usd' => '$',
        'dollar' => '$',
        'jpy' => '¥',
        'yen' => '¥',
        'eur' => '€',
        'euro' => '€',
        'gbp' => '£',
        'pound' => '£'
    ];
    
    return $symbols[$currency] ?? '₱';
}

// --- Handle form submission ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selected_ids = $_POST['asset_ids'] ?? [];
    $sticker_size = $_POST['sticker_size'] ?? 'small';
    $department_inputs = $_POST['department'] ?? [];
    $tagging_date_inputs = $_POST['tagging_date'] ?? [];
    $model_inputs = $_POST['model_inputs'] ?? [];
    $serial_inputs = $_POST['serial_inputs'] ?? [];

    if (empty($selected_ids)) $error_message = "No assets selected. Please select at least one.";
    else {
        $in = str_repeat('?,', count($selected_ids)-1) . '?';
        
        // Updated query to get currency properly
        $stmt = $pdoAsset->prepare("
            SELECT 
                m.id, 
                m.asset_tag_number, 
                m.asset_description, 
                m.supplier,
                m.manufacturer_brand,
                m.price_orig_curr, 
                m.acquisition_date, 
                m.asset_status, 
                m.department,
                at.status AS transfer_status,
                COALESCE(LOWER(TRIM(fi.currency)), 'peso') AS currency
            FROM monitoring m
            LEFT JOIN asset_transfers at ON m.asset_tag_number = at.asset_tag_transfer
            LEFT JOIN far_items fi ON m.asset_tag_number = fi.asset_tag
            WHERE m.id IN ($in) 
            AND (at.id IS NULL OR at.status='approved') 
            AND LOWER(TRIM(m.asset_status)) != 'disposed'
        ");
        $stmt->execute($selected_ids);
        $assets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Debug: Log the currencies
        error_log("DEBUG - Assets fetched for printing:");
        foreach($assets as $a) {
            error_log("Asset ID: {$a['id']}, Tag: {$a['asset_tag_number']}, Currency: '{$a['currency']}'");
        }

        // --- Batch update ---
        try {
            $pdoAsset->beginTransaction();
            $updateStmt = $pdoAsset->prepare("
                UPDATE monitoring SET model_no=?, serial_no=?, tagging_date=?, asset_tag_size=? WHERE asset_tag_number=?
            ");
            foreach ($assets as $asset) {
                $updateStmt->execute([
                    $model_inputs[$asset['id']] ?? '',
                    $serial_inputs[$asset['id']] ?? '',
                    $tagging_date_inputs[$asset['id']] ?? date('Y-m-d'),
                    $sticker_size,
                    $asset['asset_tag_number']
                ]);
            }
            $pdoAsset->commit();
        } catch (Exception $e) {
            $pdoAsset->rollBack();
            $error_message = "Error updating assets: ".$e->getMessage();
        }

        if (!$error_message) {
            // --- Generate stickers directly, no session ---
            $stickerConfig = getStickerConfig($sticker_size);
            $baseUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS']==='on' ? 'https' : 'http') . '://'.$_SERVER['HTTP_HOST'].dirname($_SERVER['PHP_SELF']);

            // Precompute values
            foreach ($assets as &$asset) {
                $parts = explode('-',$asset['asset_tag_number']);
                $asset['color'] = getLocationColor($parts[2] ?? '');
                $asset['symbol'] = getCurrencySymbol($asset['currency']);
                $asset['formatted_price'] = number_format((float)$asset['price_orig_curr'],2);
                $asset['formatted_acq_date'] = !empty($asset['acquisition_date']) ? date("d/m/Y", strtotime($asset['acquisition_date'])) : '';
                
                // Debug log
                error_log("Asset {$asset['asset_tag_number']}: Currency='{$asset['currency']}', Symbol='{$asset['symbol']}'");
            }
            unset($asset);
            
            // --- Output print page ---
            echo '<!DOCTYPE html><html><head><title>Print Stickers</title><meta charset="utf-8">';
            echo '<style>
            @page{margin:0; size:'.$stickerConfig['orientation'].';}
            body{font-family:Arial;margin:0;padding:0;}
            .page{display:grid;'.$stickerConfig['grid'].';width:100%;min-height:100vh;page-break-after:always;gap:0;justify-content:center;align-content:start;}
            .sticker{width:'.$stickerConfig['width'].';height:'.$stickerConfig['height'].';border:1px solid #000;display:flex;flex-direction:column;justify-content:space-between;box-sizing:border-box;text-align:left;margin:0;padding:0;page-break-inside:avoid;}
            .header{display:flex;align-items:center;justify-content:center;position:relative;color:white;padding:'.$stickerConfig['headerPadding'].';font-weight:bold;font-size:'.$stickerConfig['fontSize'].';text-align:center;}
            .header img{position:absolute;top:'.$stickerConfig['logoTop'].';left:'.$stickerConfig['logoLeft'].';width:'.$stickerConfig['logoWidth'].';height:auto;}
            .content{padding:'.$stickerConfig['contentPadding'].';font-size:'.$stickerConfig['fontSize'].';color:#000;flex-grow:1;display:flex;flex-direction:column;justify-content:space-around;position:relative;padding-right:calc('.$stickerConfig['qrCodeWidth'].'+20px);}
            .ctrl{text-align:center;}.ctrl .value{font-size:'.$stickerConfig['ctrlValueFontSize'].';font-weight:bold;}
            .content p{margin:'.$stickerConfig['paragraphMargin'].' 0;}
            .content .value{color:#000;text-decoration:underline;font-weight:bold;}
            .footer{color:white;text-align:center;font-weight:bold;padding:'.$stickerConfig['footerPadding'].';margin-top:auto;font-size:'.$stickerConfig['footerFontSize'].';display:flex;align-items:center;justify-content:center;}
            .date-qr-row{position:relative;padding-right:calc('.$stickerConfig['qrCodeWidth'].'+20px);}
            .qr-code{position:absolute;bottom:10px;right:10px;width:'.$stickerConfig['qrCodeWidth'].';height:auto;border:1px solid #000;}
            </style></head><body>';

            $pages = array_chunk($assets, $stickerConfig['stickersPerPage']);
            foreach($pages as $pageAssets){
                echo '<div class="page">';
                foreach($pageAssets as $asset){
                    $department = htmlspecialchars($department_inputs[$asset['id']] ?? $asset['department']);
                    $model = htmlspecialchars($model_inputs[$asset['id']] ?? '');
                    $serial = htmlspecialchars($serial_inputs[$asset['id']] ?? '');
                    $tag_date = htmlspecialchars($tagging_date_inputs[$asset['id']] ?? date('Y-m-d'));
                    $formatted_tag_date = !empty($tag_date) ? date("d/m/Y", strtotime($tag_date)) : '';
                    $supplier = htmlspecialchars($asset['supplier'] ?? '');
                    $manufacturer = htmlspecialchars($asset['manufacturer_brand'] ?? '');
                    echo '<div class="sticker">';
                    echo '<div class="header" style="background:'.$asset['color'].';"><img src="'.$baseUrl.'/img/kpwbg.jpeg" alt="Logo">PROPERTY OF<br>KANEPACKAGE PHILIPPINE, INC.<br>FIXED ASSET TAG</div>';
                    echo '<div class="content">';
                    echo '<div class="ctrl">CTRL NO.: <span class="value">'.$asset['asset_tag_number'].'</span></div>';
                    echo '<p><b>ASSET DESCRIPTION:</b> <span class="value" style="text-transform: uppercase;">'.htmlspecialchars($asset['asset_description']).'</span></p>';
                    echo '<p><b>MODEL NO./SERIAL NO.:</b> <span class="value">'.$model.' / '.$serial.'</span></p>';
                    echo '<p><b>SUPPLIER / MANUFACTURER:</b> <span class="value" style="text-transform: uppercase;">'.$supplier.' / '.$manufacturer.'</span></p>';
                    echo '<p><b>ACQUISITION COST:</b> <span class="value">'.$asset['symbol'].$asset['formatted_price'].'</span></p>';
                    echo '<p><b>ACQUISITION DATE:</b> <span class="value">'.$asset['formatted_acq_date'].'</span></p>';
                    echo '<p><b>LOCATION:</b> <span class="value" style="text-transform: uppercase;">'.htmlspecialchars($department).'</span></p>';
                    echo '<p><b>TAGGING DATE:</b> <span class="value">'.$formatted_tag_date.'</span></p>';
                    echo '</div>';
                    echo '<div class="date-qr-row">
        <img src="./generate_qr.php?tag=' . urlencode($asset['asset_tag_number']) . '" 
             class="qr-code" alt="QR Code">
      </div>';
                    echo '<div class="footer" style="background:'.$asset['color'].';">PLEASE DO NOT REMOVE</div>';
                    echo '</div>';
                }
                echo '</div>';
            }
            echo '<script>window.onload=function(){window.print();window.close();}</script>';
            echo '</body></html>';
            exit;
        }
    }
}

// --- Fetch data for listing page ---
$baseQuery = "
SELECT 
    m.id, 
    m.asset_tag_number AS asset_tag_transfer, 
    m.asset_description AS description, 
    m.supplier,
    m.price_orig_curr AS unit_price, 
    m.acquisition_date, 
    m.department, 
    m.model_no, 
    m.serial_no,
    COALESCE(LOWER(TRIM(fi.currency)), 'peso') AS currency
FROM monitoring m
LEFT JOIN far_items fi ON m.asset_tag_number = fi.asset_tag
LEFT JOIN far_requests fr ON fi.far_id = fr.id
WHERE NOT EXISTS (
    SELECT 1 FROM asset_transfers at WHERE m.asset_tag_number=at.asset_tag_transfer AND at.status!='approved'
) AND (fr.id IS NULL OR fr.status='Approved') AND LOWER(TRIM(m.asset_status))!='disposed'
";

if($searchQuery) $baseQuery.=" AND (m.asset_tag_number LIKE :search OR m.asset_description LIKE :search)";
$baseQuery.=" ORDER BY m.id DESC LIMIT :limit OFFSET :offset";

$stmt=$pdoAsset->prepare($baseQuery);
if($searchQuery) $stmt->bindValue(':search','%'.$searchQuery.'%');
$stmt->bindValue(':limit',$perPage,PDO::PARAM_INT);
$stmt->bindValue(':offset',($currentPage-1)*$perPage,PDO::PARAM_INT);
$stmt->execute();
$allAssets = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Datalist caching (as in original)
if (!isset($_SESSION['datalist_cache']) || time()-($_SESSION['datalist_cache_time']??0)>300){
    $datalistStmt = $pdoAsset->query("
        SELECT DISTINCT m.asset_tag_number,m.asset_description
        FROM monitoring m
        WHERE LOWER(TRIM(m.asset_status))!='disposed'
        AND NOT EXISTS (SELECT 1 FROM asset_transfers at WHERE m.asset_tag_number=at.asset_tag_transfer AND at.status!='approved')
        ORDER BY m.asset_tag_number ASC LIMIT 100
    ");
    $_SESSION['datalist_cache'] = $datalistStmt->fetchAll(PDO::FETCH_ASSOC);
    $_SESSION['datalist_cache_time']=time();
}
$datalistAssets=$_SESSION['datalist_cache'];
// --- Count total assets for pagination ---
$countQuery = "SELECT COUNT(*) FROM monitoring m
LEFT JOIN far_items fi ON m.asset_tag_number = fi.asset_tag
LEFT JOIN far_requests fr ON fi.far_id = fr.id
WHERE NOT EXISTS (
    SELECT 1 FROM asset_transfers at 
    WHERE m.asset_tag_number = at.asset_tag_transfer 
    AND at.status != 'approved'
) 
AND (fr.id IS NULL OR fr.status='Approved') 
AND LOWER(TRIM(m.asset_status))!='disposed'";

if ($searchQuery) $countQuery .= " AND (m.asset_tag_number LIKE :search OR m.asset_description LIKE :search)";
$countStmt = $pdoAsset->prepare($countQuery);
if ($searchQuery) $countStmt->bindValue(':search', '%'.$searchQuery.'%');
$countStmt->execute();
$totalAssets = $countStmt->fetchColumn();
$totalPages = ceil($totalAssets / $perPage);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
<title>AIMS</title>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/fixedheader/3.4.2/css/fixedHeader.dataTables.min.css">
<link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
<link href="https://fonts.googleapis.com/css?family=Nunito:300,400,600,700,800,900" rel="stylesheet">
<link href="css/sb-admin-2.min.css" rel="stylesheet">
<style>
/* Compact & Clean Design */
body, table, th, td { font-size: 16px; }
.table th, .table td { padding: 0.45rem 0.6rem !important; vertical-align: middle !important; }
.form-control-sm { padding: 0.25rem 0.4rem !important; font-size: 0.8rem; }
.btn { font-size: 0.8rem; padding: 0.4rem 0.75rem; border-radius: 4px; }
.btn-lg { font-size: 0.9rem; padding: 0.6rem 1rem; }
.topbar { padding: 0.4rem 1rem !important; }
.topbar h5 { font-size: 1rem; font-weight: 700; margin: 0; }
.select-all-container { margin-bottom: 10px; padding: 8px 12px; background-color: #f8f9fc; border-radius: 5px; font-size: 0.85rem; }
.table-hover tbody tr:hover { background-color: #e9f2ff; transition: background 0.2s; }
footer { font-size: 0.8rem; }
.pagination { justify-content: center; margin-top: 15px; }
.search-container { margin-bottom: 15px; }
.table-responsive { max-height: 600px; overflow-y: auto; }
.currency-badge { 
    display: inline-block;
    padding: 2px 6px;
    font-size: 0.7rem;
    font-weight: bold;
    border-radius: 3px;
    margin-left: 4px;
}
.currency-peso { background-color: #d4edda; color: #155724; }
.currency-php { background-color: #d4edda; color: #155724; }
.currency-usd { background-color: #d1ecf1; color: #0c5460; }
.currency-dollar { background-color: #d1ecf1; color: #0c5460; }
.currency-jpy { background-color: #fff3cd; color: #856404; }
.currency-yen { background-color: #fff3cd; color: #856404; }
.currency-eur { background-color: #e7e7ff; color: #383d9d; }
.currency-euro { background-color: #e7e7ff; color: #383d9d; }
.currency-gbp { background-color: #ffc0cb; color: #721c24; }
.currency-pound { background-color: #ffc0cb; color: #721c24; }
</style>
</head>
<body id="page-top">
<div id="wrapper">
<?php include 'sidebar.php'; ?>
<div id="content-wrapper" class="d-flex flex-column">
<div id="content">
<nav class="navbar navbar-expand navbar-light bg-white topbar mb-3 shadow-sm">
<button id="sidebarToggleTop" class="btn btn-link d-md-none rounded-circle mr-3">
<i class="fa fa-bars"></i>
</button>
<h5 class="text-dark mb-0">Asset Print Stickers</h5>
</nav>
<div class="container-fluid">
<?php if (!empty($error_message)): ?>
<div class="alert alert-danger py-2 px-3 small"><?= htmlspecialchars($error_message) ?></div>
<?php endif; ?>
<form method="POST" id="stickerForm">
<h6 class="mb-2 font-weight-bold">Select Sticker Size</h6>
<div class="mb-2">
<div class="form-check form-check-inline">
<input class="form-check-input" type="radio" name="sticker_size" id="small" value="small" checked>
<label class="form-check-label small" for="small" style="font-weight: bold;">Small (3" x 2.5")</label>
</div>
<div class="form-check form-check-inline">
<input class="form-check-input" type="radio" name="sticker_size" id="medium" value="medium">
<label class="form-check-label small" for="medium" style="font-weight: bold;">Medium (5" x 3.5")</label>
</div>
<div class="form-check form-check-inline">
  <input class="form-check-input" type="radio" name="sticker_size" id="large" value="large">
  <label class="form-check-label small" for="large" style="font-weight: bold;" >Large (6.7" x 4.7")</label>
</div>
</div>

<div class="search-container">
    <input type="text" id="assetSearch" class="form-control form-control-sm" placeholder="Search by Asset Tag or Description..." list="assetList" value="<?= htmlspecialchars($searchQuery) ?>">
    <datalist id="assetList">
        <?php foreach ($datalistAssets as $asset): ?>
            <option value="<?= htmlspecialchars($asset['asset_tag_number']) ?>"><?= htmlspecialchars($asset['asset_description']) ?></option>
        <?php endforeach; ?>
    </datalist>
    <small class="text-muted">Page <?= $currentPage ?> of <?= $totalPages ?></small>
</div>

<div class="select-all-container">
<label style="margin: 0;"><input type="checkbox" id="selectAll" style="width: 18px; height: 18px; cursor: pointer;"> <strong>Select All Assets on This Page</strong></label>
<span id="selectedCount" class="ml-2 text-muted">(0 selected)</span>
</div>

<div class="table-responsive">
<table class="table table-bordered table-hover table-striped table-sm align-middle text-center" id="assetTable">
<thead style="background-color: #0056a3; color: white; font-weight: 600; position: sticky; top: 0; z-index: 10;">
        <tr>
        <th>Select</th>
        <th>Asset Tag</th>
        <th>Description and Supplier</th>
        <th>Model No.</th>
        <th>Serial No.</th>
        <th>Acquisition Cost</th>
        <th>Acquisition Date</th>
        <th>Location</th>
        <th>Tagging Date</th>
        </tr>
</thead>
<tbody>
    
<?php if (empty($allAssets)): ?>
    <tr><td colspan="9" class="text-center text-muted">No assets found</td></tr>
<?php else: ?>
    <?php foreach ($allAssets as $asset): 
        $currencyNormalized = strtolower(trim($asset['currency']));
        $currencyClass = 'currency-' . $currencyNormalized;
        $currencySymbol = getCurrencySymbol($asset['currency']);
        $currencyDisplay = strtoupper($asset['currency']);
    ?>
    <tr>
    <td style="text-align: center;"><input class="asset-checkbox" type="checkbox" name="asset_ids[]" value="<?= htmlspecialchars($asset['id']) ?>" style="width: 18px; height: 18px; cursor: pointer;"></td>
    <td><?= htmlspecialchars($asset['asset_tag_transfer']) ?></td>
    <td class="text-start" style="text-transform: uppercase;">
    <?= htmlspecialchars($asset['description']) ?><br>
    <small><?= htmlspecialchars($asset['supplier']) ?></small>
</td>
    <td><input type="text" name="model_inputs[<?= $asset['id'] ?>]" value="<?= htmlspecialchars($asset['model_no'] ?? '') ?>" class="form-control form-control-sm"></td>
    <td><input type="text" name="serial_inputs[<?= $asset['id'] ?>]" value="<?= htmlspecialchars($asset['serial_no'] ?? '') ?>" class="form-control form-control-sm"></td>
    <td>
        <?= $currencySymbol ?><?= number_format((float)$asset['unit_price'], 2) ?>
        <span class="currency-badge <?= $currencyClass ?>" title="Currency from far_items: <?= htmlspecialchars($asset['currency']) ?>"><?= $currencyDisplay ?></span>
    </td>
    <td><?= htmlspecialchars($asset['acquisition_date']) ?></td>
    <td><input type="text" name="department[<?= $asset['id'] ?>]" value="<?= htmlspecialchars($asset['department'] ?? '') ?>" class="form-control form-control-sm";  style="text-transform: uppercase;"placeholder=""></td>
        <td><input type="date" name="tagging_date[<?= $asset['id'] ?>]" value="<?= date('Y-m-d') ?>" class="form-control form-control-sm"></td>
        </tr>
        <?php endforeach; ?>
    <?php endif; ?>
    </tbody>
    </table>
</div>

<!-- Pagination -->
<?php if($totalPages > 1): ?>
<nav>
<ul class="pagination">
<li class="page-item <?= $currentPage == 1 ? 'disabled' : '' ?>">
<a class="page-link" href="?page=<?= max(1, $currentPage-1) ?>&search=<?= urlencode($searchQuery) ?>">Previous</a>
</li>
<?php 
$startPage = max(1, $currentPage - 2);
$endPage = min($totalPages, $currentPage + 2);
if ($startPage > 1): ?>
<li class="page-item">
<a class="page-link" href="?page=1&search=<?= urlencode($searchQuery) ?>">1</a>
</li>
<?php if ($startPage > 2): ?>
<li class="page-item disabled"><span class="page-link">...</span></li>
<?php endif; ?>
<?php endif; ?>
<?php for($p=$startPage; $p<=$endPage; $p++): ?>
<li class="page-item <?= $currentPage==$p ? 'active' : '' ?>">
<a class="page-link" href="?page=<?= $p ?>&search=<?= urlencode($searchQuery) ?>"><?= $p ?></a>
</li>
<?php endfor; ?>
<?php if ($endPage < $totalPages): ?>
<?php if ($endPage < $totalPages - 1): ?>
<li class="page-item disabled"><span class="page-link">...</span></li>
<?php endif; ?>
<li class="page-item">
<a class="page-link" href="?page=<?= $totalPages ?>&search=<?= urlencode($searchQuery) ?>"><?= $totalPages ?></a>
</li>
<?php endif; ?>
<li class="page-item <?= $currentPage==$totalPages ? 'disabled' : '' ?>">
<a class="page-link" href="?page=<?= min($totalPages, $currentPage+1) ?>&search=<?= urlencode($searchQuery) ?>">Next</a>
</li>
</ul>
</nav>
<?php endif; ?>

<button type="submit" class="btn btn-primary btn-lg mt-3 w-100"><i class="fas fa-print mr-2"></i>Print Selected Stickers</button>
</form>
</div>
<footer class="sticky-footer bg-white py-2">
<div class="container my-auto text-center small text-muted">Copyright &copy; AIMS V1</div>
</footer>
</div></div>
<a class="scroll-to-top rounded" href="#page-top"><i class="fas fa-angle-up"></i></a>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-easing/1.4.1/jquery.easing.min.js"></script>
<script src="asset_tag_system/asset_tag_system/js/sb-admin-2.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/fixedheader/3.4.2/js/dataTables.fixedHeader.min.js"></script>
<script>
$(document).ready(function() {
    function updateSelectedCount() {
        var count = $('.asset-checkbox:checked').length;
        $('#selectedCount').text('(' + count + ' selected)');
    }

    // Select/Deselect all checkboxes on current page
    $('#selectAll').on('click', function() {
        var isChecked = $(this).prop('checked');
        $('.asset-checkbox').prop('checked', isChecked);
        updateSelectedCount();
    });

    // Update select all checkbox if individual boxes change
    $(document).on('change', '.asset-checkbox', function() {
        updateSelectedCount();
        var total = $('.asset-checkbox').length;
        var checked = $('.asset-checkbox:checked').length;
        $('#selectAll').prop('checked', total === checked && total > 0);
    });

    // Search functionality
    $('#assetSearch').on('change', function() {
        var searchValue = $(this).val().trim();
        if (searchValue) {
            window.location.href = '?search=' + encodeURIComponent(searchValue) + '&page=1';
        } else {
            window.location.href = window.location.pathname;
        }
    });

    // Initialize count on page load
    updateSelectedCount();
});
</script>
<?php if (!empty($_SESSION['stickers_html'])): ?>
<script>
window.addEventListener("load", function(){
    var printWindow = window.open("", "_blank", "width=900,height=700");
    var stickersHtml = <?= json_encode($_SESSION['stickers_html']); ?>;
    printWindow.document.open();
    printWindow.document.write(`<html><head><title>Print Stickers</title><meta charset="utf-8"></head><body onload="setTimeout(()=>{window.print();window.close();},800)">${stickersHtml}</body></html>`);
    printWindow.document.close();
});
<?php unset($_SESSION['stickers_html']); ?>
</script>
<?php endif; ?>
</body>
</html>
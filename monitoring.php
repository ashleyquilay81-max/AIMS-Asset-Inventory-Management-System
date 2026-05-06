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
include 'db_conn.php';

// Department dropdown options (canonical mapping)
$departments = [
    "AC"=>"Accounting","AL"=>"Admin & Logistics","DT"=>"Design and Technology","EN"=>"Engineering","GA"=>"General Affairs","ME"=>"Manufacturing Engineering","PR"=>"Production",
    "PU"=>"Purchasing",
    "QA"=>"Quality Assurance",
    "SL"=>"Sales",
    "WH"=>"Warehouse",
    "IMS"=>"Integrated Management System",
    "IT"=>"Information Technology"
];

// Normalization map: maps both acronym and full-name -> canonical display name
$dept_map = [
    "AC"  => "Accounting",
    "Accounting" => "Accounting",
    "AL"  => "Admin & Logistics",
    "Admin & Logistics" => "Admin & Logistics",
    "DT"  => "Design and Technology",
    "Design and Technology" => "Design and Technology",
    "EN"  => "Engineering",
    "Engineering" => "Engineering",
    "GA"  => "General Affairs",
    "General Affairs" => "General Affairs",
    "ME"  => "Manufacturing Engineering",
    "Manufacturing Engineering" => "Manufacturing Engineering",
    "PR"  => "Production",
    "Production" => "Production",
    "PU"  => "Purchasing",
    "Purchasing" => "Purchasing",
    "QA"  => "Quality Assurance",
    "Quality Assurance" => "Quality Assurance",
    "SL"  => "Sales",
    "Sales" => "Sales",
    "WH"  => "Warehouse",
    "Warehouse" => "Warehouse",
    "IMS" => "Integrated Management System",
    "Integrated Management System" => "Integrated Management System",
    "IT"  => "Information Technology",
    "Information Technology" => "Information Technology"
];

// Branch/Location dropdown options
$branches_map = [
    "01" => "LAGUNA",
    "02" => "CEBU",
    "03" => "ROSARIO",
    "04" => "LIMA",
    "05" => "FPIP",
    "06" => "NORTH"
];

// === Handle Row Update Inline ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_row'])) {
    $id = $_POST['update_row'];
    $person = $_POST['person_accountable'] ?? '';
    $remarks = $_POST['remarks'] ?? '';
    $ref = $_POST['reference_no'] ?? '';
    $remarks_transfer = $_POST['remarks_transfer'] ?? '';
    $manufacturer_brand = $_POST['manufacturer_brand'] ?? '';
    if ($id) {
        try {
            $verifyStmt = $pdoAsset->prepare("SELECT id FROM monitoring WHERE id = :id LIMIT 1");
            $verifyStmt->execute([':id' => $id]);
            if (!$verifyStmt->fetch()) {
                http_response_code(403);
                exit('Unauthorized');
            }

            $stmt = $pdoAsset->prepare("UPDATE monitoring SET 
                person_accountable = :person,
                manufacturer_brand = :manufacturer_brand,
                remarks = :remarks,
                reference_no = :ref,
                remarks_transfer = :remarks_transfer
                WHERE id = :id
            ");
            $stmt->execute([
                ':person' => $person,
                ':manufacturer_brand' => $manufacturer_brand,
                ':remarks' => $remarks,
                ':ref' => $ref,
                ':remarks_transfer' => $remarks_transfer,
                ':id' => $id
            ]);

            header("Location: " . $_SERVER['PHP_SELF'] . "?branch=" . ($_GET['branch'] ?? '') . "&department=" . ($_GET['department'] ?? '') . "&start_date=" . ($_GET['start_date'] ?? '') . "&end_date=" . ($_GET['end_date'] ?? '') . "&page=" . ($_GET['page'] ?? 1));
            exit;
        } catch (PDOException $e) {
            die('Database error: ' . htmlspecialchars($e->getMessage()));
        }
    }
}

// === Filters ===
$filter_branch = $_GET['branch'] ?? '';
$filter_department_raw = $_GET['department'] ?? '';
$filter_start_date = $_GET['start_date'] ?? '';
$filter_end_date = $_GET['end_date'] ?? '';
$filter_search = $_GET['search'] ?? '';
$download = $_GET['download'] ?? '';
$filter_category = $_GET['category'] ?? '';
$filter_classification = $_GET['classification'] ?? '';

try {
    $where_conditions = [];
    $params = [];
    
    if ($filter_branch) { 
        $where_conditions[] = "m.branch = :branch";
        $params[':branch'] = $filter_branch;
    }

    if ($filter_category) {
    $where_conditions[] = "m.category = :category";
    $params[':category'] = $filter_category;
}

if ($filter_classification) {
    $where_conditions[] = "m.classification = :classification";
    $params[':classification'] = $filter_classification;
}

    // Department filter
    $filter_department = '';
    if ($filter_department_raw !== '') {
        $filter_department = $dept_map[$filter_department_raw] ?? $filter_department_raw;
        $possible_keys = [];
        foreach ($dept_map as $k => $v) {
            if ($v === $filter_department) $possible_keys[] = $k;
        }
        if (!in_array($filter_department, $possible_keys, true)) $possible_keys[] = $filter_department;
        $dept_subconds = [];
        $i = 0;
        foreach ($possible_keys as $keyVal) {
            $ph = ":dept_{$i}";
            $ph_like = ":dept_{$i}_like";
            $dept_subconds[] = "(m.department = {$ph} OR m.department LIKE {$ph_like})";
            $params[$ph] = $keyVal;
            $params[$ph_like] = $keyVal . '.%';
            $i++;
        }
        if (!empty($dept_subconds)) $where_conditions[] = "(" . implode(" OR ", $dept_subconds) . ")";
    }

    if ($filter_start_date) { 
        $where_conditions[] = "m.transfer_date >= :start_date";
        $params[':start_date'] = $filter_start_date; 
    }

    if ($filter_end_date) { 
        $where_conditions[] = "m.transfer_date <= :end_date";
        $params[':end_date'] = $filter_end_date; 
    }

    if ($filter_search) {
        $where_conditions[] = "(m.asset_tag_number LIKE :search OR m.serial_no LIKE :search)";
        $params[':search'] = '%' . $filter_search . '%';
    }

    $where_clause = !empty($where_conditions) ? " WHERE " . implode(" AND ", $where_conditions) : " WHERE 1=1";

    // Fetch total assets
    $stmt = $pdoAsset->prepare("SELECT COUNT(DISTINCT asset_tag_number) AS total_assets FROM monitoring");
    $stmt->execute();
    $total_assets = $stmt->fetch(PDO::FETCH_ASSOC)['total_assets'];

    // Branch totals
    $branch_totals_stmt = $pdoAsset->prepare("SELECT branch, COUNT(*) AS total FROM monitoring GROUP BY branch");
    $branch_totals_stmt->execute();
    $branch_totals_raw = $branch_totals_stmt->fetchAll(PDO::FETCH_ASSOC);
    $branch_totals = [];
    foreach ($branch_totals_raw as $branch_data) {
        $branchCode = $branch_data['branch'];
        $branchName = $branches_map[$branchCode] ?? $branchCode;
        $branch_totals[] = [
            'branch_code' => $branchCode,
            'branch_name' => $branchName,
            'total' => $branch_data['total']
        ];
    }

    // Department dropdown options
    $departments_stmt = $pdoAsset->query("
        SELECT DISTINCT CASE WHEN department LIKE '%.%' THEN SUBSTRING_INDEX(department, '.', 1)
        ELSE department END as base_dept
        FROM monitoring 
        WHERE asset_status = 'Active' AND department IS NOT NULL
    ");
    $depts_raw = array_unique($departments_stmt->fetchAll(PDO::FETCH_COLUMN));
    sort($depts_raw);
    $dept_dropdown_options = [];
    foreach ($depts_raw as $d) {
        $display = $dept_map[$d] ?? $d;
        $dept_dropdown_options[$display] = $display;
    }
    foreach ($departments as $code => $label) {
        if (!isset($dept_dropdown_options[$label])) $dept_dropdown_options[$label] = $label;
    }
    ksort($dept_dropdown_options);

    // Branch dropdown
    $branches_stmt = $pdoAsset->query("SELECT DISTINCT branch FROM monitoring ORDER BY branch");
    $branches_raw = $branches_stmt->fetchAll(PDO::FETCH_COLUMN);

    // Search suggestions
    $search_stmt = $pdoAsset->query("SELECT DISTINCT asset_tag_number, serial_no, asset FROM monitoring WHERE asset_status = 'Active' ORDER BY asset_tag_number ASC LIMIT 200");
    $search_suggestions = $search_stmt->fetchAll(PDO::FETCH_ASSOC);

        // Category dropdown options
    $category_stmt = $pdoAsset->query("
        SELECT DISTINCT category 
        FROM monitoring 
        WHERE category IS NOT NULL AND category != ''
        ORDER BY category
    ");
    $categories = $category_stmt->fetchAll(PDO::FETCH_COLUMN);

    // Classification dropdown options
    $class_stmt = $pdoAsset->query("
        SELECT DISTINCT classification 
        FROM monitoring 
        WHERE classification IS NOT NULL AND classification != ''
        ORDER BY classification
    ");
    $classifications = $class_stmt->fetchAll(PDO::FETCH_COLUMN);

    // Pagination
    $countQuery = "SELECT COUNT(*) AS total FROM monitoring m $where_clause";
    $countStmt = $pdoAsset->prepare($countQuery);
    $countStmt->execute($params);
    $totalRecords = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
    $perPage = 10;
    $totalPages = ceil($totalRecords / $perPage);
    $currentPage = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $offset = ($currentPage - 1) * $perPage;

    // Fetch paginated data
    $dataQuery = "
        SELECT m.*, fi.asset_tag AS original_asset_tag, fr.status AS far_status
        FROM monitoring m
        LEFT JOIN far_items fi ON fi.asset_tag_transfer = m.asset_tag_number
        LEFT JOIN far_requests fr ON fr.id = fi.far_id
        $where_clause
        ORDER BY m.department ASC,
            SUBSTRING_INDEX(m.asset_tag_number, '.', 1) ASC,
            CAST(SUBSTRING_INDEX(m.asset_tag_number, '.', -1) AS UNSIGNED) ASC,
            m.series_number ASC
        LIMIT :limit OFFSET :offset
    ";
    $dataStmt = $pdoAsset->prepare($dataQuery);
    $dataStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    foreach ($params as $key => $value) $dataStmt->bindValue($key, $value);
    $dataStmt->execute();
    $paginated_data = $dataStmt->fetchAll(PDO::FETCH_ASSOC);

    // Normalize department
    function normalizeDepartment($dept) {
        return strtoupper(trim(preg_replace('/\..*$/', '', $dept)));
    }

    $grouped_data = [];
    foreach ($paginated_data as $row) {
        $rawDept = $row['department'] ?? 'Unassigned';
        $normDept = normalizeDepartment($rawDept);
        $deptName = $dept_map[$normDept] ?? $departments[$normDept] ?? $rawDept;
        $grouped_data[$deptName][] = $row;
    }

    // === CSV Download ===
    if ($download === 'csv') {
        $branch_name = isset($_GET['branch']) && $_GET['branch'] !== '' ? $branches_map[$_GET['branch']] ?? $_GET['branch'] : 'All_Branches';
        $filename = "Monitoring_Records_" . str_replace(' ', '_', $branch_name) . ".csv";
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $output = fopen('php://output', 'w');
        fputcsv($output, [
            'Series No', 'Orginal Asset Tag', 'Asset Tag No', 'Asset', 'Description', 'Classification', 'Category', 'Branch',
            'Department', 'Area', 'Person Accountable', 'Acquisition Date', 'Supplier',
            'Orig Curr', 'Price (Orig Curr)', 'Price (USD)', 'Manufacturer/Brand', 'Model No',
            'Serial No', 'Condition', 'Remarks', 'Reference No', 'Tagging Date', 'Asset Tag Size',
            'Asset Status', 'Transfer Date', 'Remarks (Transfer)'
        ]);

        $csvQuery = "
            SELECT m.*, fi.asset_tag AS original_asset_tag
            FROM monitoring m
            LEFT JOIN far_items fi ON fi.asset_tag_transfer = m.asset_tag_number
            $where_clause
            ORDER BY m.department ASC,
                SUBSTRING_INDEX(m.asset_tag_number, '.', 1) ASC,
                CAST(SUBSTRING_INDEX(m.asset_tag_number, '.', -1) AS UNSIGNED) ASC,
                m.series_number ASC
        ";
        $csvStmt = $pdoAsset->prepare($csvQuery);
        foreach ($params as $key => $value) $csvStmt->bindValue($key, $value);
        $csvStmt->execute();
        $all_monitoring_data = $csvStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($all_monitoring_data as $data) {
            fputcsv($output, [
                $data['series_number'],
                $data['original_asset_tag'],
                $data['asset_tag_number'],
                $data['asset'],
                $data['asset_description'],
                $data['classification'],
                $data['category'],
                $data['branch'],
                $data['department'],
                $data['area'],
                '="'.$data['person_accountable'].'"',
                '="'.$data['acquisition_date'].'"',
                $data['supplier'],
                $data['orig_curr'],
                $data['price_orig_curr'],
                $data['price_usd'],
                $data['manufacturer_brand'],
                $data['model_no'],
                $data['serial_no'],
                $data['asset_condition'],
                $data['remarks'],
                $data['reference_no'],
                '="'.$data['tagging_date'].'"',
                $data['asset_tag_size'],
                $data['asset_status'],
                '="'.$data['transfer_date'].'"',
                $data['remarks_transfer']
            ]);
        }
        fclose($output);
        exit;
    }

} catch (PDOException $e) {
    die('Database error: ' . htmlspecialchars($e->getMessage()));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>AIMS</title>
<link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
<link href="https://fonts.googleapis.com/css?family=Nunito:200,200i,300,300i,400,400i,600,600i,700,700i,800,800i,900,900i" rel="stylesheet">
<link href="css/sb-admin-2.min.css" rel="stylesheet">
<style>
body { font-size:0.85rem; background-color:#f8f9fc; font-family: 'Nunito', sans-serif; }
.table-responsive { border-radius:6px; border:1px solid #e3e6f0; padding:6px; background:#fff; max-height:700px; overflow-y:auto; }
table { width:100%; font-size:0.8rem; border-collapse:collapse !important; }
table th, table td { padding:6px 8px !important; vertical-align:middle !important; }
table thead th { background-color:#4e73df; color:white; text-align:center; position: sticky; top: 0; z-index: 10; }
table tbody tr:hover { background-color:#f1f3f8; }
input.inline-edit { width:100%; border:none; background:transparent; color:#5a5c69; font-size:0.8rem; font-family:inherit; padding:0; margin:0; box-sizing:border-box; }
input.inline-edit:focus { outline:1px solid #4e73df; background:#fff; color:#000; }
button.btn-primary.btn-sm { padding:3px 8px; font-size:0.75rem; }
.disposed-row { color:red !important; font-weight:bold; }
.declined-row { color:red !important; font-weight:bold; }
.dept-header { background-color:#e8eef7 !important; font-weight:bold; cursor:pointer; user-select:none; }
.dept-header:hover { background-color:#dce1f0 !important; }
.dept-toggle { margin-right:8px; color:#4e73df; }
.dept-row-content { display:table-row; }
.dept-row-content.hidden { display:none; }
.pagination { justify-content:center; margin-top:15px; }
input.text-uppercase {
    text-transform: uppercase;
}
/* Acquisition Date Edit Styles */
.acquisition-date-wrapper {
    display: flex;
    align-items: center;
    gap: 5px;
}
.acquisition-date {
    width: 120px;
    font-size: 0.75rem;
    padding: 2px 4px;
}
.save-acq-date {
    padding: 2px 6px;
    font-size: 0.7rem;
}
.border-success {
    border: 2px solid #28a745 !important;
}
</style>
</head>
<body id="page-top">
<div id="wrapper">
<?php include 'sidebar.php'; ?>
<div id="content-wrapper" class="d-flex flex-column">
<div id="content">
<div class="container-fluid">

<div class="d-sm-flex align-items-center justify-content-between mb-3">
<h1 class="h3 mb-0 text-gray-800">FIXED ASSET MONITORING</h1>
<div>
<a href="?<?= http_build_query(array_merge($_GET, ['download' => 'csv'])) ?>" class="btn btn-success btn-sm shadow-sm">
    <i class="fas fa-file-csv fa-sm text-white-50"></i> Download CSV
</a>
<a href="dashboard.php" class="btn btn-primary btn-sm shadow-sm">
<i class="fas fa-arrow-left fa-sm text-white-50"></i> Back
</a>
</div>
</div>

<form method="GET" class="mb-3">
    <div class="row g-3 mb-3">
        <div class="col-md-3">
            <label class="form-label">Branch</label>
            <select name="branch" class="form-select form-control">
                <option value="">All</option>
                <?php foreach($branches_raw as $br): ?>
                    <option value="<?= htmlspecialchars($br) ?>" <?= $filter_branch==$br ? 'selected' : '' ?>>
                        <?= htmlspecialchars(isset($branches_map[$br]) ? $branches_map[$br] : $br) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <div class="col-md-3">
            <label class="form-label">Department</label>
            <select name="department" class="form-select form-control">
                <option value="">All</option>
                <?php foreach($dept_dropdown_options as $optionValue => $optionLabel): ?>
                    <option value="<?= htmlspecialchars($optionValue) ?>" <?= ($filter_department === $optionValue) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($optionLabel) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <div class="col-md-3">
            <label class="form-label">Category</label>
            <select name="category" class="form-select form-control">
                <option value="">All</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= htmlspecialchars($cat) ?>" <?= ($filter_category === $cat) ? 'selected' : '' ?>>
                        <?= htmlspecialchars(strtoupper($cat)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <div class="col-md-3">
            <label class="form-label">Classification</label>
            <select name="classification" class="form-select form-control">
                <option value="">All</option>
                <?php foreach ($classifications as $cls): ?>
                    <option value="<?= htmlspecialchars($cls) ?>" <?= ($filter_classification === $cls) ? 'selected' : '' ?>>
                        <?= htmlspecialchars(strtoupper($cls)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    
    <div class="row g-3">
        <div class="col-md-3">
            <label class="form-label">Start Date</label>
            <input type="date" name="start_date" class="form-control" value="<?= htmlspecialchars($filter_start_date) ?>">
        </div>
        
        <div class="col-md-3">
            <label class="form-label">End Date</label>
            <input type="date" name="end_date" class="form-control" value="<?= htmlspecialchars($filter_end_date) ?>">
        </div>
        
        <div class="col-md-4">
            <label class="form-label">Search</label>
            <input type="text" name="search" class="form-control" placeholder="Asset Tag, Serial No..." value="<?= htmlspecialchars($filter_search) ?>" list="search_suggestions">
            <datalist id="search_suggestions">
                <?php foreach ($search_suggestions as $item): ?>
                    <option value="<?= htmlspecialchars($item['asset_tag_number']) ?>" label="<?= htmlspecialchars($item['serial_no'] . ' - ' . $item['asset']) ?>">
                <?php endforeach; ?>
            </datalist>
        </div>
        
        <div class="col-md-2 d-flex flex-column">
            <label class="form-label">&nbsp;</label> 
            <button type="submit" class="btn btn-primary w-100">Filter</button>
        </div>
    </div>
</form>
<div class="row mb-3">
  <div class="col-xl-12 col-md-6 mb-10" style="padding-right: 5px;">
    <div class="card border-left-primary shadow h-100 py-2 text-center">
      <h6 class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Fixed Assets</h6>
      <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $total_assets ?></div>
    </div>
  </div>
</div>


<div class="row mb-3 justify-content-center">
  <?php foreach ($branch_totals as $branch): ?>
    <div class="col-lg-4 col-md-6 mb-3">
      <div class="card border-left-info shadow h-100 py-2 text-center">
        <h6 class="text-xs font-weight-bold text-info text-uppercase mb-1">
          <?= htmlspecialchars($branch['branch_name']) ?>
        </h6>
        <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $branch['total'] ?></div>
        <div class="text-muted small">Total Assets</div>
      </div>
    </div>
  <?php endforeach; ?>
</div>


<div class="card shadow mb-3">
<div class="card-header py-2">
<h6 class="m-0 font-weight-bold text-primary">Monitoring Records (Page <?= $currentPage ?> of <?= $totalPages ?>) - Total: <?= $totalRecords ?></h6>
</div>
<div class="card-body">
<div class="table-responsive">
<div class="table-responsive">
<table class="table table-bordered table-striped" width="100%" cellspacing="0">
<thead>
<tr>
    <th>Series No</th>
    <th>Original Asset Tag</th>
    <th>Asset Tag No</th>
    <th>Asset</th>
    <th>Asset Description</th>
    <th>Classification</th>
    <th>Category</th>
    <th>Branch</th>
    <th>Department</th>
    <th>Area</th>
    <th>Person Accountable</th>
    <th>Acquisition Date</th>
    <th>Supplier</th>
    <th>Orig Curr</th>
    <th>Price (Orig Curr)</th>
    <th>Price (USD)</th>
    <th>Months</th>
    <th>Manufacturer/Brand</th>
    <th>Model No</th>
    <th>Serial No</th>
    <th>Condition</th>
    <th>Remarks</th>
    <th>Reference No</th>
    <th>Tagging Date</th>
    <th>Asset Tag Size</th>
    <th>Monthly Depreciation</th>
    <th>Monthly Depreciation(USD)</th>
    <th>Total Depreciation</th>
    <th>Total Depreciation(USD)</th>
    <th>Net Book Value</th>
    <th>Net Book Value(USD)</th>
    <th>Asset Status</th>
    <th>Transfer Date</th>
    <th>Remarks (Transfer)</th>
    <th>End Life</th>
    <th>Remaining Life (Months)</th>
    <th>Action</th>
</tr>
</thead>

<tbody>
<?php if (empty($grouped_data)): ?>
    <tr><td colspan="37" class="text-center text-muted">No records found</td></tr>
<?php else: ?>
    <?php foreach ($grouped_data as $department => $dept_records): ?>
        <tr class="dept-header" onclick="toggleDepartment(event)">
            <td colspan="37">
                <span class="dept-toggle"><i class="fas fa-chevron-down"></i></span>
                <strong><?= htmlspecialchars($department) ?></strong> (<?= count($dept_records) ?> assets)
            </td>
        </tr>
        <?php foreach ($dept_records as $row): ?>
            <?php $rowClass = ($row['asset_status'] === 'DISPOSED') ? 'disposed-row' : ''; ?>
            <tr class="dept-row-content <?= $rowClass ?>">
                <form method="POST" style="display:contents;">
                    <td>
                        <?php
                        $tag = $row['asset_tag_number'];
                        if (preg_match('/\.\d+$/', $tag)) {
                            echo '';
                        } else {
                            echo str_pad($row['series_number'], 3, '0', STR_PAD_LEFT);
                        }
                        ?>
                    </td>
                    <td><?= !empty($row['original_asset_tag']) ? strtoupper(htmlspecialchars($row['original_asset_tag'])) : '-' ?></td>
                    <td><?= strtoupper(htmlspecialchars($row['asset_tag_number'])) ?></td>
                    <td><?= strtoupper(htmlspecialchars($row['asset'])) ?></td>
                    <td><?= strtoupper(htmlspecialchars($row['asset_description'])) ?></td>
                    <td><?= strtoupper(htmlspecialchars($row['classification'])) ?></td>
                    <td><?= strtoupper(htmlspecialchars($row['category'])) ?></td>
                    <td><?= strtoupper(htmlspecialchars($row['branch'])) ?></td>
                    <td><?= strtoupper(htmlspecialchars(isset($departments[$row['department']]) ? $departments[$row['department']] : $row['department'])) ?></td>
                    <td><?= strtoupper(htmlspecialchars($row['area'])) ?></td>
                    <td><input class="inline-edit" type="text" name="person_accountable" value="<?= strtoupper(htmlspecialchars($row['person_accountable'])) ?>"></td>
                    <td>
                        <div class="acquisition-date-wrapper">
                            <input 
                                type="date"
                                class="form-control form-control-sm acquisition-date"
                                value="<?= htmlspecialchars($row['acquisition_date']) ?>"
                                data-id="<?= (int)$row['id'] ?>"
                                data-asset-tag="<?= htmlspecialchars($row['asset_tag_number']) ?>"
                            >
                            <button 
                                class="btn btn-success btn-sm save-acq-date"
                                data-id="<?= (int)$row['id'] ?>"
                            >
                                <i class="fas fa-save"></i>
                            </button>
                        </div>
                    </td>
                    <td><?= strtoupper(htmlspecialchars($row['supplier'])) ?></td>
                    <td><?= strtoupper(htmlspecialchars($row['orig_curr'])) ?></td>
                    <td><?= number_format(is_numeric($row['price_orig_curr']) ? floatval($row['price_orig_curr']) : 0, 2) ?></td>
                    <td>$<?= number_format(is_numeric($row['price_usd']) ? floatval($row['price_usd']) : 0, 2) ?></td>
                    <td><?= strtoupper(htmlspecialchars($row['months'])) ?></td>
                    <td>
                        <input 
                            class="inline-edit text-uppercase" 
                            type="text" 
                            name="manufacturer_brand" 
                            value="<?= strtoupper(htmlspecialchars($row['manufacturer_brand'])) ?>"
                            oninput="this.value = this.value.toUpperCase()"
                        >
                    </td>
                    <td><?= strtoupper(htmlspecialchars($row['model_no'])) ?></td>
                    <td><?= strtoupper(htmlspecialchars($row['serial_no'])) ?></td>
                    <td><?= strtoupper(htmlspecialchars($row['asset_condition'])) ?></td>
                    <td><input class="inline-edit" type="text" name="remarks" value="<?= strtoupper(htmlspecialchars($row['remarks'])) ?>"></td>
                    <td><input class="inline-edit" type="text" name="reference_no" value="<?= strtoupper(htmlspecialchars($row['reference_no'])) ?>"></td>
                    <td>
                        <?= !empty($row['tagging_date']) && $row['tagging_date'] !== '0000-00-00' 
                            ? (new DateTime($row['tagging_date']))->format('m/d/Y') 
                            : '' ?>
                    </td>
                    <td><?= strtoupper(htmlspecialchars($row['asset_tag_size'])) ?></td>
                    <td><?= number_format(is_numeric($row['monthly_php']) ? floatval($row['monthly_php']) : 0, 2) ?></td>
                    <td><?= number_format(is_numeric($row['monthly_usd']) ? floatval($row['monthly_usd']) : 0, 2) ?></td>
                    <td><?= number_format(is_numeric($row['total_accum_php']) ? floatval($row['total_accum_php']) : 0, 2) ?></td>
                    <td><?= number_format(is_numeric($row['total_accum_usd']) ? floatval($row['total_accum_usd']) : 0, 2) ?></td>
                    <td><?= number_format(is_numeric($row['netvalue_php']) ? floatval($row['netvalue_php']) : 0, 2) ?></td>
                    <td><?= number_format(is_numeric($row['netvalue_usd']) ? floatval($row['netvalue_usd']) : 0, 2) ?></td>
                    <td class="<?= ($row['asset_status'] === 'disposed') ? 'disposed-row' : (($row['far_status'] === 'declined') ? 'declined-row' : '') ?>">
                        <?= strtoupper(htmlspecialchars(
                            $row['asset_status'] === 'disposed' ? 'Disposed' : 
                            ($row['far_status'] === 'declined' ? 'Declined' : $row['asset_status'])
                        )) ?>
                    </td>
                    <td>
                        <?= !empty($row['transfer_date']) && $row['transfer_date'] !== '0000-00-00' 
                            ? (new DateTime($row['transfer_date']))->format('m/d/Y') 
                            : '' ?>
                    </td>
                    <td><input class="inline-edit" type="text" name="remarks_transfer" value="<?= strtoupper(htmlspecialchars($row['remarks_transfer'])) ?>"></td>
                    <td><?= !empty($row['end_life']) && $row['end_life'] !== '0000-00-00' ? (new DateTime($row['end_life']))->format('m/d/Y') : '-' ?></td>
                    <td>
                        <?php
                        $acquisition = !empty($row['acquisition_date']) && $row['acquisition_date'] !== '0000-00-00' ? new DateTime($row['acquisition_date']) : null;
                        if ($acquisition && isset($row['months'])) {
                            $lifespan_months = intval($row['months']);
                            $end_life = (clone $acquisition)->modify("+$lifespan_months months");
                            $remaining_life = max(0, $end_life->diff(new DateTime())->y * 12 + $end_life->diff(new DateTime())->m);
                        } else {
                            $remaining_life = '-';
                        }
                        echo $remaining_life;
                        ?>
                    </td>
                    <td>
                        <input type="hidden" name="update_row" value="<?= strtoupper(htmlspecialchars($row['id'])) ?>">
                        <button type="submit" class="btn btn-sm btn-primary">Save</button>
                    </td>
                </form>
            </tr>

    <!-- Collapsible Monthly Depreciation Table -->
<tr>
    <td colspan="37" class="p-0 border-0">
        <button class="btn btn-sm btn-info mb-1" type="button" data-bs-toggle="collapse" data-bs-target="#monthlyDep_<?= $row['id'] ?>" aria-expanded="false" aria-controls="monthlyDep_<?= $row['id'] ?>">
            View Monthly Depreciation (Sep-Aug)
        </button>
        <div class="collapse" id="monthlyDep_<?= $row['id'] ?>">
            <div class="card card-body p-1">
                <table class="table table-sm mb-0" style="border-collapse: collapse; width: 100%;">
                    <thead>
                        <tr>
                            <th style="border: 0.5px solid #000; padding: 4px;">Month</th>
                            <th style="border: 0.5px solid #000; padding: 4px;">Depreciation</th>
                            <th style="border: 0.5px solid #000; padding: 4px;">Depreciation (USD)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $months = ['September','October','November','December','January','February','March','April','May','June','July','August'];
                        foreach ($months as $monthName):
                        ?>
                        <tr>
                            <td style="border: 0.5px solid #000; padding: 2px 4px; font-size: 0.85rem;"><?= $monthName ?></td>
                            <td style="border: 0.5px solid #000; padding: 2px 4px; font-size: 0.85rem;"><?= number_format(is_numeric($row['monthly_php']) ? floatval($row['monthly_php']) : 0, 2) ?></td>
                            <td style="border: 0.5px solid #000; padding: 2px 4px; font-size: 0.85rem;"><?= number_format(is_numeric($row['monthly_usd']) ? floatval($row['monthly_usd']) : 0, 2) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </td>
</tr>
        <?php endforeach; ?>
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
<a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page'=>max(1, $currentPage-1)])) ?>">Previous</a>
</li>
<?php 
$startPage = max(1, $currentPage - 2);
$endPage = min($totalPages, $currentPage + 2);
if ($startPage > 1): ?>
<li class="page-item">
<a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page'=>1])) ?>">1</a>
</li>
<?php if ($startPage > 2): ?>
<li class="page-item disabled"><span class="page-link">...</span></li>
<?php endif; ?>
<?php endif; ?>
<?php for($p=$startPage; $p<=$endPage; $p++): ?>
<li class="page-item <?= $currentPage==$p ? 'active' : '' ?>">
<a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page'=>$p])) ?>"><?= $p ?></a>
</li>
<?php endfor; ?>
<?php if ($endPage < $totalPages): ?>
<?php if ($endPage < $totalPages - 1): ?>
<li class="page-item disabled"><span class="page-link">...</span></li>
<?php endif; ?>
<li class="page-item">
<a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page'=>$totalPages])) ?>"><?= $totalPages ?></a>
</li>
<?php endif; ?>
<li class="page-item <?= $currentPage==$totalPages ? 'disabled' : '' ?>">
<a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page'=>min($totalPages, $currentPage+1)])) ?>">Next</a>
</li>
</ul>
</nav>
<?php endif; ?>

</div>
</div>

</div>
</div>

<footer class="sticky-footer bg-white">
<div class="container my-auto">
<div class="copyright text-center my-auto">
<span>Copyright &copy; AIMS V1</span>
</div>
</div>
</footer>

</div>
</div>

<a class="scroll-to-top rounded" href="#page-top"><i class="fas fa-angle-up"></i></a>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="vendor/jquery/jquery.min.js"></script>
<script src="vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="vendor/jquery-easing/jquery.easing.min.js"></script>
<script src="js/sb-admin-2.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
<script>
function toggleDepartment(event) {
    if (event.target.closest('button')) return;
    
    const headerRow = event.currentTarget;
    const contentRows = [];
    let row = headerRow.nextElementSibling;
    
    while (row && row.classList.contains('dept-row-content')) {
        contentRows.push(row);
        row = row.nextElementSibling;
    }
    
    contentRows.forEach(r => r.classList.toggle('hidden'));
    const toggle = headerRow.querySelector('.dept-toggle i');
    if (toggle) {
        toggle.classList.toggle('fa-chevron-down');
        toggle.classList.toggle('fa-chevron-up');
    }
}
$(document).on('click', '.save-acq-date', function () {
    let id = $(this).data('id');
    let dateInput = $('.acquisition-date[data-id="' + id + '"]');
    let newDate = dateInput.val();
    let button = $(this);

    if (!id) {
        alert('Error: Missing asset ID.');
        return;
    }

    if (!newDate) {
        alert('Error: Please select a valid acquisition date.');
        return;
    }

    // Disable button during update
    button.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');

    $.ajax({
        url: 'update_monitoring_acquisition.php',
        type: 'POST',
        data: {
            id: id,
            acquisition_date: newDate
        },
        success: function (response) {
            console.log('Server response:', response);
            response = response.trim();
            
            if (response === 'success') {
                dateInput.addClass('border-success');
                button.html('<i class="fas fa-check"></i>');
                
                setTimeout(() => {
                    dateInput.removeClass('border-success');
                    button.html('<i class="fas fa-save"></i>');
                    location.reload(); // Reload to show updated depreciation
                }, 1500);
            } else {
                alert('Update failed: ' + response);
                button.html('<i class="fas fa-save"></i>');
            }
            
            button.prop('disabled', false);
        },
        error: function (xhr, status, error) {
            console.error('AJAX Error:', xhr.responseText);
            alert('Server error: ' + error + '\n\nResponse: ' + xhr.responseText);
            button.prop('disabled', false).html('<i class="fas fa-save"></i>');
        }
    });
});
</script>
</body>
</html>

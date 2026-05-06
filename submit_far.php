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

include 'db_conn.php'; // provides $pdoAsset
$pdo = $pdoAsset;      

// =============================
// Mapping Arrays
// =============================
$categoryMap = [
    "Buildings and Improvement" => "BAI",
    "Furniture and Fixtures"    => "FFE",
    "Machineries and Equipment" => "MAE",
    "Motor Vehicles"            => "MVT",
    "Tools"                     => "TLS"
];

$locationMap = [
    "LAGUNA"  => "01",
    "CEBU"    => "02",
    "ROSARIO" => "03",
    "LIMA"    => "04",
    "FPIP"    => "05",
    "NORTH"   => "06"
];

$departmentMap = [
    "AC" => "AC", "AL" => "AL", "DT" => "DT", "EN" => "EN", "GA" => "GA",
    "ME" => "ME", "PR" => "PR", "PU" => "PU", "QA" => "QA", "SL" => "SL",
    "WH" => "WH", "IMS" => "IMS", "IT" => "IT"
];

$departmentFullMap = [
    "AC"  => "Accounting",
    "AL"  => "Admin & Logistics",
    "DT"  => "Design and Technology",
    "EN"  => "Engineering",
    "GA"  => "General Affairs",
    "ME"  => "Manufacturing Engineering",
    "PR"  => "Production",
    "PU"  => "Purchasing",
    "QA"  => "Quality Assurance",
    "SL"  => "Sales",
    "WH"  => "Warehouse",
    "IMS" => "Integrated Management System",
    "IT"  => "Information Technology"
];
$prepared_time = date('Y-m-d H:i:s');      // timestamp
// =============================
// Helper: Normalize Keys
// =============================
function normalize_key(string $s): string {
    $s = trim($s);
    $s = strtolower($s);
    $s = str_replace('&', 'and', $s);
    $s = preg_replace('/[^a-z0-9\s]/', '', $s);
    $s = preg_replace('/\s+/', ' ', $s);
    return str_replace(' ', '', $s);
}
// =============================
// Helper: calculate fiscal year depreciation
// =============================
function calculateFiscalYearDepreciation(float $unit_price, DateTime $delivery_date, int $lifespan_months): array {
    $today = new DateTime();
    $currentYear = (int)$today->format('Y');
    $month = (int)$today->format('m');

    // Fiscal year Sept–Aug
    if ($month >= 9) {
        $fy_start = new DateTime("$currentYear-09-01");
        $fy_end   = new DateTime(($currentYear + 1) . "-08-31");
    } else {
        $fy_start = new DateTime(($currentYear - 1) . "-09-01");
        $fy_end   = new DateTime("$currentYear-08-31");
    }

    // Asset end-of-life
    $end_life_dt = clone $delivery_date;
    $end_life_dt->modify("+$lifespan_months months");

    // Period that counts for this FY
    $period_start = max($delivery_date, $fy_start);
    $period_end   = min($end_life_dt, $fy_end);

    // Months in FY
    $months_this_fy = monthsDifference($period_start, $period_end);
    $months_this_fy = max($months_this_fy, 0);

    // Monthly depreciation
    $monthly = $unit_price / $lifespan_months;

    // Total depreciation for FY
    $total_depr = min($months_this_fy * $monthly, $unit_price);

    // Net Book Value at end of FY
    $nbv = max($unit_price - $total_depr, 0);

    return [
        'monthly_depreciation' => $monthly,
        'total_fy_depreciation' => $total_depr,
        'nbv' => $nbv,
        'months_this_fy' => $months_this_fy
    ];
}
// =============================
// Helper: calculate months difference accurately
// =============================
function monthsDifference(DateTime $start, DateTime $end): int {
    if ($start > $end) return 0;

    $years  = (int)$end->format('Y') - (int)$start->format('Y');
    $months = (int)$end->format('m') - (int)$start->format('m');
    $days   = (int)$end->format('d') - (int)$start->format('d');

    $totalMonths = $years * 12 + $months;
    if ($days >= 0) $totalMonths += 1; // count partial month as full
    return $totalMonths;
}
function getFiscalYearNBV(float $unit_price, DateTime $acquisition_date, int $lifespan_months, string $currency = 'PHP'): array {
    $today = new DateTime();

    // Fiscal year start and end
    $currentYear = (int) $today->format('Y');
    $month = (int) $today->format('m');

    if ($month >= 9) {
        // Sept–Dec → fiscal year is current year Sept–next year Aug
        $fy_start = new DateTime("$currentYear-09-01");
        $fy_end   = new DateTime(($currentYear + 1) . "-08-31");
    } else {
        // Jan–Aug → fiscal year is previous year Sept–current year Aug
        $fy_start = new DateTime(($currentYear - 1) . "-09-01");
        $fy_end   = new DateTime("$currentYear-08-31");
    }

    // Adjust start for asset acquisition date
    $period_start = max($acquisition_date, $fy_start);
    $period_end   = min($acquisition_date->modify("+$lifespan_months months"), $fy_end);

    // Compute months in this fiscal year
    $months_this_fy = monthsDifference($period_start, $period_end);
    $months_this_fy = max($months_this_fy, 0);

    // Monthly depreciation
    $monthly = $unit_price / $lifespan_months;

    // Accumulated depreciation this FY
    $accum_fy = min($months_this_fy * $monthly, $unit_price);

    // Net Book Value at end of fiscal year
    $nbv = max($unit_price - $accum_fy, 0);

    return [
        'monthly_depreciation' => $monthly,
        'months_this_fy'       => $months_this_fy,
        'accumulated_depreciation' => $accum_fy,
        'nbv' => $nbv,
    ];
}
// =============================
// Real-Time NBV & Remaining Life
// =============================
function getRealTimeStatus(float $value, DateTime $acquisition_date, int $lifespan_months): array {
    $today = new DateTime();
    $monthly_depreciation = $value / $lifespan_months;

    // End of life date
    $end_life_dt = clone $acquisition_date;
    $end_life_dt->modify("+$lifespan_months months");

    // Remaining life in months
    $remaining_life = monthsDifference($today, $end_life_dt);
    $months_elapsed = $lifespan_months - $remaining_life;
    $accum_depreciation = min($monthly_depreciation * $months_elapsed, $value);

    $nbv = max($value - $accum_depreciation, 0);

    return [
        'remaining_life' => $remaining_life,
        'nbv' => $nbv
    ];
}

// =============================
// Main Logic
// =============================
if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $pdo->beginTransaction();

    try {
        // Generate FAR number
        $yy = date('y');
        $mm = date('m');
        $prefix = "$yy-$mm";

        $stmt = $pdo->prepare("
            SELECT MAX(CAST(RIGHT(far_no,3) AS UNSIGNED)) AS max_seq
            FROM far_requests
            WHERE LEFT(far_no,5) = ?
        ");
        $stmt->execute([$prefix]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $nextSeq = $row['max_seq'] ? $row['max_seq'] + 1 : 1;
        $seq = str_pad($nextSeq, 3, "0", STR_PAD_LEFT);
        $far_no = "$yy-$mm-$seq";

        // Request info
        $date           = $_POST['date'] ?: date('Y-m-d');
        $courier        = $_POST['courier'] ?? '';
        $supplier_name  = $_POST['supplier_name'] ?? '';
        $place_delivery = $_POST['place_delivery'] ?? '';
        $transfer_to    = $_POST['transfer_to'] ?? '';
        $terms          = $_POST['terms'] ?? '';
        $mode           = $_POST['mode'] ?? '';
        $others         = $_POST['others'] ?? '';
        $delivery_date  = $_POST['delivery_date'] ?: date('Y-m-d');
        $department     = $_POST['department'] ?? '';
        $total          = isset($_POST['total']) ? floatval($_POST['total']) : 0;
        $total_usd      = isset($_POST['total_usd']) ? floatval($_POST['total_usd']) : 0;
        $prepared_by    = $_POST['prepared_by'] ?? '';
        $approved_by    = $_POST['approved_by'] ?? '';
        $received_by    = $_POST['received_by'] ?? '';
        $remarks        = $_POST['remarks'] ?? '';
        $lifespan = isset($_POST['asset_lifespan']) ? intval($_POST['asset_lifespan']) : null;

        // Ensure lifespan in months
        $lifespan_months = $lifespan * 12;

        // Calculate end of life date and remaining months
        if ($lifespan_months !== null && $lifespan_months > 0) {
            $acq_date = new DateTime($delivery_date);
            $end_life_dt = clone $acq_date;
            $end_life_dt->modify("+$lifespan_months months");
            $end_life = $end_life_dt->format('Y-m-d');

            $today = new DateTime();
            $remaining_life = monthsDifference(new DateTime($today->format('Y-m-d')), $end_life_dt);
            // Monthly depreciation
            $monthly_php = $total / $lifespan_months;
            $monthly_usd = $total_usd / $lifespan_months;

            // Total accumulated depreciation
            $acquisition_date = new DateTime($delivery_date);
            $interval = $acquisition_date->diff(new DateTime());
            $months_elapsed = $interval->y * 12 + $interval->m;

            $total_accum_php = $monthly_php * $months_elapsed;
            $total_accum_usd = $monthly_usd * $months_elapsed;

            // Net Book Value
            $netvalue_php = $total - $total_accum_php;
            $netvalue_usd = $total_usd - $total_accum_usd;
        
        } else {
            $end_life = null;
            $remaining_life = null;
            $monthly_php = $monthly_usd = 0;
            $total_accum_php = $total_accum_usd = 0;
            $netvalue_php = $total;
            $netvalue_usd = $total_usd;
        }
// =============================
// Debugging: Print $_FILES to check if files are being uploaded
// =============================
//echo "<pre>";
//print_r($_FILES);
//echo "</pre>";

// =============================
// Upload directory
// =============================
$uploadDir = __DIR__ . "/attached_pictures_far/";

// Check if the directory exists, if not, create it
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}
if (is_writable($uploadDir)) {
    echo "The upload directory is writable.";
    // You can proceed with your file upload logic here
} else {
    echo "The upload directory is NOT writable. Please check the permissions.";
    // Handle the error, such as asking the user to change permissions or notify the admin
}

// =============================
// Image Upload
// =============================
$image_names = [];
$image_original_names = []; // Array to store original image filenames

if (!empty($_FILES['image']['name'][0])) { // Check if at least one image is uploaded
    foreach ($_FILES['image']['name'] as $index => $fileName) {
        // Check for no upload errors
        if ($_FILES['image']['error'][$index] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

            // Optional: restrict to common image types
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
                continue; // Skip invalid file types
            }

            // Generate a new unique name for the image file
            $newName = uniqid("far_img_") . "." . $ext;

            // Move the uploaded file to the target directory
            if (move_uploaded_file($_FILES['image']['tmp_name'][$index], $uploadDir . $newName)) {
                $image_names[] = $newName; // Store the generated name for DB
                $image_original_names[] = $fileName; // Store the original filename for display
            }
        }
    }
}

// Convert the array of image names into a comma-separated string for database storage
$image_str = !empty($image_names) ? implode(",", $image_names) : null;

// =============================
// PDF Upload
// =============================
$pdf_names = [];
$pdf_original_names = []; // Array to store original PDF filenames

if (!empty($_FILES['pdf_file']['name'][0])) { // Check if a PDF is uploaded
    $fileName = $_FILES['pdf_file']['name'][0];

    // Check for no upload errors
    if ($_FILES['pdf_file']['error'][0] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        // Optional: restrict to PDF files only
        if ($ext === 'pdf') {
            $newName = uniqid("far_pdf_") . ".pdf";

            // Move the uploaded file to the target directory
            if (move_uploaded_file($_FILES['pdf_file']['tmp_name'][0], $uploadDir . $newName)) {
                $pdf_names[] = $newName; // Store the generated name for DB
                $pdf_original_names[] = $fileName; // Store the original filename for display
            }
        }
    }
}

// Convert the array of PDF names into a comma-separated string for database storage
$pdf_str = !empty($pdf_names) ? implode(",", $pdf_names) : null;
        // =============================
        // Insert FAR request
        // =============================
        $stmt = $pdo->prepare("
            INSERT INTO far_requests
            (far_no, date, courier, supplier_name, place_delivery, transfer_to, terms, mode, others, delivery_date, department, total, prepared_by, prepared_time, approved_by, received_by, remarks, image, pdf, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $far_no, $date, $courier, $supplier_name, $place_delivery, $transfer_to,
            $terms, $mode, $others, $delivery_date, $department, $total, $prepared_by, $prepared_time,
            $approved_by, $received_by, $remarks, $image_str, $pdf_str, 'Pending'
        ]);
        $far_id = $pdo->lastInsertId();

        // =============================
        // Asset Tag Generation (TWO PASSES)
        // =============================
        $yyMM = date('ym', strtotime($delivery_date));
        $seqTracker = [];
        $generatedParentTags = [];  // Store parent tags generated in THIS request
        $childCounter = [];
        $maxTagsAllowed = 10;
        $generatedTags = 0;

        $insertFarItem = $pdo->prepare("
            INSERT INTO far_items
            (far_id, item_code, description, asset_category, category, location, department, quantity, unit_price, amount, asset_tag, currency, price_usd, parent_asset_tag)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

            $insertMonitoring = $pdo->prepare("
                INSERT INTO monitoring
                (series_number, asset_tag_number, asset, asset_description, classification, category,
                branch, department, area, acquisition_date, supplier, manufacturer_brand,
                orig_curr, price_orig_curr, price_usd, months,
                monthly_php, monthly_usd, total_accum_php, total_accum_usd, netvalue_php, netvalue_usd,
                asset_condition, asset_status, parent_asset_tag, end_life, remaining_life)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
        // Cache existing tags for uniqueness
        $existingTags = [];
        $q1 = $pdo->query("SELECT asset_tag FROM far_items");
        $f1 = $q1->fetchAll(PDO::FETCH_COLUMN);
        if ($f1) $existingTags = array_merge($existingTags, $f1);
        $q2 = $pdo->query("SELECT asset_tag_number FROM monitoring");
        $f2 = $q2->fetchAll(PDO::FETCH_COLUMN);
        if ($f2) $existingTags = array_merge($existingTags, $f2);
        $existingMap = array_flip($existingTags);

        // Build normalized lookup maps
        $normCategoryMap = [];
        foreach ($categoryMap as $k => $v) {
            $normCategoryMap[normalize_key($k)] = $v; 
        }
        $normLocationMap = [];
        foreach ($locationMap as $k => $v) {
            $normLocationMap[normalize_key($k)] = $v;
        }
        $normDepartmentMap = [];
        foreach ($departmentMap as $k => $v) {
            $normDepartmentMap[normalize_key($k)] = $v;
        }

// =====================================================
// PASS 1: Generate PARENT tags only (per-unit handling)
// =====================================================
foreach ($_POST['row_id'] as $index => $row_id) {
    $type = $_POST['item_type'][$index] ?? 'main'; // main or child
    $parentAssetTagFromForm = $_POST['parent_asset_tag'][$index] ?? '';

    if ($type === 'child' || !empty($parentAssetTagFromForm)) {
        // Skip accessory or child rows; handled later
        continue;
    }

    // Build description
    $part1 = trim($_POST['description1'][$index] ?? '');
    $part2 = trim($_POST['description2'][$index] ?? '');
    $part3 = trim($_POST['description3'][$index] ?? '');
    $description = implode(" ", array_filter([$part1, $part2, $part3]));

    $asset_category = $_POST['asset_category'][$index] ?? '';
    $categorySelected = $_POST['category'][$index] ?? 'ASSET';
    $locationselect = $_POST['location'][$index] ?? '';
    $locaddon = $_POST['locationaddons'][$index] ?? '';
    $location_full = trim($locationselect . '/' . $locaddon);

    $catKey = normalize_key((string)$asset_category);
    $locKey = normalize_key((string)$locationselect);
    $deptKey = normalize_key((string)$department);
    $catCode = $normCategoryMap[$catKey] ?? ($categoryMap[$asset_category] ?? "UNK");
    $locCode = $normLocationMap[$locKey] ?? ($locationMap[strtoupper(trim($locationselect))] ?? "00");
    $deptCode = $normDepartmentMap[$deptKey] ?? ($departmentMap[$department] ?? "XX");
    $deptFull = $departmentFullMap[$department] ?? $department;

    $quantity = intval($_POST['quantity'][$index] ?? 0);
    $unit_price = floatval($_POST['unit_price'][$index] ?? 0);
    $currency = $_POST['currency'][$index] ?? 'peso';
    $price_usd_raw = $_POST['price_usd'][$index] ?? '';
    $price_usd = $price_usd_raw !== '' ? number_format((float)$price_usd_raw, 2, '.', '') : null;

    // Generate per-unit parent asset tags
    for ($q = 0; $q < $quantity; $q++) {
        $groupKey = "$catCode-$locCode-$deptCode-$yyMM";
        if (!isset($seqTracker[$groupKey])) {
            $pattern = "/^FA-$catCode-$locCode-$deptCode-$yyMM(\d{3})$/i";
            $maxSeq = 0;
            foreach ($existingMap as $tag => $_) {
                if (preg_match($pattern, $tag, $matches)) {
                    $seqNum = intval($matches[1]);
                    if ($seqNum > $maxSeq) $maxSeq = $seqNum;
                }
            }
            $seqTracker[$groupKey] = $maxSeq + 1;
        } else {
            $seqTracker[$groupKey]++;
        }

        $seq = str_pad($seqTracker[$groupKey], 3, '0', STR_PAD_LEFT);
        $asset_tag = "FA-$catCode-$locCode-$deptCode-$yyMM$seq";
        $existingMap[$asset_tag] = true;

        // Store parent tag by row_id (only first one for child reference)
        if ($q === 0) $generatedParentTags[$row_id] = $asset_tag;

        // Insert parent into far_items (per unit)
        $insertFarItem->execute([
            $far_id, $_POST['item_code'][$index], $description, $asset_category, $categorySelected, $location_full,
            $department, 1, $unit_price, $unit_price, $asset_tag, $currency, $price_usd, null
        ]);
    
// --- Usage in loop ---
$fiscal_status = calculateFiscalYearDepreciation($unit_price, new DateTime($delivery_date), $lifespan_months);
$monthly_php = $fiscal_status['monthly_depreciation'];
$total_accum_php = $fiscal_status['total_fy_depreciation']; // THIS IS fiscal year depreciation
$netvalue_php = $fiscal_status['nbv'];

// USD version
$fiscal_status_usd = calculateFiscalYearDepreciation($price_usd, new DateTime($delivery_date), $lifespan_months);
$monthly_usd = $fiscal_status_usd['monthly_depreciation'];
$total_accum_usd = $fiscal_status_usd['total_fy_depreciation']; // fiscal year depreciation
$netvalue_usd = $fiscal_status_usd['nbv'];

// Remaining life (real-time)
$real_time_status = getRealTimeStatus($unit_price, new DateTime($delivery_date), $lifespan_months);
$remaining_life = $real_time_status['remaining_life'];

        // Insert into monitoring
        $insertMonitoring->execute([
            substr($asset_tag, -3),  // series_number
            $asset_tag,               // asset_tag_number
            $description,             // asset
            $description,             // asset_description
            $asset_category,          // classification
            $categorySelected,        // category
            $locationselect,          // branch
            $deptFull,                // department
            $locaddon,                // area
            $delivery_date,           // acquisition_date
            $supplier_name,           // supplier
            $supplier_name,           // manufacturer_brand
            $currency,                // orig_curr
            $unit_price,              // price_orig_curr
            $price_usd,               // price_usd
            $lifespan_months,         // months
            $monthly_php,             // monthly_php
            $monthly_usd,             // monthly_usd
            $total_accum_php,         // total_accum_php (FY depreciation)
            $total_accum_usd,         // total_accum_usd (FY depreciation)
            $netvalue_php,            // netvalue_php
            $netvalue_usd,            // netvalue_usd
            'NEW',                    // asset_condition
            'ACTIVE',                 // asset_status
            null,                     // parent_asset_tag
            $end_life,                // end_life
            $remaining_life           // remaining_life
        ]);

        $generatedTags++;
    }
}

// =====================================================
// ACCESSORY MODE: Generate accessory child tags (per-unit handling)
// =====================================================
if (isset($_POST['parent_asset_tag']) && is_array($_POST['parent_asset_tag'])) {
    foreach ($_POST['row_id'] as $index => $row_id) {
        $selected_parent = $_POST['parent_asset_tag'][$index] ?? '';
        if (empty($selected_parent)) continue; // skip if not accessory mode row

        $parent_asset_tag = trim($selected_parent);
        $description = trim(implode(" ", array_filter([
            $_POST['description1'][$index] ?? '',
            $_POST['description2'][$index] ?? '',
            $_POST['description3'][$index] ?? ''
        ])));

        $categorySelected = $_POST['category'][$index] ?? 'ASSET';
        $asset_category = $_POST['asset_category'][$index] ?? '';
        $locationselect = $_POST['location'][$index] ?? '';
        $locaddon = $_POST['locationaddons'][$index] ?? '';
        $location_full = trim($locationselect . '/' . $locaddon);
        $deptFull = $departmentFullMap[$department] ?? $department;

        $quantity = intval($_POST['quantity'][$index] ?? 0);
        $unit_price = floatval($_POST['unit_price'][$index] ?? 0);
        $currency = $_POST['currency'][$index] ?? 'peso';
        $price_usd_raw = $_POST['price_usd'][$index] ?? '';
        $price_usd = $price_usd_raw !== '' ? number_format((float)$price_usd_raw, 2, '.', '') : null;

        // find the latest child index (like .1, .2, etc.)
        $stmt = $pdo->prepare("SELECT asset_tag_number FROM monitoring WHERE parent_asset_tag = ?");
        $stmt->execute([$parent_asset_tag]);
        $existing_children = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $max_index = 0;
        foreach ($existing_children as $tag) {
            if (preg_match('/\.(\d+)$/', $tag, $m)) {
                $num = intval($m[1]);
                if ($num > $max_index) $max_index = $num;
            }
        }

        // Generate accessory tags per quantity
        for ($i = 0; $i < $quantity; $i++) {
            $new_index = $max_index + 1 + $i;
            $asset_tag = $parent_asset_tag . '.' . $new_index;

            // Ensure unique
            $safetyTries = 0;
            while (isset($existingMap[$asset_tag]) && $safetyTries < 50) {
                $new_index++;
                $asset_tag = $parent_asset_tag . '.' . $new_index;
                $safetyTries++;
            }
            $existingMap[$asset_tag] = true;

            // Insert accessory into far_items (per unit)
            $insertFarItem->execute([
                $far_id,
                $_POST['item_code'][$index],
                $description,
                $asset_category,
                $categorySelected,
                $location_full,
                $department,
                1,
                $unit_price,
                $unit_price,
                $asset_tag,
                $currency,
                $price_usd,
                $parent_asset_tag
            ]);

// --- Usage in loop ---
$fiscal_status = calculateFiscalYearDepreciation($unit_price, new DateTime($delivery_date), $lifespan_months);
$monthly_php = $fiscal_status['monthly_depreciation'];
$total_accum_php = $fiscal_status['total_fy_depreciation']; // THIS IS fiscal year depreciation
$netvalue_php = $fiscal_status['nbv'];

// USD version
$fiscal_status_usd = calculateFiscalYearDepreciation($price_usd, new DateTime($delivery_date), $lifespan_months);
$monthly_usd = $fiscal_status_usd['monthly_depreciation'];
$total_accum_usd = $fiscal_status_usd['total_fy_depreciation']; // fiscal year depreciation
$netvalue_usd = $fiscal_status_usd['nbv'];

// Remaining life (real-time)
$real_time_status = getRealTimeStatus($unit_price, new DateTime($delivery_date), $lifespan_months);
$remaining_life = $real_time_status['remaining_life'];
        $insertMonitoring->execute([
            null,                     // series_number
            $asset_tag,               // asset_tag_number
            $description,             // asset
            $description,             // asset_description
            $asset_category,          // classification
            $categorySelected,        // category
            $locationselect,          // branch
            $deptFull,                // department
            $locaddon,                // area
            $delivery_date,           // acquisition_date
            $supplier_name,           // supplier
            $supplier_name,           // manufacturer_brand
            $currency,                // orig_curr
            $unit_price,              // price_orig_curr
            $price_usd,               // price_usd
            $lifespan_months,         // months
            $monthly_php,             // monthly_php
            $monthly_usd,             // monthly_usd
            $total_accum_php,         // total_accum_php (FY depreciation)
            $total_accum_usd,         // total_accum_usd (FY depreciation)
            $netvalue_php,            // netvalue_php
            $netvalue_usd,            // netvalue_usd
            'NEW',                    // asset_condition
            'ACTIVE',                 // asset_status
            $parent_asset_tag,        // parent_asset_tag
            $end_life,                // end_life
            $remaining_life           // remaining_life
        ]);
        }
    }
}
    // =====================================================
    // PASS 2: Generate CHILD tags (per-parent decimal sequence)
    // =====================================================
    foreach ($_POST['row_id'] as $index => $row_id) {
    $type = $_POST['item_type'][$index] ?? 'main';

    // Skip parent items
    if ($type !== 'child') continue;

    // Get the selected parent row ID from HTML
    $parent_row_id = $_POST['parent_asset_tag_row_id'][$index] ?? '';
    if (empty($parent_row_id) || !isset($generatedParentTags[$parent_row_id])) {
        throw new Exception("Child row requires a valid parent row_id.");
    }

    $parent_asset_tag = $generatedParentTags[$parent_row_id];

    // Build description
    $part1 = trim($_POST['description1'][$index] ?? '');
    $part2 = trim($_POST['description2'][$index] ?? '');
    $part3 = trim($_POST['description3'][$index] ?? '');
    $description = implode(" ", array_filter([$part1, $part2, $part3]));
    $categorySelected = $_POST['category'][$index] ?? 'ASSET';
    $asset_category = $_POST['asset_category'][$index] ?? '';
    $locationselect = $_POST['location'][$index] ?? '';
    $locaddon = $_POST['locationaddons'][$index] ?? '';
    $location_full = trim($locationselect . '/' . $locaddon);

    $deptFull = $departmentFullMap[$department] ?? $department;

    $quantity = intval($_POST['quantity'][$index] ?? 0);
    $unit_price = floatval($_POST['unit_price'][$index] ?? 0);
    $currency = $_POST['currency'][$index] ?? 'peso';
    $price_usd_raw = $_POST['price_usd'][$index] ?? '';
    $price_usd = $price_usd_raw !== '' ? number_format((float)$price_usd_raw, 2, '.', '') : null;

    // Initialize per-parent decimal counter if not exists
    if (!isset($childCounter[$parent_asset_tag])) {
        $childCounter[$parent_asset_tag] = 0;
    }

    // Generate child tags
    for ($i = 0; $i < $quantity; $i++) {
        if ($generatedTags >= $maxTagsAllowed) {
            throw new Exception("Maximum of $maxTagsAllowed asset tags can be generated per request.");
        }

        // Increment per-parent decimal counter
        $childCounter[$parent_asset_tag]++;
        $decimalIndex = $childCounter[$parent_asset_tag];
        $asset_tag = $parent_asset_tag . '.' . $decimalIndex;
        $series_number = null;
 
        // Ensure uniqueness
        $safetyTries = 0;
        while (isset($existingMap[$asset_tag]) && $safetyTries < 50) {
            $decimalIndex++;
            $childCounter[$parent_asset_tag] = $decimalIndex;
            $asset_tag = $parent_asset_tag . '.' . $decimalIndex;
            $safetyTries++;
        }
        if ($safetyTries >= 50) {
            throw new Exception("Unable to generate unique child tag for parent '$parent_asset_tag'.");
        }
        $existingMap[$asset_tag] = true;

        // Insert into far_items (child)
        $insertFarItem->execute([
            $far_id,
            $_POST['item_code'][$index],
            $description,
            $asset_category,
            $categorySelected,
            $location_full,
            $department,
            1,
            $unit_price,
            $unit_price,
            $asset_tag,
            $currency,
            $price_usd,
            $parent_asset_tag
        ]);

        // --- Usage in loop ---
        $fiscal_status = calculateFiscalYearDepreciation($unit_price, new DateTime($delivery_date), $lifespan_months);
        $monthly_php = $fiscal_status['monthly_depreciation'];
        $total_accum_php = $fiscal_status['total_fy_depreciation']; 
        $netvalue_php = $fiscal_status['nbv'];

        // USD version
        $fiscal_status_usd = calculateFiscalYearDepreciation($price_usd, new DateTime($delivery_date), $lifespan_months);
        $monthly_usd = $fiscal_status_usd['monthly_depreciation'];
        $total_accum_usd = $fiscal_status_usd['total_fy_depreciation'];
        $netvalue_usd = $fiscal_status_usd['nbv'];

        // Remaining life (real-time)
        $real_time_status = getRealTimeStatus($unit_price, new DateTime($delivery_date), $lifespan_months);
        $remaining_life = $real_time_status['remaining_life'];

        // Insert into monitoring
        $insertMonitoring->execute([
            null,                     // series_number
            $asset_tag,               // asset_tag_number
            $description,             // asset
            $description,             // asset_description
            $asset_category,          // classification
            $categorySelected,        // category
            $locationselect,          // branch
            $deptFull,                // department
            $locaddon,                // area
            $delivery_date,           // acquisition_date
            $supplier_name,           // supplier
            $supplier_name,           // manufacturer_brand
            $currency,                // orig_curr
            $unit_price,              // price_orig_curr
            $price_usd,               // price_usd
            $lifespan_months,         // months
            $monthly_php,             // monthly_php
            $monthly_usd,             // monthly_usd
            $total_accum_php,         // total_accum_php (FY depreciation)
            $total_accum_usd,         // total_accum_usd (FY depreciation)
            $netvalue_php,            // netvalue_php
            $netvalue_usd,            // netvalue_usd
            'NEW',                    // asset_condition
            'ACTIVE',                 // asset_status
            $parent_asset_tag,        // parent_asset_tag
            $end_life,                // end_life
            $remaining_life           // remaining_life
        ]);
        $generatedTags++;
    }
}
        $_SESSION['asset_tag_inputs_' . $far_id] = $_POST['asset_tag_input'] ?? [];
        $pdo->commit();
        header("Location: request.php?id=$far_id");
        exit;

    } catch (Exception $e) {
        try {
            if ($pdo->inTransaction()) $pdo->rollBack();
        } catch (Exception $inner) {}
        die("Database error: " . $e->getMessage());
    }
}
?>

<?php
session_start();
date_default_timezone_set('Asia/Manila');

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Log all errors to response
ob_start();

if (
    !isset($_SESSION['LoginID']) ||
    $_SESSION['what_system'] !== 'TRACKSYNC'
) {
    http_response_code(403);
    echo 'error: Unauthorized';
    exit;
}

include 'db_conn.php';

$pdo = $pdoAsset ?? $pdo ?? null;

if (!$pdo) {
    echo 'error: Database connection not found';
    exit;
}

$asset_id = $_POST['id'] ?? null;
$new_date = $_POST['acquisition_date'] ?? null;

// Debug: Log received data
error_log("Received ID: " . $asset_id);
error_log("Received Date: " . $new_date);

if (!$asset_id || !$new_date) {
    echo 'error: Missing parameters (ID=' . $asset_id . ', Date=' . $new_date . ')';
    exit;
}

$dateCheck = DateTime::createFromFormat('Y-m-d', $new_date);
if (!$dateCheck || $dateCheck->format('Y-m-d') !== $new_date) {
    echo 'error: Invalid date format';
    exit;
}

function monthsDifference(DateTime $start, DateTime $end): int {
    if ($start > $end) return 0;
    $years  = (int)$end->format('Y') - (int)$start->format('Y');
    $months = (int)$end->format('m') - (int)$start->format('m');
    $days   = (int)$end->format('d') - (int)$start->format('d');
    $total = $years * 12 + $months;
    if ($days >= 0) $total++;
    return max(0, $total);
}

function calculateFiscalYearDepreciation(float $price, DateTime $acq, int $lifespan_months): array {
    if ($lifespan_months <= 0 || $price <= 0) {
        return ['monthly' => 0, 'accum' => 0, 'nbv' => $price];
    }

    $today = new DateTime();
    $year = (int)$today->format('Y');
    $month = (int)$today->format('m');

    if ($month >= 9) {
        $fy_start = new DateTime("$year-09-01");
        $fy_end   = new DateTime(($year + 1) . "-08-31");
    } else {
        $fy_start = new DateTime(($year - 1) . "-09-01");
        $fy_end   = new DateTime("$year-08-31");
    }

    $end_life = clone $acq;
    $end_life->modify("+$lifespan_months months");

    $period_start = max($acq, $fy_start);
    $period_end   = min($end_life, $fy_end);

    $months = monthsDifference($period_start, $period_end);
    $monthly = $price / $lifespan_months;
    $accum = min($months * $monthly, $price);
    $nbv = max($price - $accum, 0);

    return ['monthly' => $monthly, 'accum' => $accum, 'nbv' => $nbv];
}

function getRemainingLife(DateTime $acq, int $lifespan_months): int {
    $end = clone $acq;
    $end->modify("+$lifespan_months months");
    $now = new DateTime();
    return monthsDifference($now, $end);
}

try {
    $pdo->beginTransaction();

    // Get asset details
    $stmt = $pdo->prepare("SELECT * FROM monitoring WHERE id = :id");
    $stmt->execute([':id' => $asset_id]);
    $asset = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$asset) {
        throw new Exception("Asset not found with ID: " . $asset_id);
    }

    $acq_date = new DateTime($new_date);
    $lifespan = (int)($asset['months'] ?? 0);
    $price_php = (float)($asset['price_orig_curr'] ?? 0);
    $price_usd = (float)($asset['price_usd'] ?? 0);

    error_log("Asset Tag: " . $asset['asset_tag_number']);
    error_log("Lifespan: " . $lifespan);
    error_log("Price PHP: " . $price_php);
    error_log("Price USD: " . $price_usd);

    $php = calculateFiscalYearDepreciation($price_php, clone $acq_date, $lifespan);
    $usd = calculateFiscalYearDepreciation($price_usd, clone $acq_date, $lifespan);

    $end_life = clone $acq_date;
    $end_life->modify("+$lifespan months");
    $remaining = getRemainingLife(clone $acq_date, $lifespan);

    $update = $pdo->prepare("
        UPDATE monitoring SET
            acquisition_date = :acq,
            monthly_php = :monthly_php,
            monthly_usd = :monthly_usd,
            total_accum_php = :accum_php,
            total_accum_usd = :accum_usd,
            netvalue_php = :nbv_php,
            netvalue_usd = :nbv_usd,
            end_life = :end_life,
            remaining_life = :remaining
        WHERE id = :id
    ");

    $result = $update->execute([
        ':acq' => $new_date,
        ':monthly_php' => $php['monthly'],
        ':monthly_usd' => $usd['monthly'],
        ':accum_php' => $php['accum'],
        ':accum_usd' => $usd['accum'],
        ':nbv_php' => $php['nbv'],
        ':nbv_usd' => $usd['nbv'],
        ':end_life' => $end_life->format('Y-m-d'),
        ':remaining' => $remaining,
        ':id' => $asset_id
    ]);

    error_log("Update result: " . ($result ? 'success' : 'failed'));
    error_log("Rows affected: " . $update->rowCount());

    $pdo->commit();
    
    // Capture any output/errors
    $output = ob_get_clean();
    if (!empty($output)) {
        echo 'error: ' . $output;
    } else {
        echo 'success';
    }

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    ob_end_clean();
    echo 'error: Database error - ' . $e->getMessage();
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    ob_end_clean();
    echo 'error: ' . $e->getMessage();
}
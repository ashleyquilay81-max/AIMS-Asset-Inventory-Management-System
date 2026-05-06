<?php
// approvers_helper.php
// Helper functions to fetch approvers from database

/**
 * Get all active approvers
 */
function getAllApprovers($pdoAsset) {
    $stmt = $pdoAsset->query("SELECT * FROM approvers WHERE is_active=1 ORDER BY sequence_order ASC");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Get approver by code (e.g., 'grace', 'jeniffer')
 */
function getApproverByCode($pdoAsset, $code) {
    $stmt = $pdoAsset->prepare("SELECT * FROM approvers WHERE approver_code=? AND is_active=1 LIMIT 1");
    $stmt->execute([$code]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Get user's approver role
 * Returns approver_code or NULL
 */
function getUserApproverRole($pdoAsset, $userID) {
    $stmt = $pdoAsset->prepare("
        SELECT a.approver_code FROM user_approvers ua
        JOIN approvers a ON ua.approver_id = a.id
        WHERE ua.user_id=? AND a.is_active=1
        LIMIT 1
    ");
    $stmt->execute([$userID]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    return $result['approver_code'] ?? null;
}

/**
 * Get approver sequence number by code
 */
function getApproverSequence($pdoAsset, $code) {
    $approver = getApproverByCode($pdoAsset, $code);
    return $approver ? intval($approver['sequence_order']) : 0;
}

/**
 * Get next approver in sequence for a given module
 */
function getNextApprover($pdoAsset, $currentCode, $moduleType = 'FAR') {
    $currentApprover = getApproverByCode($pdoAsset, $currentCode);
    if (!$currentApprover) return null;

    $currentSeq = $currentApprover['sequence_order'];

    $query = "
        SELECT * FROM approvers 
        WHERE sequence_order > ? 
        AND is_active=1
        AND (module_type='ALL' OR module_type=?)
        ORDER BY sequence_order ASC
        LIMIT 1
    ";
    $stmt = $pdoAsset->prepare($query);
    $stmt->execute([$currentSeq, $moduleType]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    return $result;
}

/**
 * Get all approvers for a specific module
 */
function getApproversByModule($pdoAsset, $moduleType) {
    $stmt = $pdoAsset->prepare("
        SELECT * FROM approvers 
        WHERE is_active=1 
        AND (module_type='ALL' OR module_type=?)
        ORDER BY sequence_order ASC
    ");
    $stmt->execute([$moduleType]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Get approver name by code
 */
function getApproverName($pdoAsset, $code) {
    $approver = getApproverByCode($pdoAsset, $code);
    return $approver ? $approver['full_name'] : 'Unknown';
}

/**
 * Map all users to their approver roles
 */
function getUserApproverMap($pdoAsset) {
    $stmt = $pdoAsset->query("
        SELECT ua.user_id, a.approver_code FROM user_approvers ua
        JOIN approvers a ON ua.approver_id = a.id
        WHERE a.is_active=1
    ");
    $map = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $map[$row['user_id']] = $row['approver_code'];
    }
    return $map;
}

/**
 * Get all approver codes in sequence
 */
function getApproverSequences($pdoAsset) {
    $stmt = $pdoAsset->query("
        SELECT approver_code FROM approvers 
        WHERE is_active=1
        ORDER BY sequence_order ASC
    ");
    $codes = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $codes[] = $row['approver_code'];
    }
    return $codes;
}
?>
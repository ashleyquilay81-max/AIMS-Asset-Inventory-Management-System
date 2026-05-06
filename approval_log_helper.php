<?php
// approval_log_helper.php
// Unified approval log helper for FAR / FAT / FAD
// Assumes $pdo (PDO instance) is available in the calling file or passed in.

function logApprovalAction($pdo, $module_type, $module_id, $approver_name, $approver_role, $action, $remarks = null) {
    // $approver_role is optional (e.g. "Approver 1")
    // $action is 'approved' or 'declined'

    try {
        $stmt = $pdo->prepare("
            INSERT INTO approval_logs (module_type, request_id, approver_name, approver_role, action, remarks, action_date)
            VALUES (:module_type, :request_id, :approver_name, :approver_role, :action, :remarks, NOW())
        ");
        $stmt->execute([
            ':module_type' => $module_type,
            ':request_id' => $module_id,
            ':approver_name' => $approver_name,
            ':approver_role' => $approver_role,
            ':action' => $action,
            ':remarks' => $remarks
        ]);
    } catch (Exception $e) {
        // Do not break the flow; log to server log so admin can inspect
        error_log("logApprovalAction error: " . $e->getMessage());
    }
}

<?php
session_start();

if (
    !isset($_SESSION['LoginID']) ||
    !isset($_SESSION['what_system']) ||
    $_SESSION['what_system'] !== 'TRACKSYNC'
) {
    header("Location: login.php");
    exit;
}

// User is authenticated
?>
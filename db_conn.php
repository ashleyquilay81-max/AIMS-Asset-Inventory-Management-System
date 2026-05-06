<?php
// ------------------
// Asset DB Connection
// ------------------
$host1 = "localhost";
$user1 = "root";
$pass1 = "";
$db1   = "asset_system";   

try {
    $pdoAsset = new PDO("mysql:host=$host1;dbname=$db1;charset=utf8mb4", $user1, $pass1);
    $pdoAsset->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Asset DB Connection failed: " . $e->getMessage());
}

// ------------------
// Users DB Connection
// ------------------
$host2 = "localhost";
$user2 = "root";
$pass2 = "";
$db2   = "kp201";       

try {
    $pdoUser = new PDO("mysql:host=$host2;dbname=$db2;charset=utf8mb4", $user2, $pass2);
    $pdoUser->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Users DB Connection failed: " . $e->getMessage());
}
?>

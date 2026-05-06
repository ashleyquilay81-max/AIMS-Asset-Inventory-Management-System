<?php
require 'db_conn.php'; // your PDO or MySQLi connection

$query = "SELECT asset_tag, description AS description 
          FROM far_items 
          WHERE is_parent = 1"; // or whatever logic marks a parent

$result = $pdo->query($query);
$parents = $result->fetchAll(PDO::FETCH_ASSOC);

header('Content-Type: application/json');
echo json_encode($parents);

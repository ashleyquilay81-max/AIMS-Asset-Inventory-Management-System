<?php
echo "PHP Version: " . phpversion() . "<br><br>";
echo "upload_max_filesize: " . ini_get('upload_max_filesize') . "<br>";
echo "post_max_size: " . ini_get('post_max_size') . "<br>";
echo "open_basedir: " . ini_get('open_basedir') . "<br>";
echo "upload_tmp_dir: " . ini_get('upload_tmp_dir') . "<br>";
echo "sys_temp_dir: " . sys_get_temp_dir() . "<br>";
echo "disable_functions: " . ini_get('disable_functions') . "<br><br>";

$tmpDir = ini_get('upload_tmp_dir') ?: sys_get_temp_dir();
echo "Temp dir: " . $tmpDir . "<br>";
echo "Temp dir exists: " . (is_dir($tmpDir) ? 'yes' : 'no') . "<br>";
echo "Temp dir writable: " . (is_writable($tmpDir) ? 'yes' : 'no') . "<br><br>";

$uploadDir = __DIR__ . "/attached_pictures_far/";
echo "Upload dir: " . $uploadDir . "<br>";
echo "Upload dir exists: " . (is_dir($uploadDir) ? 'yes' : 'no') . "<br>";
echo "Upload dir writable: " . (is_writable($uploadDir) ? 'yes' : 'no') . "<br>";
?>
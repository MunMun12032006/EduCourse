<?php
$doc_root  = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? 'C:/xampp/htdocs'), '/');
$proj_root = rtrim(str_replace('\\', '/', realpath(__DIR__ . '/..')), '/');
$base      = str_replace($doc_root, '', $proj_root);
echo "DOCUMENT_ROOT : $doc_root\n";
echo "PROJECT_ROOT  : $proj_root\n";
echo "BASE_URL akan : [$base]\n";
echo "Login redirect: $base/login.php\n";

<?php
require_once __DIR__ . '/includes/functions.php';
try {
    $pdo->exec("ALTER TABLE kursus ADD COLUMN IF NOT EXISTS is_archived TINYINT(1) DEFAULT 0 AFTER thumbnail");
    echo "Migration Success: is_archived column added to kursus table!\n";
} catch (Exception $e) {
    echo "Migration Failed: " . $e->getMessage() . "\n";
}
?>

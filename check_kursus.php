<?php
require_once __DIR__ . '/includes/functions.php';
try {
    $q = $pdo->query("DESCRIBE kursus");
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        echo "  {$row['Field']} - {$row['Type']}\n";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>

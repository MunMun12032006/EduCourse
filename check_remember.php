<?php
require_once __DIR__ . '/config/database.php';
$rows = $pdo->query("SELECT rt.id, rt.user_id, u.nama, u.email, LEFT(rt.token,20) as token_preview, rt.expires_at FROM remember_tokens rt JOIN users u ON u.id = rt.user_id")->fetchAll(PDO::FETCH_ASSOC);
if (empty($rows)) {
    echo "Tabel kosong - belum ada yang login dengan Ingat Saya\n";
} else {
    echo "=== Aktif di remember_tokens ===\n";
    foreach ($rows as $r) {
        echo "ID:{$r['id']} | User:{$r['nama']} ({$r['email']}) | Token:{$r['token_preview']}... | Exp:{$r['expires_at']}\n";
    }
}

<?php
require_once __DIR__ . '/../includes/functions.php';
require_role('admin');
$base_url = '../';

// --- Tambah pengguna baru ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'tambah') {
    verify_csrf_token();
    
    $nama = trim($_POST['nama'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = in_array($_POST['role'] ?? '', ['admin','instruktur','siswa']) ? $_POST['role'] : 'siswa';

    if ($nama === '' || $email === '' || strlen($password) < 6) {
        flash('error', 'Nama, email, dan password (min. 6 karakter) wajib diisi.');
    } else {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            flash('error', 'Email sudah digunakan pengguna lain.');
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (nama, email, password, role) VALUES (?, ?, ?, ?)");
            $stmt->execute([$nama, $email, $hash, $role]);
            flash('success', 'Pengguna baru berhasil ditambahkan.');
        }
    }
    redirect('users.php');
}

// --- Reset Password pengguna ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reset_password') {
    verify_csrf_token();
    
    $target_user_id = (int) ($_POST['user_id'] ?? 0);
    $new_pass = $_POST['new_password'] ?? '';
    
    if (strlen($new_pass) < 6) {
        flash('error', 'Password baru minimal 6 karakter.');
    } else {
        $hash = password_hash($new_pass, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->execute([$hash, $target_user_id]);
        flash('success', 'Password pengguna berhasil diatur ulang.');
    }
    redirect('users.php');
}

// --- Hapus pengguna ---
if (isset($_GET['hapus'])) {
    $id = (int) $_GET['hapus'];
    $token = $_GET['csrf_token'] ?? '';
    if (empty($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        flash('error', 'Aksi tidak valid.');
    } else {
        if ($id !== (int) $_SESSION['user_id']) {
            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
            flash('success', 'Pengguna berhasil dihapus.');
        } else {
            flash('error', 'Kamu tidak bisa menghapus akunmu sendiri.');
        }
    }
    redirect('users.php');
}

$filter = $_GET['role'] ?? '';
$sql = "SELECT * FROM users";
$params = [];
if (in_array($filter, ['admin','instruktur','siswa'])) {
    $sql .= " WHERE role = ?";
    $params[] = $filter;
}
$sql .= " ORDER BY created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

// Count per role for badges
$count_siswa     = $pdo->query("SELECT COUNT(*) FROM users WHERE role='siswa'")->fetchColumn();
$count_instruktur = $pdo->query("SELECT COUNT(*) FROM users WHERE role='instruktur'")->fetchColumn();
$count_admin     = $pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();

$page_title = 'Kelola Pengguna';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head" style="margin-top: 40px; margin-bottom: 28px; align-items: center;">
    <div>
        <h1 style="font-size: 1.8rem; font-weight: 700; color: var(--clr-primary-dark); margin: 0;">Kelola Pengguna</h1>
        <p class="page-subtitle" style="margin: 4px 0 0 0; color: var(--clr-muted); font-size: 0.95rem;">Kelola akun siswa, instruktur, dan administrator.</p>
    </div>
    <!-- Single "Tambah Pengguna" Button -->
    <button type="button" class="btn btn-primary" id="open-add-user-btn" style="display:flex; align-items:center; gap:8px; padding: 11px 22px; border-radius:10px; font-weight:700; font-size:0.9rem; flex-shrink:0;" onclick="openAddUserModal()">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><line x1="19" y1="8" x2="19" y2="14"></line><line x1="16" y1="11" x2="22" y2="11"></line></svg>
        Tambah Pengguna
    </button>
</div>

<!-- Section Daftar Pengguna -->
<div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; flex-wrap: wrap; gap: 12px;">
    <div style="display: flex; gap: 4px; background: #f1f5f9; padding: 4px; border-radius: 10px; border: 1px solid var(--clr-border);">
        <a href="users.php" class="role-tab-btn" style="padding: 7px 14px; font-size: 0.82rem; font-weight: 700; border-radius: 7px; text-decoration: none; transition: all 0.18s; <?= $filter==='' ? 'background: var(--clr-primary); color: #fff; box-shadow: 0 2px 4px rgba(27,54,93,0.2);' : 'background: transparent; color: var(--clr-text);' ?>">
            Semua <span style="font-size:0.75rem; opacity:0.7;">(<?= $count_siswa + $count_instruktur + $count_admin ?>)</span>
        </a>
        <a href="users.php?role=siswa" class="role-tab-btn" style="padding: 7px 14px; font-size: 0.82rem; font-weight: 700; border-radius: 7px; text-decoration: none; transition: all 0.18s; <?= $filter==='siswa' ? 'background: var(--clr-primary); color: #fff; box-shadow: 0 2px 4px rgba(27,54,93,0.2);' : 'background: transparent; color: var(--clr-text);' ?>">
            Siswa <span style="font-size:0.75rem; opacity:0.7;">(<?= $count_siswa ?>)</span>
        </a>
        <a href="users.php?role=instruktur" class="role-tab-btn" style="padding: 7px 14px; font-size: 0.82rem; font-weight: 700; border-radius: 7px; text-decoration: none; transition: all 0.18s; <?= $filter==='instruktur' ? 'background: var(--clr-primary); color: #fff; box-shadow: 0 2px 4px rgba(27,54,93,0.2);' : 'background: transparent; color: var(--clr-text);' ?>">
            Instruktur <span style="font-size:0.75rem; opacity:0.7;">(<?= $count_instruktur ?>)</span>
        </a>
        <a href="users.php?role=admin" class="role-tab-btn" style="padding: 7px 14px; font-size: 0.82rem; font-weight: 700; border-radius: 7px; text-decoration: none; transition: all 0.18s; <?= $filter==='admin' ? 'background: var(--clr-primary); color: #fff; box-shadow: 0 2px 4px rgba(27,54,93,0.2);' : 'background: transparent; color: var(--clr-text);' ?>">
            Admin <span style="font-size:0.75rem; opacity:0.7;">(<?= $count_admin ?>)</span>
        </a>
    </div>

    <!-- Input Pencarian Instan -->
    <div style="position: relative;">
        <input type="text" id="user-search" onkeyup="searchUsers()" placeholder="Cari nama atau email..." style="padding: 9px 14px 9px 38px; font-size: 0.85rem; border-radius: 9px; border: 1px solid var(--clr-border); width: 260px; box-shadow: var(--shadow); transition: border 0.2s;" onfocus="this.style.borderColor='var(--clr-primary)'" onblur="this.style.borderColor='var(--clr-border)'">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="position: absolute; left: 13px; top: 50%; transform: translateY(-50%); color: var(--clr-muted); pointer-events:none;"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
    </div>
</div>

<div class="detail-card" style="padding: 0; border-radius: 16px; box-shadow: var(--shadow); border: 1px solid var(--clr-border); background: #fff; margin-bottom: 40px; overflow: hidden;">
    <?php if (empty($users)): ?>
        <p class="empty-state" style="padding: 40px; text-align: center; color: var(--clr-muted);">Tidak ada pengguna untuk ditampilkan.</p>
    <?php else: ?>
        <table id="users-table" style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9rem;">
            <thead>
                <tr style="background: #f8fafc; border-bottom: 2px solid var(--clr-border);">
                    <th style="padding: 14px 20px; font-size: 0.78rem; font-weight: 700; color: var(--clr-muted); text-transform: uppercase; letter-spacing: 0.05em;">Nama Lengkap</th>
                    <th style="padding: 14px 12px; font-size: 0.78rem; font-weight: 700; color: var(--clr-muted); text-transform: uppercase; letter-spacing: 0.05em;">Email</th>
                    <th style="padding: 14px 12px; font-size: 0.78rem; font-weight: 700; color: var(--clr-muted); text-transform: uppercase; letter-spacing: 0.05em;">Peran</th>
                    <th style="padding: 14px 12px; font-size: 0.78rem; font-weight: 700; color: var(--clr-muted); text-transform: uppercase; letter-spacing: 0.05em;">Bergabung</th>
                    <th style="padding: 14px 20px; font-size: 0.78rem; font-weight: 700; color: var(--clr-muted); text-transform: uppercase; letter-spacing: 0.05em; text-align: right;">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr style="border-bottom: 1px solid #f1f5f9; transition: background 0.13s;" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='transparent'">
                        <td style="padding: 14px 20px;">
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <div style="width: 36px; height: 36px; border-radius: 50%; background: var(--clr-primary-light); color: var(--clr-primary); display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 0.85rem; flex-shrink: 0;">
                                    <?= strtoupper(mb_substr($u['nama'], 0, 1)) ?>
                                </div>
                                <span style="font-weight: 600; color: var(--clr-primary-dark);"><?= e($u['nama']) ?></span>
                            </div>
                        </td>
                        <td style="padding: 14px 12px; color: #475569; font-size: 0.875rem;"><?= e($u['email']) ?></td>
                        <td style="padding: 14px 12px;">
                            <?php if ($u['role'] === 'admin'): ?>
                                <span style="background:#f3e8ff; color:#7c3aed; border:1px solid #e9d5ff; font-weight:700; padding:3px 10px; border-radius:6px; font-size:0.75rem;">Admin</span>
                            <?php elseif ($u['role'] === 'instruktur'): ?>
                                <span style="background:#eff6ff; color:#1e40af; border:1px solid #dbeafe; font-weight:700; padding:3px 10px; border-radius:6px; font-size:0.75rem;">Instruktur</span>
                            <?php else: ?>
                                <span style="background:#f0fdf4; color:#166534; border:1px solid #bbf7d0; font-weight:700; padding:3px 10px; border-radius:6px; font-size:0.75rem;">Siswa</span>
                            <?php endif; ?>
                        </td>
                        <td style="padding: 14px 12px; color: var(--clr-muted); font-size: 0.85rem;"><?= format_tanggal($u['created_at'], 'd M Y') ?></td>
                        <td style="padding: 14px 20px; text-align: right;">
                            <div style="display: flex; justify-content: flex-end; align-items: center; gap: 8px;">
                                <button type="button" class="btn btn-outline btn-sm" style="padding: 5px 12px; font-size: 0.75rem; border-radius: 6px; font-weight: 700; display:flex; align-items:center; gap:4px;" onclick="openResetModal(<?= $u['id'] ?>, '<?= e($u['nama']) ?>')">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="11" width="18" height="11" rx="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                                    Reset Sandi
                                </button>
                                <?php if ((int)$u['id'] !== (int)$_SESSION['user_id']): ?>
                                    <a href="users.php?hapus=<?= $u['id'] ?>&csrf_token=<?= e(get_csrf_token()) ?>" class="btn btn-danger btn-sm" style="padding: 5px 12px; font-size: 0.75rem; border-radius: 6px; font-weight: 700; display:flex; align-items:center; gap:4px;" onclick="return confirm('Hapus pengguna ini beserta seluruh datanya?');">
                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path><path d="M10 11v6"></path><path d="M14 11v6"></path></svg>
                                        Hapus
                                    </a>
                                <?php else: ?>
                                    <span style="font-size: 0.8rem; color: var(--clr-muted); padding: 5px 8px; font-style: italic;">Anda</span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<!-- ===== MODAL: Tambah Pengguna ===== -->
<div id="addUserModal" style="display:none; position:fixed; inset:0; background:rgba(15,30,54,0.5); backdrop-filter:blur(5px); z-index:99999; align-items:center; justify-content:center; padding:20px;">
    <div style="width:100%; max-width:500px; background:#fff; border-radius:18px; box-shadow: 0 25px 50px rgba(0,0,0,0.2); overflow:hidden; animation: slideUp 0.25s ease;">
        <!-- Header Modal -->
        <div style="background: var(--clr-primary); padding: 20px 24px; display: flex; align-items: center; justify-content: space-between;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2.5"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><line x1="19" y1="8" x2="19" y2="14"></line><line x1="16" y1="11" x2="22" y2="11"></line></svg>
                <h3 style="margin:0; color:#fff; font-size:1.1rem; font-weight:700;">Tambah Pengguna Baru</h3>
            </div>
            <button type="button" onclick="closeAddUserModal()" style="background: rgba(255,255,255,0.15); border: none; color: #fff; border-radius: 8px; padding: 6px 10px; cursor: pointer; font-size: 1rem; line-height: 1; transition: background 0.15s;" onmouseover="this.style.background='rgba(255,255,255,0.25)'" onmouseout="this.style.background='rgba(255,255,255,0.15)'">&times;</button>
        </div>

        <!-- Body Modal -->
        <form method="POST" action="users.php" style="padding: 24px;">
            <?= csrf_token_field() ?>
            <input type="hidden" name="action" value="tambah">

            <div class="form-group" style="margin-bottom: 16px;">
                <label style="font-size: 0.82rem; font-weight: 700; color: var(--clr-primary-dark); display: block; margin-bottom: 6px;">Nama Lengkap</label>
                <input type="text" name="nama" required placeholder="Nama Lengkap" style="width: 100%; border-radius: 9px; padding: 10px 14px; border: 1px solid var(--clr-border); font-size: 0.9rem; box-sizing: border-box; transition: border 0.2s;" onfocus="this.style.borderColor='var(--clr-primary)'" onblur="this.style.borderColor='var(--clr-border)'">
            </div>

            <div class="form-group" style="margin-bottom: 16px;">
                <label style="font-size: 0.82rem; font-weight: 700; color: var(--clr-primary-dark); display: block; margin-bottom: 6px;">Alamat Email</label>
                <input type="email" name="email" required placeholder="alamat@email.com" style="width: 100%; border-radius: 9px; padding: 10px 14px; border: 1px solid var(--clr-border); font-size: 0.9rem; box-sizing: border-box; transition: border 0.2s;" onfocus="this.style.borderColor='var(--clr-primary)'" onblur="this.style.borderColor='var(--clr-border)'">
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 24px;">
                <div class="form-group" style="margin-bottom: 0;">
                    <label style="font-size: 0.82rem; font-weight: 700; color: var(--clr-primary-dark); display: block; margin-bottom: 6px;">Password</label>
                    <input type="password" name="password" required minlength="6" placeholder="Min. 6 karakter" style="width: 100%; border-radius: 9px; padding: 10px 14px; border: 1px solid var(--clr-border); font-size: 0.9rem; box-sizing: border-box; transition: border 0.2s;" onfocus="this.style.borderColor='var(--clr-primary)'" onblur="this.style.borderColor='var(--clr-border)'">
                </div>
                <div class="form-group" style="margin-bottom: 0;">
                    <label style="font-size: 0.82rem; font-weight: 700; color: var(--clr-primary-dark); display: block; margin-bottom: 6px;">Peran</label>
                    <select name="role" style="width: 100%; border-radius: 9px; padding: 10px 14px; border: 1px solid var(--clr-border); font-size: 0.9rem; box-sizing: border-box; cursor: pointer; background: #fff;">
                        <option value="siswa">Siswa</option>
                        <option value="instruktur">Instruktur</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
            </div>

            <div style="display: flex; gap: 10px; justify-content: flex-end; padding-top: 8px; border-top: 1px solid var(--clr-border);">
                <button type="button" class="btn btn-outline" style="border-radius: 9px; font-weight: 700; padding: 10px 20px;" onclick="closeAddUserModal()">Batal</button>
                <button type="submit" class="btn btn-primary" style="border-radius: 9px; font-weight: 700; padding: 10px 24px;">Tambah Pengguna</button>
            </div>
        </form>
    </div>
</div>

<!-- ===== MODAL: Reset Password ===== -->
<div id="resetModal" style="display:none; position:fixed; inset:0; background:rgba(15,30,54,0.5); backdrop-filter:blur(5px); z-index:99999; align-items:center; justify-content:center; padding:20px;">
    <div style="width:100%; max-width:400px; background:#fff; border-radius:18px; box-shadow: 0 25px 50px rgba(0,0,0,0.2); overflow:hidden; animation: slideUp 0.25s ease;">
        <div style="background: var(--clr-primary-dark); padding: 20px 24px; display: flex; align-items: center; justify-content: space-between;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2.5"><rect x="3" y="11" width="18" height="11" rx="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                <h3 style="margin:0; color:#fff; font-size:1.1rem; font-weight:700;">Reset Kata Sandi</h3>
            </div>
            <button type="button" onclick="closeResetModal()" style="background:rgba(255,255,255,0.15); border:none; color:#fff; border-radius:8px; padding:6px 10px; cursor:pointer; font-size:1rem;" onmouseover="this.style.background='rgba(255,255,255,0.25)'" onmouseout="this.style.background='rgba(255,255,255,0.15)'">&times;</button>
        </div>
        <form method="POST" action="users.php" style="padding: 24px;">
            <?= csrf_token_field() ?>
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="user_id" id="reset_user_id">
            <p style="margin: 0 0 20px; font-size: 0.875rem; color: var(--clr-muted); line-height: 1.6;">Atur ulang kata sandi untuk: <strong id="reset_user_name" style="color: var(--clr-primary-dark);"></strong></p>
            <div class="form-group" style="margin-bottom: 24px;">
                <label style="font-size: 0.82rem; font-weight: 700; color: var(--clr-primary-dark); display: block; margin-bottom: 6px;">Kata Sandi Baru</label>
                <input type="password" name="new_password" required minlength="6" placeholder="Minimal 6 karakter" style="width:100%; border-radius:9px; padding:10px 14px; border:1px solid var(--clr-border); font-size:0.9rem; box-sizing:border-box; transition:border 0.2s;" onfocus="this.style.borderColor='var(--clr-primary)'" onblur="this.style.borderColor='var(--clr-border)'">
            </div>
            <div style="display:flex; justify-content:flex-end; gap:10px; padding-top:8px; border-top:1px solid var(--clr-border);">
                <button type="button" class="btn btn-outline" style="border-radius:9px; font-weight:700; padding:10px 20px;" onclick="closeResetModal()">Batal</button>
                <button type="submit" class="btn btn-primary" style="border-radius:9px; font-weight:700; padding:10px 24px;">Atur Ulang</button>
            </div>
        </form>
    </div>
</div>

<style>
@keyframes slideUp {
    from { opacity: 0; transform: translateY(20px); }
    to   { opacity: 1; transform: translateY(0); }
}
</style>

<script>
function openAddUserModal() {
    document.getElementById('addUserModal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}
function closeAddUserModal() {
    document.getElementById('addUserModal').style.display = 'none';
    document.body.style.overflow = '';
}
function openResetModal(id, name) {
    document.getElementById('reset_user_id').value = id;
    document.getElementById('reset_user_name').textContent = name;
    document.getElementById('resetModal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
}
function closeResetModal() {
    document.getElementById('resetModal').style.display = 'none';
    document.body.style.overflow = '';
}
// Close modals on backdrop click
document.getElementById('addUserModal').addEventListener('click', function(e) { if(e.target === this) closeAddUserModal(); });
document.getElementById('resetModal').addEventListener('click', function(e) { if(e.target === this) closeResetModal(); });

function searchUsers() {
    var filter = document.getElementById('user-search').value.toLowerCase();
    var rows = document.querySelectorAll('#users-table tbody tr');
    rows.forEach(function(row) {
        var name  = (row.cells[0]?.textContent || '').toLowerCase();
        var email = (row.cells[1]?.textContent || '').toLowerCase();
        row.style.display = (name.includes(filter) || email.includes(filter)) ? '' : 'none';
    });
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>

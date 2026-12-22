<?php
// ============================================================================
// 1. KONEKSI DATABASE (TiDB Cloud SSL) & SESI / AUTENTIKASI
// ============================================================================
$host = getenv('DB_HOST');
$port = (int) (getenv('DB_PORT') ?: 4000);
$user = getenv('DB_USER');
$pass = getenv('DB_PASSWORD');
$db   = getenv('DB_NAME');

mysqli_report(MYSQLI_REPORT_OFF);
$conn = mysqli_init();

$ca_path = '/etc/ssl/certs/ca-certificates.crt';
if (file_exists($ca_path)) {
    mysqli_ssl_set($conn, NULL, NULL, $ca_path, NULL, NULL);
    $flags = MYSQLI_CLIENT_SSL;
} else {
    mysqli_ssl_set($conn, NULL, NULL, NULL, NULL, NULL);
    $flags = MYSQLI_CLIENT_SSL | MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT;
}

if (!mysqli_real_connect($conn, $host, $user, $pass, $db, $port, NULL, $flags)) {
    die("Koneksi ke database gagal: " . mysqli_connect_error());
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function require_login(): void
{
    if (empty($_SESSION['id_pengurus'])) {
        header('Location: index.php?page=login');
        exit;
    }
}

function current_pengurus_id(int $fallback = 1): int
{
    return isset($_SESSION['id_pengurus']) ? (int)$_SESSION['id_pengurus'] : $fallback;
}

// Routing halaman
$page = $_GET['page'] ?? 'dashboard';
if (!empty($_SESSION['id_pengurus']) && $page === 'login') {
    header('Location: index.php?page=dashboard');
    exit;
}

// ============================================================================
// 2. LOGIKA LOGOUT
// ============================================================================
if ($page === 'logout') {
    $_SESSION = [];
    session_destroy();
    header('Location: index.php?page=login');
    exit;
}

// ============================================================================
// 3. HALAMAN LOGIN (TIDAK MEMERLUKAN SIDEBAR)
// ============================================================================
if ($page === 'login') {
    $error = '';
    if (isset($_POST['login'])) {
        $username = trim($_POST['username'] ?? '');
        $password = (string)($_POST['password'] ?? '');

        $stmt = mysqli_prepare($conn,
            "SELECT id_pengurus, nama_pengurus, jabatan, password, status_aktif
             FROM pengurus WHERE username = ? LIMIT 1"
        );
        mysqli_stmt_bind_param($stmt, 's', $username);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_bind_result($stmt, $id, $nama, $jabatan, $hash_db, $aktif);
        $found = mysqli_stmt_fetch($stmt);
        mysqli_stmt_close($stmt);

        if (!$found || (int)$aktif !== 1) {
            $error = 'Username tidak ditemukan atau akun pengurus nonaktif.';
        } else {
            $valid = false;
            if (password_verify($password, (string)$hash_db)) {
                $valid = true;
            } elseif (hash_equals(md5($password), (string)$hash_db)) {
                // Migrasi bertahap dari MD5 ke password_hash()
                $valid = true;
                $new_hash = password_hash($password, PASSWORD_DEFAULT);
                $upd = mysqli_prepare($conn, "UPDATE pengurus SET password = ? WHERE id_pengurus = ?");
                mysqli_stmt_bind_param($upd, 'si', $new_hash, $id);
                mysqli_stmt_execute($upd);
                mysqli_stmt_close($upd);
            }

            if ($valid) {
                session_regenerate_id(true);
                $_SESSION['id_pengurus']   = (int)$id;
                $_SESSION['nama_pengurus'] = $nama;
                $_SESSION['jabatan']       = $jabatan;
                header('Location: index.php?page=dashboard');
                exit;
            }
            $error = 'Kata sandi salah.';
        }
    }
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Login Pengurus — KDMP</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    </head>
    <body class="bg-light d-flex align-items-center min-vh-100">
    <div class="container" style="max-width:420px;">
        <div class="card border-0 shadow-sm rounded-4 p-4">
            <h5 class="fw-bold mb-1">Login Pengurus KDMP</h5>
            <p class="text-muted small mb-3">Masuk untuk mencatat dan memverifikasi transaksi koperasi.</p>
            <?php if ($error !== '') : ?>
                <div class="alert alert-danger py-2 small"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
            <form method="POST">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Username</label>
                    <input type="text" name="username" class="form-control" required autofocus>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Kata Sandi</label>
                    <input type="password" name="password" class="form-control" required>
                </div>
                <button type="submit" name="login" class="btn btn-danger w-100 fw-semibold">Masuk</button>
            </form>
        </div>
    </div>
    </body>
    </html>
    <?php
    exit;
}

// Semua halaman selain login & logout wajib autentikasi
require_login();

$flash_error = '';
$flash_ok    = isset($_GET['ok']) ? htmlspecialchars((string)$_GET['ok'], ENT_QUOTES, 'UTF-8') : '';
$exec_ms     = null;

// ============================================================================
// 4. CONTROLLER / LOGIKA AKSI PER HALAMAN
// ============================================================================
if ($page === 'anggota') {
    if (isset($_POST['tambah'])) {
        $nomor = mysqli_real_escape_string($conn, $_POST['nomor_anggota']);
        $nik   = mysqli_real_escape_string($conn, $_POST['nik']);
        $nama  = mysqli_real_escape_string($conn, $_POST['nama_lengkap']);
        $jk    = $_POST['jenis_kelamin'];
        $dusun = mysqli_real_escape_string($conn, $_POST['dusun']);
        $rw    = mysqli_real_escape_string($conn, $_POST['rw']);
        $rt    = mysqli_real_escape_string($conn, $_POST['rt']);
        $hp    = mysqli_real_escape_string($conn, $_POST['no_hp']);
        $tgl   = date('Y-m-d');

        mysqli_query($conn, "INSERT INTO anggota_desa (nomor_anggota, nik, nama_lengkap, jenis_kelamin, dusun, rw, rt, no_hp, tanggal_daftar, status_anggota)
                             VALUES ('$nomor','$nik','$nama','$jk','$dusun','$rw','$rt','$hp','$tgl','aktif')");
        header("Location: index.php?page=anggota");
        exit;
    }

    if (isset($_GET['toggle'])) {
        $id = (int)$_GET['toggle'];
        mysqli_query($conn, "UPDATE anggota_desa SET status_anggota = IF(status_anggota='aktif','nonaktif','aktif') WHERE id_anggota = $id");
        header("Location: index.php?page=anggota");
        exit;
    }

    if (isset($_GET['hapus'])) {
        $id = (int)$_GET['hapus'];
        @mysqli_query($conn, "DELETE FROM anggota_desa WHERE id_anggota = $id");
        header("Location: index.php?page=anggota");
        exit;
    }

    $data_anggota = mysqli_query($conn, "SELECT * FROM anggota_desa ORDER BY id_anggota ASC");
}

elseif ($page === 'simpanan') {
    if (isset($_POST['catat'])) {
        $kode   = mysqli_real_escape_string($conn, $_POST['kode_transaksi']);
        $id_ang = (int)$_POST['id_anggota'];
        $id_jns = (int)$_POST['id_jenis_simpanan'];
        $id_pgr = (int)$_POST['id_pengurus'];
        $mutasi = $_POST['jenis_mutasi'];
        $nom    = (float)$_POST['nominal'];
        $ket    = mysqli_real_escape_string($conn, $_POST['keterangan']);

        mysqli_query($conn, "INSERT INTO transaksi_simpanan (kode_transaksi, id_anggota, id_jenis_simpanan, id_pengurus, jenis_mutasi, nominal, keterangan)
                             VALUES ('$kode', $id_ang, $id_jns, $id_pgr, '$mutasi', $nom, '$ket')");
        header("Location: index.php?page=simpanan");
        exit;
    }

    $anggota_list  = mysqli_query($conn, "SELECT id_anggota, nomor_anggota, nama_lengkap FROM anggota_desa WHERE status_anggota='aktif'");
    $jenis_list    = mysqli_query($conn, "SELECT * FROM jenis_simpanan");
    $pengurus_list = mysqli_query($conn, "SELECT id_pengurus, nama_pengurus FROM pengurus WHERE status_aktif=1");

    $mutasi_list = mysqli_query($conn, "
        SELECT ts.*, a.nomor_anggota, a.nama_lengkap, js.nama_simpanan, p.nama_pengurus
        FROM transaksi_simpanan ts
        INNER JOIN anggota_desa a ON ts.id_anggota = a.id_anggota
        INNER JOIN jenis_simpanan js ON ts.id_jenis_simpanan = js.id_jenis_simpanan
        INNER JOIN pengurus p ON ts.id_pengurus = p.id_pengurus
        ORDER BY ts.tanggal_transaksi DESC
    ");
}

elseif ($page === 'pinjaman') {
    if (isset($_GET['aksi']) && isset($_GET['id'])) {
        $id          = (int)$_GET['id'];
        $verifikator = current_pengurus_id(1);
        if ($_GET['aksi'] == 'setujui') {
            $tgl = date('Y-m-d');
            $stmt = mysqli_prepare($conn, "UPDATE pengajuan_pinjaman SET status_pinjaman='aktif', id_pengurus_verifikator=?, tanggal_disetujui=? WHERE id_pinjaman=?");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'isi', $verifikator, $tgl, $id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
        } elseif ($_GET['aksi'] == 'tolak') {
            $stmt = mysqli_prepare($conn, "UPDATE pengajuan_pinjaman SET status_pinjaman='ditolak', id_pengurus_verifikator=? WHERE id_pinjaman=?");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'ii', $verifikator, $id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
        }
        header("Location: index.php?page=pinjaman");
        exit;
    }

    if (isset($_POST['ajukan_pinjaman'])) {
        $no_pjm    = trim($_POST['nomor_pinjaman']);
        $id_ang    = (int)$_POST['id_anggota'];
        $jumlah    = (float)$_POST['jumlah_pinjaman'];
        $bunga_pct = (float)$_POST['suku_bunga_persen'];
        $tenor     = (int)$_POST['tenor_bulan'];
        $keperluan = trim($_POST['keperluan']);
        $tgl_aju   = date('Y-m-d');

        mysqli_begin_transaction($conn);
        try {
            if ($no_pjm === '' || $id_ang <= 0 || $jumlah <= 0 || $tenor <= 0) {
                throw new Exception('Data pengajuan pinjaman tidak valid.');
            }

            $stmt_cek_pjm = mysqli_prepare(
                $conn,
                "SELECT COUNT(*) FROM pengajuan_pinjaman WHERE id_anggota = ? AND status_pinjaman IN ('diajukan', 'aktif') FOR UPDATE"
            );
            if (!$stmt_cek_pjm) {
                throw new Exception('Prepare cek pinjaman gagal: ' . mysqli_error($conn));
            }
            mysqli_stmt_bind_param($stmt_cek_pjm, 'i', $id_ang);
            mysqli_stmt_execute($stmt_cek_pjm);
            mysqli_stmt_bind_result($stmt_cek_pjm, $jml_berjalan);
            mysqli_stmt_fetch($stmt_cek_pjm);
            mysqli_stmt_close($stmt_cek_pjm);

            if ((int)$jml_berjalan > 0) {
                throw new Exception('Anggota masih memiliki pinjaman berstatus DIAJUKAN atau AKTIF.');
            }

            $stmt_saldo = mysqli_prepare(
                $conn,
                "SELECT COALESCE(SUM(CASE WHEN ts.jenis_mutasi='setor' THEN ts.nominal ELSE -ts.nominal END), 0)
                 FROM transaksi_simpanan ts
                 INNER JOIN jenis_simpanan js ON ts.id_jenis_simpanan = js.id_jenis_simpanan
                 WHERE ts.id_anggota = ? AND js.kode_jenis IN ('SP', 'SW')"
            );
            if (!$stmt_saldo) {
                throw new Exception('Prepare saldo SP+SW gagal: ' . mysqli_error($conn));
            }
            mysqli_stmt_bind_param($stmt_saldo, 'i', $id_ang);
            mysqli_stmt_execute($stmt_saldo);
            mysqli_stmt_bind_result($stmt_saldo, $saldo_sp_sw);
            mysqli_stmt_fetch($stmt_saldo);
            mysqli_stmt_close($stmt_saldo);

            $saldo_sp_sw = max(0.0, (float)$saldo_sp_sw);
            $batas_max   = $saldo_sp_sw * 3.0;

            if ($jumlah > $batas_max) {
                throw new Exception(
                    'Jumlah pinjaman melebihi plafon 3x SP+SW (Saldo: Rp ' . number_format($saldo_sp_sw, 0, ',', '.') .
                    ', Plafon Maks: Rp ' . number_format($batas_max, 0, ',', '.') . ').'
                );
            }

            $total_bunga   = $jumlah * ($bunga_pct / 100.0) * $tenor;
            $total_tagihan = $jumlah + $total_bunga;

            $saldo_str = number_format($saldo_sp_sw, 2, '.', '');
            $batas_str = number_format($batas_max, 2, '.', '');
            $jml_str   = number_format($jumlah, 2, '.', '');
            $bunga_str = number_format($bunga_pct, 2, '.', '');
            $tot_str   = number_format($total_tagihan, 2, '.', '');

            $stmt_ins_pjm = mysqli_prepare(
                $conn,
                "INSERT INTO pengajuan_pinjaman
                 (nomor_pinjaman, id_anggota, id_pengurus_verifikator, tanggal_pengajuan, tanggal_disetujui,
                  saldo_pokok_wajib_saat_pengajuan, batas_maksimal_pinjaman, jumlah_pinjaman,
                  suku_bunga_persen, tenor_bulan, total_tagihan, sisa_tagihan, keperluan, status_pinjaman)
                 VALUES (?, ?, NULL, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, 'diajukan')"
            );
            if (!$stmt_ins_pjm) {
                throw new Exception('Prepare simpan pengajuan gagal: ' . mysqli_error($conn));
            }
            mysqli_stmt_bind_param(
                $stmt_ins_pjm,
                'sisssssisss',
                $no_pjm,
                $id_ang,
                $tgl_aju,
                $saldo_str,
                $batas_str,
                $jml_str,
                $bunga_str,
                $tenor,
                $tot_str,
                $tot_str,
                $keperluan
            );
            if (!mysqli_stmt_execute($stmt_ins_pjm)) {
                throw new Exception('Gagal menyimpan pengajuan: ' . mysqli_stmt_error($stmt_ins_pjm));
            }
            mysqli_stmt_close($stmt_ins_pjm);

            mysqli_commit($conn);
            header("Location: index.php?page=pinjaman&ok=Pengajuan+pinjaman+berhasil+disimpan.");
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $flash_error = $e->getMessage();
        }
    }

    if (isset($_POST['bayar_angsuran'])) {
        $id_pjm = (int)$_POST['id_pinjaman'];
        $kode   = trim($_POST['kode_angsuran']);
        $ke     = (int)$_POST['angsuran_ke'];
        $pokok  = (float)$_POST['bayar_pokok'];
        $bunga  = (float)$_POST['bayar_bunga'];
        $denda  = (float)$_POST['denda'];
        $total  = $pokok + $bunga + $denda;
        $potong = $pokok + $bunga;

        mysqli_begin_transaction($conn);
        try {
            $stmt_cek = mysqli_prepare($conn, "SELECT sisa_tagihan FROM pengajuan_pinjaman WHERE id_pinjaman = ? AND status_pinjaman = 'aktif' FOR UPDATE");
            if (!$stmt_cek) {
                throw new Exception('Prepare cek gagal: ' . mysqli_error($conn));
            }
            mysqli_stmt_bind_param($stmt_cek, 'i', $id_pjm);
            mysqli_stmt_execute($stmt_cek);
            mysqli_stmt_bind_result($stmt_cek, $sisa_lama);
            $ada = mysqli_stmt_fetch($stmt_cek);
            mysqli_stmt_close($stmt_cek);

            if (!$ada) {
                throw new Exception('Pinjaman aktif tidak ditemukan.');
            }

            $sisa_baru   = max(0.0, (float)$sisa_lama - $potong);
            $status_baru = ($sisa_baru <= 0.0) ? 'lunas' : 'aktif';
            $ket         = "Pembayaran cicilan ke-$ke";
            $id_petugas  = current_pengurus_id(4);

            $stmt_ins = mysqli_prepare(
                $conn,
                "INSERT INTO angsuran (kode_angsuran, id_pinjaman, id_pengurus, angsuran_ke, bayar_pokok, bayar_bunga, denda, total_bayar, keterangan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            if (!$stmt_ins) {
                throw new Exception('Prepare insert gagal: ' . mysqli_error($conn));
            }
            mysqli_stmt_bind_param($stmt_ins, 'siiidddds', $kode, $id_pjm, $id_petugas, $ke, $pokok, $bunga, $denda, $total, $ket);
            if (!mysqli_stmt_execute($stmt_ins)) {
                throw new Exception('Insert angsuran gagal: ' . mysqli_stmt_error($stmt_ins));
            }
            mysqli_stmt_close($stmt_ins);

            $sisa_str = number_format($sisa_baru, 2, '.', '');
            $stmt_upd = mysqli_prepare($conn, "UPDATE pengajuan_pinjaman SET sisa_tagihan = ?, status_pinjaman = ? WHERE id_pinjaman = ?");
            if (!$stmt_upd) {
                throw new Exception('Prepare update gagal: ' . mysqli_error($conn));
            }
            mysqli_stmt_bind_param($stmt_upd, 'ssi', $sisa_str, $status_baru, $id_pjm);
            if (!mysqli_stmt_execute($stmt_upd)) {
                throw new Exception('Update pinjaman gagal: ' . mysqli_stmt_error($stmt_upd));
            }
            mysqli_stmt_close($stmt_upd);

            mysqli_commit($conn);
            header("Location: index.php?page=pinjaman&ok=Angsuran+berhasil+dicatat.");
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $flash_error = $e->getMessage();
        }
    }

    $anggota_aktif    = mysqli_query($conn, "SELECT id_anggota, nomor_anggota, nama_lengkap FROM anggota_desa WHERE status_anggota='aktif' ORDER BY nomor_anggota ASC");
    $pinjaman         = mysqli_query($conn, "SELECT pp.*, a.nomor_anggota, a.nama_lengkap FROM pengajuan_pinjaman pp INNER JOIN anggota_desa a ON pp.id_anggota = a.id_anggota ORDER BY pp.id_pinjaman DESC");
    $pinjaman_aktif   = mysqli_query($conn, "SELECT pp.id_pinjaman, pp.nomor_pinjaman, a.nama_lengkap, pp.sisa_tagihan FROM pengajuan_pinjaman pp INNER JOIN anggota_desa a ON pp.id_anggota = a.id_anggota WHERE pp.status_pinjaman = 'aktif'");
    $riwayat_angsuran = mysqli_query($conn, "SELECT ag.*, pp.nomor_pinjaman, a.nama_lengkap FROM angsuran ag INNER JOIN pengajuan_pinjaman pp ON ag.id_pinjaman = pp.id_pinjaman INNER JOIN anggota_desa a ON pp.id_anggota = a.id_anggota ORDER BY ag.tanggal_bayar DESC");
}

elseif ($page === 'sembako') {
    if (isset($_POST['beli'])) {
        $nota   = trim($_POST['nomor_nota']);
        $id_ang = (int)$_POST['id_anggota'];
        $id_prd = (int)$_POST['id_produk'];
        $qty    = (int)$_POST['qty'];
        $metode = $_POST['metode_pembayaran'] ?? 'Tunai';

        $metode_valid = ['Tunai', 'Potong Simpanan Sukarela', 'Kredit Anggota'];
        if (!in_array($metode, $metode_valid, true)) {
            $metode = 'Tunai';
        }

        mysqli_begin_transaction($conn);
        try {
            if ($qty <= 0 || $id_ang <= 0 || $id_prd <= 0) {
                throw new Exception('Input transaksi tidak valid.');
            }

            $stmt_prd = mysqli_prepare($conn, "SELECT harga_anggota, stok FROM unit_usaha_sembako WHERE id_produk = ? FOR UPDATE");
            if (!$stmt_prd) {
                throw new Exception('Prepare produk gagal: ' . mysqli_error($conn));
            }
            mysqli_stmt_bind_param($stmt_prd, 'i', $id_prd);
            mysqli_stmt_execute($stmt_prd);
            mysqli_stmt_bind_result($stmt_prd, $harga, $stok);
            $ada_prd = mysqli_stmt_fetch($stmt_prd);
            mysqli_stmt_close($stmt_prd);

            if (!$ada_prd) {
                throw new Exception('Produk tidak ditemukan.');
            }
            if ((int)$stok < $qty) {
                throw new Exception('Stok produk tidak mencukupi.');
            }

            $harga    = (float)$harga;
            $subtotal = $harga * $qty;
            $id_pgr   = current_pengurus_id(3);

            if ($metode === 'Potong Simpanan Sukarela') {
                $stmt_ss = mysqli_prepare(
                    $conn,
                    "SELECT COALESCE(SUM(CASE WHEN jenis_mutasi='setor' THEN nominal ELSE -nominal END), 0)
                     FROM transaksi_simpanan
                     WHERE id_anggota = ? AND id_jenis_simpanan = 3"
                );
                if (!$stmt_ss) {
                    throw new Exception('Prepare saldo SS gagal: ' . mysqli_error($conn));
                }
                mysqli_stmt_bind_param($stmt_ss, 'i', $id_ang);
                mysqli_stmt_execute($stmt_ss);
                mysqli_stmt_bind_result($stmt_ss, $saldo_ss);
                mysqli_stmt_fetch($stmt_ss);
                mysqli_stmt_close($stmt_ss);

                if ((float)$saldo_ss < $subtotal) {
                    throw new Exception('Saldo Simpanan Sukarela anggota tidak mencukupi (Saldo: Rp ' . number_format((float)$saldo_ss, 0, ',', '.') . ').');
                }
            }

            $stmt_hdr = mysqli_prepare(
                $conn,
                "INSERT INTO transaksi_sembako (nomor_nota, id_anggota, id_pengurus, total_belanja, metode_pembayaran) VALUES (?, ?, ?, ?, ?)"
            );
            if (!$stmt_hdr) {
                throw new Exception('Prepare nota gagal: ' . mysqli_error($conn));
            }
            $total_str = number_format($subtotal, 2, '.', '');
            mysqli_stmt_bind_param($stmt_hdr, 'siids', $nota, $id_ang, $id_pgr, $total_str, $metode);
            if (!mysqli_stmt_execute($stmt_hdr)) {
                throw new Exception('Gagal menyimpan nota: ' . mysqli_stmt_error($stmt_hdr));
            }
            $id_trx = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt_hdr);

            $stmt_dtl = mysqli_prepare(
                $conn,
                "INSERT INTO detail_transaksi_sembako (id_transaksi_sembako, id_produk, qty, harga_satuan, subtotal) VALUES (?, ?, ?, ?, ?)"
            );
            if (!$stmt_dtl) {
                throw new Exception('Prepare detail gagal: ' . mysqli_error($conn));
            }
            $harga_str = number_format($harga, 2, '.', '');
            mysqli_stmt_bind_param($stmt_dtl, 'iiiss', $id_trx, $id_prd, $qty, $harga_str, $total_str);
            if (!mysqli_stmt_execute($stmt_dtl)) {
                throw new Exception('Gagal menyimpan detail nota: ' . mysqli_stmt_error($stmt_dtl));
            }
            mysqli_stmt_close($stmt_dtl);

            $stmt_stk = mysqli_prepare($conn, "UPDATE unit_usaha_sembako SET stok = stok - ? WHERE id_produk = ? AND stok >= ?");
            if (!$stmt_stk) {
                throw new Exception('Prepare stok gagal: ' . mysqli_error($conn));
            }
            mysqli_stmt_bind_param($stmt_stk, 'iii', $qty, $id_prd, $qty);
            if (!mysqli_stmt_execute($stmt_stk) || mysqli_stmt_affected_rows($stmt_stk) === 0) {
                throw new Exception('Gagal mengurangi stok produk.');
            }
            mysqli_stmt_close($stmt_stk);

            if ($metode === 'Potong Simpanan Sukarela') {
                $kode_tarik = 'TRX-SS-' . date('ymdHis') . '-' . rand(10, 99);
                $jenis_ss   = 3;
                $mutasi     = 'tarik';
                $ket_tarik  = "Potong Simpanan Sukarela nota $nota";

                $stmt_ss_ins = mysqli_prepare(
                    $conn,
                    "INSERT INTO transaksi_simpanan (kode_transaksi, id_anggota, id_jenis_simpanan, id_pengurus, jenis_mutasi, nominal, keterangan)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                if (!$stmt_ss_ins) {
                    throw new Exception('Prepare mutasi SS gagal: ' . mysqli_error($conn));
                }
                mysqli_stmt_bind_param($stmt_ss_ins, 'siiisss', $kode_tarik, $id_ang, $jenis_ss, $id_pgr, $mutasi, $total_str, $ket_tarik);
                if (!mysqli_stmt_execute($stmt_ss_ins)) {
                    throw new Exception('Gagal mencatat mutasi tarik SS: ' . mysqli_stmt_error($stmt_ss_ins));
                }
                mysqli_stmt_close($stmt_ss_ins);
            }

            mysqli_commit($conn);
            header("Location: index.php?page=sembako&ok=1");
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $flash_error = $e->getMessage();
        }
    }

    if (isset($_GET['ok'])) {
        $flash_ok = 'Transaksi sembako berhasil diproses secara atomik.';
    }

    $anggota_list = mysqli_query($conn, "SELECT id_anggota, nomor_anggota, nama_lengkap FROM anggota_desa WHERE status_anggota='aktif'");
    $produk_list  = mysqli_query($conn, "SELECT * FROM unit_usaha_sembako ORDER BY kode_barang ASC");
    $produk_drop  = mysqli_query($conn, "SELECT * FROM unit_usaha_sembako WHERE stok > 0");
    $nota_list    = mysqli_query($conn, "SELECT t.*, a.nama_lengkap, p.nama_pengurus FROM transaksi_sembako t INNER JOIN anggota_desa a ON t.id_anggota = a.id_anggota INNER JOIN pengurus p ON t.id_pengurus = p.id_pengurus ORDER BY t.tanggal_belanja DESC");
}

elseif ($page === 'pengurus') {
    if (isset($_GET['toggle'])) {
        $id = (int)$_GET['toggle'];
        mysqli_query($conn, "UPDATE pengurus SET status_aktif = IF(status_aktif=1, 0, 1) WHERE id_pengurus = $id");
        header("Location: index.php?page=pengurus");
        exit;
    }
    $pengurus = mysqli_query($conn, "SELECT * FROM pengurus ORDER BY id_pengurus ASC");
}

else {
    // DEFAULT: DASHBOARD & DQL
    $page = 'dashboard';

    $total_anggota       = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM anggota_desa WHERE status_anggota = 'aktif'"))['total'] ?? 0;
    $total_semua_anggota = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS total FROM anggota_desa"))['total'] ?? 0;
    $total_simpanan      = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(CASE WHEN jenis_mutasi='setor' THEN nominal ELSE -nominal END) AS total FROM transaksi_simpanan"))['total'] ?? 0;
    $total_piutang       = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(sisa_tagihan) AS total FROM pengajuan_pinjaman WHERE status_pinjaman = 'aktif'"))['total'] ?? 0;
    $total_omzet         = mysqli_fetch_assoc(mysqli_query($conn, "SELECT SUM(total_belanja) AS total FROM transaksi_sembako"))['total'] ?? 0;

    $rata_pinjaman = mysqli_fetch_assoc(mysqli_query($conn, "SELECT AVG(jumlah_pinjaman) AS rata FROM pengajuan_pinjaman WHERE status_pinjaman = 'aktif'"))['rata'] ?? 0;
    $q_dql1 = mysqli_query($conn, "
        SELECT a.nomor_anggota, a.nama_lengkap, a.dusun, a.rw, pp.jumlah_pinjaman, pp.sisa_tagihan
        FROM pengajuan_pinjaman pp
        INNER JOIN anggota_desa a ON pp.id_anggota = a.id_anggota
        WHERE pp.status_pinjaman = 'aktif'
          AND pp.jumlah_pinjaman > (SELECT AVG(jumlah_pinjaman) FROM pengajuan_pinjaman WHERE status_pinjaman = 'aktif')
        ORDER BY pp.jumlah_pinjaman DESC
    ");

    $min_having = isset($_GET['having']) && is_numeric($_GET['having']) ? (float)$_GET['having'] : 400000;
    $t0 = microtime(true);
    $stmt_dql2 = mysqli_prepare($conn, "
        SELECT a.dusun, a.rw, a.rt,
               COUNT(DISTINCT a.id_anggota) AS jml_penabung,
               SUM(CASE WHEN ts.jenis_mutasi='setor' THEN ts.nominal ELSE -ts.nominal END) AS total_simpanan
        FROM transaksi_simpanan ts
        INNER JOIN anggota_desa a ON ts.id_anggota = a.id_anggota
        GROUP BY a.dusun, a.rw, a.rt
        HAVING total_simpanan >= ?
        ORDER BY total_simpanan DESC
    ");
    mysqli_stmt_bind_param($stmt_dql2, 'd', $min_having);
    mysqli_stmt_execute($stmt_dql2);
    $q_dql2  = mysqli_stmt_get_result($stmt_dql2);
    $exec_ms = number_format((microtime(true) - $t0) * 1000, 2, ',', '.');

    $q_plafon = mysqli_query($conn, "
        SELECT a.nomor_anggota, a.nama_lengkap, a.dusun,
               COUNT(ts.id_transaksi_simpanan) AS jumlah_transaksi,
               SUM(CASE WHEN ts.jenis_mutasi = 'setor' THEN ts.nominal ELSE -ts.nominal END) AS total_saldo_pokok_wajib,
               SUM(CASE WHEN ts.jenis_mutasi = 'setor' THEN ts.nominal ELSE -ts.nominal END) * 3 AS plafon_maksimal_pinjaman
        FROM anggota_desa a
        INNER JOIN transaksi_simpanan ts ON a.id_anggota = ts.id_anggota
        INNER JOIN jenis_simpanan js ON ts.id_jenis_simpanan = js.id_jenis_simpanan
        WHERE js.kode_jenis IN ('SP', 'SW')
        GROUP BY a.id_anggota, a.nomor_anggota, a.nama_lengkap, a.dusun
        HAVING total_saldo_pokok_wajib >= 300000.00
        ORDER BY total_saldo_pokok_wajib DESC
    ");

    $q_left_join = mysqli_query($conn, "
        SELECT a.nomor_anggota, a.nama_lengkap, a.dusun,
               COALESCE(pp.nomor_pinjaman, '-') AS nomor_pinjaman,
               COALESCE(pp.jumlah_pinjaman, 0) AS jumlah_pinjaman,
               COALESCE(pp.status_pinjaman, 'Belum Meminjam') AS status_pinjaman
        FROM anggota_desa a
        LEFT JOIN pengajuan_pinjaman pp ON a.id_anggota = pp.id_anggota
        ORDER BY a.nomor_anggota ASC
    ");

    $q_dql3 = mysqli_query($conn, "
        SELECT u.kode_barang, u.nama_barang,
               COALESCE(SUM(d.qty), 0) AS terjual,
               COALESCE(SUM(d.subtotal), 0) AS omzet
        FROM detail_transaksi_sembako d
        RIGHT JOIN unit_usaha_sembako u ON d.id_produk = u.id_produk
        GROUP BY u.id_produk, u.kode_barang, u.nama_barang
        ORDER BY terjual DESC, u.nama_barang ASC
    ");

    $q_dql4     = mysqli_query($conn, "SELECT nama_barang, harga_anggota FROM unit_usaha_sembako WHERE harga_anggota > (SELECT AVG(harga_anggota) FROM unit_usaha_sembako) ORDER BY harga_anggota DESC");
    $q_max_nota = mysqli_query($conn, "SELECT tsb.nomor_nota, a.nama_lengkap AS pembeli, tsb.tanggal_belanja, tsb.total_belanja, tsb.metode_pembayaran FROM transaksi_sembako tsb INNER JOIN anggota_desa a ON tsb.id_anggota = a.id_anggota WHERE tsb.total_belanja = (SELECT MAX(total_belanja) FROM transaksi_sembako)");

    $q_dql5          = mysqli_query($conn, "SELECT nomor_anggota, nama_lengkap, dusun FROM anggota_desa WHERE id_anggota IN (SELECT DISTINCT id_anggota FROM pengajuan_pinjaman WHERE status_pinjaman = 'aktif') ORDER BY nama_lengkap ASC");
    $q_in_sukarela   = mysqli_query($conn, "SELECT nomor_anggota, nama_lengkap, dusun, no_hp FROM anggota_desa WHERE id_anggota IN (SELECT DISTINCT id_anggota FROM transaksi_sembako WHERE metode_pembayaran = 'Potong Simpanan Sukarela')");
    $q_not_in_produk = mysqli_query($conn, "SELECT kode_barang, nama_barang, kategori, harga_anggota, stok FROM unit_usaha_sembako WHERE id_produk NOT IN (SELECT DISTINCT id_produk FROM detail_transaksi_sembako)");

    $q_inner4 = mysqli_query($conn, "
        SELECT ts.kode_transaksi, ts.tanggal_transaksi, a.nomor_anggota, a.nama_lengkap AS nama_anggota,
               js.nama_simpanan, ts.jenis_mutasi, ts.nominal, p.nama_pengurus AS dicatat_oleh
        FROM transaksi_simpanan ts
        INNER JOIN anggota_desa a ON ts.id_anggota = a.id_anggota
        INNER JOIN jenis_simpanan js ON ts.id_jenis_simpanan = js.id_jenis_simpanan
        INNER JOIN pengurus p ON ts.id_pengurus = p.id_pengurus
        ORDER BY ts.tanggal_transaksi DESC
    ");
}

$titles = [
    'dashboard' => 'KDMP Portal — Sistem Informasi Koperasi Desa Merah Putih',
    'anggota'   => 'Data Anggota Desa — KDMP',
    'simpanan'  => 'Mutasi Simpanan — KDMP',
    'pinjaman'  => 'Pinjaman & Angsuran — KDMP',
    'sembako'   => 'Unit Usaha Sembako — KDMP',
    'pengurus'  => 'Struktur Pengurus — KDMP',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $titles[$page] ?? 'KDMP Portal'; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <?php if ($page === 'dashboard') : ?>
        <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <?php endif; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --sidebar-width: 265px; --crimson: #c81e1e; --crimson-dark: #9b1c1c; --slate-dark: #0f172a; }
        body { font-family: 'Inter', sans-serif; background-color: #f8fafc; color: #0f172a; }
        .sidebar { width: var(--sidebar-width); height: 100vh; position: fixed; top: 0; left: 0; background: var(--slate-dark); color: #e2e8f0; display: flex; flex-direction: column; z-index: 1000; border-right: 1px solid #1e293b; }
        .sidebar-brand { padding: 22px 20px; border-bottom: 1px solid #1e293b; display: flex; align-items: center; gap: 12px; }
        .emblem-mp { width: 40px; height: 40px; border-radius: 10px; background: linear-gradient(180deg, #ef4444 50%, #ffffff 50%); border: 2px solid #fbbf24; flex-shrink: 0; }
        .sidebar-menu { padding: 16px 12px; flex-grow: 1; overflow-y: auto; }
        .menu-heading { font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.08em; color: #64748b; font-weight: 700; padding: 8px 12px 4px; }
        .sidebar-link { display: flex; align-items: center; gap: 11px; padding: 10px 14px; color: #cbd5e1; text-decoration: none; border-radius: 10px; font-size: 0.87rem; font-weight: 500; margin-bottom: 4px; transition: all 0.18s ease; }
        .sidebar-link:hover { background: #1e293b; color: #ffffff; }
        .sidebar-link.active { background: linear-gradient(90deg, var(--crimson), var(--crimson-dark)); color: #ffffff; font-weight: 600; box-shadow: 0 4px 12px rgba(200, 30, 30, 0.35); }
        .sidebar-footer { padding: 16px; border-top: 1px solid #1e293b; font-size: 0.78rem; }
        .main-wrapper { margin-left: var(--sidebar-width); padding: 24px 32px; }
        .hero-card { background: linear-gradient(135deg, #991b1b 0%, #dc2626 60%, #b91c1c 100%); color: #ffffff; border-radius: 18px; padding: 26px; position: relative; overflow: hidden; box-shadow: 0 10px 25px rgba(185, 28, 28, 0.2); }
        .metric-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 20px; transition: transform 0.15s ease; }
        .metric-card:hover { transform: translateY(-2px); border-color: #cbd5e1; }
        .panel-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 22px; }
        .nav-pills-custom .nav-link { color: #475569; font-weight: 600; font-size: 0.85rem; border-radius: 10px; padding: 9px 16px; border: 1px solid #e2e8f0; background: #ffffff; margin-right: 8px; margin-bottom: 8px; }
        .nav-pills-custom .nav-link.active { background: #0f172a; color: #ffffff; border-color: #0f172a; }
        .table-custom thead th { background: #f1f5f9; color: #334155; font-size: 0.74rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.03em; }
        @media (max-width: 991px) { .sidebar { width: 100%; height: auto; position: relative; } .main-wrapper { margin-left: 0; padding: 16px; } }
    </style>
</head>
<body>

<aside class="sidebar">
    <div class="sidebar-brand">
        <span class="emblem-mp"></span>
        <div class="fw-bold text-white" style="font-size:0.95rem; line-height:1.2;">KOPERASI DESA<br><span class="text-danger">MERAH PUTIH</span></div>
    </div>

    <div class="sidebar-menu">
        <div class="menu-heading">Analitik &amp; Laporan</div>
        <a href="index.php?page=dashboard" class="sidebar-link <?= $page === 'dashboard' ? 'active' : ''; ?>"><i class="bi bi-grid-1x2-fill"></i> Dashboard &amp; DQL</a>

        <div class="menu-heading mt-3">Operasional Koperasi</div>
        <a href="index.php?page=anggota" class="sidebar-link <?= $page === 'anggota' ? 'active' : ''; ?>"><i class="bi bi-person-vcard-fill"></i> Data Anggota Desa</a>
        <a href="index.php?page=simpanan" class="sidebar-link <?= $page === 'simpanan' ? 'active' : ''; ?>"><i class="bi bi-wallet2"></i> Mutasi Simpanan</a>
        <a href="index.php?page=pinjaman" class="sidebar-link <?= $page === 'pinjaman' ? 'active' : ''; ?>"><i class="bi bi-bank2"></i> Pinjaman &amp; Angsuran</a>
        <a href="index.php?page=sembako" class="sidebar-link <?= $page === 'sembako' ? 'active' : ''; ?>"><i class="bi bi-cart4"></i> Unit Usaha Sembako</a>

        <div class="menu-heading mt-3">Administrasi</div>
        <a href="index.php?page=pengurus" class="sidebar-link <?= $page === 'pengurus' ? 'active' : ''; ?>"><i class="bi bi-shield-lock-fill"></i> Struktur Pengurus</a>
    </div>

    <div class="sidebar-footer">
        <div class="d-flex align-items-center gap-2 text-success fw-semibold mb-1">
            <i class="bi bi-hdd-network-fill"></i> MySQL: kopdes Aktif
        </div>
        <?php if ($exec_ms !== null) : ?>
            <div class="text-secondary mb-2">Eksekusi DQL: <?= $exec_ms; ?> ms</div>
        <?php endif; ?>
        <?php if (!empty($_SESSION['nama_pengurus'])) : ?>
            <div class="text-white-50 mb-2"><?= htmlspecialchars($_SESSION['nama_pengurus'], ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
        <a href="index.php?page=logout" class="btn btn-outline-light btn-sm w-100">Logout</a>
    </div>
</aside>

<div class="main-wrapper">

    <?php if ($page === 'dashboard') : ?>
        <!-- ==================== HALAMAN DASHBOARD & DQL ==================== -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
            <div>
                <h4 class="fw-bold mb-0">Pusat Kendali &amp; Analisis Basis Data</h4>
                <small class="text-muted">Sistem Informasi Simpan Pinjam dan Unit Usaha Sembako Desa</small>
            </div>
            <span class="badge bg-white text-dark border px-3 py-2 rounded-pill shadow-sm">
                <i class="bi bi-calendar3 text-danger me-1"></i> Periode Operasional 2026
            </span>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-lg-5">
                <div class="hero-card h-100 d-flex flex-column justify-content-between">
                    <div>
                        <span class="badge bg-warning text-dark fw-bold mb-2">MANDIRI &bull; GOTONG ROYONG</span>
                        <h4 class="fw-bold mb-2">Total Likuiditas Simpanan Anggota</h4>
                        <h2 class="fw-extrabold mb-2" style="font-size:2.1rem;">Rp <?= number_format($total_simpanan, 0, ',', '.'); ?></h2>
                        <p class="text-white-50 small mb-0">Akumulasi bersih dari Simpanan Pokok, Simpanan Wajib, dan Simpanan Sukarela seluruh warga aktif.</p>
                    </div>
                    <div class="mt-4 pt-3 border-top border-white border-opacity-25 d-flex justify-content-between small">
                        <span>Rasio Keanggotaan Aktif:</span>
                        <strong><?= $total_anggota; ?> dari <?= $total_semua_anggota; ?> Warga</strong>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="row g-3 h-100">
                    <div class="col-sm-6">
                        <div class="metric-card h-100">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="text-muted small fw-bold">WARGA AKTIF</span>
                                <span class="badge bg-danger-subtle text-danger rounded-pill"><i class="bi bi-people-fill"></i></span>
                            </div>
                            <h3 class="fw-bold mb-1"><?= $total_anggota; ?> <small class="fs-6 fw-normal text-muted">Anggota</small></h3>
                            <div class="progress mt-2" style="height:5px;">
                                <div class="progress-bar bg-danger" style="width: <?= $total_semua_anggota > 0 ? round(($total_anggota/$total_semua_anggota)*100) : 0; ?>%"></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="metric-card h-100">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="text-muted small fw-bold">PIUTANG BERJALAN</span>
                                <span class="badge bg-warning-subtle text-warning-emphasis rounded-pill"><i class="bi bi-cash-stack"></i></span>
                            </div>
                            <h3 class="fw-bold mb-1 text-warning-emphasis">Rp <?= number_format($total_piutang, 0, ',', '.'); ?></h3>
                            <small class="text-muted">Sisa pokok &amp; bunga pinjaman aktif</small>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="metric-card h-100">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="text-muted small fw-bold">OMZET UNIT SEMBAKO</span>
                                <span class="badge bg-success-subtle text-success rounded-pill"><i class="bi bi-shop-window"></i></span>
                            </div>
                            <h3 class="fw-bold mb-1 text-success">Rp <?= number_format($total_omzet, 0, ',', '.'); ?></h3>
                            <small class="text-muted">Total penjualan barang kebutuhan desa</small>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="metric-card h-100">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="text-muted small fw-bold">RATA-RATA PINJAMAN</span>
                                <span class="badge bg-primary-subtle text-primary rounded-pill"><i class="bi bi-calculator"></i></span>
                            </div>
                            <h3 class="fw-bold mb-1 text-primary">Rp <?= number_format($rata_pinjaman, 0, ',', '.'); ?></h3>
                            <small class="text-muted">Acuan Subquery AVG pinjaman aktif</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="alert bg-white border rounded-4 p-3 mb-4 d-flex flex-wrap justify-content-around gap-3 shadow-sm" style="font-size:0.83rem;">
            <div><i class="bi bi-check-circle-fill text-danger me-1"></i> <strong>Syarat Anggota:</strong> Wajib status <em>Aktif</em></div>
            <div><i class="bi bi-check-circle-fill text-danger me-1"></i> <strong>Plafon Pinjaman:</strong> Maksimal <em>3x Simpanan Pokok + Wajib</em></div>
            <div><i class="bi bi-check-circle-fill text-danger me-1"></i> <strong>Pelunasan:</strong> Angsuran bertahap otomatis potong tagihan</div>
        </div>

        <ul class="nav nav-pills nav-pills-custom mb-3" id="dqlTab" role="tablist">
            <li class="nav-item">
                <button class="nav-link active" data-bs-toggle="pill" data-bs-target="#tab-wajib" type="button">
                    <i class="bi bi-star-fill text-warning me-1"></i> 1. DQL Wajib Studi Kasus (AVG &amp; HAVING)
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-join" type="button">
                    <i class="bi bi-diagram-3-fill me-1"></i> 2. Multi-Table JOIN (INNER, LEFT, RIGHT)
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-subquery" type="button">
                    <i class="bi bi-layers-fill me-1"></i> 3. Subquery Lanjutan (MAX, IN, NOT IN)
                </button>
            </li>
        </ul>

        <div class="tab-content">
            <div class="tab-pane fade show active" id="tab-wajib">
                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="panel-card h-100">
                            <span class="badge bg-danger mb-2">DQL WAJIB #1 &bull; SINGLE-ROW SUBQUERY (AVG)</span>
                            <h6 class="fw-bold">Pinjaman Aktif di Atas Rata-Rata (Rp <?= number_format($rata_pinjaman, 0, ',', '.'); ?>)</h6>
                            <div class="table-responsive mt-3">
                                <table class="table table-custom table-hover">
                                    <thead><tr><th>No. Anggota</th><th>Nama</th><th>Wilayah</th><th>Pinjaman</th><th>Sisa</th></tr></thead>
                                    <tbody>
                                        <?php while($r1 = mysqli_fetch_assoc($q_dql1)): ?>
                                        <tr>
                                            <td class="fw-bold text-danger"><?= htmlspecialchars($r1['nomor_anggota'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?= htmlspecialchars($r1['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="small text-muted"><?= htmlspecialchars($r1['dusun'].' / '.$r1['rw'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="fw-bold">Rp <?= number_format($r1['jumlah_pinjaman'],0,',','.'); ?></td>
                                            <td class="text-warning-emphasis fw-semibold">Rp <?= number_format($r1['sisa_tagihan'],0,',','.'); ?></td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="panel-card h-100">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <div>
                                    <span class="badge bg-danger mb-1">DQL WAJIB #2 &bull; GROUP BY &amp; HAVING</span>
                                    <h6 class="fw-bold mb-0">Rekap Simpanan per Dusun / RW / RT</h6>
                                </div>
                                <form method="GET" class="d-flex gap-1">
                                    <input type="hidden" name="page" value="dashboard">
                                    <input type="number" name="having" value="<?= $min_having; ?>" class="form-control form-control-sm" style="width:105px;">
                                    <button type="submit" class="btn btn-dark btn-sm">Filter</button>
                                </form>
                            </div>
                            <div class="table-responsive mt-3">
                                <table class="table table-custom table-hover">
                                    <thead><tr><th>Dusun</th><th>RW / RT</th><th>Penabung</th><th>Total Simpanan</th></tr></thead>
                                    <tbody>
                                        <?php while($r2 = mysqli_fetch_assoc($q_dql2)): ?>
                                        <tr>
                                            <td class="fw-semibold"><?= htmlspecialchars($r2['dusun'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?= htmlspecialchars($r2['rw'].' / '.$r2['rt'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?= $r2['jml_penabung']; ?> Orang</td>
                                            <td class="fw-bold text-success">Rp <?= number_format($r2['total_simpanan'],0,',','.'); ?></td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="panel-card">
                            <span class="badge bg-dark mb-2">DQL #3 &bull; GROUP BY + HAVING PLAFON 3X SIMPANAN POKOK &amp; WAJIB (&ge; Rp 300.000)</span>
                            <div class="table-responsive">
                                <table class="table table-custom table-hover">
                                    <thead><tr><th>No. Anggota</th><th>Nama Anggota</th><th>Dusun</th><th>Frekuensi Setor</th><th>Saldo Pokok + Wajib</th><th>Plafon Pinjaman (3x)</th></tr></thead>
                                    <tbody>
                                        <?php while($rp = mysqli_fetch_assoc($q_plafon)): ?>
                                        <tr>
                                            <td class="fw-bold text-danger"><?= htmlspecialchars($rp['nomor_anggota'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="fw-semibold"><?= htmlspecialchars($rp['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?= htmlspecialchars($rp['dusun'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?= $rp['jumlah_transaksi']; ?>x Transaksi</td>
                                            <td>Rp <?= number_format($rp['total_saldo_pokok_wajib'],0,',','.'); ?></td>
                                            <td class="fw-bold text-primary">Rp <?= number_format($rp['plafon_maksimal_pinjaman'],0,',','.'); ?></td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="tab-join">
                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="panel-card h-100">
                            <h6 class="fw-bold mb-3">DQL #4: LEFT JOIN — Seluruh Anggota &amp; Status Pinjamannya</h6>
                            <div class="table-responsive" style="max-height:330px;">
                                <table class="table table-custom table-sm">
                                    <thead><tr><th>Anggota</th><th>No. Pinjaman</th><th>Nominal</th><th>Status</th></tr></thead>
                                    <tbody>
                                        <?php while($rl = mysqli_fetch_assoc($q_left_join)): ?>
                                        <tr>
                                            <td><strong><?= htmlspecialchars($rl['nomor_anggota'], ENT_QUOTES, 'UTF-8'); ?></strong> - <?= htmlspecialchars($rl['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?= htmlspecialchars($rl['nomor_pinjaman'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td>Rp <?= number_format($rl['jumlah_pinjaman'],0,',','.'); ?></td>
                                            <td><span class="badge bg-secondary"><?= htmlspecialchars($rl['status_pinjaman'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="panel-card h-100">
                            <h6 class="fw-bold mb-3">DQL #5: RIGHT JOIN — Seluruh Produk Sembako &amp; Penjualannya</h6>
                            <div class="table-responsive" style="max-height:330px;">
                                <table class="table table-custom table-sm">
                                    <thead><tr><th>Kode</th><th>Nama Produk</th><th>Terjual</th><th>Omzet</th></tr></thead>
                                    <tbody>
                                        <?php while($r3 = mysqli_fetch_assoc($q_dql3)): ?>
                                        <tr>
                                            <td class="fw-bold text-danger"><?= htmlspecialchars($r3['kode_barang'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?= htmlspecialchars($r3['nama_barang'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?= $r3['terjual']; ?></td>
                                            <td class="fw-bold">Rp <?= number_format($r3['omzet'],0,',','.'); ?></td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="panel-card">
                            <h6 class="fw-bold mb-3">DQL #12: INNER JOIN (4 Tabel) — Buku Mutasi Simpanan &amp; Petugas</h6>
                            <div class="table-responsive">
                                <table id="tabelInner" class="table table-custom table-hover w-100">
                                    <thead><tr><th>Kode</th><th>Tanggal</th><th>Anggota</th><th>Jenis</th><th>Mutasi</th><th>Nominal</th><th>Petugas</th></tr></thead>
                                    <tbody>
                                        <?php while($ri = mysqli_fetch_assoc($q_inner4)): ?>
                                        <tr>
                                            <td class="fw-bold text-danger"><?= htmlspecialchars($ri['kode_transaksi'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?= htmlspecialchars($ri['tanggal_transaksi'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?= htmlspecialchars($ri['nomor_anggota'].' - '.$ri['nama_anggota'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?= htmlspecialchars($ri['nama_simpanan'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><span class="badge <?= $ri['jenis_mutasi']=='setor'?'bg-success':'bg-warning text-dark'; ?>"><?= strtoupper(htmlspecialchars($ri['jenis_mutasi'], ENT_QUOTES, 'UTF-8')); ?></span></td>
                                            <td class="fw-bold">Rp <?= number_format($ri['nominal'],0,',','.'); ?></td>
                                            <td><?= htmlspecialchars($ri['dicatat_oleh'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="tab-subquery">
                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="panel-card h-100">
                            <h6 class="fw-bold mb-3">DQL #6 &amp; #7: Single-Row Subquery (Harga &gt; Rata-rata &amp; MAX Nota)</h6>
                            <?php while($rm = mysqli_fetch_assoc($q_max_nota)): ?>
                            <div class="alert alert-danger py-2 px-3 mb-3">
                                <strong>Nota Belanja Tertinggi (MAX):</strong> <?= htmlspecialchars($rm['nomor_nota'], ENT_QUOTES, 'UTF-8'); ?> &mdash; <?= htmlspecialchars($rm['pembeli'], ENT_QUOTES, 'UTF-8'); ?> (<strong>Rp <?= number_format($rm['total_belanja'],0,',','.'); ?></strong>)
                            </div>
                            <?php endwhile; ?>
                            <table class="table table-custom table-sm">
                                <thead><tr><th>Produk Harga di Atas Rata-Rata</th><th class="text-end">Harga</th></tr></thead>
                                <tbody>
                                    <?php while($r4 = mysqli_fetch_assoc($q_dql4)): ?>
                                    <tr><td><?= htmlspecialchars($r4['nama_barang'], ENT_QUOTES, 'UTF-8'); ?></td><td class="text-end fw-bold">Rp <?= number_format($r4['harga_anggota'],0,',','.'); ?></td></tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="panel-card h-100">
                            <h6 class="fw-bold mb-2">DQL #10: Subquery (IN) — Belanja Potong Simpanan Sukarela</h6>
                            <ul class="list-group list-group-flush mb-3 small">
                                <?php while($rs = mysqli_fetch_assoc($q_in_sukarela)): ?>
                                <li class="list-group-item px-0 d-flex justify-content-between">
                                    <span><strong><?= htmlspecialchars($rs['nomor_anggota'], ENT_QUOTES, 'UTF-8'); ?></strong> &mdash; <?= htmlspecialchars($rs['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="text-muted"><?= htmlspecialchars($rs['dusun'], ENT_QUOTES, 'UTF-8'); ?></span>
                                </li>
                                <?php endwhile; ?>
                            </ul>

                            <h6 class="fw-bold mb-2">DQL #11: Subquery (NOT IN) — Produk Belum Pernah Terjual</h6>
                            <ul class="list-group list-group-flush small">
                                <?php while($rn = mysqli_fetch_assoc($q_not_in_produk)): ?>
                                <li class="list-group-item px-0 d-flex justify-content-between">
                                    <span><strong><?= htmlspecialchars($rn['kode_barang'], ENT_QUOTES, 'UTF-8'); ?></strong> &mdash; <?= htmlspecialchars($rn['nama_barang'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="badge bg-warning text-dark">Stok: <?= $rn['stok']; ?></span>
                                </li>
                                <?php endwhile; ?>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    <?php elseif ($page === 'anggota') : ?>
        <!-- ==================== HALAMAN ANGGOTA ==================== -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h4 class="fw-bold mb-0">Manajemen Keanggotaan Desa</h4>
                <small class="text-muted">Pendaftaran warga baru, verifikasi domisili, dan status keaktifan anggota</small>
            </div>
        </div>

        <div class="panel-card mb-4">
            <h6 class="fw-bold text-danger mb-3"><i class="bi bi-person-plus-fill me-1"></i> Registrasi Anggota Baru</h6>
            <form method="POST" action="index.php?page=anggota" class="row g-2">
                <div class="col-md-2"><input type="text" name="nomor_anggota" class="form-control form-control-sm" placeholder="No. Anggota (KDMP-113)" required></div>
                <div class="col-md-2"><input type="text" name="nik" class="form-control form-control-sm" placeholder="NIK (16 Digit)" maxlength="16" required></div>
                <div class="col-md-2"><input type="text" name="nama_lengkap" class="form-control form-control-sm" placeholder="Nama Lengkap" required></div>
                <div class="col-md-1">
                    <select name="jenis_kelamin" class="form-select form-select-sm">
                        <option value="L">L</option>
                        <option value="P">P</option>
                    </select>
                </div>
                <div class="col-md-2"><input type="text" name="dusun" class="form-control form-control-sm" placeholder="Dusun" required></div>
                <div class="col-md-1"><input type="text" name="rw" class="form-control form-control-sm" placeholder="RW 01" required></div>
                <div class="col-md-1"><input type="text" name="rt" class="form-control form-control-sm" placeholder="RT 01" required></div>
                <div class="col-md-1"><button type="submit" name="tambah" class="btn btn-danger btn-sm w-100 fw-semibold">Simpan</button></div>
                <div class="col-md-3 mt-2"><input type="text" name="no_hp" class="form-control form-control-sm" placeholder="Nomor HP / WhatsApp"></div>
            </form>
        </div>

        <div class="panel-card">
            <h6 class="fw-bold mb-3">Database Warga Terdaftar</h6>
            <div class="table-responsive">
                <table class="table table-custom table-hover align-middle" style="font-size:0.85rem;">
                    <thead>
                        <tr>
                            <th>No. Anggota</th>
                            <th>NIK</th>
                            <th>Nama Lengkap</th>
                            <th>L/P</th>
                            <th>Wilayah (Dusun/RW/RT)</th>
                            <th>No. HP</th>
                            <th>Tgl Daftar</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($r = mysqli_fetch_assoc($data_anggota)) : ?>
                        <tr>
                            <td class="fw-bold text-danger"><?= $r['nomor_anggota']; ?></td>
                            <td><?= $r['nik']; ?></td>
                            <td class="fw-semibold"><?= $r['nama_lengkap']; ?></td>
                            <td><?= $r['jenis_kelamin']; ?></td>
                            <td><?= $r['dusun'] . ' / ' . $r['rw'] . ' / ' . $r['rt']; ?></td>
                            <td><?= $r['no_hp']; ?></td>
                            <td><?= $r['tanggal_daftar']; ?></td>
                            <td>
                                <span class="badge <?= $r['status_anggota']=='aktif' ? 'bg-success' : 'bg-secondary'; ?>">
                                    <?= strtoupper($r['status_anggota']); ?>
                                </span>
                            </td>
                            <td>
                                <a href="index.php?page=anggota&toggle=<?= $r['id_anggota']; ?>" class="btn btn-outline-dark btn-sm py-0 px-2">Status</a>
                                <a href="index.php?page=anggota&hapus=<?= $r['id_anggota']; ?>" onclick="return confirm('Hapus anggota ini?')" class="btn btn-outline-danger btn-sm py-0 px-2">Hapus</a>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php elseif ($page === 'simpanan') : ?>
        <!-- ==================== HALAMAN SIMPANAN ==================== -->
        <div class="mb-4">
            <h4 class="fw-bold mb-0">Pengelolaan Simpanan Anggota</h4>
            <small class="text-muted">Pencatatan setoran dan penarikan Simpanan Pokok, Wajib, serta Sukarela</small>
        </div>

        <div class="panel-card mb-4">
            <h6 class="fw-bold text-danger mb-3"><i class="bi bi-plus-circle-fill me-1"></i> Input Transaksi Simpanan Baru</h6>
            <form method="POST" action="index.php?page=simpanan" class="row g-2">
                <div class="col-md-2"><input type="text" name="kode_transaksi" class="form-control form-control-sm" value="TRX-S<?= rand(18,99); ?>" required></div>
                <div class="col-md-2">
                    <select name="id_anggota" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Anggota --</option>
                        <?php while($a = mysqli_fetch_assoc($anggota_list)) echo "<option value='{$a['id_anggota']}'>{$a['nomor_anggota']} - {$a['nama_lengkap']}</option>"; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="id_jenis_simpanan" class="form-select form-select-sm" required>
                        <?php while($j = mysqli_fetch_assoc($jenis_list)) echo "<option value='{$j['id_jenis_simpanan']}'>{$j['nama_simpanan']}</option>"; ?>
                    </select>
                </div>
                <div class="col-md-1">
                    <select name="jenis_mutasi" class="form-select form-select-sm">
                        <option value="setor">Setor</option>
                        <option value="tarik">Tarik</option>
                    </select>
                </div>
                <div class="col-md-2"><input type="number" name="nominal" class="form-control form-control-sm" placeholder="Nominal (Rp)" required></div>
                <div class="col-md-2">
                    <select name="id_pengurus" class="form-select form-select-sm" required>
                        <?php while($p = mysqli_fetch_assoc($pengurus_list)) echo "<option value='{$p['id_pengurus']}'>Petugas: {$p['nama_pengurus']}</option>"; ?>
                    </select>
                </div>
                <div class="col-md-1"><button type="submit" name="catat" class="btn btn-danger btn-sm w-100 fw-semibold">Catat</button></div>
                <div class="col-md-4 mt-2"><input type="text" name="keterangan" class="form-control form-control-sm" placeholder="Keterangan mutasi..."></div>
            </form>
        </div>

        <div class="panel-card">
            <h6 class="fw-bold mb-3">Buku Mutasi Simpanan (Relasi 4 Tabel)</h6>
            <div class="table-responsive">
                <table class="table table-custom table-hover align-middle" style="font-size:0.85rem;">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Tanggal</th>
                            <th>Anggota</th>
                            <th>Jenis Simpanan</th>
                            <th>Mutasi</th>
                            <th>Nominal</th>
                            <th>Petugas</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($r = mysqli_fetch_assoc($mutasi_list)) : ?>
                        <tr>
                            <td class="fw-bold text-danger"><?= $r['kode_transaksi']; ?></td>
                            <td><?= $r['tanggal_transaksi']; ?></td>
                            <td><strong><?= $r['nomor_anggota']; ?></strong> &mdash; <?= $r['nama_lengkap']; ?></td>
                            <td><?= $r['nama_simpanan']; ?></td>
                            <td>
                                <span class="badge <?= $r['jenis_mutasi']=='setor' ? 'bg-success' : 'bg-warning text-dark'; ?>">
                                    <?= strtoupper($r['jenis_mutasi']); ?>
                                </span>
                            </td>
                            <td class="fw-bold">Rp <?= number_format($r['nominal'], 0, ',', '.'); ?></td>
                            <td><?= $r['nama_pengurus']; ?></td>
                            <td class="text-muted"><?= $r['keterangan']; ?></td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php elseif ($page === 'pinjaman') : ?>
        <!-- ==================== HALAMAN PINJAMAN & ANGSURAN ==================== -->
        <div class="mb-4">
            <h4 class="fw-bold mb-0">Pinjaman &amp; Angsuran Bertahap</h4>
            <small class="text-muted">Verifikasi pengajuan berbasis plafon 3x simpanan dan pemotongan sisa tagihan otomatis</small>
        </div>

        <?php if ($flash_error !== '') : ?>
            <div class="alert alert-danger"><?= htmlspecialchars($flash_error, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
        <?php if ($flash_ok !== '') : ?>
            <div class="alert alert-success"><?= $flash_ok; ?></div>
        <?php endif; ?>

        <div class="panel-card mb-4">
            <h6 class="fw-bold text-primary mb-3"><i class="bi bi-file-earmark-plus me-1"></i> Ajukan Pinjaman Baru (Validasi Plafon 3x SP+SW &amp; 1 Pinjaman Aktif)</h6>
            <form method="POST" action="index.php?page=pinjaman" class="row g-2">
                <div class="col-md-2"><input type="text" name="nomor_pinjaman" class="form-control form-control-sm" value="PJM-2026-<?= rand(10,99); ?>" required></div>
                <div class="col-md-3">
                    <select name="id_anggota" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Anggota Aktif --</option>
                        <?php while($aa = mysqli_fetch_assoc($anggota_aktif)) echo "<option value='{$aa['id_anggota']}'>" . htmlspecialchars($aa['nomor_anggota'].' - '.$aa['nama_lengkap'], ENT_QUOTES, 'UTF-8') . "</option>"; ?>
                    </select>
                </div>
                <div class="col-md-2"><input type="number" name="jumlah_pinjaman" class="form-control form-control-sm" placeholder="Jumlah (Rp)" min="1" required></div>
                <div class="col-md-1"><input type="number" step="0.01" name="suku_bunga_persen" class="form-control form-control-sm" value="1.20" required></div>
                <div class="col-md-1"><input type="number" name="tenor_bulan" class="form-control form-control-sm" value="6" min="1" required></div>
                <div class="col-md-2"><input type="text" name="keperluan" class="form-control form-control-sm" placeholder="Keperluan" required></div>
                <div class="col-md-1"><button type="submit" name="ajukan_pinjaman" class="btn btn-primary btn-sm w-100 fw-semibold">Ajukan</button></div>
            </form>
        </div>

        <div class="panel-card mb-4">
            <h6 class="fw-bold text-danger mb-3"><i class="bi bi-receipt me-1"></i> Input Pembayaran Angsuran</h6>
            <form method="POST" action="index.php?page=pinjaman" class="row g-2">
                <div class="col-md-2"><input type="text" name="kode_angsuran" class="form-control form-control-sm" value="ANG-2026-<?= rand(10,99); ?>" required></div>
                <div class="col-md-3">
                    <select name="id_pinjaman" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Pinjaman Aktif --</option>
                        <?php while($pa = mysqli_fetch_assoc($pinjaman_aktif)) echo "<option value='{$pa['id_pinjaman']}'>" . htmlspecialchars($pa['nomor_pinjaman'].' - '.$pa['nama_lengkap'], ENT_QUOTES, 'UTF-8') . " (Sisa: Rp " . number_format($pa['sisa_tagihan'],0,',','.') . ")</option>"; ?>
                    </select>
                </div>
                <div class="col-md-1"><input type="number" name="angsuran_ke" class="form-control form-control-sm" placeholder="Ke-" required></div>
                <div class="col-md-2"><input type="number" name="bayar_pokok" class="form-control form-control-sm" placeholder="Pokok (Rp)" required></div>
                <div class="col-md-2"><input type="number" name="bayar_bunga" class="form-control form-control-sm" placeholder="Bunga (Rp)" required></div>
                <div class="col-md-1"><input type="number" name="denda" class="form-control form-control-sm" value="0"></div>
                <div class="col-md-1"><button type="submit" name="bayar_angsuran" class="btn btn-danger btn-sm w-100 fw-semibold">Bayar</button></div>
            </form>
        </div>

        <div class="panel-card mb-4">
            <h6 class="fw-bold mb-3">Daftar Pengajuan Pinjaman Anggota</h6>
            <div class="table-responsive">
                <table class="table table-custom table-hover align-middle" style="font-size:0.84rem;">
                    <thead>
                        <tr>
                            <th>No. Pinjaman</th>
                            <th>Anggota</th>
                            <th>Plafon Maks</th>
                            <th>Pinjaman</th>
                            <th>Bunga &amp; Tenor</th>
                            <th>Total Tagihan</th>
                            <th>Sisa Tagihan</th>
                            <th>Status</th>
                            <th>Verifikasi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($p = mysqli_fetch_assoc($pinjaman)) : ?>
                        <tr>
                            <td class="fw-bold text-danger"><?= htmlspecialchars($p['nomor_pinjaman'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><strong><?= htmlspecialchars($p['nomor_anggota'], ENT_QUOTES, 'UTF-8'); ?></strong> &mdash; <?= htmlspecialchars($p['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td>Rp <?= number_format($p['batas_maksimal_pinjaman'], 0, ',', '.'); ?></td>
                            <td class="fw-semibold">Rp <?= number_format($p['jumlah_pinjaman'], 0, ',', '.'); ?></td>
                            <td><?= $p['suku_bunga_persen']; ?>% / <?= $p['tenor_bulan']; ?> bln</td>
                            <td>Rp <?= number_format($p['total_tagihan'], 0, ',', '.'); ?></td>
                            <td class="fw-bold text-warning-emphasis">Rp <?= number_format($p['sisa_tagihan'], 0, ',', '.'); ?></td>
                            <td>
                                <?php
                                $bg = 'bg-secondary';
                                if ($p['status_pinjaman']=='aktif') $bg = 'bg-primary';
                                elseif ($p['status_pinjaman']=='lunas') $bg = 'bg-success';
                                elseif ($p['status_pinjaman']=='ditolak') $bg = 'bg-danger';
                                elseif ($p['status_pinjaman']=='diajukan') $bg = 'bg-warning text-dark';
                                ?>
                                <span class="badge <?= $bg; ?>"><?= strtoupper(htmlspecialchars($p['status_pinjaman'], ENT_QUOTES, 'UTF-8')); ?></span>
                            </td>
                            <td>
                                <?php if ($p['status_pinjaman'] == 'diajukan') : ?>
                                    <a href="index.php?page=pinjaman&aksi=setujui&id=<?= $p['id_pinjaman']; ?>" class="btn btn-success btn-sm py-0 px-2">Setujui</a>
                                    <a href="index.php?page=pinjaman&aksi=tolak&id=<?= $p['id_pinjaman']; ?>" class="btn btn-danger btn-sm py-0 px-2">Tolak</a>
                                <?php else : ?>
                                    <span class="text-muted small">Selesai</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="panel-card">
            <h6 class="fw-bold mb-3">Riwayat Transaksi Angsuran</h6>
            <div class="table-responsive">
                <table class="table table-custom table-sm table-hover" style="font-size:0.84rem;">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>No. Pinjaman</th>
                            <th>Anggota</th>
                            <th>Ke-</th>
                            <th>Tanggal Bayar</th>
                            <th>Pokok</th>
                            <th>Bunga</th>
                            <th>Denda</th>
                            <th>Total Bayar</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($ag = mysqli_fetch_assoc($riwayat_angsuran)) : ?>
                        <tr>
                            <td class="fw-bold"><?= htmlspecialchars($ag['kode_angsuran'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="text-danger fw-semibold"><?= htmlspecialchars($ag['nomor_pinjaman'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?= htmlspecialchars($ag['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?= $ag['angsuran_ke']; ?></td>
                            <td><?= htmlspecialchars($ag['tanggal_bayar'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td>Rp <?= number_format($ag['bayar_pokok'], 0, ',', '.'); ?></td>
                            <td>Rp <?= number_format($ag['bayar_bunga'], 0, ',', '.'); ?></td>
                            <td>Rp <?= number_format($ag['denda'], 0, ',', '.'); ?></td>
                            <td class="fw-bold text-success">Rp <?= number_format($ag['total_bayar'], 0, ',', '.'); ?></td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php elseif ($page === 'sembako') : ?>
        <!-- ==================== HALAMAN UNIT USAHA SEMBAKO ==================== -->
        <div class="mb-4">
            <h4 class="fw-bold mb-0">Unit Usaha Sembako &amp; Kasir Desa</h4>
            <small class="text-muted">Transaksi belanja anggota, integrasi detail item (M:N), dan pengurangan stok otomatis</small>
        </div>

        <?php if ($flash_error !== '') : ?>
            <div class="alert alert-danger"><?= htmlspecialchars($flash_error, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>
        <?php if ($flash_ok !== '') : ?>
            <div class="alert alert-success"><?= htmlspecialchars($flash_ok, ENT_QUOTES, 'UTF-8'); ?></div>
        <?php endif; ?>

        <div class="panel-card mb-4">
            <h6 class="fw-bold text-danger mb-3"><i class="bi bi-cart-plus-fill me-1"></i> Kasir Penjualan Sembako</h6>
            <form method="POST" action="index.php?page=sembako" class="row g-2">
                <div class="col-md-2"><input type="text" name="nomor_nota" class="form-control form-control-sm" value="NT-2026-0<?= rand(10,99); ?>" required></div>
                <div class="col-md-3">
                    <select name="id_anggota" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Pembeli (Anggota) --</option>
                        <?php while($a = mysqli_fetch_assoc($anggota_list)) echo "<option value='{$a['id_anggota']}'>" . htmlspecialchars($a['nomor_anggota'].' - '.$a['nama_lengkap'], ENT_QUOTES, 'UTF-8') . "</option>"; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <select name="id_produk" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Produk --</option>
                        <?php while($pr = mysqli_fetch_assoc($produk_drop)) echo "<option value='{$pr['id_produk']}'>" . htmlspecialchars($pr['nama_barang'], ENT_QUOTES, 'UTF-8') . " (Rp " . number_format($pr['harga_anggota'],0,',','.') . " | Stok: {$pr['stok']})</option>"; ?>
                    </select>
                </div>
                <div class="col-md-1"><input type="number" name="qty" class="form-control form-control-sm" min="1" value="1" required></div>
                <div class="col-md-2">
                    <select name="metode_pembayaran" class="form-select form-select-sm">
                        <option value="Tunai">Tunai</option>
                        <option value="Potong Simpanan Sukarela">Potong Simpanan Sukarela</option>
                        <option value="Kredit Anggota">Kredit Anggota</option>
                    </select>
                </div>
                <div class="col-md-1"><button type="submit" name="beli" class="btn btn-danger btn-sm w-100 fw-semibold">Proses</button></div>
            </form>
        </div>

        <div class="row g-4">
            <div class="col-lg-6">
                <div class="panel-card h-100">
                    <h6 class="fw-bold mb-3">Katalog &amp; Stok Barang</h6>
                    <div class="table-responsive">
                        <table class="table table-custom table-sm table-hover align-middle" style="font-size:0.84rem;">
                            <thead><tr><th>Kode</th><th>Nama Barang</th><th>Kategori</th><th>Harga</th><th>Stok</th></tr></thead>
                            <tbody>
                                <?php while ($b = mysqli_fetch_assoc($produk_list)) : ?>
                                <tr>
                                    <td class="fw-bold text-danger"><?= htmlspecialchars($b['kode_barang'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?= htmlspecialchars($b['nama_barang'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($b['kategori'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                    <td class="fw-semibold">Rp <?= number_format($b['harga_anggota'], 0, ',', '.'); ?></td>
                                    <td><span class="badge bg-success-subtle text-success"><?= $b['stok'] . ' ' . htmlspecialchars($b['satuan'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="panel-card h-100">
                    <h6 class="fw-bold mb-3">Riwayat Nota Belanja</h6>
                    <div class="table-responsive">
                        <table class="table table-custom table-sm table-hover align-middle" style="font-size:0.84rem;">
                            <thead><tr><th>No. Nota</th><th>Tanggal</th><th>Pembeli</th><th>Metode</th><th>Total</th></tr></thead>
                            <tbody>
                                <?php while ($n = mysqli_fetch_assoc($nota_list)) : ?>
                                <tr>
                                    <td class="fw-bold text-danger"><?= htmlspecialchars($n['nomor_nota'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?= htmlspecialchars($n['tanggal_belanja'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?= htmlspecialchars($n['nama_lengkap'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?= htmlspecialchars($n['metode_pembayaran'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td class="fw-bold">Rp <?= number_format($n['total_belanja'], 0, ',', '.'); ?></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

    <?php elseif ($page === 'pengurus') : ?>
        <!-- ==================== HALAMAN STRUKTUR PENGURUS ==================== -->
        <div class="mb-4">
            <h4 class="fw-bold mb-0">Struktur &amp; Otoritas Pengurus</h4>
            <small class="text-muted">Daftar pengurus koperasi yang berwenang memverifikasi pinjaman dan mencatat transaksi</small>
        </div>

        <div class="panel-card">
            <div class="table-responsive">
                <table class="table table-custom table-hover align-middle" style="font-size:0.86rem;">
                    <thead>
                        <tr>
                            <th>NIP</th>
                            <th>Nama Pengurus</th>
                            <th>Jabatan</th>
                            <th>Username</th>
                            <th>No. HP</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($p = mysqli_fetch_assoc($pengurus)) : ?>
                        <tr>
                            <td class="fw-bold text-danger"><?= $p['nip_pengurus']; ?></td>
                            <td class="fw-semibold"><?= $p['nama_pengurus']; ?></td>
                            <td><span class="badge bg-danger-subtle text-danger border border-danger-subtle"><?= $p['jabatan']; ?></span></td>
                            <td><code><?= $p['username']; ?></code></td>
                            <td><?= $p['no_hp']; ?></td>
                            <td>
                                <span class="badge <?= $p['status_aktif']==1 ? 'bg-success' : 'bg-secondary'; ?>">
                                    <?= $p['status_aktif']==1 ? 'AKTIF' : 'NONAKTIF'; ?>
                                </span>
                            </td>
                            <td>
                                <a href="index.php?page=pengurus&toggle=<?= $p['id_pengurus']; ?>" class="btn btn-outline-dark btn-sm py-0 px-2">Ubah Status</a>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

</div>

<?php if ($page === 'dashboard') : ?>
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script>
        $(document).ready(function() {
            $('#tabelInner').DataTable({ pageLength: 8 });
        });
    </script>
<?php endif; ?>
</body>
</html>
```[cite: 11]

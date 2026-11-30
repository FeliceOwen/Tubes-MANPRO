<?php
//mulai sesi
session_start();
if (!isset($_SESSION["id_user"])) {
    header("Location: ../index.php");
    exit;
}
require_once "../Koneksi.php";

//ambil nid dari login
$nid = $_SESSION["id_user"];

//ambil semester dari kelola semester
$semester = $_POST["semester"] ?? $_SESSION["semester"] ?? "25";
$periode  = $_POST["periode"] ?? $_SESSION["periode"] ?? "1";

//klaau mausk ke form tambah MK
if (isset($_POST["ganti-semester"])) {

    $_SESSION["semester"] = $semester;
    $_SESSION["periode"] = $periode;

    header("Location: kelola.php");
    exit;
}

//buat id semester dengan format tahun akademik (awal) - 1 untuk ganjil / 2 untuk genap
$id_sem = ($_SESSION["semester"] ?? "25") . '-' . ($_SESSION["periode"] ?? "1");

if (isset($_POST["hapus-mk"])) {

    $id_mk = $_POST["hapus-id-mk"];

    $hapusMK = $conn->prepare("
        DELETE FROM Detail_Akademik
        WHERE Id_MK = ? AND Id_Sem = ?
    ");
    $hapusMK->execute([$id_mk, $id_sem]);

    $hapusJadwal = $conn->prepare("
        DELETE FROM Jadwal
        WHERE Id_MK = ? AND Id_Sem = ?
    ");
    $hapusJadwal->execute([$id_mk, $id_sem]);

    header("Location: kelola.php");
    exit;
}

if (isset($_POST["hapusMK-btn"])) {

    $id_mkHapus = $_POST["mk-aktif"];

    $hapusMKAktif = $conn->prepare("
        UPDATE MataKuliah
        SET Status_Aktif = 0
        WHERE Id_MK = ?
    ");
    $hapusMKAktif->execute([$id_mkHapus]);

    header("Location: kelola.php");
    exit;
}


//query semester
$stmt = $conn->prepare("
    SELECT Periode, Tahun_Akademik 
    FROM Semester 
    WHERE id_Sem = ?");
$stmt->execute([$id_sem]);
$sem = $stmt->fetch(PDO::FETCH_ASSOC);
$semLabel = trim($sem['Periode'] ?? 'Ganjil') . ' ' . ($sem['Tahun_Akademik'] ?? '2025') . '/' . (($sem['Tahun_Akademik'] ?? 2025) + 1);

//ambil semua mata kuliah yang tersedia pada semester tertentu (termasuk jadwal)
$stmtMK = $conn->prepare("
    SELECT MK.Id_MK, MK.Nama AS NamaMK, d.NID AS NID, d.Nama AS NamaDosen, MK.SKS as SKS,
           j.Hari, j.Jam_Mulai
    FROM MataKuliah AS MK
    JOIN Detail_Akademik AS da ON da.Id_MK=MK.Id_MK
    JOIN Dosen as d ON d.NID = da.NID
    LEFT JOIN Jadwal AS j ON j.Id_MK = MK.Id_MK AND j.Id_Sem = da.Id_Sem
    WHERE da.Id_Sem = ? AND MK.Status_Aktif = 1
");
$stmtMK->execute([$id_sem]);
$rawCourses = $stmtMK->fetchAll(PDO::FETCH_ASSOC);

// Group by Id_MK
$courses = [];
foreach ($rawCourses as $row) {
    $id = $row['Id_MK'];
    if (!isset($courses[$id])) {
        $courses[$id] = $row;
        $courses[$id]['jadwalList'] = [];
    }
    if ($row['Hari']) {
        $courses[$id]['jadwalList'][] = ['Hari' => $row['Hari'], 'Jam_Mulai' => $row['Jam_Mulai']];
    }
}
$courses = array_values($courses);

//ambil semua mata kuliah yang masih aktif tapi belom muncul di semester ini
// tabel : mata kuliah dan detail akademik
$aktifMK = $conn->prepare("
    SELECT MK.Id_MK, MK.Nama AS NamaMK, MK.SKS AS SKS
    FROM MataKuliah AS MK
    LEFT JOIN Detail_Akademik AS DA
    ON DA.Id_MK = MK.Id_MK AND DA.Id_Sem = ?
    WHERE DA.Id_Sem is NULL AND MK.Status_Aktif = 1
");
$aktifMK->execute([$id_sem]);
$dataMKaktif = $aktifMK->fetchAll(PDO::FETCH_ASSOC);

//ambil semua mata kuliah sudah ada baik di semester ini maupun bukan yang diajar oleh dosen tertentu
// tabel : mata kuliah dan detail akademik
$aktifMKSemua = $conn->prepare("
    SELECT Id_MK, Nama AS NamaMK, SKS
    FROM MataKuliah MK
    WHERE Status_Aktif = 1
");
$aktifMKSemua->execute();
$dataMKaktifSemua = $aktifMKSemua->fetchAll(PDO::FETCH_ASSOC);

//untuk menambah mata kuliah ke data base
if(isset($_POST["tambah_mk"])) {
    $kode = $_POST["kode"];
    $nama = $_POST["nama"];
    $sks = $_POST["sks"];
    $hari = $_POST["hari"];
    $mulai = $_POST["mulai"];
    $selesai = $_POST["selesai"];
    $ruangan = $_POST["ruangan"];
    $hari2 = $_POST["hari2"];
    $mulai2 = $_POST["mulai2"];
    $selesai2 = $_POST["selesai2"];
    $ruangan2 = $_POST["ruangan2"];
    $hari3 = $_POST["hari3"];
    $mulai3 = $_POST["mulai3"];
    $selesai3 = $_POST["selesai3"];
    $ruangan3 = $_POST["ruangan3"];

    //UNTUK MENANGANI KALAU MATA KULIAH BELOM ADA
    try {
        $conn->beginTransaction();

        //cek dulu apakah nama MK / kode MK sudah ada
        $cariMK = $conn->prepare("
            SELECT COUNT(Id_MK) AS total
            FROM MataKuliah
            WHERE Id_MK = ? AND Status_Aktif = 1
        ");
        $cariMK->execute([$kode]);
        $dataCariMK = $cariMK->fetch(PDO::FETCH_ASSOC);
        //kalau sudah ada, jangan tambahkan lagi mata kuliahnya

        if($dataCariMK['total'] == 0) {
            $tambahMK = $conn->prepare("
                INSERT INTO MataKuliah (Id_MK, Nama, SKS, Status_Aktif)
                VALUES (?, ?, ?, ?)
            ");

            $tambahMK->execute([$kode, $nama, $sks, 1]);
        }

        //tambah juga di jadwal
        $tambahJadwal = $conn->prepare("
            INSERT INTO Jadwal
            VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        //buat id jadwal dengan ambil 3 digit terakhir MK dan gabungkan dengan semester lalu tambahkan urutan jadwal
        $id_jadwal = substr($kode,-3).$semester.$periode.'1';
        
        $tambahJadwal->execute([$id_jadwal, 1, $kode, $id_sem, $nid, $hari, $mulai, $selesai, $ruangan]);
        
        //tambah juga ke detail akademik
        $tambahDetailAkademik = $conn->prepare("
            INSERT INTO detail_akademik (nid, id_sem, id_mk)
            VALUES (?, ?, ?)
        ");
        $tambahDetailAkademik -> execute([$nid, $id_sem, $kode]);

        //tambah jadwal kedua
        //kalau jadwal kedua diisi, masukkan ke database
        if(!empty($hari2)) {
            $tambahJadwal2 = $conn->prepare("
            INSERT INTO Jadwal
            VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            //buat id jadwal dengan ambil 3 digit terakhir MK dan gabungkan dengan semester
            $id_jadwal2 = substr($kode,-3).$semester.$periode.'2';
            
            $tambahJadwal2->execute([$id_jadwal2, 2, $kode, $id_sem, $nid, $hari2, $mulai2, $selesai2, $ruangan2]);
        }
        
        //tambah jadwal ketiga
        //kalau jadwal ketiga diisi, masukkan ke database
        if(!empty($hari3)) {
            $tambahJadwal3 = $conn->prepare("
                INSERT INTO Jadwal
                VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            //buat id jadwal dengan ambil 3 digit terakhir MK dan gabungkan dengan semester
            $id_jadwal3 = substr($kode,-3).$semester.$periode.'3';
            
            $tambahJadwal3->execute([$id_jadwal3, 3, $kode, $id_sem, $nid, $hari3, $mulai3, $selesai3, $ruangan3]);
        }

        

        $conn->commit();
        header("Location: kelola.php");
        exit;   

    } catch (PDOException $e) {
        $conn->rollBack();
        echo $e->getMessage();
    }

   
}

function fmtTime($t) { return substr($t, 0, 5); }

// SKS colors for badges
$sksColors = [2=>'#ef4444', 3=>'#f97316', 4=>'#2563eb'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kelola - WombatLecturer</title>
<style>
*{box-sizing:border-box;margin:0;padding:0;font-family:'Calibri',Calibri,sans-serif}
body{background:#f1f5f9;min-height:100vh;display:flex;flex-direction:column}
.topbar{background:#fff;border-bottom:1px solid #e2e8f0;padding:0 40px;display:flex;align-items:center;justify-content:space-between;height:64px;flex-shrink:0}
.nav{
    display:flex;
    gap:8px;
}

.nav a{
    text-decoration:none;
    color:#475569;
    font-weight:600;
    padding:10px 18px;
    border-radius:10px;
    transition:.2s;
}

.nav a:hover{
    background:#f1f5f9;
}

.nav a.active{
    background:#dbeafe;
    color:#2563eb;
}
.nav-links{
    display:flex;
    gap:6px
}
.nav-links a{
    padding:10px 20px;border-radius:8px;font-size:16px;font-weight:600;color:#64748b;text-decoration:none}
.nav-links a:hover{background:#f1f5f9;color:#0f172a}
.nav-links a.active{background:#eff6ff;color:#2563eb}
.app-name{font-size:20px;font-weight:800;color:#2563eb}
.main{flex:1;display:flex;gap:28px;padding:40px;max-width:1200px;width:100%;margin:0 auto;align-items:flex-start}
.left-col{flex:1;min-width:0}
.right-col{width:340px;flex-shrink:0}
.page-title{font-size:30px;font-weight:800;color:#0f172a;margin-bottom:6px}
.page-sub{font-size:17px;color:#64748b;margin-bottom:24px}
.course-card{background:#fff;border-radius:12px;padding:16px 18px;margin-bottom:12px;display:flex;gap:14px;align-items:flex-start;box-shadow:0 1px 4px rgba(0,0,0,.06);cursor:pointer;border:2px solid transparent;transition:border-color .15s}

.course-card.hidden{display:none}

.course-info{flex:1;min-width:0}
.course-top{display:flex;justify-content:space-between;align-items:center;margin-bottom:5px}
.course-code{font-size:13px;font-weight:700;color:#64748b}
.sks-badge{font-size:12px;font-weight:700;color:#fff;padding:3px 10px;border-radius:20px}
.edit-btn{border:none;border-radius:10px;padding:16px;font-size:15px;font-weight:700;cursor:pointer}
.edit-btn.disabled{background:#e2e8f0;color:#94a3b8;cursor:not-allowed}
.edit-btn{background:linear-gradient(135deg,#2563eb,#7c3aed);color:#fff;box-shadow:0 4px 14px rgba(37,99,235,.3)}

/* Fitur Hapus Mata Kuliah untuk Dosen*/
.hapus-mk {
    border: none;              /* Menghilangkan garis tepi tombol */
    border-radius: 10px;       /* Membuat sudut tombol melengkung */
    padding: 10px;             /* Memberikan jarak antara teks dan tepi tombol */
    font-size: 15px;           /* Mengatur ukuran teks tombol */
    font-weight: 700;          /* Membuat teks tombol menjadi tebal */
    cursor: pointer;           /* Mengubah kursor menjadi pointer saat diarahkan ke tombol */
    margin-top: 4px;           /* Memberikan jarak atas tombol */
}

/* Tampilan tombol hapus dalam kondisi aktif */
.hapus-mk {
    background: red;           /* Memberikan warna latar belakang merah */
    color: #fff;               /* Mengatur warna teks menjadi putih */
    box-shadow: 0 4px 14px rgba(255, 255, 255, 0.3); /* Memberikan efek bayangan pada tombol */
}

/* Tampilan tombol hapus dalam kondisi disabled (tidak aktif) */
.hapus-mk.disabled {
    background: #e2e8f0;       /* Mengubah latar belakang menjadi abu-abu muda */
    color: #94a3b8;            /* Mengubah warna teks menjadi abu-abu */
    cursor: not-allowed;       /* Menampilkan tanda bahwa tombol tidak dapat diklik */
}

.course-name{font-size:17px;font-weight:700;color:#0f172a;margin-bottom:7px;line-height:1.3}
.course-meta{display:flex;gap:16px;font-size:14px;color:#64748b}
.meta-item{display:flex;align-items:center;gap:5px}
.meta-icon svg{width:14px;height:14px;stroke:#94a3b8;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}

.semester-card{background:#fff;border-radius:12px;box-shadow:0 1px 6px rgba(0,0,0,.08);overflow:hidden;top:24px}
.semesterSaatIni-banner{background:linear-gradient(135deg,#2563eb,#7c3aed);padding:24px;color:#fff}
.semesterSaatIni-lbl{font-weight:700;font-size:20px;opacity:.85;margin-bottom:6px;text-transform:uppercase;letter-spacing:.3px}
.atur-body{padding:20px}
.atur-row{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.atur-row span:last-child{font-weight:700;color:#0f172a}
.tetapkan-btn{width:100%;border:none;border-radius:10px;padding:16px;font-size:17px;font-weight:700;cursor:pointer;transition:all .2s;display:flex;align-items:center;justify-content:center;gap:10px;margin-top:20px;}
.tetapkan-btn.disabled{background:#e2e8f0;color:#94a3b8;cursor:not-allowed}
.tetapkan-btn.active{background:linear-gradient(135deg,#2563eb,#7c3aed);color:#fff;box-shadow:0 4px 14px rgba(37,99,235,.3)}
.error-msg{background:#fee2e2;color:#b91c1c;padding:12px 16px;border-radius:8px;font-size:15px;margin-bottom:18px}

.tambah-card{background:#fff;border-radius:12px;box-shadow:0 1px 6px rgba(0,0,0,.08);overflow:hidden;top:24px; margin-top:20px}
.tambah-banner{background:linear-gradient(135deg,#2563eb,#7c3aed);padding:24px;color:#fff}
.tambah-lbl{font-weight:700;font-size:20px;opacity:.85;margin-bottom:6px;text-transform:uppercase;letter-spacing:.3px}
.tambah-body{padding:20px}
.tambah-row{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.tambah-row span:last-child{font-weight:700;color:#0f172a}
.tambah-btn{width:100%;border:none;border-radius:10px;padding:16px;font-size:17px;font-weight:700;cursor:pointer;transition:all .2s;display:flex;align-items:center;justify-content:center;gap:10px;margin-top:20px;}
.tambah-btn.disabled{background:#e2e8f0;color:#94a3b8;cursor:not-allowed}
.tambah-btn.active{background:linear-gradient(135deg,#2563eb,#7c3aed);color:#fff;box-shadow:0 4px 14px rgba(37,99,235,.3)}

.nama-group{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.nama-group span:last-child{font-weight:700;color:#0f172a}
.kode-group{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.kode-group span:last-child{font-weight:700;color:#0f172a}
.sks-group{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.sks-group span:last-child{font-weight:700;color:#0f172a}
.hari-group{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.hari-group span:last-child{font-weight:700;color:#0f172a}
.mulai-group{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.mulai-group span:last-child{font-weight:700;color:#0f172a}
.ruangan-group{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.ruangan-group span:last-child{font-weight:700;color:#0f172a}
.selesai-group{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.selesai-group span:last-child{font-weight:700;color:#0f172a}

.hari2-group{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.hari2-group span:last-child{font-weight:700;color:#0f172a}
.mulai2-group{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.mulai2-group span:last-child{font-weight:700;color:#0f172a}
.ruangan2-group{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.ruangan2-group span:last-child{font-weight:700;color:#0f172a}
.selesai2-group{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.selesai2-group span:last-child{font-weight:700;color:#0f172a}

.hari3-group{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.hari3-group span:last-child{font-weight:700;color:#0f172a}
.mulai3-group{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.mulai3-group span:last-child{font-weight:700;color:#0f172a}
.ruangan3-group{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.ruangan3-group span:last-child{font-weight:700;color:#0f172a}
.selesai3-group{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.selesai3-group span:last-child{font-weight:700;color:#0f172a}

.hapusMK-card{background:#fff;border-radius:12px;box-shadow:0 1px 6px rgba(0,0,0,.08);overflow:hidden;top:24px; margin-top:20px}
.hapusMK-banner{background:linear-gradient(135deg,#2563eb,#7c3aed);padding:24px;color:#fff}
.hapusMK-lbl{font-weight:700;font-size:20px;opacity:.85;margin-bottom:6px;text-transform:uppercase;letter-spacing:.3px}
.hapusMK-body{padding:20px}

.kodeMKHapus-row{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.kodeMKHapus-row span:last-child{font-weight:700;color:#0f172a}
.namaMKHapus-row{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.namaMKHapus-row span:last-child{font-weight:700;color:#0f172a}
.sksMKHapus-row{display:flex;justify-content:space-between;font-size:16px;color:#475569;margin-bottom:14px}
.sksMKHapus-row span:last-child{font-weight:700;color:#0f172a}

.hapusMK-btn{width:100%;border:none;border-radius:10px;padding:16px;font-size:17px;font-weight:700;cursor:pointer;transition:all .2s;display:flex;align-items:center;justify-content:center;gap:10px;margin-top:20px;}
.hapusMK-btn.disabled{background:#e2e8f0;color:#94a3b8;cursor:not-allowed}
.hapusMK-btn.active{background:linear-gradient(135deg,#2563eb,#7c3aed);color:#fff;box-shadow:0 4px 14px rgba(37,99,235,.3)}

</style>
</head>
<body>
<div class="topbar">
  <div class="app-name">WombatLecturer</div>
  <nav class="nav-links">
    <a href="dashboardDosen.php">Beranda</a>
    <a href="jadwalDosen.php">Jadwal</a>
    <a href="kelola.php" class = "active">Kelola</a>
  </nav>
</div>

<div class="main">
    <div class="left-col">
        <div class="page-title">Mata Kuliah Semester ini</div>

        <div id="courseList">
            <?php
            $sksColorMap = [2=>'#ef4444', 3=>'#f97316', 4=>'#2563eb'];
            foreach ($courses as $c):
                $badgeColor = $sksColorMap[$c['SKS']] ?? '#2563eb';
                $dataJadwal = $c['jadwalList'];
            ?>
            
            <div class="course-card">
                <div class="course-info">
                    <div class="course-top">
                        <div>
                            <span class="course-code">
                                <?= htmlspecialchars($c['Id_MK']) ?>
                            </span>

                            <div class="course-name">
                                <?= htmlspecialchars($c['NamaMK']) ?>
                            </div>
                        </div>

                        <div style="display:flex; flex-direction:column; gap:8px; align-items:flex-end;">
                            <span class="sks-badge" style="background:<?= $badgeColor ?>">
                                <?= $c['SKS'] ?> SKS
                            </span>

                            <?php if ($c['NID'] == $nid): ?>
                                <a href="editMK.php?Id_MK=<?= $c['Id_MK'] ?>&Id_Sem=<?=$id_sem?>" class="edit-btn">
                                    Edit Mata Kuliah
                                </a>
                                <form method="POST">
                                    <input type="hidden" name="hapus-id-mk" value="<?= $c['Id_MK'] ?>">

                                    <button type="submit" name="hapus-mk" class="hapus-mk">
                                        Hapus Mata Kuliah
                                    </button>
                                </form>
                            <?php else: ?>
                                <button class="edit-btn disabled" disabled>
                                    Tidak Bisa Edit
                                </button>

                                <button class="hapus-mk disabled" disabled>
                                    Hapus Mata Kuliah
                                </button>
                            </form>
                            <?php endif; ?>
                           
                        </div>
                    </div>

                <div class="course-meta">
                    <span class="meta-item">
                        <span class="meta-icon">
                            <svg viewBox="0 0 24 24">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                                <circle cx="12" cy="7" r="4"/></svg>
                            </span>
                        <?= htmlspecialchars($c['NamaDosen']) ?>
                    </span>

                    <span class="meta-item">
                        <span class="meta-icon">
                            <svg viewBox="0 0 24 24">
                                <circle cx="12" cy="12" r="10"/>
                                <polyline points="12 6 12 12 16 14"/></svg>
                                
                                <?php foreach($dataJadwal as $d): ?>
                                    | <?= htmlspecialchars($d['Hari']) ?>, <?= fmtTime($d['Jam_Mulai']) ?> 
                                <?php endforeach; ?> |
                            </span>      
                        </span>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        
        </div>
    </div>
    <div class="right-col">
        <div class="semester-card">
        <div class="semesterSaatIni-banner">
            <div class="semesterSaatIni-lbl">Semester yang sedang berlangsung</div>
            <div class="semesterSaatIni-label"><?= htmlspecialchars(trim($sem['Periode'] ?? 'Ganjil')) ?> <?= $sem['Tahun_Akademik'] ?? '2025' ?>/<?= ($sem['Tahun_Akademik'] ?? 2025) + 1 ?></div>
        </div>
        <div class="atur-body">
            <div class="atur-row">
            <span>Atur semester yang akan berlangsung</span>
            </div>
                <form action="" method="POST">
                <input type="hidden" name="id_sem" value="<?= htmlspecialchars($id_sem) ?>">
                
                <select name="semester" id="semester">
                        <option value="24" <?=$semester == "24" ? "selected" : ""?>>2024/2025</option>
                        <option value="25" <?=$semester == "25" ? "selected" : ""?>>2025/2026</option>
                        <option value="26" <?=$semester == "26" ? "selected" : ""?>>2026/2027</option>
                    </select>

                    <select name="periode" id="periode">
                        <option value="1" <?= $periode == "1" ? "selected" : ""?>>Ganjil</option>
                        <option value="2" <?= $periode == "2" ? "selected" : ""?>>Genap</option>
                    </select>
                    <button type="submit" name="ganti-semester" class="tetapkan-btn active">
                        Tetapkan
                    </button>
                </form>

                <script>
                function ambilData() {
                    let pilihan = document.getElementById("semester").value;

                    console.log(pilihan);
                }
                </script>
        </div>
        </div>

        <div class="tambah-card">
        <div class="tambah-banner">
            <div class="tambah-lbl">Tambah Mata Kuliah</div>
        </div>
        <div class="tambah-body">
            <div class="tambah-row">
                 <span>Tambah mata kuliah baru untuk semester ini dengan mengisi form dibawah</span>
            </div>
                <form method="POST">
                    <span>Pilih mata kuliah yang sebelumnya sudah ada</span>
                    <select name="mk-sebelumnya" id="mk-sebelumnya" onchange="isiDataMK()">
                        <option value="">
                            -- Pilih Mata Kuliah --
                        </option>

                        <?php foreach($dataMKaktif as $d): ?>

                            <option 
                                value="<?= htmlspecialchars($d['Id_MK']) ?>"
                                data-namaMK ="<?= htmlspecialchars($d['NamaMK']) ?>"
                                data-sks="<?= htmlspecialchars($d['SKS']) ?>"
                            >
                                <?= htmlspecialchars($d['NamaMK']) ?>
                            </option>
                        <?php endforeach; ?> 
                    </select> 

                    <br><br>

                    <div class="kode-group">
                        <span>Kode Mata Kuliah</span>

                        <input type="text" id="kode" name="kode" maxlength="7" placeholder="Isi kode dengan panjang 7" required>
                    </div>
                    <div class="nama-group">
                        <span>Nama Mata Kuliah</span>

                        <input type="text" id="nama" name="nama" placeholder="Isi nama Mata Kuliah" required>
                    </div>
                    <div class="sks-group">
                        <span>SKS Mata Kuliah</span>

                        <input type="text" id="sks" name="sks" placeholder="Isi SKS Mata Kuliah" required>
                    </div>

                    <span>Tambah jadwal 1 (wajib diisi)</span>

                    <div class="hari-group">
                        <span>Hari</span>

                        <input type="text" name="hari" placeholder="Isi hari" required>
                    </div>

                    <div class="mulai-group">
                        <span>Jam mulai</span>

                        <input type="text" name="mulai" placeholder="Isi jam mulai" required>
                    </div>

                    <div class="selesai-group">
                        <span>Jam selesai</span>

                        <input type="text" name="selesai" placeholder="Isi jam selesai" required>
                    </div>

                    <div class="ruangan-group">
                        <span>Ruangan</span>

                        <input type="text" name="ruangan" placeholder="Isi kode ruangan" required>
                    </div>

                    <span>Tambah jadwal 2</span>

                    <div class="hari2-group">
                        <span>Hari</span>

                        <input type="text" name="hari2" placeholder="Isi hari">
                    </div>

                    <div class="mulai2-group">
                        <span>Jam mulai</span>

                        <input type="text" name="mulai2" placeholder="Isi jam mulai">
                    </div>

                    <div class="selesai2-group">
                        <span>Jam selesai</span>

                        <input type="text" name="selesai2" placeholder="Isi jam selesai">
                    </div>

                    <div class="ruangan2-group">
                        <span>Ruangan</span>

                        <input type="text" name="ruangan2" placeholder="Isi kode ruangan">
                    </div>

                    <span>Tambah jadwal 3</span>

                    <div class="hari3-group">
                        <span>Hari</span>

                        <input type="text" name="hari3" placeholder="Isi hari">
                    </div>

                    <div class="mulai3-group">
                        <span>Jam mulai</span>

                        <input type="text" name="mulai3" placeholder="Isi jam mulai">
                    </div>

                    <div class="selesai3-group">
                        <span>Jam selesai</span>

                        <input type="text" name="selesai3" placeholder="Isi jam selesai">
                    </div>

                    <div class="ruangan3-group">
                        <span>Ruangan</span>

                        <input type="text" name="ruangan3" placeholder="Isi kode ruangan">
                    </div>
                    
                     <span>Anda akan tercatat otomatis sebagai dosen mata kuliah ini</span>

                        <button type="submit" name="tambah_mk" class="tambah-btn active">
                            Tambah Mata Kuliah
                        </button>
                </form>
                <script>
                function isiDataMK() {
                    let dropdown = document.getElementById("mk-sebelumnya");
                    let selected = dropdown.options[dropdown.selectedIndex];

                    if(selected.value == "") {
                        document.getElementById("kode").value = "";
                        document.getElementById("nama").value = "";
                        document.getElementById("sks").value = "";
                        return;
                    }

                    document.getElementById("kode").value = selected.value;
                    document.getElementById("nama").value = selected.getAttribute("data-namaMK");
                    document.getElementById("sks").value = selected.getAttribute("data-sks");
                }
                function ambilData() {
                    let pilihan = document.getElementById("semester").value;

                    console.log(pilihan);
                }
                </script>
        </div>
        </div>
        <div class="hapusMK-card">
        <div class="hapusMK-banner">
           <div class="hapusMK-lbl">Hapus Mata Kuliah</div>
        </div>
        <div class = "hapusMK-body">
            <div class="hapus-row">
                 <span>Pilih mata kuliah yang ingin dihapus (untuk seluruh semester)</span>
            </div>
                <form method="POST">
                    <select name="mk-aktif" id="mk-aktif" onchange="hapusDataMK()">
                        <option value="">
                            -- Pilih Mata Kuliah --
                        </option>

                        <?php foreach($dataMKaktifSemua as $d): ?>

                            <option 
                                value="<?= htmlspecialchars($d['Id_MK']) ?>"
                                data-namaMK ="<?= htmlspecialchars($d['NamaMK']) ?>"
                                data-sks="<?= htmlspecialchars($d['SKS']) ?>"
                            >
                                <?= htmlspecialchars($d['NamaMK']) ?>
                            </option>
                        <?php endforeach; ?> 
                    </select> 
                    <div class="kodeMKHapus-row">
                        <span>Kode Mata Kuliah</span>
                        <span id="text-kode">-</span>
                    </div>

                    <div class="namaMKHapus-row">
                        <span>Nama Mata Kuliah</span>
                        <span id="text-nama">-</span>
                    </div>

                    <div class="sksMKHapus-row">
                        <span>SKS Mata Kuliah</span>
                        <span id="text-sks">-</span>
                    </div>
                        <button type="submit" name="hapusMK-btn" class="hapusMK-btn active">
                            Hapus Mata Kuliah
                        </button>

                </form>
                    <script>
                        function hapusDataMK() {
                            let dropdown = document.getElementById("mk-aktif");
                            let selected = dropdown.options[dropdown.selectedIndex];

                            if(selected.value == "") {
                                document.getElementById("text-kode").innerText = "-";
                                document.getElementById("text-nama").innerText = "-";
                                document.getElementById("text-sks").innerText = "-";
                                return;
                            }

                            document.getElementById("text-kode").innerText = selected.value;
                            document.getElementById("text-nama").innerText = selected.getAttribute("data-namaMK");
                            document.getElementById("text-sks").innerText = selected.getAttribute("data-sks");
                        }
                    </script>
        </div>
    </div>
  </div>
</div>

<script>
function filterCourses(){
    const q=document.getElementById('searchInput').value.toLowerCase();
    document.querySelectorAll('.course-card').forEach(card=>{
        card.classList.toggle('hidden',q&&!card.dataset.search.includes(q));
    });
}
</script>
</body>
</html>
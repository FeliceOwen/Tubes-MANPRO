<?php
// RBAC: batasi akses halaman berdasarkan role di session.
// Dipanggil dari halaman di WombatLecturer/ dan WombatStudent/ (satu level di bawah root).
// Pemakaian: require_once "../auth.php"; require_role("dosen");

const ROLE_HOME = [
    "dosen"     => "../WombatLecturer/dashboardDosen.php",
    "mahasiswa" => "../WombatStudent/dashboardMahasiswa.php",
];

function require_role(string $allowed): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    // belum login -> ke halaman login
    if (!isset($_SESSION["id_user"], $_SESSION["role"])) {
        header("Location: ../Index.php");
        exit;
    }

    // role tidak sesuai -> kembalikan ke dashboard role miliknya
    if ($_SESSION["role"] !== $allowed) {
        header("Location: " . (ROLE_HOME[$_SESSION["role"]] ?? "../Index.php"));
        exit;
    }
}

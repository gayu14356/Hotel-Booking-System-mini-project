<?php
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
  $db = new mysqli('localhost', 'root', '', 'christ_hotel_mini');
  $db->set_charset('utf8mb4');
} catch (Throwable $e) {
  exit('Database connection failed. In phpMyAdmin, import database/christ_hotel_mini.sql, then refresh. Check the MySQL username/password in config.php if needed.');
}
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function go($url) { header("Location: $url"); exit; }
function logged() { return !empty($_SESSION['user_id']); }
function flash($msg) { $_SESSION['flash'] = $msg; }
function showflash() { if (!empty($_SESSION['flash'])) { echo '<p class="notice">'.e($_SESSION['flash']).'</p>'; unset($_SESSION['flash']); } }

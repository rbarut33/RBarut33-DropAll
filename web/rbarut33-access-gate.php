<?php

/**
 * RBarut33 temporary setup access gate.
 *
 * This file becomes inactive automatically when Drupal finishes installation.
 */

$access_key_file = dirname(__DIR__) . '/.rbarut33-access.php';

// The installer removes this file after Drupal's final installation task.
if (!is_file($access_key_file)) {
  return;
}

$access_key_data = require $access_key_file;
$stored_access_key = is_array($access_key_data) ? ($access_key_data['key'] ?? '') : '';
$access_key_hash = is_array($access_key_data)
  ? ($access_key_data['hash'] ?? $access_key_data['key_hash'] ?? '')
  : $access_key_data;

$has_sha256_hash = is_string($access_key_hash) && preg_match('/^[a-f0-9]{64}$/i', $access_key_hash);
$has_password_hash = is_string($access_key_hash) && $access_key_hash !== '';
$has_plain_key = is_string($stored_access_key) && $stored_access_key !== '';

if (!$has_sha256_hash && !$has_password_hash && !$has_plain_key) {
  http_response_code(503);
  header('Content-Type: text/plain; charset=utf-8');
  exit('Kurulum erişim doğrulaması hazırlanamadı.');
}

// Aynı anahtar dosyasının farklı sürümlerdeki kayıt biçimlerini destekle.
$cookie_secret = $has_sha256_hash
  ? strtolower($access_key_hash)
  : hash('sha256', $has_plain_key ? $stored_access_key : $access_key_hash);
$expected_access_cookie = hash_hmac('sha256', 'RBarut33-index-access', $cookie_secret);
$provided_access_cookie = (string) ($_COOKIE['rbarut33_access'] ?? '');

if (!hash_equals($expected_access_cookie, $provided_access_cookie)) {
  $csrf = bin2hex(random_bytes(24));
  $is_https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off';
  setcookie('rbarut33_access_csrf', $csrf, [
    'expires' => time() + 900,
    'path' => '/',
    'secure' => $is_https,
    'httponly' => true,
    'samesite' => 'Strict',
  ]);

  $error = '';
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submitted_key = trim((string) ($_POST['access_key'] ?? ''));
    $submitted_csrf = (string) ($_POST['access_csrf'] ?? '');
    $csrf_cookie = (string) ($_COOKIE['rbarut33_access_csrf'] ?? '');
    if ($csrf_cookie === '' || !hash_equals($csrf_cookie, $submitted_csrf)) {
      $error = 'Oturum doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.';
    }
    elseif (
      ($has_sha256_hash && hash_equals(strtolower($access_key_hash), hash('sha256', $submitted_key))) ||
      ($has_password_hash && password_verify($submitted_key, $access_key_hash)) ||
      ($has_plain_key && hash_equals($stored_access_key, $submitted_key))
    ) {
      setcookie('rbarut33_access', $expected_access_cookie, [
        'expires' => time() + (30 * 24 * 60 * 60),
        'path' => '/',
        'secure' => $is_https,
        'httponly' => true,
        'samesite' => 'Lax',
      ]);
      setcookie('rbarut33_access_csrf', '', [
        'expires' => time() - 3600,
        'path' => '/',
        'secure' => $is_https,
        'httponly' => true,
        'samesite' => 'Strict',
      ]);
      header('Location: ' . ($_SERVER['REQUEST_URI'] ?? '/'));
      exit;
    }
    else {
      $error = 'Erişim anahtarı hatalı.';
    }
  }

  http_response_code(401);
  header('Cache-Control: no-store, no-cache, must-revalidate');
  header('Content-Type: text/html; charset=utf-8');
  $safe_csrf = htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8');
  $safe_error = htmlspecialchars($error, ENT_QUOTES, 'UTF-8');
  echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>RBarut33 | Kurulum erişimi</title></head>';
  echo '<body style="font-family:Georgia,serif;max-width:560px;margin:12vh auto;padding:24px;background:#FAF3E0;color:#29231f">';
  echo '<h2 style="color:#800020">Kurulum erişim anahtarı</h2><p>Drupal kurulumu tamamlanana kadar devam etmek için kurulum aracının oluşturduğu anahtarı girin. Kurulum tamamlandığında bu doğrulama otomatik olarak kaldırılır.</p>';
  echo '<p><strong>Erişim anahtarınızı unuttuysanız veya kurulum dosyaları eksikse:</strong> <a href="https://rbarut33.wordpress.com/2026/12/19/drupal-cms-2-3-1-tek-arsiv-kok-dizin-kurulum/" target="_blank" rel="noopener">Kurulum rehberini açın</a> ve bağımsız <code>install.php</code> dosyasını yeniden indirin. Alan adınızın belge kökü Drupal\'ın <code>web</code> klasörüne ayarlıysa dosyayı <code>web</code> klasörüne yükleyip tarayıcıdan <code>/install.php</code> adresini açın. Mevcut Drupal kurulumu algılandığında araç, proje ana dizinindeki <code>rbarut33-recovery.php</code> dosyasına yazdığınız site sahibi kurtarma kodunu ister. Doğrulama başarılı olursa yalnızca eksik dosyaları indirir; var olan dosyaların üzerine yazmaz ve yeni bir kurulum erişim anahtarı oluşturur. Eski erişim anahtarı ekranda gösterilmez. Tam Drupal ZIP paketi yeniden indirilmez.</p>';
  if ($safe_error !== '') {
    echo '<p role="alert" style="color:#a00000;font-weight:bold">' . $safe_error . '</p>';
  }
  echo '<form method="post" autocomplete="off"><input type="hidden" name="access_csrf" value="' . $safe_csrf . '">';
  echo '<label for="access_key">Erişim anahtarı</label><input id="access_key" name="access_key" type="password" required autofocus autocomplete="current-password" style="display:block;box-sizing:border-box;width:100%;padding:13px;margin:10px 0 18px;border:1px solid #b9a98c;border-radius:7px;font:inherit">';
  echo '<button type="submit" style="width:100%;padding:13px;border:0;border-radius:7px;background:#800020;color:white;font:inherit;font-weight:bold">Devam et</button></form></body></html>';
  exit;
}

<?php

/**
 * @file
 * The PHP page that serves all page requests on a Drupal installation.
 *
 * All Drupal code is released under the GNU General Public License.
 * See COPYRIGHT.txt and LICENSE.txt files in the "core" directory.
 */

use Drupal\Core\DrupalKernel;

// RBarut33: Require the installer-generated access key before bootstrapping Drupal.
$access_key_file = dirname(__DIR__) . '/.rbarut33-access.php';
$access_key_hash = is_file($access_key_file) ? require $access_key_file : '';

if (!is_string($access_key_hash) || !preg_match('/^[a-f0-9]{64}$/', $access_key_hash)) {
  http_response_code(503);
  header('Content-Type: text/html; charset=utf-8');
  echo '<!doctype html><html lang="tr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Erişim anahtarı gerekli</title><body style="font-family:Georgia,serif;max-width:560px;margin:12vh auto;padding:24px;background:#FAF3E0;color:#29231f"><h2 style="color:#800020">Erişim anahtarı henüz oluşturulmadı</h2><p>Siteye erişim, kurulum aracı tarafından oluşturulan anahtarla korunur. Önce kurulum işlemini tamamlayın.</p></body></html>';
  exit;
}

$expected_access_cookie = hash_hmac('sha256', 'RBarut33-index-access', $access_key_hash);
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
    $submitted_key = (string) ($_POST['access_key'] ?? '');
    $submitted_csrf = (string) ($_POST['access_csrf'] ?? '');
    $csrf_cookie = (string) ($_COOKIE['rbarut33_access_csrf'] ?? '');
    if ($csrf_cookie === '' || !hash_equals($csrf_cookie, $submitted_csrf)) {
      $error = 'Oturum doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.';
    }
    elseif (hash_equals($access_key_hash, hash('sha256', $submitted_key))) {
      setcookie('rbarut33_access', $expected_access_cookie, [
        'expires' => time() + (30 * 24 * 60 * 60),
        'path' => '/',
        'secure' => $is_https,
        'httponly' => true,
        'samesite' => 'Strict',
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
  echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>RBarut33 | Erişim doğrulaması</title></head>';
  echo '<body style="font-family:Georgia,serif;max-width:560px;margin:12vh auto;padding:24px;background:#FAF3E0;color:#29231f">';
  echo '<h2 style="color:#800020">Erişim anahtarı</h2><p>Bu siteye erişmek için kurulum sırasında oluşturulan anahtarı girin.</p>';
  if ($safe_error !== '') {
    echo '<p role="alert" style="color:#a00000;font-weight:bold">' . $safe_error . '</p>';
  }
  echo '<form method="post" autocomplete="off"><input type="hidden" name="access_csrf" value="' . $safe_csrf . '">';
  echo '<label for="access_key">Erişim anahtarı</label><input id="access_key" name="access_key" type="password" required autofocus autocomplete="current-password" style="display:block;box-sizing:border-box;width:100%;padding:13px;margin:10px 0 18px;border:1px solid #b9a98c;border-radius:7px;font:inherit">';
  echo '<button type="submit" style="width:100%;padding:13px;border:0;border-radius:7px;background:#800020;color:white;font:inherit;font-weight:bold">Siteye giriş yap</button></form></body></html>';
  exit;
}

require_once 'autoload_runtime.php';

return static function () {
  return new DrupalKernel('prod', require 'autoload.php');
};

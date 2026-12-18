<?php
declare(strict_types=1);

/*
 * RBarut33-DropAll - Drupal CMS 2.3.1 browser installer
 * Upload this file to your hosting web root, then open it with ?key=...
 * Delete this file immediately after installation.
 */

const INSTALL_KEY = 'RBarut33-Drupal-Install-7f4c9d2a61e8b305';
const CMS_VERSION = '2.3.1';
const TARGET_DIR = __DIR__ . '/drupal-cms';

header('Content-Type: text/html; charset=utf-8');
function page(string $title, string $message, bool $ok = false): never {
    $color = $ok ? '#176b39' : '#9b1c1c';
    echo '<!doctype html><html lang="tr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'
        . htmlspecialchars($title, ENT_QUOTES, 'UTF-8')
        . '</title><body style="font:16px system-ui;max-width:760px;margin:40px auto;padding:0 18px;color:#222"><h2>'
        . htmlspecialchars($title, ENT_QUOTES, 'UTF-8')
        . '</h2><pre style="white-space:pre-wrap;background:#f4f4f4;padding:18px;border-left:4px solid '
        . $color . '">'
        . htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
        . '</pre></body></html>';
    exit;
}

$key = (string)($_GET['key'] ?? '');
if (!hash_equals(INSTALL_KEY, $key)) {
    http_response_code(403);
    page('Erişim reddedildi', 'Kurulum anahtarı hatalı veya eksik. Sunucu yöneticisinin verdiği tam bağlantıyı kullanın.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo '<!doctype html><html lang="tr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Drupal CMS kurulumu</title><body style="font:16px system-ui;max-width:760px;margin:40px auto;padding:0 18px;color:#222"><h2>Drupal CMS 2.3.1 kurulumu</h2><p>Bu işlem sunucuda <code>drupal-cms</code> klasörünü oluşturur. Var olan klasörlere veya veritabanlarına dokunmaz.</p><p>Sunucuda PHP 8.3+, Composer için gerekli PHP uzantıları ve işlem çalıştırma izni bulunmalıdır.</p><form method="post"><button style="padding:12px 20px;font-size:16px" type="submit">Kurulumu başlat</button></form></body></html>';
    exit;
}

if (PHP_VERSION_ID < 80300) page('PHP sürümü yetersiz', 'Drupal CMS 2.3.1 için PHP 8.3 veya üzeri gereklidir.');
if (!function_exists('proc_open')) page('Sunucu ayarı gerekli', 'Sunucuda proc_open devre dışı. Hosting sağlayıcınızdan PHP proc_open iznini etkinleştirmesini isteyin.');
if (is_dir(TARGET_DIR) || file_exists(TARGET_DIR)) page('Kurulum durduruldu', 'drupal-cms klasörü zaten var. Hiçbir dosya silinmedi veya değiştirilmedi.');
if (!function_exists('curl_init') && !ini_get('allow_url_fopen')) page('PHP ayarı gerekli', 'Composer indirilemedi: cURL veya allow_url_fopen etkin olmalıdır.');

$composer = __DIR__ . '/composer-installer.phar';
$url = 'https://getcomposer.org/download/latest-stable/composer.phar';
$data = false;
if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 120]);
    $data = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($status < 200 || $status >= 300) $data = false;
} else {
    $data = @file_get_contents($url);
}
if ($data === false || strlen($data) < 100000) page('Composer indirilemedi', 'Sunucu getcomposer.org adresine erişemedi. Hosting sağlayıcınızın dış bağlantı iznini kontrol etmesi gerekir.');
if (file_put_contents($composer, $data, LOCK_EX) === false) page('Dosya yazma hatası', 'Sunucu bu dizine dosya yazamıyor. Dizin izinlerini kontrol edin.');

$command = [PHP_BINARY, $composer, 'create-project', 'drupal/cms:' . CMS_VERSION, TARGET_DIR, '--no-interaction', '--prefer-dist'];
$descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$process = @proc_open($command, $descriptors, $pipes, __DIR__);
if (!is_resource($process)) page('Kurulum başlatılamadı', 'Sunucu Composer işlemini başlatamadı. Hosting sağlayıcınızdan PHP CLI/proc_open desteği isteyin.');
fclose($pipes[0]);
stream_set_blocking($pipes[1], false);
stream_set_blocking($pipes[2], false);
$log = '';
$start = time();
while (true) {
    $log .= stream_get_contents($pipes[1]);
    $log .= stream_get_contents($pipes[2]);
    $status = proc_get_status($process);
    if (!$status['running']) break;
    if (time() - $start > 900) {
        proc_terminate($process);
        page('Zaman aşımı', 'Kurulum 15 dakikayı aştığı için durduruldu. Sunucuda drupal-cms klasörü kısmen oluşmuş olabilir; klasörü incelemeden tekrar başlatmayın. Son çıktı: ' . substr($log, -5000));
    }
    usleep(250000);
}
$log .= stream_get_contents($pipes[1]);
$log .= stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($process);
@unlink($composer);

if ($exitCode !== 0 || !is_dir(TARGET_DIR . '/web')) {
    page('Kurulum tamamlanamadı', 'Composer çıkış kodu: ' . $exitCode . "\n\n" . substr($log, -7000));
}
page('Drupal CMS dosyaları kuruldu', "Drupal CMS " . CMS_VERSION . " dosyaları drupal-cms klasörüne indirildi.\n\nWeb kökü: drupal-cms/web\n\nŞimdi hosting panelinden alan adının belge kökünü bu klasöre yönlendirin. Ardından alan adınızı açıp Türkçe kurulum sihirbazını tamamlayın.\n\nGÜVENLİK: Bu PHP kurulum dosyasını sunucudan hemen silin.\n\nSon çıktı:\n" . substr($log, -3000), true);

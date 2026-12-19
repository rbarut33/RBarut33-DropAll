<?php
declare(strict_types=1);

/**
 * RBarut33-DropAll | Drupal CMS 2.3.1 PHP ZIP installer
 * Upload to public_html/install.php, open it, enter the one-time password.
 * No Composer, Git, SSH, PHP CLI or proc_open is used.
 */

const INSTALL_PASSWORD_SHA256 = '8a7f7c5b5f27c267af2b989bb7b339080a18a9d9166aeab4b8564b20c58a65b1';
const ARCHIVE_URL = 'https://github.com/rbarut33/RBarut33-DropAll/archive/refs/heads/main.zip';
const TARGET_DIR = __DIR__;
const MAX_ARCHIVE_BYTES = 1024 * 1024 * 1024; // 1 GiB safety limit

session_start();

function respond(string $message, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message . "\n";
    exit;
}

function progress(string $stage, int $percent, string $detail = ''): void {
    $line = $stage . ':' . max(0, min(100, $percent)) . ':' . $detail . "\n";
    echo $line;
    @ob_flush();
    flush();
}

function removeTree(string $path): void {
    if (is_link($path) || is_file($path)) {
        @unlink($path);
        return;
    }
    if (!is_dir($path)) return;
    foreach (scandir($path) ?: [] as $item) {
        if ($item === '.' || $item === '..') continue;
        removeTree($path . DIRECTORY_SEPARATOR . $item);
    }
    @rmdir($path);
}

function failInstall(string $message, string $archive = '', bool $removeTarget = false): never {
    if ($archive !== '' && is_file($archive)) @unlink($archive);
    if ($removeTarget) { /* Kök dizindeki mevcut dosyalar korunur; başarısız kurulumda yalnızca bu işlemde oluşturulan dosyalar ayrıca temizlenmelidir. */ }
    respond('ERROR:0:' . $message, 500);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(24));
    $csrf = htmlspecialchars($_SESSION['install_csrf'], ENT_QUOTES, 'UTF-8');
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="tr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Drupal CMS 2.3.1 Kurulumu</title>';
    echo '<style>body{font:16px system-ui;max-width:720px;margin:35px auto;padding:0 16px;color:#222}input,button{font:inherit;padding:12px;width:100%;box-sizing:border-box;margin:8px 0}button{background:#800020;color:white;border:0;border-radius:6px}pre{white-space:pre-wrap;background:#f3f3f3;padding:14px;border-radius:6px;min-height:100px}small{color:#555}</style>';
    echo '<h2>Drupal CMS 2.3.1 kurulumu</h2><p>GitHub deposundaki hazır dosyalar ZIP içindeki üst klasör atlanarak doğrudan bu dizine çıkarılacaktır.</p>';
    echo '<p>Kurulum Composer, Git, SSH, PHP CLI veya proc_open kullanmaz. Sunucuda PHP 8.3+, cURL ve ZipArchive gerekir.</p>';
    echo '<p><b>Önemli:</b> Dizin içinde Drupal dosyaları veya aynı adlı dosyalar varsa işlem durur; mevcut dosyalar korunur.</p>';
    echo '<form id="installer"><input type="hidden" name="csrf" value="' . $csrf . '"><label>Tek kullanımlık kurulum parolası</label><input type="password" name="password" required autocomplete="off"><button id="start" type="submit">Kurulumu başlat</button></form>';
    echo '<pre id="log">Kurulum başlatılmaya hazır.</pre><script>
    const form=document.getElementById("installer"),log=document.getElementById("log"),btn=document.getElementById("start");
    form.addEventListener("submit",async e=>{e.preventDefault();btn.disabled=true;log.textContent="Bağlantı kuruluyor…\\n";
      try{const r=await fetch(location.href,{method:"POST",body:new FormData(form)});if(!r.body)throw new Error("Sunucu canlı çıktı akışını desteklemiyor.");
        const reader=r.body.getReader(),decoder=new TextDecoder();let pending="";
        while(true){const x=await reader.read();if(x.done)break;pending+=decoder.decode(x.value,{stream:true});const lines=pending.split("\\n");pending=lines.pop();
          for(const line of lines){if(!line)continue;const p=line.split(":");const stage=p[0],pct=p[1],detail=p.slice(2).join(":");
            if(stage==="DOWNLOAD"||stage==="EXTRACT")log.textContent=stage==="DOWNLOAD"?"İndirme: "+pct+"%  "+detail+"\\n"+log.textContent:"Dosyalar açılıyor: "+pct+"%  "+detail+"\\n"+log.textContent;
            else log.textContent+=line+"\\n";
          }
        }
        if(pending)log.textContent+=pending+"\\n";
        if(!r.ok)btn.disabled=false;
      }catch(err){log.textContent+="HATA: "+err.message;btn.disabled=false;}
    });
    </script></html>';
    exit;
}

ignore_user_abort(true);
@set_time_limit(0);
while (ob_get_level() > 0) @ob_end_flush();
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('X-Accel-Buffering: no');

$csrf = (string)($_POST['csrf'] ?? '');
$password = (string)($_POST['password'] ?? '');
if (empty($_SESSION['install_csrf']) || !hash_equals($_SESSION['install_csrf'], $csrf)) {
    respond('ERROR:0:Oturum doğrulanamadı. Sayfayı yenileyip tekrar deneyin.', 403);
}
unset($_SESSION['install_csrf']);
if (!hash_equals(INSTALL_PASSWORD_SHA256, hash('sha256', $password))) {
    respond('ERROR:0:Kurulum parolası hatalı.', 403);
}
if (PHP_VERSION_ID < 80300) respond('ERROR:0:Drupal CMS 2.3.1 için PHP 8.3 veya üzeri gereklidir.', 500);
if (!extension_loaded('curl')) respond('ERROR:0:Sunucuda PHP cURL uzantısı etkin değil.', 500);
if (!class_exists('ZipArchive')) respond('ERROR:0:Sunucuda PHP ZipArchive uzantısı etkin değil.', 500);
if (!is_writable(__DIR__)) respond('ERROR:0:Kurulum dizinine yazma izni yok.', 500);
foreach (['web', 'vendor', 'composer.json', 'composer.lock'] as $marker) { if (file_exists(TARGET_DIR . DIRECTORY_SEPARATOR . $marker)) respond('ERROR:0:Bu dizinde Drupal dosyaları zaten bulunuyor. Hiçbir dosyaya dokunulmadı.', 409); }

$archive = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'rbarut33-drupal-' . bin2hex(random_bytes(8)) . '.zip';
$out = @fopen($archive, 'wb');
if (!$out) respond('ERROR:0:Geçici ZIP dosyası oluşturulamadı.', 500);

progress('DOWNLOAD', 0, 'GitHub deposuna bağlanılıyor');
$ch = curl_init(ARCHIVE_URL);
curl_setopt_array($ch, [
    CURLOPT_FILE => $out,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS => 5,
    CURLOPT_CONNECTTIMEOUT => 30,
    CURLOPT_TIMEOUT => 0,
    CURLOPT_FAILONERROR => true,
    CURLOPT_USERAGENT => 'RBarut33-Drupal-Installer/1.0',
    CURLOPT_NOPROGRESS => false,
    CURLOPT_XFERINFOFUNCTION => static function ($curl, float $downloadTotal, float $downloaded): int {
        static $last = -1;
        if ($downloadTotal > 0) {
            $pct = (int)floor(($downloaded / $downloadTotal) * 100);
            if ($pct !== $last) {
                $last = $pct;
                progress('DOWNLOAD', $pct, round($downloaded / 1048576, 1) . ' / ' . round($downloadTotal / 1048576, 1) . ' MB');
            }
            if ($downloadTotal > MAX_ARCHIVE_BYTES) return 1;
        }
        return 0;
    },
]);
$downloadOk = curl_exec($ch);
$curlError = curl_error($ch);
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$downloadSize = (int)curl_getinfo($ch, CURLINFO_SIZE_DOWNLOAD);
curl_close($ch);
fclose($out);

if ($downloadOk !== true || $httpCode < 200 || $httpCode >= 300 || $downloadSize < 1000 || $downloadSize > MAX_ARCHIVE_BYTES) {
    failInstall('GitHub ZIP indirilemedi. HTTP ' . $httpCode . ' / ' . $curlError, $archive);
}
progress('DOWNLOAD', 100, round($downloadSize / 1048576, 1) . ' MB tamamlandı');

$zip = new ZipArchive();
$opened = $zip->open($archive);
if ($opened !== true) failInstall('İndirilen dosya geçerli bir ZIP arşivi değil.', $archive);

if (!$zip->numFiles) {
    $zip->close();
    failInstall('ZIP arşivi boş.', $archive);
}

$total = $zip->numFiles;
$lastExtractPct = -1;
for ($i = 0; $i < $total; $i++) {
    $name = $zip->getNameIndex($i);
    if (!is_string($name) || $name === '' || str_contains($name, "\0")) {
        $zip->close();
        failInstall('ZIP içinde geçersiz dosya yolu bulundu.', $archive, true);
    }
    $name = str_replace('\\', '/', $name);
    if (str_starts_with($name, '/') || preg_match('/^[A-Za-z]:/', $name)) {
        $zip->close();
        failInstall('ZIP içinde güvenli olmayan mutlak dosya yolu bulundu.', $archive, true);
    }
    $parts = explode('/', $name);
    if (in_array('..', $parts, true)) {
        $zip->close();
        failInstall('ZIP içinde güvenli olmayan dosya yolu bulundu.', $archive, true);
    }

    // GitHub ZIP has one top-level folder: RBarut33-DropAll-main/
    if (count($parts) < 2) continue;
    array_shift($parts);
    $relative = implode('/', $parts);
    if ($relative === '') continue;

    $destination = TARGET_DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
    $isDirectory = str_ends_with($name, '/');
    if (!$isDirectory && $relative === 'install.php') continue;
    if (!$isDirectory && file_exists($destination)) {
        $zip->close();
        failInstall('Hedef dizinde aynı adlı dosya zaten var: ' . $relative . '. Mevcut dosyalar korunmuştur.', $archive);
    }
    if ($isDirectory) {
        if (!is_dir($destination) && !@mkdir($destination, 0755, true)) {
            $zip->close();
            failInstall('Klasör oluşturulamadı: ' . $relative, $archive, true);
        }
    } else {
        $parent = dirname($destination);
        if (!is_dir($parent) && !@mkdir($parent, 0755, true)) {
            $zip->close();
            failInstall('Üst klasör oluşturulamadı: ' . $relative, $archive, true);
        }
        $input = $zip->getStream($name);
        $output = @fopen($destination, 'wb');
        if (!$input || !$output) {
            if (is_resource($input)) fclose($input);
            if (is_resource($output)) fclose($output);
            $zip->close();
            failInstall('Dosya yazılamadı: ' . $relative, $archive, true);
        }
        $copied = stream_copy_to_stream($input, $output);
        fclose($input);
        fclose($output);
        if ($copied === false) {
            $zip->close();
            failInstall('Dosya çıkarılırken hata oluştu: ' . $relative, $archive, true);
        }
    }

    $pct = (int)floor((($i + 1) / $total) * 100);
    if ($pct !== $lastExtractPct) {
        $lastExtractPct = $pct;
        progress('EXTRACT', $pct, ($i + 1) . ' / ' . $total . ' öğe');
    }
}
$zip->close();
@unlink($archive);

$required = [
    'composer.json',
    'composer.lock',
    'vendor/autoload.php',
    'web/index.php',
    'web/core/lib/Drupal.php',
];
foreach ($required as $file) {
    if (!is_file(TARGET_DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file))) {
        failInstall('Kurulum doğrulaması başarısız. Eksik dosya: ' . $file, '', true);
    }
}

progress('EXTRACT', 100, 'Dosya kontrolü tamamlandı');
$selfDeleted = @unlink(__FILE__);
progress('DONE', 100, 'Drupal CMS 2.3.1 dosyaları doğrudan hedef dizine kuruldu.');
respond('SUCCESS:100:Kurulum tamamlandı. Alan adının belge kökünü ' . TARGET_DIR . '/web klasörüne yönlendirin. Kurulum dosyasının otomatik silinmesi: ' . ($selfDeleted ? 'başarılı' : 'başarısız; install.php dosyasını elle silin.'));

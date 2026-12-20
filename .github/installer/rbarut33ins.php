<?php
declare(strict_types=1);

/**
 * RBarut33Ins | Web platform and site installation tool
 * Upload to the target directory as rbarut33ins.php and open it in a browser.
 * A temporary access key protects Drupal setup and is removed when setup finishes.
 * No Composer, Git, SSH, PHP CLI or proc_open is used.
 */

$PLATFORMS = [
'dropall'=>['label'=>'DropAll','archive'=>'https://github.com/rbarut33/RBarut33-DropAll/archive/refs/heads/main.zip','home'=>'web/core/install.php'],
'wordpress'=>['label'=>'WordPress','archive'=>'https://wordpress.org/latest.zip','home'=>'wp-admin/install.php'],
'joomla'=>['label'=>'Joomla','archive'=>'https://downloads.joomla.org/cms/joomla6/6-2-2/Joomla_6-2-2-Stable-Full_Package.zip?format=zip','home'=>'installation/index.php'],
'processwire'=>['label'=>'ProcessWire','archive'=>'https://github.com/processwire/processwire/archive/refs/heads/master.zip','home'=>'install.php'],
];
function platformConfig(): array { global $PLATFORMS; $key=(string)($_SESSION['selected_platform']??'dropall'); return $PLATFORMS[$key]??$PLATFORMS['dropall']; }
function detectInstalledPlatforms(): array {
    $root = rtrim(TARGET_DIR, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    $markers = [
        'DropAll' => is_file($root . 'composer.json') && is_file($root . 'web' . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'install.php'),
        'WordPress' => is_file($root . 'wp-includes' . DIRECTORY_SEPARATOR . 'version.php') || is_file($root . 'wp-config.php'),
        'Joomla' => is_file($root . 'administrator' . DIRECTORY_SEPARATOR . 'manifests' . DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR . 'joomla.xml') || is_file($root . 'installation' . DIRECTORY_SEPARATOR . 'index.php') && is_file($root . 'libraries' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Version.php'),
        'ProcessWire' => is_file($root . 'wire' . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'ProcessWire.php'),
    ];
    return array_keys(array_filter($markers));
}
$installerDirectory = __DIR__;
$targetDirectory = (basename($installerDirectory) === 'web' && is_file($installerDirectory . DIRECTORY_SEPARATOR . 'index.php'))
    ? dirname($installerDirectory)
    : $installerDirectory;
define('TARGET_DIR', $targetDirectory);
const MAX_ARCHIVE_BYTES = 1024 * 1024 * 1024; // 1 GiB safety limit

$requestMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($requestMethod === 'POST') {
    $postedSessionId = (string)($_POST['rbarut33_sid'] ?? '');
    if ($postedSessionId === '' || !preg_match('/^[A-Za-z0-9,-]{16,128}$/', $postedSessionId)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit("Kurulum oturumu doğrulanamadı. Sayfayı yenileyip yeniden deneyin.\\n");
    }
    session_id($postedSessionId);
}
// Kurulum oturumu PHP tarafında tutulur; tarayıcı çerezi oluşturulmaz veya okunmaz.
ini_set('session.use_cookies', '0');
ini_set('session.use_only_cookies', '0');
ini_set('session.use_trans_sid', '0');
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

function runPreflight(): array {
    $checks = [];
    $documentRoot = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');
    $documentRootReal = $documentRoot !== '' ? realpath($documentRoot) : false;
    $installerDirReal = realpath(__DIR__);
    $isSiteDocumentRoot = $documentRootReal !== false
        && $installerDirReal !== false
        && rtrim($documentRootReal, DIRECTORY_SEPARATOR) === rtrim($installerDirReal, DIRECTORY_SEPARATOR);
    $rootDetail = $isSiteDocumentRoot
        ? 'Doğru konum: ' . basename(__DIR__)
        : 'index.php, alan adınızın yayın yaptığı dizinde olmalıdır. Örnek: public_html, htdocs, httpdocs, www veya wwwroot. Algılanan yayın dizini: ' . ($documentRoot !== '' ? $documentRoot : 'Sunucu tarafından bildirilmedi') . ' — dosyanın bulunduğu dizin: ' . __DIR__;
    $checks[] = ['Yayın dizininde bulunma', $isSiteDocumentRoot, $rootDetail];
    $checks[] = ['PHP 8.3 veya üzeri', PHP_VERSION_ID >= 80300, 'Mevcut: ' . PHP_VERSION];
    $checks[] = ['PHP cURL uzantısı', extension_loaded('curl'), extension_loaded('curl') ? 'Etkin' : 'Etkin değil'];
    $needsZip = true;
    $checks[] = ['PHP ZipArchive uzantısı', !$needsZip || class_exists('ZipArchive'), $needsZip ? (class_exists('ZipArchive') ? 'Etkin' : 'Etkin değil') : 'Eksik dosya kontrolünde gerekli değil'];
    $checks[] = ['Güvenli rastgele anahtar üretimi', function_exists('random_bytes'), function_exists('random_bytes') ? 'Destekleniyor' : 'Desteklenmiyor'];
    $checks[] = ['Oturum desteği', function_exists('session_start'), function_exists('session_start') ? 'Destekleniyor' : 'Desteklenmiyor'];
    $checks[] = ['Kurulum dizinine yazma izni', is_writable(TARGET_DIR), is_writable(TARGET_DIR) ? 'Yazılabilir' : 'Yazılamıyor'];

    $writeTest = TARGET_DIR . DIRECTORY_SEPARATOR . '.rbarut33-write-test-' . bin2hex(random_bytes(4));
    $written = @file_put_contents($writeTest, 'ok', LOCK_EX);
    $writeOk = $written === 2;
    if (is_file($writeTest)) @unlink($writeTest);
    $checks[] = ['Dosya oluşturma ve silme testi', $writeOk, $writeOk ? 'Başarılı' : 'Başarısız'];

    $networkOk = false;
    $networkDetail = 'Bağlantı kurulamadı';
    if (function_exists('curl_init')) {
        $checkUrl = platformConfig()['archive'];
        $ch = curl_init($checkUrl);
        curl_setopt_array($ch, [
            CURLOPT_NOBODY => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERAGENT => 'RBarut33-MultiPlatform-Installer/1.0',
            CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json'],
            CURLOPT_RETURNTRANSFER => true,
        ]);
        curl_exec($ch);
        $networkError = curl_error($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $networkOk = $http >= 200 && $http < 400;
        $networkDetail = $networkOk ? 'GitHub bağlantısı başarılı (HTTP ' . $http . ')' : 'HTTP ' . $http . ($networkError !== '' ? ' — ' . $networkError : '');
    }
    $checks[] = ['GitHub bağlantı testi', $networkOk, $networkDetail];

    $ok = true;
    foreach ($checks as $check) if (!$check[1]) $ok = false;
    return ['ok' => $ok, 'checks' => $checks];
}

function readOwnerRecoveryCode(): string {
    $file = TARGET_DIR . DIRECTORY_SEPARATOR . 'rbarut33-recovery.php';
    if (!is_file($file) || !is_readable($file)) return '';
    if (!defined('RBARUT33_RECOVERY_ACCESS')) define('RBARUT33_RECOVERY_ACCESS', true);
    $code = require $file;
    return is_string($code) ? trim($code) : '';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    unset($_SESSION['repair_mode'], $_SESSION['recovery_required'], $_SESSION['recovery_file_ready'], $_SESSION['install_key']);
    $defaultPlatform=strtolower((string)($_GET['platform']??'dropall'));
    if(!in_array($defaultPlatform,['dropall','wordpress','joomla','processwire'],true))$defaultPlatform='dropall';
    $_SESSION['selected_platform']=$defaultPlatform;
    $preflight = ['ok' => false, 'checks' => []];
    $initialInstalled = detectInstalledPlatforms();
    $initialInstalledJson = htmlspecialchars(json_encode($initialInstalled, JSON_UNESCAPED_UNICODE) ?: '[]', ENT_QUOTES, 'UTF-8');
    $_SESSION['install_csrf'] = bin2hex(random_bytes(24));
    $csrf = htmlspecialchars($_SESSION['install_csrf'], ENT_QUOTES, 'UTF-8');
    $sessionId = htmlspecialchars(session_id(), ENT_QUOTES, 'UTF-8');
    $generatedKey = htmlspecialchars((string)($_SESSION['install_key'] ?? ''), ENT_QUOTES, 'UTF-8');
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>RBarut33 Installer</title><link rel="icon" type="image/png" href="https://raw.githubusercontent.com/rbarut33/RBarut33-tema/main/assets/img/logo.png"><link rel="apple-touch-icon" href="https://raw.githubusercontent.com/rbarut33/RBarut33-tema/main/assets/img/logo.png">';
    echo '<style>
    *,*::before,*::after{box-sizing:border-box}
    html{min-height:100%;background:#FAF3E0}
    body{font-family:Georgia,"Times New Roman",serif;font-size:16px;line-height:1.5;width:min(100% - 24px,680px);margin:20px auto;padding:20px 16px;color:#29231f;background:#FAF3E0}
    h1,h2,h3{color:#800020;line-height:1.25;margin:0 0 12px}
    p{margin:9px 0 14px}
    form{width:100%;margin:0}
    .brand-header{display:flex;align-items:center;justify-content:center;gap:12px;margin:0 0 18px;padding:4px 0 14px;border-bottom:1px solid #e8c98a}\n    .brand-header img{display:block;width:58px;height:58px;object-fit:contain}\n    .brand-header span{font-family:Arial,sans-serif;font-size:25px;font-weight:800;letter-spacing:.2px;color:#800020}\n    .step{display:none}
    .step.active{display:block}
    .step-count{font-size:13px;color:#665b50;margin-bottom:10px}
    .panel{padding:15px;border:1px solid #e8c98a;border-radius:10px;background:#fffaf0;margin:12px 0}
    .actions{display:flex;gap:10px;margin-top:18px}
    .actions button{flex:1}
    input,select,button{display:block;width:100%;max-width:100%;min-height:46px;margin:8px 0 14px;padding:11px;border:1px solid #b9a98c;border-radius:7px;font:inherit;color:#29231f;background:#fffdf7}
    input[type=checkbox],input[type=radio]{display:inline-block;width:20px;min-height:20px;margin:0 8px 0 0;padding:0;vertical-align:middle;accent-color:#006400}
    .panel label{display:block;margin:9px 0}
    button{background:#800020;color:#fff;border:0;font-weight:700;cursor:pointer}
    button.secondary{background:#6c6259}
    button.green{background:#006400}
    button:disabled{opacity:.55;cursor:wait}
    .check-list{padding-left:22px;margin:12px 0}
    .check-list li{margin:7px 0}
    .progress-summary{position:sticky;top:0;z-index:5;background:#fffaf0;border:1px solid #e8c98a;border-radius:9px;padding:10px 12px;margin:12px 0}
    .progress-summary strong{display:block;color:#800020;font-size:15px}
    .progress-summary span{font-size:13px;color:#51483f}
    .stage{display:flex;justify-content:space-between;align-items:center;gap:10px;margin:15px 0 6px;font-weight:700;color:#006400}
    .stage-percent{flex:none;color:#800020;font-variant-numeric:tabular-nums}
    .track{height:10px;background:#e8c98a;border-radius:20px;overflow:hidden}
    .fill{height:100%;width:0;background:#006400;transition:width .15s}
    .log-head{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-top:14px}
    .log-head button{width:auto;min-height:38px;margin:6px 0;padding:8px 12px;font-size:13px}
    pre{white-space:pre-wrap;overflow-wrap:anywhere;background:#fffaf0;border:1px solid #e8c98a;padding:12px;border-radius:7px;min-height:80px;height:150px;max-height:150px;overflow-y:auto;overflow-x:hidden;font-size:12px;margin-top:6px;overscroll-behavior:contain}
    small{color:#555}
    .step-help{font-size:12px;color:#665b50;margin:0 0 10px}
    .step-help a{color:#800020;font-weight:700;text-decoration:underline;text-underline-offset:2px}
    .key-field{font-family:monospace;font-weight:bold;letter-spacing:.5px}
    .key-row{display:flex;gap:8px;align-items:stretch}
    .key-row input{flex:1;min-width:0}
    .key-row button{width:auto;min-width:104px;flex:none;margin:8px 0 14px}
    #keyVerifyMessage{padding:9px 11px;border-radius:7px;background:#fff1ed}
    @media(max-width:420px){.key-row{gap:6px}.key-row button{min-width:88px;padding:8px;font-size:14px}}
    .mode-choice{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:16px 0}
    .mode-choice button{min-height:48px;margin:0}
    .mode-card{border:1px solid #e8c98a;border-radius:12px;background:#fffaf0;padding:16px;margin:12px 0}
    .mode-card p{margin-bottom:0;color:#51483f}
    .platform-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-top:14px}
    .platform-choice{margin:0;min-height:150px;padding:14px 8px 12px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:9px;text-align:center;background:#fff;color:#29231f;border:1px solid #d8d8d8;border-radius:12px}
    .platform-icon{width:48px;height:48px;display:grid;place-items:center;border-radius:12px;background:#f3f4f6;font-size:29px;font-weight:800;line-height:1}
    .platform-name{font-size:15px;font-weight:700}
    .platform-choice .remove-platform{margin:2px 0 0;width:100%;padding:8px 5px;background:#8b1e1e;color:#fff;border:0;border-radius:7px;font-weight:700}
    .platform-choice.selected{border:2px solid #006400;background:#edf8ed;color:#006400}
    .platform-choice.is-disabled{opacity:.48;filter:grayscale(1);cursor:not-allowed;background:#f5f5f5;pointer-events:none}
    .platform-warning{padding:11px 12px;border:1px solid #e5b84b;border-radius:9px;background:#fff8df;color:#6b4b00;font-weight:700;margin:12px 0}
    @media(max-width:360px){.platform-list{gap:8px}.platform-choice{min-height:136px;padding:10px 6px}.platform-icon{width:42px;height:42px}}
    .modal-backdrop{position:fixed;inset:0;z-index:30;background:rgba(30,20,15,.42);display:flex;align-items:center;justify-content:center;padding:18px}
    .modal-backdrop[hidden]{display:none}
    .modal-panel{width:min(100%,340px);padding:16px;border:1px solid #e8c98a;border-radius:12px;background:#fffaf0;box-shadow:0 12px 40px rgba(0,0,0,.2)}
    .modal-panel p{margin:8px 0 14px}
    .modal-panel .actions button{margin:0}
    .danger{background:#8b1e1e!important}
    .success-mark{width:54px;height:54px;border-radius:50%;display:grid;place-items:center;background:#e7f4e8;color:#006400;font-size:30px;font-weight:bold;margin:10px 0}
    .step.active{animation:appear .16s ease-out}
    @keyframes appear{from{opacity:.65;transform:translateY(4px)}to{opacity:1;transform:none}}
    @media(max-width:520px){body{width:100%;margin:0;padding:16px 12px}.panel,.mode-card{padding:12px}.actions{gap:8px}.actions button,.mode-choice button{padding:10px 7px;font-size:14px}}
    </style></head><body>';
    echo '<header class="brand-header"><img src="https://raw.githubusercontent.com/rbarut33/RBarut33-tema/main/assets/img/logo.png" alt="RB"><span>Installer</span></header>';

    echo '<form id="installer" autocomplete="off"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="rbarut33_sid" value="' . $sessionId . '"><input type="hidden" id="selected_platform" name="selected_platform" value="' . htmlspecialchars($defaultPlatform, ENT_QUOTES, 'UTF-8') . '"><input type="hidden" id="initialInstalledPlatforms" value="' . $initialInstalledJson . '">';
    echo '<section class="step active" data-step="0"><div class="mode-card"><h3>Ne yapmak istiyorsunuz?</h3><p>Devam etmek istediğiniz işlemi seçin.</p><div class="mode-choice"><button type="button" id="chooseInstall">Yüklemek</button><button type="button" id="chooseRemove" class="danger">Kaldırmak</button></div></div></section>';
    echo '<section class="step" data-step="1"><div class="step-count">KURULUM SEÇİMİ</div><div class="platform-warning" id="platformWarning" hidden>Yükleme yapabilmek için öncelikle yüklü olan sistemi kaldırmanız gerekiyor.</div><h3>Platform seçin</h3><div class="platform-list" id="platformList"><div class="platform-choice" role="button" tabindex="0" data-platform="dropall"><span class="platform-icon" aria-hidden="true">D</span><span class="platform-name">DropAll</span></div><div class="platform-choice" role="button" tabindex="0" data-platform="wordpress"><span class="platform-icon" aria-hidden="true">W</span><span class="platform-name">WordPress</span></div><div class="platform-choice" role="button" tabindex="0" data-platform="joomla"><span class="platform-icon" aria-hidden="true">J</span><span class="platform-name">Joomla</span></div><div class="platform-choice" role="button" tabindex="0" data-platform="processwire"><span class="platform-icon" aria-hidden="true">P</span><span class="platform-name">ProcessWire</span></div></div><button type="button" id="runPreflight" hidden>Sunucu kontrollerini yeniden yap</button><ul class="check-list" id="preflightChecks" hidden><li>Sunucu kontrolü başlatılıyor...</li></ul><p id="preflightStatus" role="status" hidden></p><button type="button" class="next" data-next="2" id="preflightNext" disabled>İleri</button></section>';
    echo '<div id="platformConfirm" class="modal-backdrop" hidden><div class="modal-panel" role="dialog" aria-modal="true" aria-labelledby="platformConfirmTitle"><b id="platformConfirmTitle">Kurulum seçimini değiştirmek istiyor musunuz?</b><p id="platformConfirmText"></p><div class="actions"><button type="button" class="secondary" id="cancelPlatformChange">Vazgeç</button><button type="button" id="confirmPlatformChange">Evet, değiştir</button></div></div></div>';
    echo '<section class="step" data-step="2"><div class="step-count">AŞAMA 2 / 4</div><p class="step-help">Seçilen platform: <strong id="selectedPlatformStep2">DropAll</strong></p><h3>Kurulum erişim anahtarı</h3><p>Kuruluma geçmeden önce anahtarı kopyalayıp doğrulama alanına yapıştırın.</p>';
    
    echo '<div class="panel" id="recoveryPanel" hidden><b>Mevcut site için sahiplik doğrulaması</b><p>Hosting dosya yöneticisinde proje ana dizinindeki <code>rbarut33-recovery.php</code> dosyasına tanımladığınız kurtarma kodunu girin.</p><label for="recovery_code">Site sahibinin kurtarma kodu</label><input id="recovery_code" name="recovery_code" type="password" autocomplete="off" placeholder="Kurtarma kodu"></div>';
    echo '<label for="generated_key">Yeni kurulum erişim anahtarı</label><div class="key-row"><input class="key-field" id="generated_key" type="text" value="" readonly><button type="button" id="copyKey" class="green">Kopyala</button></div>';
    echo '<label for="verify_key">Doğrulamak için buraya yapıştır</label><div class="key-row"><input id="verify_key" name="verify_key" type="text" autocomplete="off" spellcheck="false" placeholder="Kopyaladığınız anahtarı buraya yapıştırın"><button type="button" id="pasteKey" class="secondary">Yapıştır</button></div><p id="keyVerifyMessage" role="status" style="color:#a00000;font-weight:bold">Kurulum henüz doğrulanmadı. Önce anahtarı kopyalayıp doğrulama alanına yapıştırın.</p><small>Bu anahtar yalnızca kurulum oturumu için kullanılır.</small>';
    echo '<div class="panel"><b>Kurulum</b><p>Yalnızca boş yayın dizinine tam kurulum paketi aktarılır. Mevcut bir platformun üzerine yazılmaz.</p>';
    echo '<p><strong>Yükleyici korunur.</strong> Kurulum tamamlandığında da rbarut33ins.php aynı konumda kalır; kaldırma işlemi sırasında da silinmez.</p></div>';
    echo '<div class="actions"><button type="button" class="secondary back" data-back="1">Geri</button><button type="button" class="next" data-next="3">Kuruluma geç</button></div></section>';
    echo '<section class="step" data-step="3"><div class="step-count">AŞAMA 3 / 4</div><p class="step-help">Kurulacak platform: <strong id="selectedPlatformStep3">DropAll</strong></p><h3>Dosyaların kontrolü ve aktarılması</h3>';
    echo '<p>Seçilen platformun tam ZIP paketi indirilir, güvenli biçimde açılır ve temel kurulum dosyaları doğrulanır. Bu aşamada sayfayı kapatmayın.</p>';
    echo '<div class="progress-summary" id="progressSummary"><strong id="currentProgress">Henüz başlamadı · %0</strong><span id="currentDetail">Kurulum başlatıldığında işlem durumu burada sabit olarak gösterilir.</span></div>';
    echo '<div class="stage"><span>1. Paket veya eksik dosyaları indirme</span><span class="stage-percent" id="downloadPct">%0</span></div><div class="track"><div class="fill" id="downloadBar"></div></div><div class="stage"><span>2. Dosyaları hedef dizine yerleştirme</span><span class="stage-percent" id="extractPct">%0</span></div><div class="track"><div class="fill" id="extractBar"></div></div><div class="stage"><span>3. Temel dosyaları doğrulama</span><span class="stage-percent" id="verifyPct">%0</span></div><div class="track"><div class="fill" id="verifyBar"></div></div>';
    echo '<div class="actions"><button type="button" class="secondary back" data-back="2" id="backToOptions">Geri</button><button id="start" type="submit">Kurulumu başlat</button></div><div class="log-head"><b>İşlem kayıtları</b><button type="button" id="copyLogs" class="secondary">Hata kayıtlarını kopyala</button></div><pre id="log">Kurulum başlatılmaya hazır.</pre></section>';
    echo '<section class="step" data-step="5"><input type="hidden" name="confirm_remove" value="yes"><div class="step-count">KALDIRMA İŞLEMİ</div><div class="mode-card"><h3>Kaldırmayı başlatmak istiyor musunuz?</h3><p>Bu işlem, bu kurulum aracının bulunduğu yayın dizinindeki dosya ve klasörleri kaldırır. İşlem geri alınamaz.</p></div><div class="progress-summary" id="removeProgress" hidden><strong id="removeProgressTitle">Temizleniyor... %0</strong><span id="removeProgressDetail">Silme işlemi bekleniyor.</span><div class="track"><div class="fill" id="removeProgressBar"></div></div></div><div class="actions"><button type="button" class="secondary" id="backFromRemove">Geri</button><button type="button" class="danger" id="confirmRemove">Kaldırmayı başlat</button></div><pre id="removeLog" hidden></pre></section>';
    echo '<section class="step" data-step="6"><div class="success-mark">✓</div><h3 style="color:#006400">Kaldırma işlemi tamamlandı.</h3><p>Yeni bir platform yüklemek için devam edebilirsiniz.</p><button type="button" id="selectNewPlatform">Yeni platform seç</button></section>';
    echo '<section class="step" data-step="4"><div class="step-count">AŞAMA 4 / 4</div><h3 style="color:#006400">Tebrikler, <span id="installedPlatformName">DropAll</span> kuruldu!</h3><p><strong id="installedPlatformSummary">DropAll</strong> platformunun tam kurulum paketi yayın dizinine aktarıldı. Kurulumu tamamlamak için platformun kendi kurulum sihirbazını açın.</p><p class="step-help">Yükleyici dosyası rbarut33ins.php korundu.</p><button type="button" id="goSite">Kurulum sihirbazını aç</button><p class="step-help">Kurulum sihirbazı açılmazsa işlem kayıtlarını kontrol edin.</p></section>';
    echo '</form>';
    echo '<script>
    const form=document.getElementById("installer"),log=document.getElementById("log"),btn=document.getElementById("start");
    const steps=[...document.querySelectorAll(".step")];
    const bars={DOWNLOAD:document.getElementById("downloadBar"),EXTRACT:document.getElementById("extractBar"),VERIFY:document.getElementById("verifyBar")};
    const pctLabels={DOWNLOAD:document.getElementById("downloadPct"),EXTRACT:document.getElementById("extractPct"),VERIFY:document.getElementById("verifyPct")};
    const progressTitle=document.getElementById("currentProgress"),progressDetail=document.getElementById("currentDetail");
    const actionField=document.createElement("input");actionField.type="hidden";actionField.name="action";actionField.value="install";form.appendChild(actionField);
    const platformField=document.getElementById("selected_platform"),platformModal=document.getElementById("platformConfirm");
    let selectedPlatform=platformField.value,pendingPlatform="";
    const platformNames={dropall:"DropAll",wordpress:"WordPress",joomla:"Joomla",processwire:"ProcessWire"};
    const initialInstalled=JSON.parse(document.getElementById("initialInstalledPlatforms").value||"[]");
    function applyInstalledState(names){const installedMap={"DropAll":"dropall","WordPress":"wordpress","Joomla":"joomla","ProcessWire":"processwire"};const installedKey=names&&names.length?installedMap[names[0]]||"":"";const warning=document.getElementById("platformWarning"),next=document.getElementById("preflightNext");warning.hidden=!(names&&names.length);document.querySelectorAll(".platform-choice").forEach(b=>{const isInstalled=b.dataset.platform===installedKey;const otherInstalled=!!installedKey&&!isInstalled;b.classList.toggle("is-disabled",otherInstalled);b.setAttribute("aria-disabled",otherInstalled?"true":"false");b.tabIndex=otherInstalled?-1:0;let old=b.querySelector(".remove-platform");if(old)old.remove();if(isInstalled){const rm=document.createElement("button");rm.type="button";rm.className="remove-platform";rm.textContent="Kaldır";rm.addEventListener("click",e=>{e.stopPropagation();showStep(5);});b.appendChild(rm);}});next.disabled=!!(names&&names.length);}
    applyInstalledState(initialInstalled);
    function paintPlatform(){document.querySelectorAll(".platform-choice").forEach(b=>{const on=b.dataset.platform===selectedPlatform;b.classList.toggle("selected",on);b.textContent=(on?"✓ ":"○ ")+platformNames[b.dataset.platform];});["selectedPlatformStep2","selectedPlatformStep3","installedPlatformName","installedPlatformSummary"].forEach(id=>{const el=document.getElementById(id);if(el)el.textContent=platformNames[selectedPlatform];});}
    document.querySelectorAll(".platform-choice").forEach(b=>{const choose=()=>{if(b.classList.contains("is-disabled"))return;const next=b.dataset.platform;if(next===selectedPlatform)return;pendingPlatform=next;document.getElementById("platformConfirmText").textContent=platformNames[next]+" seçeneğine geçilecek. Önceki seçim değiştirilecek.";platformModal.hidden=false;};b.addEventListener("click",choose);b.addEventListener("keydown",e=>{if(e.key==="Enter"||e.key===" "){e.preventDefault();choose();}});});
    document.getElementById("cancelPlatformChange").addEventListener("click",()=>{pendingPlatform="";platformModal.hidden=true;paintPlatform();});
    document.getElementById("confirmPlatformChange").addEventListener("click",()=>{if(pendingPlatform){selectedPlatform=pendingPlatform;platformField.value=selectedPlatform;paintPlatform();}pendingPlatform="";platformModal.hidden=true;document.getElementById("preflightChecks").innerHTML="<li>Yeni seçim için kontrol başlatılmaya hazır.</li>";document.getElementById("preflightStatus").textContent="";document.getElementById("preflightNext").disabled=true;});
    paintPlatform();
    document.getElementById("chooseInstall").addEventListener("click",()=>{if(initialInstalled.length){applyInstalledState(initialInstalled);showStep(1);}else{showStep(1);document.getElementById("runPreflight").click();}});
    document.getElementById("selectNewPlatform").addEventListener("click",()=>window.location.reload());
    document.getElementById("runPreflight").addEventListener("click",async()=>{
      const button=document.getElementById("runPreflight");button.disabled=true;button.textContent="Kontrol ediliyor...";
      try{
        const data=new FormData(form);data.set("action","preflight");
        const response=await fetch(location.href,{method:"POST",body:data,cache:"no-store"});
        const result=await response.json();
        const list=document.getElementById("preflightChecks");list.innerHTML="";
        (result.checks||[]).forEach(check=>{const li=document.createElement("li");li.style.color=check[1]?"#006400":"#a00000";li.textContent=(check[1]?"✓ ":"✗ ")+check[0]+": "+check[2];list.appendChild(li);});
        applyInstalledState(result.installed_platforms||[]);
        document.getElementById("preflightStatus").textContent=result.installed_platforms&&result.installed_platforms.length?"Kurulu platform bulundu. Önce kaldırma işlemini kullanın.":(result.ok?"Bütün ön kontroller başarılı.":"Bazı kontroller tamamlanamadı. Eksik koşulları giderip yeniden deneyin.");
        document.getElementById("preflightStatus").style.color=result.ok?"#006400":"#a00000";
        document.getElementById("preflightNext").disabled=!result.ok;
        if(result.install_key)keyField.value=result.install_key;
        document.getElementById("recoveryPanel").hidden=!result.recovery_required;
        if(result.recovery_required){document.getElementById("recovery_code").required=true;}
      }catch(error){document.getElementById("preflightStatus").textContent="Kontrol yapılamadı: "+error.message;}
      finally{button.disabled=false;button.textContent="Sunucu kontrollerini başlat";}
    });
    document.getElementById("chooseRemove").addEventListener("click",()=>showStep(5));
    if(initialInstalled.length){document.getElementById("preflightStatus").textContent="Kurulu platform otomatik tespit edildi.";document.getElementById("preflightChecks").innerHTML="<li>Kurulu platform: "+initialInstalled.join(", ")+"</li>";showStep(1);}
    else{showStep(1);document.getElementById("runPreflight").click();}
    document.getElementById("backFromRemove").addEventListener("click",()=>showStep(0));
    document.getElementById("confirmRemove").addEventListener("click",async()=>{
      const button=document.getElementById("confirmRemove"),box=document.getElementById("removeProgress"),title=document.getElementById("removeProgressTitle"),detail=document.getElementById("removeProgressDetail"),bar=document.getElementById("removeProgressBar"),logBox=document.getElementById("removeLog");
      button.disabled=true;button.textContent="Temizleniyor...";document.getElementById("backFromRemove").disabled=true;box.hidden=false;logBox.hidden=false;logBox.textContent="Kaldırma işlemi başlatıldı.\\n";
      actionField.value="remove";
      try{
        const response=await fetch(location.href,{method:"POST",body:new FormData(form),cache:"no-store"});
        if(!response.body)throw new Error("Sunucu ilerleme akışını desteklemiyor.");
        const reader=response.body.getReader(),decoder=new TextDecoder();let pending="",done=false;
        while(true){const part=await reader.read();if(part.done)break;pending+=decoder.decode(part.value,{stream:true});const rows=pending.split("\\n");pending=rows.pop();
          for(const row of rows){if(!row)continue;logBox.textContent+=row+"\\n";logBox.scrollTop=logBox.scrollHeight;
            if(row.startsWith("REMOVE:")){const bits=row.split(":"),pct=Math.max(0,Math.min(100,Number(bits[1])||0));title.textContent="Temizleniyor... %"+pct;detail.textContent=bits.slice(2).join(":");bar.style.width=pct+"%";}
            if(row.startsWith("SUCCESS:"))done=true;
            if(row.startsWith("ERROR:"))throw new Error(row.replace(/^ERROR:[^:]*:/,""));
          }
        }
        if(pending.startsWith("SUCCESS:"))done=true;
        if(!response.ok||!done)throw new Error(pending.replace(/^ERROR:[^:]*:/,"")||"Kaldırma işlemi tamamlanamadı.");
        title.textContent="Temizleme tamamlandı · %100";bar.style.width="100%";detail.textContent="Dosya ve klasörlerin kaldırılması tamamlandı.";showStep(6);
      }catch(error){button.disabled=false;button.textContent="Yeniden dene";document.getElementById("backFromRemove").disabled=false;title.textContent="Temizleme durdu";detail.textContent=error.message;logBox.textContent+="HATA: "+error.message;}
      finally{actionField.value="install";}
    });
    const stageNames={DOWNLOAD:"Paket veya eksik dosyalar indiriliyor",EXTRACT:"Dosyalar hedef dizine yerleştiriliyor",VERIFY:"Temel dosyalar doğrulanıyor",DONE:"Kurulum tamamlandı"};
    function updateProgress(stage,pct,detail){const value=Math.max(0,Math.min(100,pct));if(bars[stage]){bars[stage].style.width=value+"%";pctLabels[stage].textContent=value+"%";}if(progressTitle)progressTitle.textContent=(stageNames[stage]||stage)+" · %"+value;if(progressDetail)progressDetail.textContent=detail||"İşlem sürüyor.";}

    const copyButton=document.getElementById("copyKey"),keyField=document.getElementById("generated_key");
    const verifyField=document.getElementById("verify_key"),pasteButton=document.getElementById("pasteKey"),verifyMessage=document.getElementById("keyVerifyMessage");
    let keyVerified=false;
    const keyContinue=document.querySelector(".step[data-step=\"2\"] .next");
    if(keyContinue)keyContinue.disabled=true;
    function checkKey(){keyVerified=!!(keyField&&verifyField&&verifyField.value.trim()===keyField.value);if(keyContinue)keyContinue.disabled=!keyVerified;if(verifyMessage){verifyMessage.textContent=keyVerified?"Erişim anahtarı doğrulandı. Kuruluma güvenle devam edebilirsiniz.":"Kurulum başlatılmadı. Lütfen önce kodu kopyalayıp gerekli yere yapıştırarak kopyaladığınızı doğrulayın.";verifyMessage.style.color=keyVerified?"#006400":"#a00000";verifyMessage.style.background=keyVerified?"#edf8ed":"#fff1ed";}}
    function showStep(n){if(n===3&&!keyVerified){if(verifyMessage)verifyMessage.textContent="Kurulum başlatılmadı. Kodu kopyalamayı unuttuğunuz veya doğrulama alanına yapıştırmadığınız için devam edilemiyor. Lütfen önce kodu kopyalayıp gerekli yere yapıştırarak kopyaladığınızı doğrulayın.";return;}steps.forEach(s=>s.classList.toggle("active",Number(s.dataset.step)===n));window.scrollTo({top:0,behavior:"smooth"});}
    document.querySelectorAll(".next").forEach(b=>b.addEventListener("click",()=>showStep(Number(b.dataset.next))));
    if(verifyField){verifyField.addEventListener("input",checkKey);verifyField.addEventListener("paste",()=>setTimeout(checkKey,0));}
    if(pasteButton&&verifyField){pasteButton.addEventListener("click",async()=>{try{if(navigator.clipboard&&window.isSecureContext){verifyField.value=await navigator.clipboard.readText();verifyField.focus();checkKey();}else{verifyField.focus();verifyMessage.textContent="Panonuz otomatik okunamıyor. Alana basılı tutup Yapıştır seçeneğini kullanın.";}}catch(err){verifyField.focus();verifyMessage.textContent="Panoya erişilemedi. Doğrulama alanına basılı tutup Yapıştır seçeneğini kullanın.";}});}
    document.querySelectorAll(".back").forEach(b=>b.addEventListener("click",()=>showStep(Number(b.dataset.back))));
    function addLine(s){if(log){log.textContent+=s+"\\n";log.scrollTop=log.scrollHeight;}}
    const copyLogsButton=document.getElementById("copyLogs");
    if(copyLogsButton){copyLogsButton.addEventListener("click",async()=>{const textToCopy=log?log.textContent:"";try{if(navigator.clipboard&&window.isSecureContext){await navigator.clipboard.writeText(textToCopy);}else{const temp=document.createElement("textarea");temp.value=textToCopy;temp.style.position="fixed";temp.style.opacity="0";document.body.appendChild(temp);temp.select();const ok=document.execCommand("copy");temp.remove();if(!ok)throw new Error("Kopyalama başarısız");}copyLogsButton.textContent="Kayıtlar kopyalandı";}catch(err){if(log){log.focus();const range=document.createRange();range.selectNodeContents(log);const selection=window.getSelection();selection.removeAllRanges();selection.addRange(range);}copyLogsButton.textContent="Kayıtları seçin";}});}
    if(copyButton&&keyField){copyButton.addEventListener("click",async()=>{try{if(navigator.clipboard&&window.isSecureContext){await navigator.clipboard.writeText(keyField.value);}else{keyField.focus();keyField.select();keyField.setSelectionRange(0,keyField.value.length);if(!document.execCommand("copy"))throw new Error("Kopyalama desteklenmiyor");}copyButton.textContent="Kopyalandı";if(verifyMessage)verifyMessage.textContent="Kod kopyalandı. Şimdi yan taraftaki doğrulama alanına yapıştırın.";if(verifyField)verifyField.focus();}catch(err){keyField.focus();keyField.select();keyField.setSelectionRange(0,keyField.value.length);addLine("Anahtar seçildi. Cihazınızın Kopyala komutunu kullanın.");if(verifyMessage)verifyMessage.textContent="Kopyalama tamamlanamadı. Anahtarı seçip cihazınızın Kopyala komutunu kullanın, ardından doğrulama alanına yapıştırın.";}});}
    function goToSite(){const paths={dropall:"web/core/install.php",wordpress:"wp-admin/install.php",joomla:"installation/index.php",processwire:"install.php"};window.location.href=new URL(paths[platformField.value]||paths.dropall,window.location.href).href;}
    document.getElementById("goSite").addEventListener("click",goToSite);
    form.addEventListener("submit",async e=>{e.preventDefault();if(!btn)return;actionField.value="install";btn.disabled=true;document.getElementById("backToOptions").disabled=true;log.textContent="Sunucuya bağlanılıyor.\\n";
      try{
        const r=await fetch(location.href,{method:"POST",body:new FormData(form),cache:"no-store"});
        if(!r.body)throw new Error("Sunucu canlı çıktı akışını desteklemiyor.");
        const reader=r.body.getReader(),decoder=new TextDecoder();let pending="",success=false;
        while(true){
          const x=await reader.read();if(x.done)break;
          pending+=decoder.decode(x.value,{stream:true});
          const lines=pending.split("\\n");pending=lines.pop();
          for(const line of lines){
            if(!line)continue;
            const p=line.split(":");const stage=p[0],pct=Math.max(0,Math.min(100,Number(p[1])||0)),detail=p.slice(2).join(":");
            if(bars[stage]){updateProgress(stage,pct,detail);addLine((stageNames[stage]||stage)+": "+pct+"% — "+detail);}
            else{addLine(line);if(stage==="SUCCESS"){success=true;updateProgress("DONE",100,detail||"Bütün kurulum adımları tamamlandı.");}if(stage==="ERROR"){success=false;if(progressTitle)progressTitle.textContent="Kurulum durdu · Hata";if(progressDetail)progressDetail.textContent=detail;}}
          }
        }
        if(pending){addLine(pending);if(pending.startsWith("SUCCESS:")){success=true;updateProgress("DONE",100,"Bütün kurulum adımları tamamlandı.");}if(pending.startsWith("ERROR:")){success=false;if(progressTitle)progressTitle.textContent="Kurulum durdu · Hata";if(progressDetail)progressDetail.textContent=pending;}}
        if(!r.ok||!success){addLine("Kurulum tamamlanamadı. Hata satırını inceleyin. Kayıtları kopyalayıp destek talebinize ekleyebilirsiniz.");if(progressTitle)progressTitle.textContent="Kurulum tamamlanamadı";if(progressDetail)progressDetail.textContent="Ayrıntılar aşağıdaki kaydırılabilir işlem kayıtlarında. Kopyalama düğmesini kullanabilirsiniz.";btn.disabled=false;document.getElementById("backToOptions").disabled=false;}
        else{showStep(4);}
      }catch(err){addLine("HATA: "+err.message);if(progressTitle)progressTitle.textContent="Bağlantı veya aktarım hatası";if(progressDetail)progressDetail.textContent=err.message+" — Hata kayıtlarını kopyalayabilirsiniz.";btn.disabled=false;document.getElementById("backToOptions").disabled=false;}
    });
    </script></html>';    exit;
}

ignore_user_abort(true);
@set_time_limit(0);
while (ob_get_level() > 0) @ob_end_flush();
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('X-Accel-Buffering: no');

if (($_POST['action'] ?? '') === 'preflight') {
    $requestedPlatform=strtolower((string)($_POST['selected_platform']??'dropall'));
    if(!in_array($requestedPlatform,['dropall','wordpress','joomla','processwire'],true))respond('ERROR:0:Geçersiz platform seçimi.',400);
    $_SESSION['selected_platform']=$requestedPlatform;
    $preflightCsrf = (string)($_POST['csrf'] ?? '');
    if (empty($_SESSION['install_csrf']) || !hash_equals($_SESSION['install_csrf'], $preflightCsrf)) respond('ERROR:0:Oturum doğrulanamadı.', 403);
    $installed=detectInstalledPlatforms();
    $preflight=runPreflight();
    if($installed){$preflight['checks'][]=['Mevcut platform kontrolü',false,implode(', ',$installed).' dosyaları bulundu. Önce Kaldırmak işlemini kullanın.'];$preflight['ok']=false;}
    else{$preflight['checks'][]=['Mevcut platform kontrolü',true,'Kurulu platform tespit edilmedi.'];}
    $_SESSION['recovery_required']=false;
    if($preflight['ok'])$_SESSION['install_key']=bin2hex(random_bytes(32));
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>$preflight['ok'],'checks'=>$preflight['checks'],'installed_platforms'=>$installed,'install_key'=>$_SESSION['install_key']??'','recovery_required'=>false],JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_POST['action'] ?? '') === 'remove') {
    $removeCsrf = (string)($_POST['csrf'] ?? '');
    if (empty($_SESSION['install_csrf']) || !hash_equals($_SESSION['install_csrf'], $removeCsrf)) {
        respond('ERROR:0:Oturum doğrulanamadı. Sayfayı yenileyip tekrar deneyin.', 403);
    }
    unset($_SESSION['install_csrf']);
    if (($_POST['confirm_remove'] ?? '') !== 'yes') {
        respond('ERROR:0:Kaldırma işlemi onaylanmadı.', 400);
    }
    $root = realpath(TARGET_DIR);
    $documentRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($root === false || $documentRoot === false || rtrim($root, DIRECTORY_SEPARATOR) !== rtrim($documentRoot, DIRECTORY_SEPARATOR)) {
        respond('ERROR:0:Güvenlik doğrulaması başarısız. Yalnızca yayın dizinindeki içerik kaldırılabilir.', 403);
    }
    $items = [];
    $collect = static function(string $path) use (&$collect, &$items): void {
        if (is_dir($path) && !is_link($path)) {
            foreach (scandir($path) ?: [] as $child) {
                if ($child === '.' || $child === '..') continue;
                $collect($path . DIRECTORY_SEPARATOR . $child);
            }
        }
        $items[] = $path;
    };
    $installerPath = realpath(__FILE__);
    foreach (scandir(TARGET_DIR) ?: [] as $item) {
        if ($item === '.' || $item === '..') continue;
        $itemPath = TARGET_DIR . DIRECTORY_SEPARATOR . $item;
        // Kurulum aracı kendisini silmez; böylece boş dizinde tekrar çalıştırılabilir.
        if ($installerPath !== false && realpath($itemPath) === $installerPath) continue;
        $collect($itemPath);
    }
    $total = count($items);
    if ($total === 0) {
        echo "REMOVE:100:Temizlenecek başka dosya veya klasör yok; yayın dizini zaten boş.\n";
        @ob_flush(); flush();
        respond('SUCCESS:100:Yayın dizini zaten boş; kaldırılacak içerik bulunamadı.');
    }
    $removed = 0;
    $failed = [];
    foreach ($items as $path) {
        $ok = (is_dir($path) && !is_link($path)) ? @rmdir($path) : @unlink($path);
        if (!$ok && file_exists($path)) {
            $failed[] = $path;
        } else {
            $removed++;
        }
        $remaining = $total - $removed - count($failed);
        $percent = (int)floor((($removed + count($failed)) / $total) * 100);
        echo 'REMOVE:' . $percent . ':' . $removed . ' / ' . $total . ' öğe kaldırıldı; ' . $remaining . ' öğe kaldı; başarısız: ' . count($failed) . "\n";
        @ob_flush(); flush();
    }
    if ($failed) {
        $first = str_replace(TARGET_DIR . DIRECTORY_SEPARATOR, '', $failed[0]);
        respond('ERROR:0:' . count($failed) . ' öğe kaldırılamadı. İlk sorunlu öğe: ' . $first, 500);
    }
    respond('SUCCESS:100:Kaldırma işlemi tamamlandı. Kurulum aracı korundu.');
}

$csrf = (string)($_POST['csrf'] ?? '');
if (empty($_SESSION['install_csrf']) || !hash_equals($_SESSION['install_csrf'], $csrf)) {
    respond('ERROR:0:Oturum doğrulanamadı. Sayfayı yenileyip tekrar deneyin.', 403);
}
unset($_SESSION['install_csrf']);
$installKey = (string)($_SESSION['install_key'] ?? '');
if ($installKey === '' || !preg_match('/^[a-f0-9]{64}$/', $installKey)) {
    respond('ERROR:0:Kurulum erişim anahtarı oturumda bulunamadı. Sayfayı yenileyip yeniden deneyin.', 403);
}
if (!empty($_SESSION['recovery_required'])) {
    $ownerCode = readOwnerRecoveryCode();
    $submittedRecoveryCode = trim((string)($_POST['recovery_code'] ?? ''));
    if ($ownerCode === '' || $submittedRecoveryCode === '' || !hash_equals($ownerCode, $submittedRecoveryCode)) {
        respond('ERROR:0:Site sahipliği doğrulanamadı. rbarut33-recovery.php dosyasındaki kurtarma kodunu kontrol edin.', 403);
    }
}
$verifiedKey = trim((string)($_POST['verify_key'] ?? ''));
if ($verifiedKey === '' || !hash_equals($installKey, $verifiedKey)) {
    respond('ERROR:0:Kurulum başlatılmadı. Erişim kodunu kopyalayıp doğrulama alanına yapıştırarak kopyaladığınızı doğrulayın.', 403);
}
$alreadyInstalled = detectInstalledPlatforms();
if ($alreadyInstalled) respond('ERROR:0:Kurulu platform bulundu: ' . implode(', ', $alreadyInstalled) . '. Yeni kurulum engellendi. Önce Kaldırmak işlemini kullanın.', 409);
$preflight = runPreflight();
if (!$preflight['ok']) {
    $failed = [];
    foreach ($preflight['checks'] as $check) if (!$check[1]) $failed[] = $check[0] . ': ' . $check[2];
    respond('ERROR:0:Kurulum ön testleri başarısız: ' . implode(' | ', $failed), 500);
}
$repairMode=false;
$selectedPlatform=strtolower((string)($_SESSION['selected_platform']??$_POST['selected_platform']??'dropall'));
if(!in_array($selectedPlatform,['dropall','wordpress','joomla','processwire'],true))respond('ERROR:0:Geçersiz platform seçimi.',400);
$platform=$PLATFORMS[$selectedPlatform];
unset($_SESSION['install_key']);
unset($_SESSION['repair_mode']);
unset($_SESSION['recovery_required']);
unset($_SESSION['recovery_file_ready']);

if (PHP_VERSION_ID < 80300) respond('ERROR:0:Bu kurulum aracı için PHP 8.3 veya üzeri gereklidir.', 500);
if (!extension_loaded('curl')) respond('ERROR:0:Sunucuda PHP cURL uzantısı etkin değil.', 500);
if (!function_exists('json_decode')) respond('ERROR:0:Sunucuda JSON desteği etkin değil.', 500);
if (!is_writable(TARGET_DIR)) respond('ERROR:0:Kurulum dizinine yazma izni yok.', 500);
if ($repairMode) {
progress('DOWNLOAD', 0, 'GitHub deposundaki güncel dosya listesi alınıyor');

$treeHandle = curl_init(TREE_URL);
curl_setopt_array($treeHandle, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS => 5,
    CURLOPT_CONNECTTIMEOUT => 30,
    CURLOPT_TIMEOUT => 120,
    CURLOPT_FAILONERROR => true,
    CURLOPT_USERAGENT => 'RBarut33-MultiPlatform-Installer/1.0',
    CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json'],
]);
$treeBody = curl_exec($treeHandle);
$treeError = curl_error($treeHandle);
$treeHttp = (int) curl_getinfo($treeHandle, CURLINFO_HTTP_CODE);
curl_close($treeHandle);

if (!is_string($treeBody) || $treeHttp !== 200) {
    failInstall('GitHub dosya listesi alınamadı. HTTP ' . $treeHttp . ' / ' . $treeError);
}
$treeData = json_decode($treeBody, true);
unset($treeBody);
if (!is_array($treeData) || !isset($treeData['tree']) || !is_array($treeData['tree']) || !empty($treeData['truncated'])) {
    failInstall('GitHub dosya listesi eksik veya okunamadı. Güvenli aktarım için işlem durduruldu.');
}
$files = array_values(array_filter($treeData['tree'], static fn($entry) => is_array($entry) && ($entry['type'] ?? '') === 'blob' && isset($entry['path'], $entry['size'])));
unset($treeData);
$totalFiles = count($files);
if ($totalFiles === 0) failInstall('GitHub deposunda aktarılacak dosya bulunamadı.');

$processedFiles = 0;
$addedFiles = 0;
$skippedExisting = 0;
$lastDownloadPct = -1;

foreach ($files as $entry) {
    $relative = (string) $entry['path'];
    $expectedSize = (int) $entry['size'];

    if ($relative === '' || str_contains($relative, "\0") || str_starts_with($relative, '/') || str_contains($relative, '\\')) {
        failInstall('GitHub dosya listesinde güvenli olmayan yol bulundu.');
    }
    $parts = explode('/', $relative);
    if (in_array('..', $parts, true) || in_array('.', $parts, true)) {
        failInstall('GitHub dosya listesinde güvenli olmayan yol bulundu: ' . $relative);
    }
    // The standalone installer must never replace itself.
    if ($relative === 'index.php') {
        $processedFiles++;
        continue;
    }

    $destination = TARGET_DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
    $parent = dirname($destination);
    $parentPath = TARGET_DIR;
    foreach (array_slice($parts, 0, -1) as $part) {
        $parentPath .= DIRECTORY_SEPARATOR . $part;
        if (is_link($parentPath)) {
            failInstall('Güvenlik nedeniyle sembolik bağlantı içeren klasöre yazılmadı: ' . $relative);
        }
        if (file_exists($parentPath) && !is_dir($parentPath)) {
            failInstall('Dosya yolu üzerinde klasör yerine aynı adlı dosya bulundu: ' . $relative);
        }
    }

    if (is_link($destination)) {
        failInstall('Güvenlik nedeniyle sembolik bağlantının üzerine yazılmadı: ' . $relative);
    }
    if (file_exists($destination)) {
        if (!is_file($destination)) {
            failInstall('Dosya yerine aynı adlı klasör veya farklı bir öğe bulundu: ' . $relative);
        }
        // Existing files are preserved even if they differ from the repository version.
        $skippedExisting++;
    } else {
        if (!is_dir($parent) && !@mkdir($parent, 0755, true)) {
            failInstall('Eksik dosya için klasör oluşturulamadı: ' . $relative);
        }
        $tempFile = tempnam(sys_get_temp_dir(), 'rbarut33-missing-');
        if ($tempFile === false) failInstall('Eksik dosya için geçici indirme dosyası oluşturulamadı: ' . $relative);
        $tempHandle = @fopen($tempFile, 'wb');
        if (!$tempHandle) {
            @unlink($tempFile);
            failInstall('Geçici indirme dosyası açılamadı: ' . $relative);
        }

        $encodedPath = implode('/', array_map('rawurlencode', $parts));
        $fileUrl = RAW_BASE_URL . $encodedPath;
        $fileCurl = curl_init($fileUrl);
        curl_setopt_array($fileCurl, [
            CURLOPT_FILE => $tempHandle,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_FAILONERROR => true,
            CURLOPT_USERAGENT => 'RBarut33-Drupal-Installer/1.0',
        ]);
        $fileOk = curl_exec($fileCurl);
        $fileError = curl_error($fileCurl);
        $fileHttp = (int) curl_getinfo($fileCurl, CURLINFO_HTTP_CODE);
        curl_close($fileCurl);
        fclose($tempHandle);

        clearstatcache(true, $tempFile);
        $actualSize = is_file($tempFile) ? (int) filesize($tempFile) : -1;
        if ($fileOk !== true || $fileHttp !== 200 || $actualSize !== $expectedSize) {
            @unlink($tempFile);
            failInstall('Eksik dosya indirilemedi veya boyut doğrulaması başarısız: ' . $relative . ' (HTTP ' . $fileHttp . ', beklenen ' . $expectedSize . ' bayt, gelen ' . $actualSize . ') ' . $fileError);
        }

        // Exclusive creation prevents overwriting a file created during the download.
        $targetHandle = @fopen($destination, 'xb');
        if (!$targetHandle) {
            @unlink($tempFile);
            if (is_file($destination)) {
                $skippedExisting++;
            } else {
                failInstall('Eksik dosya hedefe yazılamadı: ' . $relative);
            }
        } else {
            $sourceHandle = @fopen($tempFile, 'rb');
            $copied = $sourceHandle ? stream_copy_to_stream($sourceHandle, $targetHandle) : false;
            if (is_resource($sourceHandle)) fclose($sourceHandle);
            fclose($targetHandle);
            @unlink($tempFile);
            if ($copied === false || $copied !== $expectedSize) {
                @unlink($destination);
                failInstall('Eksik dosya hedefe eksiksiz yazılamadı: ' . $relative);
            }
            @chmod($destination, (($entry['mode'] ?? '') === '100755') ? 0755 : 0644);
            $addedFiles++;
        }
    }

    $processedFiles++;
    $pct = (int) floor(($processedFiles / $totalFiles) * 100);
    if ($pct !== $lastDownloadPct) {
        $lastDownloadPct = $pct;
        progress('DOWNLOAD', $pct, $processedFiles . ' / ' . $totalFiles . ' dosya kontrol edildi; ' . $addedFiles . ' eksik dosya eklendi');
    }
}

progress('EXTRACT', 100, 'Dosya kontrolü tamamlandı. Yeni eklenen: ' . $addedFiles . ' — mevcut olduğu için korunan: ' . $skippedExisting);


} else {
    $archive = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'rbarut33-' . $selectedPlatform . '-' . bin2hex(random_bytes(8)) . '.zip';
    $out = @fopen($archive, 'wb');
    if (!$out) respond('ERROR:0:Geçici ZIP dosyası oluşturulamadı.', 500);

    progress('DOWNLOAD', 0, $platform['label'] . ' tam kurulum ZIP paketi indiriliyor');
    $ch = curl_init($platform['archive']);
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
                $pct = (int) floor(($downloaded / $downloadTotal) * 100);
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
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $downloadSize = (int) curl_getinfo($ch, CURLINFO_SIZE_DOWNLOAD);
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
    // ZIP arşivinin tek bir üst klasörü varsa onu atla; Joomla gibi kök dizine
    // doğrudan dosya yerleştiren paketlerde ilk yol bileşenini koru.
    $topLevel = [];
    $rootLevelFiles = 0;
    for ($scan = 0; $scan < $total; $scan++) {
        $scanName = $zip->getNameIndex($scan);
        if (!is_string($scanName) || $scanName === '') continue;
        $scanParts = explode('/', str_replace('\\\\', '/', $scanName));
        if (count($scanParts) === 1) {
            $rootLevelFiles++;
        } else {
            $topLevel[$scanParts[0]] = true;
        }
    }
    $stripArchiveRoot = ($rootLevelFiles === 0 && count($topLevel) === 1);
    $lastExtractPct = -1;
    $addedFiles = 0;
    $skippedExisting = 0;
    for ($i = 0; $i < $total; $i++) {
        $name = $zip->getNameIndex($i);
        if (!is_string($name) || $name === '' || str_contains($name, "\0")) {
            $zip->close();
            failInstall('ZIP içinde geçersiz dosya yolu bulundu.', $archive);
        }
        $name = str_replace('\\', '/', $name);
        if (str_starts_with($name, '/') || preg_match('/^[A-Za-z]:/', $name)) {
            $zip->close();
            failInstall('ZIP içinde güvenli olmayan mutlak dosya yolu bulundu.', $archive);
        }
        $parts = explode('/', $name);
        if (in_array('..', $parts, true)) {
            $zip->close();
            failInstall('ZIP içinde güvenli olmayan dosya yolu bulundu.', $archive);
        }
        if ($stripArchiveRoot) {
            if (count($parts) < 2) continue;
            array_shift($parts);
        }
        $relative = implode('/', $parts);
        if ($relative === '') continue;
        $destination = TARGET_DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $isDirectory = str_ends_with($name, '/');
        if (!$isDirectory && $relative === 'index.php' && $selectedPlatform === 'dropall') continue;
        if (!$isDirectory && $relative === 'index.php' && $selectedPlatform !== 'dropall') $destination = TARGET_DIR . DIRECTORY_SEPARATOR . '.rbarut33-new-index.php';
        if (is_link($destination)) {
            $zip->close();
            failInstall('Güvenlik nedeniyle sembolik bağlantı hedefi kullanılmadı: ' . $relative, $archive);
        }
        if ($isDirectory) {
            if (file_exists($destination) && !is_dir($destination)) {
                $zip->close();
                failInstall('Hedefte klasör yerine aynı adlı dosya bulundu: ' . $relative, $archive);
            }
            if (!is_dir($destination) && !@mkdir($destination, 0755, true)) {
                $zip->close();
                failInstall('Klasör oluşturulamadı: ' . $relative, $archive);
            }
        } else {
            if (file_exists($destination)) {
                if (!is_file($destination)) {
                    $zip->close();
                    failInstall('Hedefte dosya yerine aynı adlı klasör bulundu: ' . $relative, $archive);
                }
                $skippedExisting++;
            } else {
                $parent = dirname($destination);
                if (!is_dir($parent) && !@mkdir($parent, 0755, true)) {
                    $zip->close();
                    failInstall('Üst klasör oluşturulamadı: ' . $relative, $archive);
                }
                $input = $zip->getStream($name);
                $output = @fopen($destination, 'xb');
                if (!$input || !$output) {
                    if (is_resource($input)) fclose($input);
                    if (is_resource($output)) fclose($output);
                    $zip->close();
                    failInstall('Dosya yazılamadı: ' . $relative, $archive);
                }
                $copied = stream_copy_to_stream($input, $output);
                fclose($input);
                fclose($output);
                if ($copied === false) {
                    $zip->close();
                    failInstall('Dosya çıkarılırken hata oluştu: ' . $relative, $archive);
                }
                $addedFiles++;
            }
        }
        $pct = (int) floor((($i + 1) / $total) * 100);
        if ($pct !== $lastExtractPct) {
            $lastExtractPct = $pct;
            progress('EXTRACT', $pct, ($i + 1) . ' / ' . $total . ' öğe; ' . $addedFiles . ' yeni dosya, ' . $skippedExisting . ' mevcut dosya korundu');
        }
    }
    $zip->close();
    @unlink($archive);
    progress('EXTRACT', 100, 'İlk kurulum dosyaları yerleştirildi. Yeni eklenen: ' . $addedFiles . ' — mevcut olduğu için korunan: ' . $skippedExisting);

}

$requiredByPlatform=[
'dropall'=>['composer.json','composer.lock','vendor/autoload.php','web/index.php','web/core/lib/Drupal.php','web/core/install.php'],
'wordpress'=>['.rbarut33-new-index.php','wp-load.php','wp-settings.php','wp-admin/index.php','wp-includes/version.php'],
'joomla'=>['.rbarut33-new-index.php','administrator/index.php','includes/defines.php','installation/index.php'],
'processwire'=>['.rbarut33-new-index.php','install.php','wire/core/ProcessWire.php','site-default/config.php'],
];
$required=$requiredByPlatform[$selectedPlatform];
foreach ($required as $index => $file) {
    clearstatcache(true);
    $fullPath = TARGET_DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file);
    if (!is_file($fullPath) || (filesize($fullPath) === 0 && $file !== 'composer.lock')) {
        failInstall('Kurulum doğrulaması başarısız. Eksik veya boş dosya: ' . $file, '', true);
    }
    progress('VERIFY', (int)floor((($index + 1) / count($required)) * 100), ($index + 1) . ' / ' . count($required) . ' temel dosya doğrulandı');
}

progress('EXTRACT', 100, 'Dosya kontrolü tamamlandı. Yeni eklenen: ' . $addedFiles . ' — mevcut olduğu için korunan: ' . $skippedExisting);

if ($selectedPlatform === 'dropall') {
    // DropAll paketinin kendi kurulum erişim koruması.
    $accessHash=hash('sha256',$installKey);
    $accessConfig=TARGET_DIR.DIRECTORY_SEPARATOR.'.rbarut33-access.php';
    $safeKey=var_export($installKey,true);
    $configContent="<?php\nreturn ['hash'=>'".$accessHash."','key'=>".$safeKey."];\n";
    if(@file_put_contents($accessConfig,$configContent,LOCK_EX)===false)failInstall('DropAll erişim anahtarı yapılandırması kaydedilemedi.');
    @chmod($accessConfig,0600);
    
} else {
    $stagedIndex=TARGET_DIR.DIRECTORY_SEPARATOR.'.rbarut33-new-index.php';
    if(!is_file($stagedIndex))failInstall('Platformun ana index.php dosyası arşivden çıkarılamadı.');
    // Yükleyici hiçbir platform kurulumunda silinmez veya taşınmaz.
    if(!@rename($stagedIndex,TARGET_DIR.DIRECTORY_SEPARATOR.'index.php'))failInstall('Platformun ana index.php dosyası yerleştirilemedi.');
}
progress('DONE',100,$platform['label'].' dosyaları yerleştirildi. Yeni eklenen: '.$addedFiles.', mevcut olduğu için korunan: '.$skippedExisting);
respond('SUCCESS:100:'.$platform['label'].' kuruldu. Kurulum aracı rbarut33ins.php aynı konumda korundu.');

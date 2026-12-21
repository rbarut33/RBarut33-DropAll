<?php
declare(strict_types=1);

/**
 * RBarut33AK | Web platform and site installation tool
 * Release version: 1.0.0
 * Upload to the target directory as rbarut33ak.php and open it in a browser.
 * A temporary access key protects Drupal setup and is removed when setup finishes.
 * No Composer, Git, SSH, PHP CLI or proc_open is used.
 */

$PLATFORMS = [
'drupal'=>['label'=>'RBarut33 Drupall','archive'=>'https://github.com/rbarut33/RBarut33-DrupAll/archive/refs/heads/package.zip','home'=>'/'],
'grav'=>['label'=>'Grav','archive'=>'https://getgrav.org/download/core/grav-admin/latest','archive_fallbacks'=>['https://site.getgrav.org/download/core/grav-admin/latest'],'home'=>'/'],
'joomla'=>['label'=>'Joomla','archive'=>'https://downloads.joomla.org/cms/joomla6/6-2-2/Joomla_6-2-2-Stable-Full_Package.zip?format=zip','home'=>'/'],
'moodle'=>['label'=>'Moodle','archive'=>'https://download.moodle.org/download.php/stable503/moodle-latest-503.zip','archive_fallbacks'=>['https://download.moodle.org/download.php/direct/stable503/moodle-latest-503.zip'],'home'=>'/'],
'opencart'=>['label'=>'OpenCart','archive'=>'https://github.com/opencart/opencart/archive/refs/heads/master.zip','home'=>'/'],
'phpbb'=>['label'=>'phpBB','archive'=>'https://download.phpbb.com/pub/release/3.3/3.3.20/phpBB-3.3.20.zip','home'=>'/'],
'prestashop'=>['label'=>'PrestaShop','archive'=>'https://assets.prestashop3.com/dst/edition/corporate/9.2.2-1.0/prestashop_edition_classic_version_9.2.2-1.0.zip?source=rbarut33ak','home'=>'/'],
'processwire'=>['label'=>'ProcessWire','archive'=>'https://github.com/processwire/processwire/archive/refs/heads/master.zip','home'=>'/'],
'wordpress'=>['label'=>'WordPress','archive'=>'https://wordpress.org/latest.zip','home'=>'/'],
];
function platformConfig(): array { global $PLATFORMS; $key=(string)($_SESSION['selected_platform']??''); return $PLATFORMS[$key]??[]; }

function githubSourceConfig(string $platform): ?array {
    $sources = [
        'drupal' => ['repository' => 'rbarut33/RBarut33-DrupAll', 'branch' => 'package', 'required' => ['composer.json', 'web/core/install.php', 'web/core/lib/Drupal.php']],
        'opencart' => ['repository' => 'opencart/opencart', 'branch' => 'master', 'prefix' => 'upload/', 'required' => ['upload/system/framework.php', 'upload/install/index.php', 'upload/index.php']],
        'processwire' => ['repository' => 'processwire/processwire', 'branch' => 'master', 'required' => ['wire/core/ProcessWire.php', 'install.php', 'index.php']],
    ];
    return $sources[$platform] ?? null;
}

function gitBlobSha1File(string $path): string|false {
    $size = @filesize($path);
    if ($size === false) return false;
    $handle = @fopen($path, 'rb');
    if (!$handle) return false;
    $context = hash_init('sha1');
    hash_update($context, 'blob ' . $size . "\0");
    while (!feof($handle)) {
        $chunk = fread($handle, 1024 * 1024);
        if ($chunk === false) { fclose($handle); return false; }
        if ($chunk !== '') hash_update($context, $chunk);
    }
    fclose($handle);
    return hash_final($context);
}

function verifyExtractedArchiveManifest(array $manifest): string {
    foreach ($manifest as $relative => $expected) {
        $path = TARGET_DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        clearstatcache(true, $path);
        if (!is_file($path) || (int)@filesize($path) !== (int)$expected['size']) return (string)$relative;
        $crc = @hash_file('crc32b', $path);
        if (!is_string($crc) || !hash_equals((string)$expected['crc'], strtolower($crc))) return (string)$relative;
    }
    return '';
}

function fetchGithubSourceManifest(string $platform): array {
    $source = githubSourceConfig($platform);
    if ($source === null) return [];
    $url = 'https://api.github.com/repos/' . $source['repository'] . '/git/trees/' . rawurlencode($source['branch']) . '?recursive=1';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_CONNECTTIMEOUT => 20,
        CURLOPT_TIMEOUT => 90,
        CURLOPT_FAILONERROR => true,
        CURLOPT_USERAGENT => 'RBarut33AK/1.0',
        CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json'],
    ]);
    $body = curl_exec($ch);
    $error = curl_error($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!is_string($body) || $http !== 200) {
        throw new RuntimeException('Kaynak deposunun dosya listesi alınamadı. HTTP ' . $http . ($error !== '' ? ' — ' . $error : ''));
    }
    $data = json_decode($body, true);
    unset($body);
    if (!is_array($data) || !isset($data['tree']) || !is_array($data['tree']) || !empty($data['truncated'])) {
        throw new RuntimeException('Kaynak deposunun dosya listesi eksik veya kesilmiş. İndirme güvenlik için başlatılmadı.');
    }
    $manifest = [];
    foreach ($data['tree'] as $entry) {
        if (!is_array($entry) || ($entry['type'] ?? '') !== 'blob') continue;
        $path = (string)($entry['path'] ?? '');
        $size = $entry['size'] ?? null;
        $blob = (string)($entry['sha'] ?? '');
        if ($path === '' || str_starts_with($path, '/') || str_contains($path, '\\') || str_contains($path, "\0") || in_array('..', explode('/', $path), true) || !is_int($size) || $size < 0 || !preg_match('/^[a-f0-9]{40}$/', $blob)) {
            throw new RuntimeException('Kaynak deposunda geçersiz dosya kaydı bulundu: ' . $path);
        }
        $manifest[$path] = ['size' => $size, 'sha' => $blob];
    }
    if (!$manifest) throw new RuntimeException('Kaynak deposunda indirilebilir dosya bulunamadı.');
    foreach ($source['required'] as $required) {
        if (!isset($manifest[$required]) || $manifest[$required]['size'] <= 0) {
            throw new RuntimeException('Kaynak deposu eksik veya bozuk görünüyor. Gerekli dosya bulunamadı: ' . $required . '. İndirme başlatılmadı.');
        }
    }
    return $manifest;
}

function encodeArchivePath(string $value): string {
    return implode('/', array_map('rawurlencode', explode('/', $value)));
}

function fetchRepositoryMetadata(string $apiUrl): array {
    $ch = curl_init($apiUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_USERAGENT => 'RBarut33AK/1.0',
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    $body = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if (!is_string($body) || $http !== 200) {
        if ($http === 404) throw new RuntimeException('Depo bulunamadı veya herkese açık değil. Özel depolar için erişim anahtarı desteği bulunmuyor.');
        if ($http === 403) throw new RuntimeException('Depo sağlayıcısı API isteğini sınırlandırdı. Bir süre sonra yeniden deneyin.');
        throw new RuntimeException('Depo bilgileri alınamadı (HTTP ' . $http . ').' . ($error !== '' ? ' ' . $error : ''));
    }
    $data = json_decode($body, true);
    if (!is_array($data)) throw new RuntimeException('Depo sağlayıcısından geçerli JSON bilgisi alınamadı.');
    return $data;
}

function repositoryArchiveFromUrl(string $input): ?array {
    $parts = parse_url(trim($input));
    if (!is_array($parts) || strtolower((string)($parts['scheme'] ?? '')) !== 'https'
        || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) return null;
    $host = strtolower((string)$parts['host']);
    $path = trim((string)($parts['path'] ?? ''), '/');
    if (preg_match('/\\.zip$/i', $path)) return null;
    if (!in_array($host, ['github.com', 'gitlab.com', 'bitbucket.org', 'codeberg.org'], true)) return null;
    $segments = array_values(array_filter(explode('/', $path), static fn($v) => $v !== ''));
    if (count($segments) < 2) return null;
    $branch = '';
    $projectSegments = $segments;
    if ($host === 'github.com' && count($segments) >= 4 && $segments[2] === 'tree') {
        $branch = implode('/', array_slice($segments, 3));
        $projectSegments = array_slice($segments, 0, 2);
    } elseif ($host === 'gitlab.com') {
        $treeMarker = false;
        for ($j = 0; $j < count($segments) - 2; $j++) {
            if ($segments[$j] === '-' && ($segments[$j + 1] ?? '') === 'tree') {
                $treeMarker = $j;
                break;
            }
        }
        if ($treeMarker !== false) {
            $projectSegments = array_slice($segments, 0, $treeMarker);
            $branch = implode('/', array_slice($segments, $treeMarker + 2));
        }
    } elseif ($host === 'bitbucket.org' && count($segments) >= 4 && $segments[2] === 'src') {
        $branch = $segments[3];
        $projectSegments = array_slice($segments, 0, 2);
    } elseif ($host === 'codeberg.org' && count($segments) >= 5 && $segments[2] === 'src' && $segments[3] === 'branch') {
        $branch = implode('/', array_slice($segments, 4));
        $projectSegments = array_slice($segments, 0, 2);
    }
    if (count($projectSegments) < 2) return null;
    $projectSegments[count($projectSegments) - 1] = preg_replace('/\.git$/i', '', $projectSegments[count($projectSegments) - 1]);
    foreach ($projectSegments as $segment) {
        if ($segment === '' || $segment === '.' || $segment === '..' || !preg_match('/^[A-Za-z0-9_.-]+$/', $segment)) return null;
    }
    $project = implode('/', $projectSegments);
    if ($host === 'github.com') {
        $meta = fetchRepositoryMetadata('https://api.github.com/repos/' . $project);
        $defaultBranch = (string)($meta['default_branch'] ?? '');
        if ($branch === '') $branch = $defaultBranch;
        $archive = 'https://github.com/' . $project . '/archive/refs/heads/' . encodeArchivePath($branch) . '.zip';
    } elseif ($host === 'gitlab.com') {
        $meta = fetchRepositoryMetadata('https://gitlab.com/api/v4/projects/' . rawurlencode($project));
        if ($branch === '') $branch = (string)($meta['default_branch'] ?? '');
        $repoName = (string)end($projectSegments);
        $archive = 'https://gitlab.com/' . $project . '/-/archive/' . encodeArchivePath($branch) . '/' . rawurlencode($repoName) . '-' . encodeArchivePath($branch) . '.zip';
    } elseif ($host === 'bitbucket.org') {
        $meta = fetchRepositoryMetadata('https://api.bitbucket.org/2.0/repositories/' . $project);
        if ($branch === '') $branch = (string)($meta['mainbranch']['name'] ?? '');
        $archive = 'https://bitbucket.org/' . $project . '/get/' . encodeArchivePath($branch) . '.zip';
    } else {
        $meta = fetchRepositoryMetadata('https://codeberg.org/api/v1/repos/' . $project);
        if ($branch === '') $branch = (string)($meta['default_branch'] ?? '');
        $archive = 'https://codeberg.org/' . $project . '/archive/' . encodeArchivePath($branch) . '.zip';
    }
    if ($branch === '' || strlen($branch) > 255) throw new RuntimeException('Deponun varsayılan dalı belirlenemedi. Depo adresine dal bağlantısı ekleyerek yeniden deneyin.');
    validatePublicArchiveUrl($archive);
    return ['url' => $archive, 'branch' => $branch, 'repository' => $host . '/' . $project];
}

function checkArchiveSourceBeforeDownload(string $url): array {
    // GitHub'ın iki yaygın dal arşivi adres biçimini sırayla dene.
    $candidates = [$url];
    $parts = parse_url($url);
    if (is_array($parts) && strtolower((string)($parts['host'] ?? '')) === 'github.com') {
        $path = (string)($parts['path'] ?? '');
        if (preg_match('~^/([^/]+)/([^/]+)/archive/(?:refs/heads/)?(.+)\\.zip$~', $path, $match)) {
            $owner = $match[1];
            $repo = $match[2];
            $branch = $match[3];
            $legacy = 'https://github.com/' . $owner . '/' . $repo . '/archive/' . $branch . '.zip';
            $modern = 'https://github.com/' . $owner . '/' . $repo . '/archive/refs/heads/' . $branch . '.zip';
            $candidates = array_values(array_unique([$url, $legacy, $modern]));
        }
    }
    $lastError = null;
    foreach ($candidates as $candidate) {
        try {
            return checkSingleArchiveSourceBeforeDownload($candidate);
        } catch (Throwable $error) {
            $lastError = $error;
        }
    }
    throw $lastError ?? new RuntimeException('ZIP bağlantısı doğrulanamadı.');
}

function checkSingleArchiveSourceBeforeDownload(string $url): array {
    // HEAD yalnızca dosya boyutu gibi metadata içindir; asıl erişilebilirlik gerçek GET ile sınanır.
    $head = curl_init($url);
    curl_setopt_array($head, [
        CURLOPT_NOBODY => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_CONNECTTIMEOUT => 20,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_USERAGENT => 'RBarut33AK/1.0',
        CURLOPT_HTTPHEADER => ['Accept: application/zip, application/octet-stream, */*'],
    ]);
    curl_exec($head);
    $headHttp = (int)curl_getinfo($head, CURLINFO_HTTP_CODE);
    $headLength = (int)curl_getinfo($head, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
    curl_close($head);

    if ($headLength > MAX_ARCHIVE_BYTES) {
        throw new RuntimeException('Paket kaynağının bildirdiği boyut izin verilen sınırı aşıyor (' . $headLength . ' bayt).');
    }

    // Range desteklenmese ve sunucu HTTP 200 dönse bile yalnızca ilk gövde parçası alınır.
    $received = 0;
    $get = curl_init($url);
    curl_setopt_array($get, [
        CURLOPT_RETURNTRANSFER => false,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_CONNECTTIMEOUT => 20,
        CURLOPT_TIMEOUT => 45,
        CURLOPT_USERAGENT => 'RBarut33AK/1.0',
        CURLOPT_HTTPHEADER => ['Accept: application/zip, application/octet-stream, */*'],
        CURLOPT_RANGE => '0-0',
        CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$received): int {
            $received += strlen($chunk);
            return 0; // Bir parça alındıktan sonra aktarımı kasıtlı olarak kes.
        },
    ]);
    $getResult = curl_exec($get);
    $getHttp = (int)curl_getinfo($get, CURLINFO_HTTP_CODE);
    $getError = curl_error($get);
    $getErrno = curl_errno($get);
    $getLength = (int)curl_getinfo($get, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
    $effectiveUrl = (string)curl_getinfo($get, CURLINFO_EFFECTIVE_URL);
    $primaryIp = (string)curl_getinfo($get, CURLINFO_PRIMARY_IP);
    curl_close($get);
    if ($effectiveUrl !== '') validatePublicArchiveUrl($effectiveUrl);
    if ($primaryIp !== '' && !filter_var($primaryIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        throw new RuntimeException('Paket bağlantısı özel veya ayrılmış bir IP adresine yönlendirildi.');
    }

    $length = $headLength > 0 ? $headLength : $getLength;
    if ($length > MAX_ARCHIVE_BYTES) {
        throw new RuntimeException('Paket kaynağının bildirdiği boyut izin verilen sınırı aşıyor (' . $length . ' bayt).');
    }
    // CURLOPT_WRITEFUNCTION aktarımı ilk parçada bilerek durdurduğu için CURLE_WRITE_ERROR beklenir.
    $probeStoppedEarly = $getErrno === CURLE_WRITE_ERROR && $received > 0;
    $probeOk = ($getHttp === 200 || $getHttp === 206) && $received > 0
        && ($getResult === true || $probeStoppedEarly);
    if (!$probeOk) {
        if ($getHttp === 404) {
            throw new RuntimeException('Sunucu HTTP 404 yanıtı verdi: ZIP dosyası bu adreste bulunamadı. Bağlantının tamamını, depo adını ve dal adını kontrol edin. GitHub arşivlerinde /archive/main.zip veya /archive/refs/heads/main.zip biçimini deneyin.');
        }
        if ($getHttp === 403 || $getHttp === 401) {
            throw new RuntimeException('Sunucu HTTP ' . $getHttp . ' yanıtı verdi: Paket herkese açık olmayabilir, erişim kısıtlanmış olabilir veya indirme isteği sınırlandırılmış olabilir.');
        }
        if ($getHttp >= 500) {
            throw new RuntimeException('Paket sağlayıcısı geçici bir sunucu hatası verdi (HTTP ' . $getHttp . '). Bir süre sonra yeniden deneyin.');
        }
        if ($getHttp === 0) {
            throw new RuntimeException('Paket sunucusuna ulaşılamadı. İnternet bağlantısını, HTTPS erişimini ve alan adının durumunu kontrol edin.');
        }
        throw new RuntimeException('Sunucu ZIP içeriğini doğrulayamadı (HTTP ' . $getHttp . ', alınan veri ' . $received . ' bayt). Bağlantı doğrudan indirilebilir bir ZIP dosyasına yönelmeli ve dosya boş olmamalıdır.');
    }
    return ['http' => $getHttp, 'length' => $length, 'probe_bytes' => $received];
}

function validatePublicArchiveUrl(string $url): array {
    if (strlen($url) > 2048) throw new RuntimeException('Bağlantı 2048 karakterden uzun olamaz.');
    $parts = parse_url($url);
    if (!is_array($parts) || strtolower((string)($parts['scheme'] ?? '')) !== 'https'
        || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
        throw new RuntimeException('Yalnızca kullanıcı bilgisi içermeyen HTTPS bağlantıları kabul edilir.');
    }
    $host = strtolower(rtrim((string)$parts['host'], '.'));
    if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
        throw new RuntimeException('Yerel ağ ve localhost bağlantıları kabul edilmez.');
    }
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new RuntimeException('Özel veya ayrılmış IP adreslerine bağlantı kurulamaz.');
        }
    } else {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (!is_array($records) || !$records) throw new RuntimeException('Bağlantı alan adının DNS kaydı çözümlenemedi.');
        foreach ($records as $record) {
            $ip = (string)($record['ip'] ?? $record['ipv6'] ?? '');
            if ($ip !== '' && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException('Bağlantı özel veya ayrılmış bir IP adresine yöneliyor.');
            }
        }
    }
    return ['host' => $host];
}

function verifyZipEntryCrc(ZipArchive $zip, int $index): bool {
    $stat = $zip->statIndex($index);
    if (!is_array($stat) || !isset($stat['size'], $stat['crc'])) return false;
    $name = $stat['name'] ?? '';
    if (!is_string($name) || $name === '' || str_ends_with($name, '/')) return true;
    $input = $zip->getStream($name);
    if (!$input) return false;
    $ctx = hash_init('crc32b');
    $size = 0;
    while (!feof($input)) {
        $chunk = fread($input, 1024 * 1024);
        if ($chunk === false) { fclose($input); return false; }
        $size += strlen($chunk);
        if ($chunk !== '') hash_update($ctx, $chunk);
    }
    fclose($input);
    $crc = strtolower(hash_final($ctx));
    return $size === (int)$stat['size'] && hash_equals(str_pad(strtolower(dechex((int)$stat['crc'])), 8, '0', STR_PAD_LEFT), $crc);
}

function detectPartialInstallations(): array {
    $root = rtrim(TARGET_DIR, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    $markers = [
        'Drupal' => ['composer.json','web/core/install.php','web/core/lib/Drupal.php'],
        'WordPress' => ['wp-load.php','wp-settings.php','wp-includes/version.php'],
        'Joomla' => ['administrator/index.php','includes/defines.php','installation/index.php'],
        'ProcessWire' => ['.rbarut33-new-index.php','wire/core/ProcessWire.php','install.php'],
        'Grav' => ['.rbarut33-new-index.php','system/defines.php','system/src/Grav.php','user/config/system.yaml'],
        'Moodle' => ['.rbarut33-new-index.php','version.php','admin/index.php','config-dist.php'],
        'OpenCart' => ['.rbarut33-new-index.php','system/framework.php','install/index.php'],
        'phpBB' => ['.rbarut33-new-index.php','common.php','includes/functions.php'],
        'PrestaShop' => ['.rbarut33-new-index.php','config/defines.inc.php','classes/PrestaShopAutoload.php'],
    ];
    $found = [];
    foreach ($markers as $platform => $files) {
        $present = [];
        foreach ($files as $file) {
            if (is_file($root . str_replace('/', DIRECTORY_SEPARATOR, $file))) $present[] = $file;
        }
        if ($present) $found[$platform] = ['count' => count($present), 'files' => $present];
    }
    return $found;
}

function detectInstalledPlatforms(): array {
    $root = rtrim(TARGET_DIR, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    $markers = [
        'Drupal' => is_file($root . 'composer.json') && is_file($root . 'web' . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'install.php'),
        'WordPress' => is_file($root . 'wp-includes' . DIRECTORY_SEPARATOR . 'version.php') || is_file($root . 'wp-config.php'),
        'Joomla' => is_file($root . 'administrator' . DIRECTORY_SEPARATOR . 'manifests' . DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR . 'joomla.xml') || is_file($root . 'installation' . DIRECTORY_SEPARATOR . 'index.php') && is_file($root . 'libraries' . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Version.php'),
        'ProcessWire' => is_file($root . 'wire' . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'ProcessWire.php'),
        'Grav' => is_file($root . 'system' . DIRECTORY_SEPARATOR . 'defines.php') && is_file($root . 'index.php'),
        'Moodle' => is_file($root . 'version.php') && is_dir($root . 'admin'),
        'OpenCart' => is_file($root . 'system' . DIRECTORY_SEPARATOR . 'framework.php') && is_file($root . 'config.php'),
        'phpBB' => is_file($root . 'includes' . DIRECTORY_SEPARATOR . 'functions.php') && is_file($root . 'common.php'),
        'PrestaShop' => is_file($root . 'config' . DIRECTORY_SEPARATOR . 'defines.inc.php') && is_file($root . 'classes' . DIRECTORY_SEPARATOR . 'PrestaShopAutoload.php'),
    ];
    if (is_file($root . '.rbarut33-custom.php')) $markers = ['Custom' => true] + $markers;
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
    $selectedSource = $_SESSION['package_source'] ?? null;
    if (is_array($selectedSource) && ($selectedSource['type'] ?? '') === 'upload') {
        $uploadedPath = (string)($selectedSource['path'] ?? '');
        $tempDir = realpath(sys_get_temp_dir());
        $networkOk = $tempDir !== false
            && str_starts_with($uploadedPath, $tempDir . DIRECTORY_SEPARATOR . 'rbarut33-upload-')
            && is_file($uploadedPath) && !is_link($uploadedPath) && is_readable($uploadedPath);
        $networkDetail = $networkOk ? 'Seçilen ZIP sunucuya yüklendi ve arşiv doğrulaması tamamlandı.' : 'Seçilen ZIP geçici alanda bulunamadı; yeniden seçin.';
    } elseif (is_array($selectedSource) && ($selectedSource['type'] ?? '') === 'url') {
        try {
            $checkUrl = (string)($selectedSource['url'] ?? '');
            validatePublicArchiveUrl($checkUrl);
            $sourceProbe = checkArchiveSourceBeforeDownload($checkUrl);
            $networkOk = true;
            $networkDetail = 'Seçilen ZIP bağlantısı başarılı (HTTP ' . $sourceProbe['http'] . ', ilk veri alındı'
                . ($sourceProbe['length'] > 0 ? ', paket boyutu ' . $sourceProbe['length'] . ' bayt' : ', paket boyutu sunucu tarafından bildirilmedi') . ').';
        } catch (Throwable $networkError) {
            $networkDetail = $networkError->getMessage();
        }
    } elseif (function_exists('curl_init')) {
        try {
            $checkUrl = platformConfig()['archive'];
            $sourceProbe = checkArchiveSourceBeforeDownload($checkUrl);
            $networkOk = true;
            $networkDetail = 'Gerçek GET bağlantısı başarılı (HTTP ' . $sourceProbe['http'] . ', ilk veri alındı'
                . ($sourceProbe['length'] > 0 ? ', paket boyutu ' . $sourceProbe['length'] . ' bayt' : ', paket boyutu sunucu tarafından bildirilmedi') . ').';
        } catch (Throwable $networkError) {
            $networkDetail = $networkError->getMessage();
        }
    }
    $checks[] = ['Paket indirme kaynağı bağlantı testi', $networkOk, $networkDetail];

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



/**
 * Drupal doğrulama anahtarı kalıcı olarak kurulum dizininde saklanır.
 * Bu dosya silinirse sonraki ön kontrolde yeni bir anahtar oluşturulur.
 */
function loadOrCreateDrupalAccessKey(): string {
    $path = TARGET_DIR . DIRECTORY_SEPARATOR . '.rbarut33-access.php';
    $lockPath = $path . '.lock';
    if (is_link($path)) {
        throw new RuntimeException('Drupal doğrulama dosyası sembolik bağlantı olamaz.');
    }
    $lock = @fopen($lockPath, 'c');
    if (!$lock || !@flock($lock, LOCK_EX)) {
        if (is_resource($lock)) fclose($lock);
        throw new RuntimeException('Drupal doğrulama dosyası için kilit alınamadı.');
    }
    try {
        if (is_file($path)) {
            $saved = @include $path;
            if (is_array($saved)) {
                $savedKey = (string)($saved['key'] ?? '');
                $savedHash = (string)($saved['hash'] ?? '');
                if (preg_match('/^[a-f0-9]{64}$/', $savedKey)
                    && preg_match('/^[a-f0-9]{64}$/', $savedHash)
                    && hash_equals(hash('sha256', $savedKey), $savedHash)) {
                    return $savedKey;
                }
            }
        }
        $key = bin2hex(random_bytes(32));
        $data = ['hash' => hash('sha256', $key), 'key' => $key];
        $temporary = $path . '.tmp-' . bin2hex(random_bytes(8));
        $contents = "<?php\nreturn " . var_export($data, true) . ";\n";
        if (@file_put_contents($temporary, $contents, LOCK_EX) === false
            || !@rename($temporary, $path)) {
            if (is_file($temporary)) @unlink($temporary);
            throw new RuntimeException('Drupal doğrulama dosyası oluşturulamadı. Kurulum dizininin yazma iznini kontrol edin.');
        }
        @chmod($path, 0600);
        return $key;
    } finally {
        @flock($lock, LOCK_UN);
        fclose($lock);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    unset($_SESSION['repair_mode'], $_SESSION['recovery_required'], $_SESSION['recovery_file_ready'], $_SESSION['install_key']);
    // Drupal yalnızca bu kurulum aracının sunucuda ilk açılışında varsayılan seçilir.
    // İşaret dosyası PHP oturumundan bağımsızdır; sonraki oturumlarda da otomatik seçim yapılmaz.
    $firstOpenMarker = TARGET_DIR . DIRECTORY_SEPARATOR . '.rbarut33ak-first-open';
    $markerHandle = @fopen($firstOpenMarker, 'x');
    if ($markerHandle !== false) {
        fclose($markerHandle);
        $defaultPlatform = 'drupal';
    } else {
        $defaultPlatform = '';
    }
    $_SESSION['selected_platform'] = $defaultPlatform;
    $preflight = ['ok' => false, 'checks' => []];
    $initialInstalled = detectInstalledPlatforms();
    $initialInstalledJson = htmlspecialchars(json_encode($initialInstalled, JSON_UNESCAPED_UNICODE) ?: '[]', ENT_QUOTES, 'UTF-8');
    $initialPartial = detectPartialInstallations();
    $initialPartialJson = htmlspecialchars(json_encode($initialPartial, JSON_UNESCAPED_UNICODE) ?: '{}', ENT_QUOTES, 'UTF-8');
    $_SESSION['install_csrf'] = bin2hex(random_bytes(24));
    $csrf = htmlspecialchars($_SESSION['install_csrf'], ENT_QUOTES, 'UTF-8');
    $sessionId = htmlspecialchars(session_id(), ENT_QUOTES, 'UTF-8');
    $generatedKey = htmlspecialchars((string)($_SESSION['install_key'] ?? ''), ENT_QUOTES, 'UTF-8');
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>RBarut33AK – Aktarma ve Kurulum Aracı</title><link rel="icon" type="image/png" href="https://raw.githubusercontent.com/rbarut33/RBarut33-tema/main/assets/img/icon.png"><link rel="apple-touch-icon" href="https://raw.githubusercontent.com/rbarut33/RBarut33-tema/main/assets/img/icon.png">';
    echo '<style>
    *,*::before,*::after{box-sizing:border-box}
    html{min-height:100%;background:#FAF3E0}
    body{font-family:Georgia,"Times New Roman",serif;font-size:16px;line-height:1.5;width:min(100% - 24px,680px);margin:20px auto;padding:20px 16px;color:#29231f;background:#FAF3E0}
    h1,h2,h3{color:#800020;line-height:1.25;margin:0 0 12px}
    p{margin:9px 0 14px}
    form{width:100%;margin:0}
    .brand-header{display:flex;align-items:center;justify-content:flex-start;gap:12px;margin:0 auto 18px;padding:8px 4px 14px;border-bottom:1px solid #e8c98a;max-width:680px}
    .brand-header[hidden]{display:none!important}
    .brand-header img{display:block;width:150px;height:58px;object-fit:contain;flex:none}
    .brand-header span{font-family:Arial,sans-serif;font-size:clamp(18px,4vw,22px);font-weight:800;letter-spacing:.2px;color:#800020}
    .step{display:none!important}
    .step.active{display:block!important}
    .step[hidden]{display:none!important}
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
    #packageSourceToolbar.is-locked{opacity:.45;filter:grayscale(1)}.spin::before{content:"";display:inline-block;width:14px;height:14px;margin-right:8px;vertical-align:-2px;border:2px solid #e8c98a;border-top-color:#800020;border-radius:50%;animation:rb-spin .8s linear infinite}@keyframes rb-spin{to{transform:rotate(360deg)}}#cleanupFilter{width:100%;box-sizing:border-box;margin:8px 0}.step[data-step="1"] .actions{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;position:relative}.step[data-step="1"] .actions>button{width:100%!important;min-width:0!important;margin:0!important}.step[data-step="1"] .actions>.source-validation{position:absolute;right:0;top:-28px}.platform-tools{display:flex;gap:8px;justify-content:flex-end}.platform-tools>.component-remove-platform{position:static!important;margin:0!important}.cleanup-inventory{max-height:45vh;overflow:auto;padding:0 0 0 22px;margin:10px 0;overflow-wrap:anywhere;font:12px/1.45 Arial,sans-serif}
    .cleanup-inventory li{padding:3px 0;border-bottom:1px solid #eee4d2}
    .cleanup-inventory .directory{font-weight:700;color:#800020}
    .cleanup-inventory .file{color:#29231f}
    .cleanup-inventory .link{color:#8b1e1e}
    .cleanup-inventory-empty{color:#006400;font-weight:700}
    .component-manager{display:block;width:100%;max-width:100%;margin:0;padding:0;background:transparent}.component-manager[hidden]{display:none}.component-manager-card{width:100%;max-width:100%;min-height:60vh;overflow:visible;background:transparent;border:0;border-radius:0;padding:0;box-shadow:none}.component-manager-head{display:flex;align-items:center;justify-content:space-between;gap:10px;border-bottom:1px solid #e8c98a;padding-bottom:10px;margin-bottom:12px}.component-manager-identity{display:flex;align-items:center;gap:10px;min-width:0}.component-manager-head img{width:54px;height:54px;object-fit:contain}.component-manager-head strong{font-size:17px;color:#800020}.component-remove-platform{flex:none;margin:0;padding:8px 12px;font-size:12px}.component-manager-tabs{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin:0 0 12px}.component-tab{display:flex;align-items:center;justify-content:center;gap:7px;min-width:0;margin:0;padding:11px 8px;border:1px solid #d8c49b;border-radius:9px;background:#fffdf7;color:#514333;font-size:14px}.component-tab.active{border-color:#800020;background:#800020;color:#fff}.component-tab span{font-size:17px;line-height:1}.component-manager-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.component-group{display:block;min-width:0;border:1px solid #e8c98a;border-radius:10px;padding:11px;background:#fffdf7}.component-group[hidden]{display:none}.component-group h3{font-size:16px;margin:0 0 9px;color:#800020}.component-source-toolbar{flex-wrap:nowrap;align-items:center;gap:7px;padding:7px;margin-bottom:8px}.component-upload-trigger{width:38px;height:38px;min-height:38px;padding:7px}.component-upload-trigger svg{width:22px;height:22px}.component-source-toolbar .source-url-wrap{flex:1 1 auto;min-width:0}.component-source-toolbar .source-url-wrap input[type=url]{min-width:0;width:100%;font-size:12px;min-height:38px;padding:7px 5px}.component-source-toolbar .source-url-check{min-width:55px;min-height:30px;margin:3px;padding:5px;font-size:10px}.component-source-toolbar input[type=file]{display:none!important}@media(max-width:560px){.component-manager-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:7px}.component-group{padding:7px}.component-group h3{font-size:13px;margin-bottom:7px}.component-source-toolbar{gap:4px;padding:5px}.component-upload-trigger{width:32px;height:32px;min-height:32px;padding:5px}.component-upload-trigger svg{width:19px;height:19px}.component-source-toolbar .source-url-wrap input[type=url]{font-size:10px;min-height:32px;padding:5px 3px}.component-source-toolbar .source-url-check{min-width:43px;min-height:26px;padding:4px 3px;font-size:9px}.component-list li{font-size:11px;gap:3px}.component-list li button{padding:4px 5px;font-size:10px}}.component-list{list-style:none;padding:0;margin:0}.component-list li{display:flex;align-items:center;gap:6px;padding:7px 2px;border-top:1px solid #eee4d2;font:13px Arial,sans-serif;overflow-wrap:anywhere}.component-list li button{margin-left:auto;padding:5px 8px;background:transparent;color:#9b2020}.component-empty,.component-manager-message{font:12px Arial,sans-serif;color:#766b5d;padding:5px 2px}.platform-choice.is-installed{position:relative;padding-right:2px}@media(max-width:560px){.component-manager-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:7px}.component-group{padding:7px}.component-group h3{font-size:14px}.component-manager-card{padding:0}.component-source input[type=file]{font-size:10px;padding:5px}.component-url input{font-size:10px!important;padding:7px 4px!important}.component-check{min-width:45px;padding:5px;font-size:10px}}
.transfer-launcher-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}.transfer-launcher-grid button{margin:0;min-height:48px}.transfer-control{display:block;margin:12px 0;padding:12px;border:1px solid #e8c98a;border-radius:9px;background:#fffaf0}.transfer-control>strong{display:block;margin-bottom:8px;color:#800020}.transfer-control button{margin:8px 0 0}.transfer-control .source-url-wrap{width:100%;margin-top:8px}.transfer-control .source-url-wrap input{min-height:42px}.transfer-dialog-footer{margin-top:12px}.transfer-dialog-footer button{margin-bottom:0}.transfer-modal .component-group{display:block}.transfer-modal .component-group[hidden]{display:none!important}.transfer-launcher{margin:12px 0 14px;padding:12px;border:1px solid #e8c98a;border-radius:10px;background:#fffaf0}.transfer-launcher button{margin:0;min-height:44px}.transfer-launcher p{margin:7px 0 0;font:12px Arial,sans-serif;color:#766b5d}.transfer-modal[hidden]{display:none!important}.transfer-modal{position:fixed;inset:0;z-index:1000;display:flex;align-items:center;justify-content:center;padding:14px;background:rgba(24,18,15,.68)}.transfer-dialog{width:min(100%,560px);max-height:88vh;overflow:auto;padding:16px;border:1px solid #e8c98a;border-radius:14px;background:#FAF3E0;box-shadow:0 18px 60px rgba(0,0,0,.3)}.transfer-dialog-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px;padding-bottom:9px;border-bottom:1px solid #e8c98a}.transfer-dialog-head h3{margin:0}.transfer-close{width:38px;min-height:38px;margin:0;padding:3px;font-size:24px}.transfer-choice-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin:14px 0}.transfer-choice-grid button{min-height:52px;margin:0}.transfer-back{margin-top:8px}.transfer-dialog .component-group{margin:10px 0}.transfer-dialog .component-source-toolbar{flex-wrap:wrap}.transfer-dialog .component-source-toolbar .source-url-wrap{flex-basis:100%}@media(max-width:420px){.transfer-dialog{padding:12px}.transfer-choice-grid{gap:7px}.transfer-choice-grid button{font-size:14px;padding:8px}}\n    .component-platform-info{margin:0 0 13px;padding:11px 13px;border:1px solid #e8c98a;border-radius:10px;background:#fffaf0;color:#514333}.component-platform-info strong{display:block;color:#800020;font-size:14px}.component-platform-info p{margin:5px 0;font:12px/1.45 Arial,sans-serif}.component-platform-info small{font:11px Arial,sans-serif;color:#766b5d}.component-upload-trigger{display:flex!important;align-items:center;justify-content:center;gap:3px;width:58px!important;min-width:58px!important;height:36px!important;min-height:36px!important;padding:4px!important;font:700 10px Arial,sans-serif}.component-upload-trigger span{font-size:9px;line-height:1}.component-upload-trigger:disabled,.source-url-check:disabled{opacity:.4;cursor:not-allowed}.component-source-toolbar input[type=url]:disabled{background:#eee8dc;color:#897f72;opacity:.7}.component-upload-trigger svg{width:16px!important;height:16px!important}    .component-manager-platform-meta{display:flex;flex-direction:column;gap:2px;min-width:0}.component-manager-platform-meta strong{font-size:18px;line-height:1.2}.component-manager-platform-meta span{font:11px Arial,sans-serif;color:#766b5d}.component-manager-platform-meta small{display:flex;align-items:center;gap:5px;font:700 11px Arial,sans-serif;color:#006400}.component-manager-platform-meta small i{display:inline-block;width:7px;height:7px;border-radius:50%;background:#159447}.component-remove-platform{display:grid;place-items:center;flex:none;width:38px;height:38px;min-height:38px;padding:8px}.component-remove-platform svg,.component-remove-item svg{width:20px;height:20px}.component-list li button.component-remove-item{display:grid;place-items:center;flex:none;width:30px;height:30px;min-height:30px;margin-left:auto;padding:5px;border:1px solid #ead6d6;border-radius:7px;background:#fff8f8;color:#9b2020}.component-list li button.component-remove-item:hover{background:#fceaea}.component-manager-identity{align-items:center}.component-manager-head{align-items:center}
    .source-toolbar{position:relative;display:flex;align-items:center;gap:8px;width:100%;margin:0 0 12px;padding:9px;border:1px solid #e8c98a;border-radius:10px;background:#fffaf0;flex-wrap:wrap}
    .source-url-wrap{display:flex;align-items:center;flex:1 1 250px;min-width:0;gap:0;border:1px solid #b9a98c;border-radius:8px;background:#fffdf7;overflow:hidden}.source-url-wrap input[type=url]{flex:1 1 auto;min-width:0;width:100%;margin:0;min-height:44px;padding:9px 8px;border:0;border-radius:0;background:transparent;font:14px Arial,sans-serif;box-shadow:none}.source-url-check{flex:none;width:auto;min-width:76px;min-height:36px;margin:4px;padding:7px 9px;border-radius:6px;background:#800020;color:#fff;font:700 12px Arial,sans-serif;white-space:nowrap}.source-url-check:disabled{opacity:.55;cursor:wait}.source-url-wrap:focus-within{outline:2px solid #006400;outline-offset:1px}
    #packageSourceFile{display:none!important}
    .source-upload-trigger,.source-help-trigger{display:grid;place-items:center;flex:none;width:44px;height:44px;min-height:44px;margin:0;padding:9px;border-radius:8px}
    .source-upload-trigger{background:#006400}
    .source-upload-trigger svg{width:23px;height:23px}
    .source-help-trigger{width:34px;height:34px;min-height:34px;padding:0;border-radius:50%;background:#6c6259;font:700 18px Arial,sans-serif}
    .source-help-popover{position:absolute;z-index:20;top:calc(100% + 7px);right:0;width:min(calc(100vw - 48px),390px);padding:13px 14px;border:1px solid #d9c49c;border-radius:10px;background:#fffdf7;box-shadow:0 8px 24px rgba(40,25,15,.18);font:13px/1.45 Arial,sans-serif;color:#29231f}
    .source-help-popover[hidden]{display:none}
    .source-help-popover strong{display:block;color:#800020;font-size:14px;margin-bottom:6px}
    .source-help-popover ul{padding-left:18px;margin:6px 0 9px}
    .source-help-popover li{margin:4px 0}
    .source-help-popover p{margin:7px 0}
    .source-help-page-tag{display:block;margin-top:8px;padding-top:7px;border-top:1px solid #eadfc8;color:#665b50;font-size:11px}
    .source-status{flex:1 0 calc(100% - 42px);margin:0;padding:2px 3px;font-size:12px;color:#665b50;overflow-wrap:anywhere}.source-validation{display:inline-grid;place-items:center;flex:none;width:25px;height:25px;border-radius:50%;font:700 17px/1 Arial,sans-serif}.source-validation.is-valid{color:#006400;background:#e5f4e5;border:1px solid #006400}.source-validation.is-invalid{color:#a00000;background:#fff0f0;border:1px solid #a00000}.source-validation.is-pending{color:#765d00;background:#fff7d6;border:1px solid #b58b00}.source-error-copy{display:grid;place-items:center;flex:none;width:34px;height:34px;min-height:34px;margin:0;padding:6px;border:1px solid #d9c49c;border-radius:7px;background:#fffdf7;color:#800020}.source-error-copy svg{width:20px;height:20px}.source-error-copy[hidden]{display:none}
    .source-remove-button{flex:none;width:auto;min-height:34px;margin:0;padding:7px 10px;font-size:12px}
    .source-toolbar{position:relative;display:flex;align-items:center;gap:8px;width:100%;margin:0 0 12px;padding:9px;border:1px solid #e8c98a;border-radius:10px;background:#fffaf0;flex-wrap:wrap}
    .source-url-wrap{display:flex;align-items:center;flex:1 1 250px;min-width:0;gap:0;border:1px solid #b9a98c;border-radius:8px;background:#fffdf7;overflow:hidden}.source-url-wrap input[type=url]{flex:1 1 auto;min-width:0;width:100%;margin:0;min-height:44px;padding:9px 8px;border:0;border-radius:0;background:transparent;font:14px Arial,sans-serif;box-shadow:none}.source-url-check{flex:none;width:auto;min-width:76px;min-height:36px;margin:4px;padding:7px 9px;border-radius:6px;background:#800020;color:#fff;font:700 12px Arial,sans-serif;white-space:nowrap}.source-url-check:disabled{opacity:.55;cursor:wait}.source-url-wrap:focus-within{outline:2px solid #006400;outline-offset:1px}
    .source-upload-trigger,.source-help-trigger{display:grid;place-items:center;flex:none;width:44px;height:44px;min-height:44px;margin:0;padding:9px;border-radius:8px}
    .source-upload-trigger{background:#006400}
    .source-upload-trigger svg{width:23px;height:23px}
    .source-help-trigger{width:34px;height:34px;min-height:34px;padding:0;border-radius:50%;background:#6c6259;font:700 18px Arial,sans-serif}
    .source-help-popover{position:absolute;z-index:20;top:calc(100% + 7px);right:0;width:min(calc(100vw - 48px),390px);padding:13px 14px;border:1px solid #d9c49c;border-radius:10px;background:#fffdf7;box-shadow:0 8px 24px rgba(40,25,15,.18);font:13px/1.45 Arial,sans-serif;color:#29231f}
    .source-help-popover[hidden],.source-status[hidden]{display:none}
    .source-help-popover strong{display:block;color:#800020;font-size:14px;margin-bottom:6px}
    .source-help-popover p{margin:7px 0}
    .source-status{flex:1 0 100%;margin:0;padding:2px 3px;font-size:12px;color:#665b50}
    .platform-scroll{width:100%;max-width:100%;overflow-x:hidden;overflow-y:visible;padding:0;box-sizing:border-box}
    #platformList{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:5px;width:100%;max-width:100%;min-width:0;box-sizing:border-box}
    .platform-group{margin:0;min-width:0;max-width:100%}.platform-group h4{margin:0 0 4px;color:#800020;font-size:13px;line-height:1.15;text-align:center;white-space:nowrap}
    .platform-list{display:flex;flex-direction:column;gap:4px;margin:0;min-width:0}
    .platform-choice{position:relative;width:100%;max-width:100%;min-width:0;margin:0;min-height:94px;padding:4px 2px 5px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;text-align:center;box-sizing:border-box;overflow:hidden;background:linear-gradient(180deg,#fff 0%,#fffaf0 100%);color:#29231f;border:1px solid #eadfc8;border-radius:8px;box-shadow:0 2px 7px rgba(60,35,20,.05);transition:transform .15s,border-color .15s,box-shadow .15s}
    .platform-icon{width:58px;height:58px;max-width:100%;display:block;object-fit:contain;object-position:center;padding:0;margin:0 auto;border:0;border-radius:0;background:transparent;box-shadow:none;flex:0 0 auto}
    .platform-choice .platform-icon{order:0}
    .platform-choice .platform-name{order:1;display:block;margin-top:2px;text-align:center}
    .platform-name{display:block;width:100%;max-width:100%;font-size:12px;font-weight:700;line-height:1.05;overflow-wrap:anywhere;text-align:center}
    .platform-choice.is-installed{position:relative;border:2px solid #8b1e1e;background:#fff4f4;color:#8b1e1e;padding-top:4px}
    .platform-choice.selected{border:2px solid #006400;background:#edf8ed;color:#006400}
    .platform-choice.is-disabled{opacity:.48;filter:grayscale(1);cursor:not-allowed;background:#f5f5f5;pointer-events:none}
    .platform-choice:focus-visible{outline:3px solid #006400;outline-offset:2px}
    .platform-choice:not(.is-disabled):active{transform:scale(.98)}
    .platform-warning{padding:11px 12px;border:1px solid #e5b84b;border-radius:9px;background:#fff8df;color:#6b4b00;font-weight:700;margin:12px 0}
    @media(max-width:520px){
      body{padding:8px 4px;overflow-x:hidden}
      .brand-header{gap:8px;margin-bottom:12px;padding:4px 2px 10px}
      .brand-header img{width:108px;height:44px}
      .brand-header span{font-size:17px}
      #platformList{grid-template-columns:repeat(5,minmax(0,1fr));gap:3px}
      .platform-group h4{font-size:9px;margin-bottom:3px;white-space:normal;line-height:1.05}
      .platform-list{gap:3px}
      .platform-choice{min-height:86px;padding:3px 1px 4px;gap:2px;border-radius:6px}
      .platform-icon{width:46px;height:46px}
      .platform-choice[data-platform="grav"] .platform-icon{width:46px;height:46px}
      .platform-name{font-size:8px;line-height:1.02;overflow-wrap:anywhere;padding:0 1px}
      .panel,.mode-card{padding:10px}
    }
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
\n    /* RBarut33AK: approved single-platform component manager layout */\n    .component-manager-card{min-height:0;padding:16px;background:#fffdf7;border:1px solid #e8c98a;border-radius:14px;box-shadow:0 5px 18px rgba(60,35,20,.08)}\n    .component-manager-head{padding:0 0 13px;margin:0 0 14px;border-bottom:1px solid #e8c98a}\n    .component-manager-identity{gap:12px}\n    .component-manager-head img{width:58px;height:58px;flex:0 0 58px}\n    .component-manager-platform-meta{align-items:flex-start}\n    .component-manager-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));align-items:stretch;gap:12px}\n    .component-group{min-width:0;padding:12px;border:1px solid #e8c98a;border-radius:10px;background:#fffaf0}\n    .component-group h3{margin:0 0 10px;color:#800020;font-size:16px;font-weight:700}\n    .component-source-toolbar{display:flex;flex-wrap:nowrap;align-items:center;gap:8px;margin:0 0 9px;padding:0;border:0;background:transparent}
    .component-source-toolbar{display:grid!important;grid-template-columns:40px minmax(0,1fr);align-items:center;gap:8px;width:100%;flex-wrap:nowrap}
    .component-source-toolbar>.component-upload-trigger{grid-column:1;grid-row:1}
    .component-source-toolbar>.component-url-field{grid-column:2;grid-row:1;width:100%;min-width:0;max-width:100%;flex:none}
    .component-source-toolbar>.component-url-field input[type=url]{display:block;width:100%;min-width:0;box-sizing:border-box}
    @media(max-width:560px){.component-source-toolbar{grid-template-columns:32px minmax(0,1fr);gap:5px}.component-source-toolbar>.component-upload-trigger{grid-column:1}.component-source-toolbar>.component-url-field{grid-column:2}}\n    .component-upload-trigger{width:40px;height:40px;min-width:40px;min-height:40px;flex:0 0 40px;padding:8px;border:1px solid #d9c59b;border-radius:8px;background:#fff;color:#800020}\n    .component-url-field{position:relative;display:flex;flex:1 1 auto;min-width:0;align-items:center}\n    .component-url-field input[type=url]{width:100%;min-width:0;min-height:40px;padding:8px 70px 8px 10px;border:1px solid #d9c59b;border-radius:8px;background:#fff;font-size:12px}\n    .component-url-field .source-url-check{position:absolute;right:4px;top:4px;bottom:4px;min-width:58px;min-height:30px;margin:0;padding:4px 7px;border:0;border-radius:6px;background:#800020;color:#fff;font-size:11px;font-weight:700}\n    .component-activate-toggle{width:17px;height:17px;flex:0 0 17px;margin:0 2px 0 0;accent-color:#800020;cursor:pointer}.component-activate-toggle:disabled{cursor:not-allowed;opacity:.55}
    .component-content-loader{display:flex;align-items:center;justify-content:center;gap:9px;min-height:38px;margin:10px 0;padding:7px 12px;border:1px solid #eadcc5;border-radius:9px;background:#fffaf0;color:#800020;font:600 11px Arial,sans-serif}.component-content-loader[hidden]{display:none}.component-loader-orbit{width:17px;height:17px;flex:none;border:2px solid #e8c98a;border-top-color:#800020;border-right-color:#800020;border-radius:50%;animation:rbarut33-spin .75s linear infinite}@keyframes rbarut33-spin{to{transform:rotate(360deg)}}@media(prefers-reduced-motion:reduce){.component-loader-orbit{animation:none;border-color:#800020}}
    .component-list{min-height:44px}\n    .component-theme-icon{display:inline-grid;place-items:center;flex:0 0 17px;width:17px;height:17px;color:#800020}.component-theme-icon svg{width:17px;height:17px}\n    .component-list li{gap:8px;padding:8px 3px}\n    .component-list li button.component-remove-item{width:30px;height:30px;min-width:30px}\n    .component-manager-card>.actions{margin-top:14px;display:flex;justify-content:center;align-items:stretch;gap:10px}.component-manager-card>.actions>button{flex:0 1 180px;width:180px;max-width:100%;margin:0}\n    .platform-choice.is-installed{padding-top:0;border-color:#006400;box-shadow:0 0 0 2px rgba(0,100,0,.12)}\n    @media(max-width:560px){.component-manager-card{padding:10px}.component-manager-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:7px}.component-group{padding:7px}.component-group h3{font-size:13px;margin-bottom:8px}.component-source-toolbar{gap:5px}.component-upload-trigger{width:49px!important;min-width:49px!important;height:32px!important;min-height:32px!important;flex-basis:49px;padding:3px!important;gap:2px}.component-upload-trigger span{font-size:8px}.component-upload-trigger svg{width:19px;height:19px}.component-url-field input[type=url]{min-height:32px;padding:5px 52px 5px 5px;font-size:10px}.component-url-field .source-url-check{right:3px;top:3px;bottom:3px;min-width:44px;min-height:26px;padding:3px;font-size:9px}.component-list li{font-size:10px;gap:3px}.component-manager-head img{width:48px;height:48px;flex-basis:48px}.component-manager-platform-meta strong{font-size:16px}}\n    .component-group-title{display:flex;align-items:center;gap:7px}.component-group-title svg{width:17px;height:17px;flex:none;color:#800020}.component-upload-trigger{width:32px!important;height:32px!important;min-height:32px!important;padding:5px!important;display:grid;place-items:center;flex:none}.component-upload-trigger svg{width:16px!important;height:16px!important}.component-source-toolbar{align-items:center!important}.component-url-field{min-width:0!important}.component-source-toolbar .source-url-wrap{min-width:0!important}.component-source-toolbar .source-url-wrap input[type=url]{min-width:0!important}
    .step[data-step="1"] .actions{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}.step[data-step="1"] #cleanupButton{margin-inline:auto;min-width:104px}.step[data-step="1"] .actions .source-validation{flex:0 0 25px}
    .step[data-step="7"]{width:100%;max-width:100%;box-sizing:border-box}.cleanup-manager{width:min(100%,760px);margin:0 auto;padding:18px;background:#fffdf7;border:1px solid #e8c98a;border-radius:14px;box-shadow:0 5px 18px rgba(60,35,20,.08);text-align:center}.cleanup-manager>.step-count{margin-bottom:8px}.cleanup-manager>h3{margin:5px 0 9px;color:#800020}.cleanup-manager>.cleanup-intro{max-width:620px;margin:0 auto 16px;line-height:1.5}.cleanup-manager .panel{margin:0 auto 14px;text-align:left;max-width:100%;box-sizing:border-box}.cleanup-manager .cleanup-inventory{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:5px 18px;max-height:300px;overflow:auto;padding:10px 12px;margin:10px 0 0;background:#fff;border:1px solid #eee2cc;border-radius:9px}.cleanup-manager .cleanup-inventory li{overflow-wrap:anywhere}.cleanup-manager .actions{display:flex;justify-content:center;align-items:stretch;gap:10px}.cleanup-manager .actions>button{flex:0 1 180px;width:180px;max-width:100%;min-width:0;margin:0}.cleanup-manager .progress-summary{max-width:100%;margin:0 auto 14px;text-align:left}.cleanup-manager #cleanupDonePanel{text-align:center}.cleanup-manager #cleanupDonePanel .actions{justify-content:center}.component-list li .component-item-meta{display:flex;align-items:center;gap:7px;min-width:0;flex-wrap:wrap}.component-list li .component-item-kind{font-size:10px;color:#766b5f;background:#f1eadc;border-radius:10px;padding:2px 7px;white-space:nowrap}.component-list li .component-item-name{overflow-wrap:anywhere}@media(max-width:560px){.cleanup-manager{padding:11px}.cleanup-manager .cleanup-inventory{grid-template-columns:1fr;max-height:240px}.cleanup-manager>.cleanup-intro{font-size:12px}}</style></head><body>';
    echo '<header class="brand-header" id="brandHeader"><img src="https://raw.githubusercontent.com/rbarut33/RBarut33-tema/main/assets/img/logo.png" alt="RBarut33 logosu" onerror="this.onerror=null;this.src=&quot;https://raw.githubusercontent.com/rbarut33/RBarut33-tema/main/assets/img/icon-192.png&quot;"><span>Aktarma ve Kurulum</span></header>';

    echo '<form id="installer" autocomplete="off" enctype="multipart/form-data"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="rbarut33_sid" value="' . $sessionId . '"><input type="hidden" id="selected_platform" name="selected_platform" value="' . htmlspecialchars($defaultPlatform, ENT_QUOTES, 'UTF-8') . '"><input type="hidden" id="initialInstalledPlatforms" value="' . $initialInstalledJson . '"><input type="hidden" id="initialPartialInstallations" value="' . $initialPartialJson . '">';
    echo '<section class="step active" data-step="1"><div class="source-toolbar" id="packageSourceToolbar"><input type="hidden" id="packageSourceState" value="' . htmlspecialchars((string)(($_SESSION['package_source']['type']??'')), ENT_QUOTES, 'UTF-8') . '"><button type="button" class="source-upload-trigger" id="choosePackageFile" aria-label="Özel ZIP dosyası seç" title="Özel ZIP dosyası seç"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V3m0 0L7.5 7.5M12 3l4.5 4.5M4 15v5h16v-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button><div class="source-url-wrap"><input type="url" id="packageSourceUrl" name="package_source_url" inputmode="url" placeholder="ZIP bağlantısını yapıştırın" aria-label="ZIP bağlantısı (HTTPS)"><button type="button" id="checkPackageUrl" class="source-url-check" aria-label="ZIP bağlantısını kontrol et" title="Bağlantıyı kontrol et">Kontrol</button></div><button type="button" class="source-help-trigger" id="packageSourceHelpButton" aria-label="Paket kaynağı hakkında bilgi" aria-expanded="false" aria-controls="packageSourceHelp">?</button><div class="source-help-popover" id="packageSourceHelp" role="note" hidden><strong>Paket aktarma seçenekleri</strong><p>Soldaki simgeyle cihazınızdan Özel ZIP dosyası seçebilirsiniz. Yanındaki alana doğrudan ZIP bağlantısı yapıştırabilirsiniz. GitHub, GitLab, Bitbucket ve Codeberg adresleri (.git, proje sayfası veya desteklenen dal bağlantısı) da ZIP bağlantısı olarak kullanılabilir; varsayılan dal otomatik belirlenerek indirilebilir ZIP arşivine dönüştürülür.</p><p>Bu adreslerin herkese açık olması gerekir; erişim isteyen bağlantılar desteklenmez. Paket, kurulum aracının dosya aktarım yapısına uygun olmalıdır. Doğrulama başarılı olursa İleri düğmesinden önce yeşil tik görünür. Hata durumunda kırmızı işaret ve açıklama gösterilir; ayrıntılı sunucu kontrol sonuçları aşağıdaki kontrol listesinde yer alır. Bağlantı hatasını kopyalama simgesiyle alabilirsiniz.</p></div><input type="file" id="packageSourceFile" name="package_source_file" accept=".zip,application/zip,application/x-zip-compressed" hidden><p id="packageSourceStatus" class="source-status" role="status" aria-live="polite" hidden></p><button type="button" id="copyPackageSourceError" class="source-error-copy" aria-label="Hata mesajını kopyala" title="Hata mesajını kopyala" hidden><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="12" height="13" rx="2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg></button></div><div class="platform-scroll"><div id="platformList">
<div class="platform-group"><h4>CMS</h4><div class="platform-list">
<div class="platform-choice" role="button" tabindex="0" data-platform="wordpress"><img class="platform-icon" src="https://cdn.simpleicons.org/wordpress/21759B" alt="WordPress logosu" loading="lazy" referrerpolicy="no-referrer"><span class="platform-name">WordPress</span></div>
<div class="platform-choice" role="button" tabindex="0" data-platform="drupal"><img class="platform-icon" src="https://cdn.simpleicons.org/drupal/0678BE" alt="RBarut33 Drupall logosu" loading="lazy" referrerpolicy="no-referrer"><span class="platform-name">RBarut33 Drupall</span></div>
<div class="platform-choice" role="button" tabindex="0" data-platform="joomla"><img class="platform-icon" src="https://cdn.simpleicons.org/joomla/F44321" alt="Joomla logosu" loading="lazy" referrerpolicy="no-referrer"><span class="platform-name">Joomla</span></div>
<div class="platform-choice" role="button" tabindex="0" data-platform="processwire"><img class="platform-icon" src="https://www.google.com/s2/favicons?domain=processwire.com&sz=128" alt="ProcessWire logosu" loading="lazy" referrerpolicy="no-referrer"><span class="platform-name">ProcessWire</span></div></div></div>
<div class="platform-group"><h4>Blog</h4><div class="platform-list"><div class="platform-choice" role="button" tabindex="0" data-platform="grav"><img class="platform-icon" src="https://getgrav.org/user/pages/media/grav-symbol.svg" alt="Grav logosu" loading="lazy" decoding="async"><span class="platform-name">Grav</span></div></div></div>
<div class="platform-group"><h4>Forum</h4><div class="platform-list"><div class="platform-choice" role="button" tabindex="0" data-platform="phpbb"><img class="platform-icon" src="https://www.google.com/s2/favicons?domain=phpbb.com&sz=128" alt="phpBB logosu" loading="lazy" referrerpolicy="no-referrer"><span class="platform-name">phpBB</span></div></div></div>
<div class="platform-group"><h4>Ticaret</h4><div class="platform-list">
<div class="platform-choice" role="button" tabindex="0" data-platform="prestashop"><img class="platform-icon" src="https://cdn.simpleicons.org/prestashop/DF0067" alt="PrestaShop logosu" loading="lazy" referrerpolicy="no-referrer"><span class="platform-name">PrestaShop</span></div>
<div class="platform-choice" role="button" tabindex="0" data-platform="opencart"><img class="platform-icon" src="https://upload.wikimedia.org/wikipedia/commons/1/1a/OpenCart_icon.svg" alt="OpenCart logosu" loading="lazy" referrerpolicy="no-referrer"><span class="platform-name">OpenCart</span></div></div></div>
<div class="platform-group"><h4>Eğitim</h4><div class="platform-list"><div class="platform-choice" role="button" tabindex="0" data-platform="moodle"><img class="platform-icon" src="https://cdn.simpleicons.org/moodle/F98012" alt="Moodle logosu" loading="lazy" referrerpolicy="no-referrer"><span class="platform-name">Moodle</span></div></div></div>
</div></div><div id="platformInfo" class="mode-card" hidden><strong id="platformInfoName"></strong><p id="platformInfoDescription"></p><p id="platformInfoVersion"></p></div><ul class="check-list" id="preflightChecks" hidden><li>Sunucu kontrolü başlatılıyor...</li></ul><p id="preflightStatus" role="status" hidden></p><div class="actions"><button type="button" class="secondary back" data-back="1" disabled>Geri</button><button type="button" class="green" id="cleanupButton">Temizle</button><span id="packageSourceValidation" class="source-validation" role="status" aria-live="polite" hidden></span><button type="button" class="next" data-next="2" id="preflightNext" disabled>İleri</button></div></section>';
    echo '<div id="platformConfirm" class="modal-backdrop" hidden><div class="modal-panel" role="dialog" aria-modal="true" aria-labelledby="platformConfirmTitle"><b id="platformConfirmTitle">Kurulum onayı</b><p id="platformConfirmText"></p><div class="actions"><button type="button" class="secondary" id="cancelPlatformChange">Vazgeç</button><button type="button" id="confirmPlatformChange">Evet, devam et</button></div></div></div>';
    echo '<section class="step" data-step="2"><div class="step-count">AŞAMA 2 / 4</div><p class="step-help">Seçilen platform: <strong id="selectedPlatformStep2">RBarut33 Drupall</strong></p><h3>Kurulum hazırlığı</h3><p>Platforma ait kurulum hazırlıkları tamamlanır. RBarut33 Drupall paketi için özel erişim anahtarı doğrulaması uygulanır.</p>';
    
    echo '<div class="panel" id="recoveryPanel" hidden><b>Mevcut site için sahiplik doğrulaması</b><p>Hosting dosya yöneticisinde proje ana dizinindeki <code>rbarut33-recovery.php</code> dosyasına tanımladığınız kurtarma kodunu girin.</p><label for="recovery_code">Site sahibinin kurtarma kodu</label><input id="recovery_code" name="recovery_code" type="password" autocomplete="off" placeholder="Kurtarma kodu"></div>';
    echo '<div id="drupalKeyPanel" class="panel" hidden><b>RBarut33 Drupall kurulum erişim anahtarı</b><p>Bu doğrulama yalnızca RBarut33 Drupall paketine aittir. Anahtarı kopyalayıp doğrulama alanına yapıştırın.</p><label for="generated_key">RBarut33 Drupall erişim anahtarı</label><div class="key-row"><input class="key-field" id="generated_key" type="text" value="" readonly><button type="button" id="copyKey" class="green">Kopyala</button></div><label for="verify_key">Anahtarı doğrulayın</label><div class="key-row"><input id="verify_key" type="text" autocomplete="off" spellcheck="false" placeholder="Kopyaladığınız anahtarı buraya yapıştırın"><button type="button" id="pasteKey" class="secondary">Yapıştır</button></div><p id="keyVerifyMessage" role="status">RBarut33 Drupall erişim anahtarı henüz doğrulanmadı.</p></div>';
    echo '<div class="panel"><b>Kurulum</b><p>İndirmeden önce paket kaynağı kontrol edilir. İndirilen arşivin bütün dosyaları aktarım başlamadan doğrulanır; aktarım sonunda temel kurulum dosyaları yeniden kontrol edilir.</p>';
    echo '<p><strong>Yükleyici korunur.</strong> Kurulum tamamlandığında da rbarut33ak.php aynı konumda kalır; kaldırma işlemi sırasında da silinmez.</p></div>';
    echo '<div class="actions"><button type="button" class="secondary back" data-back="1">Geri</button><button type="button" class="next" data-next="3">Kuruluma geç</button></div></section>';
    echo '<section class="step" data-step="3"><div class="step-count">AŞAMA 3 / 4</div><p class="step-help">Kurulacak platform: <strong id="selectedPlatformStep3">RBarut33 Drupall</strong></p><h3>Dosyaların kontrolü ve aktarılması</h3>';
    echo '<p>Önce kaynak erişimi ve dosya envanteri kontrol edilir. Kontrol başarılıysa paket indirilir; arşivdeki dosyalar doğrulandıktan sonra aynı kurulum akışında hedef dizine aktarılır ve son kontroller yapılır. Bu aşamada sayfayı kapatmayın.</p>';
    echo '<div class="progress-summary" id="progressSummary"><strong id="currentProgress">Kurulum ilerlemesi · %0</strong><span id="currentDetail">Sıra: paket indirme → dosyaları yerleştirme → temel dosyaları doğrulama.</span></div>';
    echo '<div class="track overall-track" role="progressbar" aria-label="Toplam kurulum ilerlemesi" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><div class="fill" id="overallProgressBar"></div></div><div class="stage overall-stage"><span id="currentStage">1/3 · Paket veya eksik dosyaları indirme</span><span id="overallProgressPct" class="stage-percent">%0</span></div><p class="step-help">Tek çubuk üç eşit bölümdür: ilk üçte bir indirme, ikinci üçte bir dosyaları yerleştirme, son üçte bir temel dosyaları doğrulama.</p>';
    echo '<div class="actions"><button type="button" class="secondary back" data-back="2" id="backToOptions">Geri</button><button id="start" type="submit">Kurulumu başlat</button></div><div class="log-head"><b>İşlem kayıtları</b><button type="button" id="copyLogs" class="secondary">Hata kayıtlarını kopyala</button></div><pre id="log">Kurulum başlatılmaya hazır.</pre></section>';
    echo '<section class="step" data-step="5"><input type="hidden" name="confirm_remove" value="yes"><div class="step-count">KALDIRMA İŞLEMİ</div><div class="mode-card"><h3><span id="removeConfirmPlatform">Kurulu platform</span> kaldırılsın mı?</h3><p>Bu işlem, bu kurulum aracının bulunduğu yayın dizinindeki kurulum dosyalarını ve klasörlerini kaldırır. İşlem geri alınamaz.</p></div><div class="progress-summary" id="removeProgress" hidden><strong id="removeProgressTitle">Temizleniyor... %0</strong><span id="removeProgressDetail">Silme işlemi bekleniyor.</span><div class="track"><div class="fill" id="removeProgressBar"></div></div></div><div class="actions"><button type="button" class="secondary" id="backFromRemove">Geri</button><button type="button" class="danger" id="confirmRemove">Kaldırmayı başlat</button></div><pre id="removeLog" hidden></pre></section>';
    echo '<section class="step" data-step="6"><div class="success-mark">✓</div><h3 style="color:#006400">Kaldırma işlemi tamamlandı.</h3><p>Yeni bir platform yüklemek için devam edebilirsiniz.</p><div class="actions"><button type="button" class="secondary back" data-back="1">Geri</button><button type="button" id="selectNewPlatform">Yeni platform seç</button></div></section>';
    $customFile=TARGET_DIR.DIRECTORY_SEPARATOR.'.rbarut33-custom.php';
    if(is_file($customFile)){
        $c=(array)(include $customFile);$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
        echo '<section class="step" data-step="9"><div class="step-count">ÖZEL PAKET</div><h3 id="customName">'.$h($c['name']??'Özel paket').'</h3><div class="panel" style="overflow-wrap:anywhere"><p>Kaynak: '.(!empty($c['url'])?'<a href="'.$h($c['url']).'" target="_blank" rel="noopener noreferrer">'.$h($c['url']).'</a>':'Yüklenen ZIP dosyası').'</p>'.(!empty($c['size'])?'<p>Boyut: '.$h(number_format((int)$c['size'])).' bayt</p>':'').'<p>Kurulum tarihi: '.$h($c['date']??'').'</p><p><a href="./" target="_blank" rel="noopener">Siteyi aç</a></p></div><div class="actions"><button type="button" class="secondary" id="backCustom">Geri</button><button type="button" class="danger" id="removeCustom">Paketi kaldır</button></div></section>';
    }
    echo '<section class="step" data-step="10"><div class="step-count">ONARIM</div><h3>Eksik dosyaları geri yükle</h3><div class="panel" style="overflow-wrap:anywhere"><p id="repairStatus">Önce tarayın. Tarama hiçbir dosyayı değiştirmez.</p><label><input type="checkbox" id="repairReplace"> Değiştirilmiş çekirdek dosyaları da yenile (eskisi yedeklenir)</label><ul id="repairList" style="max-height:240px;overflow:auto"></ul></div><div class="actions"><button type="button" class="secondary" id="repairBack">Geri</button><button type="button" id="repairScan">Tara</button><button type="button" class="green" id="repairRun" disabled>Geri yükle</button></div><p><label><input type="checkbox" id="repairForce"> Sürüm farklı olsa da yeniden kur (veritabanı yedeği aldım)</label></p><p><button type="button" class="green" id="repairAll">Yeniden kur</button></p><p id="repairNote">Veritabanı, içerikler, ayarlar ve kendi tema ile eklentileriniz korunur.</p></section>';
    echo '<section class="step" data-step="7"><div class="cleanup-manager"><div class="step-count">TEMİZLEME ALANI</div><h3>Yayın dizini temizliği</h3><p class="cleanup-intro">Yayın dizinindeki dosya ve klasörler taranır. İşlem öncesinde silinecek içerik listelenir; yalnızca <code>rbarut33ak.php</code> kurulum aracı korunur. Temizleme işlemi geri alınamaz.</p><div class="panel"><strong id="cleanupInventorySummary">Dosya ve klasörler taranıyor...</strong><input type="search" id="cleanupFilter" placeholder="Dosya veya klasör ara" aria-label="Dosya veya klasör ara"><ul id="cleanupInventoryList" class="cleanup-inventory"><li>Sunucu yanıtı bekleniyor.</li></ul><p id="cleanupInventoryStatus" role="status"></p></div><div id="cleanupProgressPanel" class="progress-summary" hidden><strong id="cleanupProgressTitle">Temizleme başlatılıyor...</strong><span id="cleanupProgressDetail">Dosyalar kaldırılıyor.</span></div><div class="actions" id="cleanupActions"><button type="button" class="secondary" id="backFromCleanup">Geri</button><button type="button" class="danger" id="openCleanupConfirm" disabled>Temizliği başlat</button></div><div id="cleanupDonePanel" hidden><p style="color:#006400;font-weight:700">Temizleme işlemi tamamlandı. Kurulum aracı korundu.</p><div class="actions"><button type="button" id="reloadAfterCleanup">Sayfayı yenile</button></div></div></div></section>';
    echo '<div id="cleanupConfirmModal" class="modal-backdrop" hidden><div class="modal-panel" role="dialog" aria-modal="true" aria-labelledby="cleanupConfirmTitle"><b id="cleanupConfirmTitle">Tüm site dosyaları kaldırılsın mı?</b><p>Bu işlem yayın dizinindeki listelenen bütün dosya ve klasörleri kalıcı olarak siler. Yalnızca rbarut33ak.php kurulum aracı korunur. İşlem geri alınamaz. Devam etmek istediğinizi onaylayın.</p><div class="actions"><button type="button" class="secondary" id="cancelCleanupConfirm">Vazgeç</button><button type="button" class="danger" id="confirmCleanupStart">Evet, temizle</button></div></div></div>';
    echo '<section class="step" data-step="4"><div class="step-count">AŞAMA 4 / 4</div><h3 style="color:#006400">Tebrikler, <span id="installedPlatformName">RBarut33 Drupall</span> kuruldu!</h3><p><strong id="installedPlatformSummary">RBarut33 Drupall</strong> platformunun tam kurulum paketi yayın dizinine aktarıldı. Kurulumu tamamlamak için platformun kendi kurulum sihirbazını açın.</p><p class="step-help">Yükleyici dosyası rbarut33ak.php korundu.</p><div class="actions"><button type="button" class="secondary back" data-back="3">Geri</button><button type="button" id="goSite">Kurulum sihirbazını aç</button></div><p class="step-help">Kurulum sihirbazı açılmazsa işlem kayıtlarını kontrol edin.</p></section>';
    echo '</form>';
    echo '<section class="step" data-step="8"><div class="component-manager" id="componentManager"><div class="component-manager-card"><div class="component-manager-head"><div class="component-manager-identity"><img id="componentManagerLogo" alt=""><div class="component-manager-platform-meta"><strong id="componentManagerTitle">Platform</strong><span>Kurulum platformu</span><small><i aria-hidden="true"></i> Kurulu</small></div></div><span class="platform-tools"><button type="button" class="component-remove-platform" id="repairPlatform" aria-label="Eksik dosyaları onar" title="Eksik ve bozuk dosyaları geri yükle"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 0 0-14-4L4 9m0-5v5h5M4 13a8 8 0 0 0 14 4l2-2m0 5v-5h-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button><button type="button" class="danger component-remove-platform" id="removeInstalledPlatform" aria-label="Platform kurulumunu kaldır" title="Platformu ve bileşenlerini kaldır"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m-9 0 1 13h10l1-13M10 11v5m4-5v5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></button></span></div><div class="component-platform-info" id="componentPlatformInfo"><strong id="componentPlatformInfoName">Platform bilgileri</strong><p id="componentPlatformInfoDescription"></p><small id="componentPlatformInfoVersion"></small></div><div class="component-content-loader" id="componentContentLoader" hidden><span class="component-loader-orbit" aria-hidden="true"></span><span id="componentContentLoaderText">İçerik güncelleniyor...</span></div><div class="component-manager-grid"><section class="component-group" id="themePanel"><h3 class="component-group-title"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3a9 9 0 1 0 0 18h1.2a1.8 1.8 0 0 0 1.3-3.1 1.7 1.7 0 0 1 1.2-2.9H18a3 3 0 0 0 3-3c0-5-4-9-9-9Z" fill="none" stroke="currentColor" stroke-width="1.7"/><circle cx="7.5" cy="11" r="1" fill="currentColor"/><circle cx="10" cy="7.5" r="1" fill="currentColor"/><circle cx="15" cy="8" r="1" fill="currentColor"/><circle cx="17" cy="12" r="1" fill="currentColor"/></svg>Temalar</h3><div class="source-toolbar component-source-toolbar"><button type="button" class="source-upload-trigger component-upload-trigger" id="chooseThemeFile" aria-label="Tema ZIP dosyası seç" title="Tema ZIP dosyası seç"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V3m0 0L7.5 7.5M12 3l4.5 4.5M4 15v5h16v-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Yükle</span></button><div class="source-url-wrap component-url-field"><input type="url" id="themeUrlInput" placeholder="ZIP / URL" aria-label="Tema ZIP veya URL bağlantısı"><button type="button" id="themeUrlCheck" class="source-url-check">Kontrol</button></div><input type="file" id="themeZipInput" accept=".zip,application/zip,application/x-zip-compressed" hidden></div><p class="component-manager-message" id="themeManagerMessage"></p><ul class="component-list" id="themeComponentList"><li class="component-empty">Yüklenmiş tema bulunamadı.</li></ul></section><section class="component-group" id="pluginPanel"><h3 class="component-group-title"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 4a2 2 0 1 1 4 0v2h3a2 2 0 0 1 2 2v3h2a2 2 0 1 1 0 4h-2v3a2 2 0 0 1-2 2h-3v-2a2 2 0 1 0-4 0v2H6a2 2 0 0 1-2-2v-3h2a2 2 0 1 0 0-4H4V8a2 2 0 0 1 2-2h3V4Z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>Eklentiler</h3><div class="source-toolbar component-source-toolbar"><button type="button" class="source-upload-trigger component-upload-trigger" id="choosePluginFile" aria-label="Eklenti ZIP dosyası seç" title="Eklenti ZIP dosyası seç"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V3m0 0L7.5 7.5M12 3l4.5 4.5M4 15v5h16v-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Yükle</span></button><div class="source-url-wrap component-url-field"><input type="url" id="pluginUrlInput" placeholder="ZIP / URL" aria-label="Eklenti ZIP veya URL bağlantısı"><button type="button" id="pluginUrlCheck" class="source-url-check">Kontrol</button></div><input type="file" id="pluginZipInput" accept=".zip,application/zip,application/x-zip-compressed" hidden></div><p class="component-manager-message" id="pluginManagerMessage"></p><ul class="component-list" id="pluginComponentList"><li class="component-empty">Yüklenmiş eklenti bulunamadı.</li></ul></section></div><section class="component-group transfer-section" id="importSection"><h3 class="component-group-title">İçe Aktar</h3>
<section class="transfer-control" id="importPanel"><strong>WordPress içerikleri · XML / JSON</strong><p class="component-manager-message">WordPress WXR XML veya JSON dosyasını bilgisayarınızdan yükleyin ya da doğrudan bağlantısını girin.</p><div class="source-toolbar component-source-toolbar"><button type="button" class="source-upload-trigger component-upload-trigger" id="chooseImportFile" aria-label="XML veya JSON dosyası yükle" title="XML veya JSON dosyası yükle"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V3m0 0L7.5 7.5M12 3l4.5 4.5M4 15v5h16v-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Dosya yükle</span></button><div class="source-url-wrap component-url-field"><input type="url" id="importUrlInput" placeholder="XML / JSON bağlantısı" aria-label="XML veya JSON dosyası bağlantısı"><button type="button" id="importUrlRun" class="source-url-check">Aktar</button></div><input type="file" id="importFileInput" accept=".xml,.json,application/xml,text/xml,application/json" hidden></div><p class="component-manager-message" id="importManagerMessage"></p></section>
<section class="transfer-control" id="siteBackupPanel"><strong>Site yedeği · ZIP / SQL</strong><p class="component-manager-message">Site yedeğini dosya olarak yükleyin veya yedek dosyasının bağlantısını girin.</p><div class="source-toolbar component-source-toolbar"><button type="button" class="source-upload-trigger component-upload-trigger" id="backupChooseFile" aria-label="ZIP veya SQL yedeği yükle" title="ZIP veya SQL yedeği yükle"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V3m0 0L7.5 7.5M12 3l4.5 4.5M4 15v5h16v-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Dosya yükle</span></button><div class="source-url-wrap component-url-field"><input type="url" id="backupUrlInput" placeholder="ZIP / SQL yedek bağlantısı" aria-label="Site yedeği bağlantısı"><button type="button" id="backupUrlRun" class="source-url-check">Aktar</button></div><input type="file" id="backupFileInput" accept=".zip,.sql,application/zip,application/sql" hidden></div><label id="backupConfirmArea" class="transfer-control"><input type="checkbox" id="backupConfirm"> İçe aktarmanın mevcut veritabanı ve dosyaların üzerine yazacağını anlıyorum (önce otomatik güvenlik yedeği alınır)</label><p class="component-manager-message" id="backupMessage"></p></section></section>
<section class="component-group transfer-section" id="exportSection"><h3 class="component-group-title">Dışa Aktar</h3><section class="transfer-control" id="contentExportControls"><strong>WordPress içerikleri</strong><p class="component-manager-message">Yazıları, sayfaları veya tüm WordPress içeriğini XML (WXR) dosyası olarak indirin.</p><select id="exportContent" aria-label="Dışa aktarılacak içerik"><option value="post">Yazılar</option><option value="page">Sayfalar</option><option value="all">Tüm içerik</option></select><button type="button" id="exportRun" class="green">XML olarak indir</button></section><section class="transfer-control" id="backupExportControls"><strong>Site yedeği</strong><p class="component-manager-message">Veritabanı ve site dosyalarını ZIP paketi olarak indirin.</p><label><input type="checkbox" id="backupWithCode"> Tema ve eklentileri de dahil et</label><button type="button" id="backupExportRun" class="green">Site yedeğini ZIP olarak indir</button></section></section><div class="actions"><button type="button" class="secondary" id="backComponentManager">Geri</button></div></div></div></section>';

    echo '<script>
    const form=document.getElementById("installer"),log=document.getElementById("log"),btn=document.getElementById("start");
    const steps=[...document.querySelectorAll(".step")];
    const overallProgressBar=document.getElementById("overallProgressBar"),overallProgressPct=document.getElementById("overallProgressPct"),currentStage=document.getElementById("currentStage");
    const progressTitle=document.getElementById("currentProgress"),progressDetail=document.getElementById("currentDetail");
    const actionField=document.createElement("input");actionField.type="hidden";actionField.name="action";actionField.value="install";form.appendChild(actionField);
    const platformField=document.getElementById("selected_platform"),platformModal=document.getElementById("platformConfirm");
    let selectedPlatform=platformField.value,pendingPlatform="",keyVerified=false,preflightPassed=false;
    const platformNames={custom:"Özel ZIP",drupal:"RBarut33 Drupall",grav:"Grav",joomla:"Joomla",moodle:"Moodle",opencart:"OpenCart",phpbb:"phpBB",prestashop:"PrestaShop",processwire:"ProcessWire",wordpress:"WordPress"};
    const initialInstalled=JSON.parse(document.getElementById("initialInstalledPlatforms").value||"[]");
    const initialPartial=JSON.parse(document.getElementById("initialPartialInstallations").value||"{}");
    function partialSummary(data){return Object.entries(data||{}).map(([name,item])=>name+": "+item.count+" mevcut dosya ("+(item.files||[]).join(", ")+")").join(" · ");}
    let installedPlatformKey="";
    function applyInstalledState(names){const installedMap={"drupal":"drupal","grav":"grav","joomla":"joomla","moodle":"moodle","opencart":"opencart","phpbb":"phpbb","prestashop":"prestashop","wordpress":"wordpress","processwire":"processwire","custom":"custom"};const detectedList=(Array.isArray(names)?names:[]).map(v=>String(v&&typeof v==="object"?(v.platform||v.name||v.slug||""):v||"").trim().toLowerCase()).map(v=>installedMap[v]||v).filter(v=>Object.values(installedMap).includes(v));const detectedSet=new Set(detectedList);installedPlatformKey=detectedList[0]||"";const next=document.getElementById("preflightNext");document.querySelectorAll(".platform-choice").forEach(b=>{const isInstalled=detectedSet.has(b.dataset.platform);const otherInstalled=detectedSet.size>0&&!isInstalled;b.classList.toggle("is-disabled",otherInstalled);b.classList.toggle("is-installed",isInstalled);const mark=b.querySelector(".installed-menu-trigger");if(mark)mark.remove();b.title=isInstalled?platformNames[b.dataset.platform]+" yönetim, temalar ve eklentiler sayfasını aç":"";b.setAttribute("aria-label",platformNames[b.dataset.platform]+(isInstalled?" yönetim, temalar ve eklentiler alanını aç":""));b.setAttribute("aria-disabled",otherInstalled?"true":"false");b.tabIndex=otherInstalled?-1:0;});next.disabled=detectedSet.size>0||!selectedPlatform;const bar=document.getElementById("packageSourceToolbar");if(bar){bar.inert=detectedSet.size>0;bar.classList.toggle("is-locked",detectedSet.size>0);const customPage=detectedSet.has("custom")&&!!document.getElementById("customName");bar.hidden=customPage;let open=document.getElementById("customSiteButton");if(customPage&&!open){open=document.createElement("button");open.type="button";open.id="customSiteButton";open.style.cssText="width:100%;margin-bottom:10px;overflow-wrap:anywhere";open.textContent="📦 "+document.getElementById("customName").textContent+" · Sayfayı aç";open.onclick=()=>showStep(9);bar.before(open);document.getElementById("backCustom").onclick=()=>showStep(1);document.getElementById("removeCustom").onclick=()=>showStep(5);}}}
    applyInstalledState(initialInstalled);
    const packageSourceToolbar=document.getElementById("packageSourceToolbar");const platformInfo={custom:{description:"Seçtiğiniz ZIP arşivi, belirli bir platform seçmeden yayın dizinine aktarılır.",version:"Kullanıcı tarafından seçilen ZIP paketi"},drupal:{description:"RBarut33 Drupall paketi. Dosyalar aktarıldıktan sonra kendi kurulum ekranı açılır.",version:"2.3.1"},wordpress:{description:"WordPress içerik yönetimi ve site yayınlama platformu.",version:"Güncel kararlı paket"},joomla:{description:"Joomla içerik yönetim sistemi.",version:"6.2.2"},processwire:{description:"ProcessWire içerik yönetim sistemi.",version:"Güncel ana dal paketi"},grav:{description:"Grav dosya tabanlı içerik ve blog platformu.",version:"Güncel kararlı paket"},phpbb:{description:"phpBB topluluk forum yazılımı.",version:"3.3.20"},prestashop:{description:"PrestaShop çevrim içi mağaza platformu.",version:"9.2.2"},opencart:{description:"OpenCart çevrim içi mağaza platformu.",version:"Güncel ana dal paketi"},moodle:{description:"Moodle öğrenme yönetim sistemi.",version:"5.3 kararlı dalı"}};function paintPlatform(){paintPlatformPackageSource();document.querySelectorAll(".platform-choice").forEach(b=>{const on=!!selectedPlatform&&b.dataset.platform===selectedPlatform;b.classList.toggle("selected",on);const name=b.querySelector(".platform-name");if(name)name.textContent=(on?"✓ ":"")+platformNames[b.dataset.platform];});["selectedPlatformStep2","selectedPlatformStep3","installedPlatformName","installedPlatformSummary"].forEach(id=>{const el=document.getElementById(id);if(el)el.textContent=platformNames[selectedPlatform]||"Henüz seçilmedi";});const info=platformInfo[selectedPlatform],panel=document.getElementById("platformInfo");if(panel){panel.hidden=!info;document.getElementById("platformInfoName").textContent=platformNames[selectedPlatform]||"";document.getElementById("platformInfoDescription").textContent=info?info.description:"";document.getElementById("platformInfoVersion").textContent=info?"Paket bilgisi: "+info.version:"";}const keyPanel=document.getElementById("drupalKeyPanel");if(keyPanel)keyPanel.hidden=selectedPlatform!=="drupal";const next=document.querySelector(".step[data-step=\"2\"] .next");if(next)next.disabled=!selectedPlatform||!preflightPassed||(selectedPlatform==="drupal"&&!keyVerified);}
    document.querySelectorAll(".platform-choice").forEach(b=>{const choose=()=>{const next=b.dataset.platform;if(b.classList.contains("is-installed")){openComponentManager(next);return;}if(b.classList.contains("is-disabled")||installedPlatformKey)return;if(next===selectedPlatform)return;pendingPlatform=next;document.getElementById("platformConfirmTitle").textContent=platformNames[next]+" kurulumu yapılsın mı?";document.getElementById("platformConfirmText").textContent="Seçilen platform: "+platformNames[next]+". Devam ettiğinizde önce sunucu ve paket kontrolleri yapılacak.";platformModal.hidden=false;};b.addEventListener("click",choose);b.addEventListener("keydown",e=>{if(e.key==="Enter"||e.key===" "){e.preventDefault();choose();}});});
    document.getElementById("cancelPlatformChange").addEventListener("click",()=>{pendingPlatform="";platformModal.hidden=true;});
    document.getElementById("confirmPlatformChange").addEventListener("click",()=>{if(!pendingPlatform)return;preflightPassed=false;sourceVerified=false;sourceUrlInput.value="";sourceStatus.hidden=true;if(copySourceError)copySourceError.hidden=true;paintSourceValidation("");selectedPlatform=pendingPlatform;platformField.value=selectedPlatform;pendingPlatform="";platformModal.hidden=true;paintPlatform();document.querySelector(".platform-scroll").hidden=true;document.getElementById("platformInfo").hidden=false;document.getElementById("preflightChecks").hidden=false;document.getElementById("preflightStatus").hidden=false;document.getElementById("preflightChecks").innerHTML="<li>Sunucu kontrolleri başlatılıyor...</li>";document.getElementById("preflightStatus").textContent="";document.getElementById("preflightNext").disabled=true;runPreflight();});
    paintPlatform();
    document.getElementById("selectNewPlatform").addEventListener("click",()=>window.location.reload());
    async function runPreflight(){
      if(!platformField.value){document.getElementById("preflightStatus").textContent="Önce yüklemek istediğiniz platformu seçin.";return;}
      try{
        const data=new FormData(form);data.set("action","preflight");
        const response=await fetch(location.href,{method:"POST",body:data,cache:"no-store"});
        const result=await response.json();
        const list=document.getElementById("preflightChecks");list.innerHTML="";
        (result.checks||[]).forEach(check=>{const li=document.createElement("li");li.style.color=check[1]?"#006400":"#a00000";li.textContent=(check[1]?"✓ ":"✗ ")+check[0]+": "+check[2];list.appendChild(li);});
        applyInstalledState(result.installed_platforms||[]);
        preflightPassed=!!result.ok;
        const partialText=partialSummary(result.partial_installations||{});
        document.getElementById("preflightStatus").textContent=result.installed_platforms&&result.installed_platforms.length?"Kurulu platform bulundu. Önce kaldırma işlemini kullanın.":(partialText?"Önceki denemeden kalan dosyalar bulundu: "+partialText+". Mevcut dosyalar korunacak, yalnızca eksik dosyalar eklenecek.":(result.ok?"Bütün ön kontroller başarılı.":"Bazı kontroller tamamlanamadı. Eksik koşulları giderip yeniden deneyin."));
        document.getElementById("preflightStatus").style.color=result.ok?"#006400":"#a00000";
        document.getElementById("preflightNext").disabled=!result.ok||!selectedPlatform;
        if(result.install_key&&keyField)keyField.value=result.install_key;keyVerified=false;checkKey();
        document.getElementById("recoveryPanel").hidden=!result.recovery_required;
        if(result.recovery_required){document.getElementById("recovery_code").required=true;}
        return preflightPassed;
      }catch(error){preflightPassed=false;document.getElementById("preflightNext").disabled=true;const step2Next=document.querySelector(".step[data-step=\"2\"] .next");if(step2Next)step2Next.disabled=true;document.getElementById("preflightStatus").textContent="Kontrol yapılamadı: "+error.message;return false;}

    }
    const legacyRemoveButton=document.getElementById("chooseRemove");if(legacyRemoveButton)legacyRemoveButton.remove();
    const cleanupButton=document.getElementById("cleanupButton");
    const cleanupList=document.getElementById("cleanupInventoryList"),cleanupSummary=document.getElementById("cleanupInventorySummary"),cleanupStatus=document.getElementById("cleanupInventoryStatus");
    const cleanupConfirmModal=document.getElementById("cleanupConfirmModal"),cleanupStartButton=document.getElementById("openCleanupConfirm"),cleanupConfirmStart=document.getElementById("confirmCleanupStart");
    async function loadCleanupInventory(){
      cleanupList.innerHTML="<li class=spin>Yayın dizini taranıyor...</li>";cleanupSummary.textContent="Dosya ve klasörler taranıyor...";cleanupStatus.textContent="";cleanupStartButton.disabled=true;
      try{
        const data=new FormData(form);data.set("action","cleanup_preview");
        const response=await fetch(location.href,{method:"POST",body:data,cache:"no-store"});
        const raw=await response.text();let result;
        try{result=JSON.parse(raw);}catch(parseError){throw new Error(raw.replace(/^ERROR:[^:]*:/,"").trim()||"Yayın dizini taranamadı.");}
        if(!response.ok||!result.ok)throw new Error(result.message||"Yayın dizini taranamadı.");
        cleanupList.innerHTML="";
        const items=result.items||[];window.__cleanupTotal=items.length;
        if(!items.length){const li=document.createElement("li");li.className="cleanup-inventory-empty";li.textContent="Kurulum aracı dışında kaldırılacak dosya veya klasör bulunamadı.";cleanupList.appendChild(li);}
        items.forEach(item=>{const li=document.createElement("li");li.className=item.type==="directory"?"directory":item.type==="link"?"link":"file";const kind=item.type==="directory"?"Klasör":item.type==="link"?"Bağlantı":"Dosya";li.textContent=kind+" · "+item.path+(item.type==="file"?" · "+Number(item.size||0).toLocaleString("tr-TR")+" bayt":"");cleanupList.appendChild(li);});
        const files=items.filter(x=>x.type==="file"||x.type==="link").length,dirs=items.filter(x=>x.type==="directory").length;
        cleanupSummary.textContent=items.length+" öğe bulundu · "+files+" dosya/bağlantı · "+dirs+" klasör. rbarut33ak.php korunacak.";
        cleanupStartButton.disabled=items.length===0;
      }catch(error){cleanupList.innerHTML="";const li=document.createElement("li");li.textContent=error.message;cleanupList.appendChild(li);cleanupSummary.textContent="Tarama başarısız.";cleanupStatus.textContent="Temizleme başlatılamadı.";}
    }
    document.getElementById("cleanupFilter")?.addEventListener("input",e=>{const q=e.target.value.toLocaleLowerCase("tr");cleanupList.querySelectorAll("li").forEach(li=>{li.hidden=!li.textContent.toLocaleLowerCase("tr").includes(q);});});if(cleanupButton)cleanupButton.addEventListener("click",event=>{event.preventDefault();showStep(7);loadCleanupInventory();});
    document.getElementById("backFromCleanup").addEventListener("click",()=>showStep(1));
    cleanupStartButton.addEventListener("click",()=>{cleanupConfirmModal.hidden=false;});
    document.getElementById("cancelCleanupConfirm").addEventListener("click",()=>{cleanupConfirmModal.hidden=true;});
    cleanupConfirmStart.addEventListener("click",async()=>{
      cleanupConfirmStart.disabled=true;cleanupConfirmStart.textContent="Temizleniyor...";cleanupConfirmModal.hidden=true;
      const progressPanel=document.getElementById("cleanupProgressPanel");progressPanel.hidden=false;document.getElementById("cleanupProgressTitle").classList.add("spin");
      document.getElementById("cleanupProgressTitle").textContent="Temizleme işlemi yürütülüyor...";
      document.getElementById("cleanupProgressDetail").textContent="Yayın dizinindeki dosya ve klasörler kaldırılıyor; kurulum aracı korunuyor.";
      try{
        const total=Math.max(1,window.__cleanupTotal||1);let removed=0,stalls=0,failedCount=0,firstFailed="";
        const ttl=document.getElementById("cleanupProgressTitle"),det=document.getElementById("cleanupProgressDetail");
        let bar=document.getElementById("cleanupBar");
        if(!bar){const w=document.createElement("div");w.style.cssText="height:10px;background:#eee4d2;border-radius:6px;overflow:hidden;margin-top:8px";bar=document.createElement("div");bar.id="cleanupBar";bar.style.cssText="height:100%;width:0;background:#800020;transition:width .3s";w.appendChild(bar);det.parentNode.appendChild(w);}
        while(true){
          const data=new FormData(form);data.set("action","cleanup_execute");data.set("confirm_cleanup","yes");
          const response=await fetch(location.href,{method:"POST",body:data,cache:"no-store"});
          const raw=(await response.text()).trim();let d;
          try{d=JSON.parse(raw);}catch(e){throw new Error(raw.replace(/^ERROR:[^:]*:/,"").slice(0,300)||"Sunucudan geçersiz yanıt geldi.");}
          if(!response.ok||!d.ok)throw new Error(d.message||"Temizleme tamamlanamadı.");
          removed+=d.removed;failedCount=d.failedCount||0;if(d.failed&&d.failed[0])firstFailed=d.failed[0];
          const pct=d.done?100:Math.min(99,Math.floor(removed/total*100));
          ttl.textContent="Temizleniyor... %"+pct;bar.style.width=pct+"%";
          det.textContent=removed+" öğe kaldırıldı"+(d.done?"":" · devam ediyor");
          if(d.done)break;
          if(d.removed===0){if(++stalls>=3)throw new Error("Temizleme ilerlemiyor. Sunucu izinlerini kontrol edin.");}else stalls=0;
        }
        if(failedCount>0)throw new Error(removed+" öğe kaldırıldı; "+failedCount+" öğe kaldırılamadı. İlk sorunlu öğe: "+firstFailed);
        ttl.classList.remove("spin");ttl.textContent="Temizleme tamamlandı · %100";
        det.textContent=removed+" dosya ve klasör öğesi kaldırıldı. Yalnızca rbarut33ak.php kurulum aracı korundu.";
        cleanupList.innerHTML="";cleanupSummary.textContent="Yayın dizini temizlendi. Yalnızca rbarut33ak.php korundu.";
        document.getElementById("cleanupActions").hidden=true;document.getElementById("cleanupDonePanel").hidden=false;
        cleanupConfirmModal.hidden=true;
      }catch(error){
        document.getElementById("cleanupProgressTitle").classList.remove("spin");document.getElementById("cleanupProgressTitle").textContent="Temizleme tamamlanamadı";
        document.getElementById("cleanupProgressDetail").textContent=error.message;
        cleanupConfirmStart.disabled=false;cleanupConfirmStart.textContent="Yeniden dene";
        cleanupConfirmModal.hidden=true;
      }
    });
    document.getElementById("reloadAfterCleanup").addEventListener("click",()=>window.location.reload());
    const sourceUrlInput=document.getElementById("packageSourceUrl"),sourceFileInput=document.getElementById("packageSourceFile"),checkPackageUrl=document.getElementById("checkPackageUrl");
    const sourceStatus=document.getElementById("packageSourceStatus"),choosePackageFile=document.getElementById("choosePackageFile"),copySourceError=document.getElementById("copyPackageSourceError"),sourceValidation=document.getElementById("packageSourceValidation");
    const sourceHelpButton=document.getElementById("packageSourceHelpButton"),sourceHelp=document.getElementById("packageSourceHelp");
    
    function paintPlatformPackageSource(){if(packageSourceToolbar)packageSourceToolbar.hidden=!!document.getElementById("customSiteButton")||!!selectedPlatform&&selectedPlatform!=="custom";}
    const sourceInitial=document.getElementById("packageSourceState");
    let activePackageSource=sourceInitial?sourceInitial.value:"";
    let sourceVerified=false;
    function paintSourceValidation(state,message){
      if(!sourceValidation)return;
      sourceValidation.hidden=!state;
      sourceValidation.className="source-validation"+(state==="valid"?" is-valid":state==="invalid"?" is-invalid":state==="pending"?" is-pending":"");
      sourceValidation.textContent=state==="valid"?"✓":state==="invalid"?"✕":state==="pending"?"…":"";
      sourceValidation.title=message||"";
      sourceValidation.setAttribute("aria-label",message||"");
    }
    let sourceSelectionBusy=false;
    function paintPackageSource(){
      const hasUrl=!!sourceUrlInput.value.trim();
      const hasFile=!!(sourceFileInput.files&&sourceFileInput.files.length);
      const locked=!!activePackageSource||sourceSelectionBusy;
      sourceUrlInput.disabled=sourceSelectionBusy||activePackageSource==="upload"||hasFile;
      sourceUrlInput.readOnly=false;
      sourceFileInput.disabled=sourceSelectionBusy||activePackageSource==="url"||hasUrl;
      choosePackageFile.disabled=sourceSelectionBusy||!!activePackageSource||hasUrl;
      if(checkPackageUrl)checkPackageUrl.disabled=sourceSelectionBusy||!!activePackageSource||hasFile||!hasUrl;
      choosePackageFile.setAttribute("aria-label",locked?"Seçili ZIP kaynağı":"Özel ZIP dosyası seç");
      choosePackageFile.title=locked?"Seçili ZIP kaynağı":"Özel ZIP dosyası seç";
      sourceStatus.style.cursor=locked?"pointer":"default";sourceStatus.title=locked?"Seçimi kaldırmak için dokunun":"";
      sourceStatus.hidden=!locked;
      if(copySourceError)copySourceError.hidden=true;
      if(locked&&!sourceStatus.textContent)sourceStatus.textContent=activePackageSource==="url"?"ZIP bağlantısı seçildi. Seçimi kaldırmak için bu alana dokunun.":"Özel ZIP yüklendi. Seçimi kaldırmak için bu alana dokunun.";
    }
    async function removePackageSource(){
      if(!activePackageSource)return true;
      const data=new FormData(form);data.set("action","remove_package_source");
      try{
        const response=await fetch(location.href,{method:"POST",body:data,cache:"no-store"});
        const result=(await response.text()).trim();
        if(!response.ok||!result.startsWith("SUCCESS:"))throw new Error(result.replace(/^ERROR:[^:]*:/,"")||"Seçili kaynak kaldırılamadı.");
        activePackageSource="";sourceSelectionBusy=false;sourceUrlInput.value="";sourceFileInput.value="";paintPackageSource();
        selectedPlatform="";platformField.value="";paintPlatformPackageSource();preflightPassed=false;keyVerified=false;
        document.querySelector(".platform-scroll").hidden=false;document.getElementById("platformInfo").hidden=true;
        document.getElementById("preflightChecks").hidden=true;document.getElementById("preflightStatus").hidden=true;
        preflightNextButton.disabled=true;paintPlatform();sourceStatus.textContent="";sourceStatus.hidden=true;sourceVerified=false;paintSourceValidation("");updateUrlNextState();paintPackageSource();return true;
      }catch(error){sourceStatus.hidden=false;sourceStatus.style.color="#8b1e1e";sourceStatus.textContent=error.message;return false;}
    }
    async function sourceAction(type){
      const data=new FormData(form);data.set("action","set_package_source");data.set("package_source_type",type);
      sourceVerified=false;sourceSelectionBusy=true;paintPackageSource();paintSourceValidation("pending","Paket kaynağı doğrulanıyor.");sourceStatus.hidden=false;sourceStatus.style.color="#665b50";sourceStatus.textContent="Paket kaynağı kontrol ediliyor...";updateUrlNextState();
      try{
        const response=await fetch(location.href,{method:"POST",body:data,cache:"no-store"});
        const result=(await response.text()).trim();
        if(!response.ok||!result.startsWith("SUCCESS:"))throw new Error(result.replace(/^ERROR:[^:]*:/,"")||"Paket kaynağı seçilemedi.");
        activePackageSource=type;sourceSelectionBusy=false;sourceStatus.textContent=result.replace(/^SUCCESS:[^:]*:/,"");sourceStatus.style.color="#006400";
        if(sourceFileInput&&type!=="upload")sourceFileInput.value="";
        selectedPlatform="custom";platformField.value="custom";preflightPassed=false;keyVerified=false;
        document.querySelector(".platform-scroll").hidden=true;document.getElementById("preflightChecks").hidden=false;document.getElementById("preflightStatus").hidden=false;
        paintPlatform();paintPackageSource();
        const checked=await runPreflight();
        sourceVerified=!!checked;
        paintSourceValidation(checked?"valid":"invalid",checked?"Paket kaynağı ve sunucu ön kontrolleri başarılı.":"Ön kontroller başarısız. Hataları giderip yeniden deneyin.");
        updateUrlNextState();
        return checked;
      }catch(error){
        sourceSelectionBusy=false;activePackageSource="";paintPackageSource();sourceVerified=false;paintSourceValidation("invalid","Geçersiz kaynak: "+error.message);
        sourceStatus.textContent="Geçersiz kaynak. "+error.message;
        sourceStatus.style.color="#8b1e1e";
        sourceStatus.hidden=false;
        if(copySourceError)copySourceError.hidden=false;
        sourceUrlInput.disabled=false;sourceUrlInput.readOnly=false;choosePackageFile.disabled=false;if(checkPackageUrl)checkPackageUrl.disabled=false;
        if(type==="upload")sourceFileInput.value="";
        updateUrlNextState();
        return false;
      }
    }
    if(copySourceError)copySourceError.addEventListener("click",async()=>{
      const warning=sourceStatus?sourceStatus.textContent:"";
      try{
        if(navigator.clipboard&&window.isSecureContext)await navigator.clipboard.writeText(warning);
        else{
          const temp=document.createElement("textarea");temp.value=warning;temp.style.position="fixed";temp.style.opacity="0";document.body.appendChild(temp);temp.select();
          const copied=document.execCommand("copy");temp.remove();if(!copied)throw new Error("Kopyalama başarısız");
        }
        copySourceError.setAttribute("aria-label","Hata mesajı kopyalandı");copySourceError.title="Hata mesajı kopyalandı";
      }catch(error){
        sourceStatus.textContent=warning+" (Metni seçerek cihazınızın Kopyala komutunu kullanabilirsiniz.)";
      }
    });
    choosePackageFile.addEventListener("click",()=>{if(!activePackageSource&&!sourceSelectionBusy)sourceFileInput.click();});
    sourceStatus.addEventListener("click",async()=>{if(activePackageSource&&!sourceSelectionBusy)await removePackageSource();});
    sourceFileInput.addEventListener("change",()=>{if(sourceFileInput.files&&sourceFileInput.files.length)sourceAction("upload");});
    const preflightNextButton=document.getElementById("preflightNext");
    function updateUrlNextState(){
      const customAttempt=!!activePackageSource||!!sourceUrlInput.value.trim()||platformField.value==="custom"||!!(sourceValidation&&!sourceValidation.hidden);
      if(customAttempt){
        const ready=!!activePackageSource&&sourceVerified&&preflightPassed&&!installedPlatformKey;
        preflightNextButton.hidden=!ready;
        preflightNextButton.disabled=!ready;
        return;
      }
      preflightNextButton.hidden=false;
      preflightNextButton.disabled=!!installedPlatformKey||!preflightPassed;
    }
    sourceUrlInput.addEventListener("input",()=>{sourceVerified=false;paintSourceValidation("");sourceStatus.hidden=true;if(copySourceError)copySourceError.hidden=true;if(checkPackageUrl)checkPackageUrl.textContent="Kontrol Et";paintPackageSource();updateUrlNextState();});
    sourceUrlInput.addEventListener("paste",()=>setTimeout(updateUrlNextState,0));
    if(checkPackageUrl)checkPackageUrl.addEventListener("click",()=>{if(activePackageSource)return;if(!sourceUrlInput.value.trim()){sourceStatus.hidden=false;sourceStatus.style.color="#8b1e1e";sourceStatus.textContent="Önce bir ZIP bağlantısı girin.";sourceUrlInput.focus();return;}sourceAction("url");});
    sourceUrlInput.addEventListener("keydown",event=>{
      if(event.key==="Enter"){
        event.preventDefault();
        if(activePackageSource){if(!preflightNextButton.disabled&&!preflightNextButton.hidden)preflightNextButton.click();}
        else if(sourceUrlInput.value.trim())sourceAction("url");
      }
    });
    sourceHelpButton.addEventListener("click",()=>{const open=sourceHelp.hidden;sourceHelp.hidden=!open;sourceHelpButton.setAttribute("aria-expanded",String(open));});
    document.addEventListener("click",event=>{if(!sourceHelp.contains(event.target)&&!sourceHelpButton.contains(event.target)){sourceHelp.hidden=true;sourceHelpButton.setAttribute("aria-expanded","false");}});
    paintPackageSource();
    if(activePackageSource){selectedPlatform="custom";platformField.value="custom";document.querySelector(".platform-scroll").hidden=true;document.getElementById("preflightChecks").hidden=false;document.getElementById("preflightStatus").hidden=false;paintPlatform();runPreflight().then(ok=>{sourceVerified=!!ok;paintSourceValidation(ok?"valid":"invalid",ok?"Paket kaynağı ve sunucu ön kontrolleri başarılı.":"Paket kaynağı veya sunucu ön kontrolleri başarısız.");updateUrlNextState();}).catch(error=>{sourceVerified=false;paintSourceValidation("invalid",error.message);updateUrlNextState();});}else{updateUrlNextState();}

    if(initialInstalled.length){document.getElementById("preflightStatus").textContent="Kurulu platform otomatik tespit edildi.";document.getElementById("preflightChecks").innerHTML="<li>Kurulu platform: "+initialInstalled.join(", ")+"</li>";}
    else if(Object.keys(initialPartial).length){document.getElementById("preflightStatus").textContent="Önceki denemeden kalan dosyalar bulundu. "+partialSummary(initialPartial)+". Devam edildiğinde mevcut dosyalar korunacak, yalnızca eksik dosyalar eklenecek.";document.getElementById("preflightStatus").style.color="#8b1e1e";document.getElementById("preflightChecks").innerHTML="<li>Mevcut dosyalar tespit edildi; bunlar yeniden yüklenmeyecek.</li>";}
    showStep(1);
    document.getElementById("backFromRemove").addEventListener("click",()=>showStep(1));
    document.getElementById("confirmRemove").addEventListener("click",async()=>{
      const button=document.getElementById("confirmRemove"),box=document.getElementById("removeProgress"),title=document.getElementById("removeProgressTitle"),detail=document.getElementById("removeProgressDetail"),bar=document.getElementById("removeProgressBar"),logBox=document.getElementById("removeLog");
      button.disabled=true;button.textContent="Temizleniyor...";document.getElementById("backFromRemove").disabled=true;box.hidden=false;logBox.hidden=false;logBox.textContent="Kaldırma işlemi başlatıldı.\\n";
      actionField.value="remove";
      try{
        const controller=new AbortController();
        const response=await fetch(location.href,{method:"POST",body:new FormData(form),cache:"no-store",signal:controller.signal});
        if(!response.body)throw new Error("Sunucu ilerleme akışını desteklemiyor.");
        const reader=response.body.getReader(),decoder=new TextDecoder();let pending="",done=false,idleTimer=null;
        const readChunk=()=>Promise.race([reader.read(),new Promise((_,reject)=>{idleTimer=setTimeout(()=>reject(new Error("Sunucu 60 saniyedir ilerleme bilgisi göndermedi. Temizleme bağlantısı zaman aşımına uğradı; sayfayı yenileyip dosyaların durumunu yeniden kontrol edin.")),60000);})]).finally(()=>{if(idleTimer!==null)clearTimeout(idleTimer);});
        while(true){let part;try{part=await readChunk();}catch(streamError){controller.abort();try{await reader.cancel();}catch(ignore){}throw streamError;}if(part.done)break;pending+=decoder.decode(part.value,{stream:true});const rows=pending.split("\\n");pending=rows.pop();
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
    const stageNames={SOURCE:"Paket kaynağı ve bağlantı kontrolü",DOWNLOAD:"Paket veya eksik dosyalar indiriliyor",EXTRACT:"Dosyalar hedef dizine yerleştiriliyor",VERIFY:"Temel dosyalar doğrulanıyor",ARCHIVE:"İndirilen arşivin bütünlüğü kontrol ediliyor",DONE:"Kurulum tamamlandı"};
    function updateProgress(stage,pct,detail){const value=Math.max(0,Math.min(100,pct));let total=null,phase="";if(stage==="DOWNLOAD"){total=value/3;phase="1/3 · Paket veya eksik dosyaları indirme";}else if(stage==="EXTRACT"){total=100/3+value/3;phase="2/3 · Dosyaları hedef dizine yerleştirme";}else if(stage==="VERIFY"){total=200/3+value/3;phase="3/3 · Temel dosyaları doğrulama";}else if(stage==="DONE"){total=100;phase="Tamamlandı";}if(total!==null){const shown=Math.max(0,Math.min(100,Math.floor(total)));if(overallProgressBar)overallProgressBar.style.width=shown+"%";if(overallProgressPct)overallProgressPct.textContent="%"+shown;if(currentStage)currentStage.textContent=phase;const track=overallProgressBar?overallProgressBar.parentElement:null;if(track)track.setAttribute("aria-valuenow",String(shown));if(progressTitle)progressTitle.textContent="Kurulum ilerlemesi · %"+shown;}else if(progressTitle){progressTitle.textContent=(stageNames[stage]||stage)+" · işlem kontrol ediliyor";}if(progressDetail)progressDetail.textContent=detail||"İşlem sürüyor.";}

    function showStep(n){const target=Number(n);const currentSteps=[...document.querySelectorAll(".step[data-step]")];let found=false;currentSteps.forEach(section=>{const active=Number(section.dataset.step)===target;section.hidden=!active;section.classList.toggle("active",active);section.setAttribute("aria-hidden",active?"false":"true");if(active)found=true;});const header=document.getElementById("brandHeader");if(header)header.hidden=false;if(!found){const first=currentSteps.find(section=>Number(section.dataset.step)===1);if(first){currentSteps.forEach(section=>{const active=section===first;section.hidden=!active;section.classList.toggle("active",active);section.setAttribute("aria-hidden",active?"false":"true");});}}window.scrollTo({top:0,behavior:"smooth"});}
    const manager=document.getElementById("componentManager");let managerPlatform="";const managerLogos={"wordpress":"https://cdn.simpleicons.org/wordpress/21759B","drupal":"https://cdn.simpleicons.org/drupal/0678BE","joomla":"https://cdn.simpleicons.org/joomla/F44321","processwire":"https://www.google.com/s2/favicons?domain=processwire.com&sz=128","grav":"https://getgrav.org/user/pages/media/grav-symbol.svg","phpbb":"https://www.google.com/s2/favicons?domain=phpbb.com&sz=128","prestashop":"https://cdn.simpleicons.org/prestashop/DF0067","opencart":"https://upload.wikimedia.org/wikipedia/commons/1/1a/OpenCart_icon.svg","moodle":"https://cdn.simpleicons.org/moodle/F98012"};
    async function managerPost(d){d.set("csrf",form.querySelector("[name=csrf]").value);d.set("rbarut33_sid",form.querySelector("[name=rbarut33_sid]").value);const r=await fetch(location.href,{method:"POST",body:d,cache:"no-store"});const t=await r.text();let j;try{j=JSON.parse(t)}catch(_){throw Error(t||"Sunucu yanıtı okunamadı.")}if(!r.ok||!j.ok)throw Error(j.error||"İşlem başarısız.");return j;}
    function renderComponentList(type,items){const ul=document.getElementById(type+"ComponentList");ul.innerHTML="";if(!items.length){const li=document.createElement("li");li.className="component-empty";li.textContent="Yüklü "+(type==="theme"?"tema":"eklenti")+" yok.";ul.append(li);return;}items.forEach(item=>{const li=document.createElement("li"),meta=document.createElement("span"),name=document.createElement("span");meta.className="component-item-meta";name.className="component-item-name";const activate=document.createElement("input");activate.type="checkbox";activate.className="component-activate-toggle";activate.checked=!!item.active;activate.disabled=!["grav","wordpress"].includes(managerPlatform)||item.activatable!==true;activate.setAttribute("aria-label",(item.label||item.name)+(type==="theme"?" temasını etkinleştir":" eklentisini etkinleştir"));activate.title=activate.disabled?"Bu platform için güvenli etkinleştirme henüz desteklenmiyor.":(item.active?"Etkin":"Etkinleştirmek için işaretleyin");activate.onchange=async()=>{const wanted=activate.checked;activate.disabled=true;setComponentLoader(true,"Bileşen durumu güncelleniyor...");const d=new FormData();d.set("action","component_activate");d.set("platform",managerPlatform);d.set("type",type);d.set("name",item.name.split("/").pop());d.set("enabled",wanted?"true":"false");try{await managerPost(d);await refreshComponentLists();document.getElementById(type+"ManagerMessage").textContent="✓ "+(wanted?"Etkinleştirildi.":"Devre dışı bırakıldı.");}catch(e){activate.checked=!wanted;activate.disabled=false;document.getElementById(type+"ManagerMessage").textContent="✕ "+e.message;}finally{setComponentLoader(false);}};li.append(activate);if(type==="theme"){const themeIcon=document.createElement("span");themeIcon.className="component-theme-icon";themeIcon.setAttribute("aria-hidden","true");themeIcon.innerHTML=`<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3a9 9 0 1 0 0 18h1.2a1.8 1.8 0 0 0 1.3-3.1 1.7 1.7 0 0 1 1.2-2.9H18a3 3 0 0 0 3-3c0-5-4-9-9-9Z" fill="none" stroke="currentColor" stroke-width="1.7"/><circle cx="7.5" cy="11" r="1" fill="currentColor"/><circle cx="10" cy="7.5" r="1" fill="currentColor"/><circle cx="15" cy="8" r="1" fill="currentColor"/><circle cx="17" cy="12" r="1" fill="currentColor"/></svg>`;meta.append(themeIcon);}name.textContent=item.label||item.name;meta.append(name);if(item.kind){const kind=document.createElement("small");kind.className="component-item-kind";kind.textContent=item.kind;meta.append(kind);}if(item.removable!==false){const button=document.createElement("button");button.type="button";button.className="component-remove-item";button.setAttribute("aria-label",item.name+" bileşenini kaldır");button.title="Yalnızca bu bileşeni kaldır";button.innerHTML=`<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m-9 0 1 13h10l1-13M10 11v5m4-5v5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>`;button.onclick=async()=>{if(!confirm((item.label||item.name)+" "+(type==="theme"?"teması":"eklentisi")+" ve tüm dosyaları kaldırılsın mı?"))return;const d=new FormData();d.set("action","component_remove");d.set("platform",managerPlatform);d.set("type",type);d.set("name",item.name);try{await managerPost(d);await refreshComponentLists();}catch(e){alert(e.message);}};li.append(meta,button);}else li.append(meta);ul.append(li);});}
    function setComponentLoader(show,message){const loader=document.getElementById("componentContentLoader");if(!loader)return;loader.hidden=!show;if(message)document.getElementById("componentContentLoaderText").textContent=message;}
    async function refreshComponentLists(){setComponentLoader(true,"Tema ve eklentiler yükleniyor...");try{const d=new FormData();d.set("action","component_list");d.set("platform",managerPlatform);const j=await managerPost(d);renderComponentList("theme",j.themes||[]);renderComponentList("plugin",j.plugins||[]);if(!j.activation_supported){document.getElementById("themeManagerMessage").textContent="Bu platformda bileşenler listeleniyor; etkinleştirme işlemi henüz güvenli biçimde desteklenmiyor.";}}finally{setComponentLoader(false);}}
    function openComponentManager(platform){if(!platformNames[platform]||platform==="custom")return;managerPlatform=platform;const importPanel=document.getElementById("importPanel"),contentExport=document.getElementById("contentExportControls");if(importPanel)importPanel.hidden=platform!=="wordpress";if(contentExport)contentExport.hidden=platform!=="wordpress";const managerStep=document.querySelector(".step[data-step=\"8\"]");if(!managerStep||!manager){alert("Platform yönetim bölümü bulunamadı. Sayfayı yenileyip yeniden deneyin.");return;}document.getElementById("componentManagerTitle").textContent=platformNames[platform];const info=platformInfo[platform]||{};document.getElementById("componentPlatformInfoName").textContent=platformNames[platform]+" sistem bilgileri";document.getElementById("componentPlatformInfoDescription").textContent=info.description||"Kurulu platform ve bileşen yönetimi.";document.getElementById("componentPlatformInfoVersion").textContent=info.version?"Paket bilgisi: "+info.version:"";const logo=document.getElementById("componentManagerLogo");logo.onerror=()=>{logo.onerror=null;logo.removeAttribute("src");};logo.src=managerLogos[platform]||managerLogos.grav;showStep(8);managerStep.hidden=false;managerStep.classList.add("active");managerStep.setAttribute("aria-hidden","false");setComponentLoader(true,"Platform bilgileri, temalar ve eklentiler yükleniyor...");managerStep.scrollIntoView({block:"start",behavior:"smooth"});refreshComponentLists().catch(e=>{document.getElementById("themeManagerMessage").textContent=e.message;});}
    document.getElementById("backComponentManager").onclick=()=>showStep(1);document.getElementById("removeInstalledPlatform").onclick=()=>{selectedPlatform=managerPlatform;platformField.value=managerPlatform;document.getElementById("removeConfirmPlatform").textContent=platformNames[managerPlatform];showStep(5);};function setComponentSourceBusy(type,busy){const group=document.getElementById(type+"Panel"),fileButton=document.getElementById(type==="theme"?"chooseThemeFile":"choosePluginFile"),fileInput=document.getElementById(type+"ZipInput"),urlInput=document.getElementById(type+"UrlInput"),urlButton=document.getElementById(type+"UrlCheck");if(group)group.dataset.uploading=busy?"1":"0";[fileButton,fileInput,urlInput,urlButton].forEach(el=>{if(el)el.disabled=!!busy;});}
    function syncComponentSource(type){const group=document.getElementById(type+"Panel"),fileInput=document.getElementById(type+"ZipInput"),urlInput=document.getElementById(type+"UrlInput"),fileButton=document.getElementById(type==="theme"?"chooseThemeFile":"choosePluginFile"),urlButton=document.getElementById(type+"UrlCheck");const busy=!!((group&&group.dataset.uploading==="1")||(fileInput&&fileInput.dataset.uploading==="1")),hasFile=!!(fileInput&&fileInput.files&&fileInput.files.length),hasUrl=!!(urlInput&&urlInput.value.trim());if(fileButton)fileButton.disabled=busy||hasUrl;if(fileInput)fileInput.disabled=busy||hasUrl;if(urlInput)urlInput.disabled=busy||hasFile;if(urlButton)urlButton.disabled=busy||hasFile||!hasUrl;}
    document.getElementById("chooseThemeFile").onclick=()=>document.getElementById("themeZipInput").click();document.getElementById("choosePluginFile").onclick=()=>document.getElementById("pluginZipInput").click();
    async function sendComponent(type,file,url){const msg=document.getElementById(type+"ManagerMessage"),fileInput=document.getElementById(type+"ZipInput"),urlInput=document.getElementById(type+"UrlInput");if(fileInput&&fileInput.dataset.uploading==="1")return;if(fileInput)fileInput.dataset.uploading="1";setComponentSourceBusy(type,true);msg.textContent="Paket yükleniyor ve doğrulanıyor...";const d=new FormData();d.set("action","component_upload");d.set("platform",managerPlatform);d.set("type",type);if(file)d.set("component_file",file);else d.set("component_url",url);try{const j=await managerPost(d);msg.textContent="✓ "+j.message;await refreshComponentLists();}catch(e){msg.textContent="✕ "+e.message;}finally{if(fileInput){fileInput.value="";delete fileInput.dataset.uploading;}if(urlInput)urlInput.value="";setComponentSourceBusy(type,false);syncComponentSource(type);}}
    ["theme","plugin"].forEach(type=>{const input=document.getElementById(type+"ZipInput"),urlInput=document.getElementById(type+"UrlInput"),urlButton=document.getElementById(type+"UrlCheck");input.onchange=()=>{if(input.files[0])sendComponent(type,input.files[0],"");else syncComponentSource(type);};urlInput.addEventListener("input",()=>syncComponentSource(type));urlButton.onclick=()=>{const u=urlInput.value.trim();if(u)sendComponent(type,null,u);else document.getElementById(type+"ManagerMessage").textContent="ZIP bağlantısını girin.";};syncComponentSource(type);});
    const keyField=document.getElementById("generated_key"),verifyField=document.getElementById("verify_key"),copyButton=document.getElementById("copyKey"),pasteButton=document.getElementById("pasteKey"),verifyMessage=document.getElementById("keyVerifyMessage");
    function checkKey(){keyVerified=!!(keyField&&verifyField&&verifyField.value.trim()===keyField.value&&keyField.value!=="");if(verifyMessage){verifyMessage.textContent=keyVerified?"RBarut33 Drupall erişim anahtarı doğrulandı.":"RBarut33 Drupall erişim anahtarı henüz doğrulanmadı.";verifyMessage.style.color=keyVerified?"#006400":"#a00000";}const next=document.querySelector(".step[data-step=\"2\"] .next");if(next)next.disabled=!selectedPlatform||!preflightPassed||(selectedPlatform==="drupal"&&!keyVerified);}
    if(verifyField){verifyField.addEventListener("input",checkKey);verifyField.addEventListener("paste",()=>setTimeout(checkKey,0));}
    if(copyButton&&keyField)copyButton.addEventListener("click",async()=>{try{if(navigator.clipboard&&window.isSecureContext)await navigator.clipboard.writeText(keyField.value);else{keyField.focus();keyField.select();document.execCommand("copy");}copyButton.textContent="Kopyalandı";if(verifyField)verifyField.focus();}catch(e){keyField.focus();keyField.select();addLine("Anahtarı cihazınızın Kopyala komutuyla kopyalayın.");}});
    if(pasteButton&&verifyField)pasteButton.addEventListener("click",async()=>{try{if(navigator.clipboard&&window.isSecureContext)verifyField.value=await navigator.clipboard.readText();verifyField.focus();checkKey();}catch(e){verifyField.focus();}});
    document.querySelectorAll(".next").forEach(b=>b.addEventListener("click",async()=>{
      if(b.disabled)return;
      if(b.id==="preflightNext"){
        if(!selectedPlatform&&sourceUrlInput.value.trim()){
          selectedPlatform="custom";platformField.value="custom";document.querySelector(".platform-scroll").hidden=true;paintPlatform();
        }
        if(!selectedPlatform){
          document.getElementById("preflightStatus").hidden=false;
          document.getElementById("preflightStatus").textContent="Bir platform seçin veya cihazınızdan ZIP paketi yükleyin ya da ZIP bağlantısı girin.";
          return;
        }
        if(!activePackageSource&&sourceUrlInput.value.trim()){
          b.disabled=true;
          const chosen=await sourceAction("url");
          if(!chosen){updateUrlNextState();return;}
          if(!preflightPassed)return;
        }else if(!preflightPassed){
          document.getElementById("preflightStatus").textContent="Önce platform ve paket kaynağı kontrolleri tamamlanmalıdır.";
          return;
        }
        if(preflightPassed)showStep(Number(b.dataset.next));
        return;
      }
      if(b.dataset.next==="3"&&(!selectedPlatform||!preflightPassed||(selectedPlatform==="drupal"&&!keyVerified)))return;
      showStep(Number(b.dataset.next));
    }));
    document.querySelectorAll(".back").forEach(b=>b.addEventListener("click",()=>{if(b.disabled)return;const target=Number(b.dataset.back);if(target===1&&b.closest(".step")?.dataset.step!=="1"){selectedPlatform="";platformField.value="";preflightPassed=false;keyVerified=false;paintPlatform();document.querySelector(".platform-scroll").hidden=false;document.getElementById("platformInfo").hidden=true;document.getElementById("runPreflight").hidden=true;document.getElementById("preflightChecks").hidden=true;document.getElementById("preflightStatus").hidden=true;document.getElementById("preflightNext").disabled=true;}showStep(target);}));
    function addLine(s){if(log){log.textContent+=s+"\\n";log.scrollTop=log.scrollHeight;}}
    const copyLogsButton=document.getElementById("copyLogs");
    if(copyLogsButton){copyLogsButton.addEventListener("click",async()=>{const textToCopy=log?log.textContent:"";try{if(navigator.clipboard&&window.isSecureContext){await navigator.clipboard.writeText(textToCopy);}else{const temp=document.createElement("textarea");temp.value=textToCopy;temp.style.position="fixed";temp.style.opacity="0";document.body.appendChild(temp);temp.select();const ok=document.execCommand("copy");temp.remove();if(!ok)throw new Error("Kopyalama başarısız");}copyLogsButton.textContent="Kayıtlar kopyalandı";}catch(err){if(log){log.focus();const range=document.createRange();range.selectNodeContents(log);const selection=window.getSelection();selection.removeAllRanges();selection.addRange(range);}copyLogsButton.textContent="Kayıtları seçin";}});}
    function goToSite(){window.location.href=new URL("/",window.location.href).href;}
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
            if(stage==="DOWNLOAD"||stage==="EXTRACT"||stage==="VERIFY"||stage==="DONE"){updateProgress(stage,pct,detail);addLine((stageNames[stage]||stage)+": "+pct+"% — "+detail);}
            else{addLine(line);if(stage==="SUCCESS"){success=true;updateProgress("DONE",100,detail||"Bütün kurulum adımları tamamlandı.");}if(stage==="ERROR"){success=false;if(progressTitle)progressTitle.textContent="Kurulum durdu · Hata";if(progressDetail)progressDetail.textContent=detail;}}
          }
        }
        if(pending){addLine(pending);if(pending.startsWith("SUCCESS:")){success=true;updateProgress("DONE",100,"Bütün kurulum adımları tamamlandı.");}if(pending.startsWith("ERROR:")){success=false;if(progressTitle)progressTitle.textContent="Kurulum durdu · Hata";if(progressDetail)progressDetail.textContent=pending;}}
        if(!r.ok||!success){addLine("Kurulum tamamlanamadı. Hata satırını inceleyin. Kayıtları kopyalayıp destek talebinize ekleyebilirsiniz.");if(progressTitle)progressTitle.textContent="Kurulum tamamlanamadı";if(progressDetail)progressDetail.textContent="Ayrıntılar aşağıdaki kaydırılabilir işlem kayıtlarında. Kopyalama düğmesini kullanabilirsiniz.";btn.disabled=false;document.getElementById("backToOptions").disabled=false;}
        else{showStep(4);}
      }catch(err){addLine("HATA: "+err.message);if(progressTitle)progressTitle.textContent="Bağlantı veya aktarım hatası";if(progressDetail)progressDetail.textContent=err.message+" — Hata kayıtlarını kopyalayabilirsiniz.";btn.disabled=false;document.getElementById("backToOptions").disabled=false;}
    });
    (function(){const el=id=>document.getElementById(id);const msg=el("importManagerMessage");if(!msg)return;async function run(file,url){const b1=el("chooseImportFile"),b2=el("importUrlRun");b1.disabled=b2.disabled=true;msg.textContent="İçerik okunuyor ve aktarılıyor... (büyük dosyalarda birkaç dakika sürebilir)";const d=new FormData();d.set("action","post_import");d.set("platform","wordpress");if(file)d.set("import_file",file);else d.set("import_url",url);try{const j=await managerPost(d);msg.textContent="✓ "+j.message;}catch(e){msg.textContent="✕ "+e.message;}finally{b1.disabled=b2.disabled=false;el("importFileInput").value="";el("importUrlInput").value="";}}el("exportRun").onclick=()=>{const f=document.createElement("form");f.method="post";f.action=location.href;[["action","post_export"],["export_content",el("exportContent").value],["csrf",document.querySelector("input[name=csrf]").value],["rbarut33_sid",document.querySelector("input[name=rbarut33_sid]").value]].forEach(([n,v])=>{const i=document.createElement("input");i.type="hidden";i.name=n;i.value=v;f.appendChild(i);});document.body.appendChild(f);f.submit();f.remove();msg.textContent="✓ İndirme başlatıldı. Dosya birkaç saniye içinde tarayıcınıza inecek.";};el("chooseImportFile").onclick=()=>el("importFileInput").click();el("importFileInput").onchange=e=>{const f=e.target.files[0];if(f)run(f,"");};el("importUrlRun").onclick=()=>{const u=el("importUrlInput").value.trim();if(!/^https:[/][/]/i.test(u)){msg.textContent="✕ Yalnızca https:// bağlantıları kabul edilir.";return;}run(null,u);};})();
(function(){const el=id=>document.getElementById(id);const msg=el("backupMessage");if(!msg)return;const btns=()=>["backupExportRun","backupChooseFile","backupUrlRun"].map(el);const busy=b=>btns().forEach(x=>x.disabled=b);
async function exportRun(){busy(true);msg.textContent="Veritabanı ve dosyalar paketleniyor... (büyük sitelerde birkaç dakika sürebilir)";try{const d=new FormData();d.set("action","site_export_build");d.set("platform",managerPlatform);d.set("with_code",el("backupWithCode").checked?"1":"0");const j=await managerPost(d);const f=document.createElement("form");f.method="post";f.action=location.href;[["action","site_export_download"],["token",j.token],["name",j.name],["csrf",document.querySelector("input[name=csrf]").value],["rbarut33_sid",document.querySelector("input[name=rbarut33_sid]").value]].forEach(([n,v])=>{const i=document.createElement("input");i.type="hidden";i.name=n;i.value=v;f.appendChild(i);});document.body.appendChild(f);f.submit();f.remove();msg.textContent="✓ İndirme başlatıldı ("+(j.size/1048576).toFixed(1)+" MB · "+j.tables+" tablo, "+j.rows+" satır, "+j.files+" dosya).";}catch(e){msg.textContent="✕ "+e.message;}finally{busy(false);}}
async function importRun(file,url){if(!el("backupConfirm").checked){msg.textContent="✕ Önce üzerine yazma onay kutusunu işaretleyin.";return;}if(!confirm("Mevcut veritabanı ve dosyaların üzerine yazılacak. Devam edilsin mi?"))return;busy(true);msg.textContent="Paket alınıyor, güvenlik yedeği oluşturuluyor ve içe aktarılıyor... Sayfayı kapatmayın.";try{const d=new FormData();d.set("action","site_import");d.set("platform",managerPlatform);d.set("confirm_overwrite","yes");if(file)d.set("import_file",file);else d.set("import_url",url);const j=await managerPost(d);msg.textContent="✓ "+j.message;}catch(e){msg.textContent="✕ "+e.message;}finally{busy(false);el("backupFileInput").value="";el("backupUrlInput").value="";}}
el("backupExportRun").onclick=exportRun;el("backupChooseFile").onclick=()=>el("backupFileInput").click();el("backupFileInput").onchange=e=>{const f=e.target.files[0];if(f)importRun(f,"");};el("backupUrlRun").onclick=()=>{const u=el("backupUrlInput").value.trim();if(!/^https:[/][/]/i.test(u)){msg.textContent="✕ Yalnızca https:// bağlantıları kabul edilir.";return;}importRun(null,u);};})();
(function(){const el=id=>document.getElementById(id);async function repair(mode,all){const scan=el("repairScan"),run=el("repairRun"),st=el("repairStatus"),list=el("repairList");scan.disabled=run.disabled=el("repairBack").disabled=true;st.className="spin";st.textContent=mode==="fix"?"Geri yükleniyor...":"Resmî paket indirilip dosyalar karşılaştırılıyor...";list.textContent="";try{const f=new FormData();f.append("action","repair");f.append("mode",mode);f.append("platform",managerPlatform);f.append("replace",all||el("repairReplace").checked?"1":"0");f.append("force",all&&el("repairForce").checked?"1":"0");f.append("csrf",document.querySelector("input[name=csrf]").value);f.append("rbarut33_sid",document.querySelector("input[name=rbarut33_sid]").value);const raw=await (await fetch(location.href,{method:"POST",body:f})).text();let d;try{d=JSON.parse(raw);}catch(e){throw new Error(raw.replace(/<[^>]*>/g," ").trim().slice(0,300)||"Sunucudan geçersiz yanıt geldi.");}if(!d.ok)throw new Error(d.message);[["Eksik",d.missing],["Farklı",d.changed]].forEach(g=>g[1].slice(0,500).forEach(n=>{const li=document.createElement("li");li.textContent=g[0]+": "+n;list.appendChild(li);}));const verNote=d.sameVersion?"":" Kurulu sürüm resmî paketten farklı: bu yüzden yazma için \"Sürüm farklı olsa da yeniden kur\" kutusunu işaretleyip \"Yeniden kur\" düğmesini kullanın.";if(mode==="fix"){st.textContent=!d.written?"Sürüm farklı olduğu için hiçbir dosya yazılmadı."+verNote:d.done+" dosya yazıldı, "+d.failed+" dosya yazılamadı. Kontrol için yeniden tarayın.";}else{st.textContent=d.missing.length+" eksik, "+d.changed.length+" farklı dosya bulundu."+verNote+(d.changed.length&&!(el("repairReplace").checked)?" Farklı dosyaları da yenilemek için kutuyu işaretleyin.":"");}run.disabled=mode==="fix"||!d.sameVersion||!(d.missing.length||(d.changed.length&&el("repairReplace").checked));}catch(e){st.textContent="İşlem tamamlanamadı: "+e.message;}finally{st.classList.remove("spin");scan.disabled=el("repairBack").disabled=false;}}if(el("repairPlatform"))el("repairPlatform").onclick=()=>{el("repairList").textContent="";el("repairRun").disabled=true;el("repairStatus").textContent="Önce tarayın. Tarama hiçbir dosyayı değiştirmez.";showStep(10);};el("repairScan").onclick=()=>repair("scan");el("repairRun").onclick=()=>{repair("fix");};el("repairAll").onclick=()=>repair("fix",true);el("repairBack").onclick=()=>showStep(8);})();
    if(selectedPlatform==="drupal"){document.getElementById("preflightChecks").hidden=false;document.getElementById("preflightStatus").hidden=false;runPreflight();}
</script></html>';    exit;
}

ignore_user_abort(true);
@set_time_limit(0);
while (ob_get_level() > 0) @ob_end_flush();
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('X-Accel-Buffering: no');



function rbarut33GravWrite(string $relative, string $content): void {
    $root = realpath(TARGET_DIR);
    if ($root === false) throw new RuntimeException('Grav yayın dizini bulunamadı.');
    $parts = explode('/', $relative);
    $file = array_pop($parts);
    $dir = $root;
    foreach ($parts as $part) {
        if ($part === '' || $part === '.' || $part === '..') throw new RuntimeException('Grav tema dosya yolu geçersiz.');
        $dir .= DIRECTORY_SEPARATOR . $part;
        if (is_link($dir)) throw new RuntimeException('Grav tema yolunda sembolik bağlantı bulundu.');
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) throw new RuntimeException('Grav tema klasörü oluşturulamadı: ' . $part);
    }
    $target = $dir . DIRECTORY_SEPARATOR . $file;
    if (is_link($target) || (file_exists($target) && !is_file($target))) throw new RuntimeException('Grav tema hedefi güvenli değil: ' . $relative);
    if (@file_put_contents($target, $content, LOCK_EX) === false) throw new RuntimeException('Grav tema dosyası yazılamadı: ' . $relative);
}

function rbarut33GravSetTheme(string $path, string $themeName): void {
    if (!preg_match('/^[A-Za-z0-9_-]{1,80}$/', $themeName)) throw new RuntimeException('Tema adı geçersiz.');
    $yaml = is_file($path) ? (string)@file_get_contents($path) : '';
    $lines = preg_split('/\r\n|\n|\r/', $yaml);
    if (!is_array($lines)) $lines = [];
    $pagesIndex = null;
    $pagesIndent = 0;
    foreach ($lines as $i => $line) {
        if (preg_match('/^(\s*)pages\s*:\s*(?:#.*)?$/', $line, $m)) {
            $pagesIndex = $i;
            $pagesIndent = strlen($m[1]);
            break;
        }
    }
    if ($pagesIndex === null) {
        if ($lines && trim((string)end($lines)) !== '') $lines[] = '';
        $lines[] = 'pages:';
        $lines[] = '  theme: ' . $themeName;
    } else {
        $end = count($lines);
        for ($i = $pagesIndex + 1; $i < count($lines); $i++) {
            $line = $lines[$i];
            if (trim($line) === '' || preg_match('/^\s*#/', $line)) continue;
            preg_match('/^(\s*)/', $line, $m);
            if (strlen($m[1]) <= $pagesIndent) { $end = $i; break; }
        }
        $themeIndex = null;
        for ($i = $pagesIndex + 1; $i < $end; $i++) {
            if (preg_match('/^(\s*)theme\s*:/', $lines[$i], $m) && strlen($m[1]) > $pagesIndent) { $themeIndex = $i; break; }
        }
        if ($themeIndex !== null) {
            preg_match('/^(\s*)/', $lines[$themeIndex], $m);
            $lines[$themeIndex] = $m[1] . 'theme: ' . $themeName;
        } else {
            array_splice($lines, $end, 0, [str_repeat(' ', $pagesIndent + 2) . 'theme: ' . $themeName]);
        }
    }
    $result = implode("\n", $lines);
    if (!str_ends_with($result, "\n")) $result .= "\n";
    rbarut33GravWrite('user/config/system.yaml', $result);
}

function rbarut33GravEnablePlugin(string $plugin): bool {
    $pluginDir = TARGET_DIR . DIRECTORY_SEPARATOR . 'user' . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . $plugin;
    if (!is_dir($pluginDir) || is_link($pluginDir)) return false;
    $config = TARGET_DIR . DIRECTORY_SEPARATOR . 'user' . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'plugins' . DIRECTORY_SEPARATOR . $plugin . '.yaml';
    $yaml = is_file($config) ? (string)@file_get_contents($config) : '';
    if (preg_match('/^enabled\s*:/mi', $yaml)) {
        $yaml = preg_replace('/^enabled\s*:\s*.*$/mi', 'enabled: true', $yaml, 1) ?? $yaml;
    } else {
        $yaml = "enabled: true\n" . $yaml;
    }
    rbarut33GravWrite('user/config/plugins/' . $plugin . '.yaml', $yaml);
    return true;
}

function rbarut33LoadWordPress(string $root): void {
    if(!is_file($root.'/wp-load.php')||(!is_file($root.'/wp-config.php')&&!is_file(dirname($root).'/wp-config.php')))respond('ERROR:0:Önce WordPress kurulum ekranını tamamlayın.',400);
}
if (($_POST['action'] ?? '') === 'repair') {
    header('Content-Type: application/json; charset=utf-8');
    $out=static function(array $d):never{echo json_encode($d,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;};
    if(empty($_SESSION['install_csrf'])||!hash_equals($_SESSION['install_csrf'],(string)($_POST['csrf']??'')))$out(['ok'=>false,'message'=>'Oturum doğrulanamadı. Sayfayı yenileyin.']);
    // sürüm dosyası ve yalnızca denetlenecek çekirdek klasörler (kullanıcı içeriği ve ayar dosyaları dışarıda)
    $rules=[
        'grav'=>['system/defines.php','#^(system/|vendor/|bin/|index\.php$)#'],
        'wordpress'=>['wp-includes/version.php','#^(wp-admin/|wp-includes/|index\.php$|wp-(?!config|content)[a-z-]+\.php$)#'],
        'joomla'=>['libraries/src/Version.php','#^(libraries/|includes/|components/|administrator/components/|layouts/|media/|api/|cli/|index\.php$)#'],
        'drupal'=>['core/lib/Drupal.php','#^(core/|vendor/|index\.php$)#'],
        'processwire'=>['wire/core/ProcessWire.php','#^(wire/|index\.php$)#'],
        'moodle'=>['version.php','#^(lib/|admin/|course/|mod/|blocks/|login/|theme/|index\.php$|version\.php$)#'],
        'opencart'=>['system/startup.php','#^(system/engine/|system/library/|system/helper/|catalog/controller/|catalog/model/|index\.php$)#'],
        'phpbb'=>['includes/constants.php','#^(includes/|phpbb/|vendor/|adm/|index\.php$)#'],
        'prestashop'=>['config/autoload.php','#^(classes/|controllers/|src/|vendor/|index\.php$)#'],
    ];
    $key=(string)($_POST['platform']??'');
    if(!isset($rules[$key],$PLATFORMS[$key]))$out(['ok'=>false,'message'=>'Bu platform için onarım desteklenmiyor.']);
    if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
    [$versionFile,$core]=$rules[$key];$fix=($_POST['mode']??'')==='fix';$replace=($_POST['replace']??'')==='1';$force=($_POST['force']??'')==='1';
    @set_time_limit(0);
    $tmp=tempnam(sys_get_temp_dir(),'rbr');$ok=false;
    foreach(array_merge([$PLATFORMS[$key]['archive']],$PLATFORMS[$key]['archive_fallbacks']??[]) as $url){
        $h=fopen($tmp,'wb');$ch=curl_init($url);
        curl_setopt_array($ch,[CURLOPT_FILE=>$h,CURLOPT_FOLLOWLOCATION=>true,CURLOPT_MAXREDIRS=>5,CURLOPT_CONNECTTIMEOUT=>30,CURLOPT_TIMEOUT=>600,CURLOPT_FAILONERROR=>true,CURLOPT_USERAGENT=>'RBarut33AK/1.0']);
        $ok=curl_exec($ch);curl_close($ch);fclose($h);if($ok)break;
    }
    $zip=new ZipArchive();
    if(!$ok||$zip->open($tmp)!==true){@unlink($tmp);$out(['ok'=>false,'message'=>'Resmî paket indirilemedi veya açılamadı.']);}
    $inner=$zip->locateName('prestashop.zip')!==false?tempnam(sys_get_temp_dir(),'rbi'):'';
    if($inner!==''){$zip->extractTo(dirname($inner).'/'.basename($inner).'-d','prestashop.zip');$zip->close();@unlink($tmp);@unlink($inner);
        $tmp=$inner.'-d/prestashop.zip';if($zip->open($tmp)!==true)$out(['ok'=>false,'message'=>'İç paket açılamadı.']);}
    $prefix=null;
    for($i=0;$i<$zip->numFiles;$i++){$n=(string)$zip->getNameIndex($i);
        if($n===$versionFile||str_ends_with($n,'/'.$versionFile)){$pre=substr($n,0,-strlen($versionFile));if($prefix===null||strlen($pre)<strlen($prefix))$prefix=$pre;}}
    if($prefix===null){$zip->close();@unlink($tmp);$out(['ok'=>false,'message'=>'Paketin yapısı tanınmadı; hiçbir dosyaya dokunulmadı.']);}
    $root=rtrim(TARGET_DIR,'/\\').'/';
    $vst=$zip->statName($prefix.$versionFile);$sameVersion=!is_file($root.$versionFile)||($vst!==false&&hash_file('crc32b',$root.$versionFile)===sprintf('%08x',$vst['crc']));
    $missing=[];$changed=[];
    for($i=0;$i<$zip->numFiles;$i++){
        $st=$zip->statIndex($i);$n=$st['name'];
        if(!str_starts_with($n,$prefix)||str_ends_with($n,'/'))continue;
        $rel=substr($n,strlen($prefix));
        if(!preg_match($core,$rel)||str_contains('/'.$rel.'/','/../')||str_contains($rel,'\\'))continue;
        if($rel==='vendor/symfony/http-client/HttpClient.php')if(is_file($root.$rel))continue; // sunucu için elle yapılan düzeltme korunur
        if(!is_file($root.$rel))$missing[$rel]=$i;
        elseif(filesize($root.$rel)!==$st['size']||hash_file('crc32b',$root.$rel)!==sprintf('%08x',$st['crc']))$changed[$rel]=$i;
    }
    $done=0;$failed=0;
    if($fix&&($sameVersion||$force)){
        $stamp=date('Ymd-His');
        foreach($missing+($replace?$changed:[]) as $rel=>$i){
            $dest=$root.$rel;$data=$zip->getFromIndex($i);
            if($data===false||is_link($dest)||(!is_dir(dirname($dest))&&!@mkdir(dirname($dest),0755,true))){$failed++;continue;}
            if(is_file($dest)){$bak=$root.'.rbarut33-yedek-'.$stamp.'/'.$rel.'.bak';if((!is_dir(dirname($bak))&&!@mkdir(dirname($bak),0755,true))||!@copy($dest,$bak)){$failed++;continue;}}
            if(@file_put_contents($dest,$data)===strlen($data))$done++;else $failed++;
        }
    }
    $zip->close();@unlink($tmp);
    $out(['ok'=>true,'sameVersion'=>$sameVersion,'written'=>$fix&&($sameVersion||$force),'missing'=>array_keys($missing),'changed'=>array_keys($changed),'done'=>$done,'failed'=>$failed]);
}
// ===== Site yedeği: veritabanı + içerik klasörleri (tüm platformlar) =====
function rbCfgClean(string $src): string {
    $src = (string)preg_replace('#/\*.*?\*/#s', '', $src);
    return (string)preg_replace('#^[ \t]*(?://|\#|\*).*$#m', '', $src);
}
function rbCfgValue(string $src, string $keyRegex): ?string {
    if (!preg_match('/' . $keyRegex . '\s*(?:=>|=|,)\s*(?:([\'"])((?:\\\\.|(?!\1).)*)\1|(\d+))/s', $src, $m)) return null;
    if (isset($m[3]) && $m[3] !== '') return $m[3];
    $v = $m[2];
    return $m[1] === "'" ? strtr($v, ["\\\\" => "\\", "\\'" => "'"]) : stripcslashes($v);
}
function rbDbConfig(string $platform, string $root): ?array {
    $root = rtrim($root, '/\\');
    $files = ['wordpress' => ['wp-config.php', '../wp-config.php'], 'joomla' => ['configuration.php'], 'drupal' => ['web/sites/default/settings.php', 'sites/default/settings.php'],
        'moodle' => ['config.php'], 'opencart' => ['config.php'], 'phpbb' => ['config.php'], 'prestashop' => ['app/config/parameters.php', 'config/settings.inc.php'], 'processwire' => ['site/config.php']];
    if (!isset($files[$platform])) return null;
    $q = '[\'"]';
    $def = static fn(string $n): string => 'define\(\s*' . $q . $n . $q;
    $sets = [
        'wordpress' => [['host' => $def('DB_HOST'), 'name' => $def('DB_NAME'), 'user' => $def('DB_USER'), 'pass' => $def('DB_PASSWORD'), 'prefix' => '\$table_prefix']],
        'joomla' => [['host' => 'public\s+\$host\b', 'name' => 'public\s+\$db\b', 'user' => 'public\s+\$user\b', 'pass' => 'public\s+\$password\b', 'prefix' => 'public\s+\$dbprefix\b', 'driver' => 'public\s+\$dbtype\b']],
        'drupal' => [['host' => $q . 'host' . $q, 'port' => $q . 'port' . $q, 'name' => $q . 'database' . $q, 'user' => $q . 'username' . $q, 'pass' => $q . 'password' . $q, 'prefix' => $q . 'prefix' . $q, 'driver' => $q . 'driver' . $q]],
        'moodle' => [['host' => '\$CFG->dbhost', 'name' => '\$CFG->dbname', 'user' => '\$CFG->dbuser', 'pass' => '\$CFG->dbpass', 'prefix' => '\$CFG->prefix', 'driver' => '\$CFG->dbtype']],
        'opencart' => [['host' => $def('DB_HOSTNAME'), 'port' => $def('DB_PORT'), 'name' => $def('DB_DATABASE'), 'user' => $def('DB_USERNAME'), 'pass' => $def('DB_PASSWORD'), 'prefix' => $def('DB_PREFIX'), 'driver' => $def('DB_DRIVER')]],
        'phpbb' => [['host' => '\$dbhost', 'port' => '\$dbport', 'name' => '\$dbname', 'user' => '\$dbuser', 'pass' => '\$dbpasswd', 'prefix' => '\$table_prefix', 'driver' => '\$dbms']],
        'prestashop' => [
            ['host' => $q . 'database_host' . $q, 'port' => $q . 'database_port' . $q, 'name' => $q . 'database_name' . $q, 'user' => $q . 'database_user' . $q, 'pass' => $q . 'database_password' . $q, 'prefix' => $q . 'database_prefix' . $q],
            ['host' => $def('_DB_SERVER_'), 'name' => $def('_DB_NAME_'), 'user' => $def('_DB_USER_'), 'pass' => $def('_DB_PASSWD_'), 'prefix' => $def('_DB_PREFIX_')]],
        'processwire' => [['host' => '\$config->dbHost', 'port' => '\$config->dbPort', 'name' => '\$config->dbName', 'user' => '\$config->dbUser', 'pass' => '\$config->dbPass']],
    ];
    foreach ($files[$platform] as $rel) {
        $path = $root . '/' . $rel;
        if (!is_file($path) || !is_readable($path)) continue;
        $src = rbCfgClean((string)file_get_contents($path));
        foreach ($sets[$platform] as $keys) {
            $name = rbCfgValue($src, $keys['name']);
            $user = rbCfgValue($src, $keys['user']);
            if ($name === null || $name === '' || $user === null) continue;
            return ['host' => rbCfgValue($src, $keys['host']) ?: 'localhost', 'port' => isset($keys['port']) ? (string)rbCfgValue($src, $keys['port']) : '',
                'name' => $name, 'user' => $user, 'pass' => (string)rbCfgValue($src, $keys['pass']),
                'prefix' => isset($keys['prefix']) ? (string)rbCfgValue($src, $keys['prefix']) : '', 'driver' => isset($keys['driver']) ? (string)rbCfgValue($src, $keys['driver']) : ''];
        }
    }
    return null;
}
function rbDbConnect(array $c, bool $unbuffered = false): PDO {
    if ($c['driver'] !== '' && preg_match('/pgsql|postgres|sqlite|sqlsrv|mssql|oci/i', $c['driver'])) throw new RuntimeException('Yalnızca MySQL/MariaDB veritabanları desteklenir (' . $c['driver'] . ').');
    $host = $c['host'] ?: 'localhost';
    $port = $c['port'];
    $sock = '';
    if (str_contains($host, ':')) {
        [$h, $rest] = explode(':', $host, 2);
        if ($rest !== '' && $rest[0] === '/') $sock = $rest; elseif (ctype_digit($rest)) $port = $rest;
        $host = $h !== '' ? $h : 'localhost';
    }
    $dsn = $sock !== '' ? 'mysql:unix_socket=' . $sock . ';dbname=' . $c['name'] . ';charset=utf8mb4'
        : 'mysql:host=' . $host . ';' . ($port !== '' ? 'port=' . $port . ';' : '') . 'dbname=' . $c['name'] . ';charset=utf8mb4';
    return new PDO($dsn, $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => !$unbuffered]);
}
function rbDumpDb(array $c, string $file): array {
    $pdo = rbDbConnect($c);
    $pdoU = rbDbConnect($c, true);
    $out = fopen($file, 'wb');
    if (!$out) throw new RuntimeException('Yedek dosyası oluşturulamadı.');
    fwrite($out, "-- RBarut33AK veritabanı yedeği\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");
    $tables = [];
    foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'", PDO::FETCH_NUM) as $r) {
        $t = (string)$r[0];
        if ($c['prefix'] === '' || str_starts_with($t, $c['prefix'])) $tables[] = $t;
    }
    $rows = 0;
    foreach ($tables as $t) {
        $q = '`' . str_replace('`', '``', $t) . '`';
        $cr = $pdo->query('SHOW CREATE TABLE ' . $q)->fetch(PDO::FETCH_NUM);
        fwrite($out, 'DROP TABLE IF EXISTS ' . $q . ";\n" . $cr[1] . ";\n\n");
        $bin = [];
        foreach ($pdo->query('SHOW COLUMNS FROM ' . $q, PDO::FETCH_ASSOC) as $col) $bin[] = (bool)preg_match('/binary|blob|bit/i', (string)$col['Type']);
        $st = $pdoU->query('SELECT * FROM ' . $q);
        $batch = [];
        $size = 0;
        while (($row = $st->fetch(PDO::FETCH_NUM)) !== false) {
            $vals = [];
            foreach ($row as $i => $v) {
                if ($v === null) $vals[] = 'NULL';
                elseif (!empty($bin[$i]) && $v !== '') $vals[] = '0x' . bin2hex((string)$v);
                elseif (is_int($v) || is_float($v)) $vals[] = (string)$v;
                else $vals[] = $pdo->quote((string)$v);
            }
            $line = '(' . implode(',', $vals) . ')';
            $batch[] = $line;
            $size += strlen($line);
            $rows++;
            if ($size > 524288 || count($batch) >= 250) {
                fwrite($out, 'INSERT INTO ' . $q . ' VALUES ' . implode(",\n", $batch) . ";\n");
                $batch = [];
                $size = 0;
            }
        }
        $st->closeCursor();
        if ($batch) fwrite($out, 'INSERT INTO ' . $q . ' VALUES ' . implode(",\n", $batch) . ";\n");
        fwrite($out, "\n");
    }
    fwrite($out, "SET FOREIGN_KEY_CHECKS=1;\n");
    fclose($out);
    return ['tables' => count($tables), 'rows' => $rows];
}
/** $exec: işlevsel olarak bir SQL ifadesi çalıştırır. Dönüş: [çalışan, atlanan, hatalar] */
function rbRunSqlFile(string $file, callable $exec): array {
    $h = fopen($file, 'rb');
    if (!$h) throw new RuntimeException('SQL dosyası açılamadı.');
    $stmt = '';
    $state = '';
    $done = 0;
    $skipped = 0;
    $errors = [];
    $run = static function (string $sql) use ($exec, &$done, &$skipped, &$errors): void {
        $sql = trim($sql);
        if ($sql === '' || count($errors) >= 20) return;
        if (preg_match('/^\s*(DROP\s+DATABASE|CREATE\s+DATABASE|USE\s|GRANT\s|REVOKE\s|CREATE\s+USER|ALTER\s+USER|DROP\s+USER|SET\s+PASSWORD|INSTALL\s+PLUGIN|DELIMITER\s)/i', $sql)
            || preg_match('/INTO\s+(OUT|DUMP)FILE|LOAD_FILE\s*\(|LOAD\s+DATA/i', $sql)) { $skipped++; return; }
        try { $exec($sql); $done++; } catch (Throwable $e) { $errors[] = mb_substr($e->getMessage(), 0, 200); }
    };
    while (($line = fgets($h)) !== false) {
        if ($state === '' && $stmt === '') {
            $t = ltrim($line);
            if ($t === '' || str_starts_with($t, '--') || $t[0] === '#') continue;
        }
        $len = strlen($line);
        $i = 0;
        while ($i < $len) {
            if ($state === '') {
                $j = $i + strcspn($line, "'\"`;#-/", $i);
                if ($j >= $len) { $stmt .= substr($line, $i); break; }
                $c = $line[$j];
                if ($c === ';') { $stmt .= substr($line, $i, $j - $i); $run($stmt); $stmt = ''; $i = $j + 1; continue; }
                if ($c === "'" || $c === '"' || $c === '`') { $state = $c; $stmt .= substr($line, $i, $j - $i + 1); $i = $j + 1; continue; }
                if ($c === '#' || ($c === '-' && ($line[$j + 1] ?? '') === '-')) { $stmt .= substr($line, $i, $j - $i) . "\n"; break; }
                if ($c === '/' && ($line[$j + 1] ?? '') === '*') { $state = '/*'; $stmt .= substr($line, $i, $j - $i + 2); $i = $j + 2; continue; }
                $stmt .= substr($line, $i, $j - $i + 1);
                $i = $j + 1;
            } elseif ($state === '/*') {
                $j = strpos($line, '*/', $i);
                if ($j === false) { $stmt .= substr($line, $i); break; }
                $stmt .= substr($line, $i, $j - $i + 2);
                $i = $j + 2;
                $state = '';
            } else {
                $j = $i + strcspn($line, $state . '\\', $i);
                if ($j >= $len) { $stmt .= substr($line, $i); break; }
                if ($line[$j] === '\\' && $state !== '`') { $stmt .= substr($line, $i, $j - $i + 2); $i = $j + 2; continue; }
                $stmt .= substr($line, $i, $j - $i + 1);
                $i = $j + 1;
                $state = '';
            }
        }
    }
    fclose($h);
    $run($stmt);
    return [$done, $skipped, $errors];
}
function rbBackupDirs(string $platform): array {
    $content = ['grav' => ['user/pages', 'user/data', 'user/config', 'user/accounts'], 'wordpress' => ['wp-content/uploads'], 'joomla' => ['images'],
        'drupal' => ['web/sites/default/files', 'sites/default/files'], 'processwire' => ['site/assets/files'], 'moodle' => [], 'opencart' => ['image'],
        'phpbb' => ['files', 'images'], 'prestashop' => ['img', 'upload']];
    $code = ['grav' => ['user/themes', 'user/plugins'], 'wordpress' => ['wp-content/themes', 'wp-content/plugins'], 'drupal' => ['web/themes/custom', 'web/modules/custom', 'themes/custom', 'modules/custom'],
        'joomla' => ['templates', 'plugins'], 'processwire' => ['site/templates', 'site/modules'], 'moodle' => ['theme', 'local'],
        'opencart' => ['catalog/view/theme', 'extension'], 'phpbb' => ['styles', 'ext'], 'prestashop' => ['themes', 'modules']];
    return ['content' => $content[$platform] ?? [], 'code' => $code[$platform] ?? []];
}
function rbSiteBase(): string {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $path = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    return ($https ? 'https' : 'http') . '://' . (string)($_SERVER['HTTP_HOST'] ?? 'localhost') . $path;
}
function rbFetchToFile(string $url, string $dest, int $max): void {
    for ($hop = 0;; $hop++) {
        if ($hop > 3) throw new RuntimeException('Çok fazla yönlendirme.');
        validatePublicArchiveUrl($url);
        $h = fopen($dest, 'wb');
        if (!$h) throw new RuntimeException('Geçici dosya oluşturulamadı.');
        $location = '';
        $size = 0;
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 900, CURLOPT_USERAGENT => 'RBarut33AK/1.0', CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HEADERFUNCTION => static function ($c, $hd) use (&$location) { if (stripos($hd, 'location:') === 0) $location = trim(substr($hd, 9)); return strlen($hd); },
            CURLOPT_WRITEFUNCTION => static function ($c, $d) use ($h, &$size, $max) { $size += strlen($d); return $size > $max ? 0 : fwrite($h, $d); }]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        fclose($h);
        if ($code >= 300 && $code < 400 && $location !== '') {
            if (!preg_match('#^https?://#i', $location)) { $u = parse_url($url); $location = $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '') . ($location[0] === '/' ? $location : '/' . $location); }
            $url = $location;
            continue;
        }
        if ($size > $max) { @unlink($dest); throw new RuntimeException('Uzak dosya boyut sınırını aşıyor.'); }
        if ($code !== 200) { @unlink($dest); throw new RuntimeException('Bağlantıdan veri alınamadı (HTTP ' . $code . ($err !== '' ? ': ' . $err : '') . ').'); }
        return;
    }
}
function rbBuildBackup(string $platform, string $root, bool $withCode): array {
    $root = rtrim($root, '/\\');
    $tmpDir = sys_get_temp_dir();
    foreach (glob($tmpDir . '/rbarut33-export-*.zip') ?: [] as $old) if (@filemtime($old) < time() - 3600) @unlink($old);
    $dirs = rbBackupDirs($platform);
    $list = array_merge($dirs['content'], $withCode ? $dirs['code'] : []);
    $cfg = $platform === 'grav' ? null : rbDbConfig($platform, $root);
    if ($platform !== 'grav' && $cfg === null) throw new RuntimeException('Veritabanı bilgileri yapılandırma dosyasından okunamadı. Kurulum tamamlanmış olmalı.');
    $sqlFile = '';
    $stat = ['tables' => 0, 'rows' => 0];
    if ($cfg !== null) {
        $sqlFile = tempnam($tmpDir, 'rbq');
        try { $stat = rbDumpDb($cfg, $sqlFile); } catch (Throwable $e) { @unlink($sqlFile); throw new RuntimeException('Veritabanı yedeği alınamadı: ' . $e->getMessage()); }
    }
    $zipPath = tempnam($tmpDir, 'rbz');
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) { if ($sqlFile !== '') @unlink($sqlFile); throw new RuntimeException('ZIP oluşturulamadı.'); }
    $manifest = ['tool' => 'rbarut33ak', 'format' => 1, 'platform' => $platform, 'created' => gmdate('c'), 'prefix' => $cfg['prefix'] ?? '', 'hasDb' => $sqlFile !== '', 'siteUrl' => rbSiteBase(), 'includeCode' => $withCode, 'dirs' => []];
    if ($sqlFile !== '') $zip->addFile($sqlFile, 'database.sql');
    $n = 0;
    $files = 0;
    foreach ($list as $rel) {
        $abs = $root . '/' . $rel;
        if (!is_dir($abs) || is_link($abs)) continue;
        $manifest['dirs'][] = $rel;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($abs, FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
        foreach ($it as $f) {
            if ($f->isLink() || !$f->isFile() || !$f->isReadable()) continue;
            $entry = 'files/' . $rel . '/' . str_replace('\\', '/', substr($f->getPathname(), strlen($abs) + 1));
            $zip->addFile($f->getPathname(), $entry);
            $files++;
            if (++$n % 300 === 0) { $zip->close(); $zip->open($zipPath); }
        }
    }
    $zip->addFromString('manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    $zip->close();
    if ($sqlFile !== '') @unlink($sqlFile);
    $token = bin2hex(random_bytes(16));
    $final = $tmpDir . '/rbarut33-export-' . $token . '.zip';
    if (!@rename($zipPath, $final) && !@copy($zipPath, $final)) { @unlink($zipPath); throw new RuntimeException('Yedek dosyası kaydedilemedi.'); }
    @unlink($zipPath);
    return ['token' => $token, 'size' => (int)filesize($final), 'name' => $platform . '-yedek-' . date('Ymd-His') . '.zip', 'tables' => $stat['tables'], 'rows' => $stat['rows'], 'files' => $files];
}
function rbSafeEntry(string $name): bool {
    return $name !== '' && !str_contains($name, "\0") && !str_contains($name, '\\') && $name[0] !== '/' && !preg_match('/^[A-Za-z]:/', $name)
        && !in_array('..', explode('/', $name), true);
}

if (in_array(($_POST['action'] ?? ''), ['site_export_build', 'site_export_download', 'site_import'], true)) {
    $act = (string)$_POST['action'];
    $json = static function (array $d): never { header('Content-Type: application/json; charset=utf-8'); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
    $fail = static function (string $m) use ($json): never { $json(['ok' => false, 'error' => $m]); };
    if (empty($_SESSION['install_csrf']) || !hash_equals($_SESSION['install_csrf'], (string)($_POST['csrf'] ?? ''))) {
        if ($act === 'site_export_download') respond('ERROR:0:Oturum doğrulanamadı. Sayfayı yenileyin.', 403);
        $fail('Oturum doğrulanamadı. Sayfayı yenileyin.');
    }
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    @set_time_limit(0);
    @ignore_user_abort(true);
    if ($act === 'site_export_download') {
        $token = (string)($_POST['token'] ?? '');
        $file = sys_get_temp_dir() . '/rbarut33-export-' . $token . '.zip';
        if (!preg_match('/^[a-f0-9]{32}$/', $token) || !is_file($file)) respond('ERROR:0:Yedek dosyası bulunamadı veya süresi doldu. Yeniden oluşturun.', 404);
        $name = preg_replace('/[^A-Za-z0-9._-]/', '', (string)($_POST['name'] ?? 'yedek.zip')) ?: 'yedek.zip';
        while (ob_get_level() > 0) @ob_end_clean();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: no-store');
        readfile($file);
        @unlink($file);
        exit;
    }
    $platform = strtolower((string)($_POST['platform'] ?? ''));
    $known = ['grav', 'wordpress', 'joomla', 'drupal', 'processwire', 'moodle', 'opencart', 'phpbb', 'prestashop'];
    if (!in_array($platform, $known, true) || !in_array($platform, array_map('strtolower', detectInstalledPlatforms()), true)) $fail('Platform kurulu olarak doğrulanamadı.');
    $root = realpath(TARGET_DIR);
    if ($root === false) $fail('Yayın dizini bulunamadı.');
    if ($act === 'site_export_build') {
        try { $r = rbBuildBackup($platform, $root, ($_POST['with_code'] ?? '') === '1'); } catch (Throwable $e) { $fail($e->getMessage()); }
        $json(['ok' => true] + $r);
    }
    // ---- site_import ----
    if (($_POST['confirm_overwrite'] ?? '') !== 'yes') $fail('İçe aktarma mevcut içeriğin üzerine yazar; onay kutusunu işaretleyin.');
    $tmp = tempnam(sys_get_temp_dir(), 'rbi');
    $cleanup = [$tmp];
    $backupDir = '';
    try {
        if (isset($_FILES['import_file']) && is_array($_FILES['import_file']) && (int)$_FILES['import_file']['error'] !== UPLOAD_ERR_NO_FILE) {
            $f = $_FILES['import_file'];
            if ((int)$f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Dosya yüklenemedi veya sunucunun yükleme sınırını aşıyor (hata kodu ' . (int)$f['error'] . '). Dosyayı URL ile aktarmayı deneyin.');
            if (!is_uploaded_file((string)$f['tmp_name']) || (int)$f['size'] > MAX_ARCHIVE_BYTES) throw new RuntimeException('Dosya geçersiz veya 1 GiB sınırını aşıyor.');
            if (!in_array(strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)), ['zip', 'sql'], true)) throw new RuntimeException('Yalnızca .zip (bu araçla alınan yedek) ve .sql dosyaları kabul edilir.');
            if (!move_uploaded_file((string)$f['tmp_name'], $tmp)) throw new RuntimeException('Yüklenen dosya taşınamadı.');
        } elseif (trim((string)($_POST['import_url'] ?? '')) !== '') {
            rbFetchToFile(trim((string)$_POST['import_url']), $tmp, MAX_ARCHIVE_BYTES);
        } else throw new RuntimeException('Dosya seçin veya bir bağlantı girin.');
        $head = (string)file_get_contents($tmp, false, null, 0, 4);
        $isZip = str_starts_with($head, 'PK');
        $zip = null;
        $manifest = [];
        $sqlPath = '';
        $dirs = rbBackupDirs($platform);
        $allowedDirs = array_merge($dirs['content'], $dirs['code']);
        $entries = [];
        if ($isZip) {
            $zip = new ZipArchive();
            if ($zip->open($tmp, ZipArchive::CHECKCONS) !== true) throw new RuntimeException('Geçerli bir ZIP arşivi değil.');
            $mf = $zip->getFromName('manifest.json');
            $manifest = $mf !== false ? (json_decode($mf, true) ?: []) : [];
            if (isset($manifest['platform']) && strtolower((string)$manifest['platform']) !== $platform) throw new RuntimeException('Bu yedek ' . $manifest['platform'] . ' platformuna ait; seçili platform ' . $platform . '.');
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $n = (string)$zip->getNameIndex($i);
                if (str_ends_with($n, '/')) continue;
                if ($n === 'database.sql' || $n === 'manifest.json') continue;
                if (!rbSafeEntry($n) || !str_starts_with($n, 'files/')) throw new RuntimeException('Arşivde güvenli olmayan veya tanınmayan yol var: ' . $n);
                $rel = substr($n, 6);
                $ok = false;
                $isCode = false;
                foreach ($allowedDirs as $d) if (str_starts_with($rel, $d . '/')) { $ok = true; $isCode = in_array($d, $dirs['code'], true); break; }
                if (!$ok) throw new RuntimeException('Arşiv bu platformda izin verilmeyen bir klasöre yazmak istiyor: ' . $rel);
                $entries[$i] = [$rel, $isCode];
            }
            if ($zip->locateName('database.sql') !== false) {
                $sqlPath = tempnam(sys_get_temp_dir(), 'rbs');
                $cleanup[] = $sqlPath;
                $in = $zip->getStream('database.sql');
                $o = fopen($sqlPath, 'wb');
                if (!$in || !$o) throw new RuntimeException('database.sql çıkarılamadı.');
                stream_copy_to_stream($in, $o);
                fclose($in);
                fclose($o);
            }
        } else {
            $sqlPath = $tmp;
        }
        $cfg = null;
        if ($sqlPath !== '') {
            if ($platform === 'grav') { if ($isZip) $sqlPath = ''; else throw new RuntimeException('Grav veritabanı kullanmaz; .sql yüklenemez.'); }
            else {
                $cfg = rbDbConfig($platform, $root);
                if ($cfg === null) throw new RuntimeException('Veritabanı bilgileri yapılandırma dosyasından okunamadı. Önce kurulumu tamamlayın.');
                if (isset($manifest['prefix']) && (string)$manifest['prefix'] !== $cfg['prefix']) throw new RuntimeException('Tablo öneki uyuşmuyor: yedekte "' . $manifest['prefix'] . '", bu sitede "' . $cfg['prefix'] . '". Aksi halde site tabloları göremez; işlem yapılmadı.');
                $pdo = rbDbConnect($cfg);
            }
        }
        if ($sqlPath === '' && !$entries) throw new RuntimeException('Paket içinde aktarılacak veritabanı veya dosya bulunamadı.');
        // Güvenlik yedeği: üzerine yazılmadan önce mevcut durum erişime kapalı bir klasöre alınır.
        $backupDir = $root . '/.rbarut33-yedek-' . date('Ymd-His') . '-' . bin2hex(random_bytes(6));
        if (!@mkdir($backupDir, 0755, true)) throw new RuntimeException('Güvenlik yedeği klasörü oluşturulamadı; işlem yapılmadı.');
        @file_put_contents($backupDir . '/.htaccess', "Require all denied\nDeny from all\n");
        @file_put_contents($backupDir . '/index.html', '');
        if ($cfg !== null) { try { rbDumpDb($cfg, $backupDir . '/onceki-veritabani.sql'); } catch (Throwable $e) { throw new RuntimeException('Mevcut veritabanının güvenlik yedeği alınamadı; işlem yapılmadı: ' . $e->getMessage()); } }
        $wrote = 0; $skipFiles = 0; $failFiles = 0;
        foreach ($entries as $i => [$rel, $isCode]) {
            $dest = $root . '/' . $rel;
            if (!$isCode && (preg_match('/\.(php\d?|phtml|phar|pht|shtml)$/i', $rel) || str_starts_with(basename($rel), '.ht'))) { $skipFiles++; continue; }
            if (is_link($dest) || (is_dir($dest))) { $skipFiles++; continue; }
            if (!is_dir(dirname($dest)) && !@mkdir(dirname($dest), 0755, true)) { $failFiles++; continue; }
            if (is_file($dest)) {
                $bak = $backupDir . '/files/' . $rel;
                if (!is_dir(dirname($bak))) @mkdir(dirname($bak), 0755, true);
                @copy($dest, $bak);
            }
            $in = $zip->getStream((string)$zip->getNameIndex($i));
            $o = $in ? @fopen($dest, 'wb') : false;
            if (!$in || !$o) { if ($in) fclose($in); $failFiles++; continue; }
            stream_copy_to_stream($in, $o);
            fclose($in);
            fclose($o);
            @chmod($dest, 0644);
            $wrote++;
        }
        if ($zip) $zip->close();
        $dbMsg = '';
        if ($sqlPath !== '' && $cfg !== null) {
            [$done, $skippedSql, $errs] = rbRunSqlFile($sqlPath, static function (string $sql) use ($pdo) { $pdo->exec($sql); });
            $dbMsg = ' Veritabanı: ' . $done . ' SQL ifadesi çalıştı' . ($skippedSql ? ', ' . $skippedSql . ' tehlikeli ifade atlandı' : '') . (count($errs) ? ', ' . count($errs) . ' hata (ilki: ' . $errs[0] . ')' : '') . '.';
            // Adres düzeltme: taşınan sitenin kayıtlı adresi bu adrese çevrilir.
            $base = rbSiteBase();
            try {
                if ($platform === 'wordpress' && !empty($manifest['siteUrl']) && rtrim((string)$manifest['siteUrl'], '/') !== $base) {
                    $pdo->prepare('UPDATE `' . str_replace('`', '``', $cfg['prefix']) . 'options` SET option_value=? WHERE option_name IN (\'siteurl\',\'home\')')->execute([$base]);
                    $dbMsg .= ' Site adresi ' . $base . ' olarak güncellendi (yazı içindeki eski bağlantılar değişmez).';
                } elseif ($platform === 'prestashop' && !empty($manifest['siteUrl']) && rtrim((string)$manifest['siteUrl'], '/') !== $base) {
                    $p = parse_url($base);
                    $pdo->prepare('UPDATE `' . str_replace('`', '``', $cfg['prefix']) . 'shop_url` SET domain=?, domain_ssl=?, physical_uri=?')->execute([$p['host'], $p['host'], ($p['path'] ?? '') . '/']);
                    $dbMsg .= ' Mağaza adresi güncellendi.';
                }
            } catch (Throwable $e) { $dbMsg .= ' Adres güncellenemedi: ' . mb_substr($e->getMessage(), 0, 120); }
        }
        foreach ($cleanup as $c) @unlink($c);
        $json(['ok' => true, 'message' => $wrote . ' dosya yazıldı' . ($skipFiles ? ', ' . $skipFiles . ' dosya güvenlik nedeniyle atlandı (içerik klasörlerinde PHP/.htaccess)' : '') . ($failFiles ? ', ' . $failFiles . ' dosya yazılamadı' : '') . '.' . $dbMsg . ' Önceki durumun yedeği ' . basename($backupDir) . ' klasöründe (erişime kapalı).']);
    } catch (Throwable $e) {
        foreach ($cleanup as $c) @unlink($c);
        $fail($e->getMessage());
    }
}

if (($_POST['action'] ?? '') === 'post_export') {
    if(empty($_SESSION['install_csrf'])||!hash_equals($_SESSION['install_csrf'],(string)($_POST['csrf']??'')))respond('ERROR:0:Oturum doğrulanamadı. Sayfayı yenileyin.',403);
    if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
    @set_time_limit(0);
    if(!in_array('wordpress',array_map('strtolower',detectInstalledPlatforms()),true))respond('ERROR:0:WordPress kurulu olarak doğrulanamadı.',400);
    $root=realpath(TARGET_DIR);
    if($root===false)respond('ERROR:0:Yayın dizini bulunamadı.',500);
    rbarut33LoadWordPress($root);
    define('WP_USE_THEMES',false);ob_start();require_once $root.'/wp-load.php';require_once ABSPATH.'wp-admin/includes/export.php';ob_end_clean();
    if(!is_blog_installed())respond('ERROR:0:Önce WordPress kurulum ekranını tamamlayın.',400);
    $what=(string)($_POST['export_content']??'all');if(!in_array($what,['all','post','page'],true))$what='all';
    $admins=get_users(['role'=>'administrator','number'=>1,'orderby'=>'ID','fields'=>'ID']);if($admins)wp_set_current_user((int)$admins[0]);
    // WordPress'in kendi dışa aktarıcısı (WXR 1.2): eklenti gerekmez; güncel yazılar, sayfalar, kategoriler, etiketler ve yorumlar dahildir.
    export_wp(['content'=>$what]);
    exit;
}
if (($_POST['action'] ?? '') === 'post_import') {
    header('Content-Type: application/json; charset=utf-8');
    $fail=static function(string $m):never{echo json_encode(['ok'=>false,'error'=>$m],JSON_UNESCAPED_UNICODE);exit;};
    if(empty($_SESSION['install_csrf'])||!hash_equals($_SESSION['install_csrf'],(string)($_POST['csrf']??'')))$fail('Oturum doğrulanamadı. Sayfayı yenileyin.');
    if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
    @set_time_limit(0);@ignore_user_abort(true);
    if(!in_array('wordpress',array_map('strtolower',detectInstalledPlatforms()),true))$fail('WordPress kurulu olarak doğrulanamadı. Yazı aktarma yalnızca WordPress için desteklenir.');
    $root=realpath(TARGET_DIR);
    if($root===false||!is_file($root.'/wp-load.php')||(!is_file($root.'/wp-config.php')&&!is_file(dirname($root).'/wp-config.php')))$fail('Önce WordPress kurulum ekranını tamamlayın.');
    $maxBytes=50*1024*1024;$raw='';
    try{
        if(isset($_FILES['import_file'])&&is_array($_FILES['import_file'])&&(int)$_FILES['import_file']['error']!==UPLOAD_ERR_NO_FILE){
            $f=$_FILES['import_file'];
            if((int)$f['error']!==UPLOAD_ERR_OK)throw new RuntimeException('Dosya yüklenemedi veya sunucunun yükleme sınırını aşıyor (hata kodu '.(int)$f['error'].'). Dosyayı URL ile aktarmayı deneyin.');
            if(!is_uploaded_file((string)$f['tmp_name'])||(int)$f['size']>$maxBytes)throw new RuntimeException('Dosya geçersiz veya 50 MB sınırını aşıyor.');
            if(!in_array(strtolower(pathinfo((string)$f['name'],PATHINFO_EXTENSION)),['xml','json'],true))throw new RuntimeException('Yalnızca .xml (WordPress dışa aktarma) ve .json dosyaları kabul edilir.');
            $raw=(string)file_get_contents((string)$f['tmp_name']);
        }elseif(trim((string)($_POST['import_url']??''))!==''){
            $url=trim((string)$_POST['import_url']);
            for($hop=0;;$hop++){
                if($hop>3)throw new RuntimeException('Çok fazla yönlendirme.');
                validatePublicArchiveUrl($url);
                $buf='';$location='';$ch=curl_init($url);
                curl_setopt_array($ch,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>20,CURLOPT_TIMEOUT=>300,CURLOPT_USERAGENT=>'RBarut33AK/1.0',CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                    CURLOPT_HEADERFUNCTION=>static function($c,$h) use (&$location){if(stripos($h,'location:')===0)$location=trim(substr($h,9));return strlen($h);},
                    CURLOPT_WRITEFUNCTION=>static function($c,$d) use (&$buf,$maxBytes){$buf.=$d;return strlen($buf)>$maxBytes?0:strlen($d);}]);
                curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$err=curl_error($ch);curl_close($ch);
                if($code>=300&&$code<400&&$location!==''){
                    if(!preg_match('#^https?://#i',$location)){$u=parse_url($url);$location=$u['scheme'].'://'.$u['host'].(isset($u['port'])?':'.$u['port']:'').($location[0]==='/'?$location:'/'.$location);}
                    $url=$location;continue;
                }
                if(strlen($buf)>$maxBytes)throw new RuntimeException('Uzak dosya 50 MB sınırını aşıyor.');
                if($code!==200)throw new RuntimeException('Bağlantıdan veri alınamadı (HTTP '.$code.($err!==''?': '.$err:'').').');
                $raw=$buf;break;
            }
        }else throw new RuntimeException('Dosya seçin veya bir bağlantı girin.');
    }catch(Throwable $e){$fail($e->getMessage());}
    $trim=ltrim($raw,"\xEF\xBB\xBF \t\r\n");$posts=[];
    if($trim!==''&&$trim[0]==='<'){
        libxml_use_internal_errors(true);
        $xml=@simplexml_load_string($trim,'SimpleXMLElement',LIBXML_NONET|LIBXML_COMPACT|LIBXML_PARSEHUGE);
        if(!$xml||!isset($xml->channel))$fail('Geçerli bir WordPress dışa aktarma (WXR) XML dosyası değil.');
        $ns=$xml->getNamespaces(true);$wpNs=$ns['wp']??'http://wordpress.org/export/1.2/';$cNs=$ns['content']??'http://purl.org/rss/1.0/modules/content/';$eNs=$ns['excerpt']??'http://wordpress.org/export/1.2/excerpt/';
        foreach($xml->channel->item as $it){
            $wp=$it->children($wpNs);$cats=[];$tags=[];
            foreach($it->category as $c){$dom=(string)$c['domain'];if($dom==='category')$cats[]=(string)$c;elseif($dom==='post_tag')$tags[]=(string)$c;}
            $posts[]=['title'=>(string)$it->title,'content'=>(string)$it->children($cNs)->encoded,'excerpt'=>(string)$it->children($eNs)->encoded,'date'=>(string)$wp->post_date,'status'=>(string)$wp->status,'slug'=>(string)$wp->post_name,'type'=>(string)$wp->post_type,'categories'=>$cats,'tags'=>$tags];
        }
    }elseif($trim!==''&&($trim[0]==='{'||$trim[0]==='[')){
        $j=json_decode($trim,true);
        if(!is_array($j))$fail('JSON dosyası okunamadı.');
        $list=isset($j['posts'])&&is_array($j['posts'])?$j['posts']:(array_is_list($j)?$j:[$j]);
        $str=static function($v):string{if(is_array($v))$v=$v['rendered']??'';return is_scalar($v)?(string)$v:'';};
        $names=static function($v):array{if(is_string($v))$v=explode(',',$v);return is_array($v)?array_values(array_filter(array_map(static fn($x)=>trim(is_scalar($x)?(string)$x:''),$v),'strlen')):[];};
        foreach($list as $it){
            if(!is_array($it))continue;
            $posts[]=['title'=>$str($it['title']??''),'content'=>$str($it['content']??''),'excerpt'=>$str($it['excerpt']??''),'date'=>$str($it['date']??''),'status'=>$str($it['status']??'publish'),'slug'=>$str($it['slug']??''),'type'=>$str($it['type']??'post'),'categories'=>$names($it['categories']??[]),'tags'=>$names($it['tags']??[])];
        }
    }else $fail('Dosya biçimi tanınmadı. WordPress XML (WXR) veya JSON gerekir.');
    if(!$posts)$fail('Dosyada aktarılacak yazı bulunamadı.');
    define('WP_USE_THEMES',false);ob_start();require_once $root.'/wp-load.php';require_once ABSPATH.'wp-admin/includes/post.php';require_once ABSPATH.'wp-admin/includes/taxonomy.php';ob_end_clean();
    if(!is_blog_installed())$fail('Önce WordPress kurulum ekranını tamamlayın.');
    $admins=get_users(['role'=>'administrator','number'=>1,'orderby'=>'ID','fields'=>'ID']);
    if(!$admins)$fail('WordPress yönetici kullanıcısı bulunamadı.');
    $authorId=(int)$admins[0];wp_set_current_user($authorId);
    $imported=0;$dupes=0;$bad=0;$other=0;$errs=[];
    foreach($posts as $pp){
        $type=strtolower(trim($pp['type']))?:'post';$status=strtolower(trim($pp['status']))?:'publish';
        if(!in_array($type,['post','page'],true)||!in_array($status,['publish','draft','pending','private','future'],true)){$other++;continue;}
        $title=trim($pp['title']);
        if($title===''&&trim($pp['content'])===''){$bad++;continue;}
        $ts=($pp['date']!==''&&strpos($pp['date'],'0000-00-00')!==0)?strtotime($pp['date']):false;
        $date=$ts?gmdate('Y-m-d H:i:s',$ts):'';
        if($ts&&preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/',trim($pp['date'])))$date=trim($pp['date']);
        if($title!==''&&post_exists($title,'',$date,$type)){$dupes++;continue;}
        $arr=['post_title'=>$title,'post_content'=>$pp['content'],'post_excerpt'=>$pp['excerpt'],'post_status'=>$status,'post_type'=>$type,'post_author'=>$authorId];
        if($pp['slug']!=='')$arr['post_name']=sanitize_title($pp['slug']);
        if($date!=='')$arr['post_date']=$date;
        $id=wp_insert_post(wp_slash($arr),true);
        if(is_wp_error($id)||!$id){$bad++;if(count($errs)<3)$errs[]=is_wp_error($id)?$id->get_error_message():'bilinmeyen hata';continue;}
        if($type==='post'){
            if($pp['categories']){$ids=[];foreach($pp['categories'] as $cn){$cid=wp_create_category($cn);if($cid)$ids[]=(int)$cid;}if($ids)wp_set_post_categories($id,$ids);}
            if($pp['tags'])wp_set_post_tags($id,$pp['tags']);
        }
        $imported++;
    }
    echo json_encode(['ok'=>true,'imported'=>$imported,'message'=>$imported.' içerik aktarıldı, '.$dupes.' tanesi zaten vardı (atlandı), '.$bad.' tanesi aktarılamadı, '.$other.' desteklenmeyen öğe (ek dosya, menü, taslak çöp vb.) yok sayıldı.'.($errs?' Hata: '.implode(' | ',$errs):'')],JSON_UNESCAPED_UNICODE);
    exit;
}
if (in_array(($_POST['action'] ?? ''), ['component_list','component_remove','component_upload','component_activate'], true)) {
    $token=(string)($_POST['csrf']??'');if(empty($_SESSION['install_csrf'])||!hash_equals($_SESSION['install_csrf'],$token))respond('ERROR:0:Oturum doğrulanamadı.',403);
    $platform=strtolower((string)($_POST['platform']??''));$type=(string)($_POST['type']??'');
    $known=['grav'=>'Grav','wordpress'=>'WordPress','joomla'=>'Joomla','drupal'=>'Drupal','processwire'=>'ProcessWire','moodle'=>'Moodle','opencart'=>'OpenCart','phpbb'=>'phpBB','prestashop'=>'PrestaShop'];
    $installed=array_map('strtolower',detectInstalledPlatforms());if(!isset($known[$platform])||!in_array($platform,$installed,true))respond('ERROR:0:Platform kurulu olarak doğrulanamadı.',400);
    $map=['grav'=>['theme'=>'user/themes','plugin'=>'user/plugins'],'wordpress'=>['theme'=>'wp-content/themes','plugin'=>'wp-content/plugins'],'drupal'=>['theme'=>'web/themes/custom','plugin'=>'web/modules/custom'],'joomla'=>['theme'=>'templates','plugin'=>'plugins'],'processwire'=>['theme'=>'site/templates','plugin'=>'site/modules'],'moodle'=>['theme'=>'theme','plugin'=>'local'],'opencart'=>['theme'=>'catalog/view/theme','plugin'=>'extension'],'phpbb'=>['theme'=>'styles','plugin'=>'ext'],'prestashop'=>['theme'=>'themes','plugin'=>'modules']];
    if(!isset($map[$platform]))respond('ERROR:0:Bu platformun tema/eklenti klasör eşlemesi henüz etkinleştirilmedi; hiçbir dosya değiştirilmedi.',400);
    $root=realpath(TARGET_DIR);if($root===false)respond('ERROR:0:Yayın dizini bulunamadı.',500);
    if($platform==='wordpress'&&in_array($_POST['action'],['component_list','component_activate'],true)){
        rbarut33LoadWordPress($root);
        $rbRequest=['action'=>(string)$_POST['action'],'type'=>$type,'name'=>(string)($_POST['name']??''),'enabled'=>(string)($_POST['enabled']??'')];
        define('WP_USE_THEMES',false);ob_start();require_once $root.'/wp-load.php';require_once ABSPATH.'wp-admin/includes/plugin.php';ob_end_clean();
        if(!is_blog_installed())respond('ERROR:0:Önce WordPress kurulum ekranını tamamlayın.',400);
        if($rbRequest['action']==='component_activate'){
            $rbName=$rbRequest['name'];$rbOn=$rbRequest['enabled']==='true';
            if($rbRequest['type']==='theme'){
                if(!$rbOn)respond('ERROR:0:Etkin temayı kapatmak için önce başka bir tema seçin.',400);
                if(!wp_get_theme($rbName)->exists())respond('ERROR:0:Tema bulunamadı.',400);
                switch_theme($rbName);
            }else{
                $rbFile='';foreach(array_keys(get_plugins()) as $f){if($f===$rbName||dirname($f)===$rbName){$rbFile=$f;break;}}
                if($rbFile==='')respond('ERROR:0:Eklenti bulunamadı.',400);
                if($rbOn){$result=activate_plugin($rbFile);if(is_wp_error($result))respond('ERROR:0:'.$result->get_error_message(),400);}else deactivate_plugins($rbFile);
            }
            header('Content-Type: application/json; charset=utf-8');echo json_encode(['ok'=>true]);exit;
        }
    }
    if($_POST['action']==='component_list'){
        $scan=[
            'grav'=>['theme'=>[['user/themes',true,'Kullanıcı teması',false],['system/themes',false,'Grav varsayılanı',false]],'plugin'=>[['user/plugins',true,'Kullanıcı eklentisi',false],['system/plugins',false,'Grav varsayılanı',false]]],
            'wordpress'=>['theme'=>[['wp-content/themes',true,'Tema',false]],'plugin'=>[['wp-content/plugins',true,'Eklenti',false],['wp-content/mu-plugins',false,'Zorunlu eklenti',false]]],
            'drupal'=>['theme'=>[['web/themes/custom',true,'Özel tema',false],['web/themes/contrib',true,'Katkı teması',false],['web/core/themes',false,'Drupal çekirdeği',false]],'plugin'=>[['web/modules/custom',true,'Özel modül',false],['web/modules/contrib',true,'Katkı modülü',false],['web/core/modules',false,'Drupal çekirdeği',false]]],
            'joomla'=>['theme'=>[['templates',true,'Site şablonu',false],['administrator/templates',false,'Yönetim varsayılanı',false]],'plugin'=>[['plugins',true,'Eklenti',true]]],
            'processwire'=>['theme'=>[['site/templates',true,'Site teması',false]],'plugin'=>[['site/modules',true,'Site modülü',false],['wire/modules',false,'ProcessWire çekirdeği',true]]],
            'moodle'=>['theme'=>[['theme',true,'Tema',false]],'plugin'=>[['local',true,'Yerel eklenti',true],['mod',false,'Moodle yerleşik etkinlikleri',true],['blocks',false,'Moodle yerleşik blokları',true],['auth',false,'Moodle yerleşik kimlik doğrulama',true],['enrol',false,'Moodle yerleşik kayıt eklentileri',true],['filter',false,'Moodle yerleşik filtreleri',true],['report',false,'Moodle yerleşik raporları',true],['admin/tool',false,'Moodle yönetim araçları',true]]],
            'opencart'=>['theme'=>[['catalog/view/theme',true,'Tema',false]],'plugin'=>[['extension',true,'Eklenti',true]]],
            'phpbb'=>['theme'=>[['styles',true,'Stil',false]],'plugin'=>[['ext',true,'Eklenti',true]]],
            'prestashop'=>['theme'=>[['themes',true,'Tema',false]],'plugin'=>[['modules',true,'Modül',false]]]
        ];
        $out=['themes'=>[],'plugins'=>[]];$seen=['themes'=>[],'plugins'=>[]];
        foreach(['theme'=>'themes','plugin'=>'plugins'] as $kind=>$plural){
            foreach($scan[$platform][$kind] as [$relativePath,$canRemove,$label,$nested]){
                $basePath=$root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$relativePath);
                if(!is_dir($basePath)||is_link($basePath))continue;
                foreach(scandir($basePath)?:[] as $entry){
                    if($entry==='.'||$entry==='..')continue;
                    if($platform==='wordpress'&&$kind==='plugin'&&is_file($basePath.DIRECTORY_SEPARATOR.$entry)&&!is_link($basePath.DIRECTORY_SEPARATOR.$entry)&&strtolower(pathinfo($entry,PATHINFO_EXTENSION))==='php'){$fileHead=(string)@file_get_contents($basePath.DIRECTORY_SEPARATOR.$entry,false,null,0,8192);if(preg_match('/Plugin Name\\s*:/i',$fileHead)){$relativeName=$relativePath.'/'.$entry;$key=strtolower($relativeName);if(!isset($seen[$plural][$key])){$seen[$plural][$key]=true;$out[$plural][]=['name'=>$relativeName,'label'=>$entry,'kind'=>'Dosya tabanlı eklenti','removable'=>false];}}continue;}
                    $entryPath=$basePath.DIRECTORY_SEPARATOR.$entry;
                    if(!is_dir($entryPath)||is_link($entryPath))continue;
                    if($nested){
                        foreach(scandir($entryPath)?:[] as $child){
                            if($child==='.'||$child==='..')continue;
                            $childPath=$entryPath.DIRECTORY_SEPARATOR.$child;
                            if(!is_dir($childPath)||is_link($childPath))continue;
                            $relativeName=$relativePath.'/'.$entry.'/'.$child;$key=strtolower($relativeName);
                            if(isset($seen[$plural][$key]))continue;$seen[$plural][$key]=true;
                            $out[$plural][]=['name'=>$relativeName,'label'=>$entry.'/'.$child,'kind'=>$label,'removable'=>$canRemove];
                        }
                        continue;
                    }
                    $relativeName=$relativePath.'/'.$entry;$key=strtolower($relativeName);
                    if(isset($seen[$plural][$key]))continue;$seen[$plural][$key]=true;
                    $default=$platform==='wordpress'&&$kind==='theme'&&preg_match('/^twenty/i',$entry);if($platform==='moodle'&&$kind==='theme'&&in_array(strtolower($entry),['boost','classic'],true))$default=true;
                    if($platform==='joomla'&&$kind==='theme'&&in_array(strtolower($entry),['atum','cassiopeia'],true))$default=true;
                    if($platform==='phpbb'&&$kind==='theme'&&strtolower($entry)==='prosilver')$default=true;
                    if($platform==='prestashop'&&$kind==='theme'&&strtolower($entry)==='classic')$default=true;
                    $out[$plural][]=['name'=>$relativeName,'label'=>$entry,'kind'=>$default?'Varsayılan':$label,'removable'=>$canRemove&&!$default];
                }
            }
        }
        if($platform==='grav'){
            $systemConfig=$root.DIRECTORY_SEPARATOR.'user'.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'system.yaml';
            $systemYaml=is_file($systemConfig)?(string)@file_get_contents($systemConfig):'';
            $activeTheme='';$configLines=preg_split('/\\r\\n|\\n|\\r/',$systemYaml);$inPages=false;$pagesIndent=0;
            foreach($configLines as $configLine){
                if(!$inPages&&preg_match('/^(\\s*)pages\\s*:/',$configLine,$pm)){$inPages=true;$pagesIndent=strlen($pm[1]);continue;}
                if(!$inPages)continue;
                if(trim($configLine)===''||preg_match('/^\\s*#/',$configLine))continue;
                preg_match('/^(\\s*)/',$configLine,$im);$indent=strlen($im[1]);
                if($indent<=$pagesIndent)break;
                if(preg_match('/^\\s+theme\\s*:\\s*([A-Za-z0-9_-]+)/',$configLine,$tm)){$activeTheme=$tm[1];break;}
            }
            foreach($out['themes'] as &$item){$item['active']=($item['name']==='user/themes/'.$activeTheme);$item['activatable']=str_starts_with($item['name'],'user/themes/');}unset($item);
            foreach($out['plugins'] as &$item){
                $pluginName=substr($item['name'],strlen('user/plugins/'));
                $cfg=$root.DIRECTORY_SEPARATOR.'user'.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'plugins'.DIRECTORY_SEPARATOR.$pluginName.'.yaml';
                $cfgText=is_file($cfg)?(string)@file_get_contents($cfg):'';
                $item['active']=preg_match('/^enabled\\s*:\\s*(?:true|1|yes)\\s*$/mi',$cfgText)===1;
                $item['activatable']=str_starts_with($item['name'],'user/plugins/');
            }unset($item);
        }elseif($platform==='wordpress'){
            $rbActive=array_map(static fn($f)=>dirname($f)==='.'?$f:dirname($f),(array)get_option('active_plugins',[]));
            foreach($out['themes'] as &$item){$item['active']=basename($item['name'])===get_option('stylesheet');$item['activatable']=true;}unset($item);
            foreach($out['plugins'] as &$item){$item['active']=in_array(basename($item['name']),$rbActive,true);$item['activatable']=!str_starts_with($item['name'],'wp-content/mu-plugins/');}unset($item);
        }else{
            foreach($out['themes'] as &$item){$item['active']=false;$item['activatable']=false;}unset($item);
            foreach($out['plugins'] as &$item){$item['active']=false;$item['activatable']=false;}unset($item);
        }
        header('Content-Type: application/json; charset=utf-8');echo json_encode(['ok'=>true,'activation_supported'=>in_array($platform,['grav','wordpress'],true)]+$out,JSON_UNESCAPED_UNICODE);exit;
    }
    if($_POST['action']==='component_activate'){
        if($platform!=='grav')respond('ERROR:0:Bu platform için güvenli etkinleştirme yöntemi henüz tanımlanmadı; hiçbir ayar değiştirilmedi.',400);
        if(!in_array($type,['theme','plugin'],true))respond('ERROR:0:Bileşen türü geçersiz.',400);
        $name=(string)($_POST['name']??'');$enabled=filter_var($_POST['enabled']??null,FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE);
        if($enabled===null||!preg_match('/^[A-Za-z0-9_-]{1,80}$/',$name))respond('ERROR:0:Bileşen seçimi geçersiz.',400);
        if($type==='theme'){
            $themeDir=$root.DIRECTORY_SEPARATOR.'user'.DIRECTORY_SEPARATOR.'themes'.DIRECTORY_SEPARATOR.$name;
            if(!is_dir($themeDir)||is_link($themeDir))respond('ERROR:0:Yalnızca user/themes altındaki kurulu temalar etkinleştirilebilir.',400);
            if(!$enabled)respond('ERROR:0:Etkin temayı kapatmak için önce başka bir tema seçin.',400);
            rbarut33GravSetTheme($root.DIRECTORY_SEPARATOR.'user'.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'system.yaml',$name);
            $themeConfig='user/config/themes/'.$name.'.yaml';
            rbarut33GravWrite($themeConfig,"enabled: true\n");
        }else{
            $pluginDir=$root.DIRECTORY_SEPARATOR.'user'.DIRECTORY_SEPARATOR.'plugins'.DIRECTORY_SEPARATOR.$name;
            if(!is_dir($pluginDir)||is_link($pluginDir))respond('ERROR:0:Yalnızca user/plugins altındaki kurulu eklentiler etkinleştirilebilir.',400);
            $config='user/config/plugins/'.$name.'.yaml';
            $yaml=is_file($root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$config))?(string)@file_get_contents($root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$config)):'';
            if(preg_match('/^enabled\\s*:/mi',$yaml))$yaml=preg_replace('/^enabled\\s*:\\s*.*$/mi','enabled: '.($enabled?'true':'false'),$yaml,1)??$yaml;
            else $yaml="enabled: ".($enabled?'true':'false')."\n".$yaml;
            rbarut33GravWrite($config,$yaml);
        }
        header('Content-Type: application/json; charset=utf-8');echo json_encode(['ok'=>true,'message'=>($enabled?'Etkinleştirildi: ':'Devre dışı bırakıldı: ').$name],JSON_UNESCAPED_UNICODE);exit;
    }
    if(!in_array($type,['theme','plugin'],true))respond('ERROR:0:Bileşen türü geçersiz.',400);
    $relative=$map[$platform][$type];$base=$root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$relative);
    if(!is_dir($base)&&!@mkdir($base,0755,true))respond('ERROR:0:Hedef klasör oluşturulamadı.',500);$baseReal=realpath($base);
    if($baseReal===false||!str_starts_with($baseReal,$root.DIRECTORY_SEPARATOR))respond('ERROR:0:Hedef klasör güvenli değil.',403);
    if($_POST['action']==='component_remove'){$name=(string)($_POST['name']??'');if(!preg_match('#^[A-Za-z0-9._-]{1,100}(?:/[A-Za-z0-9._-]{1,100}){0,2}$#',$name))respond('ERROR:0:Bileşen adı geçersiz.',400);$target=$root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$name);$real=realpath($target);$allowed=false;$allowedPaths=['grav'=>['user/themes','user/plugins'],'wordpress'=>['wp-content/themes','wp-content/plugins'],'drupal'=>['web/themes/custom','web/themes/contrib','web/modules/custom','web/modules/contrib'],'joomla'=>['templates','plugins'],'processwire'=>['site/templates','site/modules'],'moodle'=>['theme','local'],'opencart'=>['catalog/view/theme','extension'],'phpbb'=>['styles','ext'],'prestashop'=>['themes','modules']];foreach($allowedPaths[$platform] as $allowedPath){$prefix=$root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$allowedPath).DIRECTORY_SEPARATOR;if(str_starts_with($target,$prefix)){$allowed=true;break;}}if(!$allowed||$real===false||!is_dir($real)||is_link($target)||!str_starts_with($real,$root.DIRECTORY_SEPARATOR))respond('ERROR:0:Bileşen bulunamadı veya güvenli değil.',404);$rel=str_replace('\\','/',substr($real,strlen($root)+1));if(preg_match('#^(?:system/|web/core/|wire/|wp-content/mu-plugins/|administrator/templates/|mod/|blocks/|auth/|enrol/|filter/|report/|admin/tool/)#',$rel)||preg_match('#^wp-content/themes/twenty#i',$rel)||preg_match('#^templates/(?:atum|cassiopeia)(?:/|$)#i',$rel)||preg_match('#^styles/prosilver(?:/|$)#i',$rel)||preg_match('#^themes/classic(?:/|$)#i',$rel)||preg_match('#^theme/(?:boost|classic)(?:/|$)#i',$rel))respond('ERROR:0:Varsayılan veya çekirdek bileşenler bu ekrandan kaldırılamaz.',403);removeTree($real);if(is_dir($real))respond('ERROR:0:Bileşen klasörü kaldırılamadı.',500);header('Content-Type: application/json; charset=utf-8');echo json_encode(['ok'=>true],JSON_UNESCAPED_UNICODE);exit;}
    $tmp='';$original='';if(isset($_FILES['component_file'])&&($_FILES['component_file']['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_OK){$tmp=(string)$_FILES['component_file']['tmp_name'];$original=basename((string)$_FILES['component_file']['name']);if(!is_uploaded_file($tmp)||strtolower(pathinfo($original,PATHINFO_EXTENSION))!=='zip')respond('ERROR:0:Geçerli ZIP dosyası seçin.',400);}
    elseif(trim((string)($_POST['component_url']??''))!==''){try{$url=trim((string)$_POST['component_url']);$repo=repositoryArchiveFromUrl($url);if($repo)$url=$repo['url'];validatePublicArchiveUrl($url);$tmp=tempnam(sys_get_temp_dir(),'rbarut33-comp-');$fp=fopen($tmp,'wb');$ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_FILE=>$fp,CURLOPT_FOLLOWLOCATION=>true,CURLOPT_MAXREDIRS=>5,CURLOPT_CONNECTTIMEOUT=>20,CURLOPT_TIMEOUT=>180,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_REDIR_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_USERAGENT=>'RBarut33AK/1.0']);$ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);curl_close($ch);fclose($fp);if(!$ok||$status<200||$status>=300)throw new RuntimeException('ZIP indirilemedi (HTTP '.$status.'). '.$err);$original=basename((string)(parse_url($url,PHP_URL_PATH)?:'package.zip'));}catch(Throwable $e){if($tmp!=='')@unlink($tmp);respond('ERROR:0:URL paketi alınamadı: '.$e->getMessage(),400);}}
    else respond('ERROR:0:Özel ZIP seçin veya URL bağlantısı girin.',400);
    if($tmp===''||!is_file($tmp)||filesize($tmp)>MAX_ARCHIVE_BYTES){if($tmp!=='')@unlink($tmp);respond('ERROR:0:ZIP bulunamadı veya 1 GiB sınırını aşıyor.',400);}
    $zip=new ZipArchive();$opened=$zip->open($tmp,ZipArchive::CHECKCONS);if($opened!==true||$zip->numFiles<1){if($opened===true)$zip->close();@unlink($tmp);respond('ERROR:0:Geçerli ZIP arşivi değil.',400);}
    $entries=[];for($i=0;$i<$zip->numFiles;$i++){$n=str_replace('\\','/',(string)$zip->getNameIndex($i));if($n===''||str_contains($n,"\0")||str_starts_with($n,'/')||preg_match('/^[A-Za-z]:/',$n)||in_array('..',explode('/',$n),true)){$zip->close();@unlink($tmp);respond('ERROR:0:ZIP içinde güvenli olmayan yol var.',400);}$entries[]=$n;}
    $prefix=$relative.'/';$candidate=null;foreach($entries as $n){$pos=strpos($n,$prefix);if($pos!==false){$tail=substr($n,$pos+strlen($prefix));$parts=explode('/',$tail);if(count($parts)>1&&$parts[0]!=='')$candidate=$parts[0];}}
    if($candidate===null){$roots=[];foreach($entries as $n){$parts=explode('/',$n);if(count($parts)>1)$roots[$parts[0]]=true;}if(count($roots)===1)$candidate=(string)array_key_first($roots);}
    if($candidate===null||!preg_match('/^[A-Za-z0-9._-]{1,100}$/',$candidate)){$zip->close();@unlink($tmp);respond('ERROR:0:Paketin bileşen klasörü belirlenemedi.',400);}
    $zip->close();$stage=sys_get_temp_dir().DIRECTORY_SEPARATOR.'rbarut33-stage-'.bin2hex(random_bytes(8));if(!@mkdir($stage,0700)){@unlink($tmp);respond('ERROR:0:Geçici klasör oluşturulamadı.',500);}$zip=new ZipArchive();$zip->open($tmp);$ok=$zip->extractTo($stage);$zip->close();@unlink($tmp);if(!$ok){removeTree($stage);respond('ERROR:0:ZIP açılamadı.',400);}
    $source=$stage.DIRECTORY_SEPARATOR.$candidate;if(!is_dir($source)){$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($stage,FilesystemIterator::SKIP_DOTS));foreach($it as $f){if($f->isDir()&&$f->getFilename()===$candidate){$source=$f->getPathname();break;}}}
    if(!is_dir($source)){removeTree($stage);respond('ERROR:0:Paket klasörü bulunamadı.',400);}if($platform==='grav'&&preg_match('/^grav-(?:plugin|theme)-(.+?)(?:-(?:develop|master|main|v?\d+(?:\.\d+)+(?:-[A-Za-z0-9.]+)?))?$/',$candidate,$gm))$candidate=$gm[1];$valid=false;$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source,FilesystemIterator::SKIP_DOTS));foreach($it as $f){if(!$f->isFile())continue;$rel=str_replace('\\\\','/',substr($f->getPathname(),strlen($source)+1));$baseName=strtolower(basename($rel));$ext=strtolower(pathinfo($rel,PATHINFO_EXTENSION));$head=(string)@file_get_contents($f->getPathname(),false,null,0,8192);if($platform==='grav'&&$type==='theme'&&$baseName==='blueprints.yaml')$valid=true;if($platform==='grav'&&$type==='plugin'&&$ext==='php')$valid=true;if($platform==='wordpress'&&$type==='theme'&&$baseName==='style.css')$valid=true;if($platform==='wordpress'&&$type==='plugin'&&$ext==='php'&&preg_match('/Plugin Name\\s*:/i',$head))$valid=true;if($platform==='drupal'&&$type==='theme'&&$ext==='yml'&&str_ends_with($rel,'.info.yml'))$valid=true;if($platform==='drupal'&&$type==='plugin'&&$ext==='yml'&&str_ends_with($rel,'.info.yml'))$valid=true;if($platform==='joomla'&&$type==='theme'&&$baseName==='templatedetails.xml')$valid=true;if($platform==='joomla'&&$type==='plugin'&&$ext==='xml'&&str_contains(strtolower($head),'<extension'))$valid=true;if($platform==='processwire'&&$type==='theme'&&($baseName==='config.php'||$baseName==='init.php'))$valid=true;if($platform==='processwire'&&$type==='plugin'&&$ext==='php'&&preg_match('/(class\\s+.*Module|\\*\\s*title\\s*=)/i',$head))$valid=true;if($platform==='moodle'&&$type==='theme'&&$baseName==='config.php')$valid=true;if($platform==='moodle'&&$type==='plugin'&&($baseName==='version.php'||$baseName==='lib.php'))$valid=true;if($platform==='opencart'&&$type==='theme'&&($ext==='twig'||$baseName==='theme.php'))$valid=true;if($platform==='opencart'&&$type==='plugin'&&($baseName==='install.json'||$baseName==='composer.json'||$ext==='php'))$valid=true;if($platform==='phpbb'&&$type==='theme'&&($baseName==='style.cfg'||$baseName==='stylesheet.css'))$valid=true;if($platform==='phpbb'&&$type==='plugin'&&$baseName==='composer.json')$valid=true;if($platform==='prestashop'&&$type==='theme'&&($baseName==='theme.yml'||$baseName==='config.xml'))$valid=true;if($platform==='prestashop'&&$type==='plugin'&&$ext==='php'&&preg_match('/class\\s+[A-Za-z0-9_]+\\s+extends\\s+Module/i',$head))$valid=true;}if(!$valid){removeTree($stage);respond('ERROR:0:ZIP içeriği seçilen platform ve bileşen türüyle eşleşmiyor. Platformun tema/eklenti dosya yapısı doğrulanamadı.',400);}$dest=$base.DIRECTORY_SEPARATOR.$candidate;if(!is_dir($dest)&&!@mkdir($dest,0755,true)){removeTree($stage);respond('ERROR:0:Hedef oluşturulamadı.',500);}
    $copiedFiles=0;$copy=function($from,$to)use(&$copy,&$copiedFiles){foreach(scandir($from)?:[] as $f){if($f==='.'||$f==='..')continue;$a=$from.DIRECTORY_SEPARATOR.$f;$b=$to.DIRECTORY_SEPARATOR.$f;if(is_link($a))throw new RuntimeException('Paket içinde sembolik bağlantı bulundu: '.$f);if(is_dir($a)){if(file_exists($b)&&!is_dir($b))throw new RuntimeException('Hedefte klasör yerine dosya bulundu: '.$f);if(!is_dir($b)&&!@mkdir($b,0755,true))throw new RuntimeException('Klasör oluşturulamadı: '.$f);$copy($a,$b);}elseif(is_file($a)){if(is_link($b))throw new RuntimeException('Hedefte güvenli olmayan bağlantı bulundu: '.$f);if(is_dir($b)||!@copy($a,$b))throw new RuntimeException('Bileşen dosyası hedefe yazılamadı: '.$f);$copiedFiles++;}}};try{$copy($source,$dest);}catch(Throwable $e){removeTree($stage);respond('ERROR:0:Bileşen dosyaları hedefe yüklenemedi: '.$e->getMessage(),500);}removeTree($stage);if($copiedFiles<1)respond('ERROR:0:Paket içinde hedefe aktarılabilir dosya bulunamadı.',400);header('Content-Type: application/json; charset=utf-8');echo json_encode(['ok'=>true,'message'=>$candidate.' yüklendi. '.$copiedFiles.' dosya hedef klasöre aktarıldı ve diğer bileşenler korundu.'],JSON_UNESCAPED_UNICODE);exit;
}

if (($_POST['action'] ?? '') === 'preflight') {
    $requestedPlatform=strtolower((string)($_POST['selected_platform']??''));
    if(!in_array($requestedPlatform,['custom','drupal','grav','joomla','moodle','opencart','phpbb','prestashop','processwire','wordpress'],true))respond('ERROR:0:Önce geçerli bir platform seçin.',400);
    if($requestedPlatform==='custom'&&!is_array($_SESSION['package_source']??null))respond('ERROR:0:ZIP bağlantısı veya Özel ZIP kaynağı seçilmedi.',400);
    $_SESSION['selected_platform']=$requestedPlatform;
    $preflightCsrf = (string)($_POST['csrf'] ?? '');
    if (empty($_SESSION['install_csrf']) || !hash_equals($_SESSION['install_csrf'], $preflightCsrf)) respond('ERROR:0:Oturum doğrulanamadı.', 403);
    $installed=detectInstalledPlatforms();
    $partial=detectPartialInstallations();
    $preflight=runPreflight();
    if($installed){$preflight['checks'][]=['Mevcut platform kontrolü',false,implode(', ',$installed).' dosyaları bulundu. Önce Kaldırmak işlemini kullanın.'];$preflight['ok']=false;}
    else{$preflight['checks'][]=['Mevcut platform kontrolü',true,'Kurulu platform tespit edilmedi.'];}
    $_SESSION['recovery_required']=false;
    if ($preflight['ok'] && $requestedPlatform === 'drupal') {
        try {
            $_SESSION['install_key'] = loadOrCreateDrupalAccessKey();
        } catch (Throwable $error) {
            $preflight['ok'] = false;
            $preflight['checks'][] = ['Drupal doğrulama dosyası', false, $error->getMessage()];
            unset($_SESSION['install_key']);
        }
    } else {
        unset($_SESSION['install_key']);
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>$preflight['ok'],'checks'=>$preflight['checks'],'installed_platforms'=>$installed,'partial_installations'=>$partial,'install_key'=>$requestedPlatform==='drupal'?($_SESSION['install_key']??''):'','recovery_required'=>false],JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_POST['action'] ?? '') === 'cleanup_preview') {
    $cleanupCsrf=(string)($_POST['csrf']??'');
    if(empty($_SESSION['install_csrf'])||!hash_equals($_SESSION['install_csrf'],$cleanupCsrf))respond('ERROR:0:Oturum doğrulanamadı. Sayfayı yenileyip tekrar deneyin.',403);
    $root=realpath(TARGET_DIR);
    $documentRoot=realpath((string)($_SERVER['DOCUMENT_ROOT']??''));
    if($root===false||$documentRoot===false||rtrim($root,DIRECTORY_SEPARATOR)!==rtrim($documentRoot,DIRECTORY_SEPARATOR))respond('ERROR:0:Güvenlik doğrulaması başarısız. Yalnızca yayın dizini taranabilir.',403);
    $protectedPaths=array_values(array_filter([realpath(__FILE__),defined('RBAK_PREVIEW_WRAPPER')?realpath((string)constant('RBAK_PREVIEW_WRAPPER')):false]));
    $items=[];
    $walk=static function(string $path,string $relative) use (&$walk,&$items,$protectedPaths): void {
        $real=realpath($path);
        if($real!==false&&in_array($real,$protectedPaths,true))return;
        if(is_dir($path)&&!is_link($path)){
            $items[]=['path'=>$relative,'type'=>'directory','size'=>0];
            foreach(scandir($path)?:[] as $child){
                if($child==='.'||$child==='..')continue;
                $walk($path.DIRECTORY_SEPARATOR.$child,$relative.'/'.$child);
            }
            return;
        }
        $items[]=['path'=>$relative,'type'=>is_link($path)?'link':'file','size'=>is_file($path)?(int)filesize($path):0];
    };
    foreach(scandir(TARGET_DIR)?:[] as $item){
        if($item==='.'||$item==='..')continue;
        $path=TARGET_DIR.DIRECTORY_SEPARATOR.$item;
        if(($real=realpath($path))!==false&&in_array($real,$protectedPaths,true))continue;
        $walk($path,$item);
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>true,'items'=>$items,'count'=>count($items),'installer'=>'rbarut33ak.php'],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (($_POST['action'] ?? '') === 'cleanup_execute') {
    $cleanupCsrf=(string)($_POST['csrf']??'');
    if(empty($_SESSION['install_csrf'])||!hash_equals($_SESSION['install_csrf'],$cleanupCsrf))respond('ERROR:0:Oturum doğrulanamadı. Sayfayı yenileyip tekrar deneyin.',403);
    if(($_POST['confirm_cleanup']??'')!=='yes')respond('ERROR:0:Temizleme işlemi onaylanmadı.',400);
    $root=realpath(TARGET_DIR);
    $documentRoot=realpath((string)($_SERVER['DOCUMENT_ROOT']??''));
    if($root===false||$documentRoot===false||rtrim($root,DIRECTORY_SEPARATOR)!==rtrim($documentRoot,DIRECTORY_SEPARATOR))respond('ERROR:0:Güvenlik doğrulaması başarısız. Yalnızca yayın dizini temizlenebilir.',403);
    if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
    $protectedPaths=array_values(array_filter([realpath(__FILE__),defined('RBAK_PREVIEW_WRAPPER')?realpath((string)constant('RBAK_PREVIEW_WRAPPER')):false]));
    @set_time_limit(0);@ignore_user_abort(true);
    // Parçalı temizlik: her istek en fazla ~8 sn çalışır, tarayıcı ilerlemeyi görür ve kalan işi yeni istekle sürdürür.
    $deadline=microtime(true)+8;$removed=0;$failed=[];$timedOut=false;
    // Dönüş: 1 silindi, 0 korundu, -1 silinemedi
    $purge=static function(string $path) use (&$purge,&$removed,&$failed,&$timedOut,$deadline,$protectedPaths): int {
        if($timedOut)return 0;
        $real=realpath($path);
        if($real!==false&&in_array($real,$protectedPaths,true))return 0;
        if(is_dir($path)&&!is_link($path)){
            $state=1;
            foreach(scandir($path)?:[] as $child){
                if($child==='.'||$child==='..')continue;
                if(microtime(true)>$deadline){$timedOut=true;return 0;}
                $r=$purge($path.DIRECTORY_SEPARATOR.$child);
                if($r!==1&&$state===1)$state=$r;
                elseif($r===-1)$state=-1;
            }
            if($timedOut||$state!==1)return $state;
            $ok=@rmdir($path);
            if(!$ok){@chmod($path,0755);$ok=@rmdir($path);}
        }else{
            $ok=@unlink($path);
            if(!$ok){@chmod($path,0644);$ok=@unlink($path);}
        }
        if($ok||(!file_exists($path)&&!is_link($path))){$removed++;return 1;}
        $failed[]=str_replace(TARGET_DIR.DIRECTORY_SEPARATOR,'',$path);
        return -1;
    };
    foreach(scandir(TARGET_DIR)?:[] as $item){
        if($item==='.'||$item==='..')continue;
        if($timedOut)break;
        if(microtime(true)>$deadline){$timedOut=true;break;}
        $purge(TARGET_DIR.DIRECTORY_SEPARATOR.$item);
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>true,'done'=>!$timedOut,'removed'=>$removed,'failedCount'=>count($failed),'failed'=>array_slice($failed,0,5)],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (($_POST['action'] ?? '') === 'set_package_source') {
    $sourceCsrf=(string)($_POST['csrf']??'');
    if(empty($_SESSION['install_csrf'])||!hash_equals($_SESSION['install_csrf'],$sourceCsrf))respond('ERROR:0:Oturum doğrulanamadı.',403);
    if(!empty($_SESSION['package_source']))respond('ERROR:0:Önce seçili paketi kaldırın. Aynı anda yalnızca bir kaynak kullanılabilir.',409);
    $sourceType=(string)($_POST['package_source_type']??'');
    if($sourceType==='url'){
        $url=trim((string)($_POST['package_source_url']??''));
        try{
            $repository=repositoryArchiveFromUrl($url);
            $sourceKind=$repository!==null?'repo':'urlzip';
            $archiveUrl=$repository['url']??$url;
            validatePublicArchiveUrl($archiveUrl);
            $probe=checkArchiveSourceBeforeDownload($archiveUrl);
            validatePublicArchiveUrl($archiveUrl);
            $_SESSION['package_source']=[
                'type'=>'url',
                'url'=>$archiveUrl,
                'original_url'=>$url,
                'source_kind'=>$sourceKind,
                'repository'=>$repository['repository']??'',
                'branch'=>$repository['branch']??'',
                'selected_at'=>time()
            ];
            $sourceLabel='ZIP bağlantısı';
            $detail=$sourceKind==='repo'
                ? 'ZIP bağlantısı çözümlendi · '.$repository['repository'].' · '.$repository['branch'].' dalı'
                : 'Doğrudan ZIP bağlantısı doğrulandı';
            respond('SUCCESS:100:'.$sourceLabel.' · '.$detail.' · HTTP '.$probe['http'].($probe['length']>0?' · '.number_format($probe['length']).' bayt':'').' · Seçimi kaldırmak için bağlantı alanına dokunun.');
        }catch(Throwable $e){respond('ERROR:0:Kaynak doğrulanamadı: '.$e->getMessage(),400);}
    }
    if($sourceType==='upload'){
        if(!isset($_FILES['package_source_file'])||!is_array($_FILES['package_source_file']))respond('ERROR:0:Önce bir ZIP dosyası seçin.',400);
        $file=$_FILES['package_source_file'];
        if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK)respond('ERROR:0:Dosya yüklenemedi. PHP upload_max_filesize ve post_max_size sınırlarını kontrol edin. Kod: '.(int)$file['error'],400);
        $size=(int)($file['size']??0);
        if($size<1000||$size>MAX_ARCHIVE_BYTES||!is_uploaded_file((string)($file['tmp_name']??'')))respond('ERROR:0:Dosya boyutu geçersiz veya yükleme doğrulanamadı. ZIP üst sınırı 1 GiB.',400);
        $original=basename((string)($file['name']??'paket.zip'));
        if(strtolower(pathinfo($original,PATHINFO_EXTENSION))!=='zip')respond('ERROR:0:Yalnızca .zip uzantılı paketler kabul edilir.',400);
        $tempDir=realpath(sys_get_temp_dir());
        if($tempDir===false||!is_writable($tempDir))respond('ERROR:0:Sunucunun geçici dosya dizinine yazılamıyor.',500);
        $stored=$tempDir.DIRECTORY_SEPARATOR.'rbarut33-upload-'.bin2hex(random_bytes(12)).'.zip';
        if(!move_uploaded_file((string)$file['tmp_name'],$stored))respond('ERROR:0:Özel ZIP geçici alana kaydedilemedi.',500);
        $zip=new ZipArchive();
        $opened=$zip->open($stored,ZipArchive::CHECKCONS);
        if($opened!==true||$zip->numFiles<1){if($opened===true)$zip->close();@unlink($stored);respond('ERROR:0:Yüklenen dosya geçerli veya boş olmayan bir ZIP arşivi değil.',400);}
        for($i=0;$i<$zip->numFiles;$i++){
            $entry=$zip->getNameIndex($i);
            if(!is_string($entry)||$entry===''||str_contains($entry,"\0")||str_starts_with(str_replace('\\','/',$entry),'/')||preg_match('/^[A-Za-z]:/',str_replace('\\','/',$entry))||in_array('..',explode('/',str_replace('\\','/',$entry)),true)||!verifyZipEntryCrc($zip,$i)){
                $zip->close();@unlink($stored);respond('ERROR:0:ZIP içinde güvenli olmayan yol veya bozuk dosya bulundu: '.(is_string($entry)?$entry:'bilinmeyen öğe'),400);
            }
        }
        $entries=$zip->numFiles;$zip->close();
        $_SESSION['package_source']=['type'=>'upload','source_kind'=>'customzip','path'=>$stored,'name'=>$original,'size'=>$size,'entries'=>$entries,'selected_at'=>time()];
        respond('SUCCESS:100:Özel ZIP · '.$original.' doğrulandı ('.number_format($size).' bayt, '.$entries.' arşiv öğesi). Seçimi kaldırmak için bu alana dokunun.');
    }
    respond('ERROR:0:Geçersiz kaynak türü.',400);
}

if (($_POST['action'] ?? '') === 'remove_package_source') {
    $sourceCsrf=(string)($_POST['csrf']??'');
    if(empty($_SESSION['install_csrf'])||!hash_equals($_SESSION['install_csrf'],$sourceCsrf))respond('ERROR:0:Oturum doğrulanamadı.',403);
    $source=$_SESSION['package_source']??null;
    if(is_array($source)&&($source['type']??'')==='upload'&&isset($source['path'])){
        $tempDir=realpath(sys_get_temp_dir());$path=(string)$source['path'];
        if($tempDir!==false&&str_starts_with($path,$tempDir.DIRECTORY_SEPARATOR.'rbarut33-upload-')&&is_file($path)&&!is_link($path))@unlink($path);
    }
    unset($_SESSION['package_source']);
    respond('SUCCESS:100:Seçili kaynak kaldırıldı. Artık başka bir bağlantı veya ZIP dosyası seçebilirsiniz.');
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
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    echo "REMOVE:0:Temizlenecek dosya ve klasörler taranıyor.\n";
    @ob_flush(); flush();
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
    $protectedPaths=array_values(array_filter([realpath(__FILE__),defined('RBAK_PREVIEW_WRAPPER')?realpath((string)constant('RBAK_PREVIEW_WRAPPER')):false]));
    foreach (scandir(TARGET_DIR) ?: [] as $item) {
        if ($item === '.' || $item === '..') continue;
        $itemPath = TARGET_DIR . DIRECTORY_SEPARATOR . $item;
        // Kurulum aracı kendisini silmez; böylece boş dizinde tekrar çalıştırılabilir.
        if (($real = realpath($itemPath)) !== false && in_array($real, $protectedPaths, true)) continue;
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
$selectedPlatform=strtolower((string)($_SESSION['selected_platform']??$_POST['selected_platform']??''));
$packageSource=$_SESSION['package_source']??null;
if($packageSource!==null&&!is_array($packageSource))respond('ERROR:0:Seçili paket kaynağı oturumda geçersiz.',400);
if(!in_array($selectedPlatform,['custom','drupal','grav','joomla','moodle','opencart','phpbb','prestashop','processwire','wordpress'],true))respond('ERROR:0:Geçersiz platform seçimi.',400);
if($selectedPlatform==='custom'&&$packageSource===null)respond('ERROR:0:Özel ZIP veya ZIP bağlantısı kaynağı seçilmedi. Kaynağı yeniden seçin.',400);
$installKey = (string)($_SESSION['install_key'] ?? '');
if ($selectedPlatform === 'drupal') {
    if ($installKey === '' || !preg_match('/^[a-f0-9]{64}$/', $installKey)) respond('ERROR:0:Drupal erişim anahtarı oturumda bulunamadı. Ön kontrolleri yeniden çalıştırın.', 403);
    $verifiedKey=trim((string)($_POST['verify_key']??''));
    if($verifiedKey===''||!hash_equals($installKey,$verifiedKey))respond('ERROR:0:Drupal erişim anahtarı doğrulanamadı. Kopyaladığınız kodu doğrulama alanına yapıştırın.',403);
} else {
    unset($_SESSION['install_key']);
    $installKey='';
}
if (!empty($_SESSION['recovery_required'])) {
    $ownerCode = readOwnerRecoveryCode();
    $submittedRecoveryCode = trim((string)($_POST['recovery_code'] ?? ''));
    if ($ownerCode === '' || $submittedRecoveryCode === '' || !hash_equals($ownerCode, $submittedRecoveryCode)) {
        respond('ERROR:0:Site sahipliği doğrulanamadı. rbarut33-recovery.php dosyasındaki kurtarma kodunu kontrol edin.', 403);
    }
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
$sourceTypeLabel=is_array($packageSource)&&($packageSource['type']??'')==='url'?'ZIP bağlantısı':'Özel ZIP';
$platform=$PLATFORMS[$selectedPlatform]??['label'=>$sourceTypeLabel,'archive'=>''];
unset($_SESSION['install_key']);
unset($_SESSION['repair_mode']);
unset($_SESSION['recovery_required']);
unset($_SESSION['recovery_file_ready']);

if (PHP_VERSION_ID < 80300) respond('ERROR:0:Bu kurulum aracı için PHP 8.3 veya üzeri gereklidir.', 500);
if (!extension_loaded('curl')) respond('ERROR:0:Sunucuda PHP cURL uzantısı etkin değil.', 500);
if (!function_exists('json_decode')) respond('ERROR:0:Sunucuda JSON desteği etkin değil.', 500);
if (!is_writable(TARGET_DIR)) respond('ERROR:0:Kurulum dizinine yazma izni yok.', 500);
$githubSourceManifest = [];
$githubSource = $packageSource===null ? githubSourceConfig($selectedPlatform) : null;
if(is_array($packageSource)&&($packageSource['type']??'')==='url'){
    $platform['archive']=(string)($packageSource['url']??'');
    try{validatePublicArchiveUrl($platform['archive']);}catch(Throwable $e){respond('ERROR:0:Seçili bağlantı artık geçerli değil: '.$e->getMessage(),400);}
}
if(is_array($packageSource)&&($packageSource['type']??'')==='upload'){
    $uploadedSourcePath=(string)($packageSource['path']??'');
    $tempRoot=realpath(sys_get_temp_dir());
    if($tempRoot===false||!str_starts_with($uploadedSourcePath,$tempRoot.DIRECTORY_SEPARATOR.'rbarut33-upload-')||!is_file($uploadedSourcePath)||is_link($uploadedSourcePath)){
        respond('ERROR:0:Seçili ZIP dosyası bulunamadı. Kaynağı kaldırıp yeniden yükleyin.',400);
    }
}
progress('SOURCE', 0, 'İndirme başlamadan önce ' . $platform['label'] . ' paket kaynağı kontrol ediliyor');
try {
    if(is_array($packageSource)&&($packageSource['type']??'')==='url'){
        $sourceCheck=checkArchiveSourceBeforeDownload($platform['archive']);
        validatePublicArchiveUrl($platform['archive']);
        progress('SOURCE',100,'Seçilen kaynak erişilebilir: '.$platform['archive'].' · HTTP '.$sourceCheck['http']);
    } elseif(is_array($packageSource)&&($packageSource['type']??'')==='upload'){
        $uploadedZip=new ZipArchive();
        if($uploadedZip->open($uploadedSourcePath,ZipArchive::CHECKCONS)!==true)throw new RuntimeException('Özel ZIP artık açılamıyor.');
        $uploadedCount=$uploadedZip->numFiles;$uploadedZip->close();
        progress('SOURCE',100,'Özel ZIP paketi doğrulandı · '.$uploadedCount.' arşiv öğesi');
    } elseif ($githubSource !== null) {
        $githubSourceManifest = fetchGithubSourceManifest($selectedPlatform);
        progress('SOURCE', 100, count($githubSourceManifest) . ' kaynak dosyası listelendi; zorunlu dosyalar ve Git nesne kayıtları doğrulandı');
    } else {
        $archiveCandidates = array_merge([$platform['archive']], $platform['archive_fallbacks'] ?? []);
        $sourceErrors = [];
        $sourceCheck = null;
        $workingArchive = '';
        foreach ($archiveCandidates as $candidateUrl) {
            try {
                $sourceCheck = checkArchiveSourceBeforeDownload($candidateUrl);
                $workingArchive = $candidateUrl;
                break;
            } catch (Throwable $candidateError) {
                $sourceErrors[] = $candidateUrl . ' — ' . $candidateError->getMessage();
            }
        }
        if ($workingArchive === '' || !is_array($sourceCheck)) {
            throw new RuntimeException('Ana paket bağlantısı ve tanımlı alternatif bağlantıların hiçbiri doğrulanamadı. ' . implode(' | ', $sourceErrors));
        }
        $platform['archive'] = $workingArchive;
        progress('SOURCE', 100, 'Çalışan paket bağlantısı doğrulandı; ' . $workingArchive . ' — HTTP ' . $sourceCheck['http'] . ($sourceCheck['length'] > 0 ? ', bildirilen paket boyutu ' . $sourceCheck['length'] . ' bayt' : ', paket boyutu sunucu tarafından bildirilmedi'));
    }
} catch (Throwable $sourceError) {
    respond('ERROR:0:Kaynak kontrolü başarısız; ana ve alternatif paket bağlantıları denendi, paket indirilmedi ve hedef dizine dokunulmadı. ' . $sourceError->getMessage(), 502);
}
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
    CURLOPT_USERAGENT => 'RBarut33AK/1.0',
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
            CURLOPT_USERAGENT => 'RBarut33AK/1.0',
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

    if(is_array($packageSource)&&($packageSource['type']??'')==='upload'){
        progress('DOWNLOAD',100,'Özel ZIP paketi çalışma alanına alınıyor');
        if(!@copy($uploadedSourcePath,$archive))failInstall('Özel ZIP çalışma alanına kopyalanamadı.',$archive);
        clearstatcache(true,$archive);$downloadSize=(int)filesize($archive);
        if($downloadSize<1000||$downloadSize>MAX_ARCHIVE_BYTES)failInstall('Özel ZIP dosyasının boyutu geçersiz.',$archive);
        progress('DOWNLOAD',100,round($downloadSize/1048576,1).' MB · Yerel ZIP hazır');
    } else {
    progress('DOWNLOAD', 0, $platform['label'] . ' tam kurulum ZIP paketi indiriliyor');
    $ch = curl_init($platform['archive']);
    curl_setopt_array($ch, [
        CURLOPT_FILE => $out,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 30,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FAILONERROR => true,
        CURLOPT_USERAGENT => 'RBarut33AK/1.0',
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
    }
    $zip = new ZipArchive();
    $opened = $zip->open($archive, ZipArchive::CHECKCONS);
    if ($opened !== true) failInstall('İndirilen dosya geçerli bir ZIP arşivi değil.', $archive);
    if (!$zip->numFiles) {
        $zip->close();
        failInstall('ZIP arşivi boş.', $archive);
    }

    // Hedef dizine tek bir dosya yazmadan önce arşivdeki bütün dosyaların CRC ve açılmış boyutları doğrulanır.
    for ($verifyIndex = 0; $verifyIndex < $zip->numFiles; $verifyIndex++) {
        if (!verifyZipEntryCrc($zip, $verifyIndex)) {
            $badEntry = $zip->getNameIndex($verifyIndex);
            $zip->close();
            failInstall('İndirilen pakette eksik veya bozuk dosya bulundu; hedefe aktarım başlatılmadı: ' . (is_string($badEntry) ? $badEntry : 'bilinmeyen dosya'), $archive);
        }
    }
    progress('ARCHIVE', 100, $zip->numFiles . ' arşiv öğesinin CRC ve açılmış boyut kontrolü başarılı');

    $total = $zip->numFiles;
    // ZIP arşivinin tek bir üst klasörü varsa onu atla; Joomla gibi kök dizine
    // doğrudan dosya yerleştiren paketlerde ilk yol bileşenini koru.
    $topLevel = [];
    $rootLevelFiles = 0;
    for ($scan = 0; $scan < $total; $scan++) {
        $scanName = $zip->getNameIndex($scan);
        if (!is_string($scanName) || $scanName === '') continue;
        $scanParts = explode('/', str_replace('\\', '/', $scanName));
        if (count($scanParts) === 1) {
            $rootLevelFiles++;
        } else {
            $topLevel[$scanParts[0]] = true;
        }
    }
    $stripArchiveRoot = ($rootLevelFiles === 0 && count($topLevel) === 1);
    // Grav paketinde kök dizinde ek dosyalar bulunabildiğinden, yalnızca tek üst klasör
    // varsayımına güvenme. Gerçek Grav çekirdek dosyasının yolundan paket kökünü belirle.
    $archiveRootPrefix = '';
    if ($selectedPlatform === 'grav' || $selectedPlatform === 'custom') {
        for ($scan = 0; $scan < $total; $scan++) {
            $scanName = $zip->getNameIndex($scan);
            if (!is_string($scanName) || $scanName === '') continue;
            $normalizedScanName = ltrim(str_replace('\\', '/', $scanName), '/');
            $gravMarker = '/system/src/Grav.php';
            $gravMarkerPosition = strrpos($normalizedScanName, $gravMarker);
            if ($gravMarkerPosition !== false && $gravMarkerPosition + strlen($gravMarker) === strlen($normalizedScanName)) {
                $archiveRootPrefix = substr($normalizedScanName, 0, $gravMarkerPosition + 1);
                break;
            }
        }
    }
    // Grav arşivi doğrudan system/ ile başlıyorsa bu klasör paket kökü değil,
    // kurulumun gerçek dizinidir. Genel tek-üst-klasör kuralı "system" öğesini
    // yanlışlıkla atlayıp system/src/Grav.php dosyasını src/Grav.php konumuna taşımamalı.
    if ($selectedPlatform === 'grav' && $archiveRootPrefix === '') {
        $stripArchiveRoot = false;
        if ($zip->locateName('system/src/Grav.php') === false) {
            $zip->close();
            failInstall('Grav arşivinde system/src/Grav.php çekirdek dosyası beklenen konumda bulunamadı. Arşiv kök yapısı doğrulanamadı.', $archive);
        }
    }
    // Özel ZIP veya ZIP bağlantısı seçeneğinde Grav arşiv yapısı tanınırsa gerçek paket kökü otomatik olarak ayrılır.
    if ($selectedPlatform === 'custom' && $archiveRootPrefix === '' && $zip->locateName('system/src/Grav.php') !== false) {
        $stripArchiveRoot = false;
    }
    if ($githubSourceManifest) {
        $archivePrefix = $stripArchiveRoot && count($topLevel) === 1 ? (string)array_key_first($topLevel) . '/' : '';
        foreach ($githubSourceManifest as $sourcePath => $sourceInfo) {
            $archivePath = $archivePrefix . $sourcePath;
            $entryIndex = $zip->locateName($archivePath);
            if ($entryIndex === false) {
                $zip->close();
                failInstall('İndirilen paket kaynak deposundaki dosyaların tamamını içermiyor. Eksik dosya: ' . $sourcePath, $archive);
            }
            $archiveStat = $zip->statIndex($entryIndex);
            if (!is_array($archiveStat) || (int)($archiveStat['size'] ?? -1) !== (int)$sourceInfo['size']) {
                $zip->close();
                failInstall('Kaynak deposu ile indirilen paket arasında dosya boyutu uyuşmazlığı var: ' . $sourcePath, $archive);
            }
        }
        progress('ARCHIVE', 100, count($githubSourceManifest) . ' kaynak dosyasının tamamı indirilen pakette bulundu ve boyutları eşleşti');
    }
    $archiveExpectedFiles = [];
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
        if ($archiveRootPrefix !== '' && str_starts_with($name, $archiveRootPrefix)) {
            $name = substr($name, strlen($archiveRootPrefix));
        }
        $parts = explode('/', $name);
        if (in_array('..', $parts, true)) {
            $zip->close();
            failInstall('ZIP içinde güvenli olmayan dosya yolu bulundu.', $archive);
        }
        if ($archiveRootPrefix === '' && $stripArchiveRoot) {
            if (count($parts) < 2) continue;
            array_shift($parts);
        }
        if ($selectedPlatform === 'opencart') {
            if (($parts[0] ?? '') !== 'upload') continue;
            array_shift($parts);
        }
        $relative = implode('/', $parts);
        if ($relative === '') continue;
        $destination = TARGET_DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $isDirectory = str_ends_with($name, '/');
        if (!$isDirectory && $relative === 'index.php' && $selectedPlatform === 'drupal') continue;
        $verifyRelative = (!$isDirectory && $relative === 'index.php' && $selectedPlatform !== 'drupal') ? '.rbarut33-new-index.php' : $relative;
        if (!$isDirectory) {
            $entryStat = $zip->statIndex($i);
            if (!is_array($entryStat) || !isset($entryStat['size'], $entryStat['crc'])) { $zip->close(); failInstall('ZIP dosya bütünlüğü bilgisi okunamadı: ' . $relative, $archive); }
            $archiveExpectedFiles[$verifyRelative] = ['size' => (int)$entryStat['size'], 'crc' => sprintf('%08x', (int)$entryStat['crc'])];
        }
        if (!$isDirectory && $relative === 'index.php' && $selectedPlatform !== 'drupal') $destination = TARGET_DIR . DIRECTORY_SEPARATOR . '.rbarut33-new-index.php';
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
            $preserveExisting = false;
            if (file_exists($destination)) {
                if (!is_file($destination)) {
                    $zip->close();
                    failInstall('Hedefte dosya yerine aynı adlı klasör bulundu: ' . $relative, $archive);
                }
                clearstatcache(true, $destination);
                $existingSize = @filesize($destination);
                $entryStat = $zip->statIndex($i);
                $existingCrc = $existingSize !== false && $existingSize > 0 ? @hash_file('crc32b', $destination) : false;
                $expectedExistingCrc = is_array($entryStat) && isset($entryStat['crc']) ? sprintf('%08x', (int)$entryStat['crc']) : '';
                $existingMatches = $existingSize !== false && $existingSize > 0
                    && is_array($entryStat) && isset($entryStat['size'])
                    && (int)$existingSize === (int)$entryStat['size']
                    && is_string($existingCrc) && $expectedExistingCrc !== ''
                    && hash_equals($expectedExistingCrc, strtolower($existingCrc));
                if ($existingMatches) {
                    // Yalnızca arşivdeki boyut ve CRC ile eşleşen mevcut dosyalar korunur.
                    $skippedExisting++;
                    $preserveExisting = true;
                } elseif (!@unlink($destination)) {
                    $zip->close();
                    failInstall('Önceki denemeden kalan boş dosya yenilenemedi: ' . $relative, $archive);
                }
            }
            if (!$preserveExisting) {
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
    $archiveFailure = verifyExtractedArchiveManifest($archiveExpectedFiles);
    if ($archiveFailure !== '') failInstall('İndirilen paketteki bir dosya hedefe eksiksiz aktarılamadı veya CRC doğrulaması başarısız: ' . $archiveFailure, $archive);
    progress('VERIFY', 100, count($archiveExpectedFiles) . ' arşiv dosyasının tamamı boyut ve CRC ile doğrulandı');
    @unlink($archive);
    if(is_array($packageSource)&&($packageSource['type']??'')==='upload'&&isset($packageSource['path'])){
        $tempDir=realpath(sys_get_temp_dir());$sourcePath=(string)$packageSource['path'];
        if($tempDir!==false&&str_starts_with($sourcePath,$tempDir.DIRECTORY_SEPARATOR.'rbarut33-upload-')&&is_file($sourcePath)&&!is_link($sourcePath))@unlink($sourcePath);
    }
    unset($_SESSION['package_source']);
    if ($selectedPlatform === 'prestashop') {
        $outerIndex=TARGET_DIR.DIRECTORY_SEPARATOR.'.rbarut33-new-index.php';
        if (is_file($outerIndex)) @unlink($outerIndex);
        $innerArchive=TARGET_DIR.DIRECTORY_SEPARATOR.'prestashop.zip';
        if (!is_file($innerArchive)) failInstall('PrestaShop paketinin içindeki prestashop.zip bulunamadı.');
        $inner=new ZipArchive();
        if ($inner->open($innerArchive)!==true) failInstall('PrestaShop iç kurulum arşivi açılamadı.');
        $innerCount=$inner->numFiles;
        $innerTop=[];$innerRootFiles=0;
        for($j=0;$j<$innerCount;$j++){ $n=$inner->getNameIndex($j); if(!is_string($n)||$n==='')continue; $p=explode('/',str_replace('\\','/',$n)); if(count($p)===1)$innerRootFiles++;else $innerTop[$p[0]]=true; }
        $innerStrip=($innerRootFiles===0 && count($innerTop)===1);
        $innerExpectedFiles=[];
        for($j=0;$j<$innerCount;$j++){
            $n=$inner->getNameIndex($j);
            if(!is_string($n)||$n===''||str_contains($n,"\0")){$inner->close();failInstall('PrestaShop arşivinde geçersiz yol bulundu.');}
            $n=str_replace('\\','/',$n);
            if(str_starts_with($n,'/')||preg_match('/^[A-Za-z]:/',$n)){$inner->close();failInstall('PrestaShop arşivinde mutlak yol bulundu.');}
            $parts=explode('/',$n);
            if(in_array('..',$parts,true)){$inner->close();failInstall('PrestaShop arşivinde güvenli olmayan yol bulundu.');}
            if($innerStrip){if(count($parts)<2)continue;array_shift($parts);}
            $rel=implode('/',$parts);if($rel==='')continue;
            $dest=TARGET_DIR.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$rel);
            if(str_ends_with($n,'/')){if(!is_dir($dest)&&!@mkdir($dest,0755,true)){$inner->close();failInstall('PrestaShop klasörü oluşturulamadı: '.$rel);}continue;}
            $innerVerifyRelative = $rel === 'index.php' ? '.rbarut33-new-index.php' : $rel;
            $innerStat=$inner->statIndex($j);
            if(!is_array($innerStat)||!isset($innerStat['size'],$innerStat['crc'])){$inner->close();failInstall('PrestaShop dosya bütünlüğü bilgisi okunamadı: '.$rel);}
            $innerExpectedFiles[$innerVerifyRelative]=['size'=>(int)$innerStat['size'],'crc'=>sprintf('%08x',(int)$innerStat['crc'])];
            if($rel==='index.php')$dest=TARGET_DIR.DIRECTORY_SEPARATOR.'.rbarut33-new-index.php';
            if(is_link($dest)){$inner->close();failInstall('PrestaShop hedefinde sembolik bağlantı bulundu: '.$rel);}
            if(file_exists($dest))continue;
            $parent=dirname($dest);if(!is_dir($parent)&&!@mkdir($parent,0755,true)){$inner->close();failInstall('PrestaShop üst klasörü oluşturulamadı: '.$rel);}
            $in=$inner->getStream($n);$out=@fopen($dest,'xb');
            if(!$in||!$out){if(is_resource($in))fclose($in);if(is_resource($out))fclose($out);$inner->close();failInstall('PrestaShop dosyası çıkarılamadı: '.$rel);}
            $copied=stream_copy_to_stream($in,$out);fclose($in);fclose($out);
            if($copied===false){$inner->close();failInstall('PrestaShop dosyası yazılamadı: '.$rel);}
        }
        $inner->close();
        $innerFailure=verifyExtractedArchiveManifest($innerExpectedFiles);
        if($innerFailure!=='')failInstall('PrestaShop iç paketindeki dosya eksik veya bozuk aktarıldı: '.$innerFailure);
        @unlink($innerArchive);
        foreach(['Install_PrestaShop.html','PrestaShop_Marketplace_Modules_Themes_Support.html'] as $extra){$p=TARGET_DIR.DIRECTORY_SEPARATOR.$extra;if(is_file($p))@unlink($p);}
    }
    if ($selectedPlatform === 'opencart') {
        foreach (['config-dist.php'=>'config.php','admin/config-dist.php'=>'admin/config.php'] as $from=>$to) {
            $fromPath=TARGET_DIR.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$from);
            $toPath=TARGET_DIR.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$to);
            if (is_file($fromPath) && !file_exists($toPath) && !@copy($fromPath,$toPath)) failInstall('OpenCart yapılandırma dosyası hazırlanamadı: '.$to);
        }
    }
    if ($selectedPlatform === 'moodle') {
        $moodleDataDir=dirname(rtrim(TARGET_DIR,DIRECTORY_SEPARATOR)).DIRECTORY_SEPARATOR.'moodledata';
        if (!is_dir($moodleDataDir) && !@mkdir($moodleDataDir,0750,true)) failInstall('Moodle için yayın dizini dışında moodledata klasörü oluşturulamadı. Hosting dizin izinlerini kontrol edin.');
        if (!is_writable($moodleDataDir)) failInstall('Moodle veri klasörü yazılabilir değil: '.$moodleDataDir);
    }
    progress('EXTRACT', 100, 'İlk kurulum dosyaları yerleştirildi. Yeni eklenen: ' . $addedFiles . ' — mevcut olduğu için korunan: ' . $skippedExisting);

}

$requiredByPlatform=[
'drupal'=>['composer.json','composer.lock','vendor/autoload.php','web/index.php','web/core/lib/Drupal.php','web/core/install.php'],
'grav'=>['.rbarut33-new-index.php','system/defines.php','system/src/Grav.php','user/config/system.yaml'],
'joomla'=>['.rbarut33-new-index.php','administrator/index.php','includes/defines.php','installation/index.php'],
'moodle'=>['.rbarut33-new-index.php','version.php','admin/index.php','config-dist.php'],
'opencart'=>['.rbarut33-new-index.php','system/framework.php','install/index.php','config.php','admin/config.php'],
'phpbb'=>['.rbarut33-new-index.php','common.php','includes/functions.php','install/app.php'],
'prestashop'=>['.rbarut33-new-index.php','config/defines.inc.php','classes/PrestaShopAutoload.php','install/index.php'],
'processwire'=>['.rbarut33-new-index.php','install.php','wire/core/ProcessWire.php','site-blank/config.php'],
'wordpress'=>['.rbarut33-new-index.php','wp-load.php','wp-settings.php','wp-admin/index.php','wp-includes/version.php'],
];
$required=$requiredByPlatform[$selectedPlatform]??[];
if ($githubSourceManifest) {
    $sourcePrefix = (string)($githubSource['prefix'] ?? '');
    $sourceCount = count($githubSourceManifest);
    $sourceIndex = 0;
    foreach ($githubSourceManifest as $sourcePath => $sourceInfo) {
        $relative = $sourcePrefix !== '' && str_starts_with($sourcePath, $sourcePrefix) ? substr($sourcePath, strlen($sourcePrefix)) : $sourcePath;
        if ($relative === 'index.php' && $selectedPlatform !== 'drupal') $relative = '.rbarut33-new-index.php';
        if ($selectedPlatform === 'drupal' && $relative === 'index.php') continue;
        $fullPath = TARGET_DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        clearstatcache(true, $fullPath);
        if (!is_file($fullPath) || (int)filesize($fullPath) !== (int)$sourceInfo['size']) {
            failInstall('Kaynak deposundaki dosya hedefe eksiksiz aktarılmadı: ' . $sourcePath);
        }
        $actualBlob = gitBlobSha1File($fullPath);
        if (!is_string($actualBlob) || !hash_equals((string)$sourceInfo['sha'], $actualBlob)) {
            failInstall('Aktarılan dosyanın içeriği kaynak depoyla eşleşmiyor: ' . $sourcePath);
        }
        $sourceIndex++;
        progress('VERIFY', (int)floor(($sourceIndex / max(1, $sourceCount)) * 100), $sourceIndex . ' / ' . $sourceCount . ' kaynak dosyası içerik ve boyut bakımından doğrulandı');
    }
}
foreach ($required as $index => $file) {
    clearstatcache(true);
    $fullPath = TARGET_DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $file);
    if (!is_file($fullPath) || (filesize($fullPath) === 0 && $file !== 'composer.lock')) {
        failInstall('Kurulum doğrulaması başarısız. Eksik veya boş dosya: ' . $file, '', true);
    }
    progress('VERIFY', (int)floor((($index + 1) / count($required)) * 100), ($index + 1) . ' / ' . count($required) . ' temel dosya doğrulandı');
}

progress('INFO', 100, 'Aktarım ve temel dosya doğrulaması tamamlandı. Yeni eklenen: ' . $addedFiles . ' — mevcut olduğu için korunan: ' . $skippedExisting);

if ($selectedPlatform === 'grav') {
    try { $gravAdmin = rbarut33GravEnablePlugin('admin'); rbarut33GravEnablePlugin('login'); progress('INFO', 100, 'Grav Admin: ' . ($gravAdmin ? 'etkin' : 'pakette bulunamadı')); }
    catch (Throwable $e) { failInstall('Grav kuruldu ancak yönetim paneli etkinleştirilemedi: ' . $e->getMessage()); }
}

if ($selectedPlatform === 'drupal') {
    // Drupal paketinin kendi kurulum erişim koruması.
    $accessHash=hash('sha256',$installKey);
    $accessConfig=TARGET_DIR.DIRECTORY_SEPARATOR.'.rbarut33-access.php';
    $safeKey=var_export($installKey,true);
    $configContent="<?php\nreturn ['hash'=>'".$accessHash."','key'=>".$safeKey."];\n";
    if(@file_put_contents($accessConfig,$configContent,LOCK_EX)===false)failInstall('Drupal erişim anahtarı yapılandırması kaydedilemedi.');
    @chmod($accessConfig,0600);
    
} else {
    $stagedIndex=TARGET_DIR.DIRECTORY_SEPARATOR.'.rbarut33-new-index.php';
    if($selectedPlatform!=='custom'&&!is_file($stagedIndex))failInstall('Platformun ana index.php dosyası arşivden çıkarılamadı.');
    // Yükleyici hiçbir platform kurulumunda silinmez veya taşınmaz.
    if(is_file($stagedIndex)&&!@rename($stagedIndex,TARGET_DIR.DIRECTORY_SEPARATOR.'index.php'))failInstall('Platformun ana index.php dosyası yerleştirilemedi.');
}
if ($selectedPlatform === 'moodle') progress('DONE',100,'Moodle veri dizini yayın dizini dışında hazırlandı: '.$moodleDataDir);
progress('DONE',100,$platform['label'].' dosyaları yerleştirildi. Yeni eklenen: '.$addedFiles.', mevcut olduğu için korunan: '.$skippedExisting);
if($selectedPlatform==='custom'&&is_array($packageSource)){
    $info=['name'=>(string)($packageSource['name']??$packageSource['repository']??''),'url'=>(string)($packageSource['original_url']??''),'size'=>(int)($packageSource['size']??0),'date'=>date('d.m.Y H:i')];
    if($info['name']==='')$info['name']=basename((string)parse_url($info['url'],PHP_URL_PATH))?:'Özel paket';
    if(@file_put_contents(TARGET_DIR.DIRECTORY_SEPARATOR.'.rbarut33-custom.php',"<?php\nreturn ".var_export($info,true).";\n",LOCK_EX)===false)respond('ERROR:0:Paket kuruldu ancak paket bilgisi kaydedilemedi.',500);
}
respond('SUCCESS:100:'.$platform['label'].' kuruldu.');
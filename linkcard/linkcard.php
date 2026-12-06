<?php
declare(strict_types=1);

/*
 * linkcard.php
 * PHP 8.4
 * Secure Link Card Description API
 */

// ========================================
// 基本設定
// ========================================

const MAX_BODY_SIZE = 8192;
const MAX_HTML_SIZE = 1048576; // 1MB
const MAX_REDIRECTS = 5;
const CONNECT_TIMEOUT = 5;
const TOTAL_TIMEOUT = 10;

const RATE_LIMIT_DIR = __DIR__ . '/rate_limit';
const RATE_LIMIT_PER_MINUTE = 10;
const RATE_LIMIT_PER_HOUR = 100;

// ========================================
// PHP自身のSHA256
// ========================================

$phpHash = hash_file('sha256', __FILE__);

// ========================================
// JSONレスポンス
// ========================================

function respond(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

// ========================================
// OPTIONS処理
// CORSヘッダーは.htaccessで管理
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(['error' => 'Method not allowed'], 405);
}

checkRateLimit();

// ========================================
// リクエストサイズ・Content-Type制限
// ========================================

$contentLength = $_SERVER['CONTENT_LENGTH'] ?? null;

// Content-Lengthが指定されている場合は検証
if ($contentLength !== null) {

    if (
        !ctype_digit($contentLength) ||
        (float)$contentLength > MAX_BODY_SIZE
    ) {
        respond(['error' => 'Request too large'], 413);
    }
}

// JSON形式のみ許可
$contentType = strtolower(trim(
    explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]
));

if ($contentType !== 'application/json') {
    respond(['error' => 'Invalid content type'], 415);
}

// リクエスト本文取得
$input = file_get_contents('php://input');

if ($input === false || strlen($input) > MAX_BODY_SIZE) {
    respond(['error' => 'Invalid request'], 400);
}

// JSON解析
$data = json_decode($input, true);

if (
    !is_array($data) ||
    !isset($data['url']) ||
    !is_string($data['url'])
) {
    respond(['error' => 'Invalid URL'], 400);
}

// ========================================
// IPアドレス安全性検証
// ========================================

function isPublicIP(string $ip): bool
{
    return filter_var(
        $ip,
        FILTER_VALIDATE_IP,
        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
    ) !== false;
}

// ========================================
// URL・DNS検証
// ========================================

function validateTarget(string $url): array
{
    if (strlen($url) > 2048) {
        throw new RuntimeException('Invalid URL');
    }

    if (preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
        throw new RuntimeException('Invalid URL');
    }

    $parts = parse_url($url);

    if ($parts === false) {
        throw new RuntimeException('Invalid URL');
    }

    $scheme = strtolower($parts['scheme'] ?? '');

$rawHost = $parts['host'] ?? '';
if ($rawHost === '' || str_ends_with($rawHost, '.')) {
    throw new RuntimeException('Invalid hostname');
}
$host = strtolower($rawHost);

    if (!in_array($scheme, ['http', 'https'], true)) {
        throw new RuntimeException('Invalid scheme');
    }

    if ($host === '' ||
        isset($parts['user']) ||
        isset($parts['pass'])) {
        throw new RuntimeException('Invalid host');
    }

    // 一般的なWebポート以外は許可しない
    $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

    if (($scheme === 'http' && $port !== 80) ||
        ($scheme === 'https' && $port !== 443)) {
        throw new RuntimeException('Invalid port');
    }

    // IPv6リテラルの角括弧を除去
    $host = trim($host, '[]');

    // ホスト名の形式を確認
    if (filter_var($host, FILTER_VALIDATE_IP) === false) {

        if (strlen($host) > 253 ||
            !preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(?:\.(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?))*$/i', $host)) {
            throw new RuntimeException('Invalid hostname');
        }

        if (strpos($host, '.') === false) {
            throw new RuntimeException('Invalid hostname');
        }
    }

    // IPアドレスが直接指定された場合
    if (filter_var($host, FILTER_VALIDATE_IP) !== false) {

        if (!isPublicIP($host)) {
            throw new RuntimeException('Blocked IP');
        }

        $ip = $host;

    } else {

        // DNS解決
        $records = @dns_get_record(
            $host,
            DNS_A | DNS_AAAA
        );

        if (!is_array($records) || count($records) === 0) {
            throw new RuntimeException('DNS lookup failed');
        }

        $ips = [];

        foreach ($records as $record) {
            if (isset($record['ip'])) {
                $ips[] = $record['ip'];
            }

            if (isset($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        $ips = array_unique($ips);

        if (count($ips) === 0) {
            throw new RuntimeException('DNS lookup failed');
        }

// DNS応答に内部IP等が1つでもあれば拒否
foreach ($ips as $resolvedIP) {
    if (!isPublicIP($resolvedIP)) {
        throw new RuntimeException('Blocked DNS address');
    }
}

// IPv4を優先する
$ipv4 = [];
$ipv6 = [];

foreach ($ips as $resolvedIP) {
    if (filter_var($resolvedIP, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $ipv4[] = $resolvedIP;
    } elseif (filter_var($resolvedIP, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $ipv6[] = $resolvedIP;
    }
}

// IPv4がなければ取得を拒否
if (count($ipv4) === 0) {
    throw new RuntimeException('IPv4 unavailable');
}

// 検証済みIPv4を固定して接続する
$ip = reset($ipv4);



    }

    return [
        'url' => $url,
        'scheme' => $scheme,
        'host' => $host,
        'port' => $port,
        'ip' => $ip
    ];
}

// ========================================
// 相対リダイレクトURLの解決
// ========================================

/**
 * リダイレクトURLの検証
 *
 * 相対URL・スキーム相対URLはすべて拒否。
 * 絶対HTTP/HTTPS URLのみ許可。
 */
function resolveRedirect(string $base, string $location): string
{
    $location = trim($location);

    // 空文字・制御文字・空白・バックスラッシュを拒否
    if (
        $location === '' ||
        preg_match('/[\x00-\x20\x7f\\\\]/', $location)
    ) {
        throw new RuntimeException('Invalid redirect');
    }

    // 絶対HTTP/HTTPS URL以外は拒否
    if (!preg_match('~^https?://~i', $location)) {
        throw new RuntimeException('Absolute URL required');
    }

    // URL構造を検査
    $parts = parse_url($location);

    if ($parts === false) {
        throw new RuntimeException('Invalid redirect');
    }

    $scheme = strtolower($parts['scheme'] ?? '');
    $host = $parts['host'] ?? '';

    if (
        !in_array($scheme, ['http', 'https'], true) ||
        $host === '' ||
        isset($parts['user']) ||
        isset($parts['pass'])
    ) {
        throw new RuntimeException('Invalid redirect');
    }

    // 不正なポートを拒否
    $port = $parts['port'] ??
        ($scheme === 'https' ? 443 : 80);

    if (
        ($scheme === 'http' && $port !== 80) ||
        ($scheme === 'https' && $port !== 443)
    ) {
        throw new RuntimeException('Invalid redirect port');
    }

    // 元のURLを検証
    $baseParts = parse_url($base);

    if ($baseParts === false) {
        throw new RuntimeException('Invalid base URL');
    }

    $baseScheme = strtolower($baseParts['scheme'] ?? '');

    // HTTPSからHTTPへの格下げを拒否
    if (
        $baseScheme === 'https' &&
        $scheme !== 'https'
    ) {
        throw new RuntimeException('HTTPS downgrade rejected');
    }

    // フラグメントはHTTPリクエストに不要
    unset($parts['fragment']);

    // 検証済み絶対URLを返す
    return $location;
}

// ========================================
// cURLによるHTML取得
// ========================================

function fetchHTML(string $url): string
{
    $redirectCount = 0;

    while (true) {

        // 毎回URLとDNSを再検証
        $target = validateTarget($url);

        $body = '';
        $contentType = '';
        $location = '';
        $status = 0;
        $tooLarge = false;

        $ch = curl_init();

        if ($ch === false) {
            throw new RuntimeException('Connection failed');
        }

        // DNS検証済みIPへ接続を固定
        $resolveIP = $target['ip'];

        if (str_contains($resolveIP, ':')) {
            $resolveIP = '[' . $resolveIP . ']';
        }

        $resolveEntry =
            $target['host'] . ':' .
            $target['port'] . ':' .
            $resolveIP;

        curl_setopt_array($ch, [

            CURLOPT_URL => $url,

            CURLOPT_RETURNTRANSFER => false,

            CURLOPT_FOLLOWLOCATION => false, // 自動リダイレクトを無効にしています

            CURLOPT_CONNECTTIMEOUT => CONNECT_TIMEOUT,

            CURLOPT_TIMEOUT => TOTAL_TIMEOUT,

            CURLOPT_SSL_VERIFYPEER => true,

            CURLOPT_SSL_VERIFYHOST => 2,

            CURLOPT_PROTOCOLS =>
                CURLPROTO_HTTP | CURLPROTO_HTTPS,
/*
@n IPv6のIPアドレスを直接指定した場合の不要なDNS固定処理があります。
            CURLOPT_RESOLVE => [$resolveEntry],
*/
            // 環境変数等による外部プロキシを使用しない
            CURLOPT_PROXY => '',

            CURLOPT_FRESH_CONNECT => true, // 新しい接続を確立する

            CURLOPT_FORBID_REUSE => true, // 接続を再利用しない。

            CURLOPT_USERAGENT => 'Wrappedit-LinkCard/1.0',

            CURLOPT_HTTPHEADER => [
                'Accept: text/html,application/xhtml+xml',
            ],

            // 圧縮データも展開後のサイズで制限
            CURLOPT_ACCEPT_ENCODING => '',

            // HTMLデータ取得
            CURLOPT_WRITEFUNCTION =>
                function ($ch, string $chunk) use (
                    &$body,
                    &$tooLarge
                ): int {

                    $length = strlen($chunk);

                    if (strlen($body) + $length > MAX_HTML_SIZE) {
                        $tooLarge = true;
                        return 0;
                    }

                    $body .= $chunk;

                    return $length;
                },

            // HTTPヘッダー取得
            CURLOPT_HEADERFUNCTION =>
                function ($ch, string $line) use (
                    &$contentType,
                    &$location,
                    &$status
                ): int {

                    $length = strlen($line);

                    if (preg_match(
                        '/^HTTP\/\S+\s+(\d+)/i',
                        $line,
                        $matches
                    )) {
                        $status = (int)$matches[1];
                        $contentType = '';
                        $location = '';
                    }

                    if (stripos($line, 'Content-Type:') === 0) {
                        $contentType = trim(
                            substr($line, strlen('Content-Type:'))
                        );
                    }

                    if (stripos($line, 'Location:') === 0) {
                        $location = trim(
                            substr($line, strlen('Location:'))
                        );
                    }

                    return $length;
                },
        ]);

// ホスト名の場合だけDNS解決結果を固定する
if (filter_var(
    $target['host'],
    FILTER_VALIDATE_IP
) === false) {

    curl_setopt(
        $ch,
        CURLOPT_RESOLVE,
        [$resolveEntry]
    );
}
        $result = curl_exec($ch);
        $curlError = curl_errno($ch);

        curl_close($ch);

        if ($tooLarge) {
            throw new RuntimeException('Response too large');
        }

        if ($result === false || $curlError !== CURLE_OK) {
            throw new RuntimeException('Fetch failed');
        }

        // リダイレクトは自動追跡しない

if (in_array($status, [301, 302, 303, 307, 308], true)) {

    if (
        $redirectCount >= MAX_REDIRECTS ||
        $location === ''
    ) {
        throw new RuntimeException('Redirect rejected');
    }

    $url = resolveRedirect($url, $location);

    $redirectCount++;

    continue;
}

        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('HTTP error');
        }

        // HTML以外は拒否
        $mediaType = strtolower(
            trim(explode(';', $contentType)[0])
        );

        if (!in_array(
            $mediaType,
            ['text/html', 'application/xhtml+xml'],
            true
        )) {
            throw new RuntimeException('Invalid content type');
        }

        return $body;
    }
}

// ========================================
// meta情報抽出
// 戻り値：[title, description, site_name, image]
// ========================================

function extractMeta(string $html): array
{
    $previous = libxml_use_internal_errors(true);

    try {
        $doc = new DOMDocument();

        $loaded = @$doc->loadHTML(
            '<?xml encoding="UTF-8">' . $html,
            LIBXML_NONET
        );

        if (!$loaded) {
            return ['', '', ''];
        }

        $xpath = new DOMXPath($doc);

        // meta情報取得用
        $getMeta = static function (
            array $names
        ) use ($xpath): string {

            foreach ($names as $name) {

                $nodes = $xpath->query(
                    '//meta[@property="' . $name . '"]/@content |
                     //meta[@name="' . $name . '"]/@content'
                );

                if ($nodes !== false && $nodes->length > 0) {

                    $value = trim(
                        $nodes->item(0)->nodeValue ?? ''
                    );

                    if ($value !== '') {
                        return $value;
                    }
                }
            }

            return '';
        };

        // title
        $title = $getMeta(['og:title']);

        if ($title === '') {
            $nodes = $xpath->query('//title');

            if ($nodes !== false && $nodes->length > 0) {
                $title = trim($nodes->item(0)->textContent);
            }
        }

        // description
        $description = $getMeta([
            'og:description',
            'description'
        ]);

        // site_name
        $site_name = $getMeta([
            'og:site_name',
            'site_name'
        ]);

        // image
        $image = $getMeta([
            'og:image',
            'twitter:image'
        ]);

        // 画像URLはHTTP/HTTPSのみ許可
        if ($image !== '') { // 画像URLの検証

            $validImage = filter_var(
                $image,
                FILTER_VALIDATE_URL
            );

            if ($validImage === false) {
                $image = '';
            } else {

                $imageParts = parse_url($image);

                if (
                    $imageParts === false ||
                    !isset($imageParts['scheme'], $imageParts['host']) ||
                    isset($imageParts['user']) ||
                    isset($imageParts['pass'])
                ) {
                    $image = '';
                } else {

                    $imageScheme = strtolower($imageParts['scheme']);
                    $imageHost = strtolower($imageParts['host']);

                    // HTTP・HTTPS以外を拒否
                    if (!in_array(
                        $imageScheme,
                        ['http', 'https'],
                        true
                    )) {
                        $image = '';
                    }

                    // localhostを拒否
                    if (
                        $image !== '' &&
                        (
                            $imageHost === 'localhost' ||
                            str_ends_with($imageHost, '.localhost')
                        )
                    ) {
                        $image = '';
                    }

                    // IPアドレスが直接指定されている場合
                    if (
                        $image !== '' &&
                        filter_var(
                            $imageHost,
                            FILTER_VALIDATE_IP
                        ) !== false &&
                        !isPublicIP($imageHost)
                    ) {
                        $image = '';
                    }
                }
            }
        }

        // 文字数制限
        if (function_exists('mb_substr')) {
            $title = mb_substr($title, 0, 500, 'UTF-8');
            $description = mb_substr($description, 0, 5000, 'UTF-8');
            $site_name = mb_substr($site_name, 0, 500, 'UTF-8');
            $image = mb_substr($image, 0, 2048, 'UTF-8');
        }

        return [
            $title,
            $description,
            $site_name,
            $image
        ];

    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
}

// ========================================
// API利用回数制限
// 1分間10回・1時間100回
// ========================================

function checkRateLimit(): void
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    // 接続元IPの形式を検証
    if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
        respond(['error' => 'Request rejected'], 403);
    }

    // IPアドレスから安全なファイル名を生成
    $fileName = hash('sha256', $ip);
    $filePath = RATE_LIMIT_DIR . '/' . $fileName . '.json';

    // 保存先ディレクトリを確認
    if (!is_dir(RATE_LIMIT_DIR) ||
        !is_writable(RATE_LIMIT_DIR)) {
        error_log('linkcard.php: Rate limit storage unavailable');
        respond(['error' => 'Service unavailable'], 503);
    }

    $fp = @fopen($filePath, 'c+');

    if ($fp === false) {
        error_log('linkcard.php: Rate limit file open failed');
        respond(['error' => 'Service unavailable'], 503);
    }

    try {
        // 同時アクセスによる競合を防止
        if (!flock($fp, LOCK_EX)) {
            respond(['error' => 'Service unavailable'], 503);
        }

        $now = time();

        // 現在の利用記録を読み込む
        rewind($fp);
        $contents = stream_get_contents($fp);

        $records = [];

        if ($contents !== false && $contents !== '') {
            $decoded = json_decode($contents, true);

            if (!is_array($decoded)) {
                throw new RuntimeException('Invalid rate limit data');
            }

            $records = $decoded;
        }

        // 1時間より古い記録を削除
        $records = array_values(array_filter(
            $records,
            static fn($timestamp) =>
                is_int($timestamp) &&
                $timestamp > $now - 3600 &&
                $timestamp <= $now
        ));

        $lastMinute = array_filter(
            $records,
            static fn($timestamp) =>
                $timestamp > $now - 60
        );

        // 回数制限を確認
        if (
            count($lastMinute) >= RATE_LIMIT_PER_MINUTE ||
            count($records) >= RATE_LIMIT_PER_HOUR
        ) {
            flock($fp, LOCK_UN);
            fclose($fp);

            respond(
                ['error' => 'Too many requests'],
                429
            );
        }

        // 今回の利用を記録
        $records[] = $now;

        $json = json_encode($records);

        if ($json === false) {
            throw new RuntimeException('Rate limit encoding failed');
        }

        rewind($fp);

if (!ftruncate($fp, 0)) {
    throw new RuntimeException('Rate limit truncate failed');
}

$written = 0;
$length = strlen($json);

while ($written < $length) {
    $result = fwrite($fp, substr($json, $written));

    if ($result === false || $result === 0) {
        throw new RuntimeException('Rate limit write failed');
    }

    $written += $result;
}

if (!fflush($fp)) {
    throw new RuntimeException('Rate limit flush failed');
}

        // 保存ファイルの権限を600に設定
        @chmod($filePath, 0600);

        flock($fp, LOCK_UN);
        fclose($fp);

    } catch (Throwable $e) {
        if (is_resource($fp)) {
            flock($fp, LOCK_UN);
            fclose($fp);
        }

        error_log('linkcard.php: Rate limit processing failed');
        respond(['error' => 'Service unavailable'], 503);
    }
}

// ========================================
// メイン処理
// ========================================

try {

    $html = fetchHTML($data['url']);

    $meta = extractMeta($html);

    respond([
        'meta' => $meta,
        'sha256' => $phpHash
    ]);

} catch (Throwable $e) {

    // 内部ログには詳細を記録
    error_log('linkcard.php: ' . $e->getMessage());

    // エラーの種類に応じてHTTPステータスを分類
    $status = 400;

    $message = $e->getMessage();

    if (
        str_contains($message, 'Fetch failed') ||
        str_contains($message, 'Connection failed') ||
        str_contains($message, 'HTTP error')
    ) {
        $status = 502;

    } elseif (
        str_contains($message, 'timed out') ||
        str_contains($message, 'Timeout')
    ) {
        $status = 504;

    } elseif (
        str_contains($message, 'Response too large')
    ) {
        $status = 502;
    }

    respond([
        'error' => '取得できませんでした'
    ], $status);
}

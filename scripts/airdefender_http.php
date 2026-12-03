<?php
/*
 * Air Defender - Copyright (C) 2026 G Hancox. Created by G Hancox, built with Claude.
 * Licensed under the GNU GPL v2; see LICENSE.
 *
 * One HTTP request, with its status code. The URL is opened with fopen() and
 * the status read from stream_get_meta_data(): PHP's $http_response_header
 * variable is deprecated from PHP 8.4 (FPP 11 on Debian Trixie), and is not
 * used anywhere in Air Defender.
 */

/*
 * Request $url with the given 'http' stream options (method, header, content,
 * timeout...). Returns [status, body, why]: status 0 when nothing answered, body
 * false when nothing could be read, and why, in a few plain words, when nothing
 * came back (null otherwise). After a redirect, the last status counts.
 */
function airdefender_http(string $url, array $httpOptions): array
{
    $httpOptions['ignore_errors'] = true;   // read the body of a 4xx/5xx too
    $timeout = (float) ($httpOptions['timeout'] ?? 5);   // always a timeout: a hung server can't stall the loop
    $context = stream_context_create(['http' => array_merge($httpOptions, ['timeout' => $timeout])]);
    $t0 = microtime(true);
    error_clear_last();
    $fp = @fopen($url, 'rb', false, $context);
    if ($fp === false) {
        return [0, false, airdefender_http_why((string) (error_get_last()['message'] ?? ''), microtime(true) - $t0, $timeout)];
    }
    stream_set_timeout($fp, (int) max(1, ceil($timeout)));
    $body = stream_get_contents($fp);
    $meta = stream_get_meta_data($fp);
    fclose($fp);

    $status = 0;
    foreach ($meta['wrapper_data'] ?? [] as $line) {
        if (is_string($line) && preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status = (int) $m[1];
        }
    }
    if (!empty($meta['timed_out'])) {
        return [$status, false, 'timed out after ' . airdefender_http_secs($timeout)];
    }
    return [$status, $body === false ? false : $body,
        $body === false || $body === '' ? ($status > 0 ? "answered HTTP {$status} with nothing" : 'answered with nothing') : null];
}

function airdefender_http_secs(float $s): string
{
    return rtrim(rtrim(sprintf('%.1f', $s), '0'), '.') . ' s';
}

/* Why a request got no answer, in a few plain words, from PHP's warning and how long it took. */
function airdefender_http_why(string $warning, float $took, float $timeout): string
{
    $w = strtolower($warning);
    if (preg_match('/getaddrinfo|name or service not known|name resolution|no address associated|nodename nor servname/', $w)) {
        return "name lookup failed (DNS)";
    }
    if (strpos($w, 'connection refused') !== false) {
        return 'connection refused';
    }
    if (preg_match('/ssl|tls|certificate|crypto/', $w)) {
        return 'secure connection failed';
    }
    if (preg_match('/network is unreachable|no route to host/', $w)) {
        return 'no route to it (network down?)';
    }
    if (strpos($w, 'timed out') !== false || $took >= $timeout - 0.25) {
        return 'timed out after ' . airdefender_http_secs($timeout);
    }
    if (strpos($w, 'connection reset') !== false) {
        return 'connection reset';
    }
    return 'no answer';
}

<?php

/*
 * laravel/passkeys: only what differs from its defaults (the rest comes from the package).
 *
 * The site answers on both https://gouwwaas.be and https://www.gouwwaas.be (APP_URL is the
 * www one). A passkey is bound to a domain and works on that domain and its subdomains, so
 * it is bound to APP_URL's host without "www.", and both addresses may log in with it.
 * Locally that's simply "localhost".
 */

$url = parse_url((string) env('APP_URL', 'http://localhost'));
$scheme = $url['scheme'] ?? 'http';
$host = $url['host'] ?? 'localhost';
$port = isset($url['port']) ? ':'.$url['port'] : '';
$domain = preg_replace('/^www\./i', '', $host);

return [
    'relying_party_id' => env('PASSKEYS_RP_ID', $domain),

    'allowed_origins' => array_values(array_unique([
        "{$scheme}://{$host}{$port}",
        "{$scheme}://{$domain}{$port}",
        "{$scheme}://www.{$domain}{$port}",
    ])),
];

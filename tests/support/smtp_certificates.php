<?php
// The SMTP tests' throwaway certificates (maintenance task 6), made fresh by each test run with PHP's openssl:
//
//   php tests/support/smtp_certificates.php DIRECTORY
//
// writes into DIRECTORY (it must exist):
//   ca.pem                      the test CA, which the game is told to trust (SMTP_CAFILE)
//   localhost.pem, .key         a certificate for localhost, 127.0.0.1 and ::1, from that CA
//   wrongname.pem, .key         a certificate from that CA for another name only (wrong.example.test)
//   untrusted.pem, .key         a certificate for localhost, 127.0.0.1 and ::1 from a second CA that nothing trusts
// Each lives two days and serves only the test's own loopback SMTP server (tests/tooling/smtp_server.py).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$directory = rtrim((string)($argv[1] ?? ''), '/');
if ($directory === '' || !is_dir($directory)) { fwrite(STDERR, "usage: php smtp_certificates.php DIRECTORY\n"); exit(2); }
$config = $directory . '/openssl.cnf';
// default_bits (maintenance task 25): some PHP builds (8.5.4 with OpenSSL 3.5.5, Ubuntu's) check a new key's length
// against it even for an EC key, read 0 when the file names none, and refuse ("Private key length must be at least 384
// bits, configured to 0"). The keys stay EC on prime256v1; the value only passes that check.
file_put_contents($config, <<<'CNF'
[req]
distinguished_name = dn
default_bits = 2048
[dn]
[ca]
basicConstraints = critical, CA:TRUE
keyUsage = critical, keyCertSign, cRLSign
subjectKeyIdentifier = hash
[localhost]
basicConstraints = critical, CA:FALSE
keyUsage = critical, digitalSignature, keyEncipherment
extendedKeyUsage = serverAuth
subjectAltName = DNS:localhost, IP:127.0.0.1, IP:::1
subjectKeyIdentifier = hash
authorityKeyIdentifier = keyid
[wrongname]
basicConstraints = critical, CA:FALSE
keyUsage = critical, digitalSignature, keyEncipherment
extendedKeyUsage = serverAuth
subjectAltName = DNS:wrong.example.test
subjectKeyIdentifier = hash
authorityKeyIdentifier = keyid

CNF);
$options = static fn (string $section): array => ['config' => $config, 'digest_alg' => 'sha256', 'x509_extensions' => $section];
$key = static fn () => openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'config' => $config])
    ?: throw new RuntimeException('No key: ' . openssl_error_string());
/** A certificate for $name, signed by [$issuerCert, $issuerKey] or by itself; returns [certificate, key]. */
$issue = static function (string $name, string $section, ?array $issuer) use ($key, $options, $config): array {
    $private = $key();
    $request = openssl_csr_new(['commonName' => $name], $private, ['config' => $config, 'digest_alg' => 'sha256'])
        ?: throw new RuntimeException('No request: ' . openssl_error_string());
    $certificate = openssl_csr_sign($request, $issuer[0] ?? null, $issuer[1] ?? $private, 2, $options($section), random_int(1, PHP_INT_MAX))
        ?: throw new RuntimeException('Not signed: ' . openssl_error_string());
    return [$certificate, $private];
};
$write = static function (string $name, array $pair) use ($directory, $config): void {
    openssl_x509_export($pair[0], $pem) ?: throw new RuntimeException('No export');
    openssl_pkey_export($pair[1], $privatePem, null, ['config' => $config]) ?: throw new RuntimeException('No key export');
    file_put_contents($directory . '/' . $name . '.pem', $pem);
    file_put_contents($directory . '/' . $name . '.key', $privatePem);
};
$ca = $issue('Resurrection SMTP test CA', 'ca', null);
$other = $issue('Resurrection SMTP untrusted test CA', 'ca', null);
openssl_x509_export($ca[0], $caPem) ?: throw new RuntimeException('No export');
file_put_contents($directory . '/ca.pem', $caPem);
$write('localhost', $issue('localhost', 'localhost', $ca));
$write('wrongname', $issue('wrong.example.test', 'wrongname', $ca));
$write('untrusted', $issue('localhost', 'localhost', $other));
unlink($config);
echo "ok\n";

<?php

namespace App\Modules\Notifications\Services;

use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/**
 * Phase 11 native Web Push sender — no extra dependency (the usual
 * minishlink/web-push needs ext-gmp, unavailable in this runtime).
 *
 * Implements RFC 8292 (VAPID, ES256 JWT) and RFC 8291 (aes128gcm
 * payload encryption: ECDH P-256 + HKDF-SHA256 + AES-128-GCM) with
 * OpenSSL primitives. Verified by tests that decrypt the produced
 * payload with the receiver keys and verify the VAPID signature.
 * A live push service has NOT been exercised (no VAPID keys / browser
 * subscription exist yet) — see docs/PHASE_11.md.
 */
class WebPushSender
{
    /** @return array{public_key: string, private_key: string} base64url keys */
    public static function generateVapidKeys(): array
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($key === false) {
            throw new RuntimeException('Could not generate EC keypair.');
        }
        $details = openssl_pkey_get_details($key);
        $public = "\x04".str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT)
            .str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);
        $private = str_pad($details['ec']['d'], 32, "\0", STR_PAD_LEFT);

        return [
            'public_key' => self::base64UrlEncode($public),
            'private_key' => self::base64UrlEncode($private),
        ];
    }

    /**
     * Send one encrypted push. Returns the push service HTTP status.
     *
     * @param  array{p256dh?: string, auth?: string}  $keys  subscription keys (base64url)
     * @param  array{title: string, body: string, url?: ?string}  $payload
     */
    public function send(string $endpoint, array $keys, array $payload, string $vapidPublic, string $vapidPrivate, string $subject): int
    {
        $parts = parse_url($endpoint);
        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            throw new InvalidArgumentException('Push endpoint must be an https URL.');
        }
        self::assertPublicHost((string) $parts['host']);
        $receiverPublic = self::base64UrlDecode((string) ($keys['p256dh'] ?? ''));
        $authSecret = self::base64UrlDecode((string) ($keys['auth'] ?? ''));
        if (strlen($receiverPublic) !== 65 || $receiverPublic[0] !== "\x04") {
            throw new InvalidArgumentException('Invalid subscription p256dh key.');
        }
        if (strlen($authSecret) < 16) {
            throw new InvalidArgumentException('Invalid subscription auth secret.');
        }

        $body = $this->encryptPayload(json_encode($payload, JSON_UNESCAPED_UNICODE), $receiverPublic, $authSecret);
        $jwt = $this->vapidJwt($parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : ''),
            $vapidPublic, $vapidPrivate, $subject);

        $response = Http::timeout(15)->connectTimeout(5)
            ->withHeaders([
                'Authorization' => 'vapid t='.$jwt.', k='.$vapidPublic,
                'TTL' => '86400',
                'Urgency' => 'normal',
                'Content-Encoding' => 'aes128gcm',
                'Content-Type' => 'application/octet-stream',
            ])
            ->withBody($body, 'application/octet-stream')
            ->post($endpoint);

        return $response->status();
    }

    /**
     * Final-audit fix (blind SSRF): a user-supplied push endpoint must not
     * point at loopback/private/reserved addresses. IP literals and
     * localhost are rejected outright; hostnames resolving to private
     * addresses are rejected when resolution succeeds. (Residual DNS
     * rebinding between check and connect is documented in FINAL_AUDIT.)
     */
    public static function assertPublicHost(string $host): void
    {
        $host = trim(strtolower($host), '[]');
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            throw new InvalidArgumentException('Push endpoint host is not allowed.');
        }
        $ips = [];
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            $records = @dns_get_record($host, DNS_A + DNS_AAAA) ?: [];
            foreach ($records as $record) {
                if (! empty($record['ip'])) {
                    $ips[] = $record['ip'];
                }
                if (! empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new InvalidArgumentException('Push endpoint host is not allowed.');
            }
        }
    }

    /** RFC 8291 aes128gcm encryption; exposed for tests. */
    public function encryptPayload(string $plaintext, string $receiverPublic, string $authSecret): string
    {
        $serverKey = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $details = openssl_pkey_get_details($serverKey);
        $serverPublic = "\x04".str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT)
            .str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);

        $sharedSecret = openssl_pkey_derive(self::publicKeyPem($receiverPublic), $serverKey, 32);
        if ($sharedSecret === false) {
            throw new RuntimeException('ECDH key agreement failed.');
        }

        $salt = random_bytes(16);
        // RFC 8291 §3.3: IKM from auth secret + ECDH secret + key info.
        $prkKey = hash_hmac('sha256', $sharedSecret, $authSecret, true);
        $keyInfo = "WebPush: info\x00".$receiverPublic.$serverPublic;
        $ikm = self::hkdfExpand($prkKey, $keyInfo, 32);
        // RFC 8188 aes128gcm key/nonce derivation.
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $cek = self::hkdfExpand($prk, "Content-Encoding: aes128gcm\x00", 16);
        $nonce = self::hkdfExpand($prk, "Content-Encoding: nonce\x00", 12);

        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext."\x02", // final-record padding delimiter
            'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16,
        );
        if ($ciphertext === false) {
            throw new RuntimeException('Payload encryption failed.');
        }

        // Header: salt || record size (uint32 BE) || key id length || key id.
        return $salt.pack('N', 4096).chr(65).$serverPublic.$ciphertext.$tag;
    }

    /** RFC 8292 VAPID JWT (ES256). Exposed for tests. */
    public function vapidJwt(string $audience, string $vapidPublic, string $vapidPrivate, string $subject): string
    {
        $header = self::base64UrlEncode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = self::base64UrlEncode(json_encode([
            'aud' => $audience,
            'exp' => time() + 12 * 3600,
            'sub' => $subject,
        ]));
        $signingInput = $header.'.'.$claims;
        $privatePem = self::privateKeyPem(
            self::base64UrlDecode($vapidPrivate),
            self::base64UrlDecode($vapidPublic),
        );
        if (! openssl_sign($signingInput, $derSignature, $privatePem, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('VAPID signing failed (check keys).');
        }

        return $signingInput.'.'.self::base64UrlEncode(self::derToRawSignature($derSignature));
    }

    private static function hkdfExpand(string $prk, string $info, int $length): string
    {
        $out = '';
        $block = '';
        for ($i = 1; strlen($out) < $length; $i++) {
            $block = hash_hmac('sha256', $block.$info.chr($i), $prk, true);
            $out .= $block;
        }

        return substr($out, 0, $length);
    }

    /** SubjectPublicKeyInfo PEM for an uncompressed P-256 point. */
    public static function publicKeyPem(string $point): string
    {
        // SEQUENCE { SEQUENCE { OID 1.2.840.10045.2.1, OID 1.2.840.10045.3.1.7 }, BIT STRING }
        $algorithm = hex2bin('301306072a8648ce3d020106082a8648ce3d030107');
        $bitString = "\x03".chr(strlen($point) + 1)."\x00".$point;
        $der = "\x30".chr(strlen($algorithm) + strlen($bitString)).$algorithm.$bitString;

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    /** ECPrivateKey (SEC1) PEM from raw private scalar + public point. */
    public static function privateKeyPem(string $private, string $publicPoint): string
    {
        if (strlen($private) !== 32 || strlen($publicPoint) !== 65) {
            throw new InvalidArgumentException('Invalid VAPID key material.');
        }
        $der = "\x30\x77"                       // SEQUENCE, 119 bytes
            ."\x02\x01\x01"                     // INTEGER 1
            ."\x04\x20".$private                // OCTET STRING private key
            ."\xa0\x0a\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07" // [0] OID prime256v1
            ."\xa1\x44\x03\x42\x00".$publicPoint;               // [1] BIT STRING public key

        return "-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END EC PRIVATE KEY-----\n";
    }

    private static function derToRawSignature(string $der): string
    {
        // SEQUENCE { INTEGER r, INTEGER s } -> r || s, each 32 bytes.
        $offset = 2;
        if (ord($der[1]) & 0x80) {
            $offset += ord($der[1]) & 0x7F;
        }
        $readInt = function () use ($der, &$offset): string {
            $offset++; // INTEGER tag
            $length = ord($der[$offset++]);
            $value = substr($der, $offset, $length);
            $offset += $length;

            return str_pad(ltrim($value, "\0"), 32, "\0", STR_PAD_LEFT);
        };

        return $readInt().$readInt();
    }

    public static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $data): string
    {
        $data = strtr(trim($data), '-_', '+/');
        $decoded = base64_decode($data.str_repeat('=', (4 - strlen($data) % 4) % 4), true);

        return $decoded === false ? '' : $decoded;
    }
}

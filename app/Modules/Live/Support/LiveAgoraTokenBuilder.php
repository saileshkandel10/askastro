<?php

namespace App\Modules\Live\Support;

/**
 * Agora AccessToken2 ("007") builder for live streaming roles.
 *
 * Phase 4's AgoraAccessToken2 always grants publisher privileges
 * (join + publish audio/video/data), which is wrong for a live
 * audience: viewers must be join-only or any viewer could publish
 * into the host's channel. That class is final with no privilege
 * parameter and lives in the Consultations module, so the same
 * official algorithm is reproduced here with a role switch:
 *   publisher (host)  = join + publish audio/video/data
 *   audience (viewer) = join only
 * Algorithm/field layout identical to AgoraAccessToken2 (see its
 * docblock for the packing spec). Coordinator may later fold a
 * $privileges parameter into the Phase 4 builder and delete this.
 */
final class LiveAgoraTokenBuilder
{
    public const VERSION = '007';

    private const SERVICE_RTC = 1;

    private const PRIVILEGE_JOIN_CHANNEL = 1;

    private const PRIVILEGE_PUBLISH_AUDIO = 2;

    private const PRIVILEGE_PUBLISH_VIDEO = 3;

    private const PRIVILEGE_PUBLISH_DATA = 4;

    /**
     * @param  int  $expireSeconds  relative validity of token + privileges
     * @param  ?int  $issueTs  injectable for tests; defaults to now
     * @param  ?int  $salt  injectable for tests; defaults to random 1..99999999
     */
    public static function build(
        string $appId,
        string $appCertificate,
        string $channelName,
        int $uid,
        int $expireSeconds,
        bool $publisher,
        ?int $issueTs = null,
        ?int $salt = null,
    ): string {
        $issueTs ??= time();
        $salt ??= random_int(1, 99999999);

        $privileges = [self::PRIVILEGE_JOIN_CHANNEL => $expireSeconds];
        if ($publisher) {
            $privileges[self::PRIVILEGE_PUBLISH_AUDIO] = $expireSeconds;
            $privileges[self::PRIVILEGE_PUBLISH_VIDEO] = $expireSeconds;
            $privileges[self::PRIVILEGE_PUBLISH_DATA] = $expireSeconds;
        }
        ksort($privileges);

        $servicePack = self::packMapUint32($privileges)
            .self::packString($channelName)
            .self::packString($uid === 0 ? '' : (string) $uid);

        $signingInfo = self::packString($appId)
            .self::packUint32($issueTs)
            .self::packUint32($expireSeconds)
            .self::packUint32($salt)
            .self::packUint16(1)
            .self::packUint16(self::SERVICE_RTC)
            .$servicePack;

        $signingKey = hash_hmac(
            'sha256',
            hash_hmac('sha256', $appCertificate, self::packUint32($issueTs), true),
            self::packUint32($salt),
            true,
        );
        $signature = hash_hmac('sha256', $signingInfo, $signingKey, true);

        $content = self::packString($signature).$signingInfo;

        return self::VERSION.base64_encode(gzcompress($content));
    }

    private static function packUint16(int $value): string
    {
        return pack('v', $value);
    }

    private static function packUint32(int $value): string
    {
        return pack('V', $value);
    }

    private static function packString(string $value): string
    {
        return self::packUint16(strlen($value)).$value;
    }

    /** @param array<int, int> $map */
    private static function packMapUint32(array $map): string
    {
        $packed = self::packUint16(count($map));
        foreach ($map as $key => $value) {
            $packed .= self::packUint16($key).self::packUint32($value);
        }

        return $packed;
    }
}

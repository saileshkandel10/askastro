<?php

namespace App\Modules\Consultations\Rtc;

/**
 * Agora AccessToken2 ("007") builder — a faithful PHP port of the
 * official AgoraDynamicKey sample algorithm (php/src/AccessToken2.php +
 * RtcTokenBuilder2.php, AgoraIO/Tools):
 *
 *   signingKey = HMAC-SHA256(key=packUint32(salt),
 *                 msg=HMAC-SHA256(key=packUint32(issueTs), msg=appCertificate))
 *   signingInfo = packString(appId) + packUint32(issueTs)
 *               + packUint32(expire) + packUint32(salt)
 *               + packUint16(serviceCount)
 *               + for each service (sorted by type):
 *                   packUint16(serviceType) + service.pack()
 *   signature = HMAC-SHA256(key=signingKey, msg=signingInfo)
 *   token = "007" + base64(zlibCompress(packString(signature) + signingInfo))
 *
 * RTC service (type 1) pack:
 *   packMapUint32(privileges) + packString(channelName) + packString(uid)
 *   where packMapUint32 = packUint16(count) + [packUint16(k)+packUint32(v)]*
 *   and uid is the decimal string of the numeric uid ("" for uid 0).
 *
 * All integers are little-endian; strings are uint16-length-prefixed.
 * IMPORTANT: in AccessToken2 the packed `expire` and each privilege
 * expiry are RELATIVE validity durations in seconds (the official
 * sample passes tokenExpirationInSeconds=3600), not absolute Unix
 * timestamps — unlike legacy AccessToken "006". The token therefore
 * expires at issueTs + expire; callers surface that as `expires_at`.
 *
 * Verification status: no official published test vector with fixed
 * issueTs/salt could be obtained during Phase 4 part B, so correctness
 * is asserted structurally (prefix, base64+zlib round-trip, field
 * layout, HMAC signature recomputation) in
 * tests/Feature/Consultations/AgoraTokenTest.php. Before go-live,
 * part D must validate one token against a real Agora project
 * (join a channel with the Web SDK) — see Rtc/README.md.
 */
final class AgoraAccessToken2
{
    public const VERSION = '007';

    public const SERVICE_RTC = 1;

    public const PRIVILEGE_JOIN_CHANNEL = 1;

    public const PRIVILEGE_PUBLISH_AUDIO = 2;

    public const PRIVILEGE_PUBLISH_VIDEO = 3;

    public const PRIVILEGE_PUBLISH_DATA = 4;

    /**
     * Build an RTC publisher token (join + publish audio/video/data).
     *
     * @param  int  $expireSeconds  relative validity of token + privileges
     * @param  ?int  $issueTs  injectable for tests; defaults to now
     * @param  ?int  $salt  injectable for tests; defaults to random 1..99999999
     */
    public static function buildRtcToken(
        string $appId,
        string $appCertificate,
        string $channelName,
        int $uid,
        int $expireSeconds,
        ?int $issueTs = null,
        ?int $salt = null,
    ): string {
        $issueTs ??= time();
        $salt ??= random_int(1, 99999999);

        $privileges = [
            self::PRIVILEGE_JOIN_CHANNEL => $expireSeconds,
            self::PRIVILEGE_PUBLISH_AUDIO => $expireSeconds,
            self::PRIVILEGE_PUBLISH_VIDEO => $expireSeconds,
            self::PRIVILEGE_PUBLISH_DATA => $expireSeconds,
        ];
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

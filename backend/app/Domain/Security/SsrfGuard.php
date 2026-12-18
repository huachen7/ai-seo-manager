<?php

declare(strict_types=1);

namespace App\Domain\Security;

use App\Support\ApiException;

/**
 * Rejects non-public HTTP(S) targets before a crawl is enqueued.
 * The worker repeats this check on every redirect hop.
 */
final class SsrfGuard
{
    /** @var list<string> */
    private const BLOCKED_HOSTS = [
        'localhost',
        'metadata.google.internal',
        'metadata.internal',
    ];

    public function assertPublicHttpUrl(string $url): void
    {
        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            throw new ApiException('ssrf_blocked', '只允许带主机名的 http/https URL');
        }

        $scheme = strtolower((string) $parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new ApiException('ssrf_blocked', '只允许 http/https');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new ApiException('ssrf_blocked', 'URL 不得包含账号信息');
        }

        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (! in_array((int) $port, [80, 443], true)) {
            throw new ApiException('ssrf_blocked', '只允许 80 与 443 端口');
        }

        $host = strtolower((string) $parts['host']);
        if (str_ends_with($host, '.local') || str_ends_with($host, '.internal') || str_ends_with($host, '.localhost')) {
            throw new ApiException('ssrf_blocked', '拒绝内部主机名');
        }
        if (in_array($host, self::BLOCKED_HOSTS, true)) {
            throw new ApiException('ssrf_blocked', '拒绝回环或云元数据主机');
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $this->assertPublicIp($host);

            return;
        }

        $records = @dns_get_record($host, DNS_A + DNS_AAAA);
        if ($records === false || $records === []) {
            $ips = gethostbynamel($host) ?: [];
            foreach ($ips as $ip) {
                $this->assertPublicIp($ip);
            }
            if ($ips === []) {
                throw new ApiException('ssrf_blocked', '无法解析主机，拒绝抓取');
            }

            return;
        }

        $seen = false;
        foreach ($records as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if (! is_string($ip) || $ip === '') {
                continue;
            }
            $seen = true;
            $this->assertPublicIp($ip);
        }
        if (! $seen) {
            throw new ApiException('ssrf_blocked', '无法解析主机，拒绝抓取');
        }
    }

    public function assertPublicIp(string $ip): void
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            throw new ApiException('ssrf_blocked', '无效 IP');
        }

        $packed = inet_pton($ip);
        if ($packed === false) {
            throw new ApiException('ssrf_blocked', '无效 IP');
        }

        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\x00", 10)."\xff\xff")) {
            $mapped = inet_ntop(substr($packed, 12));
            if (is_string($mapped)) {
                $this->assertPublicIp($mapped);
            }

            return;
        }

        $public = filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );

        if ($public === false) {
            throw new ApiException('ssrf_blocked', '拒绝私网、回环、链路本地或保留地址');
        }

        if ($ip === '169.254.169.254') {
            throw new ApiException('ssrf_blocked', '拒绝云元数据地址');
        }
    }
}

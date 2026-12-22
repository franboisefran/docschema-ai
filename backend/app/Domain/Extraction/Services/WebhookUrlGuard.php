<?php

declare(strict_types=1);

namespace App\Domain\Extraction\Services;

final class WebhookUrlGuard
{
    /**
     * @var array<int, string>
     */
    private const BLOCKED_HOSTNAMES = [
        'localhost',
        'metadata.google.internal',
        'metadata.goog',
    ];

    /**
     * @var array<int, string>
     */
    private const BLOCKED_SUFFIXES = [
        '.localhost',
        '.local',
        '.internal',
        '.home.arpa',
    ];

    /**
     * Returns an error message if the URL is unsafe, or null when allowed.
     */
    public function validate(string $url): ?string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return 'URL de webhook inválida';
        }

        $scheme = strtolower((string) $parts['scheme']);

        if (! in_array($scheme, ['http', 'https'], true)) {
            return 'Apenas URLs HTTP ou HTTPS são permitidas';
        }

        if (app()->isProduction() && $scheme !== 'https') {
            return 'Em produção, webhooks exigem HTTPS';
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'URLs de webhook não podem conter credenciais embutidas';
        }

        $host = strtolower(rtrim(trim((string) $parts['host'], '[]'), '.'));

        if ($host === '' || in_array($host, self::BLOCKED_HOSTNAMES, true)) {
            return 'Host de destino não permitido para webhooks';
        }

        foreach (self::BLOCKED_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return 'Domínios internos ou locais não são permitidos para webhooks';
            }
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return $this->isPublicIp($host)
                ? null
                : 'Endereços IP privados ou reservados não são permitidos para webhooks';
        }

        // Bloqueia nomes de serviços internos do Docker/rede local (ex: redis, postgres, api)
        if (! str_contains($host, '.')) {
            return 'Use um domínio público completo (FQDN) para webhooks';
        }

        $resolvedIps = $this->resolveHostIps($host);

        $requireDns = (bool) config('ai.guardrails.webhook_require_dns', true);

        if (! $requireDns) {
            return null;
        }

        $resolvedIps = $this->resolveHostIps($host);

        if ($resolvedIps === []) {
            return 'Não foi possível resolver o DNS do host informado.';
        }

        foreach ($resolvedIps as $ip) {
            if (! $this->isPublicIp($ip)) {
                return 'A URL do webhook resolve para um endereço IP privado ou reservado.';
            }
        }

        return null;
    }

    public function isPublicIp(string $ip): bool
    {
        $normalized = strtolower(trim($ip, '[]'));

        // Trata endereços IPv4 mapeados em IPv6 (ex: ::ffff:127.0.0.1 ou ::ffff:169.254.169.254)
        if (str_starts_with($normalized, '::ffff:')) {
            $mappedV4 = substr($normalized, 7);
            if (filter_var($mappedV4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                $normalized = $mappedV4;
            }
        }

        return filter_var(
            $normalized,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) !== false;
    }

    /**
     * @return array<int, string>
     */
    private function resolveHostIps(string $host): array
    {
        $ips = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);

        if (is_array($records)) {
            foreach ($records as $record) {
                if (isset($record['ip']) && is_string($record['ip'])) {
                    $ips[] = $record['ip'];
                }
                if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        if ($ips === []) {
            $v4 = @gethostbynamel($host);
            if (is_array($v4)) {
                $ips = $v4;
            }
        }

        return array_values(array_unique($ips));
    }
}

<?php

namespace Audit;

use RuntimeException;

/**
 * UrlGuard — protection anti-SSRF (Server-Side Request Forgery).
 *
 * Le problème : AuditWeb télécharge n'importe quelle URL tapée par un visiteur.
 * Sans protection, quelqu'un pourrait taper http://127.0.0.1/ ou une adresse
 * interne de l'hébergeur, et notre serveur irait fouiller... chez lui-même.
 *
 * La protection se fait en 3 temps :
 *  1. On n'accepte que http:// et https:// (pas file://, ftp://, gopher://...)
 *  2. On traduit le nom de domaine en adresses IP (DNS) et on refuse
 *     si UNE SEULE de ces adresses est privée ou réservée.
 *  3. On renvoie l'IP validée pour que cURL se connecte EXACTEMENT à elle
 *     (CURLOPT_RESOLVE) : impossible pour le DNS de "changer d'avis" entre
 *     le contrôle et la connexion (attaque dite "DNS rebinding").
 */
final class UrlGuard
{
    /**
     * Écrite par Moussa 🎓 — vrai si l'IP est publique (ni privée, ni réservée).
     * Ex : 8.8.8.8 → true ; 127.0.0.1, 192.168.1.10, 169.254.169.254 → false
     */
    public static function isPublicIp(string $ip): bool
    {
        $resultat = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);

        return $resultat !== false;
    }

    /**
     * Vérifie qu'une URL pointe vers un serveur public.
     *
     * @return array{host:string, port:int, ip:string} de quoi épingler la connexion cURL
     * @throws RuntimeException si l'URL est interdite ou introuvable
     */
    public static function check(string $url): array
    {
        $parts  = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host   = $parts['host'] ?? '';

        // 1) Seulement http et https
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new RuntimeException("Seules les adresses http:// et https:// sont acceptées.");
        }
        // Pas d'identifiants dans l'URL (http://user:pass@site.fr)
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException("Les URL contenant des identifiants ne sont pas acceptées.");
        }

        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (!in_array($port, [80, 443, 8080, 8443], true)) {
            throw new RuntimeException("Port $port non autorisé.");
        }

        // 2) Traduction nom de domaine → adresses IP
        $host = trim($host, '[]'); // IPv6 écrite entre crochets : [::1]
        $ips  = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);

        if ($ips === []) {
            throw new RuntimeException("Le domaine « $host » est introuvable.");
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                throw new RuntimeException("Cette adresse pointe vers un réseau interne : audit refusé.");
            }
        }

        // 3) On renvoie la première IP validée pour épingler la connexion
        return ['host' => $host, 'port' => $port, 'ip' => $ips[0]];
    }

    /**
     * Options cURL qui forcent la connexion vers l'IP validée.
     * Format attendu par cURL : "hote:port:ip" (IPv6 entre crochets).
     */
    public static function curlPinOptions(array $target): array
    {
        $ip = str_contains($target['ip'], ':') ? '[' . $target['ip'] . ']' : $target['ip'];
        return [
            CURLOPT_RESOLVE         => [$target['host'] . ':' . $target['port'] . ':' . $ip],
            CURLOPT_PROTOCOLS       => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION  => false, // les redirections sont suivies à la main, avec contrôle
        ];
    }

    /**
     * Transforme un lien relatif en URL absolue.
     * Ex : "/style.css" depuis "https://exemple.fr/page" → "https://exemple.fr/style.css"
     */
    public static function absolute(string $href, string $baseUrl): ?string
    {
        $href = trim($href);
        if ($href === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }
        $p = parse_url($baseUrl);
        if (!$p || empty($p['scheme']) || empty($p['host'])) {
            return null;
        }
        if (str_starts_with($href, '//')) {
            return $p['scheme'] . ':' . $href;
        }
        $origin = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        if ($href[0] === '/') {
            return $origin . $href;
        }
        $path = $p['path'] ?? '/';
        $dir  = substr($path, 0, strrpos($path, '/') + 1);
        return $origin . ($dir === '' ? '/' : $dir) . $href;
    }

    /** Liste les IPv4 + IPv6 d'un domaine (vide si introuvable). */
    private static function resolve(string $host): array
    {
        $ips = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        foreach ($records as $r) {
            if (!empty($r['ip']))   { $ips[] = $r['ip']; }
            if (!empty($r['ipv6'])) { $ips[] = $r['ipv6']; }
        }
        if ($ips === []) {
            $ips = @gethostbynamel($host) ?: [];
        }
        return array_values(array_unique($ips));
    }
}

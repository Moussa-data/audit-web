<?php

namespace Audit;

use DOMDocument;
use RuntimeException;

/**
 * PageFetcher — télécharge une URL et construit un PageContext.
 *
 * cURL est l'outil standard PHP pour faire des requêtes HTTP.
 * On configure :
 *  - timeout (pas de hang infini)
 *  - follow redirects (suivre les 301/302 sans coder de boucle)
 *  - return transfer (récupérer en string au lieu d'imprimer à l'écran)
 *  - header (récupérer aussi les headers, pas que le body)
 *  - user agent (sinon certains sites bloquent ou affichent une page différente)
 *
 * Le parsing HTML utilise DOMDocument avec @loadHTML — le @ supprime les
 * warnings que DOMDocument crache sur le HTML "sale" (ce qui arrive sur 99 %
 * des sites réels). On garde quand même la suppression des erreurs interne
 * (libxml_use_internal_errors).
 */
final class PageFetcher
{
    /** Taille max téléchargée : au-delà, on coupe (protection mémoire). */
    public const MAX_BYTES = 5 * 1024 * 1024; // 5 Mo

    public function __construct(
        private readonly int $timeoutSeconds = 10,
        private readonly string $userAgent = 'Mozilla/5.0 (compatible; AuditWebBot/1.0; +https://moussa-wanecamara.netlify.app)',
    ) {}

    /**
     * Télécharge une URL et retourne un PageContext prêt à auditer.
     *
     * @throws RuntimeException si l'URL est invalide ou inaccessible
     */
    public function fetch(string $url): PageContext
    {
        // Validation de base
        $url = $this->normalizeUrl($url);
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new RuntimeException("URL invalide : $url");
        }

        // Suivi des redirections À LA MAIN : chaque nouvelle adresse repasse
        // par le contrôle anti-SSRF (UrlGuard). Sinon, un site public pourrait
        // nous rediriger vers http://127.0.0.1 et cURL suivrait sans broncher.
        $totalTimeSec = 0.0;
        $redirects    = 0;
        while (true) {
            $target = UrlGuard::check($url);

            // On reçoit la page morceau par morceau : si elle dépasse 5 Mo,
            // on coupe tout de suite au lieu de saturer la mémoire du serveur.
            $response = '';
            $tropLourd = false;
            $ch = curl_init();
            curl_setopt_array($ch, UrlGuard::curlPinOptions($target) + [
                CURLOPT_URL            => $url,
                CURLOPT_WRITEFUNCTION  => function ($ch, string $morceau) use (&$response, &$tropLourd): int {
                    if (strlen($response) + strlen($morceau) > self::MAX_BYTES) {
                        $tropLourd = true;
                        return 0; // renvoyer 0 = "stop" pour cURL
                    }
                    $response .= $morceau;
                    return strlen($morceau);
                },
                CURLOPT_HEADER         => true,           // inclut les headers dans la réponse
                CURLOPT_TIMEOUT        => $this->timeoutSeconds,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_USERAGENT      => $this->userAgent,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_ENCODING       => '',             // accept gzip/deflate
                CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1, // évite les serveurs HTTP/2 mal configurés
            ]);

            $ok = curl_exec($ch);

            if ($tropLourd) {
                curl_close($ch);
                throw new RuntimeException("Page trop lourde (plus de 5 Mo) : audit impossible.");
            }
            if ($ok === false) {
                $err = curl_error($ch);
                curl_close($ch);
                throw new RuntimeException("Impossible de récupérer l'URL : $err");
            }

            $statusCode    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $headerSize    = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            $redirectUrl   = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            $totalTimeSec += (float) curl_getinfo($ch, CURLINFO_TOTAL_TIME);
            curl_close($ch);

            $isRedirect = $statusCode >= 300 && $statusCode < 400 && $redirectUrl !== '';
            if (!$isRedirect) {
                break; // réponse finale
            }
            if (++$redirects > 5) {
                throw new RuntimeException("Trop de redirections (plus de 5).");
            }
            $url = $redirectUrl;
        }
        $finalUrl = $url;

        // Sépare headers et body
        $rawHeaders = substr($response, 0, $headerSize);
        $body       = substr($response, $headerSize);
        $headers    = $this->parseHeaders($rawHeaders);

        // Parsing HTML — on encapsule la suppression d'erreurs proprement
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        // L'@ supprime les warnings sur le HTML mal formé (sites réels, etc.)
        @$doc->loadHTML(
            '<?xml encoding="UTF-8">' . $body,
            LIBXML_NOERROR | LIBXML_NOWARNING
        );
        libxml_clear_errors();
        libxml_use_internal_errors(false);

        return new PageContext(
            url:           $finalUrl,
            statusCode:    $statusCode,
            headers:       $headers,
            html:          $body,
            document:      $doc,
            contentLength: strlen($body),
            loadTimeMs:    (int) round($totalTimeSec * 1000),
        );
    }

    /** Ajoute https:// si l'utilisateur n'a tapé que "exemple.fr". */
    private function normalizeUrl(string $url): string
    {
        $url = trim($url);
        // Un autre protocole (file://, ftp://, gopher://...) est refusé net
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) && !preg_match('#^https?://#i', $url)) {
            throw new RuntimeException("Seules les adresses http:// et https:// sont acceptées.");
        }
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }
        return $url;
    }

    /**
     * Parse le bloc de headers HTTP en tableau associatif lowercase.
     * Garde le DERNIER bloc s'il y a eu redirections (réponse finale).
     */
    private function parseHeaders(string $raw): array
    {
        $blocks = preg_split("/\r?\n\r?\n/", trim($raw));
        $last = end($blocks);
        $out = [];

        foreach (preg_split("/\r?\n/", $last) as $line) {
            if (strpos($line, ':') === false) {
                continue; // ligne de statut "HTTP/1.1 200 OK"
            }
            [$name, $value] = explode(':', $line, 2);
            $out[strtolower(trim($name))] = trim($value);
        }
        return $out;
    }
}

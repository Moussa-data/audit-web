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
    public function __construct(
        private readonly int $timeoutSeconds = 10,
        private readonly string $userAgent = 'Mozilla/5.0 (compatible; AuditWebBot/1.0; +https://moussa-wane-camara.netlify.app)',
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

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,           // inclut les headers dans la réponse
            CURLOPT_FOLLOWLOCATION => true,           // suit les redirections
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_TIMEOUT        => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_USERAGENT      => $this->userAgent,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_ENCODING       => '',             // accept gzip/deflate
        ]);

        $response = curl_exec($ch);

        if ($response === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException("Impossible de récupérer l'URL : $err");
        }

        $statusCode   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $finalUrl     = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        $headerSize   = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $totalTimeSec = (float) curl_getinfo($ch, CURLINFO_TOTAL_TIME);
        curl_close($ch);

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

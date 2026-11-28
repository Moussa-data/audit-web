<?php

namespace Audit;

use DOMDocument;
use DOMXPath;

/**
 * PageContext — état d'une page fetchée, prête à être analysée.
 *
 * Cette classe encapsule TOUT ce qu'on sait d'une page après le fetch :
 *  - URL finale (après redirections), code HTTP, headers
 *  - HTML brut + DOMDocument parsé + DOMXPath prêt
 *  - Métriques (taille du HTML, temps de chargement)
 *
 * Les Checks reçoivent cet objet et y piochent ce dont ils ont besoin.
 * Plus besoin de re-parser le HTML à chaque check → rapide.
 *
 * Pédago : DOMXPath permet de faire des requêtes "façon SQL" sur le HTML.
 * Ex : //meta[@name='description'] renvoie toutes les balises meta description.
 * Bien plus propre que les regex sur du HTML (qui sont fragiles).
 */
final class PageContext
{
    public readonly DOMXPath $xpath;

    public function __construct(
        public readonly string       $url,             // URL finale après redirections
        public readonly int          $statusCode,      // 200, 301, 404…
        public readonly array        $headers,         // ['header-lowercase' => 'value']
        public readonly string       $html,            // HTML brut
        public readonly DOMDocument  $document,        // arbre DOM parsé
        public readonly int          $contentLength,   // taille du HTML en bytes
        public readonly int          $loadTimeMs,      // temps total (DNS + connect + transfer)
    ) {
        $this->xpath = new DOMXPath($document);
    }

    /**
     * Récupère un header de réponse (insensible à la casse).
     * Les noms sont stockés en lowercase par PageFetcher.
     */
    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function isHttps(): bool
    {
        return parse_url($this->url, PHP_URL_SCHEME) === 'https';
    }

    /**
     * Récupère le contenu d'une meta tag par son nom.
     * Ex : metaContent('description') → "Mon super site"
     */
    public function metaContent(string $name): ?string
    {
        $nodes = $this->xpath->query(
            "//meta[translate(@name,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz')='"
            . strtolower($name) . "']/@content"
        );
        if ($nodes && $nodes->length > 0) {
            return trim($nodes->item(0)->nodeValue);
        }
        return null;
    }

    /** Premier <title> du document, ou null. */
    public function title(): ?string
    {
        $nodes = $this->xpath->query('//title');
        if ($nodes && $nodes->length > 0) {
            return trim($nodes->item(0)->nodeValue);
        }
        return null;
    }

    /**
     * Code HTML d'un élément, tel qu'il est écrit sur le site (raccourci si trop long).
     * Sert aux exemples "avant / après" du rapport.
     */
    public function snippet(\DOMNode $node, int $max = 220): string
    {
        $html = trim((string) $this->document->saveHTML($node));
        $html = preg_replace('/\s+/', ' ', $html);
        return mb_strlen($html) > $max ? mb_substr($html, 0, $max) . '…' : $html;
    }

    /** Domaine affiché (ex : "www.exemple.fr"), pour les aperçus visuels. */
    public function host(): string
    {
        return (string) parse_url($this->url, PHP_URL_HOST);
    }

    /** Liste de tous les nodes correspondant à une XPath. */
    public function queryAll(string $xpath): array
    {
        $nodes = $this->xpath->query($xpath);
        $out = [];
        if ($nodes) {
            foreach ($nodes as $n) { $out[] = $n; }
        }
        return $out;
    }
}

<?php

namespace Audit\Checks;

use Audit\CheckResult;
use Audit\PageContext;
use Audit\Status;
use Audit\UrlGuard;

/**
 * MobileCheck — adaptation mobile / responsive.
 *
 * Le critère minimal absolu : la balise viewport.
 * Sans elle, un site s'affiche en "version desktop zoomée" sur mobile —
 * Google déclasse ces sites depuis 2015 (mobile-first indexing).
 *
 * V2 — détection responsive améliorée : on cherche les media queries
 * dans le HTML inline ET DANS les feuilles CSS externes liées (jusqu'à 3
 * pour limiter la latence). Beaucoup de sites pro mettent tout dans une
 * feuille externe → la V1 sous-estimait fortement.
 */
final class MobileCheck implements CheckInterface
{
    private const MAX_EXTERNAL_CSS = 3; // limite : pas plus de 3 fetchs externes
    private const FETCH_TIMEOUT    = 3; // 3s par feuille CSS

    public function category(): string
    {
        return 'Mobile';
    }

    public function run(PageContext $page): array
    {
        return [
            $this->checkViewport($page),
            $this->checkResponsiveHints($page),
        ];
    }

    private function checkViewport(PageContext $page): CheckResult
    {
        $viewport = $page->metaContent('viewport');
        if ($viewport === null) {
            return new CheckResult(
                name: 'Meta viewport', category: $this->category(),
                status: Status::FAIL, weight: 20,
                message: 'Balise viewport manquante — site illisible sur mobile.',
                advice: 'Ajouter <meta name="viewport" content="width=device-width, initial-scale=1"> dans <head>.',
                before: "<head>\n  <!-- aucune balise viewport -->\n</head>",
                after:  "<head>\n  <meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n</head>",
            );
        }
        $ok = stripos($viewport, 'width=device-width') !== false;
        return new CheckResult(
            name:    'Meta viewport', category: $this->category(),
            status:  $ok ? Status::PASS : Status::WARN, weight: 20,
            message: $ok
                ? 'Viewport configuré correctement (width=device-width).'
                : 'Viewport présent mais sans width=device-width.',
            advice: $ok ? null : 'Recommander : width=device-width, initial-scale=1.',
            before: $ok ? null : '<meta name="viewport" content="' . htmlspecialchars($viewport, ENT_QUOTES) . '">',
            after:  $ok ? null : '<meta name="viewport" content="width=device-width, initial-scale=1">',
        );
    }

    private function checkResponsiveHints(PageContext $page): CheckResult
    {
        // 1) Cherche dans le HTML inline (style + @media dans le body)
        $hasInlineMedia = stripos($page->html, '@media') !== false;

        // 2) Cherche dans les attributs media="" des <link>
        $hasLinkedMedia = false;
        foreach ($page->queryAll('//link[@rel="stylesheet" and @media]') as $link) {
            $m = (string) $link->getAttribute('media');
            if (stripos($m, 'max-width') !== false || stripos($m, 'min-width') !== false) {
                $hasLinkedMedia = true;
                break;
            }
        }

        // 3) NEW V2 — fetch des feuilles CSS externes et cherche @media dedans
        $hasExternalMedia = false;
        $cssLinks = $page->queryAll('//link[@rel="stylesheet" and @href]');
        $fetched = 0;
        foreach ($cssLinks as $link) {
            if ($fetched >= self::MAX_EXTERNAL_CSS) break;
            $href = (string) $link->getAttribute('href');
            $absoluteUrl = $this->resolveUrl($href, $page->url);
            if ($absoluteUrl === null) continue;

            $cssContent = $this->fetchSilent($absoluteUrl);
            $fetched++;
            if ($cssContent !== null && stripos($cssContent, '@media') !== false) {
                $hasExternalMedia = true;
                break;
            }
        }

        $responsive = $hasInlineMedia || $hasLinkedMedia || $hasExternalMedia;

        return new CheckResult(
            name: 'Design responsive (media queries)', category: $this->category(),
            status: $responsive ? Status::PASS : Status::WARN, weight: 8,
            message: $responsive
                ? 'Présence de media queries détectée — site adaptatif probable.'
                : 'Aucune media query détectée (ni inline, ni dans les CSS externes).',
            advice: $responsive ? null : 'Vérifie que ton CSS contient bien des @media pour les écrans mobiles.',
            before: $responsive ? null : ".menu { display: flex; }\n/* aucune règle pour les petits écrans */",
            after:  $responsive ? null : ".menu { display: flex; }\n\n/* Sur téléphone : le menu passe en colonne */\n@media (max-width: 768px) {\n  .menu { flex-direction: column; }\n}",
        );
    }

    /**
     * Résout une URL relative en absolue à partir de l'URL de base.
     * Ex : "/style.css" + "https://exemple.fr/page" → "https://exemple.fr/style.css"
     */
    private function resolveUrl(string $href, string $baseUrl): ?string
    {
        $href = trim($href);
        if ($href === '') return null;

        // Déjà absolue
        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }

        $parts = parse_url($baseUrl);
        if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $origin = $parts['scheme'] . '://' . $parts['host'];
        if (!empty($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }

        // Absolue par rapport à la racine
        if ($href[0] === '/') {
            return $origin . $href;
        }

        // Relative au dossier courant
        $path = $parts['path'] ?? '/';
        $dir  = rtrim(substr($path, 0, strrpos($path, '/') + 1), '/');
        return $origin . $dir . '/' . $href;
    }

    /**
     * Fetch silencieux d'un CSS externe — retourne null en cas d'échec.
     * Pas de besoin de retraiter les headers, juste le body.
     */
    private function fetchSilent(string $url): ?string
    {
        // Anti-SSRF : la feuille CSS doit aussi pointer vers un serveur public
        try {
            $target = UrlGuard::check($url);
        } catch (\RuntimeException) {
            return null;
        }

        $ch = curl_init();
        curl_setopt_array($ch, UrlGuard::curlPinOptions($target) + [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_NOPROGRESS     => false,
            // Coupe si la feuille CSS dépasse 1 Mo (protection mémoire)
            CURLOPT_XFERINFOFUNCTION => fn($ch, $total, $recu) => $recu > 1024 * 1024 ? 1 : 0,
            CURLOPT_TIMEOUT        => self::FETCH_TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; AuditWebBot/1.0)',
            CURLOPT_ENCODING       => '',
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false || $code >= 400) {
            return null;
        }
        return (string) $body;
    }
}

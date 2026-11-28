<?php

namespace Audit\Checks;

use Audit\CheckResult;
use Audit\PageContext;
use Audit\Status;
use Audit\UrlGuard;

/**
 * FaviconCheck — un site pro doit avoir une favicon.
 *
 * 1) On cherche une balise <link rel="icon">, "shortcut icon", "apple-touch-icon"...
 * 2) Sinon, on vérifie si un fichier /favicon.ico existe à la racine du site :
 *    les navigateurs le cherchent automatiquement, même sans balise.
 *    (Avant, ce cas était compté comme un échec → faux négatif.)
 *
 * Sans favicon, l'onglet du navigateur affiche une icône grise par défaut
 * → ça donne un côté "site amateur".
 */
final class FaviconCheck implements CheckInterface
{
    public function category(): string
    {
        return 'SEO';
    }

    public function run(PageContext $page): array
    {
        $favicons = $page->queryAll(
            '//link[@rel="icon" or @rel="shortcut icon" or @rel="apple-touch-icon" or contains(@rel, "icon")]'
        );
        $count = count($favicons);

        if ($count > 0) {
            return [new CheckResult(
                name: 'Favicon', category: $this->category(),
                status: Status::PASS, weight: 5,
                message: "$count balise(s) favicon détectée(s) — onglet du navigateur soigné.",
            )];
        }

        if ($this->rootFaviconExists($page->url)) {
            return [new CheckResult(
                name: 'Favicon', category: $this->category(),
                status: Status::PASS, weight: 5,
                message: 'Fichier /favicon.ico présent à la racine (aucune balise, mais les navigateurs le trouvent).',
                advice: 'Bonus : déclarer aussi <link rel="icon" href="/favicon.ico"> et une version SVG/PNG nette.',
            )];
        }

        return [new CheckResult(
            name: 'Favicon', category: $this->category(),
            status: Status::FAIL, weight: 5,
            message: 'Aucune favicon (ni balise, ni fichier /favicon.ico) — onglet du navigateur générique.',
            advice: 'Ajouter <link rel="icon" type="image/svg+xml" href="/favicon.svg"> ou un favicon.ico à la racine.',
            before: "<head>\n  <!-- aucune favicon -->\n</head>",
            after:  "<head>\n  <link rel=\"icon\" type=\"image/svg+xml\" href=\"/favicon.svg\">\n  <link rel=\"apple-touch-icon\" href=\"/apple-touch-icon.png\">\n</head>",
        )];
    }

    /** Vérifie (requête légère, sans télécharger le fichier) si /favicon.ico existe. */
    private function rootFaviconExists(string $pageUrl): bool
    {
        $url = UrlGuard::absolute('/favicon.ico', $pageUrl);
        if ($url === null) {
            return false;
        }
        try {
            $target = UrlGuard::check($url); // anti-SSRF, comme partout
        } catch (\RuntimeException) {
            return false;
        }

        $ch = curl_init();
        curl_setopt_array($ch, UrlGuard::curlPinOptions($target) + [
            CURLOPT_URL            => $url,
            CURLOPT_NOBODY         => true,   // HEAD : on veut juste savoir s'il existe
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 3,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; AuditWebBot/1.0)',
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);

        // Certains serveurs renvoient une page HTML "200" pour tout : on exige une image
        return $code === 200 && !str_contains(strtolower($type), 'text/html');
    }
}

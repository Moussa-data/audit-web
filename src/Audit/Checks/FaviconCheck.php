<?php

namespace Audit\Checks;

use Audit\CheckResult;
use Audit\PageContext;
use Audit\Status;

/**
 * FaviconCheck — un site pro doit avoir une favicon.
 *
 * On vérifie la présence d'au moins une balise <link> de type favicon :
 *  - <link rel="icon">
 *  - <link rel="shortcut icon">
 *  - <link rel="apple-touch-icon">
 *
 * Petit signal mais visible : sans favicon, les onglets de navigateur
 * affichent une icône grise par défaut → ça donne un côté "site amateur".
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

        if ($count === 0) {
            return [new CheckResult(
                name: 'Favicon', category: $this->category(),
                status: Status::FAIL, weight: 5,
                message: 'Aucune favicon déclarée — onglet du navigateur générique.',
                advice: 'Ajouter <link rel="icon" type="image/svg+xml" href="/favicon.svg"> ou un favicon.ico à la racine.',
            )];
        }

        return [new CheckResult(
            name: 'Favicon', category: $this->category(),
            status: Status::PASS, weight: 5,
            message: "$count balise(s) favicon détectée(s) — onglet du navigateur soigné.",
        )];
    }
}

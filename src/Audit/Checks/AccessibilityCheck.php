<?php

namespace Audit\Checks;

use Audit\CheckResult;
use Audit\PageContext;
use Audit\Status;

/**
 * AccessibilityCheck — accessibilité basique (a11y).
 *
 * Vérifie 3 critères que TOUT site sérieux doit respecter :
 *  1. Attribut alt sur les images (lecteurs d'écran, SEO)
 *  2. Attribut lang sur <html> (lecteurs d'écran, traduction)
 *  3. Labels associés aux champs de formulaire
 *
 * Pour un audit pro complet on irait jusqu'à WAVE / axe-core, mais ces
 * 3 critères couvrent déjà 80 % des problèmes les plus visibles.
 */
final class AccessibilityCheck implements CheckInterface
{
    public function category(): string
    {
        return 'Accessibilité';
    }

    public function run(PageContext $page): array
    {
        return [
            $this->checkImageAlt($page),
            $this->checkHtmlLang($page),
            $this->checkFormLabels($page),
        ];
    }

    private function checkImageAlt(PageContext $page): CheckResult
    {
        $allImages = $page->queryAll('//img');
        $withoutAlt = 0;
        $firstBad   = null;
        foreach ($allImages as $img) {
            // alt absent OU alt vide avec image décorative non marquée
            $hasAlt = $img->hasAttribute('alt');
            if (!$hasAlt) {
                $withoutAlt++;
                $firstBad ??= $img; // 1re image fautive → exemple avant/après
            }
        }
        $total = count($allImages);

        if ($total === 0) {
            return new CheckResult(
                name: 'Attribut alt sur les images', category: $this->category(),
                status: Status::INFO, weight: 8,
                message: 'Aucune image détectée dans la page.',
            );
        }

        $ratio = $total > 0 ? $withoutAlt / $total : 0;
        [$status, $msg] = match (true) {
            $withoutAlt === 0 => [Status::PASS, "Toutes les images ($total) ont un attribut alt."],
            $ratio < 0.2      => [Status::WARN, "$withoutAlt image(s) sur $total sans attribut alt."],
            default           => [Status::FAIL, "$withoutAlt image(s) sur $total sans attribut alt — fort impact a11y."],
        };
        return new CheckResult(
            name: 'Attribut alt sur les images', category: $this->category(),
            status: $status, message: $msg, weight: 8,
            advice: $withoutAlt > 0
                ? 'Ajouter alt="description du visuel" sur chaque <img>. Pour les images décoratives, mettre alt="".'
                : null,
            before: $firstBad ? $page->snippet($firstBad) : null,
            after:  $firstBad
                ? preg_replace('/^<img/i', '<img alt="[Ce que montre l\'image, ex : Tableau électrique rénové]"', $page->snippet($firstBad))
                : null,
        );
    }

    private function checkHtmlLang(PageContext $page): CheckResult
    {
        $htmlNodes = $page->queryAll('//html[@lang]');
        $hasLang = !empty($htmlNodes);
        return $hasLang
            ? new CheckResult(
                name: 'Attribut lang sur <html>', category: $this->category(),
                status: Status::PASS, weight: 5,
                message: 'L\'attribut lang est défini sur la balise html.',
            )
            : new CheckResult(
                name: 'Attribut lang sur <html>', category: $this->category(),
                status: Status::FAIL, weight: 5,
                message: 'Attribut lang manquant — les lecteurs d\'écran ignorent la langue.',
                advice: 'Ajouter <html lang="fr"> (ou en, es, etc. selon la langue principale).',
                before: '<html>',
                after:  '<html lang="fr">',
            );
    }

    private function checkFormLabels(PageContext $page): CheckResult
    {
        $inputs = $page->queryAll('//input[not(@type="hidden") and not(@type="submit") and not(@type="button")] | //textarea | //select');
        if (empty($inputs)) {
            return new CheckResult(
                name: 'Labels sur les champs de formulaire', category: $this->category(),
                status: Status::INFO, weight: 5,
                message: 'Aucun champ de formulaire détecté sur la page.',
            );
        }

        // On liste une seule fois tous les <label for="..."> de la page.
        // (Plus fiable que de construire une XPath avec l'id : un id contenant
        // une apostrophe cassait la requête.)
        $labelFor = [];
        foreach ($page->queryAll('//label[@for]') as $label) {
            $labelFor[$label->getAttribute('for')] = true;
        }

        $orphans     = 0;
        $firstOrphan = null;
        foreach ($inputs as $input) {
            $id        = $input->getAttribute('id');
            $hasAriaLb = $input->hasAttribute('aria-label') || $input->hasAttribute('aria-labelledby');
            $hasFor    = $id !== '' && isset($labelFor[$id]);
            // Label "englobant" : <label>Nom <input></label> — tout aussi valide
            $isWrapped = $page->xpath->evaluate('count(ancestor::label)', $input) > 0;

            if (!$hasFor && !$isWrapped && !$hasAriaLb) {
                $orphans++;
                $firstOrphan ??= $input;
            }
        }
        $total = count($inputs);

        [$status, $msg] = match (true) {
            $orphans === 0 => [Status::PASS, "Tous les champs ($total) ont un label associé."],
            $orphans < 3   => [Status::WARN, "$orphans champ(s) sans label sur $total."],
            default        => [Status::FAIL, "$orphans champs sans label sur $total — formulaire inaccessible."],
        };
        return new CheckResult(
            name: 'Labels sur les champs de formulaire', category: $this->category(),
            status: $status, message: $msg, weight: 5,
            advice: $orphans > 0
                ? 'Lier chaque champ avec <label for="id"> ou utiliser aria-label.'
                : null,
            before: $firstOrphan ? $page->snippet($firstOrphan) : null,
            after:  $firstOrphan
                ? "<label>\n  [Nom du champ, ex : Votre e-mail]\n  " . $page->snippet($firstOrphan) . "\n</label>"
                : null,
        );
    }
}

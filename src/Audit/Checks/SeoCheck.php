<?php

namespace Audit\Checks;

use Audit\CheckResult;
use Audit\PageContext;
use Audit\Status;

/**
 * SeoCheck — fondamentaux SEO on-page.
 *
 * On vérifie :
 *  - Présence + longueur du <title>     (entre 30 et 65 caractères idéal)
 *  - Présence + longueur de la meta description (entre 70 et 160)
 *  - Présence d'exactement 1 <h1>
 *  - Présence de Open Graph (og:title, og:description) pour le partage social
 */
final class SeoCheck implements CheckInterface
{
    public function category(): string
    {
        return 'SEO';
    }

    public function run(PageContext $page): array
    {
        return [
            $this->checkTitle($page),
            $this->checkMetaDescription($page),
            $this->checkH1($page),
            $this->checkOpenGraph($page),
        ];
    }

    private function checkTitle(PageContext $page): CheckResult
    {
        $title = $page->title();
        if ($title === null || $title === '') {
            return new CheckResult(
                name: 'Balise <title>', category: $this->category(),
                status: Status::FAIL, weight: 15,
                message: 'Aucune balise <title> trouvée — critère SEO majeur manquant.',
                advice: 'Ajouter <title> de 30-65 caractères, descriptif et avec mot-clé principal.',
            );
        }
        $len = mb_strlen($title);
        [$status, $msg] = match (true) {
            $len >= 30 && $len <= 65 => [Status::PASS, "Title parfait ($len caractères) : « $title »."],
            $len < 30                => [Status::WARN, "Title court ($len caractères) : « $title »."],
            default                  => [Status::WARN, "Title long ($len caractères) — risque de troncature dans Google."],
        };
        return new CheckResult(
            name: 'Balise <title>', category: $this->category(),
            status: $status, message: $msg, weight: 15,
            advice: $status !== Status::PASS ? 'Viser 30-65 caractères, avec le mot-clé principal au début.' : null,
        );
    }

    private function checkMetaDescription(PageContext $page): CheckResult
    {
        $desc = $page->metaContent('description');
        if ($desc === null || $desc === '') {
            return new CheckResult(
                name: 'Meta description', category: $this->category(),
                status: Status::FAIL, weight: 12,
                message: 'Aucune meta description — Google génère un résumé aléatoire.',
                advice: 'Ajouter <meta name="description" content="..."> de 70-160 caractères, accrocheuse.',
            );
        }
        $len = mb_strlen($desc);
        [$status, $msg] = match (true) {
            $len >= 70 && $len <= 160 => [Status::PASS, "Meta description bien dimensionnée ($len caractères)."],
            $len < 70                  => [Status::WARN, "Meta description courte ($len caractères) — peut être enrichie."],
            default                    => [Status::WARN, "Meta description longue ($len caractères) — sera tronquée."],
        };
        return new CheckResult(
            name: 'Meta description', category: $this->category(),
            status: $status, message: $msg, weight: 12,
            advice: $status === Status::WARN ? 'Viser 70-160 caractères, terminer par un appel à l\'action.' : null,
        );
    }

    private function checkH1(PageContext $page): CheckResult
    {
        $h1s = $page->queryAll('//h1');
        $n = count($h1s);
        [$status, $msg] = match (true) {
            $n === 1 => [Status::PASS, '1 balise <h1> trouvée — parfait.'],
            $n === 0 => [Status::FAIL, 'Aucune balise <h1> — la hiérarchie sémantique manque.'],
            default  => [Status::WARN, "$n balises <h1> trouvées — Google attend une seule par page."],
        };
        return new CheckResult(
            name: 'Structure H1', category: $this->category(),
            status: $status, message: $msg, weight: 10,
            advice: $n !== 1 ? 'Garder exactement 1 <h1>, descriptif du sujet principal.' : null,
        );
    }

    private function checkOpenGraph(PageContext $page): CheckResult
    {
        $hasOgTitle = !empty($page->queryAll('//meta[@property="og:title"]'));
        $hasOgDesc  = !empty($page->queryAll('//meta[@property="og:description"]'));
        $hasOgImage = !empty($page->queryAll('//meta[@property="og:image"]'));

        $count = (int)$hasOgTitle + (int)$hasOgDesc + (int)$hasOgImage;
        [$status, $msg] = match (true) {
            $count === 3 => [Status::PASS, 'Open Graph complet (title + description + image) — partages soignés.'],
            $count >= 1  => [Status::WARN, "Open Graph partiel ($count/3 balises) — partages sociaux ternes."],
            default      => [Status::FAIL, 'Aucune balise Open Graph — partages Facebook/Slack/LinkedIn vides.'],
        };
        return new CheckResult(
            name: 'Open Graph (partage social)', category: $this->category(),
            status: $status, message: $msg, weight: 8,
            advice: $count < 3 ? 'Ajouter og:title, og:description et og:image pour des aperçus pro lors des partages.' : null,
        );
    }
}

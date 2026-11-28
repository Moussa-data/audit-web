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

    /** Raccourcit un texte sans couper un mot en deux. */
    private function cut(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $short = mb_substr($text, 0, $max);
        $space = mb_strrpos($short, ' ');
        return rtrim($space ? mb_substr($short, 0, $space) : $short, ' ,;:—-|') . '…';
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
                before: "<head>\n  <!-- aucune balise <title> -->\n</head>",
                after:  "<head>\n  <title>[Votre activité] à [Votre ville] — [Nom de l'entreprise]</title>\n</head>",
            );
        }
        $len = mb_strlen($title);
        [$status, $msg] = match (true) {
            $len >= 30 && $len <= 65 => [Status::PASS, "Title parfait ($len caractères) : « $title »."],
            $len < 30                => [Status::WARN, "Title court ($len caractères) : « $title »."],
            default                  => [Status::WARN, "Title long ($len caractères) — risque de troncature dans Google."],
        };
        $before = $after = null;
        if ($status !== Status::PASS) {
            $before = '<title>' . $title . '</title>';
            $after  = $len < 30
                ? '<title>' . $title . ' — [Votre activité] à [Votre ville]</title>'
                : '<title>' . $this->cut($title, 60) . '</title>';
        }
        return new CheckResult(
            name: 'Balise <title>', category: $this->category(),
            status: $status, message: $msg, weight: 15,
            advice: $status !== Status::PASS ? 'Viser 30-65 caractères, avec le mot-clé principal au début.' : null,
            before: $before, after: $after,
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
                before: "<head>\n  <!-- aucune meta description -->\n</head>",
                after:  "<head>\n  <meta name=\"description\" content=\"[Votre activité] à [Votre ville] : [votre point fort]. Devis gratuit, réponse sous 24 h.\">\n</head>",
            );
        }
        $len = mb_strlen($desc);
        [$status, $msg] = match (true) {
            $len >= 70 && $len <= 160 => [Status::PASS, "Meta description bien dimensionnée ($len caractères)."],
            $len < 70                  => [Status::WARN, "Meta description courte ($len caractères) — peut être enrichie."],
            default                    => [Status::WARN, "Meta description longue ($len caractères) — sera tronquée."],
        };
        $before = $after = null;
        if ($status !== Status::PASS) {
            $esc    = htmlspecialchars($desc, ENT_QUOTES);
            $before = '<meta name="description" content="' . $esc . '">';
            $after  = $len < 70
                ? '<meta name="description" content="' . $esc . ' [Votre point fort]. Devis gratuit !">'
                : '<meta name="description" content="' . htmlspecialchars($this->cut($desc, 155), ENT_QUOTES) . '">';
        }
        return new CheckResult(
            name: 'Meta description', category: $this->category(),
            status: $status, message: $msg, weight: 12,
            advice: $status === Status::WARN ? 'Viser 70-160 caractères, terminer par un appel à l\'action.' : null,
            before: $before, after: $after,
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
        $before = $after = null;
        if ($n === 0) {
            $before = "<body>\n  <!-- aucun titre <h1> -->\n</body>";
            $after  = "<body>\n  <h1>[Votre activité] à [Votre ville]</h1>\n</body>";
        } elseif ($n > 1) {
            $t1 = trim($h1s[0]->textContent);
            $t2 = trim($h1s[1]->textContent);
            $before = "<h1>$t1</h1>\n<h1>$t2</h1>";
            $after  = "<h1>$t1</h1>   ← un seul h1 : le sujet de la page\n<h2>$t2</h2>   ← les autres deviennent des h2";
        }
        return new CheckResult(
            name: 'Structure H1', category: $this->category(),
            status: $status, message: $msg, weight: 10,
            advice: $n !== 1 ? 'Garder exactement 1 <h1>, descriptif du sujet principal.' : null,
            before: $before, after: $after,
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
        $before = $after = null;
        if ($count < 3) {
            $found  = $page->queryAll('//meta[starts-with(@property,"og:")]');
            $before = $found
                ? implode("\n", array_map(fn($n) => $page->snippet($n), $found))
                : '<!-- aucune balise Open Graph -->';
            $t = htmlspecialchars($page->title() ?: '[Titre de la page]', ENT_QUOTES);
            $d = htmlspecialchars($page->metaContent('description') ?: '[Description courte et accrocheuse]', ENT_QUOTES);
            $after = "<meta property=\"og:title\" content=\"$t\">\n"
                   . "<meta property=\"og:description\" content=\"$d\">\n"
                   . "<meta property=\"og:image\" content=\"https://{$page->host()}/partage.jpg\">  ← image 1200×630";
        }
        return new CheckResult(
            name: 'Open Graph (partage social)', category: $this->category(),
            status: $status, message: $msg, weight: 8,
            advice: $count < 3 ? 'Ajouter og:title, og:description et og:image pour des aperçus pro lors des partages.' : null,
            before: $before, after: $after,
        );
    }
}

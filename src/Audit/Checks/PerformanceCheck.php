<?php

namespace Audit\Checks;

use Audit\CheckResult;
use Audit\PageContext;
use Audit\Status;

/**
 * PerformanceCheck — temps de chargement + poids + nombre de requêtes.
 *
 * On évalue 3 sous-critères :
 *  1. Temps de réponse total (idéalement < 1000 ms, acceptable < 3000)
 *  2. Poids HTML (idéalement < 100 KB, acceptable < 500 KB)
 *  3. Nombre de ressources externes chargées (CSS, JS, images > 30 = lourd)
 */
final class PerformanceCheck implements CheckInterface
{
    public function category(): string
    {
        return 'Performance';
    }

    public function run(PageContext $page): array
    {
        return [
            $this->checkResponseTime($page),
            $this->checkPageWeight($page),
            $this->checkResourceCount($page),
        ];
    }

    private function checkResponseTime(PageContext $page): CheckResult
    {
        $ms = $page->loadTimeMs;
        [$status, $msg] = match (true) {
            $ms < 1000  => [Status::PASS, "Temps de chargement excellent ($ms ms)."],
            $ms < 3000  => [Status::WARN, "Temps de chargement correct ($ms ms) — viser < 1 s."],
            default     => [Status::FAIL, "Temps de chargement lent ($ms ms) — optimisation urgente."],
        };
        return new CheckResult(
            name:    'Temps de chargement',
            category: $this->category(),
            status:  $status,
            message: $msg,
            weight:  15,
            advice:  $status !== Status::PASS
                ? 'Activer la compression gzip, réduire les images, mettre en cache côté serveur.'
                : null,
        );
    }

    private function checkPageWeight(PageContext $page): CheckResult
    {
        $kb = (int) round($page->contentLength / 1024);
        [$status, $msg] = match (true) {
            $kb < 100  => [Status::PASS, "Page légère ($kb KB de HTML)."],
            $kb < 500  => [Status::WARN, "Page de taille moyenne ($kb KB)."],
            default    => [Status::FAIL, "Page très lourde ($kb KB) — affecte mobile et SEO."],
        };
        return new CheckResult(
            name:    'Poids de la page HTML',
            category: $this->category(),
            status:  $status,
            message: $msg,
            weight:  10,
            advice:  $status === Status::FAIL
                ? 'Minifier le HTML, externaliser les gros scripts inline, supprimer le HTML mort.'
                : null,
        );
    }

    private function checkResourceCount(PageContext $page): CheckResult
    {
        $count = count($page->queryAll('//img | //script[@src] | //link[@rel="stylesheet"]'));
        [$status, $msg] = match (true) {
            $count < 20  => [Status::PASS, "Nombre de ressources raisonnable ($count fichiers externes)."],
            $count < 50  => [Status::WARN, "Beaucoup de ressources ($count fichiers externes)."],
            default      => [Status::FAIL, "Trop de ressources ($count fichiers externes) — page surchargée."],
        };
        return new CheckResult(
            name:    'Nombre de ressources externes',
            category: $this->category(),
            status:  $status,
            message: $msg,
            weight:  8,
            advice:  $status !== Status::PASS
                ? 'Combiner les fichiers CSS/JS, utiliser des sprites ou icônes inline SVG.'
                : null,
        );
    }
}

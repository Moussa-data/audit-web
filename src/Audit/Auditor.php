<?php

namespace Audit;

use Audit\Checks\AccessibilityCheck;
use Audit\Checks\CheckInterface;
use Audit\Checks\FaviconCheck;
use Audit\Checks\HttpStatusCheck;
use Audit\Checks\MobileCheck;
use Audit\Checks\PerformanceCheck;
use Audit\Checks\PrivacyCheck;
use Audit\Checks\SecurityCheck;
use Audit\Checks\SeoCheck;

/**
 * Auditor — orchestrateur principal.
 *
 * Le flow :
 *  1. Reçoit une URL en entrée
 *  2. Délègue à PageFetcher pour télécharger et parser la page
 *  3. Fait tourner tous les Checks enregistrés
 *  4. Renvoie un Report avec tous les résultats agrégés
 *
 * Pédago — patterns à l'œuvre :
 *  - Dependency Injection : Auditor reçoit ses dépendances (Fetcher + Checks)
 *    en paramètres, au lieu de les créer en interne. Avantages : on peut
 *    facilement les mocker pour les tests, ou changer leur comportement.
 *  - Strategy : chaque Check est une stratégie d'analyse interchangeable.
 *  - Facade : Auditor cache la complexité interne derrière une méthode simple audit().
 */
final class Auditor
{
    /** @var CheckInterface[] */
    private array $checks;

    public function __construct(
        private readonly PageFetcher $fetcher = new PageFetcher(),
        ?array $checks = null,
    ) {
        // Si aucun check n'est passé, on utilise la liste par défaut.
        // C'est une "factory" implicite : facile à étendre.
        $this->checks = $checks ?? [
            new HttpStatusCheck(),
            new PerformanceCheck(),
            new SeoCheck(),
            new FaviconCheck(),
            new MobileCheck(),
            new SecurityCheck(),
            new AccessibilityCheck(),
            new PrivacyCheck(),
        ];
    }

    /**
     * Lance un audit complet sur une URL et renvoie un Report.
     *
     * @throws \RuntimeException si la page ne peut pas être récupérée
     */
    public function audit(string $url): Report
    {
        $page = $this->fetcher->fetch($url);

        $allResults = [];
        foreach ($this->checks as $check) {
            $results = $check->run($page);
            foreach ($results as $r) {
                $allResults[] = $r;
            }
        }

        return new Report($page, $allResults);
    }
}

<?php

namespace Audit\Checks;

use Audit\CheckResult;
use Audit\PageContext;

/**
 * CheckInterface — contrat pour tous les contrôles d'audit.
 *
 * Pédago : une interface définit CE QUE doit faire une classe, sans dire
 * COMMENT. Toutes les classes qui l'implémentent doivent fournir les
 * méthodes listées. Ça permet à l'Auditor de manipuler une List<CheckInterface>
 * sans savoir si c'est un SeoCheck, un SecurityCheck, etc.
 *
 * C'est le pattern "Open/Closed" : ouvert à l'extension (j'ajoute un check),
 * fermé à la modification (je ne touche pas à Auditor pour autant).
 */
interface CheckInterface
{
    /** Catégorie (Performance, SEO, Mobile, Sécurité, Accessibilité, Vie privée). */
    public function category(): string;

    /** Exécute le check et retourne 1+ résultats. */
    public function run(PageContext $page): array; // CheckResult[]
}

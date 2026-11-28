<?php

namespace Audit\Checks;

use Audit\CheckResult;
use Audit\PageContext;
use Audit\Status;

/**
 * HttpStatusCheck — la page répond-elle correctement ?
 *
 * Chaque réponse HTTP porte un code à 3 chiffres :
 *  - 2xx : tout va bien (200 = OK)
 *  - 4xx : erreur côté visiteur (404 = page introuvable, 403 = interdit)
 *  - 5xx : erreur côté serveur (500 = le site plante)
 *
 * Une page en erreur ne doit pas pouvoir obtenir une bonne note :
 * ce critère a donc un poids très fort.
 */
final class HttpStatusCheck implements CheckInterface
{
    public function category(): string
    {
        return 'Disponibilité';
    }

    public function run(PageContext $page): array
    {
        $code = $page->statusCode;

        // Logique écrite par Moussa 🎓
        [$status, $msg] = match (true) {
            $code >= 200 && $code < 300 => [Status::PASS, "Page accessible (HTTP $code)."],
            $code >= 400                => [Status::FAIL, "La page renvoie une erreur (HTTP $code)."],
            default                     => [Status::WARN, "Réponse inhabituelle (HTTP $code)."],
        };

        return [new CheckResult(
            name:     'Code de réponse HTTP',
            category: $this->category(),
            status:   $status,
            message:  $msg,
            weight:   40,
            advice:   $status === Status::PASS
                ? null
                : 'Vérifier que l\'adresse est correcte et que le serveur fonctionne : un visiteur (et Google) voit ici une page d\'erreur.',
        )];
    }
}

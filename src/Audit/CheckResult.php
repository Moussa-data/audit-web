<?php

namespace Audit;

/**
 * CheckResult — résultat d'un check (immuable).
 *
 * Pédago : c'est ce qu'on appelle un Value Object — une classe sans
 * comportement complexe, juste pour transporter des données nommées.
 * Le mot-clé "readonly" (PHP 8.1+) empêche la modification après création :
 * une fois construit, le résultat ne change plus → moins de bugs.
 *
 * Le constructeur "promoted properties" (PHP 8.0+) déclare et assigne
 * les propriétés en une seule ligne. Plus court qu'avant.
 */
final class CheckResult
{
    public function __construct(
        public readonly string $name,        // ex: "HTTPS activé"
        public readonly string $category,    // ex: "Sécurité"
        public readonly Status $status,
        public readonly string $message,     // ex: "Le site utilise HTTPS ✓"
        public readonly int    $weight = 10, // poids du critère dans le score global
        public readonly ?string $advice = null, // conseil actionnable optionnel
        public readonly ?string $before = null, // extrait de code AVANT (trouvé sur le site)
        public readonly ?string $after  = null, // le même extrait APRÈS correction
    ) {}

    /**
     * Points obtenus pour ce check (entre 0 et $weight).
     * Sert au calcul du score global dans Report.
     */
    public function score(): float
    {
        return $this->weight * $this->status->scoreMultiplier();
    }
}

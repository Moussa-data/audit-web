<?php

namespace Audit;

/**
 * Status — résultat d'un check d'audit.
 *
 * Pédago : un enum en PHP 8.1+ remplace les vieilles "constantes magiques"
 * (genre const STATUS_PASS = 'pass'). C'est typé, autocomplété par l'IDE,
 * et impossible de passer une valeur inattendue.
 *
 * Chaque valeur a aussi des helpers (label FR + couleur) pour l'affichage.
 */
enum Status: string
{
    case PASS = 'pass';   // 🟢 critère respecté
    case WARN = 'warn';   // 🟡 critère partiellement respecté ou améliorable
    case FAIL = 'fail';   // 🔴 critère non respecté
    case INFO = 'info';   // ℹ️ information neutre (pas de scoring)

    /** Label FR à afficher */
    public function label(): string
    {
        return match ($this) {
            self::PASS => 'OK',
            self::WARN => 'À améliorer',
            self::FAIL => 'À corriger',
            self::INFO => 'Info',
        };
    }

    /** Score multiplicateur : PASS = 1, WARN = 0.5, FAIL = 0, INFO = neutre */
    public function scoreMultiplier(): float
    {
        return match ($this) {
            self::PASS => 1.0,
            self::WARN => 0.5,
            self::FAIL => 0.0,
            self::INFO => 1.0, // info ne pénalise pas
        };
    }

    /** Couleur CSS (palette EcoRide) */
    public function color(): string
    {
        return match ($this) {
            self::PASS => '#16a34a', // vert
            self::WARN => '#f59e0b', // orange
            self::FAIL => '#ef4444', // rouge
            self::INFO => '#6b7280', // gris
        };
    }

    /** Emoji compact pour l'affichage */
    public function icon(): string
    {
        return match ($this) {
            self::PASS => '✓',
            self::WARN => '⚠',
            self::FAIL => '✗',
            self::INFO => 'i',
        };
    }
}

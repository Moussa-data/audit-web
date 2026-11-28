<?php

namespace Audit;

/**
 * Report — résultats agrégés d'un audit + calculs de score.
 *
 * Centralise :
 *  - Le PageContext (URL, métadonnées de la page auditée)
 *  - La liste de tous les CheckResult
 *  - Le score global (0-100) et le grade (A-E)
 *  - Le groupement par catégorie pour l'affichage
 */
final class Report
{
    /**
     * @param CheckResult[] $results
     */
    public function __construct(
        public readonly PageContext $page,
        public readonly array $results,
    ) {}

    /**
     * Score global sur 100. On fait la somme des points obtenus rapportée
     * à la somme des points possibles, en ignorant les checks INFO (poids nul).
     */
    public function globalScore(): int
    {
        $earned = 0.0;
        $max    = 0.0;
        foreach ($this->results as $r) {
            if ($r->status === Status::INFO) {
                continue; // info ne compte pas dans le score
            }
            $earned += $r->score();
            $max    += $r->weight;
        }
        if ($max === 0.0) {
            return 0;
        }
        $score = (int) round(($earned / $max) * 100);

        // Une page en erreur (404, 500...) n'est pas consultable : même si
        // le reste est bien fait, elle ne peut pas dépasser 30/100 (note E).
        if ($this->page->statusCode >= 400) {
            $score = min($score, 30);
        }
        return $score;
    }

    /**
     * Grade A → E selon le score global.
     * Inspiré de Yellow Lab Tools / WebPageTest.
     */
    public function grade(): string
    {
        return match (true) {
            $this->globalScore() >= 90 => 'A',
            $this->globalScore() >= 75 => 'B',
            $this->globalScore() >= 60 => 'C',
            $this->globalScore() >= 40 => 'D',
            default                    => 'E',
        };
    }

    /**
     * Synthèse textuelle pour expliquer le grade à un non-tech.
     */
    public function gradeLabel(): string
    {
        return match ($this->grade()) {
            'A' => 'Excellent — site très bien optimisé',
            'B' => 'Bon — quelques optimisations possibles',
            'C' => 'Correct — gains importants à aller chercher',
            'D' => 'Insuffisant — refonte/amélioration recommandée',
            default => 'Critique — refonte nécessaire',
        };
    }

    /**
     * Compte les résultats par statut (pour le badge de tête).
     * @return array{pass:int,warn:int,fail:int,info:int}
     */
    public function countByStatus(): array
    {
        $counts = ['pass' => 0, 'warn' => 0, 'fail' => 0, 'info' => 0];
        foreach ($this->results as $r) {
            $counts[$r->status->value]++;
        }
        return $counts;
    }

    /**
     * Groupe les résultats par catégorie pour l'affichage.
     * @return array<string, CheckResult[]>
     */
    public function groupedByCategory(): array
    {
        $out = [];
        foreach ($this->results as $r) {
            $out[$r->category][] = $r;
        }
        return $out;
    }

    /**
     * Score par catégorie (pour des mini-jauges).
     * @return array<string, int>
     */
    public function scoreByCategory(): array
    {
        $earned = [];
        $max    = [];
        foreach ($this->results as $r) {
            $cat = $r->category;
            $earned[$cat] = ($earned[$cat] ?? 0) + ($r->status === Status::INFO ? 0 : $r->score());
            $max[$cat]    = ($max[$cat]    ?? 0) + ($r->status === Status::INFO ? 0 : $r->weight);
        }
        $out = [];
        foreach ($earned as $cat => $val) {
            $out[$cat] = $max[$cat] > 0 ? (int) round(($val / $max[$cat]) * 100) : 0;
        }
        return $out;
    }
}

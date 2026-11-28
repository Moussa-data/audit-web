<?php

namespace Audit;

/**
 * RateLimiter — limite le nombre d'audits par visiteur (anti-spam).
 *
 * Principe du "carnet de passage" :
 *  - chaque visiteur (reconnu par son IP) a un petit fichier JSON
 *    qui contient l'heure (en secondes) de chacun de ses audits ;
 *  - à chaque nouvelle demande, on efface les passages de plus d'une heure,
 *    puis on compte ce qui reste ;
 *  - 10 passages ou plus → refusé.
 *
 * L'IP est "hachée" (sha256) avant de servir de nom de fichier :
 * on ne stocke jamais l'adresse IP en clair (bonne pratique RGPD).
 */
final class RateLimiter
{
    public function __construct(
        private readonly string $dossier,          // où ranger les carnets
        private readonly int    $maxAudits = 10,   // audits autorisés...
        private readonly int    $fenetre   = 3600, // ...par fenêtre d'1 heure
    ) {}

    /**
     * Enregistre un passage si c'est autorisé.
     *
     * @return int 0 si l'audit est autorisé, sinon le nombre de secondes à attendre
     */
    public function enregistrer(string $ip): int
    {
        if (!is_dir($this->dossier)) {
            mkdir($this->dossier, 0775, true);
        }
        $fichier = $this->dossier . '/' . hash('sha256', $ip) . '.json';

        // flock : si 2 requêtes arrivent en même temps, la 2e attend que
        // la 1re ait fini d'écrire → le carnet n'est jamais corrompu.
        $fh = fopen($fichier, 'c+');
        if ($fh === false) {
            return 0; // en cas de souci disque, on ne bloque pas le visiteur
        }
        flock($fh, LOCK_EX);

        $passages   = json_decode((string) stream_get_contents($fh), true) ?: [];
        $maintenant = time();

        // 1️⃣ On garde seulement les passages de la dernière heure (écrit par Moussa 🎓)
        $passages = array_values(array_filter($passages, fn($heure) => $heure > $maintenant - $this->fenetre));

        // 2️⃣ Si déjà 10 passages ou plus → refusé (écrit par Moussa 🎓)
        if (count($passages) >= $this->maxAudits) {
            flock($fh, LOCK_UN);
            fclose($fh);
            // Temps à attendre = jusqu'à ce que le plus ancien passage ait 1 heure
            return max(1, min($passages) + $this->fenetre - $maintenant);
        }

        // Autorisé : on note ce passage dans le carnet
        $passages[] = $maintenant;
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($passages));
        flock($fh, LOCK_UN);
        fclose($fh);

        return 0;
    }
}

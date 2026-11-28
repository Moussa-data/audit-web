<?php
/**
 * autoload.php — Autoloader PSR-4 maison
 *
 * Pédago : un autoloader transforme un nom de classe ("Audit\Auditor")
 * en chemin de fichier ("src/Audit/Auditor.php") et le require automatiquement.
 *
 * On enregistre une fonction via spl_autoload_register : PHP l'appellera
 * dès qu'il rencontrera une classe inconnue. Plus besoin de require partout.
 *
 * Convention PSR-4 (standard PHP) :
 *  - chaque "\" du namespace devient un "/" dans le chemin
 *  - on map un préfixe de namespace à un dossier racine
 *  - le nom de la classe = nom du fichier
 */

spl_autoload_register(function (string $class): void {
    // Préfixe du namespace qu'on gère ("Audit\")
    $prefix  = 'Audit\\';
    // Dossier de base correspondant
    $baseDir = __DIR__ . '/src/Audit/';

    // Le namespace de la classe commence-t-il par "Audit\" ?
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return; // pas pour nous, on laisse les autres autoloaders gérer
    }

    // Audit\Checks\SeoCheck  →  Checks/SeoCheck
    $relativeClass = substr($class, $len);

    // Checks/SeoCheck  →  /chemin/absolu/src/Audit/Checks/SeoCheck.php
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($file)) {
        require_once $file;
    }
});

<?php
/**
 * public/index.php — Front controller (point d'entrée unique).
 *
 * Flow :
 *  - GET  ?         → on affiche le formulaire d'URL
 *  - POST /         → on lance l'audit et on affiche le rapport
 */

declare(strict_types=1);

require_once __DIR__ . '/../autoload.php';

use Audit\Auditor;
use Audit\RateLimiter;

// État de la page
$audit    = null;     // Audit\Report si POST réussi
$urlInput = '';
$error    = null;

// Dossier d'installation du site : "" à la racine, "/audit" si le site vit
// sur moussa.alwaysdata.net/audit. Tous les liens internes s'appuient dessus.
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');

// Cache busting du CSS — le fichier est dans public/assets/ (même niveau qu'index.php)
$cssPath = __DIR__ . '/assets/style.css';
$cssVer  = file_exists($cssPath) ? filemtime($cssPath) : 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $urlInput = trim($_POST['url'] ?? '');

    // Anti-spam : 10 audits maximum par visiteur et par heure
    $limiteur = new RateLimiter(__DIR__ . '/../storage/ratelimit');
    $attente  = $limiteur->enregistrer($_SERVER['REMOTE_ADDR'] ?? 'inconnu');

    if ($attente > 0) {
        $minutes = (int) ceil($attente / 60);
        $error = "Tu as lancé beaucoup d'audits en peu de temps. "
               . "Réessaie dans $minutes minute" . ($minutes > 1 ? 's' : '') . " 🙂";
    } else {
        try {
            $auditor = new Auditor();
            $audit   = $auditor->audit($urlInput);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Audit Web — Score ton site en 30 sec | Moussa WANE CAMARA</title>
  <meta name="description" content="Audit gratuit en 30 sec : performance, SEO, mobile, sécurité, accessibilité, RGPD. Note sur 100 + recommandations actionnables." />
  <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'><circle cx='12' cy='12' r='10' fill='%2316a34a'/><path d='M9 12l2 2 4-4' stroke='white' stroke-width='2.5' fill='none' stroke-linecap='round' stroke-linejoin='round'/></svg>" />
  <link rel="stylesheet" href="<?= $base ?>/assets/style.css?v=<?= $cssVer ?>" />
</head>
<body>

<header class="topbar">
  <div class="container topbar-inner">
    <a href="<?= $base ?>/" class="brand">
      <svg width="26" height="26" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <circle cx="12" cy="12" r="10" fill="currentColor"/>
        <path d="M9 12l2 2 4-4" stroke="white" stroke-width="2.5" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
      </svg>
      <span>Audit<strong>Web</strong></span>
    </a>
    <a href="https://moussa-wanecamara.netlify.app" class="topbar-link" target="_blank" rel="noopener">
      Portfolio →
    </a>
  </div>
</header>

<main class="container main">

  <?php if ($audit === null && $error === null): ?>
    <!-- ============= LANDING (formulaire) ============= -->
    <section class="hero">
      <h1>Audite ton site web<br><span class="hero-accent">en 30 secondes</span></h1>
      <p class="hero-sub">
        6 critères analysés : performance, SEO, mobile, sécurité, accessibilité, RGPD.
        Score sur 100 + recommandations actionnables. <strong>100 % gratuit</strong>,
        sans inscription.
      </p>

      <form method="POST" action="" class="audit-form" autocomplete="off">
        <label for="url" class="sr-only">URL du site à auditer</label>
        <input
          type="text"
          id="url"
          name="url"
          placeholder="https://exemple.fr"
          required
          autofocus
          value="<?= htmlspecialchars($urlInput) ?>"
        />
        <button type="submit" class="btn">Lancer l'audit</button>
      </form>

      <ul class="badges">
        <li><span class="dot"></span> Performance</li>
        <li><span class="dot"></span> SEO</li>
        <li><span class="dot"></span> Mobile</li>
        <li><span class="dot"></span> Sécurité</li>
        <li><span class="dot"></span> Accessibilité</li>
        <li><span class="dot"></span> RGPD</li>
      </ul>
    </section>

  <?php elseif ($error !== null): ?>
    <!-- ============= ERREUR ============= -->
    <section class="error-card">
      <h2>⚠ Audit impossible</h2>
      <p><?= htmlspecialchars($error) ?></p>
      <a href="<?= $base ?>/" class="btn btn-ghost">← Réessayer avec une autre URL</a>
    </section>

  <?php else: /* audit présent */ ?>
    <!-- ============= RAPPORT ============= -->
    <?php $score = $audit->globalScore(); $grade = $audit->grade(); $counts = $audit->countByStatus(); ?>

    <section class="report-head">
      <div class="report-toolbar">
        <a href="<?= $base ?>/" class="back-link">← Nouvel audit</a>
        <button type="button" class="btn-print" onclick="window.print()" aria-label="Télécharger le rapport en PDF">
          📄 Télécharger en PDF
        </button>
      </div>
      <p class="report-url">
        URL auditée :
        <a href="<?= htmlspecialchars($audit->page->url) ?>" target="_blank" rel="noopener">
          <?= htmlspecialchars($audit->page->url) ?>
        </a>
        <span class="report-meta">
          (HTTP <?= $audit->page->statusCode ?> · <?= $audit->page->loadTimeMs ?> ms ·
          <?= round($audit->page->contentLength / 1024) ?> KB)
        </span>
      </p>

      <div class="score-card score-card-<?= strtolower($grade) ?>">
        <div class="score-number">
          <strong><?= $score ?></strong><span>/100</span>
        </div>
        <div class="score-grade">
          <span class="grade-letter"><?= $grade ?></span>
          <span class="grade-label"><?= htmlspecialchars($audit->gradeLabel()) ?></span>
        </div>
        <ul class="score-counts">
          <li class="count-pass"><strong><?= $counts['pass'] ?></strong> OK</li>
          <li class="count-warn"><strong><?= $counts['warn'] ?></strong> À améliorer</li>
          <li class="count-fail"><strong><?= $counts['fail'] ?></strong> À corriger</li>
        </ul>
      </div>
    </section>

    <section class="categories">
      <?php foreach ($audit->scoreByCategory() as $cat => $catScore): ?>
        <div class="cat-card">
          <h3><?= htmlspecialchars($cat) ?></h3>
          <div class="cat-meter">
            <div class="cat-meter-fill" style="width: <?= $catScore ?>%"></div>
          </div>
          <span class="cat-score"><?= $catScore ?>/100</span>
        </div>
      <?php endforeach; ?>
    </section>

    <?php foreach ($audit->groupedByCategory() as $cat => $items): ?>
      <section class="cat-detail">
        <h2><?= htmlspecialchars($cat) ?></h2>
        <ul class="check-list">
          <?php foreach ($items as $r): ?>
            <li class="check check-<?= $r->status->value ?>">
              <span class="check-icon" aria-label="<?= htmlspecialchars($r->status->label()) ?>">
                <?= $r->status->icon() ?>
              </span>
              <div class="check-body">
                <strong class="check-name"><?= htmlspecialchars($r->name) ?></strong>
                <p class="check-msg"><?= htmlspecialchars($r->message) ?></p>
                <?php if ($r->advice): ?>
                  <p class="check-advice">💡 <?= htmlspecialchars($r->advice) ?></p>
                <?php endif; ?>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endforeach; ?>

    <section class="cta">
      <h2>Tu veux que je t'aide à corriger tout ça ?</h2>
      <p>Je suis Moussa, développeur web freelance à Vaucresson (92). Je fais des refontes claires, rapides, qui transforment ton site en machine à leads.</p>
      <a href="https://moussa-wanecamara.netlify.app#contact" class="btn">Discuter de mon site</a>
    </section>
  <?php endif; ?>

</main>

<footer class="footer">
  <div class="container">
    <p>
      Audit Web · projet open-source ·
      conçu par <a href="https://moussa-wanecamara.netlify.app">Moussa WANE CAMARA</a>
      © <?= date('Y') ?>
    </p>
  </div>
</footer>

</body>
</html>

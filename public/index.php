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

/** Cherche un résultat par son nom (ex : "Balise <title>"). */
function findResult(\Audit\Report $report, string $name): ?\Audit\CheckResult
{
    foreach ($report->results as $r) {
        if ($r->name === $name) {
            return $r;
        }
    }
    return null;
}

/** Extrait le texte d'une balise <title> ou d'un attribut content="" dans un exemple "après". */
function textFromCode(?string $code, string $pattern): ?string
{
    if ($code && preg_match($pattern, $code, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES);
    }
    return null;
}

/**
 * Cherche une vraie image sur le site audité, pour l'aperçu de partage :
 *  1. l'image de partage déclarée (og:image), si elle existe ;
 *  2. sinon le logo (une <img> dont le nom, le alt ou la classe contient "logo") ;
 *  3. sinon la première photo (jpg, png, webp) de la page.
 * Renvoie une URL absolue en http(s), ou null si rien ne convient.
 */
function siteImage(\Audit\PageContext $page, bool $ogOnly = false): ?string
{
    $candidates = [];
    foreach ($page->queryAll('//meta[@property="og:image"]/@content') as $attr) {
        $candidates[] = $attr->nodeValue;
    }
    if (!$ogOnly) {
        $imgs = $page->queryAll('//img[@src]');
        foreach ($imgs as $img) {
            $hint = strtolower($img->getAttribute('src') . ' ' . $img->getAttribute('alt') . ' ' . $img->getAttribute('class'));
            if (str_contains($hint, 'logo')) {
                $candidates[] = $img->getAttribute('src');
            }
        }
        foreach ($imgs as $img) {
            if (preg_match('/\.(jpe?g|png|webp)(\?|$)/i', $img->getAttribute('src'))) {
                $candidates[] = $img->getAttribute('src');
            }
        }
    }
    foreach ($candidates as $src) {
        $url = \Audit\UrlGuard::absolute((string) $src, $page->url);
        if ($url && preg_match('#^https?://#i', $url)) {
            return $url;
        }
    }
    return null;
}

/** Coupe un texte comme le fait Google dans ses résultats. */
function serp(string $text, int $max): string
{
    return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max)) . '…' : $text;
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

        <?php if ($cat === 'SEO'):
            $rTitle = findResult($audit, 'Balise <title>');
            $rDesc  = findResult($audit, 'Meta description');
            $rOg    = findResult($audit, 'Open Graph (partage social)');
            $host   = $audit->page->host();

            // AVANT : ce que Google et les réseaux sociaux voient aujourd'hui
            $titleNow = $audit->page->title();
            $descNow  = $audit->page->metaContent('description');
            $ogTitle  = $audit->page->queryAll('//meta[@property="og:title"]');
            $ogImage  = $audit->page->queryAll('//meta[@property="og:image"]');

            // APRÈS : on reprend les exemples corrigés des vérifications
            $titleAfter = textFromCode($rTitle?->after, '#<title>(.*?)</title>#s') ?? $titleNow;
            $descAfter  = textFromCode($rDesc?->after, '#content="(.*?)"#s') ?? $descNow;

            $imgNow   = siteImage($audit->page, true);   // image de partage actuelle
            $imgAfter = siteImage($audit->page);         // meilleure image trouvée sur le site

            $showGoogle = ($rTitle && $rTitle->before !== null) || ($rDesc && $rDesc->before !== null);
            $showSocial = $rOg && $rOg->before !== null;
        ?>
          <?php if (!$showGoogle): ?>
            <div class="preview-block">
              <h3 class="preview-title">👁️ Votre site dans les résultats Google</h3>
              <span class="compare-label label-after">✅ Déjà optimisé</span>
              <div class="serp serp-single">
                <span class="serp-url"><?= htmlspecialchars($host) ?></span>
                <span class="serp-title"><?= htmlspecialchars(serp((string) $titleNow, 60)) ?></span>
                <span class="serp-desc"><?= htmlspecialchars(serp((string) $descNow, 160)) ?></span>
              </div>
            </div>
          <?php else: ?>
            <div class="preview-block">
              <h3 class="preview-title">👁️ Votre site dans les résultats Google</h3>
              <div class="compare-grid">
                <div class="compare-col">
                  <span class="compare-label label-before">❌ Aujourd'hui</span>
                  <div class="serp">
                    <span class="serp-url"><?= htmlspecialchars($host) ?></span>
                    <span class="serp-title"><?= htmlspecialchars($titleNow ? serp($titleNow, 60) : $host) ?></span>
                    <span class="serp-desc <?= $descNow ? '' : 'serp-missing' ?>">
                      <?= htmlspecialchars($descNow ? serp($descNow, 160) : 'Aucune description : Google affiche un morceau de texte pris au hasard dans la page…') ?>
                    </span>
                  </div>
                </div>
                <div class="compare-col">
                  <span class="compare-label label-after">✅ Après correction</span>
                  <div class="serp">
                    <span class="serp-url"><?= htmlspecialchars($host) ?></span>
                    <span class="serp-title"><?= htmlspecialchars(serp((string) $titleAfter, 60)) ?></span>
                    <span class="serp-desc"><?= htmlspecialchars(serp((string) $descAfter, 160)) ?></span>
                  </div>
                </div>
              </div>
              <p class="preview-note">Les textes entre [crochets] sont à remplacer par les vraies informations de l'entreprise.</p>
            </div>
          <?php endif; ?>

          <?php if (!$showSocial):
              $ogT = $audit->page->queryAll('//meta[@property="og:title"]/@content');
              $ogD = $audit->page->queryAll('//meta[@property="og:description"]/@content');
          ?>
            <div class="preview-block">
              <h3 class="preview-title">💬 Votre site partagé sur LinkedIn, Facebook, WhatsApp…</h3>
              <span class="compare-label label-after">✅ Déjà optimisé</span>
              <div class="social-card social-single">
                <?php if ($imgNow): ?>
                  <img class="social-photo" src="<?= htmlspecialchars($imgNow) ?>" alt="Image de partage du site" loading="lazy" referrerpolicy="no-referrer">
                <?php endif; ?>
                <div class="social-body">
                  <span class="social-host"><?= htmlspecialchars($host) ?></span>
                  <span class="social-title"><?= htmlspecialchars(serp((string) ($ogT[0]->nodeValue ?? $titleNow), 70)) ?></span>
                  <span class="social-desc"><?= htmlspecialchars(serp((string) ($ogD[0]->nodeValue ?? $descNow), 110)) ?></span>
                </div>
              </div>
            </div>
          <?php else: ?>
            <div class="preview-block">
              <h3 class="preview-title">💬 Votre site partagé sur LinkedIn, Facebook, WhatsApp…</h3>
              <div class="compare-grid">
                <div class="compare-col">
                  <span class="compare-label label-before">❌ Aujourd'hui</span>
                  <div class="social-card">
                    <?php if ($imgNow): ?>
                      <img class="social-photo" src="<?= htmlspecialchars($imgNow) ?>" alt="Image de partage actuelle" loading="lazy" referrerpolicy="no-referrer">
                    <?php else: ?>
                      <div class="social-img social-img-empty">Aucune image</div>
                    <?php endif; ?>
                    <div class="social-body">
                      <span class="social-host"><?= htmlspecialchars($host) ?></span>
                      <span class="social-title"><?= htmlspecialchars($ogTitle ? 'Titre présent' : 'Titre deviné par le réseau social') ?></span>
                    </div>
                  </div>
                </div>
                <div class="compare-col">
                  <span class="compare-label label-after">✅ Après correction</span>
                  <div class="social-card">
                    <?php if ($imgAfter): ?>
                      <img class="social-photo" src="<?= htmlspecialchars($imgAfter) ?>" alt="Image du site utilisée pour le partage" loading="lazy" referrerpolicy="no-referrer">
                    <?php else: ?>
                      <div class="social-img social-img-ok">Votre photo ou logo<br><small>1200 × 630 px</small></div>
                    <?php endif; ?>
                    <div class="social-body">
                      <span class="social-host"><?= htmlspecialchars($host) ?></span>
                      <span class="social-title"><?= htmlspecialchars(serp((string) ($titleNow ?: $titleAfter), 70)) ?></span>
                      <span class="social-desc"><?= htmlspecialchars(serp((string) ($descNow ?: $descAfter), 110)) ?></span>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          <?php endif; ?>
        <?php endif; ?>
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
                <?php if ($r->before !== null && $r->after !== null): ?>
                  <details class="code-compare">
                    <summary>Voir le code avant / après</summary>
                    <div class="compare-grid">
                      <div class="compare-col">
                        <span class="compare-label label-before">❌ Avant</span>
                        <pre class="code"><code><?= htmlspecialchars($r->before) ?></code></pre>
                      </div>
                      <div class="compare-col">
                        <span class="compare-label label-after">✅ Après</span>
                        <pre class="code"><code><?= htmlspecialchars($r->after) ?></code></pre>
                      </div>
                    </div>
                  </details>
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

<script>
  // PDF : on déplie tous les "code avant / après" avant l'impression
  window.addEventListener('beforeprint', () => {
    document.querySelectorAll('details.code-compare').forEach(d => d.open = true);
  });
</script>
</body>
</html>

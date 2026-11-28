<?php

namespace Audit;

/**
 * Mockup — "votre site, en mieux".
 *
 * On reprend le VRAI site du prospect (ses couleurs, sa police, son logo,
 * son menu, ses sections, ses photos, ses avis, son adresse, ses horaires)
 * et on le remet en page dans un design moderne. Aucun texte inventé :
 * une section sans contenu n'est simplement pas affichée.
 *
 * La page est affichée dans une <iframe srcdoc sandbox> (styles isolés,
 * aucun script autorisé). 3 variantes, activées par une classe sur <html> :
 *   theme-clair · theme-sombre · theme-marque
 *
 * Sécurité : tout texte venant du site audité passe par e().
 */
final class Mockup
{
    public function __construct(private readonly SiteProfile $p) {}

    public function html(): string
    {
        $p = $this->p;

        // ---- Couleurs et police du site
        $primary   = $p->palette[0] ?? '#2563eb';
        $secondary = $p->palette[1] ?? $this->shade($primary, -0.45);
        $onPrimary = $this->isLight($primary) ? '#111827' : '#ffffff';
        $font      = $p->font ? $this->e($p->font) : null;
        $fontLink  = $font ? '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=' . rawurlencode($p->font) . ':wght@400;600;800&display=swap">' : '';
        $fontCss   = $font ? "'{$font}', " : '';

        // ---- En-tête : logo + menu + bouton
        $brand = $p->logo
            ? '<img class="logo' . ($p->logoIsLight ? ' logo-light' : '') . '" src="' . $this->e($p->logo) . '" alt="' . $this->e($p->name) . '" referrerpolicy="no-referrer">'
            : '<span class="brand-name">' . $this->e($p->name) . '</span>';
        $nav = implode('', array_map(fn($t) => '<a>' . $this->e($t) . '</a>', array_slice(array_values(array_filter($p->nav, fn($t) => mb_strlen($t) <= 24)), 0, 4)));
        $cta = $p->phone ? '<a class="btn">☎ ' . $this->e($p->phone) . '</a>' : '<a class="btn">Contact</a>';

        // ---- Bandeau d'infos pratiques (seulement ce qui existe)
        $infos = array_filter([
            $p->address ? '📍 ' . $this->e($p->address) : null,
            $p->hours   ? '🕒 ' . $this->e($p->hours)   : null,
            $p->email   ? '✉ ' . $this->e($p->email)    : null,
        ]);
        $topbar = $infos ? '<div class="topbar"><div class="wrap">' . implode('<span class="sep">·</span>', $infos) . '</div></div>' : '';

        // ---- Héros : grande photo du site en fond
        $heroBg   = $p->photo ? ' style="--hero-img:url(\'' . $this->e($p->photo) . '\')"' : '';
        $heroCls  = $p->photo ? 'hero has-photo' : 'hero';
        $lead     = $p->description ? '<p class="lead">' . $this->e($p->description) . '</p>' : '';
        $heroCtas = '<div class="ctas">'
                  . ($p->phone ? '<a class="btn btn-lg">☎ Appeler le ' . $this->e($p->phone) . '</a>' : '')
                  . '<a class="btn btn-lg btn-ghost">Demander un devis</a></div>';

        // ---- Les vraies sections, en alternance image / texte
        $sectionsHtml = '';
        foreach ($p->sections as $i => $s) {
            $items = $s['items']
                ? '<ul class="checks">' . implode('', array_map(fn($it) => '<li>' . $this->e($it) . '</li>', $s['items'])) . '</ul>'
                : '';
            $text  = $s['text'] !== '' ? '<p>' . $this->e($s['text']) . '</p>' : '';
            $media = $s['image']
                ? '<div class="media"><img src="' . $this->e($s['image']) . '" alt="" referrerpolicy="no-referrer"></div>'
                : '';
            $cls = 'block' . ($media ? ' with-media' : ' no-media') . ($i % 2 ? ' reverse' : '') . ($i % 2 ? ' alt' : '');
            $sectionsHtml .= '<section class="' . $cls . '"><div class="wrap">'
                . $media
                . '<div class="copy"><span class="eyebrow">' . sprintf('%02d', $i + 1) . '</span><h2>' . $this->e($this->titleCase($s['title'])) . '</h2>' . $text . $items . '</div>'
                . '</div></section>';
        }

        // ---- Galerie de leurs photos
        $galleryHtml = '';
        if (count($p->gallery) >= 3) {
            $imgs = implode('', array_map(
                fn($src) => '<img src="' . $this->e($src) . '" alt="" referrerpolicy="no-referrer">',
                array_slice($p->gallery, 0, 6)
            ));
            $galleryHtml = '<section class="gallery"><div class="wrap"><h2>En images</h2><div class="grid-photos">' . $imgs . '</div></div></section>';
        }

        // ---- Avis clients
        $reviewsHtml = '';
        if ($p->reviews) {
            $cards = implode('', array_map(fn($r) => '<blockquote><span class="stars">★★★★★</span>' . $this->e($r) . '</blockquote>', $p->reviews));
            $reviewsHtml = '<section class="reviews"><div class="wrap"><h2>Ils nous ont fait confiance</h2><div class="grid-reviews">' . $cards . '</div></div></section>';
        }

        // ---- Contact
        $contactLines = array_filter([
            $p->phone   ? '<li><b>Téléphone</b>' . $this->e($p->phone) . '</li>'   : null,
            $p->email   ? '<li><b>E-mail</b>' . $this->e($p->email) . '</li>'      : null,
            $p->address ? '<li><b>Adresse</b>' . $this->e($p->address) . '</li>'  : null,
            $p->hours   ? '<li><b>Horaires</b>' . $this->e($p->hours) . '</li>'    : null,
        ]);
        $contactHtml = '<section class="contact"><div class="wrap"><div><h2>Parlons de votre projet</h2>'
            . '<p class="contact-sub">Réponse rapide, devis clair.</p></div>'
            . ($contactLines ? '<ul class="contact-list">' . implode('', $contactLines) . '</ul>' : '')
            . '</div></section>';

        $footerNav = implode(' · ', array_map(fn($t) => $this->e($t), array_slice($p->nav, 0, 6)));
        $name      = $this->e($p->name);
        $headline  = $this->e($p->headline);
        $primaryE  = $this->e($primary);
        $secondE   = $this->e($secondary);

        return <<<HTML
<!DOCTYPE html>
<html lang="fr" class="theme-clair">
<head>
<meta charset="UTF-8">
{$fontLink}
<style>
  :root { --primary:{$primaryE}; --secondary:{$secondE}; --on-primary:{$onPrimary}; }
  .theme-clair  { --bg:#ffffff; --bg-alt:#f6f7f9; --text:#111827; --muted:#4b5563; --line:#e5e7eb; --head:#ffffff; --card:#ffffff; }
  .theme-sombre { --bg:#0d1117; --bg-alt:#151b24; --text:#f3f4f6; --muted:#9ca3af; --line:#232b36; --head:#0d1117; --card:#151b24; }
  .theme-marque { --bg:#ffffff; --bg-alt:color-mix(in srgb, var(--primary) 8%, #fff); --text:#111827; --muted:#4b5563; --line:color-mix(in srgb, var(--primary) 20%, #fff); --head:var(--secondary); --card:#ffffff; }

  * { box-sizing:border-box; margin:0; padding:0; }
  body { font-family: {$fontCss}-apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; background:var(--bg); color:var(--text); font-size:16px; line-height:1.6; -webkit-font-smoothing:antialiased; }
  a { color:inherit; text-decoration:none; }
  img { display:block; }
  .wrap { max-width:1120px; margin:0 auto; padding:0 32px; }
  .tag { position:fixed; bottom:12px; left:12px; z-index:9; background:rgba(17,24,39,.85); color:#fff; font-size:11px; padding:4px 10px; border-radius:999px; }

  /* Bandeau infos + en-tête */
  .topbar { background:var(--secondary); color:#fff; font-size:13px; }
  .topbar .wrap { display:flex; flex-wrap:wrap; gap:6px 10px; padding-top:8px; padding-bottom:8px; opacity:.92; }
  .sep { opacity:.5; }
  header { background:var(--head); border-bottom:1px solid var(--line); position:sticky; top:0; z-index:5; }
  .theme-marque header { color:#fff; border:0; }
  header .wrap { display:flex; align-items:center; gap:32px; height:78px; }
  .brand-name { font-weight:800; font-size:21px; letter-spacing:-.02em; }
  .logo { height:46px; width:auto; max-width:210px; object-fit:contain; }
  .logo-light { background:#111827; padding:6px 10px; border-radius:8px; }
  .theme-sombre .logo-light, .theme-marque .logo-light { background:transparent; }
  .theme-sombre .logo:not(.logo-light), .theme-marque .logo:not(.logo-light) { background:#fff; padding:6px 12px; border-radius:10px; height:52px; }
  nav { display:flex; gap:22px; margin-left:auto; font-size:14.5px; font-weight:500; color:var(--muted); min-width:0; overflow:hidden; }
  nav a { white-space:nowrap; }
  .theme-marque nav { color:rgba(255,255,255,.85); }
  .btn { display:inline-flex; align-items:center; gap:6px; background:var(--primary); color:var(--on-primary); font-weight:700; font-size:14.5px; padding:11px 20px; border-radius:10px; white-space:nowrap; box-shadow:0 6px 16px color-mix(in srgb, var(--primary) 35%, transparent); }
  .btn-lg { font-size:16px; padding:15px 26px; border-radius:12px; }
  .btn-ghost { background:rgba(255,255,255,.12); color:#fff; border:1.5px solid rgba(255,255,255,.55); box-shadow:none; backdrop-filter:blur(4px); }

  /* Héros */
  .hero { position:relative; color:#fff; background:linear-gradient(135deg, var(--secondary), color-mix(in srgb, var(--secondary) 60%, var(--primary))); }
  .hero.has-photo { background:linear-gradient(90deg, rgba(10,14,22,.88) 0%, rgba(10,14,22,.65) 55%, rgba(10,14,22,.25) 100%), var(--hero-img) center/cover no-repeat; }
  .hero .wrap { padding-top:110px; padding-bottom:110px; }
  .kicker { display:inline-flex; align-items:center; gap:8px; font-size:13px; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:var(--primary); margin-bottom:18px; }
  .kicker::before { content:""; width:28px; height:3px; background:var(--primary); border-radius:2px; }
  .hero h1 { font-size:52px; line-height:1.06; letter-spacing:-.035em; font-weight:800; max-width:720px; margin-bottom:20px; }
  .lead { font-size:19px; color:rgba(255,255,255,.85); max-width:600px; margin-bottom:34px; }
  .ctas { display:flex; gap:14px; flex-wrap:wrap; }

  /* Sections du site */
  .block .wrap { display:grid; gap:64px; align-items:center; padding-top:88px; padding-bottom:88px; }
  .block.with-media .wrap { grid-template-columns:1fr 1fr; }
  .block.no-media .wrap { grid-template-columns:1fr; max-width:860px; }
  .block.alt { background:var(--bg-alt); }
  .block.reverse .media { order:2; }
  .media img { width:100%; height:400px; object-fit:cover; border-radius:20px; box-shadow:0 24px 50px rgba(0,0,0,.16); background:var(--bg-alt); }
  .eyebrow { display:block; font-size:14px; font-weight:800; color:var(--primary); letter-spacing:.1em; margin-bottom:10px; }
  .theme-clair .eyebrow, .theme-marque .eyebrow { filter:saturate(1.1) brightness(.85); }
  h2 { font-size:36px; line-height:1.15; letter-spacing:-.025em; font-weight:800; margin-bottom:18px; }
  .copy p { color:var(--muted); font-size:17px; margin-bottom:20px; }
  .checks { list-style:none; display:grid; gap:10px; }
  .no-media .checks { grid-template-columns:1fr 1fr; }
  .checks li { position:relative; padding:12px 14px 12px 44px; background:var(--card); border:1px solid var(--line); border-radius:12px; font-weight:600; font-size:15px; }
  .checks li::before { content:"✓"; position:absolute; left:14px; top:50%; transform:translateY(-50%); width:20px; height:20px; border-radius:50%; background:var(--primary); color:var(--on-primary); font-size:12px; display:grid; place-items:center; }

  /* Galerie + avis */
  .gallery .wrap, .reviews .wrap { padding-top:80px; padding-bottom:80px; }
  .gallery h2, .reviews h2 { text-align:center; margin-bottom:36px; }
  .grid-photos { display:grid; grid-template-columns:repeat(3, 1fr); gap:14px; }
  .grid-photos img { width:100%; height:220px; object-fit:cover; border-radius:14px; background:var(--bg-alt); }
  .reviews { background:var(--bg-alt); }
  .grid-reviews { display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:18px; }
  blockquote { background:var(--card); border:1px solid var(--line); border-radius:16px; padding:24px; font-size:15.5px; color:var(--muted); }
  .stars { display:block; color:#f59e0b; letter-spacing:2px; margin-bottom:10px; }

  /* Contact */
  .contact { background:var(--secondary); color:#fff; }
  .theme-marque .contact { background:var(--primary); color:var(--on-primary); }
  .contact .wrap { display:grid; grid-template-columns:1fr 1fr; gap:48px; align-items:center; padding-top:76px; padding-bottom:76px; }
  .contact h2 { margin-bottom:8px; }
  .contact-sub { opacity:.8; font-size:18px; }
  .contact-list { list-style:none; display:grid; gap:12px; }
  .contact-list li { background:rgba(255,255,255,.08); border:1px solid rgba(255,255,255,.15); border-radius:12px; padding:14px 18px; font-size:15.5px; }
  .contact-list b { display:block; font-size:12px; text-transform:uppercase; letter-spacing:.08em; opacity:.7; }
  footer { font-size:13.5px; color:var(--muted); border-top:1px solid var(--line); }
  footer .wrap { display:flex; justify-content:space-between; gap:20px; padding-top:22px; padding-bottom:22px; }

  @media (max-width:760px) {
    nav { display:none; }
    .hero h1 { font-size:34px; }
    .block.with-media .wrap, .contact .wrap { grid-template-columns:1fr; gap:28px; }
    .block.reverse .media { order:0; }
    .grid-photos { grid-template-columns:1fr 1fr; }
    .no-media .checks { grid-template-columns:1fr; }
    footer .wrap { flex-direction:column; }
  }
</style>
</head>
<body>
  <span class="tag">Maquette AuditWeb · votre contenu, remis en page</span>
  {$topbar}
  <header><div class="wrap">{$brand}<nav>{$nav}</nav>{$cta}</div></header>

  <section class="{$heroCls}"{$heroBg}><div class="wrap">
    <span class="kicker">{$name}</span>
    <h1>{$headline}</h1>
    {$lead}
    {$heroCtas}
  </div></section>

  {$sectionsHtml}
  {$galleryHtml}
  {$reviewsHtml}
  {$contactHtml}

  <footer><div class="wrap"><span>© {$name}</span><span>{$footerNav}</span></div></footer>
</body>
</html>
HTML;
    }

    // ------------------------------------------------------------------

    private function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    /** "NOS ATOUTS" → "Nos atouts" (les titres tout en majuscules font daté). */
    private function titleCase(string $t): string
    {
        if ($t === mb_strtoupper($t) && preg_match('/\p{L}{3}/u', $t)) {
            return mb_strtoupper(mb_substr($t, 0, 1)) . mb_strtolower(mb_substr($t, 1));
        }
        return $t;
    }

    /** Couleur claire ? (pour choisir un texte noir ou blanc par-dessus) */
    private function isLight(string $hex): bool
    {
        [$r, $g, $b] = $this->rgb($hex);
        return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 160;
    }

    /** Assombrit (facteur négatif) ou éclaircit une couleur. */
    private function shade(string $hex, float $f): string
    {
        return '#' . implode('', array_map(
            fn($c) => sprintf('%02x', (int) max(0, min(255, $f < 0 ? $c * (1 + $f) : $c + (255 - $c) * $f))),
            $this->rgb($hex)
        ));
    }

    private function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        return array_map('hexdec', str_split(substr($hex . '000000', 0, 6), 2));
    }
}

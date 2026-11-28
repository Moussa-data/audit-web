<?php

namespace Audit;

/**
 * Mockup — maquette "après refonte" générée avec le vrai contenu du site.
 *
 * Renvoie une page HTML complète, affichée dans une <iframe srcdoc> du rapport :
 * l'iframe isole ses styles (pas de conflit avec ceux d'AuditWeb) et l'attribut
 * sandbox interdit tout script à l'intérieur.
 *
 * 3 styles dans la même page, activés par une classe sur <html> :
 *   theme-artisan (clair) · theme-premium (sombre) · theme-colore (couleur vive)
 * Les boutons du rapport changent simplement cette classe.
 *
 * Sécurité : tout le texte venant du site audité passe par e() (htmlspecialchars).
 */
final class Mockup
{
    public function __construct(private readonly SiteProfile $p) {}

    public function html(): string
    {
        $p = $this->p;

        $brand = $p->logo
            ? '<img class="logo' . ($p->logoIsLight ? ' logo-light' : '') . '" src="' . $this->e($p->logo) . '" alt="' . $this->e($p->name) . '" referrerpolicy="no-referrer">'
            : '<span class="brand-name">' . $this->e($p->name) . '</span>';

        $services = $p->services ?: ['[Votre service n°1]', '[Votre service n°2]', '[Votre service n°3]'];
        $nav = implode('', array_map(fn($s) => '<a>' . $this->e($s) . '</a>', array_slice($services, 0, 3)));

        $cards = '';
        $icons = ['⚡', '🔧', '🏠', '✨'];
        foreach (array_slice($services, 0, 4) as $i => $s) {
            $cards .= '<div class="card"><span class="ico">' . $icons[$i] . '</span><h3>' . $this->e($s) . '</h3>'
                    . '<p>Une prestation soignée, un devis clair et un suivi jusqu\'à la fin du chantier.</p><a>En savoir plus →</a></div>';
        }

        $phone   = $p->phone ? $this->e($p->phone) : '[Votre téléphone]';
        $desc    = $p->description ? $this->e($p->description) : '[Une phrase qui explique ce que vous faites, où, et pourquoi vous choisir.]';
        $visual  = $p->photo
            ? '<img class="photo" src="' . $this->e($p->photo) . '" alt="" referrerpolicy="no-referrer">'
            : '<div class="photo photo-empty">📷<br>[Une belle photo<br>de vos réalisations]</div>';
        $email   = $p->email ? ' · ' . $this->e($p->email) : '';
        $accent  = $p->color && !$this->isTooDark($p->color) ? $p->color : null;
        $accentCss = $accent ? ".theme-artisan, .theme-colore { --accent: {$this->e($accent)}; }" : '';

        return <<<HTML
<!DOCTYPE html>
<html lang="fr" class="theme-artisan">
<head>
<meta charset="UTF-8">
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  .theme-artisan { --bg:#ffffff; --bg2:#f8fafc; --text:#0f172a; --muted:#475569; --accent:#ea580c; --on-accent:#fff; --card:#ffffff; --line:#e2e8f0; --hero:#fff7ed; }
  .theme-premium { --bg:#0b1120; --bg2:#111a2e; --text:#f1f5f9; --muted:#94a3b8; --accent:#fbbf24; --on-accent:#0b1120; --card:#131d33; --line:#1e293b; --hero:#0b1120; }
  .theme-colore  { --bg:#ffffff; --bg2:#eff6ff; --text:#0f172a; --muted:#475569; --accent:#2563eb; --on-accent:#fff; --card:#ffffff; --line:#dbeafe; --hero:var(--accent); }
  {$accentCss}
  body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: var(--bg); color: var(--text); font-size: 15px; line-height: 1.55; }
  a { color: inherit; text-decoration: none; cursor: default; }
  .wrap { max-width: 1040px; margin: 0 auto; padding: 0 28px; }
  .tag { position: fixed; bottom: 12px; left: 12px; z-index: 9; background: rgba(15,23,42,.85); color: #fff; font-size: 11px; padding: 4px 10px; border-radius: 999px; }

  header { border-bottom: 1px solid var(--line); background: var(--bg); }
  header .wrap { display: flex; align-items: center; gap: 28px; height: 72px; }
  .brand-name { font-weight: 800; font-size: 20px; letter-spacing: -.02em; }
  .logo { max-height: 42px; max-width: 170px; }
  .logo-light { background: #0f172a; padding: 6px 10px; border-radius: 8px; }
  nav { display: flex; gap: 22px; margin-left: auto; font-size: 14px; color: var(--muted); }
  .btn { display: inline-block; background: var(--accent); color: var(--on-accent); font-weight: 700; padding: 11px 20px; border-radius: 10px; font-size: 14px; white-space: nowrap; }
  .btn-ghost { background: transparent; color: var(--text); border: 2px solid var(--line); }

  .hero { background: var(--hero); }
  .theme-colore .hero { color: #fff; }
  .theme-colore .hero .lead { color: rgba(255,255,255,.88); }
  .theme-colore .hero .btn { background: #fff; color: var(--accent); }
  .theme-colore .hero .btn-ghost { background: transparent; color: #fff; border-color: rgba(255,255,255,.5); }
  .hero .wrap { display: grid; grid-template-columns: 1.15fr .85fr; gap: 40px; align-items: center; padding-top: 56px; padding-bottom: 56px; }
  .kicker { display: inline-block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: var(--accent); margin-bottom: 14px; }
  .theme-colore .kicker { color: #fff; opacity: .85; }
  h1 { font-size: 40px; line-height: 1.1; letter-spacing: -.03em; margin-bottom: 18px; }
  .lead { color: var(--muted); font-size: 17px; margin-bottom: 26px; max-width: 520px; }
  .ctas { display: flex; gap: 12px; flex-wrap: wrap; }
  .photo { width: 100%; height: 300px; object-fit: cover; border-radius: 18px; box-shadow: 0 20px 40px rgba(0,0,0,.18); display: block; background: var(--bg2); }
  .photo-empty { display: flex; align-items: center; justify-content: center; text-align: center; color: var(--muted); border: 2px dashed var(--line); box-shadow: none; font-size: 14px; }

  .trust { background: var(--bg2); border-top: 1px solid var(--line); border-bottom: 1px solid var(--line); }
  .trust .wrap { display: flex; justify-content: space-around; gap: 16px; padding-top: 18px; padding-bottom: 18px; font-weight: 600; font-size: 14px; }
  .trust span::before { content: "✓ "; color: var(--accent); font-weight: 800; }

  .services .wrap { padding-top: 52px; padding-bottom: 52px; }
  h2 { font-size: 28px; letter-spacing: -.02em; margin-bottom: 8px; }
  .sub { color: var(--muted); margin-bottom: 28px; }
  .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; }
  .card { background: var(--card); border: 1px solid var(--line); border-radius: 14px; padding: 22px; }
  .card .ico { font-size: 24px; display: block; margin-bottom: 10px; }
  .card h3 { font-size: 16px; margin-bottom: 6px; }
  .card p { color: var(--muted); font-size: 13.5px; margin-bottom: 12px; }
  .card a { color: var(--accent); font-weight: 700; font-size: 13.5px; }

  .contact { background: var(--accent); color: var(--on-accent); }
  .contact .wrap { display: flex; align-items: center; justify-content: space-between; gap: 20px; padding-top: 34px; padding-bottom: 34px; }
  .contact h2 { margin: 0; }
  .contact .btn { background: var(--on-accent); color: var(--accent); }
  footer { color: var(--muted); font-size: 13px; }
  footer .wrap { display: flex; justify-content: space-between; padding-top: 18px; padding-bottom: 18px; }

  @media (max-width: 700px) {
    nav { display: none; }
    .hero .wrap { grid-template-columns: 1fr; }
    h1 { font-size: 30px; }
    .contact .wrap, footer .wrap { flex-direction: column; align-items: flex-start; }
  }
</style>
</head>
<body>
  <span class="tag">Maquette AuditWeb · exemple</span>

  <header><div class="wrap">
    {$brand}
    <nav>{$nav}</nav>
    <a class="btn">☎ {$phone}</a>
  </div></header>

  <section class="hero"><div class="wrap">
    <div>
      <span class="kicker">{$this->e($p->name)}</span>
      <h1>{$this->e($p->headline)}</h1>
      <p class="lead">{$desc}</p>
      <div class="ctas">
        <a class="btn">Demander un devis gratuit</a>
        <a class="btn btn-ghost">☎ {$phone}</a>
      </div>
    </div>
    {$visual}
  </div></section>

  <section class="trust"><div class="wrap">
    <span>Devis gratuit</span><span>Réponse sous 24 h</span><span>Site rapide &amp; sécurisé</span>
  </div></section>

  <section class="services"><div class="wrap">
    <h2>Nos services</h2>
    <p class="sub">Tout ce qu'il faut savoir, en un coup d'œil.</p>
    <div class="grid">{$cards}</div>
  </div></section>

  <section class="contact"><div class="wrap">
    <h2>Un projet ? Parlons-en.</h2>
    <a class="btn">☎ {$phone}</a>
  </div></section>

  <footer><div class="wrap">
    <span>© {$this->e($p->name)}{$email}</span>
    <span>Mentions légales · Confidentialité</span>
  </div></footer>
</body>
</html>
HTML;
    }

    private function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    /** Une couleur trop sombre ferait des boutons illisibles en style clair. */
    private function isTooDark(string $hex): bool
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        [$r, $g, $b] = array_map('hexdec', str_split(substr($hex, 0, 6), 2));
        return (0.299 * $r + 0.587 * $g + 0.114 * $b) < 60;
    }
}

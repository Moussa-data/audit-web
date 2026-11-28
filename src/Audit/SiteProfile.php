<?php

namespace Audit;

/**
 * SiteProfile — "carte d'identité" d'un site, extraite de sa page d'accueil.
 *
 * Sert à générer la maquette "après refonte" avec le VRAI contenu du prospect :
 * son nom, son logo, son téléphone, ses textes, ses services...
 *
 * Tout est deviné à partir du HTML : quand une info manque, on laisse null
 * et la maquette affiche un texte de remplacement entre [crochets].
 */
final class SiteProfile
{
    public readonly string  $name;         // nom de l'entreprise
    public readonly string  $headline;     // grand titre (H1, sinon title)
    public readonly ?string $description;  // phrase d'accroche
    public readonly ?string $phone;        // téléphone (lien tel: ou numéro dans le texte)
    public readonly ?string $email;        // e-mail (lien mailto:)
    public readonly ?string $logo;         // URL du logo
    public readonly ?string $photo;        // URL d'une grande image (og:image ou 1re photo)
    /** @var string[] */
    public readonly array   $services;     // jusqu'à 4 rubriques (menu ou sous-titres)
    public readonly ?string $color;        // couleur de la marque (meta theme-color)
    public readonly bool    $logoIsLight;  // logo blanc → à poser sur un fond foncé
    /** @var string[] */
    public readonly array   $nav;          // toutes les rubriques du menu
    /** @var array<int, array{title:string, text:string, items:string[], image:?string}> */
    public readonly array   $sections;     // les vraies sections de la page (titre h2 + textes + liste + image)
    /** @var string[] */
    public readonly array   $gallery;      // jusqu'à 6 photos du site
    /** @var string[] */
    public readonly array   $reviews;      // avis clients trouvés sur la page
    public readonly ?string $address;      // adresse postale
    public readonly ?string $hours;        // horaires d'ouverture
    /** @var string[] */
    public readonly array   $palette;      // couleurs de la marque, de la plus utilisée à la moins utilisée
    public readonly ?string $font;         // police Google Fonts du site

    public function __construct(private readonly PageContext $page)
    {
        $this->name        = $this->findName();
        $this->headline    = $this->findHeadline();
        $this->description = $this->findDescription();
        $this->phone       = $this->findPhone();
        $this->email       = $this->findEmail();
        $this->logo        = $this->findImage(logoOnly: true) ?? $this->findInlineSvgLogo();
        $this->photo       = $this->findImage(logoOnly: false);
        $this->services    = $this->findServices();
        $this->color       = $this->findColor();
        $this->nav         = $this->findNav();
        $this->sections    = $this->findSections();
        $this->gallery     = $this->findGallery();
        $this->reviews     = $this->findReviews();
        $this->address     = $this->findAddress();
        $this->hours       = $this->findHours();
        $this->palette     = $this->findPalette();
        $this->font        = $this->findFont();
        $this->logoIsLight = $this->logo !== null
            && (bool) preg_match('/(white|blanc|light|negati|inverse)/i', $this->logo);
    }

    // ------------------------------------------------------------------

    private function findName(): string
    {
        $og = $this->attr('//meta[@property="og:site_name"]/@content');
        if ($og) {
            return $this->clean($og, 40);
        }
        // "Accueil | Plomberie Martin" → on garde le morceau le plus "nom propre"
        $title = $this->page->title() ?? '';
        $parts = array_filter(array_map('trim', preg_split('/\s[|\-–—·:]\s/u', $title) ?: []));
        $parts = array_filter($parts, fn($p) => !preg_match('/^(accueil|home|bienvenue)$/i', $p));
        if ($parts) {
            usort($parts, fn($a, $b) => mb_strlen($a) <=> mb_strlen($b));
            return $this->clean($parts[0], 40);
        }
        return preg_replace('/^www\./', '', $this->page->host());
    }

    private function findHeadline(): string
    {
        $h1 = $this->page->queryAll('//h1');
        if ($h1 && trim($this->text($h1[0])) !== '') {
            return $this->clean($this->text($h1[0]), 100);
        }
        return $this->clean($this->page->title() ?: $this->name, 80);
    }

    private function findDescription(): ?string
    {
        $meta = $this->page->metaContent('description');
        if ($meta) {
            return $this->clean($meta, 180);
        }
        foreach ($this->page->queryAll('//p') as $p) {
            $t = trim($p->textContent);
            if (mb_strlen($t) >= 60) {
                return $this->clean($t, 180);
            }
        }
        return null;
    }

    private function findPhone(): ?string
    {
        foreach ($this->page->queryAll('//a[starts-with(@href,"tel:")]') as $a) {
            $num = trim(substr($a->getAttribute('href'), 4));
            if ($num !== '') {
                return $this->formatPhone($num);
            }
        }
        // Numéro français écrit dans le texte : 01 23 45 67 89, 06.12.34.56.78, +33 6...
        $text = $this->visibleText();
        if (preg_match('/(?:\+33\s?|0)[1-9](?:[\s.\-]?\d{2}){4}/', $text, $m)) {
            return $this->formatPhone($m[0]);
        }
        return null;
    }

    private function findEmail(): ?string
    {
        foreach ($this->page->queryAll('//a[starts-with(@href,"mailto:")]') as $a) {
            $mail = strtok(substr($a->getAttribute('href'), 7), '?');
            if (filter_var($mail, FILTER_VALIDATE_EMAIL)) {
                return $mail;
            }
        }
        return null;
    }

    /**
     * Logo (logoOnly) ou grande photo. Gère le "lazy loading" : la vraie
     * adresse est souvent dans data-src, et src contient une image vide.
     */
    private function findImage(bool $logoOnly): ?string
    {
        $candidates = [];
        $imgs = $this->page->queryAll('//img');

        if ($logoOnly) {
            foreach ($imgs as $img) {
                $hint = strtolower($this->realSrc($img) . ' ' . $img->getAttribute('alt') . ' ' . $img->getAttribute('class') . ' ' . $img->getAttribute('id'));
                if (str_contains($hint, 'logo')) {
                    $candidates[] = $this->realSrc($img);
                }
            }
        } else {
            foreach ($this->page->queryAll('//meta[@property="og:image"]/@content') as $a) {
                $candidates[] = $a->nodeValue;
            }
            foreach ($imgs as $img) {
                $src  = $this->realSrc($img);
                $hint = strtolower($src . ' ' . $img->getAttribute('class'));
                if (preg_match('/\.(jpe?g|png|webp|avif)(\?|$)/i', $src) && !str_contains($hint, 'logo') && !str_contains($hint, 'icon')) {
                    $candidates[] = $src;
                }
            }
        }

        foreach ($candidates as $src) {
            $src = trim((string) $src);
            if ($src === '' || str_starts_with($src, 'data:')) {
                continue;
            }
            $url = UrlGuard::absolute($src, $this->page->url);
            if ($url && preg_match('#^https?://#i', $url)) {
                return $url;
            }
        }
        return null;
    }

    /** Rubriques du menu (sans Accueil / Contact...), sinon les sous-titres h2. */
    private function findServices(): array
    {
        $skip = '/^(accueil|home|contact|contactez[- ]nous|nous contacter|mentions|blog|actualit|à propos|a propos|qui sommes|connexion|panier|fr|en|menu|devis|demander)/iu';
        $out = [];
        $isNoise = fn(string $t) =>
            mb_strlen($t) < 4                                   // sigles : "MWC", "FR"
            || preg_match('/\d{2}[\s.]?\d{2}/', $t)             // numéros de téléphone
            || mb_strtolower($t) === mb_strtolower($this->name) // le nom de l'entreprise
            || preg_match($skip, $t);
        foreach ($this->page->queryAll('//nav//a | //header//a') as $a) {
            $t = $this->clean($this->text($a), 30);
            if (!$isNoise($t) && !in_array($t, $out, true)) {
                $out[] = $t;
            }
        }
        if (count($out) < 2) {
            foreach ($this->page->queryAll('//h2 | //h3') as $h) {
                $t = $this->clean($this->text($h), 30);
                if (!$isNoise($t) && !in_array($t, $out, true)) {
                    $out[] = $t;
                }
            }
        }
        return array_slice($out, 0, 4);
    }

    private function findColor(): ?string
    {
        $c = $this->page->metaContent('theme-color');
        return ($c && preg_match('/^#[0-9a-f]{3,8}$/i', trim($c))) ? trim($c) : null;
    }

    // ------------------------------------------------------------------
    //  Contenu détaillé (pour "reprendre le site en mieux")
    // ------------------------------------------------------------------

    /**
     * Logo dessiné en SVG directement dans la page (pas de fichier image).
     * On le transforme en image "data:" : affiché dans une <img>, un SVG ne
     * peut exécuter aucun script → sans danger.
     */
    private function findInlineSvgLogo(): ?string
    {
        $xp = '//*[(contains(@class,"logo") or contains(@id,"logo") or contains(@class,"brand")) and not(@aria-hidden="true")]'
            . '//*[local-name()="svg"][not(ancestor::*[@aria-hidden="true"])]';
        foreach ($this->page->queryAll($xp) as $svg) {
            $code = (string) $svg->ownerDocument->saveXML($svg);
            if (strlen($code) < 200 || strlen($code) > 80000) {
                continue; // trop petit (icône) ou trop lourd
            }
            // Le parseur HTML de PHP met les attributs en minuscules : on rétablit
            // ceux du SVG qui sont sensibles à la casse (sinon le dessin est cassé).
            $code = str_ireplace(
                ['viewbox=', 'preserveaspectratio=', 'gradientunits=', 'gradienttransform=', 'patternunits=', 'clippathunits=', 'stddeviation='],
                ['viewBox=', 'preserveAspectRatio=', 'gradientUnits=', 'gradientTransform=', 'patternUnits=', 'clipPathUnits=', 'stdDeviation='],
                $code
            );
            if (!str_contains($code, 'xmlns=')) {
                $code = preg_replace('/^<svg/i', '<svg xmlns="http://www.w3.org/2000/svg"', $code);
            }
            return 'data:image/svg+xml;base64,' . base64_encode($code);
        }
        return null;
    }

    /** Toutes les rubriques du menu principal, dans l'ordre. */
    private function findNav(): array
    {
        $out = [];
        foreach ($this->page->queryAll('//nav//a | //header//a') as $a) {
            $t = $this->clean($this->text($a), 28);
            if (mb_strlen($t) >= 3 && !preg_match('/\d{2}[\s.]?\d{2}/', $t)
                && mb_strtolower($t) !== mb_strtolower($this->name) && !in_array($t, $out, true)) {
                $out[] = $t;
            }
        }
        return array_slice($out, 0, 6);
    }

    /**
     * Découpe la page en sections : chaque <h2> ouvre une section, et on y
     * range les paragraphes, les éléments de liste et la 1re image qui suivent.
     * (On ignore le menu, l'en-tête et le pied de page.)
     */
    private function findSections(): array
    {
        $nodes = $this->page->queryAll(
            '//body//*[self::h2 or self::p or self::li or self::img]'
            . '[not(ancestor::nav) and not(ancestor::header) and not(ancestor::footer) and not(ancestor::script)]'
        );
        $sections = [];
        $cur = null;
        foreach ($nodes as $n) {
            $tag = strtolower($n->nodeName);
            if ($tag === 'h2') {
                if ($cur && ($cur['text'] !== '' || $cur['items'])) {
                    $sections[] = $cur;
                }
                $title = $this->clean($this->text($n), 70);
                $cur = $title === '' ? null : ['title' => $title, 'text' => '', 'items' => [], 'image' => null];
                continue;
            }
            if (!$cur) {
                continue;
            }
            if ($tag === 'p' && mb_strlen($cur['text']) < 260) {
                $t = $this->clean($this->text($n), 260);
                if (mb_strlen($t) >= 25) {
                    $cur['text'] = trim($cur['text'] . ' ' . $t);
                }
            } elseif ($tag === 'li' && count($cur['items']) < 6) {
                $t = $this->clean($this->text($n), 70);
                if (mb_strlen($t) >= 3) {
                    $cur['items'][] = $t;
                }
            } elseif ($tag === 'img' && $cur['image'] === null) {
                $cur['image'] = $this->absoluteImage($this->realSrc($n));
            }
        }
        if ($cur && ($cur['text'] !== '' || $cur['items'])) {
            $sections[] = $cur;
        }
        foreach ($sections as &$sec) {
            $sec['text'] = $this->clean($sec['text'], 260);
        }
        return array_slice($sections, 0, 5);
    }

    /** Jusqu'à 6 vraies photos (pas les logos ni les icônes). */
    private function findGallery(): array
    {
        $out = [];
        foreach ($this->page->queryAll('//img[not(ancestor::header) and not(ancestor::nav)]') as $img) {
            $src  = $this->realSrc($img);
            $hint = strtolower($src . ' ' . $img->getAttribute('class') . ' ' . $img->getAttribute('alt'));
            $w    = (int) $img->getAttribute('width');
            if (!preg_match('/\.(jpe?g|png|webp|avif)(\?|$)/i', $src) || preg_match('/(logo|icon|picto|avatar|sprite|badge)/', $hint)
                || ($w > 0 && $w < 150)) {
                continue;
            }
            $url = $this->absoluteImage($src);
            if ($url && !in_array($url, $out, true)) {
                $out[] = $url;
            }
        }
        return array_slice($out, 0, 6);
    }

    /** Avis clients : blocs dont la classe ou l'id parle d'avis / témoignage. */
    private function findReviews(): array
    {
        $xp = '//*[contains(translate(@class,"AVISTEMOIGNRVWU","avistemoignrvwu"),"avis") or contains(@class,"temoign") '
            . 'or contains(@class,"testimonial") or contains(@class,"review") or contains(@id,"avis") or contains(@id,"temoign") '
            . 'or contains(@id,"testimonial") or contains(@id,"review")]//*[self::p or self::blockquote]';
        $out = [];
        foreach ($this->page->queryAll($xp) as $n) {
            $t = $this->clean($this->text($n), 220);
            if (mb_strlen($t) >= 40 && !in_array($t, $out, true)) {
                $out[] = $t;
            }
        }
        return array_slice($out, 0, 3);
    }

    /** Adresse postale française : "12 rue X, 92420 Vaucresson" ou au moins "92420 Vaucresson". */
    private function findAddress(): ?string
    {
        $text = $this->visibleText();
        $voie = '(?:rue|avenue|av\.|bd|boulevard|chemin|place|allée|allee|impasse|route|quai|cours|square|zone|za|zi)';
        if (preg_match('/\d{1,4}\s?(?:bis|ter)?,?\s+' . $voie . '\s[^,\n]{2,50},?\s+\d{5}\s+[\p{Lu}][\p{L}\- ]{1,30}/iu', $text, $m)) {
            return $this->clean($m[0], 90);
        }
        if (preg_match('/\b(?:7[5-8]|9[1-5]|[0-8]\d|9[0-5])\d{3}\s+[\p{Lu}][\p{L}\-]{2,30}(?:[\- ][\p{Lu}][\p{L}\-]+)?/u', $text, $m)) {
            return $this->clean($m[0], 60);
        }
        return null;
    }

    /** Horaires : la phrase qui suit "Horaires" ou "Ouvert". */
    private function findHours(): ?string
    {
        $text = preg_replace('/\s+/u', ' ', $this->visibleText());
        if (preg_match('/(?:horaires?|ouvert)\s*:?\s*((?:du |de |lun|mar|mer|jeu|ven|sam|dim|7j|24h|\d{1,2}\s?h)[^.]{4,90})/iu', $text, $m)) {
            return $this->clean(trim($m[1]), 90);
        }
        return null;
    }

    /**
     * Couleurs de la marque : on compte les couleurs (#hex et rgb) dans le CSS
     * interne et dans 2 feuilles CSS externes, puis on garde les couleurs
     * "vives" (ni blanc, ni noir, ni gris), de la plus utilisée à la moins utilisée.
     */
    private function findPalette(): array
    {
        $css = '';
        foreach ($this->page->queryAll('//style') as $st) {
            $css .= $st->textContent;
        }
        $css .= ' ' . implode(' ', array_map(fn($n) => $n->nodeValue, $this->page->queryAll('//@style')));
        $fetched = 0;
        foreach ($this->page->queryAll('//link[@rel="stylesheet" and @href]') as $link) {
            if ($fetched >= 2) {
                break;
            }
            $url = UrlGuard::absolute($link->getAttribute('href'), $this->page->url);
            if ($url && !str_contains($url, 'fonts.googleapis')) {
                $css .= ' ' . ($this->fetchCss($url) ?? '');
                $fetched++;
            }
        }

        $counts = [];
        if ($this->color) {
            $counts[strtolower($this->color)] = 1000; // theme-color = choix explicite du site
        }
        preg_match_all('/#([0-9a-f]{6}|[0-9a-f]{3})\b/i', $css, $m);
        foreach ($m[1] as $hex) {
            $hex = strtolower(strlen($hex) === 3 ? $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2] : $hex);
            $counts['#' . $hex] = ($counts['#' . $hex] ?? 0) + 1;
        }
        preg_match_all('/rgba?\(\s*(\d{1,3})[,\s]+(\d{1,3})[,\s]+(\d{1,3})/i', $css, $m, PREG_SET_ORDER);
        foreach ($m as $c) {
            $hex = sprintf('#%02x%02x%02x', min(255, (int) $c[1]), min(255, (int) $c[2]), min(255, (int) $c[3]));
            $counts[$hex] = ($counts[$hex] ?? 0) + 1;
        }
        arsort($counts);
        $vives = array_filter(array_keys($counts), fn($hex) => $this->isVivid($hex));
        return array_slice(array_values($vives), 0, 3);
    }

    /** Police Google Fonts déclarée par le site (ex : "Montserrat"). */
    private function findFont(): ?string
    {
        foreach ($this->page->queryAll('//link[contains(@href,"fonts.googleapis.com")]/@href') as $h) {
            if (preg_match('/family=([A-Za-z0-9+ ]+)/', urldecode($h->nodeValue), $m)) {
                return trim(str_replace('+', ' ', $m[1]));
            }
        }
        return null;
    }

    /** Couleur "vive" : assez saturée, ni trop claire, ni trop sombre. */
    private function isVivid(string $hex): bool
    {
        [$r, $g, $b] = array_map('hexdec', str_split(ltrim($hex, '#'), 2));
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $lum = ($max + $min) / 2;
        $sat = $max === $min ? 0 : ($max - $min) / (255 - abs($max + $min - 255));
        return $sat > 0.35 && $lum > 35 && $lum < 225;
    }

    private function absoluteImage(string $src): ?string
    {
        $src = trim($src);
        if ($src === '' || str_starts_with($src, 'data:')) {
            return null;
        }
        $url = UrlGuard::absolute($src, $this->page->url);
        return ($url && preg_match('#^https?://#i', $url)) ? $url : null;
    }

    /** Télécharge une feuille CSS (anti-SSRF, 3 s max, 1 Mo max). */
    private function fetchCss(string $url): ?string
    {
        try {
            $target = UrlGuard::check($url);
        } catch (\RuntimeException) {
            return null;
        }
        $ch = curl_init();
        curl_setopt_array($ch, UrlGuard::curlPinOptions($target) + [
            CURLOPT_URL              => $url,
            CURLOPT_RETURNTRANSFER   => true,
            CURLOPT_TIMEOUT          => 3,
            CURLOPT_CONNECTTIMEOUT   => 2,
            CURLOPT_ENCODING         => '',
            CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_1_1, // évite les serveurs HTTP/2 mal configurés
            CURLOPT_USERAGENT        => 'Mozilla/5.0 (compatible; AuditWebBot/1.0)',
            CURLOPT_NOPROGRESS       => false,
            CURLOPT_XFERINFOFUNCTION => fn($ch, $t, $recu) => $recu > 1024 * 1024 ? 1 : 0,
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($body === false || $code >= 400) ? null : (string) $body;
    }

    private function realSrc(\DOMElement $img): string
    {
        foreach (['data-src', 'data-lazy-src', 'data-original', 'src'] as $attr) {
            $v = trim($img->getAttribute($attr));
            if ($v !== '' && !str_starts_with($v, 'data:')) {
                return $v;
            }
        }
        $srcset = trim($img->getAttribute('srcset') ?: $img->getAttribute('data-srcset'));
        return $srcset !== '' ? (string) strtok($srcset, ' ,') : '';
    }

    /** Texte d'un élément, en transformant les <br> en espaces (sinon les mots se collent). */
    private function text(\DOMNode $node): string
    {
        $html = (string) $node->ownerDocument->saveHTML($node);
        $html = preg_replace('#<br\s*/?>#i', ' ', $html);
        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function attr(string $xpath): ?string
    {
        $n = $this->page->queryAll($xpath);
        return $n ? trim($n[0]->nodeValue) : null;
    }

    private function visibleText(): string
    {
        $t = '';
        foreach ($this->page->queryAll('//body//text()[not(ancestor::script) and not(ancestor::style)]') as $n) {
            $t .= ' ' . $n->nodeValue;
        }
        return $t;
    }

    private function formatPhone(string $num): string
    {
        $digits = preg_replace('/\D/', '', $num);
        if (str_starts_with($digits, '33') && strlen($digits) === 11) {
            $digits = '0' . substr($digits, 2);
        }
        return strlen($digits) === 10 ? trim(chunk_split($digits, 2, ' ')) : trim($num);
    }

    private function clean(string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)) . '…' : $text;
    }
}

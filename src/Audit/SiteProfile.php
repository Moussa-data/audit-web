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

    public function __construct(private readonly PageContext $page)
    {
        $this->name        = $this->findName();
        $this->headline    = $this->findHeadline();
        $this->description = $this->findDescription();
        $this->phone       = $this->findPhone();
        $this->email       = $this->findEmail();
        $this->logo        = $this->findImage(logoOnly: true);
        $this->photo       = $this->findImage(logoOnly: false);
        $this->services    = $this->findServices();
        $this->color       = $this->findColor();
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

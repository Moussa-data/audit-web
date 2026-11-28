<?php

namespace Audit\Checks;

use Audit\CheckResult;
use Audit\PageContext;
use Audit\Status;

/**
 * SecurityCheck — HTTPS + headers de sécurité basiques.
 *
 * On vérifie 4 critères :
 *  1. HTTPS (le serveur force-t-il TLS ?)
 *  2. HSTS (Strict-Transport-Security) — force le navigateur à toujours utiliser HTTPS
 *  3. X-Content-Type-Options: nosniff — empêche le MIME-sniffing
 *  4. Referrer-Policy — limite les fuites d'URL vers d'autres sites
 *
 * Ces headers sont gratuits à activer côté serveur et améliorent la sécurité
 * du visiteur. Tous les sites pro modernes les déploient.
 */
final class SecurityCheck implements CheckInterface
{
    public function category(): string
    {
        return 'Sécurité';
    }

    public function run(PageContext $page): array
    {
        return [
            $this->checkHttps($page),
            $this->checkHsts($page),
            $this->checkNoSniff($page),
            $this->checkReferrerPolicy($page),
        ];
    }

    private function checkHttps(PageContext $page): CheckResult
    {
        return $page->isHttps()
            ? new CheckResult(
                name: 'HTTPS', category: $this->category(),
                status: Status::PASS, weight: 20,
                message: 'Le site est servi en HTTPS — communication chiffrée. ✓',
            )
            : new CheckResult(
                name: 'HTTPS', category: $this->category(),
                status: Status::FAIL, weight: 20,
                message: 'Le site n\'est PAS en HTTPS — danger pour la confidentialité.',
                advice: 'Activer un certificat SSL gratuit (Let\'s Encrypt) et rediriger HTTP → HTTPS.',
                before: "# .htaccess — aucune redirection\n# le site reste accessible en http://",
                after:  "# .htaccess — forcer HTTPS\nRewriteEngine On\nRewriteCond %{HTTPS} off\nRewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]",
            );
    }

    private function checkHsts(PageContext $page): CheckResult
    {
        $h = $page->header('strict-transport-security');
        return $h
            ? new CheckResult(
                name: 'HSTS (Strict-Transport-Security)', category: $this->category(),
                status: Status::PASS, weight: 6,
                message: 'Header HSTS présent — protège contre les attaques downgrade.',
            )
            : new CheckResult(
                name: 'HSTS (Strict-Transport-Security)', category: $this->category(),
                status: Status::WARN, weight: 6,
                message: 'Header HSTS absent — le navigateur peut être forcé en HTTP.',
                advice: 'Ajouter : Strict-Transport-Security: max-age=31536000; includeSubDomains',
                before: "# .htaccess\n# (aucun en-tête HSTS)",
                after:  "# .htaccess\nHeader always set Strict-Transport-Security \"max-age=31536000; includeSubDomains\"",
            );
    }

    private function checkNoSniff(PageContext $page): CheckResult
    {
        $h = $page->header('x-content-type-options');
        $ok = $h !== null && stripos($h, 'nosniff') !== false;
        return $ok
            ? new CheckResult(
                name: 'X-Content-Type-Options', category: $this->category(),
                status: Status::PASS, weight: 4,
                message: 'Header nosniff actif — empêche les attaques MIME-sniffing.',
            )
            : new CheckResult(
                name: 'X-Content-Type-Options', category: $this->category(),
                status: Status::WARN, weight: 4,
                message: 'Header X-Content-Type-Options absent ou mal configuré.',
                advice: 'Ajouter : X-Content-Type-Options: nosniff',
                before: "# .htaccess\n# (aucun en-tête X-Content-Type-Options)",
                after:  "# .htaccess\nHeader always set X-Content-Type-Options \"nosniff\"",
            );
    }

    private function checkReferrerPolicy(PageContext $page): CheckResult
    {
        $h = $page->header('referrer-policy');
        return $h
            ? new CheckResult(
                name: 'Referrer-Policy', category: $this->category(),
                status: Status::PASS, weight: 4,
                message: "Header Referrer-Policy défini : « $h »",
            )
            : new CheckResult(
                name: 'Referrer-Policy', category: $this->category(),
                status: Status::INFO, weight: 4,
                message: 'Header Referrer-Policy absent — recommandé mais pas critique.',
                advice: 'Ajouter : Referrer-Policy: strict-origin-when-cross-origin',
                before: "# .htaccess\n# (aucun en-tête Referrer-Policy)",
                after:  "# .htaccess\nHeader always set Referrer-Policy \"strict-origin-when-cross-origin\"",
            );
    }
}

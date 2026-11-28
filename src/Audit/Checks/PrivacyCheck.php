<?php

namespace Audit\Checks;

use Audit\CheckResult;
use Audit\PageContext;
use Audit\Status;

/**
 * PrivacyCheck — conformité RGPD basique.
 *
 * On détecte les signes les plus fréquents :
 *  - Présence de Google Analytics / Tag Manager (qui posent des cookies)
 *  - Présence d'une bannière cookies (mention de "cookie", "consent", "accept")
 *  - Lien "mentions légales" / "politique de confidentialité"
 *
 * On NE PEUT PAS juger juridiquement la conformité depuis le HTML brut,
 * mais on peut signaler les absences évidentes (cookies sans bannière, etc.).
 */
final class PrivacyCheck implements CheckInterface
{
    public function category(): string
    {
        return 'Vie privée & RGPD';
    }

    public function run(PageContext $page): array
    {
        $hasTracker = $this->detectTracker($page);
        return [
            $this->checkCookieBanner($page, $hasTracker),
            $this->checkLegalLinks($page),
        ];
    }

    private function detectTracker(PageContext $page): bool
    {
        $html = $page->html;
        $signals = [
            'google-analytics.com',
            'googletagmanager.com',
            'gtag(', 'GoogleAnalyticsObject',
            'fbevents.js', 'facebook.com/tr',
            'matomo.js', 'piwik.js',
            'hotjar.com',
        ];
        foreach ($signals as $needle) {
            if (stripos($html, $needle) !== false) {
                return true;
            }
        }
        return false;
    }

    private function checkCookieBanner(PageContext $page, bool $hasTracker): CheckResult
    {
        $hasBannerHint = $this->hasConsentTool($page) || $this->hasCookieText($page);

        // Si pas de tracker détecté, le besoin est moindre → info au lieu de fail
        if (!$hasTracker && !$hasBannerHint) {
            return new CheckResult(
                name: 'Bannière cookies', category: $this->category(),
                status: Status::INFO, weight: 8,
                message: 'Aucun tracker tiers détecté — pas de bannière cookies nécessaire.',
            );
        }

        if ($hasTracker && !$hasBannerHint) {
            return new CheckResult(
                name: 'Bannière cookies', category: $this->category(),
                status: Status::FAIL, weight: 12,
                message: 'Tracker détecté (Google Analytics, etc.) MAIS aucune bannière de consentement.',
                advice: 'Ajouter une bannière RGPD avec choix accepter/refuser AVANT de charger les trackers.',
            );
        }

        return new CheckResult(
            name: 'Bannière cookies', category: $this->category(),
            status: Status::PASS, weight: 8,
            message: 'Mention de cookies / consentement détectée dans la page.',
        );
    }

    /**
     * Outils de consentement (CMP) les plus courants, repérés par leur script.
     * Beaucoup affichent la bannière en JavaScript : le texte n'est pas dans le HTML.
     */
    private function hasConsentTool(PageContext $page): bool
    {
        $cmps = [
            'tarteaucitron', 'axeptio', 'cookiebot', 'didomi', 'onetrust',
            'cookieyes', 'complianz', 'quantcast', 'iubenda', 'usercentrics',
            'cookie-law-info', 'cookie-notice', 'klaro', 'orejime',
        ];
        $html = mb_strtolower($page->html);
        foreach ($cmps as $cmp) {
            if (str_contains($html, $cmp)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Cherche "cookie", "consentement"... dans le TEXTE VISIBLE uniquement.
     * Avant, le mot "cookie" dans un script (document.cookie) suffisait à
     * valider la bannière → faux positif.
     */
    private function hasCookieText(PageContext $page): bool
    {
        $text = '';
        foreach ($page->queryAll('//body//text()[not(ancestor::script) and not(ancestor::style) and not(ancestor::noscript)]') as $node) {
            $text .= ' ' . $node->nodeValue;
        }
        $text = mb_strtolower($text);
        foreach (['cookie', 'consentement', 'rgpd', 'gdpr', 'traceurs'] as $mot) {
            if (str_contains($text, $mot)) {
                return true;
            }
        }
        return false;
    }

    private function checkLegalLinks(PageContext $page): CheckResult
    {
        $links = $page->queryAll('//a');
        $hasLegal = false;
        $hasPrivacy = false;
        foreach ($links as $a) {
            $txt  = mb_strtolower(trim($a->textContent));
            $href = mb_strtolower($a->getAttribute('href'));
            if (str_contains($txt, 'mentions légales') || str_contains($href, 'mentions-legales')) {
                $hasLegal = true;
            }
            if (str_contains($txt, 'politique de confidentialité')
                || str_contains($txt, 'confidentialité')
                || str_contains($href, 'confidentialite')
                || str_contains($href, 'privacy')) {
                $hasPrivacy = true;
            }
        }

        return match (true) {
            $hasLegal && $hasPrivacy => new CheckResult(
                name: 'Liens légaux', category: $this->category(),
                status: Status::PASS, weight: 6,
                message: 'Liens "mentions légales" et "politique de confidentialité" présents.',
            ),
            $hasLegal || $hasPrivacy => new CheckResult(
                name: 'Liens légaux', category: $this->category(),
                status: Status::WARN, weight: 6,
                message: 'Un seul lien légal trouvé (mentions OU confidentialité).',
                advice: 'Ajouter les deux : mentions légales (LCEN) ET politique de confidentialité (RGPD).',
                before: "<footer>\n  <!-- un seul lien légal -->\n</footer>",
                after:  "<footer>\n  <a href=\"/mentions-legales\">Mentions légales</a>\n  <a href=\"/confidentialite\">Politique de confidentialité</a>\n</footer>",
            ),
            default => new CheckResult(
                name: 'Liens légaux', category: $this->category(),
                status: Status::FAIL, weight: 6,
                message: 'Aucun lien "mentions légales" ni "politique de confidentialité" — obligation légale.',
                advice: 'Créer des pages dédiées et les linker depuis le footer.',
                before: "<footer>\n  <!-- aucun lien légal -->\n</footer>",
                after:  "<footer>\n  <a href=\"/mentions-legales\">Mentions légales</a>\n  <a href=\"/confidentialite\">Politique de confidentialité</a>\n</footer>",
            ),
        };
    }
}

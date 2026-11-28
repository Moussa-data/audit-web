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
        $haystack = mb_strtolower($page->html);
        $hasBannerHint = (
            str_contains($haystack, 'cookie')
            || str_contains($haystack, 'consentement')
            || str_contains($haystack, 'rgpd')
            || str_contains($haystack, 'gdpr')
        );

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
            ),
            default => new CheckResult(
                name: 'Liens légaux', category: $this->category(),
                status: Status::FAIL, weight: 6,
                message: 'Aucun lien "mentions légales" ni "politique de confidentialité" — obligation légale.',
                advice: 'Créer des pages dédiées et les linker depuis le footer.',
            ),
        };
    }
}

# 🔍 Audit Web

> Audite n'importe quel site web en 30 secondes. Score sur 100 + recommandations actionnables.
> Projet portfolio par **Moussa WANE CAMARA** — dev web freelance (Vaucresson, 92).

## ✨ Ce que fait l'outil

Tu colles une URL → l'outil télécharge la page, l'analyse selon **6 critères**, et te sort un rapport visuel avec :
- Un **score sur 100** + un **grade A → E**
- Le détail de chaque critère (OK / à améliorer / à corriger)
- Des **conseils actionnables** pour corriger ce qui cloche
- Une **jauge par catégorie** (Performance, SEO, Mobile, Sécurité, Accessibilité, RGPD)

## 🎯 Les 6 catégories analysées

| Catégorie | Ce qu'on vérifie |
|---|---|
| **Performance** | Temps de chargement, poids du HTML, nombre de ressources externes |
| **SEO** | Balise title, meta description, structure H1, Open Graph |
| **Mobile** | Meta viewport, présence de media queries responsive |
| **Sécurité** | HTTPS, HSTS, X-Content-Type-Options, Referrer-Policy |
| **Accessibilité** | Alt sur les images, lang sur `<html>`, labels de formulaire |
| **Vie privée / RGPD** | Trackers détectés, bannière cookies, liens légaux |

## 🏗️ Architecture

```
audit-web/
├── public/               ← le seul dossier exposé par le serveur web
│   └── index.php         ← front controller (GET = form, POST = audit)
├── src/Audit/            ← namespace Audit\
│   ├── Auditor.php       ← orchestrateur principal
│   ├── PageFetcher.php   ← télécharge + parse une page (cURL + DOMDocument)
│   ├── PageContext.php   ← état de la page (DOM, headers, métriques)
│   ├── Status.php        ← enum (PASS / WARN / FAIL / INFO)
│   ├── CheckResult.php   ← value object (résultat d'un check)
│   ├── Report.php        ← agrégation des résultats + scoring + grade
│   └── Checks/
│       ├── CheckInterface.php   ← contrat
│       ├── PerformanceCheck.php
│       ├── SeoCheck.php
│       ├── MobileCheck.php
│       ├── SecurityCheck.php
│       ├── AccessibilityCheck.php
│       └── PrivacyCheck.php
├── assets/
│   └── style.css         ← UI (palette EcoRide)
├── autoload.php          ← PSR-4 maison (sans Composer)
└── .htaccess             ← Apache : tout passe par public/
```

### 🎓 Patterns appliqués

- **PSR-4 autoloading** sans Composer (1 namespace → 1 dossier)
- **Strategy** : chaque Check est une stratégie d'analyse interchangeable
- **Value Object** : `CheckResult` immuable (`readonly` PHP 8.1+)
- **Enum typé** : `Status` au lieu de constantes magiques
- **Dependency Injection** : `Auditor` reçoit `PageFetcher` et `Check[]` en paramètres
- **Open/Closed** : ajouter un check = créer 1 fichier, sans toucher au reste

## 🚀 Lancer en local

```bash
cd audit-web/
# Avec PHP built-in server (rapide, sans Apache)
php -S localhost:8000 -t public/
# Puis ouvre http://localhost:8000
```

Ou avec **Herd / Laravel Valet / XAMPP** : pointe la racine sur `audit-web/` et accède via `http://audit-web.test`.

## 🧪 Sites à tester

- `https://moussa-wane-camara.netlify.app` — ton portfolio (devrait scorer A)
- `http://exemple.com` — un site très simple
- N'importe quel site de prospect ! C'est tout l'intérêt 😄

## 🔧 Ajouter un nouveau check

1. Crée `src/Audit/Checks/MonNouveauCheck.php` qui implémente `CheckInterface`
2. Retourne un ou plusieurs `CheckResult` depuis `run(PageContext $page)`
3. Ajoute la classe dans le tableau par défaut d'`Auditor::__construct()`

C'est tout. Aucun autre fichier à toucher.

## 📜 Licence

Code open-source, libre de réutilisation.
Si tu construis quelque chose de cool avec, fais-moi signe 🌱

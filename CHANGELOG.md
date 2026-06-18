# Changelog — GBP Store Locator

## 1.0.0 — 2026-06-10

Première version publique.

### Fonctionnalités
- **Store locator interactif** : carte avec regroupement de marqueurs (clustering), recherche par adresse/ville, géolocalisation « me localiser », filtres par rayon et par service, filtre « ouvert maintenant ».
- **Synchronisation Google Business Profile** (Places API) : nom, adresse, coordonnées GPS, horaires d'ouverture, téléphone, site web, note Google et derniers avis — manuelle ou automatique (re-sync quotidienne via WP-Cron, traitée par lots pour éviter les timeouts).
- **Pages magasin individuelles** : trois layouts (défaut, compact, pleine largeur), données structurées Schema.org `LocalBusiness`, statut ouvert/fermé en temps réel.
- **Shortcodes** : `[store_locator]` (carte + recherche), `[store_card]` (carte compacte), `[store_page]` (fiche complète) et `[store_manager_dashboard]` (tableau de bord manager front-end).
- **Personnalisation** : nom de l'entité configurable (magasin, agence, restaurant…), marqueurs personnalisés (couleur, image, taille), centre de carte et rayons par défaut, comportement à la désinstallation.
- **Onboarding** : écran de bienvenue après activation, avec checklist des étapes de configuration.

### Sécurité
- Cloisonnement des clés API : clé **serveur** (restreignable par IP, jamais exposée dans le HTML) et clé **navigateur** (restreignable par referrer) distinctes.
- Nonces, vérifications de capacité et assainissement systématiques sur toutes les entrées (`$_POST`/`$_GET`).
- Échappement systématique des sorties dans les templates et l'admin ; meta internes masquées de l'API REST publique.
- Pré-filtrage SQL (bounding box) avant calcul Haversine et plafond du nombre de magasins chargés (anti-DoS) sur l'endpoint REST.

### International
- Langue source : français. Traductions fournies : anglais, espagnol, allemand, italien (`.po`/`.mo` + modèle `.pot`).
- Chargement automatique selon la langue du site.

### Conformité WordPress.org
- En-têtes de licence **GPLv2 or later** + fichier `LICENSE`.
- `readme.txt` complet avec divulgation du service tiers Google Maps Platform.
- MarkerClusterer embarqué localement (aucun script chargé depuis un CDN tiers).

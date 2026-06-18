# Traductions — GBP Store Locator

Le plugin s'adapte automatiquement à la **langue du site** (réglage
*Réglages → Général → Langue du site*, ou la locale d'un utilisateur).

- **Langue source** (dans le code) : **français**. Aucun fichier n'est donc
  nécessaire pour un site en français : les chaînes affichées sont celles du code.
- **Traductions fournies** : anglais (`en_US`), espagnol (`es_ES`),
  allemand (`de_DE`), italien (`it_IT`).

## Fichiers

| Fichier | Rôle |
|---|---|
| `gbp-store-locator.pot` | Modèle (toutes les chaînes, sans traduction) — base pour une nouvelle langue. |
| `gbp-store-locator-<locale>.po` | Traductions éditables (Poedit ou éditeur de texte). |
| `gbp-store-locator-<locale>.mo` | Version compilée, **réellement chargée par WordPress**. |
| `po2mo.py` | Compile les `.po` en `.mo` sans avoir besoin de `msgfmt`/gettext. |

Le chargement se fait via `load_plugin_textdomain( 'gbp-store-locator', … )`
dans le fichier principal du plugin.

## Ajouter / modifier une langue

1. **Nouvelle langue** : copier `gbp-store-locator.pot` en
   `gbp-store-locator-<locale>.po` (ex. `…-pt_PT.po`) et le traduire.
   *Pensez à renseigner l'en-tête `Plural-Forms` adapté à la langue.*
2. **Modifier une langue existante** : éditer le `.po` correspondant.
3. **Compiler** :
   ```bash
   python3 po2mo.py              # compile tous les .po du dossier
   python3 po2mo.py monfichier.po
   ```
   (ou `msgfmt fichier.po -o fichier.mo` si gettext est installé)

> ⚠️ Conservez les marqueurs de variables intacts dans les traductions :
> `%s`, `%1$s`, `%2$d`, `%d`, ainsi que `{count}` et `{entity}` (compteur de
> résultats côté JavaScript).

## Régénérer entièrement les fichiers

Les `.po`/`.mo` ont été générés à partir des chaînes du code et d'un dictionnaire
de traductions. Pour une régénération complète (après ajout de nouvelles chaînes
dans le code), reportez-vous au script de build du dépôt ou réextrayez les
chaînes avec WP-CLI : `wp i18n make-pot . languages/gbp-store-locator.pot`.

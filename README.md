# Rakkor — Constructeur de pages visuel WordPress (MVP)

Extension WordPress modulaire de type page builder, légère et sécurisée, conçue pour fonctionner en parfaite harmonie avec `lynxhub-theme` (et tout autre thème WordPress moderne).

## Fonctionnalités
- **Stockage JSON propre** : sauvegardé dans la post meta `_rakkor_layout` (et interrupteur `_rakkor_enabled`) sans shortcodes imbriqués ni pollution du contenu natif.
- **Zéro JavaScript en frontend** : rendu PHP sémantique pur (`includes/class-rakkor-renderer.php`) + CSS ultra-léger (`assets/css/frontend.css`) chargé uniquement sur les pages Rakkor.
- **Éditeur plein écran 2 panneaux** :
  - Accessible depuis **« Modifier avec Rakkor »** dans la liste des pages/articles, la barre d'admin et la boîte latérale de l'éditeur.
  - Sections 1, 2 ou 3 colonnes, drag & drop, aperçu **Desktop / Tablette / Mobile**, Annuler/Rétablir, import/export JSON.
  - **5 widgets MVP** : Titre (`H1`–`H6`), Texte riche, Image (`wp.media`), Bouton (bordure dégradée), Espaceur / Séparateur.
  - Inspecteur **Contenu / Style / Avancé** avec sélecteur de couleur visuel et option **bordure dégradée orange**.
- **Sécurité WordPress** : endpoints REST `/wp-json/rakkor/v1/layout/{id}` protégés par `X-WP-Nonce`, `current_user_can( 'edit_post' )`, et assainissement récursif complet (`Rakkor_Sanitizer`).

## Installation
1. Dans WordPress, allez dans **Extensions → Ajouter une extension → Téléverser une extension**.
2. Sélectionnez `rakkor.zip`, installez puis activez.
3. Ouvrez **Pages** ou **Articles** et cliquez sur **Modifier avec Rakkor**.

## Générer le `.zip` depuis Git
```bash
git archive --format=zip --prefix=rakkor/ -o rakkor.zip HEAD
```

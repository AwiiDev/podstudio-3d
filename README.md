# PODStudio 3D

**Studio de personnalisation 2D/3D pour WooCommerce.** Vos clients créent leur design directement sur la
photo du produit, le voient en 3D, puis l'ajoutent au panier. Vous recevez avec la commande un fichier
d'impression PNG transparent en 300 DPI pour chaque zone.

**[Essayer la démo en ligne →](https://awiidev.github.io/podstudio-3d/)** (un mug, sans inscription ; tout reste dans le navigateur)

![Le studio : éditeur 2D avec l'aperçu 3D du mug en direct](docs/screenshots/studio-2d.webp)

## Ce que fait le studio

- **Sur la vraie photo.** Le design suit les plis, les ombres et la couleur de la variante choisie.
- **Éditeur complet.** Textes stylés, polices, images importées, 5 879 icônes, emojis, QR codes, formes, calques et 27 modèles prêts.
- **Aperçu 3D.** Mug modélisé, rotation 360° du vêtement à partir des photos, ou votre propre modèle GLB.
- **Fichiers prêts pour l'atelier.** Un PNG transparent par zone, à la taille réelle, contrôlé (résolution, débordements) puis joint à la commande.
- **Prix par technique.** DTF, DTG, broderie, sérigraphie, flex… au cm², par couleur ou par point, avec remises par quantité. Le prix est toujours recalculé côté serveur.
- **WooCommerce natif.** Produits simples et variables, panier, commandes, tableau de bord et réglages dans l'administration.
- **Mobile.** Le studio occupe l'écran et les outils passent en panneaux du bas.

| Aperçu 3D | Sur mobile | Ce que reçoit la boutique |
|---|---|---|
| ![Mug en 3D](docs/screenshots/mug-3d.webp) | ![Studio sur mobile](docs/screenshots/mobile.webp) | ![Récapitulatif avec fichier d'impression](docs/screenshots/recapitulatif.webp) |

## Vous voulez ce studio sur votre boutique ?

Installation, configuration de vos produits et de vos tarifs, photos et formation : **AwiiDev** s'en occupe, depuis Alger.

- WhatsApp : [+213 660 90 51 35](https://wa.me/213660905135?text=Bonjour%20AwiiDev%2C%20je%20suis%20int%C3%A9ress%C3%A9%20par%20PODStudio%203D.)
- Site : [awiidev.site](https://awiidev.site)
- Facebook : [facebook.com/awiidev](https://facebook.com/awiidev)

---

## Pour les développeurs

```
POD/
├── podstudio-3d/            Extension WordPress (PHP 8.2+)
│   ├── podstudio-3d.php     Point d'entrée
│   ├── includes/            Code PHP (namespace PODStudio\…)
│   ├── admin/               JS/CSS de l'administration
│   ├── studio/              Studio client : React + TypeScript + Konva + Three.js (Vite)
│   ├── assets/build/        Studio compilé (généré, non versionné)
│   ├── languages/           .pot, fr_FR (.json source → .l10n.php/.po générés)
│   ├── tests/               Tests unitaires PHP, intégration HTTP, jeux de données partagés
│   └── tools/               i18n, construction du ZIP
├── license-server/          Service de licences (PHP 8.2 + SQLite/MySQL, Ed25519)
├── demo/                    Démo statique (GitHub Pages) : le vrai studio, serveur simulé dans le navigateur
├── tools/build-demo.mjs     Copie le studio compilé dans demo/studio
└── docs/                    Architecture, sécurité, limites, tests, modèles 3D
```

Prérequis : WordPress 6.5+, WooCommerce, PHP 8.2+ avec GD ou Imagick (`sodium` conseillé), Node 20+ pour compiler le studio.

### Installer en local

1. Copier ou relier `podstudio-3d/` dans `wp-content/plugins/` d'un WordPress local avec WooCommerce.
2. Compiler le studio :

   ```bash
   cd podstudio-3d/studio
   npm install
   npm run build          # ou : npm run dev (recompile à chaque sauvegarde)
   ```

3. Activer l'extension, puis cocher « Activer la personnalisation » dans l'onglet PODStudio d'un produit.
4. Licence en développement : sur un site local (`WP_ENVIRONMENT_TYPE` à `local` ou `development`, hôte `localhost`, `127.0.0.1` ou en `.local`/`.test`), le studio fonctionne sans licence. Sinon, lancer le serveur de licences de développement : `php -S 127.0.0.1:8098 -t public` dans `license-server/` (voir son README).

### Tests

```bash
php podstudio-3d/tests/php/run.php                                  # unitaires PHP (schéma, validation, prix, jetons)
cd podstudio-3d/studio && npx vitest run                            # unitaires TS (mêmes cas que PHP)
php podstudio-3d/tests/integration/rest-flow.php http://localhost/<site> product/<produit>
php license-server/tests/run.php                                    # service de licences (HTTP + concurrence)
```

Résultats et périmètre : [docs/TESTING.md](docs/TESTING.md). État de chaque phase : [docs/STATUS.md](docs/STATUS.md).

### Démo statique

```bash
cd podstudio-3d/studio && npm ci && npm run build && cd ../..
node tools/build-demo.mjs
cd demo && python -m http.server 8080      # puis http://localhost:8080
```

Le workflow [.github/workflows/pages.yml](.github/workflows/pages.yml) fait la même chose à chaque push sur `main` et publie `demo/` sur GitHub Pages.

### Construire le ZIP commercial

```bash
php podstudio-3d/tools/build-zip.php     # refuse tant que la clé publique "dev" est présente
```

Avant une vraie version : générer la clé de production sur le serveur de licences
(`php bin/keygen.php prod1 --write-plugin-key=../podstudio-3d/includes/License/public-keys.php`),
retirer la clé `dev` de `public-keys.php`, puis construire. Les clés privées restent dans
`license-server/var/`, qui n'est jamais versionné.

## Licence

GPL-2.0-or-later, comme WordPress. Voir [LICENSE](LICENSE). Les emojis de la démo viennent de
[Fluent Emoji](https://github.com/microsoft/fluentui-emoji) (MIT) et la police Anton est sous licence SIL OFL.

© AwiiDev

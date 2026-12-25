# Architecture

## Vue d'ensemble

```
Navigateur (fiche produit)                    WordPress / WooCommerce                         Service de licences
──────────────────────────                    ───────────────────────                         ───────────────────
loader.js (2 Ko) ── clic ──► studio (lazy)    REST podstudio/v1 ─► DesignService              /v1/activate
  Shadow DOM, React                             │  DesignDocument (schéma + validation)         /v1/refresh
  Éditeur 2D (Konva)    ── autosave PUT ──►     │  Pricing (prix serveur)                       /v1/deactivate
  Aperçu 3D (Three.js)                          │  FileStore (stockage privé)                   /v1/update-check
  Rendu des fichiers    ── PNG par zone ──►     │                                               /v1/download (lien signé)
  d'impression                                  ├─ CartIntegration (prix, snapshot)
                        ── /cart ──►            ├─ OrderIntegration (CRUD commandes, HPOS)     LicenseManager ◄─ jeton Ed25519
                                                ├─ ProductionQueue (Action Scheduler)          Updater (SHA-256)
                                                └─ Admin (tableau de bord, designs, réglages)
```

## Modules PHP (`podstudio-3d/includes`)

| Dossier | Rôle |
|---|---|
| `Install/` | Tables (`dbDelta`), capacités, tâches planifiées |
| `Security/` | `Capabilities` (`podstudio_manage`), `Ownership` (propriétaire utilisateur ou cookie invité), `RateLimiter` |
| `Storage/` | `FileStore` (fichiers privés, validation d'images, ré-encodage, streaming autorisé), `Cleanup` (rétention) |
| `Designs/` | `DesignDocument` (schéma v1, normalisation, contrôles qualité), `DesignRepository` (persistance), `DesignService` (cas d'usage) |
| `Products/` | `ProductConfig` (zones, frais, modèle, couleurs), `Pricing` |
| `Rest/` | Routes `podstudio/v1` |
| `Woo/` | Panier et commandes |
| `Production/` | Préparation asynchrone des fichiers de production, contrat `ProviderInterface` |
| `License/` | `TokenVerifier` (Ed25519), `LicenseManager`, `Updater` |
| `AI/` | `AiSettings` (fournisseur par opération, clés côté serveur, quotas, coûts), `AiService` (tâches asynchrones Action Scheduler + exécution paresseuse, stockage des résultats), `AiRest`, `Providers/` (Stability, remove.bg, OpenAI, Meshy, simulateur de dev), `GlbWriter` |
| `Admin/` | Menus, liste des designs, fiche design, diagnostics, téléchargements, écran commande |
| `Frontend/` | `StudioLoader` (chargement conditionnel, données de démarrage), `StudioStrings` (i18n, généré) |

## Modèle de données

| Table | Contenu |
|---|---|
| `podstudio_designs` | `uuid` public, produit/variation, propriétaire (`owner_user_id` ou hash du jeton invité), `status`, `revision`, `document` (JSON), `validation`, `pricing`, `order_id` |
| `podstudio_files` | Téléversements, aperçus, fichiers d'impression : chemin relatif généré, MIME vérifié, dimensions, `sha256`, révision du design |
| `podstudio_design_assets` | Images référencées par chaque design (sert à la rétention) |
| `podstudio_audit_log` | Actions administratives et événements de licence (sans secrets) |

Cycle de vie d'un design : `draft` (éditable, autosave avec révision optimiste) → `snapshot` (copie
immuable créée à l'ajout au panier, porte les fichiers d'impression) → `ordered` (liée à une commande,
jamais purgée automatiquement) → `archived`.

## Document de design (schéma v1)

Unités physiques : millimètres dans le repère de la zone ; `(x, y)` est le **centre** de l'objet,
`rotation` en degrés autour du centre. Types : `text`, `image` (référence UUID d'un fichier
téléversé + recadrage en fractions), `rect`, `ellipse`, `triangle`, `star`. Le serveur reconstruit le
document à partir d'une liste blanche de champs (tout le reste est ignoré), refuse les polices hors
liste, les couleurs invalides, les zones inconnues, les doublons d'identifiants et les nombres non finis.
Le même jeu de cas (`tests/fixtures/validation-cases.json`) est exécuté par le validateur PHP et par
son miroir TypeScript pour garantir que les alertes affichées en direct correspondent à celles du serveur.

## Réalisme (studio)

- `render/photo.ts` : analyse d'une photo produit (silhouette, cartes d'ombres/reflets, champ de déformation,
  teinte par variante), mise en cache.
- `editor/Canvas2D.tsx` : en mode photo, la scène est la photo du produit ; le design est dessiné puis ombré
  (`source-atop`) et découpé à la silhouette (`destination-in`) en direct.
- `render/mockup.ts` : maquette finale (impression déformée selon les plis), utilisée par l'aperçu réaliste et le panier.
- `viewer/engine.ts` : mug exact, GLB réel ou IA avec projection par vue (`projectionFor`), T-shirt stylisé en dernier recours.
- `render/nodes.ts` : texte en couches (effets, courbes `TextPath`, dégradés), identique à l'écran et à l'impression.

## Séparation demandée au §5.4

1. **Document source** : JSON ci-dessus (base de données).
2. **Rendu 2D de zone** : `render/zoneRenderer.ts`, une seule fonction de dessin (`render/nodes.ts`)
   partagée par l'éditeur, les textures et l'export.
3. **Texture 3D** : rendu de zone à 512–1024 px appliqué en décalque (modèle intégré) ou sur les UV
   d'un maillage nommé (GLB).
4. **Export de production** : rendu de zone à `largeur_mm / 25,4 × DPI` (3543 × 4724 px pour
   300 × 400 mm à 300 DPI), PNG transparent, envoyé par zone, vérifié et haché par le serveur.

## Parcours d'ajout au panier

1. Sauvegarde forcée (révision à jour) → 2. contrôles locaux (bloquants / avertissements confirmés) →
3. rendu et envoi d'un PNG par zone utilisée → 4. aperçu 3D (768 px) → 5. `POST /designs/{id}/cart` :
le serveur revalide le document, vérifie la présence et les dimensions des fichiers pour **cette**
révision, calcule le prix, crée le snapshot, ajoute la ligne au panier. Le prix de la ligne est
recalculé à chaque calcul de panier à partir du snapshot et d'un produit relu en base.

À la commande (checkout classique **et** blocs) : la ligne reçoit `_podstudio_design`, le snapshot passe
en `ordered`. Au passage en `processing`/`completed`, une action asynchrone vérifie le SHA-256 de chaque
fichier et écrit un manifeste de production sur la ligne. L'envoi à un fournisseur POD sera une étape
séparée et idempotente (`Production/Providers/ProviderInterface.php`).

## API REST (`/wp-json/podstudio/v1`)

| Méthode | Route | Rôle |
|---|---|---|
| POST | `/designs` | Créer un brouillon pour un produit personnalisable |
| GET | `/designs/{uuid}` | Lire un design (propriétaire ou gestionnaire) |
| PUT | `/designs/{uuid}` | Enregistrer (`revision` attendue → 409 si conflit) |
| POST | `/designs/{uuid}/renders` | Fichier d'impression (`kind=print`, `zone`) ou aperçu (`kind=preview`) |
| POST | `/designs/{uuid}/cart` | Valider, figer et ajouter au panier |
| POST | `/uploads` | Téléverser une image (PNG/JPEG/WebP, ré-encodée) |
| GET | `/files/{uuid}` | Servir un fichier privé après contrôle d'accès |

Toute route qui modifie des données exige l'en-tête `X-PODStudio-Request: 1` ; les utilisateurs
connectés envoient aussi `X-WP-Nonce`. La propriété est vérifiée sur l'enregistrement à chaque appel ;
« inexistant » et « pas à vous » renvoient la même 404.

## Choix techniques

- **Konva** plutôt que Fabric.js pour l'éditeur 2D : modèle déclaratif via react-konva, rendu hors écran
  simple (`toCanvas` avec `pixelRatio`) pour les exports haute résolution. *Aucun prototype comparatif
  n'a été réalisé* (demandé en phase 0) ; à faire si un besoin non couvert apparaît (texte courbé, filtres).
- **Three.js direct** (sans React Three Fiber) : cycle de vie explicite, rendu à la demande et libération
  complète des ressources GPU plus faciles à garantir.
- **Shadow DOM** pour le studio : les CSS du thème ne cassent pas le studio et inversement.
- **Rendu côté navigateur des fichiers d'impression** : aucun moteur de rendu serveur (Imagick + polices)
  à installer chez le marchand. Le serveur vérifie format, dimensions, ratio, et hache le fichier.
  Limite : voir [KNOWN-LIMITATIONS.md](KNOWN-LIMITATIONS.md).
- **Licences** : service séparé, Ed25519, jetons de 14 jours, période de grâce de 7 jours côté plugin.

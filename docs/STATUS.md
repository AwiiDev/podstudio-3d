# État d'avancement par rapport au cahier des charges

Légende : ✅ fait et testé · 🟡 fait, non vérifié en conditions réelles ou partiel · ⬜ non commencé

## Parcours MVP (§18)

| Étape | État |
|---|---|
| 1. Installation sur WordPress | ✅ |
| 2. Activation d'une licence valide | ✅ service + client testés ensemble |
| 3. Configuration d'un produit (T-shirt, casquette, mug, sweat, tote, affiche, coque…) | ✅ types, vues photo, cadre d'impression visuel |
| 4. Création d'un design **directement sur la photo réelle du produit** | ✅ testé dans Chromium (desktop + mobile) |
| 5. Prévisualisation réaliste | ✅ photo (plis, ombres, découpe, teinte) · ✅ 3D mug exact · 🟡 3D IA (mécanisme testé avec le simulateur) |
| 6. Export du fichier d'impression | ✅ |
| 7. Ajout au panier | ✅ prix serveur, snapshot immuable, aperçu photoréaliste |
| 8. Création de commande | ✅ checkout blocs, stockage classique et HPOS |
| 9. Consultation dans l'administration | ✅ |
| 10. Transmission fournisseur ou export manuel | ✅ export manuel · ⬜ connecteurs POD |

## Phases (§16)

| Phase | État | Reste à faire |
|---|---|---|
| 0 — Recherche et architecture | 🟡 | Prototype comparatif Konva/Fabric, étude concurrentielle chiffrée |
| 1 — Fondations | ✅ | — |
| 2 — Éditeur 2D | ✅ / 🟡 | Fait : calques, texte, effets 3D/néon/ombre/lueur/double contour, texte courbe, dégradés, 8 styles, **27 modèles × 10 palettes**, **5 879 icônes** avec recherche, **QR codes**, **filtres d'image** (N&B, sépia, négatif, duotone, luminosité, contraste), **images découpées en formes**, **polices Google (1 950) et téléversées**, modèles du marchand (création depuis un design, import/export de packs), **groupes, répartition, copier/coller le style, guides d'alignement entre objets, dessin à main levée, lignes et flèches, couleurs récentes et pipette**. **3 240 styles de texte** (58 recettes × 30 palettes × polices), **224 phrases prêtes** par occasion (FR/EN), **1 594 emojis Fluent 3D et plats** (MIT, installés depuis l'admin). Reste : bibliothèque de cliparts sous licence |
| 3 — 3D et réalisme | ✅ / 🟡 | Fait : rendu photo réaliste en direct, **vraie rotation 360° en WebGL** (corps reconstruit rangée par rangée depuis les silhouettes, torse + manches, textures des vraies photos ; le design s'enroule autour du corps par longueur d'arc et apparaît aussi sur les autres faces dans l'éditeur 2D), **séquence 360° de photos réelles** (24 à 72 photos : chaque angle est une vraie photo), **découpage automatique d'une planche de vues** (+ miroir pour le côté opposé), projection sur tout modèle, mug exact, modèle IA, **édition directe sur le modèle 3D** (sélection et glisser). L'enveloppe 3D reconstruite depuis les silhouettes a été retirée (rendu jugé non réaliste). Reste : test avec de vraies clés Meshy/Stability et de vraies photos studio ; mise à l'échelle et rotation directement en 3D |
| 4 — WooCommerce et production | ✅ | **Tarification par technique** (DTF, DTG, sérigraphie, broderie, flex, sublimation, écusson, gravure, UV — éditables) : prix au cm², paliers, couleurs, points de broderie, mise en route, minimum, remises par quantité, limites de production ; calcul identique studio/serveur. Reste : checkout classique à tester |
| 5 — IA | ✅ / 🟡 | Fait et testé avec le simulateur : génération, détourage, amélioration ×4, détourage des photos produit, 3D depuis photos, quotas, coûts, clés côté serveur. Reste : **essai avec vos clés réelles** (adaptateurs Stability, remove.bg, OpenAI, Meshy écrits mais jamais appelés en vrai) |
| 6 — Connecteurs POD | ⬜ | Contrat prêt (`ProviderInterface`) ; Printful/Printify à développer en sandbox |
| 7 — Renforcement | 🟡 | Audit externe, compatibilité multi-thèmes, clé de production, validation Envato |

## Ce qu'il faut de votre part

1. **Photos studio du produit** (devant, dos, côtés ; fond uni ou PNG transparent) : la qualité du rendu dépend
   directement d'elles. La photo de démo actuelle est une photo libre froissée, utilisée seulement pour les tests.
2. **Clés API** des fournisseurs IA que vous choisissez (Réglages → IA), pour activer et valider les appels réels.
3. Pour une rotation **sans aucune déformation**, choisir dans la fiche produit (PODStudio → « Rotation 3D / 360° ») :
   une **séquence de 24 à 72 vraies photos**, un **fichier 3D GLB prêt**, ou — optionnel — une **clé Meshy ou Stability**
   saisie directement dans ce bloc pour générer le modèle depuis les photos. Sans rien de cela, la rotation est
   reconstruite depuis les 4 photos des vues (« Automatique » choisit toujours la meilleure source disponible).

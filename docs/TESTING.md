# Rapport de tests

## Mise à jour du 29/10/2026 — source de la rotation 3D / 360° et IA optionnelle

| Suite | Résultat |
|---|---|
| PHP unitaires (`tests/php/run.php`) | 94/94 (+5 : choix de la source, filtrage modèle/séquence) |
| Admin WP-CLI (source + clé IA depuis la fiche produit) | 14/14 : fournisseurs listés (Meshy, Stability), clé invalide refusée, clé enregistrée sans jamais être renvoyée ni autochargée, fournisseur par défaut assigné, test de connexion avec fausse clé → échec propre, job lancé avec le fournisseur choisi, repli si fournisseur sans 3D, rendu du panneau |
| IA HTTP (`tests/integration/ai-flow.php`) | 16/16 |
| Navigateur (`e2e/admin-render.mjs`) | 4 sources → bons panneaux, génération sans clé → demande la clé, lien « Obtenir une clé » par fournisseur, clé mal formée → message clair ; aucune erreur JS (seul le 400 volontaire) |

Non relancé : le parcours commande complet (`rest-flow.php`), car le disque C: n'avait plus que ~70 Mo libres. Le code de commande n'a pas changé.

## Mise à jour du 28/10/2026 — vraie rotation 360°, techniques et tarifs, styles de texte, emojis, performance

| Suite | Résultat |
|---|---|
| Unitaires PHP | **89 / 89** (+ 8 cas de tarification partagés avec le studio, techniques, emojis) |
| Unitaires TypeScript | **47 / 47** (+ modèle du corps 360°, mêmes 8 cas de tarification, 3 240 styles valides côté serveur) |
| Parcours HTTP / IA / licences | **33/33** (+ technique choisie facturée, photo refusée en broderie, repli sur la technique par défaut) · 16/16 · 28/28 |
| Bibliothèque d'emojis | installation réelle depuis npm, empreinte SHA-512 vérifiée : 1 594 emojis (1 561 en 3D) en ~20 s |
| Navigateur | 0 erreur : rotation à 0/22/45/…/180°, séquence 360° (24 images de test, retirées ensuite), techniques et détail du prix, styles, phrases, emojis, admin |
| Performance | ouverture 1,8 s → 1,0–1,7 s ; blocages 435 ms → < 210 ms (analyse photo dans un Web Worker) ; 360° prêt en 0,5–0,8 s, 60 i/s |

Défauts trouvés et corrigés : `atan(-0, x)` mal évalué par certains GPU (design en miroir à 0°), lettres du devant
réapparaissant au dos via les manches, double manche (photo de côté plaquée sur le torse), mot réservé GLSL `half`,
mauvais espace de noms `Capabilities` (erreur critique de l'admin), cartes de technique qui se chevauchaient.

## Mise à jour du 27/10/2026 — 360° photographique, planche de vues, fonctions type Canva

| Suite | Résultat |
|---|---|
| Unitaires PHP | **73 / 73** (+ découpage de planche, miroir, dessin : bornage des points, nombre impair et trop de points refusés, identifiant de groupe validé, flèche) |
| Unitaires TypeScript | **27 / 27** (+ grouper/dégrouper, sélection du groupe entier, répartition, coller le style filtré par type, couleurs récentes) |
| Parcours HTTP / IA / licences | 30/30 · 16/16 · 28/28 |
| Navigateur (`e2e/canva.mjs`, `e2e/explore-spin.mjs`) | 0 erreur : lignes, flèche, étoile, dessin à main levée sur le polo, Ctrl+G / Ctrl+Maj+G, répartition ; rotation 360° glisser + automatique |

Défauts trouvés et corrigés : fichier d'impression d'une zone « tout le vêtement » (560 × 633 mm à 300 DPI = 49 Mpx)
refusé par la limite de pixels des téléversements clients — les rendus d'impression sont maintenant limités à la taille
de leur zone ; flèche par défaut trop fine et trop longue (pointe coupée par la silhouette du produit) — taille
proportionnelle à la zone ; teinte partagée entre une vue et son miroir (cache indexé par photo).

## Mise à jour du 26/10/2026 (2) — modèles, icônes, polices, QR, filtres, édition 3D

| Suite | Résultat |
|---|---|
| Unitaires PHP | **62 / 62** (+ icônes, QR, filtres/masques, modèles : import sans images, ajustement au cadre, liste blanche) |
| Unitaires TypeScript | **23 / 23** (+ icônes des modèles existantes, polices, palettes, QR) |
| Parcours HTTP / IA / licences | 30/30 · 16/16 · 28/28 |
| Import Google Fonts réel (Anton) | 3 WOFF2 hébergés localement, CSS sans référence à Google, design accepté par le serveur ; catalogue 1 950 familles |
| Navigateur | 0 erreur : modèles + palette, recherche d'icônes, édition 3D sur le mug (X 115 → 128,2 mm après glisser) |

Défauts trouvés et corrigés : corruption d'encodage de deux fichiers source par une commande PowerShell (relus en ANSI),
rangées compressées dans les panneaux (flex-shrink), pastilles de palette de hauteur nulle (boutons flex dans Chrome),
échec passager du catalogue Google Fonts mis en cache une heure (ramené à 10 min).

## Mise à jour du 26/10/2026 — réalisme photo, IA, effets de texte

| Suite | Commande | Résultat |
|---|---|---|
| Unitaires PHP | `php podstudio-3d/tests/php/run.php` | **53 / 53** (+ effets de texte, cadre photo, 8 préréglages produit) |
| Unitaires TypeScript | `npx vitest run` | **18 / 18** (+ projection 3D sur modèle quelconque) |
| Parcours complet HTTP | `tests/integration/rest-flow.php` | **30 / 30** |
| IA par HTTP (fournisseur simulé) | `tests/integration/ai-flow.php` | **16 / 16** : génération, détourage, ×4, isolation clients, invite invalide, quotas, routes marchand |
| IA marchand (WP-CLI) | modèle 3D depuis photos | tâche → attente → GLB valide → médiathèque → affecté au produit |
| Service de licences | `license-server/tests/run.php` | **28 / 28** |
| Navigateur (Playwright + Chromium) | `e2e/*.mjs` | 0 erreur console : studio desktop/mobile, 8 styles de texte, aperçu réaliste, projection 3D, panneau IA, écran produit admin |

Défauts trouvés en navigateur et corrigés : couleurs 3D délavées (mappage tonal ACES → Neutral), mini-vue 3D qui
masquait la zone, boutons d'action empilés, points parasites autour du produit détouré (plus grand objet connexe +
érosion), cadrage sur la photo entière au lieu du produit, fond noir de l'aperçu réaliste (JPEG sans transparence),
vignette de style invisible (spécificité CSS), mise en page des cartes de vues cassée par les styles WooCommerce,
double appel `GET /ai`.

## Rapport v0.1.0 (26/10/2026)

Environnement : Windows 11, XAMPP (Apache 2.4, PHP 8.2.12, MariaDB 10.4.32), WordPress 7.1.3 fr_FR,
WooCommerce 11.2.1, thème Twenty Twenty-Five, Node 20.18.

| Suite | Commande | Résultat |
|---|---|---|
| Unitaires PHP | `php podstudio-3d/tests/php/run.php` | **40 / 40** |
| Unitaires TypeScript | `cd podstudio-3d/studio && npx vitest run` | **12 / 12** |
| Vérification de types | `npx tsc --noEmit` | 0 erreur |
| Intégration HTTP (stockage classique) | `php podstudio-3d/tests/integration/rest-flow.php …` | **30 / 30** |
| Intégration HTTP (HPOS activé, sans synchro) | idem | **30 / 30** |
| Service de licences | `php license-server/tests/run.php` | **28 / 28** (3 exécutions consécutives) |
| Client de licence dans WordPress | scénario WP-CLI (activation, panne serveur, jeton modifié, clone, transfert) | conforme |
| Mises à jour privées | scénario WP-CLI (paquet valide, paquet altéré, URL étrangère) | conforme |
| Diagnostics | Réglages → Diagnostic | 14 OK, 1 avertissement (serveur de licences non configuré, avant configuration) |

## Scénarios négatifs couverts (§14.2)

Accès au design d'un autre client (lecture, écriture) · téléchargement direct du fichier d'un autre client ·
référence à l'image d'un autre client · accès direct au dossier privé (403) · prix envoyé par le navigateur
(ignoré) · requête sans en-tête anti-CSRF (403) · PHP déguisé en PNG · SVG avec script · polyglotte PNG+PHP
(charge supprimée par ré-encodage) · police non autorisée · zone inconnue · injection CSS dans une couleur ·
nombres non finis · identifiants dupliqués · trop d'objets · révision périmée (409) · fichier d'impression aux
mauvaises dimensions · panier sans fichiers d'impression · variation d'un autre produit · modification d'un
snapshot (409) · utilisateur sans capacité sur les écrans admin · `admin-post` sans connexion.

Licence : réutilisation d'un jeton sur une autre installation · deuxième site · même installation depuis
une autre adresse · 12 activations concurrentes (processus séparés) → 1 succès · mauvais secret · clone
avec identifiant et secret copiés · charge utile modifiée · signature d'une autre clé · `alg: none`,
`HS256` · clé publique utilisée comme secret HMAC · émis dans le futur · révocation · lien de
téléchargement altéré ou pour un autre fichier · JSON malformé · injection dans `install_id`.

## Défauts trouvés et corrigés pendant les tests

1. **Service de licences — « database is locked » sous concurrence** : un `SELECT` au curseur non fermé
   gardait une transaction de lecture SQLite ouverte ; l'écriture suivante échouait immédiatement en WAL.
   Le premier test de concurrence (via le serveur HTTP intégré de PHP, qui sérialise les requêtes) ne le
   révélait pas ; il a été remplacé par 12 processus réellement concurrents. Correction : `Database::one()`
   / `scalar()` ferment toujours le curseur.
2. **Bouton « Personnaliser » absent sur les thèmes blocs** : le gabarit est rendu avant
   `wp_enqueue_scripts` ; les données de démarrage sont désormais préparées à la demande.
3. **DPI affiché 299 au lieu de 300** (troncature) : arrondi corrigé.
4. **Avis WordPress 6.7+** sur le chargement trop précoce des traductions : déplacé sur `init`.
5. **Test de mise à jour faussement positif** : le paquet altéré était refusé à cause d'une URL locale,
   pas du contrôle d'intégrité ; l'environnement de dev autorise désormais explicitement l'hôte local
   et le test vérifie bien le SHA-256.

## Non couvert à ce jour

Tests navigateur du studio (interaction, WebGL, export réel sur mobile) · checkout classique ·
compatibilité multi-thèmes/plugins · performances mesurées · audit de sécurité externe.

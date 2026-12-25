# Réalisme : photos, modèles 3D et IA

## 1. Vues photo (recommandé, tous produits)

Pour chaque vue (devant, dos, côtés, dessus), le marchand choisit **une vraie photo du produit** et place le cadre
d'impression dessus (ou « Tout le produit » pour l'impression intégrale). Le client crée directement sur la photo ;
le studio en tire la silhouette, les ombres et reflets des plis et un champ de déformation, et l'impression épouse le
tissu en direct. L'aperçu réaliste et la vignette du panier utilisent le même rendu.

Photos idéales : studio, produit blanc ou clair (recoloré pour chaque variante), fond uni ou PNG transparent,
≥ 1600 px. « Détourer (IA) » retire le fond d'une photo existante.

## 2. Modèle 3D réel

Trois sources, par ordre de réalisme habituel :
- **GLB fourni** (scan ou modélisation du produit réel) ;
- **GLB généré par IA depuis les photos des vues** (bouton sur la fiche produit ; Meshy multi-vues ou Stability SF3D) ;
- **Mug** : géométrie exacte intégrée (impression enveloppante précise).

Le design est **projeté** sur le modèle depuis la direction de chaque vue, aligné grâce à la silhouette détectée
sur la photo de cette vue : aucun dépliage UV n'est nécessaire, tout objet fonctionne.
Sans photo ni modèle, un T-shirt stylisé généré en code sert de dernier recours.

## Contrat d'un GLB fourni

Le marchand peut aussi téléverser un fichier **glTF binaire (.glb)** :
Produit → onglet PODStudio → « Modèle 3D (GLB) ».

## Contrat du fichier

| Élément | Règle |
|---|---|
| Maillage d'une zone | Nommé `podstudio_zone_<id de zone>` (ex. `podstudio_zone_front`), ou nom libre saisi dans la colonne « Maillage GLB » de la zone |
| UV de la zone | De 0 à 1 sur toute la surface imprimable, orientées comme l'image (haut de l'image = haut de la zone, sans miroir) |
| Proportions | Le rectangle UV doit avoir les proportions de la zone (ex. 300 × 400 mm → 3:4), sinon le design est déformé |
| Tissu | Les maillages nommés `podstudio_fabric*` prennent la couleur de la variante (matériau `MeshStandardMaterial` / PBR) |
| Échelle | Libre : le modèle est recentré et mis à l'échelle automatiquement |
| Poids conseillé | < 5 Mo, textures ≤ 2048 px, maillages ≤ 100 k triangles |
| Licence | Le marchand doit détenir les droits d'usage commercial du modèle |

Le maillage de zone peut être une copie légèrement décalée de la surface du vêtement (méthode
« décalque ») ou une partie du vêtement lui-même : le design est dessiné par-dessus, avec transparence.

En cas d'échec de chargement, le studio affiche un message et revient au modèle intégré.

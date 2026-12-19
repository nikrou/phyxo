# Mogueran — cahier des charges

Mogueran est le nouveau thème public de Phyxo 6. Il reprend les fonctionnalités et les possibilités de
personnalisation du thème Piwigo **Bootstrap Darkroom**, écrites directement en **Bootstrap 5**. Comme le code de
Bootstrap Darkroom ne peut pas être repris (voir la licence ci-dessous), passer d'abord par Bootstrap 4 obligerait à
tout écrire deux fois.

## Licence : ne pas copier le code de Bootstrap Darkroom

Bootstrap Darkroom (<https://github.com/Piwigo/piwigo-bootstrap-darkroom>) est sous licence **Apache 2.0**
(« Copyright 2017 Thomas Kuther », et ses nombreux contributeurs). Pour la FSF, l'Apache 2.0 n'est pas compatible
avec la GPLv2, et Phyxo est en GPL-2.0-only. Mogueran reprend donc les **fonctionnalités** décrites ici, avec un code
écrit pour Phyxo : ni templates, ni SCSS, ni JavaScript, ni PHP copiés depuis Bootstrap Darkroom.

Les composants tiers que Bootstrap Darkroom utilise ont leurs propres licences, à vérifier avant de les intégrer. Les
« Photography Icons » de Dmitry Baranovskiy, par exemple, sont sous CC BY 3.0.

## Inventaire des options de Bootstrap Darkroom

Source : branche `master` du dépôt, lue le 2026-12-18 (`README.md`, `include/config.php` en version de configuration
20, `admin/admin.inc.php`, `admin/template/settings.tpl`, `language/en_UK/theme.lang.php`). Cette section décrit le
comportement des options, pas leur code.

Bootstrap Darkroom enregistre tous ses réglages ensemble, en JSON, dans un seul paramètre de configuration
(`bootstrap_darkroom`), avec un numéro de version pour les faire évoluer. Seul le CSS personnalisé est enregistré à
part, dans un fichier (`local/bootstrap_darkroom/custom.css`). La page d'admin du thème a trois onglets, Apparence,
Composants et Réseaux sociaux, et un seul bouton pour tout enregistrer.

### 1. Apparence

**Thème de couleurs**, liste déroulante avec un aperçu de chaque thème. Par défaut : `material-darkroom` (le README
annonce Darkroom, mais le code dit autre chose). Il choisit la feuille de style complète :

- Darkroom : `bootstrap-darkroom` (le thème sombre peu contrasté propre au thème), `bootstrap-default` ;
- Material : `material-darkroom`, et 11 teintes (amber, blue, brown, deep-orange, deep-purple, indigo, light-green,
  lime, purple, red, teal) ;
- Bootswatch, 21 thèmes : cerulean, cosmo, cyborg, darkly, flatly, journal, litera, lumen, lux, materia, minty,
  pulse, sandstone, simplex, sketchy, slate, solar, spacelab, superhero, united, yeti ;
- `custom` : une feuille de style compilée soi-même à partir d'un fichier Sass, en dehors de l'admin.

Le style des deux barres de navigation (principale et secondaire : claire ou sombre, couleur de fond) dépend de la
famille choisie. Il n'est pas réglable à part.

| Groupe | Option | Type | Défaut | Effet |
|---|---|---|---|---|
| Pleine largeur | Activé | case à cocher | non | Le contenu occupe toute la largeur de l'écran |
| | 6 colonnes au-delà de 1680 px | case à cocher | oui | Grille de vignettes plus dense sur grand écran ; visible seulement si « Activé » est coché |
| Logo | Activé | case à cocher | non | Une image remplace le titre texte |
| | Chemin | texte | vide | Chemin relatif à l'installation ; visible seulement si « Activé » est coché |
| En-tête de page | Style de bannière | liste : jumbotron, image « hero », aucune | jumbotron | Bandeau en haut des pages |
| | Image de fond | texte (URL ou chemin) | vide | Seulement avec l'image « hero » |
| | Intégrer la barre de navigation secondaire | case à cocher | oui | Seulement avec l'image « hero » |
| | Toute la hauteur de l'écran | case à cocher | non | Seulement avec l'image « hero » |
| Pages d'albums | Albums en « media wells » | liste : jamais, toujours, mobile seulement | jamais | Liste d'albums avec vignettes carrées, à la manière d'un thème mobile |
| | Description des albums dans la grille | case à cocher | non | |
| | Nombre de photos (album et sous-albums) | case à cocher | oui | |
| Pages de vignettes | Légende sous la vignette | case à cocher | oui | |
| | Description au lieu du titre | case à cocher | non | |
| | Lien de la vignette | liste : page de la photo, diaporama PhotoSwipe, PhotoSwipe sur mobile seulement | page de la photo | Les choix PhotoSwipe sont grisés si PhotoSwipe est désactivé |
| | Style de la description de l'album | boutons radio : simple (titre centré), avancé (texte libre aligné à gauche) | simple | |
| | Nombre de photos dans le fil d'Ariane | case à cocher | non | |
| Page d'une photo | Position des informations | liste : cartes sous l'image, onglets sous l'image, barre latérale, aucune | cartes | |
| CSS personnalisé | CSS | zone de texte | vide | CSS ajouté après celui du thème |

### 2. Composants

| Groupe | Option | Type | Défaut | Effet |
|---|---|---|---|---|
| Carrousel (Slick) | Activé | case à cocher | oui | Bandeau des photos de l'album sous la photo affichée |
| | Chargement | liste : à la demande, progressif | à la demande | |
| | Défilement en boucle | case à cocher | non | |
| | Photo courante centrée | case à cocher | non | Meilleur rendu avec le défilement en boucle |
| PhotoSwipe | Activé | case à cocher | oui | Diaporama plein écran, avec prise en charge des vidéos |
| | Intervalle du défilement automatique | nombre, de 1 000 à 50 000 ms | 3 500 | |
| Recherche rapide | Dans la barre de navigation | case à cocher | oui | |
| Commentaires | Type | boutons radio : Piwigo, Disqus | Piwigo | |
| | Identifiant Disqus (« shortname ») | texte | vide | Seulement avec Disqus |
| Nuage de tags | Type | boutons radio : simple, canvas HTML5 | simple | |

### 3. Réseaux sociaux

| Option | Type | Défaut | Effet |
|---|---|---|---|
| Activé | case à cocher | oui | Interrupteur général ; masque les options suivantes quand il est décoché |
| Twitter, Facebook, Pinterest, VK | une case à cocher par réseau | oui | Boutons de partage |
| Boutons colorés au lieu d'icônes | case à cocher | non | |

### Ce qui fait partie du thème sans être une option

- Mise en page responsive : barres de navigation, carrousel, visionneuse.
- Vidéos lues en HTML5, aussi dans PhotoSwipe.
- Chargement des images à la demande et choix automatique de leur taille.
- Gestes de balayage et de toucher sur mobile.

### Bizarreries relevées dans le code (à ne pas reproduire)

Ces points viennent de la lecture du code, rien n'a été lancé.

- Le menu « thème Bootswatch » se remplit à partir de l'API de Bootswatch pour Bootstrap 3, et ne semble jamais
  s'afficher.
- Le réglage `material_color` existe dans la configuration mais n'apparaît pas dans l'admin.
- Il existe des libellés sans option correspondante : « Show basic EXIF metadata », et une bannière jumbotron sur
  les pages d'albums.

## Ce qui en découle pour mogueran

- **Couleurs** : Bootswatch existe pour Bootstrap 5 et propose tous ces thèmes, plus Brite, Morph, Quartz, Vapor et
  Zephyr. Il faudra un mode clair/sombre, puisque Bootstrap 5.3 a `data-bs-theme`. Material Design for Bootstrap 4,
  d'où viennent les thèmes Material, n'a pas d'équivalent libre pour Bootstrap 5 : il faudra recréer ces teintes
  avec des variables Sass.
- **Composants à réexaminer** :
  - Disqus, Twitter (devenu X) et VK : sont-ils encore utiles ?
  - Slick n'est plus maintenu.
  - Le nuage de tags en canvas HTML5 a vieilli.
  - PhotoSwipe 5 est déjà utilisé dans treflez.
- **Côté Phyxo** : il faut un endroit où les thèmes enregistrent leurs réglages (l'équivalent du paramètre JSON
  versionné et du fichier de CSS personnalisé) et une page d'admin propre au thème. Il reste à vérifier ce
  qu'`AbstractTheme` et la configuration de treflez proposent déjà.

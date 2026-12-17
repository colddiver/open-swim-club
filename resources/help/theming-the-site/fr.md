# Donner au site l'allure de votre club

Trois écrans, par ordre croissant de ce que vous pouvez casser.

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

## L'image de marque

*Administration → Thème → Image de marque.*

Le **logo** du club et son **favicon** — la petite icône dans l'onglet du navigateur. Téléversez un
remplacement pour l'un ou l'autre ; un SVG ou un PNG carré convient le mieux au favicon.

Les deux disposent d'un **Rétablir la valeur par défaut** qui remet l'image livrée. Rien ici ne peut
casser une page : c'est donc le bon endroit pour commencer.

## Les couleurs

*Administration → Contenu → Jetons*, filtrés sur les jetons de couleur.

La palette du site tient en sept jetons de couleur — la couleur principale et celle de son texte, la
secondaire et celle de son texte, le fond de la bannière, le fond du pied de page et son texte. Ils
se modifient au sélecteur de couleur, et la feuille de style s'y réfère au lieu de contenir ses
propres couleurs.

Changer la couleur principale du club est donc une seule modification à un seul endroit, et non une
recherche dans une feuille de style. Pour la plupart des clubs, cela et le logo constituent tout le
travail de thème, et ni l'un ni l'autre n'exige de connaître le CSS.

## Au-delà : les éditeurs de code

Les deux écrans suivants sont là où le site se thème vraiment plutôt que se configure, et ils
accepteront presque tout ce que vous taperez.

**Les scripts, les formulaires, les blocs `<style>` et les commentaires sont réservés aux
superutilisateurs.** Quand une autre personne enregistre un bloc de thème ou un widget qu'elle a
modifié, ils sont retirés et l'écran le dit. La mise en page, les images, les liens, les carrousels et
les cartes ou vidéos intégrées sont conservés. Un jeton de texte peut porter du gras ou un lien, quel
que soit son auteur, mais jamais un script.

![Ce que chaque éditeur atteint, et jusqu'où va une erreur.](figures/theming-layers.svg)

Ce n'est pas une raison de les éviter — c'est la raison de changer une chose à la fois,
d'enregistrer, et de regarder le site public avant de changer la suivante. Les deux écrans le
disent, et tous deux renvoient à la documentation du cadriciel sur lequel le site est bâti.

**Le site est bâti sur Bootstrap 5.3.** Ses classes sont ce dont ces blocs sont faits, et sa
documentation est la référence de ce que vous pouvez écrire. Chaque éditeur renvoie à la partie qui
concerne ce que vous modifiez.

<!-- requires: ai:drafting -->
**Vous pouvez aussi le demander dans vos mots.** Quand un modèle est branché pour la rédaction, les deux
écrans ont une boîte **Modifier avec l'IA** : dites *rendre la barre de menu plus foncée* ou *ajouter
notre numéro de téléphone au pied de page*, regardez l'aperçu, puis appuyez sur **Utiliser cette
modification** pour la mettre dans l'éditeur. Pour les styles, l'aperçu est la page d'accueil elle-même,
telle qu'elle serait. Rien n'est publié tant que vous n'enregistrez pas. *Les widgets de la page
d'accueil* en dit plus.
<!-- /requires -->

### Les styles du site

*Administration → Thème → Styles.*

La feuille de style du site, modifiée directement. Elle peut citer les jetons de couleur ci-dessus :
une règle peut donc suivre la palette du club au lieu d'y inscrire une couleur en dur.

La panne caractéristique est une accolade fermante manquante : le CSS n'a aucun moyen de s'en
remettre, la feuille de style s'arrête donc là et toutes les règles suivantes cessent
silencieusement de s'appliquer. Si le site paraît soudain à moitié habillé, c'est ce qui s'est
produit, et le correctif se trouve dans la dernière chose que vous avez modifiée.

### Les blocs de thème

*Administration → Thème → Blocs de thème.*

Deux blocs qui paraissent sur chaque page : la **bannière du site** et le **pied de page du site**.
**Modifier** ouvre l'un ou l'autre dans l'éditeur visuel, le même que pour les widgets, avec un
aperçu à côté.

- La **bannière**, c'est le logo et le nom du club, avec un slogan facultatif. Le nom et la
  description du logo sont au départ des textes partagés qui suivent les paramètres du club.
- Le **pied de page**, ce sont les liens du menu du pied de page en colonnes, puis une ligne de
  droits d'auteur. Les liens eux-mêmes se modifient dans l'éditeur de menus — **Modifier les liens
  du pied de page** y mène ; voyez *Les pages et le menu*. La première fois que le pied de page est
  enregistré dans l'éditeur visuel, les liens qu'il contenait en HTML passent dans ce menu.

Le bouton `</>` ouvre l'un ou l'autre bloc en HTML, avec les jetons du site à disposition — tapez
`{{` et l'éditeur vous les propose — et **Insérer un lien** pour ajouter un lien dans toutes les
langues d'un coup. Enregistrer un HTML modifié confie le bloc à cet éditeur, comme pour un widget ;
enregistrer dans l'éditeur visuel le reprend.

Chaque bloc conserve sa version **par défaut** à côté de ce que vous avez écrit, et **Rétablir**
remet celle-ci en place. C'est le filet de sécurité : une bannière modifiée jusqu'à l'absurde n'est
qu'à un bouton de refonctionner, et il vaut mieux le savoir avant de commencer qu'après.

Une balise non fermée ici ne reste pas dans le bloc. La bannière se trouve en haut de chaque page :
un `<div>` jamais fermé avale donc la page en dessous — d'où la place de cet écran en dernier dans ce
sujet, et l'avertissement qu'il affiche.

## Si quelque chose tourne mal

Rétablissez le bloc, ou annulez la dernière chose tapée dans la feuille de style. Si cela ne suffit
pas, la sauvegarde prise avant de commencer est la réponse — voyez *Les sauvegardes, et les outils
pour quand quelque chose cloche*.

Voyez aussi *Les jetons et la médiathèque* et *Les widgets de la page d'accueil*.

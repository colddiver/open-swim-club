# Les jetons et la médiathèque

Deux bibliothèques auxquelles tout le reste emprunte. Un widget ne contient pas une photographie ni
une phrase — il contient une référence vers l'une d'elles, et c'est ici que vivent les vraies
choses.

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

## Pourquoi cela fonctionne ainsi

Une légende écrite dans le balisage d'un carrousel est dans une seule langue, à un seul endroit, et
ne peut être changée qu'en modifiant du balisage. La même légende tenue comme jeton existe dans
toutes les langues, se modifie sur un écran prévu pour du texte, et se change une fois pour tous les
endroits où elle paraît.

![Un jeton s'écrit une fois et se cite de partout.](figures/token-reuse.svg)

C'est toute l'idée. Cela coûte une indirection et procure la traduction, la réutilisation, et la
possibilité de corriger une coquille sans ouvrir un éditeur de code.

## La bibliothèque de jetons

*Administration → Contenu → Jetons.*

Un jeton a une clé, un type et une valeur, et se cite sous la forme `{{clé}}`.

**Texte** — de la formulation. La devise du club, une légende de carrousel, la phrase d'un panneau.
Tenu par langue.

**URL** — une adresse. Le lien d'inscription, un compte social. Écrite une fois, pour qu'un
changement atteigne tous les endroits où elle sert.

**Couleur** — une couleur utilisée par les styles du site, modifiée au sélecteur de couleur plutôt
qu'en tapant un code hexadécimal.

Les jetons **média** viennent de la médiathèque plutôt que d'être saisis ici, et se citent sous la
forme `{{img.clé}}`.

La plupart des jetons de texte ne se créent pas à la main. L'éditeur visuel conserve chaque texte
qu'il contient — une légende de carrousel, le libellé d'un bouton, la ligne de droits d'auteur du
pied de page — dans un jeton qu'il nomme d'après le bloc et l'élément, comme
`widget.12.k3x9pa.heading`. Dans la liste, ces jetons portent un badge qui nomme le widget ou le bloc
de thème auquel ils appartiennent et qui l'ouvre dans l'éditeur visuel ; c'est là qu'il faut les
modifier, et leur clé ne peut pas être changée ici, car le bloc retrouve ses textes grâce à elle.
Ils sont supprimés avec l'élément qui les a écrits. **Textes partagés seulement** les masque et ne
laisse que les jetons destinés à servir à plusieurs endroits.

Les crédits photo font exception : un même crédit figure souvent sous de nombreuses photos, aussi
l'éditeur classe chaque crédit distinct une seule fois, comme `credit.photo-jane-doe`, partagé par
toutes les diapositives qui l'utilisent.

## Savoir où un jeton est utilisé

Chaque jeton a une vue **utilisations**, qui liste tous les endroits où il paraît : les widgets et
leurs modèles, les blocs de thème (leur HTML par défaut compris), les styles du site, les modèles de
courriel, la politique de confidentialité et les autres jetons. Un jeton utilisé ne peut pas être
supprimé.

Consultez-la avant toute suppression. Un jeton supprimé alors qu'il est encore cité laisse la
référence en place, et `{{club.tagline}}` paraît sur le site public exactement tel quel.

## La médiathèque

*Administration → Contenu → Médiathèque.*

Des images, avec un nom, une description et une **clé de jeton** — la clé est ce par quoi tout le
reste désigne l'image. Déposez les fichiers ou parcourez-les ; JPG, PNG, SVG, GIF, WebP et AVIF sont
acceptés, jusqu'à 20 Mo chacun.

Une image citée `{{img.meet-warmup}}` dans un carrousel, une page ou un courriel est l'entrée de la
médiathèque portant cette clé. Remplacez le fichier et tous les endroits qui s'en servent sont mis à
jour ; rien à téléverser de nouveau pour chacun.

Nommez les choses pour ce qu'elles sont, non pour l'endroit où elles servent. `meet-warmup` garde un
sens quand le carrousel est refait ; `carrousel-3`, non.

### Texte alternatif

Chaque image peut porter un **texte alternatif**, dans chaque langue : ce qu'elle montre, pour un
visiteur dont le lecteur d'écran lit la page à voix haute. Écrivez ce qui compte sur la page —
*des nageurs alignés derrière les plots avant le 100 libre* — et non « image de ». Quand l'image est
placée depuis l'éditeur, son texte alternatif la suit ; sans texte, c'est son nom qui est utilisé.

<!-- requires: ai:drafting -->
Si votre club a connecté un modèle pour la rédaction qui lit les images (le **Tester** de la
connexion, dans *Administration → Site → Assistance IA*, le dit), la page de modification de l'image a une boîte
**Rédiger avec l'IA** : **Rédiger le brouillon** envoie l'image enregistrée, réduite et débarrassée
de tout sauf ses pixels, et remplit le texte alternatif dans toutes les langues. Il ne nomme
personne, même quelqu'un qu'il semble reconnaître. Comparez-le à l'image, puis appuyez sur
Enregistrer.
<!-- /requires -->

## Une note sur les images SVG

Le SVG est un format vectoriel — il reste net à toute taille, ce qui le rend idéal pour un logo.
C'est aussi, en dessous, un petit programme : un fichier SVG *peut* contenir un script, ce qui fait
qu'un SVG téléversé par la mauvaise personne et ouvert dans un navigateur est un moyen d'attaquer le
site.

Le club traite donc le SVG avec précaution :

- **Seul un superadministrateur peut en téléverser un.** Tous les autres utilisent PNG, WebP ou AVIF,
  qui ne peuvent porter aucun script et servent un logo ou une photo tout aussi bien. Si vous tentez
  de téléverser un SVG sans le bon rôle, la médiathèque vous le dira.
- **Chaque SVG est nettoyé au téléversement** — les scripts et tout ce qui est exécutable sont
  retirés, ne laissant que le dessin.
- **Chaque SVG est servi sous restriction**, de sorte que même celui qui serait arrivé non nettoyé
  ne peut rien exécuter à l'ouverture.

Si vous entretenez le site, `bin/cake check_svg_integrity` revérifie chaque SVG stocké par rapport au
nettoyeur et signale ceux qui ont changé sur le disque depuis leur téléversement ; `--fix` les
renettoie.

## Supprimer

La médiathèque avertit qu'une suppression est irréversible, et elle parle du fichier. Tout ce qui
cite encore cette clé se retrouve à pointer vers le vide — ce qui, sur une page publique, est une
image cassée.

Si une image n'est simplement plus utilisée, la garder coûte une ligne dans une liste. C'est un
problème bien moindre qu'une page d'accueil trouée.

Voyez aussi *Les widgets de la page d'accueil* et *Rédiger les courriels que le site envoie*.

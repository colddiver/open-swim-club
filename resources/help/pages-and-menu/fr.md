# Les pages et le menu

Le côté public du site se résume à quelques pages et à la navigation qui y mène. Les deux se
modifient ici, et elles sont volontairement distinctes : rédiger une page ne la place pas dans le
menu, et la retirer du menu ne la dépublie pas.

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

## Les pages

*Administration → Contenu → Pages.*

Une page a un **titre**, un **contenu**, et une **adresse abrégée** — la dernière partie de son
adresse. Une page dont l'adresse abrégée est `pool-rules` se trouve à
`/content/pool-rules`.

Le titre et le contenu sont tenus par langue : une page rédigée en anglais et non en français
présente l'anglais au lecteur francophone. Rédigez les deux pendant que la formulation est fraîche.

**Brouillon et publiée.** Une nouvelle page est un brouillon : elle existe, vous pouvez la
consulter, et personne d'autre ne peut l'atteindre. La publier la rend publique et note la date de
cette première publication. Les brouillons permettent de rédiger sur une semaine sans qu'une page à
moitié faite soit visible.

**Afficher les forfaits et les prix.** Écrivez `{{season.packages}}` seul sur une ligne, dans chaque
langue, et la page y affiche un tableau des forfaits d'adhésion en vente, avec leurs prix. Il est lu
dans la saison chaque fois : un nouveau prix ou une nouvelle saison ne demande aucun changement à la
page. Les visiteurs le voient sans compte.

**Changer l'adresse abrégée casse les liens.** Chaque lien que quelqu'un a mis en signet, envoyé par
courriel ou imprimé sur une affiche pointe vers l'ancienne adresse, et rien ne le redirige. L'écran
vous en avertit. Renommez librement avant publication ; réfléchissez-y à deux fois après.

<!-- requires: ai:drafting -->
### Rédiger une page avec l'IA

Si votre club a connecté un modèle pour la rédaction (voir [Assistance par IA](/help/ai-assistance)),
le formulaire de la page a une boîte **Rédiger avec l'IA**. Écrivez ce que la page doit dire —
*comment devenir membre, essais en septembre, à qui écrire* — et **Rédiger le brouillon** remplit le
titre et le contenu dans toutes les langues. Laissez les notes vides pour faire améliorer la
formulation de ce qui s'y trouve.

Seuls le titre et le contenu de la page sont rédigés. Les widgets, la bannière, le pied de page et
les autres blocs construits dans l'éditeur visuel ne sont jamais envoyés ni modifiés : leurs mots
viennent de leurs réglages, et le prochain enregistrement dans l'éditeur remplacerait tout
changement fait ailleurs. Un `{{jeton}}` placé dans une page — un morceau du site affiché à
l'intérieur — reste à sa place ; un brouillon qui en perd un est refusé. Rien n'est publié ni
enregistré avant d'appuyer sur Enregistrer.
<!-- /requires -->

## Les deux pages qui étaient déjà au menu

**À propos** et **Nous joindre** figurent aussi dans cette liste, accompagnées de l'adresse à
laquelle elles paraissent. Ce ne sont pas des pages ordinaires : le site possède un `/about` et un
`/contact` fixes dans sa navigation, et chacun tire son texte de la page du même nom ici.
Modifiez-les comme n'importe quelle autre page ; ce que vous écrivez paraît à `/about` et
`/contact`, et non sous `/content`.

La page Nous joindre est une page *et* un formulaire. Votre texte paraît au-dessus du formulaire de
message, lequel fait partie du site et non de la page : il n'y a donc pas moyen de l'enlever d'ici,
ni besoin d'en rédiger un.

Remettre l'une ou l'autre à l'état d'ébauche ne casse rien. La route répond toujours : elle se
rabat sur un court texte d'attente jusqu'à ce que la page soit republiée.

## Les menus

*Administration → Contenu → Menu.*

![Un élément de menu vise une page ou une adresse ; les deux listes sont indépendantes.](figures/page-and-menu.svg)

Le site affiche deux menus : la **barre de navigation** en haut de chaque page, et les **liens du
pied de page**, en colonnes en bas. Chacun figure sur cet écran, qu'il existe déjà ou non. Tant
qu'il n'existe pas, le site affiche à cet endroit un jeu de liens intégré, et **Le créer à partir de
ce que le site affiche maintenant** crée le menu avec ces mêmes liens : rien ne change sur le site
quand vous en prenez le contrôle.

**Modifier les liens** ouvre le menu sous forme de liste de cartes, avec un aperçu de la barre ou du
pied de page à côté, dans l'une ou l'autre langue.

- **Ajouter un lien**, puis remplir son formulaire : un **libellé** par langue, et ce vers quoi il
  **mène** — une page de ce site, que le lien suit ensuite, ou une adresse, tout le reste y compris
  des adresses hors du site. Une adresse a une case **Même adresse dans toutes les langues** ;
  décochez-la quand la page française se trouve à une autre adresse.
- **Glissez** une carte pour la déplacer, ou déposez-la sur un autre lien pour la placer sous
  celui-ci. Dans la barre de navigation, les liens placés sous un autre forment son menu déroulant ;
  dans le pied de page, le lien qui les porte devient le titre de leur colonne. Un seul niveau, pas
  davantage.
- Un lien peut être **masqué**, ce qui le conserve avec ses réglages tout en le retirant du site.
  C'est la bonne façon de retirer un lien que vous voudrez peut-être retrouver, et c'est mieux que
  de le supprimer.

Laissez un libellé français vide et l'anglais s'affiche. Rien n'atteint le site avant que vous
**enregistriez**.

## Les deux listes s'ignorent

C'est le point à retenir.

Publier une page ne l'ajoute pas au menu. Une page vers laquelle personne n'a fait de lien n'est
accessible qu'à qui en connaît l'adresse — ce qui est parfois exactement ce qu'on veut (un
formulaire dont vous envoyez le lien, une politique citée dans un courriel) et signifie parfois
qu'une page que vous avez rédigée est invisible.

Supprimer une page laisse en place tout élément de menu qui la vise, et la dépublier fait de même.
Si vous retirez une page, vérifiez le menu.

Voyez aussi *Les widgets de la page d'accueil* et *Les jetons et la médiathèque*.

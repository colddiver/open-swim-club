# Les widgets de la page d'accueil

Les blocs des pages publiques qui ne sont pas des pages : le carrousel de photos en haut, le panneau
coloré annonçant les inscriptions, et tout ce que le club veut mettre sous les yeux des gens.

*Administration → Contenu → Widgets.*

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

## Les trois sortes

**Carrousel** — des photographies qui défilent, chacune avec, au choix, un titre, une ligne de
texte, un crédit photo et un lien.

**Bandeau** — un seul panneau avec un grand titre sur la couleur du club ou sur une photo, quelques
lignes en dessous, une liste de détails facultative et des boutons. C'est ce que veut être une
annonce *Les inscriptions sont ouvertes*. Les assistants des compétitions et des saisons, ainsi que
les commandes groupées, en créent pour vous.

**Personnalisé** — du HTML brut, pour ce que les deux autres ne couvrent pas.

Vous choisissez la sorte à la création du widget. La sorte ne peut pas être changée ensuite :
créez-en un autre.

## Où va un widget, et s'il paraît

Chaque widget a une **position** — haut, haut du contenu, haut de la colonne latérale, bas de la
colonne latérale — et les widgets d'une même position s'ordonnent par glissement dans la liste.

Un widget est aussi **actif ou non**, et un nouveau commence inactif. C'est voulu : vous le
construisez, vous le regardez, et vous l'activez quand il est juste. Le désactiver est la façon de
retirer une annonce saisonnière sans perdre le travail — les inscriptions rouvriront l'an prochain.

## L'éditeur visuel

**Modifier** (le crayon) ouvre un carrousel ou un bandeau dans l'éditeur visuel. À gauche, ce dont
le widget est fait ; à droite, un aperçu tel que les visiteurs le verront, dans l'une ou l'autre
langue.

- Les **paramètres** s'appliquent à tout le widget : la durée de chaque diapositive, le titre d'un
  bandeau, son arrière-plan. Un bandeau peut aussi **afficher les forfaits d'adhésion en vente**, avec
  leurs prix : la liste est ce que l'inscription offre le jour où la page est vue, donc il n'y a
  jamais rien à mettre à jour.
- Le **contenu** est une liste de cartes — une par diapositive, détail ou bouton. Glissez une carte
  pour la déplacer, ou utilisez les flèches. Le crayon ouvre son formulaire sur le côté ; les autres
  boutons en font une copie ou la retirent. **Ajouter plusieurs photos** crée une diapositive par
  photo choisie.
- Chaque texte a une case par langue. Laissez le français vide et l'anglais s'affiche. Une adresse
  a une case **Même adresse dans toutes les langues**, cochée sauf si une langue a besoin d'une
  adresse différente.

Vous ne saisissez ni ne définissez jamais de jeton. L'éditeur conserve chaque texte dans un jeton
qu'il nomme lui-même, et retirer une diapositive retire ses textes avec elle. Ces jetons figurent
dans la bibliothèque de jetons, marqués du widget auquel ils appartiennent — voir *Les jetons et la
médiathèque*.

Certains textes appartiennent à autre chose : le nom d'une compétition, les dates d'une saison. Ces
champs affichent **Texte partagé** ou **Rempli automatiquement** au lieu de cases, et suivent la
compétition ou la saison quand elle change. **Saisir mon propre texte** le remplace par le vôtre ;
**Utiliser plutôt un texte partagé** fait l'inverse, pour un texte que le club garde dans la
bibliothèque de jetons.

Rien n'atteint le site public avant que vous **enregistriez**.

## L'éditeur HTML

Le bouton `</>` ouvre directement le balisage. Il sert à ce pour quoi l'éditeur visuel n'a pas de
champ — une classe de plus, une autre disposition — et c'est le seul éditeur d'un widget
personnalisé. **Insérer un lien** demande un libellé et une adresse dans chaque langue et écrit le
lien terminé dans le balisage, et l'aperçu en dessous montre le résultat pendant la saisie.

**Enregistrer un HTML modifié confie le widget à l'éditeur HTML.** Dès lors, il est marqué comme
modifié en HTML, et son balisage vous appartient. L'éditeur visuel l'ouvre toujours, tel qu'il l'a
laissé, et y enregistrer le reprend — en reconstruisant le balisage et en remplaçant les
modifications faites à la main. Les deux écrans indiquent l'état du widget avant que vous appuyiez
sur quoi que ce soit.

<!-- requires: ai:drafting -->
## Demander une modification dans vos mots

Si votre club a branché un modèle pour la rédaction (voir [L'assistance IA](/help/ai-assistance)),
l'éditeur HTML a une boîte **Modifier avec l'IA** qui permet de changer le code sans le lire. Dites ce
que vous voulez — *ajouter un bouton « Joignez-vous à nous » qui mène à /seasons*, *mettre la photo à
côté du texte* — et appuyez sur **Montrer la modification**.

Vous obtenez une phrase sur ce qui diffère, un aperçu dans chaque langue et, si vous le souhaitez, la
différence exacte dans le code. Rien n'a encore changé. **Utiliser cette modification** la met dans
l'éditeur, où Ctrl+Z la retire ; c'est toujours **Enregistrer** qui la publie. Les nouveaux textes sont
écrits dans toutes les langues du club et conservés comme jetons du widget quand vous utilisez la
modification ; relisez-les donc dans les deux langues.

- Donnez ce qu'elle ne peut pas savoir : la date, le montant, l'adresse complète d'une page ou d'une
  vidéo. Elle a pour consigne de ne pas les inventer, et une modification qui mène à un autre site que
  vous n'avez pas nommé est refusée.
- Elle n'ajoute ni script ni formulaire, pour personne.
- Demandez une chose à la fois. Ce dont vous n'avez pas parlé reste exactement comme avant.

La même boîte se trouve dans les éditeurs de modèles de widget, de blocs de thème, de styles du site et
de modèles de courriel.
<!-- /requires -->

Voir aussi *Les jetons et la médiathèque* et *Les pages et le menu*.

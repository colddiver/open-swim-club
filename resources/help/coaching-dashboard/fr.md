# S'orienter dans le tableau de bord d'entraînement

Le tableau de bord, à **/coaching**, est le point d'attache de l'entraîneur dans cette application :
les entraînements auxquels vous êtes affecté, ceux qui cherchent encore quelqu'un, et les nageurs que
vous encadrez. On y accède par **Entraînement** dans le menu utilisateur, en haut à droite.

> **Qui peut le faire :** les entraîneurs de la saison courante et les administrateurs.

![Le tableau de bord : deux compteurs, puis trois onglets.](figures/dashboard-tabs.svg)

Deux compteurs figurent en haut — le nombre d'entraînements qui vous sont affectés et le nombre de
nageurs inscrits cette saison — et tout le reste tient dans trois onglets.

## Mes entraînements

Ce à quoi vous êtes affecté, séparé en à venir et passés.

Chaque ligne porte la date, l'heure, les groupes d'entraînement et les autres entraîneurs présents.
De là, vous ouvrez l'entraînement lui-même — où se trouvent les présences et le chronomètre —, vous
ajoutez ou modifiez le **plan d'entraînement**, et vous vous retirez d'un entraînement que vous ne
pouvez plus assurer.

Les entraînements passés indiquent si les présences ont été prises, ce qui est le moyen le plus
rapide de repérer le soir où quelqu'un a oublié.

## Calendrier des entraînements

Tous les entraînements de la saison, les vôtres ou non, avec un code de couleur.

![Le code de couleur. Le rouge, c'est un entraînement que personne n'a pris.](figures/practice-calendar.svg)

- **Vert** — a un entraîneur.
- **Rouge** — personne d'affecté. **Appuyez dessus pour le prendre.**
- **Bleu** — vous y êtes affecté.
- **Gris** — annulé.

**Un entraîneur peut s'affecter lui-même.** C'est la partie du tableau de bord qu'il faut connaître :
remplacer un collègue ne demande pas d'administrateur. Appuyez sur un entraînement rouge et il
devient le vôtre ; la même commande vous en retire.

La couleur est toute l'interface ici. Un écran où il y a du rouge est un écran où du travail n'a été
pris par personne, et les dirigeants du club voient le même trou dans l'onglet Aperçu de la
saison.

## Nageurs

La liste de la saison, avec recherche. Ouvrir un nageur donne accès à son profil : ses présences, ses
temps enregistrés et ses records personnels.

C'est aussi là qu'un nageur est **relié à un service de natation externe**, afin que ses résultats
officiels soient récupérés à côté des temps saisis ici. Cherchez-le dans le service, reliez l'identité
une fois, puis récupérez ses temps quand vous voulez les rafraîchir.

Sous les records personnels, **Temps d'entraînement** liste chaque temps que le nageur a nagé à un
entraînement — au chronomètre ou saisi à la main — à côté de son record personnel pour la même
épreuve et le même bassin, du record du club et des records de la fédération pour son groupe d'âge.
Les temps d'entraînement ne sont pas officiels et ne deviennent jamais un record personnel ni un
record ; voir *Saisir des temps d'entraînement à la main*.

## Plans d'entraînement

Un plan est rattaché à un entraînement et s'écrit depuis **Mes entraînements** ou depuis le
calendrier. Il a un type, une distance totale calculée pour vous à partir de ce que vous composez, et
la série elle-même.

L'écrire à l'avance en vaut la peine : il est visible par les nageurs sur la page de l'entraînement,
la séance n'est donc pas une surprise, et il reste attaché à l'entraînement comme trace de ce qui a
réellement été nagé ce soir-là. La **Description**, sous le plan, est affichée aux nageurs avec lui,
dans chacune des langues du club : une ligne sur ce que la séance travaille suffit.

Une série est répétée selon le nombre dans son en-tête ; chaque ligne peut aussi être répétée seule,
dans sa colonne **Reps**. Ainsi « 2× (150, 4×25 sprints, 50) » est une série de 2 à trois lignes,
le 25 répété 4 fois : le total compte le 25 huit fois, et son départ vaut pour chaque 25.

<!-- requires: ai:drafting -->
### Le construire à partir d'un abrégé ou du tableau

Si votre club a connecté un modèle pour la rédaction, la page du plan a une boîte **Construire avec
l'IA**. Écrivez la séance comme au tableau, une série par ligne :

```
400 libre
8x50 jambes @1:00
3 fois :
  4x50 @:50
  100 souple
200 souple
```

**Construire la séance** remplit les lignes du plan, réparties entre échauffement, série principale
et retour au calme, et rédige la description dans chaque langue. Avant de remplir quoi que ce soit,
l'application compte elle-même votre abrégé, sans le modèle : chaque distance, et chaque départ après
un `@`. Le plan construit doit donner exactement les mêmes totaux, sinon il est refusé et rien ne
change. Une ligne que le compte ne sait pas lire (une série écrite sans sa distance, `4x souple`) est
refusée aussi, plutôt que devinée : écrivez-la en répétitions × distance et réessayez.

Si le modèle lit aussi les images (le **Tester** de la connexion, dans *Administration → Site →
Assistance IA*, le dit), les photos du tableau jointes à cet entraînement apparaissent sous la boîte.
Choisissez-en une et construisez : ce qui a été lu au tableau est mis dans la boîte de l'abrégé, et
le plan est tenu à cela. Il est écrit dans la notation ci-dessus plutôt que mot pour mot : une
décomposition comme *25 libre / 25 dos* est mise entre parenthèses et n'est pas comptée deux fois,
et un intervalle comme *3-4x* devient son plus petit nombre. La photo est affichée en grand à côté de la boîte (**Ouvrir en taille réelle** pour chaque détail) : comparez les deux ligne par ligne et, si un
chiffre a été mal lu, corrigez-le dans la boîte et reconstruisez à partir de l'abrégé. Si la séance
ne concorde toujours pas après une seconde demande au modèle, rien n'est rempli, mais ce qui a été
lu est quand même mis dans la boîte, prêt à corriger. La lecture d'un tableau peut prendre jusqu'à
une minute; le bouton tourne pendant ce temps.

Vous pouvez aussi partir de la page de l'entraînement : quand le tableau a été photographié et que
l'entraînement n'a pas encore de séance, elle affiche **Construire la séance à partir de la photo
du tableau**, qui ouvre cette page avec la photo déjà choisie. L'enregistrement vous ramène ensuite
à l'entraînement. Une fois enregistrée une séance construite à partir d'une photo, on vous propose de supprimer la photo : elle a servi, et le club n'a pas à la garder.

Rien n'est enregistré avant que vous n'appuyiez sur **Enregistrer la séance**, alors relisez
d'abord les lignes et la description. Seul l'abrégé ou la photo est envoyé, jamais le groupe de l'entraînement ni ses
nageurs.
<!-- /requires -->

## Ce que l'on ne fait pas ici

Le tableau de bord est la vue d'un entraîneur, non celle d'un administrateur. Ajouter un entraîneur à
la saison, fixer sa rémunération et tenir les livres de la saison se font dans le panneau
d'administration — voir *Affecter des entraîneurs aux entraînements*. Si vous avez besoin de quelque
chose qui s'y trouve et que vous n'y accédez pas, c'est un dirigeant du club qu'il vous faut, pas une
permission.

# Les composantes d'une compétition

Quand l'assistant vous demande d'ajouter des épreuves, il vous propose une liste. C'est d'ici que
cette liste provient.

Ce sont des listes de référence, installées avec le site et communes à toutes les compétitions. La
plupart des clubs n'y touchent jamais. Vous venez ici quand une compétition a besoin d'une épreuve
qui n'est pas offerte.

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

## Comment une épreuve se construit

![Le style, puis la distance, puis le genre — trois listes qui se multiplient.](figures/event-layers.svg)

*Administration → Gestion des compétitions → Épreuves de natation.*

**Les styles** — libre, dos, brasse, papillon, quatre nages individuel, quatre nages. Il y en a six,
et il est très improbable qu'un club en réclame un septième.

**Les définitions d'épreuves** associent un style à une distance : *100 libre*, *200 quatre nages
individuel*. Chacune note aussi s'il s'agit d'un relais et, le cas échéant, le nombre de nageurs,
ainsi que le plus long bassin où elle peut être nagée — ce qui empêche une épreuve de 25 mètres
d'être proposée à une compétition en bassin de 50.

**Les épreuves** sont une définition plus un genre : *100 libre, femmes*. C'est le niveau que liste
réellement une compétition, d'où le fait qu'il y ait beaucoup plus d'épreuves que de définitions :
une définition en produit d'ordinaire trois, pour les femmes, les hommes et le mixte.

**Les types d'épreuves** se résument à *piscine* et *eau libre*, et déterminent dans quelles
compétitions une épreuve peut paraître.

Ajouter une épreuve vraiment nouvelle consiste donc à descendre les niveaux : vérifier que le style
existe, ajouter la définition si la distance est nouvelle, puis ajouter les épreuves pour chaque
genre. N'ajouter que la définition, c'est se retrouver avec quelque chose qu'aucune compétition ne
peut lister.

## Les catégories d'âge

*Administration → Gestion des compétitions → Épreuves de natation → Catégories d'âge.*

Des tranches de cinq ans — 18-24, 25-29, 30-34, et ainsi de suite. Elles déterminent comment un
programme de séries réparti *par catégorie d'âge* découpe une épreuve, et comment les résultats sont
regroupés ensuite.

Une compétition choisit la façon de calculer l'âge d'un nageur — l'âge au 31 décembre, ou l'âge à la
date de début — à l'étape 1 de l'assistant. Les tranches sont les mêmes dans les deux cas ; la
tranche où tombe une personne, non.

Modifier les bornes d'une tranche touche toutes les compétitions non encore réparties : c'est donc un
travail de septembre, non de la semaine de la course.

Ces tranches ne sont pas les groupes d'âge du fichier d'épreuves d'un hôte. Là, chaque groupe d'âge
est une épreuve distincte, avec ses âges et une lettre après le numéro d'épreuve (`1A` filles de
8 ans et moins, `1C` filles de 9-10 ans), et il arrive avec le fichier ; rien n'est à configurer ici
pour lui.

## Les rôles de bénévoles

*Administration → Gestion des compétitions → Rôles de bénévoles.*

Les tâches qu'une compétition doit pourvoir : chronométreur, commissaire, secrétaire, annonceur.
Définies une fois ici, puis chaque compétition indique combien il lui en faut à l'étape 5 de
l'assistant.

Les membres s'y inscrivent depuis la page publique de la compétition, et l'écran Bénévoles de la
compétition montre ce qui est pourvu et ce qui manque.

## La piscine où se tient une compétition

Chaque compétition devrait nommer le lieu où elle se déroule. Les compétitions importées ne le font
généralement pas : une importation apporte des résultats, pas des lieux. Un club peut donc se
retrouver avec presque tout son historique riche en inscriptions, en temps et en nageurs, mais sans
aucune piscine.

*Administration → Compétitions* le signale en haut de la liste dès qu'il en manque une, et
**Attribuer des piscines en lot** est l'écran qui corrige cela sans ouvrir chaque compétition.

Les compétitions se répètent, et c'est ce qui rend l'écran utile : la même invitation dans la même
piscine chaque année, c'est une seule réponse qui appartient à dix fiches. Cherchez une partie d'un
nom, cochez celles qui correspondent, choisissez la piscine une fois. Par défaut, seules les
compétitions sans piscine sont listées ; passez à toutes les compétitions pour en corriger une déjà
renseignée.

La liste des piscines est celle qu'utilisent les assistants : une piscine encore inconnue peut donc
être créée depuis cet écran sans perdre votre recherche ni vos cases cochées.

## Ce qu'il ne faut pas supprimer

Ces listes sont référencées par toutes les compétitions qui s'en sont servies, y compris celles d'il
y a des années. Un style ou une catégorie d'âge supprimé retire son sens à des résultats qui en
dépendent.

Si quelque chose est vraiment devenu inutile, laissez-le et cessez de vous en servir. Une ligne
inutilisée coûte une entrée dans un menu déroulant ; une ligne supprimée coûte un résultat que
personne ne peut plus interpréter.

Voyez aussi *Créer une compétition* et *Diriger une compétition*.

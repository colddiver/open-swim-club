# Traiter les commentaires qu'on vous envoie

*Administration → Site → Commentaires.*

Les membres signalent des problèmes et proposent des améliorations depuis n'importe quelle page du
site, et l'application consigne ses propres pannes sans qu'on le lui demande. Tout aboutit dans une
seule file.

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

## Ce qui arrive ici

Les signalements viennent de deux directions.

**Quelqu'un en a rédigé un** — quelque chose est cassé, une formulation est fautive, quelque chose
manque, quelque chose pourrait être mieux. Le formulaire demande ce qui s'est passé et ce à quoi la
personne s'attendait, ce qui fait qu'ils arrivent exploitables plutôt que sous la forme « ça ne
marche pas ».

**L'application en a consigné un** — une panne, ou un lien mort suivi par quelqu'un. Ceux-là sont
marqués *consigné automatiquement* et personne n'a dit ce qu'il essayait de faire : ils portent donc
l'exception, la page, la version du site et la pile d'appels à la place.

**Une *Liste longue*** est l'application qui remarque une page qui fonctionne, mais qui ne devrait
pas avoir cette allure : une liste déroulante de plus de cinquante options. Elle nomme la page et le
champ, et la correction est une recherche à la place de la liste. Si la liste est correcte telle
quelle, refusez le signalement : il se tait pour de bon. Le résoudre veut dire qu'elle a été
corrigée; si elle redevient longue, elle revient comme une régression.

Les pannes identiques sont regroupées plutôt que répétées, avec un compte et les dates de première
et de dernière occurrence.

![Deux sources, trois issues.](figures/feedback-flow.svg)

## Traiter la file

Chaque signalement a un **statut** et une **priorité**, et la file affiche par défaut ce qui reste à
trier.

Quand une chose ne sera pas faite, dites pourquoi. Les motifs sont les motifs honnêtes :
*irréalisable*, *hors du rôle de cette application*, *l'application le fait déjà*, *fonctionne comme
prévu*, *pas assez d'information pour agir*, *dépassé par d'autres travaux*. Un motif est exigé pour
refuser, marquer un doublon, ou dire qu'une chose pourrait seulement être mieux — parce qu'un
signalement clos sans explication apprend à son auteur à ne pas en envoyer d'autre.

**Répondre à ce signalement** écrit à la personne qui l'a envoyé. Il existe aussi une note interne,
qu'elle ne voit jamais ; l'écran indique laquelle est laquelle.

## Le tableau partagé

Un signalement peut être affiché sur un tableau visible des autres membres, avec un titre que vous
choisissez — les mots de l'auteur servent si vous n'y touchez pas, et son texte d'origine est
toujours conservé.

Cela vaut la peine d'être utilisé. Un club où les gens voient que leur signalement a été reçu, et ce
qu'il en est advenu, en reçoit davantage et de meilleurs. Un club où les commentaires disparaissent
cesse d'en recevoir.

Les signalements sont retirés du tableau par défaut : rien ne devient public par accident.

## Confier un signalement à un développeur

**Copier comme consigne pour agent** transforme un signalement en compte rendu à coller directement
dans un assistant de programmation : ce qui s'est passé, ce qui y a mené, la page, la route, la
version, ce que le navigateur du déclarant a enregistré (la console en texte, et les requêtes lentes,
échouées ou en attente dans un tableau, la plus lente d'abord), l'exception et les fichiers probables.

C'est le chemin le plus court entre un membre qui remarque quelque chose et quelqu'un capable
d'agir, et il vaut mieux y recourir avant de rédiger une description à la main — le compte rendu
contient déjà ce qu'on vous demandera ensuite.

## Clore une version

Quand une version sort, tout ce qu'elle corrige passe à **sortie** au même moment. C'est le seul
changement d'état qui appartient à un lot plutôt qu'à un rapport isolé : le tableau le fait donc en
une seule fois.

1. Appuyez sur **En attente de sortie**, qui liste tout ce qui est corrigé et attend un déploiement.
2. Cochez ce qui est sorti — ou la case de l'en-tête pour tout prendre.
3. Ajoutez un mot si vous le souhaitez, le numéro de version en général. Il parvient à tout le lot.
4. Appuyez sur **Marquer les rapports cochés comme sortis**.

Chaque rapport est consigné et répondu séparément, exactement comme s'il était sorti seul : son
historique se lit de la même façon dans les deux cas. Ce qui est déjà sorti est laissé tel quel, et
on vous le dit, plutôt que d'être réécrit.

Les autres états restent sur l'écran du rapport, et c'est voulu : un refus, un doublon ou un
« non reproductible » est un jugement porté sur un rapport précis, et pour deux d'entre eux l'outil
refuse d'enregistrer sans une phrase d'explication, puisque c'est elle que lira la personne qui a
signalé le problème.

## Les signalements de formulation

Un signalement portant sur une formulation reçoit un traitement particulier, car le correctif n'est
d'ordinaire pas dans la page. Le signalement indique où vit la formulation, rapprochée des
catalogues de traduction, pour qu'une phrase soit corrigée au bon endroit et dans les deux langues
plutôt que rapiécée là où on l'a aperçue.

Voyez aussi *Signaler un problème* et *Les sauvegardes, et les outils pour quand quelque chose
cloche*.

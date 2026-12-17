# Les comptes et qui peut faire quoi

*Administration → Gestion des utilisateurs → Utilisateurs.*

> **Qui peut le faire :** les dirigeants du club. Supprimer ou fusionner un compte exige un
> superutilisateur.

## Ce qu'est un compte

Un nom d'utilisateur, une adresse courriel, et l'état **actif** — la seule chose qui détermine si
quelqu'un peut se connecter. La désactivation est la façon de retirer un membre parti : il conserve
son historique, ses inscriptions et ses temps, et ne peut simplement plus se connecter. S'il est
connecté à ce moment-là, il est déconnecté à la prochaine page qu'il ouvre, et aucun lien envoyé par
courriel ne le laisse revenir. Seul le fait de réactiver **Peut se connecter** le permet.

Ce qu'une personne peut faire suit aussi les dossiers du club sans délai. Retirez quelqu'un du comité
ou de l'équipe d'entraîneurs, ou enlevez-lui *Superutilisateur*, et cela compte dès la prochaine page
qu'il ouvre. Choisir un nouveau mot de passe pour quelqu'un le déconnecte partout.

La suppression est autre chose, et rarement la bonne. Un membre est rattaché à des inscriptions, des
paiements, des présences et des résultats ; la trace d'une saison qu'il a nagée ne devrait pas
disparaître parce qu'il a quitté le club. Désactivez plutôt.

## Quand quelqu'un s'inscrit puis n'arrive pas à se connecter

Une personne qui s'inscrit n'est pas encore active. Nous lui envoyons un courriel contenant un
lien : en cliquant dessus, elle confirme que l'adresse est bien la sienne et le compte s'active.
D'ici là, elle ne peut pas se connecter, et si ce courriel tombe dans les indésirables ou n'arrive
jamais, personne n'en est averti — le compte reste simplement là.

Le **tableau de bord de l'administration vous prévient** donc. Toute personne inscrite depuis plus
d'une journée et toujours pas confirmée y est nommée, avec son adresse, celles qui attendent depuis
le plus longtemps en premier, et deux boutons : *Ouvrir* pour voir la fiche, et *Renvoyer le
courriel* pour émettre un nouveau lien. Le lien est valable une semaine, assez pour traverser des
vacances. (Il ne durait qu'une heure jusqu'en septembre 2026, ce qui a laissé plusieurs membres en
plan : ils lisaient leur courrier le lendemain matin et le lien était déjà mort.)

À côté se trouve une seconde carte, pour les personnes qui ont confirmé leur adresse puis se sont
arrêtées sur le formulaire qui demande leur nom et leurs coordonnées, avec *Envoyer un rappel* pour
les y ramener.

Sur les deux cartes, bien des entrées ne sont personne. L'inscription libre attire des robots,
certains confirment aussi l'adresse, et l'adresse qu'un robot saisit appartient souvent à un inconnu
qui ne s'est jamais inscrit — les boutons sont donc pour les personnes que vous reconnaissez.
*Inscriptions, robots et boutons de rappel* explique comment les distinguer et que faire des autres.

Si vous savez de qui il s'agit et voulez simplement lui ouvrir l'accès, vous pouvez aussi activer
vous-même **Peut se connecter**, depuis sa fiche ou depuis l'interrupteur de la liste des
utilisateurs. La personne entre alors sans avoir confirmé l'adresse — très bien pour un membre que
vous connaissez, à réfléchir pour un autre, puisque rien n'a prouvé que l'adresse lui parvient.

## Qui peut voir la photo d'un membre

La photo d'un membre n'est montrée qu'aux personnes connectées — sur son profil, et aux entraîneurs
sur la liste de présence, où elle aide à associer un nom à un visage. Elle n'est pas sur le site
public et ne peut pas être atteinte par son adresse sans être connecté, ce qui compte parce que
beaucoup de ces visages sont ceux d'enfants. La seule exception est un **entraîneur** : la photo
d'un entraîneur paraît sur la page publique *Entraîneurs*, car cette page présente de toute façon
les entraîneurs du club à tous, nommément.

## L'accès ne s'accorde pas, pour l'essentiel

C'est le point qu'il vaut la peine de comprendre, car le modèle mental évident est faux.

![Ce qui ouvre le panneau d'administration, c'est ce que vous êtes cette saison, non un réglage.](figures/who-can-do-what.svg)

La seule chose fixée sur le compte est l'indicateur de **superutilisateur**, pour les une ou deux
personnes qui s'occupent du site lui-même et peuvent faire des gestes destructeurs. C'est un
superutilisateur qui l'accorde.

Tout le reste se déduit de ce que la personne *est dans le club en ce moment* :

- Quelqu'un qui entraîne cette saison **est** entraîneur, et les écrans d'encadrement s'ouvrent à
  lui.
- Quelqu'un inscrit parmi les dirigeants de la saison **est** dirigeant, et le panneau
  d'administration s'ouvre à lui.

La façon de donner l'accès au nouveau trésorier est donc de l'inscrire comme dirigeant de la saison —
non de chercher un écran de permissions. (Un dirigeant qui le fait en fait la demande : un
superutilisateur l'approuve, puisque cela ouvre tout.) Et cela fait suivre l'accès aux arrangements réels du club
sans que personne ait à penser à révoquer quoi que ce soit.

« Cette saison », c'est celle qui est en cours, et la suivante dès l'ouverture de ses inscriptions.
L'accès d'un entraîneur prend fin avec la saison. Entre deux saisons, les derniers dirigeants gardent
le leur. Sans cela, un dirigeant perdrait le panneau d'administration le lendemain de la fin d'une
saison — précisément le moment où il en a besoin pour bâtir la suivante. Dès que les dirigeants de
la nouvelle saison sont saisis, les précédents en sortent.

**Une page expose tout cela :** *Administration → Gestion des utilisateurs → Rôles et permissions*.
Elle énumère chaque rôle, ce qu'il permet, d'où il vient et — pour les trois qui ne sont pas inscrits
sur le compte — quel écran l'accorde et le retire. (Il y avait autrefois un rôle *admin*, et des
*groupes* à côté. Les deux ont été retirés : le rôle admin donnait ce que donne un siège au comité,
mais sans jamais prendre fin, et les groupes ne décidaient rien.) Elle montre aussi qui détient chaque rôle
aujourd'hui, ce qui est la façon la plus rapide de répondre à « qui peut faire ceci ? ».

La fiche de chaque personne porte la même réponse pour elle seule, sous **Permissions** : les rôles
qu'elle détient et ce qui les lui donne. Les membres en voient une version en lecture seule sur leur
profil, si bien que « pourquoi est-ce que je ne vois pas cela ? » trouve sa réponse sans qu'ils aient
à demander.

## Trouver les comptes en double

*Administration → Gestion des utilisateurs → Utilisateurs → Trouver les doublons.*

Les clubs de maîtres en accumulent : quelqu'un se réinscrit avec une autre adresse, ou un compte lui
est créé lors d'une compétition. Le résultat est une personne avec deux historiques. Avec plusieurs
centaines de membres dans une liste paginée, personne ne les repérera à l'œil.

L'écran propose des paires et dit pourquoi chacune est proposée.

**Une adresse courriel partagée, à elle seule, ne signifie rien ici.** Chaque paire de comptes de ce
club qui en partage une est un couple utilisant une seule boîte — même maison, même téléphone, deux
personnes différentes. Le nom est donc le pivot du rapprochement, et le reste ne fait que le
corroborer : deux fiches sont la même personne lorsqu'elles portent le même nom *et* qu'une date de
naissance, une adresse ou un numéro de téléphone concorde. Une date de naissance **différente** vaut
preuve qu'il s'agit de deux personnes, quoi qu'il concorde par ailleurs — c'est ce qui garde ces
couples, et un père et son fils portant le même nom, hors de la liste.

Les noms sont comparés comme des ensembles de parties plutôt que lettre à lettre, si bien que
*Margot Fontaine* et *Margot Elise Fontaine* sont reconnues comme une seule personne. Lettre à lettre,
six modifications les séparent.

**Si une suggestion est fausse, dites-le.** *Pas des doublons* enregistre la décision, et cette paire
n'est plus jamais proposée. Ces décisions figurent au second onglet, où l'on peut en remettre une si
c'était une erreur. Sans cela, les mêmes couples seraient proposés chaque semaine indéfiniment.

Vous pouvez toujours choisir vous-même deux comptes depuis *Fusionner les doublons*.

La fusion présente les valeurs des deux comptes côte à côte, les différences en évidence et la
valeur la plus récente présélectionnée, pour que vous choisissiez ce que dira la fiche survivante.
Tout ce qui est rattaché au compte le plus récent — inscriptions, paiements, temps — est reporté sur
le plus ancien.

**Le compte le plus ancien survit et le plus récent est supprimé définitivement.** La confirmation le
dit. Prenez une sauvegarde d'abord si la paire est le moindrement douteuse : c'est la seule action de
cet écran qui ne peut pas être annulée, d'où l'exigence d'un superutilisateur.

## Après la suppression d'un compte

Supprimer un compte supprime le compte, et presque rien d'autre. Ses inscriptions, paiements, rôles,
inscriptions aux compétitions et la mention *créé par* sur tout ce qu'il a touché restent dans la base
de données, désignant encore quelqu'un qui n'existe plus, et apparaissent vides partout où ils sont
listés.

**Données des comptes supprimés** (superutilisateurs, dans *Gestion des utilisateurs* et sur le
tableau de bord quand il y a quelque chose à faire) les retrouve tous et propose, type par type, ce
qui est sans risque :

- **Effacer la référence** — l'enregistrement reste et ne désigne simplement plus personne : chaque
  *créé par* et *modifié par*, les nageurs et bénévoles des compétitions (qui gardent leur nom), les
  rapports de rétroaction.
- **Supprimer** — ce qui n'avait de sens que pour la personne : connexions liées, liens vers les
  services de temps, inscriptions aux activités du club, décisions du détecteur de doublons.
- **Supprimer celles qui sont inachevées** — les inscriptions de saison jamais payées ni terminées.
  Toute autre inscription est conservée.
- **Conservé** — paiements, commandes, inscriptions payées, rôles occupés, prix, biens du club,
  inscriptions auprès des organismes et l'historique des modifications sont listés et jamais
  modifiés. Ce sont les dossiers du club ; s'il faut en changer un, faites-le depuis son propre écran.

Tout est coché au départ ; décochez une ligne pour la laisser. Chaque ligne compte les
enregistrements et les comptes supprimés qu'ils désignent, et rien ne change tant que vous n'avez
pas appuyé sur le bouton.

## Voir le site comme quelqu'un d'autre

*Administration → Gestion des utilisateurs → Usurpation d'identité.* **Superutilisateurs seulement.**

Quand un membre signale que quelque chose ne fonctionne pas chez lui et que tout fonctionne chez
vous, la différence tient d'ordinaire à ses propres données plutôt qu'à son rôle — deviner est donc
lent. Cherchez-le par nom ou par courriel et connectez-vous en tant que lui : le site se comporte
alors exactement comme pour lui, dans sa langue, avec ses inscriptions et ses permissions.

Un bandeau rouge en haut indique dans quel compte vous êtes. **Arrêter** vous rend votre propre
session, et la déconnexion fonctionne aussi. Chaque utilisation inscrit les deux noms au journal :
pouvoir se connecter sous l'identité d'un membre est une chose sérieuse, et cela ne doit jamais être
niable.

Voyez aussi *Les sauvegardes, et les outils pour quand quelque chose cloche*.

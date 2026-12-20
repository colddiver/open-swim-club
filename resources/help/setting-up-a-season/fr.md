# Créer une nouvelle saison

Une saison est le cadre auquel tout le reste se rattache. Les entraînements, les adhésions, les
frais, les entraîneurs, les activités et les livres appartiennent tous à une saison : le club en
construit donc une par année, puis passe l'année à travailler à l'intérieur.

C'est l'assistant qui la construit. Ce qu'il ne peut pas faire, c'est inventer ce dont une saison est
faite — l'année tarifaire de la fédération, les piscines où vous nagez, la décharge que les membres
signent. Ces éléments sont communs à plusieurs saisons, ils vivent ailleurs dans l'administration, et
l'assistant s'attend à les y trouver déjà.

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

## Avant de commencer

Quatre choses méritent d'être en place d'abord. Aucune n'est obligatoire, et chacune est agaçante à
découvrir à mi-chemin.

![Ce dont une saison est faite, et où chaque pièce est rangée.](figures/before-you-start.svg)

**La fédération et son année.** *Administration → Configuration des adhésions → Organismes
directeurs.* Une saison emprunte ses frais par nageur et par entraîneur à l'année de fédération
dans laquelle ses dates tombent. Ajoutez la fédération, ajoutez l'année, donnez-lui une date de début et une date de
fin qui couvrent la saison que vous allez créer, et renseignez sa grille tarifaire. Sans cela, les
écrans d'inscription de la saison vous diront que la saison ne tombe dans aucune année, et les livres
ignoreront ce que coûte l'inscription d'un nageur.

**Les lieux où vous nagez.** *Administration → Club → Lieux.* Chaque plage d'entraînement et chaque
compétition a besoin d'un endroit. Un lieu utilisé pour les entraînements devrait avoir ses couloirs
enregistrés, puisque c'est ce que dessinent les écrans de présence.

**Une décharge de responsabilité**, si le club en utilise une. *Administration → Configuration des
adhésions → Décharges de responsabilité.* Les décharges forment un historique de versions plutôt
qu'un document que l'on modifie : une nouvelle saison prend la version courante, et les saisons
passées conservent celle que leurs membres ont réellement signée. Rédigez le nouveau texte avant la
saison, et non après que des gens ont accepté l'ancien.

**Les types de rabais**, si vous accordez des réductions. *Administration → Configuration des
adhésions → Types de rabais.* Rabais familial, rabais pour les dirigeants, et un type `custom` pour
les
arrangements ponctuels.

## L'assistant

*Administration → Gestion des saisons → Nouvelle saison.* Huit étapes. Deux sont facultatives et
peuvent attendre ; les autres sont plus rapides à faire maintenant qu'à réparer en novembre.

![Les huit étapes. Six sont requises, deux peuvent attendre.](figures/wizard-steps.svg)

**1. Informations de base.** Le nom et les dates, la description qui paraît sur la page publique de
la saison, et la décharge que les membres acceptent en s'inscrivant. Les dates comptent plus qu'il
n'y paraît : elles déterminent à quelle année de fédération la saison emprunte ses tarifs, et quelles
compétitions tombent dans les livres de la saison.

**2. Grilles tarifaires.** Les frais individuels facturés cette saison — inscription, club,
entraîneur, et le reste. Ce sont des ingrédients, non des prix : personne ne se fait facturer une
grille tarifaire directement. Chacune peut porter une période de validité et une portion non
remboursable, que consultera plus tard une annulation pour déterminer ce qui est réellement à
rendre.

**3. Horaire des entraînements.** Le motif hebdomadaire. Activez chaque jour qui comporte des
entraînements et ajoutez une plage par heure d'entraînement, avec son lieu, son début et sa fin, les
groupes qu'elle dessert, et son coût de piscine et d'encadrement. Le total de la saison se calcule au
fur et à mesure. C'est cette étape qui engendre les entraînements individuels au calendrier lors de
la création de la saison.

<!-- requires: ai:extraction -->
Avec un modèle connecté pour la lecture, l'étape 3 peut aussi **lire un horaire de piscine** :
collez l'horaire de location de couloirs de la piscine ou choisissez son fichier (PDF, Word ou
texte), et un modèle en tire les réservations hebdomadaires du club comme entraînements — jour,
heures, piscine, couloirs et groupe — chacun avec les mots de l'horaire dont il vient. Une ligne
dont les mots ne sont pas dans l'horaire est laissée de côté; une piscine ou un groupe que le club
n'a pas est signalé dans une note, et l'entraînement arrive sans. Vérifiez la liste, puis
**Ajouter au calendrier** pour les mettre à côté des entraînements de l'étape, ou **Remplacer le
calendrier par ceux-ci**. Les réservations ponctuelles et les fermetures de l'horaire sont montrées
comme des notes, pas comme des entraînements. Seuls l'horaire et les noms des piscines et groupes du
club sont envoyés.
<!-- /requires -->

**4. Frais d'adhésion et forfaits.** Les forfaits auxquels les gens s'inscrivent réellement, chacun
regroupant des frais de l'étape 2. Un forfait peut être réservé à certains groupes d'entraînement, à
une période de disponibilité, ou aux nouveaux nageurs par opposition aux nageurs de retour. Un
nageur ne se voit offrir que ceux qui lui sont destinés : les forfaits de retour si le club l'a inscrit
auprès de la fédération pour cette année de natation, les forfaits pour nouveaux nageurs sinon. C'est ici
que se place un forfait d'entraîneur à zéro dollar, si les entraîneurs nagent gratuitement.

**5. Activités récurrentes.** Ce qui se répète — réunions, activités sociales. La récurrence standard
suit une règle de calendrier (« un mardi sur deux ») ; la récurrence fondée sur les entraînements
ancre une activité à l'horaire, de sorte qu'elle se déplace quand les entraînements se déplacent.

**6. Dirigeants et entraîneurs.** *Facultatif.* Les dirigeants et le personnel d'encadrement de
cette saison.
Attribuer un forfait à un entraîneur crée du même coup son adhésion de nageur. Quand vous modifiez une
saison, chaque entraîneur affiche le forfait qu'il a. Choisir *Aucun* retire l'adhésion, ou l'annule si
elle comporte des présences ou des paiements ; rien n'est remboursé, faites-le depuis l'adhésion.

**7. Produits de la boutique.** *Facultatif.* Ce qu'il faut offrir pendant l'inscription — des
articles en stock à achat immédiat, ou une commande groupée avec une date limite. La boutique peut
s'en charger n'importe quand par la suite.

**8. Révision et création.** Tout au même endroit, avec un lien de modification vers chaque étape.
Rien n'est écrit tant que vous n'avez pas confirmé ici.

## Partir de la saison précédente

La première page de l'assistant demande s'il faut commencer à vide ou partir d'une saison
antérieure. Partir d'une saison remplit chaque étape avec sa configuration — ses frais, ses
entraînements de la semaine, ses forfaits, ses dirigeants et ses entraîneurs — en décalant les dates
des frais et des forfaits d'autant que les dates de la saison elle-même. Rien n'est créé avant
l'étape 8 : la copie est à vous de modifier.

<!-- requires: ai:extraction -->
### Décrire les changements

Avec un modèle connecté pour la lecture (voir [L'assistance IA](/help/ai-assistance)), la même page
offre une case sous la saison modèle : **Décrivez les changements**. Écrivez en quoi la nouvelle
saison diffère, comme vous le diriez au conseil — *les maîtres passent au mardi et au jeudi de 18 h
à 19 h 30; le forfait débutant monte à 260 $; ajouter un forfait d'été à 120 $ pour les juniors* —
et un modèle apporte ces changements à la copie avant que l'assistant s'ouvre.

Vous voyez d'abord ce qu'il a fait : une page liste chaque changement, étape par étape, ce que le
modèle n'a pas pu faire, et tout nom qu'il a employé et que le club n'a pas. Un groupe, une piscine
ou un type de frais nommé dans la description doit déjà exister : celui que le club n'a pas est
laissé de côté avec une note, jamais créé, et un entraînement dont la piscine est inconnue arrive
sans piscine, à choisir à l'étape 3. Les vérifications de l'assistant s'appliquent aussi : un
nouveau forfait sans ses dates y est signalé. **Écarter les modifications** remet la copie telle
qu'elle était; **Ouvrir l'assistant** poursuit avec la copie modifiée, à vérifier étape par étape et
à créer comme d'habitude.

Le modèle reçoit la configuration de la saison — noms, dates, frais, entraînements et forfaits — et
les noms des groupes, piscines et types de frais du club. **Il ne reçoit jamais les dirigeants et
les entraîneurs de l'étape 6**, ni rien sur un membre : ce sont des personnes, pas de la
configuration, et ils sont repris de la saison précédente sans changement. Pour la même raison, il
ne touche ni aux forfaits d'entraîneur, ni aux activités récurrentes, ni à la boutique; si la
description en parle, le résumé les liste comme non faits, à changer à la main.
<!-- /requires -->

## Les piscines, et comment ne pas créer deux fois la même

Quand un écran demande une piscine, tapez une partie de son nom — ou de sa ville, ou de sa province.
« Halifax » trouve toutes les piscines qui s'y trouvent, ce qui compte puisqu'une piscine s'appelle
Dalplex ou Canada Games Centre et qu'aucun de ces noms ne dit où elle est. Chaque suggestion indique
la longueur, le nombre de couloirs et l'adresse : on distingue donc deux piscines avant d'en choisir
une.

**Une piscine que le club possède déjà apparaît même là où elle n'a jamais servi.** Une piscine
porte des marques indiquant à quelles listes elle appartient — entraînements de la saison, activités
du club — et celle qui n'a jamais servi aux entraînements est tout de même affichée, signalée comme
pas encore utilisée pour ceux-ci. La choisir ajoute la marque. C'est presque toujours ce qu'il faut :
la piscine existe, elle manquait seulement à une liste.

**Créer une piscine là où il y en a déjà une pose d'abord la question.** Si l'adresse se trouve à
moins de cent mètres d'une piscine déjà enregistrée, ou si le nom est presque identique à un nom
existant, le formulaire s'arrête et montre ce qu'il a trouvé, avec un bouton pour l'utiliser à la
place. Prenez ce bouton, sauf s'il s'agit vraiment d'un autre bassin : deux fiches pour une même
piscine coupent son historique en deux, et rien ensuite ne les réunit.

Passez outre lorsqu'il s'agit vraiment d'une deuxième piscine — deux sous un même toit, cela se
voit. Si la correspondance est la même piscine sous un ancien nom, utilisez-la ici puis renommez-la
ensuite sous *Administration → Club → Lieux* ; renommer conserve tout ce qui y est déjà rattaché.

## Ce qui se passe quand vous créez

La saison est écrite, et avec elle chaque entraînement qu'implique le motif de l'étape 3 et chaque
occurrence de chaque activité récurrente de l'étape 5. Une saison avec des entraînements quatre
matins par semaine produit quelques centaines de lignes. C'est normal, et c'est pourquoi l'étape 3
mérite d'être bien faite.

## Modifier une saison par la suite

Le même assistant se rouvre sous **Modifier la saison** depuis la page de la saison, et il se comporte
de la même façon à une différence près : modifier l'horaire des entraînements ou les activités
récurrentes vous demande confirmation avant de les régénérer.

La régénération conserve tout entraînement annulé, que vous avez déplacé (autre jour, heure ou lieu),
ou qui a des présences, des invités, des entraîneurs, une séance, des temps enregistrés ou des
photos. Un entraînement déplacé remplace l'entraînement habituel, qui n'est pas refait à côté. Si
vous donnez à cette plage elle-même une autre heure ou un autre lieu à l'étape 3, le nouveau est créé
aussi : vérifiez ces jours-là ensuite. Les autres entraînements à venir sont supprimés et refaits à
partir de l'étape 3. Les inscriptions ne sont pas touchées. Cela dit, modifier
l'étape 3 en février, c'est modifier un calendrier que des gens utilisent déjà — faites-le donc
délibérément.

Les couloirs et le nombre de nageurs par couloir suivent une autre règle : modifiez-les à l'étape 3 et
les entraînements de cette plage, à partir d'aujourd'hui, prennent la nouvelle valeur, sans
régénération. Les entraînements passés gardent la leur, tout comme un entraînement qui a ses propres
couloirs, sauf si vous modifiez ce même réglage pour sa plage.

**Deux personnes à la fois.** Si quelqu'un modifie la saison pendant que votre assistant est ouvert,
celui-ci vous le dit et n'enregistre pas par-dessus son travail : appuyez sur **L'ouvrir de nouveau**
pour voir la saison telle qu'elle est. Ce que vous aviez saisi est perdu. Tout est enregistré ensemble
ou pas du tout, et ce qui est refusé vous ramène à son étape.

**Ajouter quelques entraînements.** *Ajouter des entraînements*, sur la page de la saison, en ajoute à
partir d'aujourd'hui, sans toucher aux autres. Un entraînement que la saison a déjà, à la même heure et
au même endroit, n'est pas ajouté deux fois.

**Supprimer une saison** n'est possible que tant qu'elle n'est qu'une configuration. Dès qu'elle a des
adhésions, des commandes, des inscriptions ou des écritures dans ses comptes, le site refuse et dit ce
qu'elle contient.

## Et ensuite

Une fois la saison créée, tout le reste se passe sur sa propre page — *Administration → Gestion des
saisons → Saison courante*. Les inscriptions, les entraînements, les entraîneurs, les livres. Voyez
*Visite guidée du gestionnaire de saison*.

Voyez aussi *Suivre les inscriptions auprès de la fédération* et *Affecter des entraîneurs aux
entraînements*.

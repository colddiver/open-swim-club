# S'orienter dans le gestionnaire de saison

Presque tout ce qui concerne une saison en cours se trouve au même endroit : **Administration →
Gestion des saisons → Saison courante**. Il s'ouvre sur un aperçu qu'il vaut la peine de lire avant
d'aller ailleurs, parce qu'il est fait pour vous dire ce qui demande de l'attention.

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

![L'aperçu. Six cartes, puis les onglets.](figures/overview.svg)

## L'aperçu

Six cartes, chacune répondant à une question :

- **Membres** — combien sont inscrits, séparés en payés et non payés.
- **Entraînements** — combien, et **combien d'entraînements à venir n'ont pas d'entraîneur**. C'est
  celle qui passe au rouge, et c'est le chiffre le plus utile de la page.
- **Surplus / déficit** — les revenus face aux dépenses, à ce jour.
- **Entraîneurs**, **Dirigeants**, **Événements** — combien de chacun.

Rien ne se modifie ici. C'est la page que l'on regarde pour décider quel onglet ouvrir.

### Ce qui demande attention

Au-dessus de ces cartes, l'Aperçu énumère tout ce sur quoi la saison attend une intervention, et
chaque élément dit quoi faire plutôt que de laisser le lecteur le deviner. Dès qu'il y a quelque
chose sur la liste, **l'onglet Aperçu lui-même passe à l'ambre et porte un compteur** — sur tous les
onglets, afin qu'on l'apprenne pendant qu'on est ailleurs plutôt qu'en revenant ici par hasard.

Deux natures de choses, et la distinction mérite d'être gardée :

- **Un problème** est une fiche qui se contredit et qui appelle une décision. Celui qui a tout
  déclenché : un nageur remboursé en totalité dont le prix n'a jamais été réduit. L'inscription dit
  toujours qu'il doit ce qu'on lui a facturé : elle se lit comme impayée à jamais et ressort à
  chaque relance. Un remboursement déplace l'argent ; un **rabais** est ce qui dit que le club ne
  l'attend plus, et faire l'un sans l'autre laisse les livres se contredire.
- **Une tâche** est du travail que la saison attend — des nageurs qui ont payé et sont prêts à être
  inscrits auprès de la fédération, des entraîneurs pas encore inscrits, des entraînements sans
  personne pour les encadrer. Rien n'est faux ; ce n'est simplement pas encore fait.

Rien sur cette liste n'est un rappel qu'on peut écarter : chaque élément disparaît quand ce qu'il
décrit est réglé. Si vous êtes en désaccord avec l'un d'eux, ce qu'il faut changer est la fiche, pas
l'avertissement.

## Les onglets

| Onglet | À quoi il sert |
|---|---|
| **Inscriptions** | Qui s'est inscrit, ce qui a été payé, et s'il est inscrit auprès de la fédération |
| *Le nom de votre fédération* | Inscrire les nageurs et les entraîneurs de la saison, une fiche à la fois |
| **Nouvelles** | Les annonces de la saison |
| **Forfaits** | Ce à quoi on peut s'inscrire, et à quel prix |
| **Entraînements** | L'horaire, et l'entraîneur affecté à chacun |
| **Présences** | Qui est venu à quoi, sur toute la saison |
| **Compétitions** | Les compétitions comprises dans la saison |
| **Événements** | Les événements du club — sorties, collectes de fonds, réunions |
| **Rôles** | Entraîneurs, dirigeants et membres de comité, avec ce que chaque rôle permet sur le site |
| **Prix** | Qui a reçu quel prix du club cette saison |
| **Finances** | Les livres de la saison |

**Rôles** regroupe trois sections — les entraîneurs (leur rémunération, et leur inscription auprès
de la fédération), les dirigeants et les comités — sous un encadré qui indique ce que chaque rôle
donne sur le site. Lisez-le avant d'ajouter quelqu'un : un dirigeant obtient tout le panneau
d'administration et les courriels de notification des dirigeants, alors qu'un membre de comité n'a
aucune permission sur le site. Une personne qui s'occupe des activités sociales a sa place dans un
comité.

Le deuxième onglet porte le nom même de la fédération — *Natation Nouveau-Brunswick*, ou celle
auprès de laquelle votre club s'inscrit — plutôt que le mot « fédération », parce que c'est ce qu'un
registraire reconnaît. Il disparaît entièrement quand la saison ne tombe dans aucune année de
fédération, puisqu'il n'y a alors rien à inscrire.

**Entraînements** commence par **Annulations proposées** : chaque jour férié de la province du club
où un entraînement est encore prévu, à partir d'aujourd'hui. **Les annuler** annule ces
entraînements, exactement comme le bouton Annuler de chaque ligne, et ils paraissent donc dans le
prochain bulletin; **Les garder** écarte le jour férié pour de bon. Les jours fériés viennent d'un
calendrier intégré au site, pas d'un modèle; la province est celle indiquée dans *Administration →
Site → Paramètres du site*, sous Emplacement de base, et hors du Canada aucun n'est proposé.

Un entraînement dont le tableau a été photographié mais qui n'a pas encore de séance porte la
mention **Photo, aucune séance**, et une ligne au-dessus de l'horaire les énumère tous. Chacun
ouvre la page de l'entraînement, où un entraîneur ajoute la séance ; si un modèle qui lit les
images est connecté, elle y est construite à partir de la photo.

<!-- requires: ai:extraction -->
Avec un modèle connecté pour la lecture, **Lire un avis de fermeture** prend l'avis de fermeture
d'une piscine — *la piscine est fermée du 22 décembre au 2 janvier et la fin de semaine du 13 mars* —
collé ou en fichier. Un modèle en tire des dates, chacune avec les mots dont elle vient, et elles
s'ajoutent aux annulations proposées, à annuler ou garder de la même façon. Une fermeture de
quelques couloirs ou d'une partie de journée est plutôt montrée comme une note. Seuls l'avis et les
dates de la saison sont envoyés.
<!-- /requires -->

<!-- requires: ai:extraction -->
**Événements** liste aussi, sous **Annoncés mais absents du calendrier**, les événements du club
qu'un courriel de groupe a annoncés pour cette saison et que personne n'a ajoutés : créez chacun à
partir du courriel, indiquez de quel événement il s'agit, ou écartez-le. [Annoncer un événement du
club par courriel](/help/announcing-club-events) explique d'où ils viennent.
<!-- /requires -->

<!-- requires: ai:drafting -->
Les articles de **Nouvelles** peuvent partir de quelques notes. Avec un modèle connecté pour la
rédaction (voir [Assistance par IA](/help/ai-assistance)), le formulaire de l'article a une boîte
**Rédiger avec l'IA** : écrivez ce que l'article doit dire — *piscine fermée lundi pour entretien,
entraînements déplacés au mardi* — et **Rédiger le brouillon** remplit le titre et l'article dans
chaque langue du club. Avec les notes laissées vides, elle améliore plutôt la formulation de ce qui
s'y trouve déjà. Seuls vos notes et le texte de l'article sont envoyés. Les champs sont remplis, pas
enregistrés : chacun reste marqué jusqu'à ce que vous le modifiiez, et rien n'est conservé avant
d'appuyer sur Enregistrer.
<!-- /requires -->

Quatre d'entre eux ont leur propre sujet : *Affecter des entraîneurs aux entraînements*, *Gérer les
revenus et les dépenses d'une saison*, *Suivre les inscriptions auprès de la fédération* et — pour
les entraîneurs qui font la saisie — *Noter qui a nagé, et dans quel couloir*.

### Les nouveaux nageurs et ceux qui reviennent

Chaque nom de l'onglet Inscriptions porte une étiquette indiquant si le club l'a déjà vu :

- **Nouveau nageur** — il ne s'est jamais inscrit à une saison ici.
- **De retour** — il était des nôtres la saison dernière.
- **De retour depuis _saison_** — il est déjà venu, mais pas la saison dernière, et l'étiquette
  nomme la dernière qu'il a effectivement nagée. C'est celle sur laquelle agir : quelqu'un qui a
  sauté une saison est revenu de lui-même, quelqu'un de continu n'a pas eu à le faire.

« De retour » signifie inscrit à une saison **commencée avant celle-ci**. Poser la question d'une
saison passée donne donc la réponse telle qu'elle était à l'époque : un nageur arrivé l'année
suivante figure comme nouveau sur la liste de cette saison, ce qu'il était. Les compteurs De retour
et Nouveaux en haut de page suivent la même règle, si bien que les cartes et les étiquettes
concordent toujours.

Une inscription **annulée** ne compte pas comme avoir été membre. Quelqu'un qui s'est inscrit puis
s'est retiré n'a jamais nagé avec le club, et le dire « de retour » exagérerait ce que l'étiquette
affirme.

## L'assistant de modification, et quand s'en servir

En haut à droite de chaque onglet se trouve **Assistant de modification**, qui rouvre la saison par
les mêmes étapes que celles qui l'ont créée : dates, forfaits, horaire hebdomadaire, tarifs.

Utilisez-le pour tout ce qui est structurel — un horaire d'entraînement modifié, une réservation de
couloirs, un nouveau forfait. Utilisez les onglets pour tout ce qui concerne une personne : une
inscription, une affectation d'entraîneur, une dépense.

**Les enregistrements de l'assistant ne sont pas destructifs.** Rouvrir une saison et enregistrer ne
jette pas ce qui s'est passé depuis : les inscriptions, les présences et les affectations survivent.
On peut donc y revenir en cours de saison sans risque, et c'est précisément pour cela qu'il est
proposé ici et non seulement au départ.

## Quelle saison est « courante »

Le lien **Saison courante** ouvre la saison que le club mène en ce moment. Une saison devient
courante en vertu de ses propres dates : le basculement se fait donc tout seul.

Entre deux saisons, il peut n'y en avoir aucune de courante, et le lien n'est alors pas proposé.
**Toutes les saisons** donne accès à n'importe quelle saison, passée ou future — une saison passée
reste entièrement consultable, et c'est là que l'on va chercher les livres de l'an dernier.

## L'ordre dans lequel les choses arrivent

En gros, sur une année :

1. **Nouvelle saison** la construit — dates, forfaits, tarifs, horaire hebdomadaire.
2. **Les inscriptions** se remplissent à mesure que les membres s'inscrivent, puis sont déposées
   auprès de la fédération.
3. **Les entraînements** reçoivent leurs entraîneurs, généralement en deux affectations groupées.
4. **Les présences** sont saisies par les entraîneurs, entraînement par entraînement, toute la
   saison.
5. **Les finances** s'accumulent — les adhésions arrivent d'elles-mêmes, et les factures du bassin et
   des entraîneurs se saisissent au fil des paiements.
6. À la fin, on clôture les livres dans l'onglet Finances.

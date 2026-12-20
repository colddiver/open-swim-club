# Créer une compétition

L'assistant de compétition remplit deux tâches assez différentes, et la première question qu'il pose
détermine laquelle vous êtes en train de faire.

Une compétition que le club **organise** est un événement que vous dirigez : des sessions, des
épreuves, des séries, des bénévoles, des frais d'inscription, un programme de séries. Une compétition
organisée par un autre organisme est une chose à laquelle vos nageurs *participent*, et l'essentiel
de cette mécanique regarde quelqu'un d'autre. L'assistant le sait, et masque les étapes qui ne
s'appliquent pas plutôt que de vous demander de les remplir pour rien.

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

## Les deux questions qui déterminent tout

*Administration → Gestion des compétitions → Compétitions → Nouvelle compétition.* L'étape 1 pose les
deux.

![L'hébergement et le mode d'inscription déterminent les étapes affichées.](figures/meet-kinds.svg)

**Qui l'organise.** *Organisée à l'interne* signifie que le club s'en occupe. *Organisée à l'externe*
signifie qu'un autre organisme s'en charge, et vous fournissez alors l'adresse de la compétition au
lieu d'un programme.

**Comment les nageurs s'inscrivent**, question posée seulement pour une compétition externe. *Gérée
par le club* signifie que les nageurs s'inscrivent ici et que le club envoie à l'hôte un seul
fichier d'inscriptions pour tous. Il y a deux façons d'y entrer : les membres dont l'adhésion est
payée s'inscrivent et paient par carte depuis la page de la compétition, ou un administrateur du
club les inscrit puis leur envoie un lien pour payer ou note qu'ils ont payé. Dans la page Fichiers
d’inscriptions de la compétition, vous cochez ensuite qui figure au fichier, les nageurs qui ont
payé en premier, et vous le téléchargez (*Fichiers d'inscriptions : participer à une
compétition, et en organiser une* donne le détail). *Individuelle* signifie que chaque nageur s'inscrit et paie
sur le site de l'organisateur; rien n'est perçu ici, et cette fiche existe pour que la compétition
paraisse au calendrier du club et que les membres puissent dire qu'ils y vont et organiser le
covoiturage.

Ces deux réponses donnent trois formes :

| La compétition | Étapes à remplir |
|---|---|
| Organisée par le club | Les huit |
| Externe, gérée par le club | 1, 2, 3, 4, 8 — ni bénévolat, ni produits de la boutique, ni frais d'inscription |
| Externe, gérée par le club, à partir de la trousse de l'hôte | 1, 4, 8 — les sessions et les épreuves viennent du fichier |
| Externe, inscription individuelle | L'étape 1 seulement ; enregistrée à la fin de celle-ci |

Vous pouvez changer la réponse tant que vous êtes dans l'assistant, et les étapes se réorganisent.

## Les étapes

![Les huit étapes, et les deux qu'ajoutent les compétitions du club.](figures/meet-wizard-steps.svg)

**1. Informations de base.** Le nom, l'hébergement, le mode d'inscription, piscine ou eau libre, le
lieu et le bassin, les dates, les dates limites d'inscription et de modification, le nom et le
courriel du responsable, et la règle d'âge. Cette dernière mérite réflexion : l'âge au 31 décembre
est le choix habituel, mais une compétition qui répartit selon l'âge à la date de début placera les
nageurs dans d'autres catégories.

Pour une compétition organisée par un autre club, commencez par la case du haut, **Partir des
fichiers de l'hôte** : déposez-y les fichiers de l'hôte tels que vous les avez téléchargés,
plusieurs à la fois (le fichier d'épreuves, `.ev3` avec ou sans le `.txt` qu'ajoute un navigateur;
la trousse de compétition, PDF ou Word; ou le zip qui les contient). L'assistant remplit ce que le
premier fichier d'épreuves indique, marque les champs qu'il a remplis et propose la valeur du fichier sous
tout champ qui indiquait déjà autre chose. Les limites de l'hôte sur le nombre d'épreuves par nageur
deviennent des règles à l'étape Règles d'inscription, et les étapes Sessions et Épreuves sont
sautées : les deux sont créées à partir du fichier à l'enregistrement, et de chaque autre fichier
d'épreuves (celui d'un autre jour, par exemple). Chaque document est conservé avec la compétition; le
plus récent est son document. Les fichiers reçus sont listés sous la case, chacun avec un bouton
pour le retirer. Choisir deux fois le même fichier est refusé. Vérifiez la date limite : le fichier donne celle de l'hôte, au
moment où il a été produit, et le club a besoin de la sienne, plus tôt.

Dans l'assistant de modification, la même case s'intitule **Les fichiers de l'hôte**, avec les
fichiers de la compétition listés dessous, comme dans Fichiers d’inscriptions : un fichier déjà
reçu est refusé, et une nouvelle version d'un fichier est conservée à côté jusqu'à ce que vous
choisissiez **Le remplacer** ou **Garder les deux**. Un fichier d'épreuves ne change rien de
lui-même : il propose la valeur du fichier partout où la
compétition diffère, et enregistre les épreuves nouvelles ou corrigées avec la compétition. Tout le
reste que le fichier indique autrement, comme ses limites et ses frais, est présenté dans Fichiers
d’inscriptions après l'enregistrement.

<!-- requires: ai:extraction -->
### La lecture du document de la compétition

Avec un modèle connecté pour la lecture de documents (voir [L'assistance IA](/help/ai-assistance)),
l'assistant **lit aussi le document de la compétition**, le PDF ou le fichier Word de la trousse, ou
celui que vous téléversez à l'étape 1. La page indique quand la lecture commence; elle peut prendre
une minute, et vous pouvez continuer à remplir le formulaire pendant ce temps. C'est dans le document
qu'est écrite la plus grande partie d'une compétition, et certaines petites compétitions n'ont rien
d'autre.

- **À l'étape 1**, il remplit les champs vides : le nom, les dates, le bassin, la date de référence
  pour l'âge, les dates limites, le directeur de la compétition, la piscine si le club a un lieu de
  ce nom, et les frais par nageur. Sous chaque champ rempli figurent les mots du document dont il
  est tiré. Là où un champ indiquait déjà autre chose, la valeur du document est proposée en
  dessous, comme celles du fichier.
- **Le fichier d'épreuves l'emporte.** Là où les deux disent quelque chose, la valeur du fichier
  reste, et la page note où le document diffère.
- **Les étapes suivantes** montrent une case, **D'après le document de la compétition**, avec ce que
  le document propose, chaque ligne avec ses mots : les sessions à l'étape 2, les épreuves à
  l'étape 3, les limites d'inscription à l'étape 4, les frais à l'étape 7. **Ajouter à cette étape**
  les place parmi les lignes de l'étape, en gardant ce que vous avez saisi, pour que vous les
  vérifiiez et enregistriez avec Suivant; **Écarter** range la case. Aucune étape n'est sautée.
- **Ce qui est apparié par le code :** les épreuves, par nage, distance et genre, avec les épreuves
  de nage du club; une épreuve sans équivalent au club vous est nommée pour que vous l'ajoutiez.
  Une limite qui nomme une épreuve absente de la compétition n'est pas proposée. Une limite par jour
  devient une limite par session quand chaque jour a une seule session. Les groupes d'âge sont
  affichés mais pas conservés : cet assistant garde une épreuve par nage, distance et genre dans
  une session.
- **Une valeur est laissée de côté** quand ses mots ne sont pas dans le document, ou qu'elle ne
  pouvait pas être juste : une fin avant le début, une date limite après la compétition, une date
  qui n'existe pas.
- **Un document numérisé** (un PDF sans texte) est lu comme des images de ses premières pages, ce
  qui demande un modèle qui lit les images; les mots viennent alors de la transcription du modèle.
  Seuls les PDF et les `.docx` sont lus, pas les `.doc` ni les `.xls`.

- **Une compétition qui existe déjà** est lue de la même façon dans son éditeur : à l'étape 1,
  **Lire le document de la compétition avec l'IA** lit le document qu'a la compétition, ou celui que
  vous venez de téléverser, et propose ses valeurs sous chaque champ et ses propositions aux étapes
  suivantes. Une trousse lue dans Fichiers d'inscriptions garde son document avec la compétition
  pour cela.

**Ce qui est envoyé au modèle :** le texte du document (ou les images des pages d'un document
numérisé). Les documents de compétition sont publics; rien sur vos membres n'est envoyé.
<!-- /requires -->

**2. Sessions.** La compétition découpée en séances — samedi matin, samedi après-midi. Chacune a son
lieu et ses heures, ce qui permet d'exprimer une compétition répartie sur deux piscines. Une session en
piscine a besoin de son bassin; une nouvelle session part de celui de la compétition.

**3. Épreuves.** Ce qui se nage à chaque session : style, distance, genre, catégorie d'âge.
Ajoutez-les par session, dans l'ordre où elles seront nagées. Pour une compétition organisée par un
autre club, ne les saisissez pas : partez de la trousse de compétition de l'hôte à l'étape 1, ou
lisez-la dans la page **Fichiers d’inscriptions** de la compétition. Elle apporte chaque épreuve
sous le numéro et la lettre de groupe d'âge de l'hôte (`1A`, `1B`), et c'est ainsi que le fichier
d'inscriptions que vous renvoyez doit la désigner. Voyez *Fichiers d'inscriptions : participer à une compétition, et en
organiser une*.

**4. Règles d'inscription.** Ce qu'un nageur peut faire — un nombre maximal d'épreuves
individuelles, les règles de relais, les épreuves visées par une règle, et si une règle est
exclusive. C'est l'étape qui empêche un enfant de neuf ans de s'inscrire à onze courses.

**5. Bénévolat.** *Compétitions du club seulement.* Les rôles à pourvoir et le nombre de personnes
par rôle, ainsi que l'heure et le lieu de la réunion technique. Les membres s'y inscrivent depuis la
page publique de la compétition.

**6. Produits de la boutique.** *Compétitions organisées par le club seulement.* Ce qu'il faut vendre en plus des inscriptions — un chandail de
compétition, une commande groupée avec date limite. Offert pendant l'inscription et livré par la
boutique comme toute autre commande.

**7. Aspects financiers.** *Compétitions du club seulement.* Ce que coûte une inscription : des frais
de base par nageur, par épreuve individuelle, par relais, par entrée combinée, et des frais
d'inscription tardive. C'est ce qui est facturé au nageur qui s'inscrit, et le libellé d'un frais est
le nom sous lequel il le voit sur sa facture. Les frais par relais font exception : un administrateur
inscrit les relais, et aucun nageur n'est facturé pour l'un d'eux.

**8. Révision et création.** Tout au même endroit, avec un lien de modification vers chaque étape.

**La compétition est enregistrée en entier, ou pas du tout.** Si quelque chose ne peut pas l'être (un
libellé trop long, une session sans bassin), rien ne l'est : vous revenez à l'étape en cause, avec
l'explication, et ce que vous avez saisi y est encore. L'éditeur fait de même : un enregistrement qui
échoue laisse la compétition telle qu'elle était.

<!-- requires: ai:drafting -->
## Rédiger l'annonce

Si votre club a connecté un modèle pour la rédaction (voir [Assistance par IA](/help/ai-assistance)),
l'éditeur de la compétition elle-même (**Modifier** sur la page de la compétition, pas l'assistant) a
une boîte **Rédiger avec l'IA** au-dessus de la description. Pour une compétition enregistrée, laissez
les notes vides et **Rédiger le brouillon** écrit l'annonce à partir de la compétition — ses dates,
son lieu, son bassin, ses sessions, ses frais et ses dates limites — dans toutes les langues ; ajoutez
des notes pour tout ce qu'elle doit dire de plus. Seuls ces champs de la compétition sont envoyés :
jamais son responsable, ses inscriptions ni les coûts du club. Vérifiez chaque date et chaque montant
avant d'enregistrer : l'annonce est remplie, pas enregistrée, et elle devient la vôtre quand vous
appuyez sur Enregistrer.
<!-- /requires -->

## Une fois qu'il y a des inscriptions

Dès que des nageurs se sont inscrits, la structure de la compétition cesse d'être modifiable. Rouvrir
l'assistant affiche **La structure des sessions est verrouillée** et **Les épreuves sont
verrouillées** : vous pouvez encore déplacer les dates et les heures, mais non ajouter ou retirer des
sessions, changer les épreuves qu'elles contiennent, ou modifier les règles d'inscription.

C'est voulu. Un nageur s'est inscrit au 50 libre de la session 2 ; supprimer la session 2 laisserait
son inscription pointer vers le vide. S'il faut vraiment restructurer la compétition, annulez
d'abord les inscriptions et prévenez les nageurs — le logiciel ne le fera pas discrètement à votre
place.

**Une compétition lue dans le fichier d'épreuves de l'hôte peut être verrouillée avant toute
inscription.** Un tel fichier divise souvent une même course en groupes d'âge dans une même session
— le 25 papillon des filles de 8 ans et moins (`1A`) et des filles de 9-10 ans (`1C`). L'étape
Épreuves n'affiche qu'une ligne par course dans une session ; l'enregistrer garderait un de ces
groupes d'âge et perdrait les autres. Plutôt que de le faire, l'assistant verrouille les sessions,
les épreuves et les règles, et indique que les épreuves viennent du fichier de l'hôte. Pour les
modifier, relisez le fichier dans **Fichiers d’inscriptions** ; les dates, les heures et les autres
étapes restent modifiables ici.

## Diriger la compétition

Tout ce qui suit la création se passe dans le gestionnaire de compétition : *Administration → Gestion des
compétitions → Compétitions → Toutes les compétitions*, puis **Gérer**. Chaque volet a son onglet :
inscriptions, bénévoles, commandes de la boutique, temps, relais, feuille de pointage, programme de
séries, et finances de la compétition. Pour la compétition d'un autre club, le gestionnaire n'a
que vos inscriptions, vos relais et le fichier d'inscriptions.

Une compétition tient ses propres livres. Ses dépenses et ses revenus lui appartiennent, et se
rattachent à la saison dans laquelle tombe sa date de début — c'est pourquoi les dates de l'étape 1
comptent pour la comptabilité autant que pour le calendrier.

Voyez aussi *Gérer les revenus et les dépenses d'une saison*.

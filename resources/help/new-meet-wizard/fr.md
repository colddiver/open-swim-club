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
par le club* signifie que le club recueille les inscriptions ici et les soumet en bloc.
*Individuelle* signifie que les nageurs s'inscrivent eux-mêmes sur le site de l'organisateur, et que
cette fiche existe pour que la compétition paraisse au calendrier du club et que le club sache qui y
va.

Ces deux réponses donnent trois formes :

| La compétition | Étapes à remplir |
|---|---|
| Organisée par le club | Les huit |
| Externe, gérée par le club | 1, 2, 3, 4, 6, 8 — ni bénévolat, ni frais d'inscription |
| Externe, gérée par le club, à partir de la trousse de l'hôte | 1, 4, 6, 8 — les sessions et les épreuves viennent du fichier |
| Externe, inscription individuelle | L'étape 1 seulement ; enregistrée à la fin de celle-ci |

Vous pouvez changer la réponse tant que vous êtes dans l'assistant, et les étapes se réorganisent.

## Les étapes

![Les huit étapes, et les deux qu'ajoutent les compétitions du club.](figures/meet-wizard-steps.svg)

**1. Informations de base.** Le nom, l'hébergement, le mode d'inscription, piscine ou eau libre, le
lieu et le bassin, les dates, les dates limites d'inscription et de modification, le nom et le
courriel du responsable, et la règle d'âge. Cette dernière mérite réflexion : l'âge au 31 décembre
est le choix habituel, mais une compétition qui répartit selon l'âge à la date de début placera les
nageurs dans d'autres catégories.

Pour une compétition organisée par un autre club, commencez par la case du haut, **Partir de la
trousse de compétition de l'hôte** : choisissez la trousse telle que vous l'avez téléchargée (le
zip, ou le `.ev3`, avec ou sans le `.txt` qu'ajoute un navigateur). L'assistant remplit ce que le
fichier de l'hôte indique, marque les champs qu'il a remplis et propose la valeur du fichier sous
tout champ qui indiquait déjà autre chose. Les limites de l'hôte sur le nombre d'épreuves par nageur
deviennent des règles à l'étape Règles d'inscription, et les étapes Sessions et Épreuves sont
sautées : les deux sont créées à partir du fichier à l'enregistrement. Un PDF dans le zip est joint
comme document de la compétition. Vérifiez la date limite : le fichier donne celle de l'hôte, au
moment où il a été produit, et le club a besoin de la sienne, plus tôt.

Dans l'assistant de modification, la même case s'intitule **Comparer avec la trousse de compétition
de l'hôte** : elle ne change rien d'elle-même, propose la valeur du fichier partout où la
compétition diffère, et enregistre les épreuves nouvelles ou corrigées avec la compétition. Tout le
reste que le fichier indique autrement, comme ses limites et ses frais, est présenté dans Fichiers
d’inscriptions après l'enregistrement.

**2. Sessions.** La compétition découpée en séances — samedi matin, samedi après-midi. Chacune a son
lieu et ses heures, ce qui permet d'exprimer une compétition répartie sur deux piscines.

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

**6. Produits de la boutique.** Ce qu'il faut vendre en plus des inscriptions — un chandail de
compétition, une commande groupée avec date limite. Offert pendant l'inscription et livré par la
boutique comme toute autre commande.

**7. Aspects financiers.** *Compétitions du club seulement.* Ce que coûte une inscription : des frais
de base par nageur, par épreuve individuelle, par relais, par entrée combinée, et des frais
d'inscription tardive. C'est ce qui est facturé au nageur qui s'inscrit.

**8. Révision et création.** Tout au même endroit, avec un lien de modification vers chaque étape.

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

Tout ce qui suit la création se passe sur la page de la compétition, *Administration → Gestion des
compétitions → Compétitions → Toutes les compétitions*, et chaque volet a son onglet : inscriptions,
bénévoles, commandes de la boutique, temps, relais, feuille de pointage, programme de séries, et
finances de la compétition.

Une compétition tient ses propres livres. Ses dépenses et ses revenus lui appartiennent, et se
rattachent à la saison dans laquelle tombe sa date de début — c'est pourquoi les dates de l'étape 1
comptent pour la comptabilité autant que pour le calendrier.

Voyez aussi *Gérer les revenus et les dépenses d'une saison*.

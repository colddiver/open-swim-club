# Noter qui a nagé, et dans quel couloir

Les présences se prennent sur la page de l'entraînement lui-même, et non dans le panneau
d'administration — un entraîneur peut donc les saisir au bord du bassin, depuis un téléphone. Vous
notez deux choses à la fois : que le nageur était présent, et dans quel couloir il se trouvait.

> **Qui peut le faire :** les entraîneurs, les dirigeants du club et les administrateurs. Un nageur
> qui consulte la même page voit la liste, sans pouvoir la modifier. Une personne dont l'inscription
> n'est pas terminée voit l'entraînement, mais pas qui y nage. Une adhésion à payer par chèque ou par
> virement est terminée lorsque le club enregistre le paiement.

## Avant de commencer

Les couloirs de l'entraînement doivent avoir été choisis. Les couloirs se règlent par plage horaire
plutôt que par bassin, de sorte qu'un club qui réserve des couloirs différents selon les soirs — ou
le bassin entier un soir et la moitié un autre — puisse le préciser. Si le panneau n'affiche aucune
colonne de couloir, c'est que personne n'en a encore choisi pour cette plage ; voir *S'il n'y a
aucun couloir* au bas de cette page.

## Ouvrir les présences

![La page de l'entraînement. Le bouton Présences se trouve au-dessus de la liste.](figures/practice-page.svg)

1. Ouvrez l'entraînement. Depuis le tableau de bord **Entraînement**, choisissez-le dans le
   calendrier ; depuis le panneau d'administration, passez par l'onglet **Entraînements** de la
   saison.
2. Appuyez sur **Présences**.

Le bouton apparaît **15 minutes avant le début de l'entraînement** et reste ensuite disponible —
définitivement. Les présences se corrigent couramment après coup, et un entraîneur qui a oublié de
noter quelqu'un ne devrait pas avoir à demander à un administrateur de le faire à sa place.

Si le bouton n'est pas là, la page en donne la raison juste en dessous : l'entraînement a été
annulé, il n'a pas encore ouvert, ou vous n'êtes pas entraîneur pour cette saison.

## Placer un nageur dans un couloir

![Le panneau des présences. Une colonne par couloir, plus une colonne pour les nageurs sans couloir.](figures/attendance-panel.svg)

1. Appuyez sur **Présences** pour ouvrir le panneau.
2. Tapez une partie du nom du nageur dans la zone de recherche — **prénom ou nom de famille**, selon
   ce que vous connaissez. Les résultats s'affichent à mesure que vous tapez, chacun avec sa photo,
   son âge et les couloirs où il nage habituellement dans ce bassin : c'est ce qui permet de
   distinguer deux nageurs du même nom. Ceux qui sont déjà dans le bassin ne figurent plus dans la
   liste, si bien que vous ne voyez que ceux qu'il reste à ajouter.
3. Choisissez le nageur, puis **touchez la colonne du couloir** où vous voulez le placer. Il
   apparaît aussitôt dans cette colonne — il n'y a pas de bouton Enregistrer, et rien n'est perdu si
   vous fermez le panneau.
4. Une personne qui n'est pas inscrite cette saison — un visiteur, un nageur qui vient essayer le
   club — s'ajoute avec **Ajouter comme invité**. Tapez son nom, appuyez sur le bouton, et elle
   rejoint la liste à titre d'invité. Les invités comptent comme présents, mais ne sont pas membres
   et n'apparaissent nulle part ailleurs.
5. Un nageur que vous notez sans choisir de couloir se retrouve dans la colonne **Sans couloir**.
   C'est une réponse tout à fait valable pour une séance à sec ou un entraînement sans attribution
   de couloirs.

### Déplacer et retirer

- **Pour déplacer un nageur vers un autre couloir**, retrouvez-le dans la zone de recherche et
  touchez le nouveau couloir. Le déplacement remplace l'ancien couloir au lieu d'en ajouter un
  second.
- **Pour retirer quelqu'un complètement**, utilisez la commande de retrait sur son nom dans la
  colonne. Cela supprime la présence — cela ne le marque pas absent, car une absence n'est rien
  d'autre que l'absence d'une présence.

## Si vous ne trouvez pas un nageur

La recherche ne propose que les **nageurs ayant une inscription active pour cette saison**. C'est
voulu — une présence se rattache à une adhésion de saison, ce qui relie l'entraînement à la personne
qui l'a payé — mais cela fait que trois situations tout à fait ordinaires ressemblent à une panne de
la recherche. Elles n'en sont pas.

**Quelqu'un qui a déjà nagé au club mais ne s'est pas inscrit cette saison.** Il n'apparaîtra pas,
quel que soit le nombre de saisons derrière lui. Vous avez deux options honnêtes, et le choix relève
du club plutôt que de la technique :

- S'il va s'inscrire, inscrivez-le puis notez sa présence normalement. Sa présence compte alors
  correctement pour la saison.
- Sinon — un ancien nageur qui passe pour un soir — ajoutez-le comme **invité**. Cela consigne sa
  présence sans prétendre qu'il est membre.

**Quelqu'un qui vient essayer le club.** Un nageur d'essai, c'est exactement ce à quoi sert
**Ajouter comme invité**. Tapez son nom, appuyez sur le bouton, placez-le dans un couloir. Rien
d'autre n'a besoin d'exister au préalable.

**Tout le monde, d'un coup, avec une erreur rouge.** Si la recherche affiche un encadré rouge
*Échec de la recherche* au lieu de ne rien retourner, ce n'est pas un problème d'inscription : c'est
l'application qui échoue, et l'encadré en donne la raison. Signalez-le avec le bouton *Signaler un
problème* de la page. Cela vaut mieux que de contourner : la cause a déjà été une commande de
maintenance laissant des fichiers que le serveur web ne pouvait plus écrire, et la correction prend
trente secondes dès que quelqu'un le sait.

> **Un invité n'est pas un membre.** Les invités comptent comme présents et figurent sur la liste de
> l'entraînement, et c'est tout. Ils ne sont pas sur la liste des inscriptions de la saison, ne
> doivent rien, et ne sont pas inscrits auprès de la fédération.

**Les soirs d'invité peuvent suivre quelqu'un jusqu'à son inscription.** L'onglet **Aperçu** de la
saison énumère chaque entrée d'invité qui ressemble à un membre de cette saison, avec la date et le
couloir, et en transfère une d'un clic. Tant que ce n'est pas fait, la présence ne compte pour
personne : ni dans le quota de son forfait, ni sur sa fiche de nageur.

La correspondance se fait sur ce qu'un entraîneur écrit réellement, c'est-à-dire le plus souvent un
prénom. Ainsi « Brielle » trouve Brielle Danvers, « Gwen » trouve Gwendolyn Marsh, « Odette B »
trouve Odette Brennan, et un nom écrit sans ses accents correspond quand même. Chaque proposition
indique sur quoi elle repose — *prénom seulement*, *prénom abrégé*, *orthographié différemment* — et
ce qui la rend plausible au-delà du nom : s'être inscrit après cette séance, ou avoir nagé d'autres
séances comme membre.

**Quand un prénom convient à plusieurs membres, tous sont proposés et aucun n'est choisi à votre
place.** Deux David dans la saison, c'est deux lignes et deux boutons : choisissez le bon, ou
appuyez sur **Aucune de celles-ci**. Cette réponse vaut pour toute l'entrée, si bien que la même
soirée ne reviendra pas demain sous le nom de l'autre David.

Peu importe que la personne se soit inscrite avant ou après la séance. Un entraîneur qui note un
membre par son prénom, c'est la même erreur à corriger qu'un nageur d'essai qui adhère plus tard.

## Avant que les nageurs se chronomètrent

**Terminez les présences avant de passer le chronomètre.** Les nageurs peuvent se chronométrer entre
eux pendant l'entraînement, mais un temps enregistré par un nageur ne marque personne présent —
prendre les présences revient à l'entraîneur. Un temps enregistré par un entraîneur, si : quand le
nageur n'était pas marqué présent, le formulaire du chronomètre propose un couloir et
l'enregistrement le marque présent dans ce couloir ; **Saisir des temps** fait de même.

L'ordre qui fonctionne est donc les présences d'abord, le chronométrage ensuite. Un nageur oublié
peut encore être ajouté après coup — les présences ne se ferment jamais — mais ses temps seront
restés rattachés à un entraînement qui disait qu'il n'était pas là. Voir *Chronométrer une nage* et
*Saisir des temps d'entraînement à la main*.

## Photographier l'entraînement

Le tableau est effacé par le groupe suivant, et il ne reste alors comme trace de ce qui a été nagé
que la mémoire de ceux qui étaient là. La page de l'entraînement comporte une section **Photos**
faite pour cela : prenez la photo avec le téléphone que vous avez déjà en main, déposez-la, et elle
reste attachée à la séance.

- Toute personne connectée peut voir les photos, mais personne d'autre : elles ne sont servies
  qu'après une vérification de la connexion, si bien que coller l'adresse d'une photo dans un
  navigateur non connecté n'affiche rien. Les entraîneurs, les membres de l'exécutif et les
  administrateurs peuvent en ajouter et en retirer, sans limite de temps — un tableau photographié
  le lendemain matin vaut tout autant.
- Le cadrage est libre plutôt que carré, parce qu'un tableau est large.
- Faites glisser les vignettes pour les réordonner si vous en prenez plusieurs.

## À quoi cela sert

Les présences alimentent le profil du nageur, si bien qu'un membre peut voir les entraînements
auxquels il a participé, et elles donnent au club le décompte dont il a besoin quand vient la
question « combien chaque nageur a-t-il réellement utilisé le bassin ». C'est le couloir qui en fait
plus qu'un décompte : il indique ce que le nageur travaillait ce soir-là, et c'est justement ce dont
personne ne se souvient trois semaines plus tard.

## S'il n'y a aucun couloir

Le panneau des présences dessine une colonne par couloir de l'entraînement, et rien d'autre que
**Sans couloir** lorsqu'il n'en a aucun. Les couloirs se règlent sur la plage horaire plutôt que sur
l'entraînement : les corriger corrige donc d'un coup tous les entraînements de cette plage.

1. Allez dans **Administration → Gestion des saisons → Saison courante**, puis **Assistant de
   modification**.
2. Rendez-vous à l'étape qui définit l'horaire hebdomadaire des entraînements.
3. Pour le jour et l'heure concernés, choisissez les couloirs que le club a réservés.
4. Enregistrez. La modification s'applique à tous les entraînements de la saison correspondant à ce
   jour, ce lieu et cette heure — y compris ceux déjà passés.

La liste des couloirs proposés provient du lieu lui-même : un bassin dont le nombre de couloirs n'est
pas renseigné n'offre donc rien à choisir. Cela se règle dans **Administration → Club → Lieux**.

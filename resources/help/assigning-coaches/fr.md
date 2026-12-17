# Affecter des entraîneurs aux entraînements

L'entraîneur affecté à chaque entraînement se note dans l'onglet **Entraînements** de la saison.
Cela vaut la peine d'être fait correctement pour deux raisons qui ne sautent pas aux yeux : c'est ce
qui détermine qui peut prendre les présences à un entraînement, et c'est à partir de là qu'est
calculé le coût d'entraînement projeté de la saison.

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

## Avant de commencer

L'entraîneur doit déjà figurer dans la section Entraîneurs de l'onglet **Rôles** de la saison. Le sélecteur de l'onglet
Entraînements ne propose que les entraîneurs rattachés à *cette* saison — un entraîneur ajouté à la
saison précédente n'est pas proposé pour celle-ci, et c'est voulu : une équipe d'entraîneurs est un
fait qui appartient à une saison, non à une personne.

Chaque entraîneur porte aussi le tarif convenu avec lui pour la saison. C'est ce montant que la
projection financière multiplie : un entraîneur sans tarif enregistré s'affecte très bien, mais
laisse la projection deviner.

## S'y rendre

1. **Administration → Gestion des saisons → Saison courante**.
2. Ouvrez l'onglet **Entraînements**.

![L'onglet Entraînements. Chaque ligne porte ses entraîneurs et un sélecteur pour en ajouter un.](figures/practices-tab.svg)

L'onglet liste tous les entraînements de la saison, par date, avec les entraîneurs affectés à
chacun. Un entraînement à venir sans personne d'affecté est signalé, de sorte que les trous se
voient sans avoir à lire chaque ligne.

## Affecter un entraînement

Sur la ligne de l'entraînement, choisissez un nom dans le sélecteur **+ Entraîneur**.
L'enregistrement est immédiat. Un entraînement peut compter plus d'un entraîneur : affectez le
second de la même façon, et les deux sont enregistrés.

Pour retirer un entraîneur d'un entraînement, utilisez la commande de retrait à côté de son nom.
Deux cas demandent une confirmation, et les deux avertissements méritent d'être lus :

- **Un entraînement passé.** Retirer un entraîneur de quelque chose qui a déjà eu lieu modifie le
  compte rendu de ce qui s'est passé : la question est donc posée.
- **Un entraînement pour lequel un paiement a déjà été émis.** Retirer l'entraîneur **n'annule pas**
  le paiement. L'argent est parti ; seule l'affectation disparaît. Si le paiement était erroné,
  traitez-le comme un paiement.

## Affecter tout un trimestre d'un coup

Affecter un entraîneur entraînement par entraînement sur une saison, c'est cent clics. Le panneau
**Affectation groupée d'entraîneurs**, en haut de l'onglet, le fait en un seul, de deux façons.

![Le panneau groupé : par jour et heure à gauche, par groupe d'entraînement à droite.](figures/bulk-panel.svg)

Les deux ne regardent que **vers l'avant** : les entraînements d'aujourd'hui et ceux à venir, sans ceux
qui sont annulés. Un entraîneur affecté à un entraînement passé doit être payé pour celui-ci : ces
affectations se font donc une à la fois, sur l'entraînement.

**Par jour et heure.** Choisissez un entraîneur et une plage — *mardi 18 h 00*, par exemple — puis
appuyez sur **Affecter à tous**. Tous les entraînements à venir ce jour-là et à cette heure de
début reçoivent l'entraîneur. C'est l'option à utiliser pour un engagement hebdomadaire régulier.

**Par groupe d'entraînement.** Choisissez un entraîneur et un groupe — *Compétitif*, *Apprendre à
nager* — puis appuyez sur **Affecter à tous**. Tous les entraînements à venir de ce groupe reçoivent
l'entraîneur, quel que soit le jour. À utiliser quand un entraîneur suit un groupe plutôt qu'une
plage horaire.

Les deux sont **cumulatifs et se relancent sans risque** : un entraîneur déjà affecté à un
entraînement est ignoré plutôt que compté deux fois, si bien qu'une seconde exécution après l'ajout
d'entraînements ne remplit que les nouveaux. La confirmation indique combien d'entraînements ont
réellement été modifiés.

Si l'option par groupe est grisée, c'est qu'aucun groupe d'entraînement n'existe encore. Le lien
**Gérer les groupes**, à côté, mène à l'endroit où on les crée, et le panneau comporte une zone
d'ajout rapide pour en créer un sans quitter la page.

## À quoi sert l'affectation

**Les présences.** Un entraîneur affecté à la saison peut prendre les présences à ses entraînements.
C'est la raison pratique de tenir les affectations à jour — un entraîneur qui remplace un collègue
doit figurer dans l'équipe de la saison pour pouvoir noter quoi que ce soit.

**Les livres de la saison.** L'onglet Finances projette le coût d'entraînement mois par mois à
partir de ces affectations : chaque entraînement au tarif convenu de l'entraîneur qui lui est
affecté. Un entraînement **sans personne** d'affecté n'est pas gratuit pour autant — il est compté
comme un entraîneur au tarif moyen des entraîneurs de la saison, parce qu'un entraînement qui a eu
lieu avait quelqu'un sur place. Cette estimation est signalée comme telle. Combler le trou remplace
une supposition par un chiffre.

Voir aussi *Gérer les revenus et les dépenses d'une saison* pour savoir comment cette projection
devient une dépense réelle.

# Gérer les revenus et les dépenses d'une saison

L'onglet **Finances** du gestionnaire de saison, ce sont les livres du club pour une saison. La
plupart de ce qui s'y trouve n'est pas saisi à la main : les adhésions, les achats en boutique, les
recettes de compétitions, les frais de traitement et les cotisations à la fédération y arrivent
d'eux-mêmes, à partir de ce que le reste de l'application sait déjà. Ce que vous saisissez, c'est
tout le reste — la facture du bassin, le chèque de l'entraîneur, la collecte de fonds, la subvention.

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

## S'y rendre

1. **Administration → Gestion des saisons → Saison courante**.
2. Ouvrez l'onglet **Finances**.

## Lire le sommaire

![L'onglet Finances et ses six chiffres de sommaire.](figures/finances-summary.svg)

Six chiffres s'alignent en haut de la page, et la distinction entre eux est tout l'intérêt de
l'écran.

- **Revenus réels** — l'argent que le club a effectivement reçu, déduction faite des remboursements.
- **Reçu à la banque** — le même montant, moins ce que le processeur de paiement a prélevé. C'est le
  chiffre qui correspond au relevé bancaire.
- **Revenus projetés** — les revenus réels, plus les adhésions actives non encore payées. Ce que vaut
  la saison si tout le monde paie.
- **Dépenses totales** — tout ce qui est enregistré, plus les frais de traitement.
- **Surplus réel** et **surplus projeté** — la différence, sur chacune des deux bases.

Le tableau sous les cartes retrace tout le chemin, ligne par ligne, entre ce qui a été facturé aux
membres et ce que le club a gardé. C'est le moyen le plus rapide de répondre à « pourquoi le montant
en banque est-il inférieur au montant des revenus ».

> Les frais de traitement sont comptés **une seule fois**, comme dépense — le surplus en tient déjà
> compte. Le cas du remboursement mérite d'être connu : rembourser un membre ne ramène généralement
> pas les frais de traitement, si bien que le club rend l'argent mais pas le coût de l'avoir perçu.

## Enregistrer un revenu ou une dépense

Sous le sommaire se trouvent deux registres, les revenus d'un côté et les dépenses de l'autre.
Chacun a un bouton **Ajouter**.

![Les deux registres. Les lignes grises sans crayon proviennent d'enregistrements tenus ailleurs.](figures/ledgers.svg)

1. Appuyez sur **Ajouter** dans le registre voulu.
2. Choisissez le **type** — les catégories de revenus et de dépenses configurées pour le club. C'est
   le type qui donne un sens aux totaux de fin d'année : choisissez le plus proche plutôt que de le
   laisser vide.
3. Saisissez la **date**, le **montant**, et une description qui aura encore du sens pour quelqu'un
   qui la lira l'an prochain. *« Chèque 214 »* n'en aura pas ; *« Location du bassin, novembre »* si.
4. Enregistrez. Vous revenez directement à l'onglet Finances.

Une dépense peut aussi indiquer **quels mois elle paie**. Ce n'est pas décoratif : un chèque
d'entraîneur couvrant octobre et novembre, marqué comme tel, retire ces deux mois de la projection
plus bas — c'est ainsi qu'un coût projeté devient un coût réel.

## Les lignes que l'on ne modifie pas ici

Certaines lignes des registres sont grisées et n'ont pas de commande de modification. Elles ne sont
pas enregistrées sur cette page : ce sont des totaux que l'application déduit d'enregistrements qui
vivent ailleurs, et la correction se fait toujours dans l'enregistrement d'origine, jamais ici.

| Ligne | D'où elle vient |
|---|---|
| Adhésions | Les inscriptions payées de la saison, déduction faite des remboursements |
| Boutique | Les achats reçus pendant la saison, le réapprovisionnement et ce qui est inscrit à la main dans les finances de la boutique |
| Compétitions | Les livres de chaque compétition comprise dans la saison |
| Fédération — nageurs / entraîneurs / club | Les inscriptions déposées auprès de la fédération |
| Frais de traitement | Ce que le processeur de paiement a facturé |

Si l'une d'elles semble fausse, corrigez ce qui se trouve derrière. Ajouter une ligne manuelle pour
compenser rend le total juste et les livres faux.

## La projection

Sous les registres figure une projection de ce que la saison coûtera encore, calculée mois par mois
plutôt que devinée :

- **Entraînement** — chaque entraînement du mois au tarif convenu avec l'entraîneur qui lui est
  affecté. Un entraînement sans personne d'affecté est compté comme un entraîneur au tarif moyen des
  entraîneurs de la saison, et la ligne indique quelle part du total est estimée. Voir *Affecter des
  entraîneurs aux entraînements*.
- **Location du bassin** — les heures réservées ce mois-là, au tarif horaire du lieu.
- **Fédération** — ce qui est dû pour les nageurs et les entraîneurs non encore inscrits. Voir
  *Suivre les inscriptions auprès de la fédération*.

**Rien de la projection n'est inscrit aux livres.** C'est ce que la saison devrait coûter, non ce
qu'elle a coûté. Enregistrez la dépense réelle avec les mois qu'elle couvre, et le mois couvert
disparaît de la projection — les deux ne peuvent donc jamais se compter deux fois.

Une ligne de projection qui semble fausse relève généralement de l'horaire plutôt que de l'argent :
un entraînement qui n'a pas eu lieu sans avoir été annulé, ou un lieu dont le tarif horaire n'est pas
renseigné.

## Clôturer les livres

**Clôturer les comptes de cette saison** verrouille la saison : ses paiements deviennent en lecture
seule et les registres n'acceptent plus de modification. À utiliser quand l'exercice est réglé et que
vous voulez que les chiffres restent tels quels.

L'opération est réversible — **Rouvrir** remet tout en état — et la clôture comme la réouverture sont
consignées : une saison qui a été rouverte le dit.

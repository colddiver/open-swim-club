# Rabais et remboursements

Deux façons de faire payer moins, et la différence entre elles n'est pas un détail :

- Un **rabais** réduit ce qu'un membre doit. Il change les frais.
- Un **remboursement** rend de l'argent que le club a déjà encaissé. Il déplace de l'argent.

Les deux se rejoignent quand un rabais est accordé à quelqu'un qui a déjà payé : les frais passent
sous ce qu'il a versé, et la différence doit lui revenir. Le site s'en aperçoit et le dit.

> **Qui peut le faire :** les dirigeants du club et les administrateurs. Mis à part un paiement manuel
> saisi par erreur (voir plus bas), seul un superutilisateur peut supprimer quoi que ce soit.

![Une adhésion : accorder un rabais, et le remboursement qu'il peut appeler.](figures/rebate-and-refund.svg)

## Les rabais

### Définir les types de rabais

Un rabais s'accorde par **type**, et non en saisie libre, pour que les chiffres de fin d'année
veuillent dire quelque chose. Les types se trouvent dans **Administration → Configuration des
adhésions → Types de rabais**, et chacun est soit un **montant fixe**, soit un **pourcentage** des
frais.

L'ensemble habituel : un deuxième nageur dans la famille, une arrivée en cours de saison, un rabais
pour les dirigeants du club. Ajoutez ce que le club accorde réellement plutôt que d'inventer des
possibilités.

### En accorder un

1. Ouvrez l'inscription du membre — **Gestionnaire de saison → Inscriptions**, puis le membre.
2. Dans **Accorder un rabais**, choisissez le type.
3. La ligne à côté montre le calcul avant de valider : *Rabais 40,00 $ — nouveau total 160,00 $*.
4. **Accorder le rabais et aviser le membre**.

Un rabais ne peut pas dépasser ce que les frais portent encore ; le formulaire refuse et indique le
plafond. Plusieurs rabais peuvent s'appliquer à une même adhésion, et ils se cumulent.

**Avant ou après le paiement, les deux fonctionnent, et se comportent différemment.**

- **Avant** — le montant dû baisse, tout simplement. Le membre paie le montant réduit à l'étape du
  paiement, et il n'y a rien d'autre à faire.
- **Après** — les frais passent sous ce qui a été payé, et la page affiche un avis de trop-perçu :
  « Un remboursement de 40,00 $ pourrait être requis — le membre a payé 200,00 $ alors que le total
  actuel est de 160,00 $. » Accorder le rabais **ne déplace pas** l'argent. Voir plus bas.

## Les remboursements

### Ce que rembourser ici fait réellement

**Cela renvoie vraiment l'argent sur la carte**, par l'intermédiaire du processeur de paiement,
lorsque le paiement est entré de cette façon. Ce n'est pas une écriture comptable : c'est une vraie
transaction, et supprimer quoi que ce soit ensuite ne l'annule pas.

Deux cas où cela n'est pas possible :

- **Un paiement encaissé hors du site** — comptant, chèque, virement Interac. Il n'y a rien à
  renverser chez le processeur.
- **Un paiement par carte plus ancien que ce que le processeur accepte de renverser.** La page le
  dit et donne le délai limite.

Dans les deux cas, le site propose plutôt de **consigner** un remboursement : vous renvoyez l'argent
vous-même, et l'enregistrement garde les livres justes. La confirmation précise explicitement que
cela ne déplace aucun argent par soi-même.

### En émettre un

1. Sur l'adhésion, repérez le paiement dans la liste. Seuls les paiements **réglés** comptent dans le
   solde et peuvent être remboursés ici.
2. Appuyez sur **Émettre un remboursement**. Vous pouvez rembourser tout un paiement ou une partie —
   **La totalité (x $)** remplit le montant pour vous.
3. Choisissez un **motif**. C'est obligatoire, et ce n'est pas de la bureaucratie : c'est ce qui
   regroupe les chiffres de fin d'année, et ce qui est transmis au processeur.
4. Confirmez. La confirmation dit clairement ce qui va se produire, et son texte diffère selon qu'un
   vrai mouvement d'argent aura lieu ou non.

Un paiement déjà partiellement remboursé indique combien est déjà parti, et n'offre que le reste.

**Le membre reçoit un courriel** pour chaque remboursement — par carte ou en main propre — avec le
montant, le motif et la façon dont l'argent lui revient, pourvu que le club ait activé l'avis
*Remboursement émis* dans les réglages des courriels.

La liste des paiements, avec ses boutons de remboursement et de suppression, se trouve à la fois sur
la page de l'adhésion et sur son écran **Modifier**.

## Supprimer un paiement saisi par erreur

Un remboursement et une suppression retirent tous deux un paiement du solde, mais ils ne sont pas
interchangeables :

- **Rembourser** lorsque le membre a réellement payé et récupère de l'argent. Le paiement et le
  remboursement restent tous deux au dossier, et le membre en est avisé.
- **Supprimer** uniquement un paiement **saisi manuellement par erreur** — de l'argent jamais reçu, un
  chèque saisi deux fois, un paiement inscrit au mauvais membre. Il disparaît de la liste des
  paiements comme s'il n'avait jamais été saisi, et **le membre n'en est pas avisé** : rien n'est
  arrivé à son argent.

Le bouton **Supprimer** n'apparaît qu'à côté des paiements manuels, et il est refusé — la raison
s'affiche à côté du bouton — pour :

- **Un paiement par carte.** Le processeur de paiement en conserve la trace ; rendez-le par un
  remboursement.
- **Un paiement remboursé, en partie ou en totalité.** Le remboursement y est rattaché ; le supprimer
  laisserait un remboursement sans objet et un solde qui ne concorde plus.
- **Un paiement qui couvre aussi autre chose**, comme une commande de la boutique, puisque le
  supprimer retirerait aussi cet argent de l'autre dossier.

Après une suppression, le statut *payé* de l'adhésion est recalculé : un membre dont le seul paiement
était celui saisi par erreur apparaît de nouveau comme devant le montant. La suppression figure dans
l'**Historique des modifications**. Si le paiement était réel mais du mauvais montant, supprimez-le et
saisissez le bon.

### Les motifs de remboursement

**Administration → Configuration des adhésions → Motifs de remboursement.** Chacun porte la
formulation du club et une correspondance vers l'un des trois motifs que le processeur accepte —
*demandé par le client*, *doublon*, *frauduleux*. La plupart sont « demandé par le client ».

Certains motifs sont **intégrés** : d'autres parties de l'application les recherchent par leur code,
si bien que le code ne peut pas changer et qu'ils ne peuvent pas être supprimés. Leur formulation et
leur correspondance restent modifiables.

## L'ordre dans lequel procéder

Pour un membre qui a payé en entier et à qui l'on doit de l'argent — un rabais familial accordé
tardivement, un retrait en cours de saison :

1. **Accordez le rabais** pour que les frais soient justes. Les livres doivent dire ce que le membre
   doit.
2. **Lisez l'avis de trop-perçu** pour obtenir le montant. Ne le calculez pas vous-même.
3. **Émettez le remboursement** de ce montant, avec un motif.

Faire l'inverse — rembourser d'abord — laisse une adhésion dont les frais affichent encore le montant
plein et dont les paiements ne s'y accordent pas : cela se lit comme un membre non payé pour le reste
de la saison.

## L'effet sur les livres de la saison

Les deux apparaissent dans l'onglet **Finances** sans autre saisie :

- Les revenus d'adhésion sont **nets des remboursements** — la carte *Revenus réels* les a déjà
  déduits.
- Un rabais réduit les frais, donc ce que la saison attend : cela se voit dans *Revenus projetés*.

Une chose mérite d'être sue, car elle surprend : **un remboursement ne ramène généralement pas les
frais de traitement**. Le club rend l'argent du membre, mais pas le coût de l'avoir perçu. Le tableau
de l'onglet Finances, qui va de « facturé » à « reçu à la banque », le montre — et c'est pourquoi un
paiement entièrement remboursé peut tout de même laisser le club légèrement perdant.

## Quand la saison est clôturée

Si les comptes de la saison ont été clôturés, les paiements, les remboursements et les suppressions
sont en lecture seule et les boutons disparaissent. Un administrateur peut rouvrir la saison depuis son onglet
Finances ; la réouverture est consignée. Voir *Gérer les revenus et les dépenses d'une saison*.

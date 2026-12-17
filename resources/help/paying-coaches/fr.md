# Payer les entraîneurs

Les entraîneurs sont payés à l'entraînement. Le club doit pour un entraînement dès qu'il a été
encadré — ce qui est payable est donc une question à réponse précise, et cet écran la calcule au
lieu de vous la poser.

*Administration → Finances → Paiements au personnel.*

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

## Ce qui compte comme payable

![Trois conditions, et celle qu'on oubliait.](figures/payable-practices.svg)

Un entraînement est payable quand les trois conditions sont réunies :

- **Il a eu lieu.** Une saison est engendrée des mois à l'avance : un entraîneur affecté aux mardis
  a des entraînements aux livres jusqu'en juin. Personne n'est dû pour un travail non encore fait.
- **Il s'est tenu.** Un entraînement annulé n'a jamais été encadré.
- **Il n'a pas été payé.**

La première condition est celle qu'il vaut la peine de connaître. Comptés sans elle, un entraîneur à
qui l'on ne doit rien et un entraîneur ayant trente entraînements à venir affichent tous deux
« trente entraînements, aucun payé » — d'où le fait que les écrans calculent le nombre à payer et
montrent celui-là, et que **Payer** ne soit disponible que lorsque quelque chose est réellement dû.

Choisissez une saison : l'écran liste chaque entraîneur avec ce qui lui est dû.

**Le même bouton Payer se trouve sur l'onglet Rôles de la saison** — *Administration → Gestion
des saisons → Saison courante → Rôles*, dans la section Entraîneurs — à côté de chaque entraîneur, puisque c'est là que
vous êtes déjà quand vous remarquez que quelqu'un n'a pas été payé. Les deux chemins ouvrent le même
écran de paiement.

Les deux endroits affichent le nombre d'entraînements à payer à côté du bouton : un Payer désactivé
s'explique donc de lui-même — ou bien rien n'a encore été encadré, ou bien rien n'est dû. Cette
section indique aussi la date du dernier paiement, ce qui vous dit si un entraînement impayé
date de cette semaine ou attend depuis l'automne.

## L'écran de paiement

Appuyez sur **Payer** pour un entraîneur et vous obtenez tout ce qu'il faut à un paiement, au même
endroit.

**Quels entraînements.** Groupés par mois, parce que les entraîneurs sont bien plus souvent payés au
mois qu'à l'entraînement. Tout sélectionner, tout désélectionner, ou cocher un mois entier. Leur
taux et le total courant s'affichent au fur et à mesure.

**Type de dépense**, pour que le paiement se range au bon endroit dans les livres de la saison, et
des **notes** facultatives.

## Les deux façons de payer, et la différence

![Un bouton déplace l'argent. L'autre l'inscrit.](figures/pay-or-record.svg)

C'est la distinction autour de laquelle l'écran est construit, et elle est écrite sur le bouton
lui-même.

**Envoyer maintenant par le fournisseur de paiement.** Le bouton indique **Payer X $** et il le fait
vraiment : l'argent part vers le compte bancaire de l'entraîneur et ne peut pas être annulé d'ici.
Il faut que l'entraîneur soit d'abord configuré auprès du fournisseur.

**Enregistrer un paiement que vous faites vous-même** — virement électronique, chèque ou comptant.
Le bouton indique **Enregistrer un paiement de X $** et ne déplace rien. C'est vous qui envoyez le
virement ou rédigez le chèque ; ceci note que vous l'avez fait, marque ces entraînements comme payés
et porte la dépense aux livres de la saison.

Dans les deux cas, les entraînements sont marqués payés et les livres sont mis à jour. La seule
différence est de savoir si c'est ce site qui a déplacé l'argent.

**Si le fournisseur ne répond pas**, personne ne sait encore si l'argent est parti. Le paiement reste
*en attente* et ses entraînements comptent comme payés, pour que personne ne les paie une deuxième
fois. Ouvrez-le quelques minutes plus tard, dans les versements au personnel, et appuyez sur
**Terminer ce paiement** : si l'argent est parti, c'est consigné ; sinon, il est envoyé à ce moment. Il
ne peut pas être envoyé deux fois.

## Configurer un entraîneur pour le paiement direct

Nécessaire seulement si le club veut payer ses entraîneurs directement depuis le site.

1. Sur l'écran de paiement de l'entraîneur, appuyez sur **Inviter … à configurer cela**. Le site lui
   envoie un lien par courriel.
2. L'entraîneur l'ouvre, se connecte et appuie sur **Configurer avec Stripe**. Le site lui redemande
   son mot de passe, car c'est ici que se décide où va son argent.
3. Il saisit lui-même ses coordonnées bancaires et fiscales auprès du fournisseur. **Le club ne les
   voit jamais**, et personne d'autre ne peut les saisir à sa place.
4. Tant qu'il n'a pas terminé, le club le paie par tout autre moyen. Rien n'est bloqué.

L'écran indique ce que cela coûte au club avant que vous ne commenciez, la date de la dernière
invitation, et si l'entraîneur a commencé. **Renvoyer l'invitation** envoie un autre courriel. Le même
lien ramène aussi là où il s'est arrêté l'entraîneur qui n'a pas terminé.

Si le site dit que le courriel est désactivé, activez *Paiement des entraîneurs — invitation à le
configurer* sous *Administration → Courriels → Déclencheurs*, ou donnez à l'entraîneur l'adresse affichée.

Si le fournisseur de paiement n'est pas configuré pour le site, cela ne peut pas être mis en place
et l'écran le dit. Les chèques et les virements fonctionnent toujours.

## Ensuite

Un paiement enregistré est un paiement comme un autre et paraît sous *Administration → Finances →
Tous les paiements*, de type `staff`, avec l'entraîneur comme bénéficiaire. Il compte comme une
dépense dans la saison à laquelle il appartient.

Voyez aussi *Affecter des entraîneurs aux entraînements* et *Gérer les revenus et les dépenses d'une
saison*.

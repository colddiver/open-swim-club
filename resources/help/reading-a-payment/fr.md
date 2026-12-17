# Les paiements : la trace de chaque dollar

Tout ce que le club encaisse ou rend est un paiement. Une adhésion payée par carte, un chèque remis
au bord de la piscine, un remboursement, une rétrofacturation imposée par la banque — tous sont des
lignes au même endroit, et les livres de la saison se construisent en les additionnant.

*Administration → Finances → Tous les paiements.*

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

La plupart du temps, vous ne venez jamais ici. L'argent arrive par l'inscription ou la boutique et
s'enregistre tout seul. Vous venez ici quand il faut répondre à une question sur un paiement précis
— combien nous a-t-il coûté, a-t-il été remboursé, pourquoi ce membre dit-il avoir payé.

## Ce que contient un paiement

![Un paiement, et ce que signifie chaque chiffre.](figures/payment-anatomy.svg)

**Montant** : ce qui a changé de mains. **Frais de traitement** : la part du processeur de cartes,
qui n'est connue que du processeur et n'arrive qu'une seconde ou deux après le paiement lui-même.
**Net reçu** : la différence — ce qui a réellement atteint la banque.

**Type** : le mode de paiement — comptant, chèque, virement électronique, carte, PayPal, ou `staff`
pour l'argent qui va dans l'autre sens, vers un entraîneur. **Référence du fournisseur** :
l'identifiant que le processeur donne à la transaction, celui que vous citez quand vous lui
téléphonez.

**Traité par** : la personne qui a enregistré le paiement, pour tout ce qui est saisi à la main.

## Les remboursements sur un paiement

La page d'un paiement liste chaque remboursement porté contre lui, ce qui reste **remboursable**, et
— dans son propre bloc rouge — tout ce qui a été **rétrofacturé**.

Ces deux dernières notions sont différentes et la page les tient délibérément à part. Un
remboursement, c'est le club qui décide de rendre l'argent. Une rétrofacturation, c'est la banque du
titulaire de la carte qui le reprend, que le club soit d'accord ou non, et elle coûte plus cher que
le paiement lui-même parce que le processeur ajoute des frais de litige.

## Quand le processeur sait une chose que les livres ignorent

C'est le point qui mérite le plus d'être compris ici, parce que l'erreur est silencieuse.

![Les deux côtés, et les boutons qui les réconcilient.](figures/provider-vs-books.svg)

De l'argent peut bouger chez le processeur sans que rien ici n'en soit informé. Un remboursement
émis depuis le tableau de bord du processeur, des frais qui se règlent après le paiement, un
remboursement que la banque rejette plus tard — chacun parvient aux livres par les notifications du
processeur, ou pas du tout.

Deux commandes comblent l'écart en demandant plutôt qu'en attendant :

**Enregistrer un remboursement fait ailleurs**, sur la page du paiement. Elle demande au processeur
ce qu'il détient réellement pour cette transaction et n'écrit que la différence. Utilisez-la sur un
paiement que personne n'a remboursé : elle le dit et ne change rien ; appuyez deux fois et le second
appui ne fait rien. Servez-vous-en quand un remboursement a été émis hors de ce site — y compris un
que ce site a tenté et pour lequel on lui a répondu que c'était déjà fait.

**Réconcilier les frais**, sur la liste des paiements. Elle demande au processeur ce que chaque
paiement a coûté et l'enregistre. L'ouvrir indique ce qui changerait sans rien écrire ; l'appliquer
demande un appui délibéré, car cela fait un appel par paiement et peut effacer des frais qu'elle ne
peut pas confirmer.

Ni l'une ni l'autre n'invente quoi que ce soit. Toutes deux interrogent le processeur et notent sa
réponse.

## Pour que cela reste automatique

Si ces boutons sont d'ordinaire inutiles, c'est que le processeur avertit ce site au fur et à
mesure. Cette liaison doit être configurée, et quand elle ne l'est pas, la panne est silencieuse :
l'argent bouge et les livres n'en entendent jamais parler.

Elle sert aussi à conclure les achats. Une personne qui paie puis ferme la page avant de revenir ici
reçoit quand même ce qu'elle a payé, parce que le processeur l'annonce un instant plus tard. Sans
cette liaison, sa carte est débitée et rien n'est confirmé.

*Administration → Site → Paramètres du site* comporte une carte **Vérification du webhook** qui
teste la liaison auprès du processeur et propose de la réparer. Si le panneau d'administration
affiche un avertissement sur les notifications de paiement, c'est là que cela se règle. Un club dont
les notifications n'ont jamais inclus les remboursements aura des remboursements absents de ses
livres depuis aussi longtemps — les deux commandes ci-dessus servent à rattraper le retard.

## Enregistrer un paiement à la main

**Nouveau paiement** existe pour l'argent arrivé entièrement hors du site. En pratique, mieux vaut
enregistrer un paiement depuis ce qu'il paie — la page de l'adhésion, la commande de la boutique —
parce que cela rattache l'argent à ce qu'il a acheté. Un paiement enregistré ici sans rien y
rattacher est un revenu que la saison ne peut pas attribuer.

## Supprimer

À éviter, sauf pour retirer une saisie erronée faite à l'instant. Un paiement est la trace de
quelque chose qui a eu lieu ; s'il faut l'annuler, annulez-le par un remboursement, pour que les deux
faits subsistent.

Voyez aussi *Rabais et remboursements* et *Gérer les revenus et les dépenses d'une saison*.

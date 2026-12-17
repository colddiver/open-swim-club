# Gérer la boutique

La boutique vend l'équipement du club — maillots, bonnets, chandails. Ce qui en fait un peu plus
qu'un magasin, c'est qu'on peut y acheter à trois endroits différents, et que les trois aboutissent
à la même file d'attente.

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

## D'où viennent les commandes

- **La vitrine**, où un membre parcourt les articles et achète.
- **L'inscription à la saison**, où des articles sont offerts avec le forfait d'adhésion.
- **L'inscription à une compétition**, où un chandail est offert avec l'inscription.

Quel que soit le point de départ, la commande arrive dans le gestionnaire de la boutique comme une
commande à remettre. L'acheteur n'a pas forcément de compte — un nageur peut s'inscrire à une
compétition sans en avoir un — de sorte qu'une commande n'est pas toujours rattachée à un membre.

Chaque commande appartient à une saison, puisque les revenus sont déclarés par saison. Un achat fait
en dehors de toute inscription est attribué à la saison courante ; si le club n'a pas de saison
courante, la vitrine est fermée plutôt que d'encaisser une somme impossible à comptabiliser.

## Stock, réservé et disponible

C'est la partie qu'il vaut la peine de comprendre avant tout le reste, parce qu'elle explique des
chiffres qui autrement semblent faux.

![Le stock moins le réservé est ce que la boutique peut vendre.](figures/stock-model.svg)

**En stock**, c'est ce qui se trouve physiquement dans l'armoire. **Réservé**, c'est ce qui a été
acheté mais pas encore remis. **Disponible**, c'est le stock moins le réservé, et c'est ce que la
boutique laisse acheter.

Le stock bouge quand la marchandise est remise — non quand elle est payée. Une personne qui commande
un bonnet le lundi et le récupère le jeudi laisse le compte inchangé jusqu'au jeudi, où il diminue
d'une unité. Entre les deux, le bonnet est en stock et réservé : personne d'autre ne peut l'acheter.

C'est pourquoi un compte peut sembler intact après une semaine chargée en commandes : rien n'a encore
été récupéré.

Pendant qu'une personne paie par carte, ce qu'elle paie lui est gardé 15 minutes, pour que deux
personnes ne puissent pas payer toutes deux le dernier article. La boutique peut donc indiquer qu'un
article est épuisé alors que cet écran en compte encore un de disponible. Si la personne ne paie pas,
il est remis en vente.

## Remettre les commandes

*Administration → Boutique → Gestionnaire de la boutique.* **Commandes actives** est la file
d'attente.

![Le gestionnaire : commandes actives, commandes groupées, et ce qui attend.](figures/store-manager.svg)

Les commandes ordinaires indiquent l'acheteur, la saison, ce qui a été acheté et si c'est payé. Le
paiement est déduit plutôt que supposé : de l'argent enregistré sur la commande, ou l'adhésion avec
laquelle elle a été achetée (« payé avec l'inscription »), ou, à défaut, le statut de la commande.

Appuyez sur **Remettre** quand le membre a la marchandise en main. Le stock bouge et l'acheteur reçoit
un courriel. **Annuler** fait l'inverse et lui écrit aussi ; si la commande a été payée par carte,
l'annulation propose le remboursement.

La marchandise ne revient en stock qu'une fois. Si une commande est remboursée en deux parties, ou
remboursée puis annulée, elle n'est recomptée que la première fois.

## Les commandes groupées

Une commande groupée est un achat en bloc avec une date limite — la commande de maillots de
septembre, un chandail de compétition. Les membres y ajoutent leurs tailles jusqu'à la date limite,
puis le club passe une seule commande au fournisseur.

La ligne de chaque membre se remet individuellement au fil de la distribution, de sorte qu'une
commande groupée se vide graduellement plutôt que d'un coup. Seules les lignes payées comptent dans
ce que le club commande. Marquer une ligne comme récupérée la sort du stock ; retirer la marque l'y
remet.

Depuis une commande groupée, vous pouvez lever la commande d'achat du club, préremplie avec les
quantités payées. C'est le lien entre ce que les membres ont demandé et ce que le club achète.

## Réapprovisionnement

*Administration → Boutique → Réapprovisionnement.* Les commandes d'achat aux fournisseurs. En
recevoir une ajoute au stock.

Une commande d'achat levée depuis une commande groupée lui reste liée, de sorte que la question « à
quoi servait cette boîte de maillots ? » a encore une réponse des mois plus tard.

## L'argent

*Administration → Boutique → Finances de la boutique.* Ce que la boutique a encaissé et ce qu'a
coûté le réapprovisionnement, pour la saison. Les chiffres sont ceux de l'onglet Finances de la saison.

Les revenus de la boutique paraissent aussi dans l'onglet Finances de la saison, car une commande est
un revenu de saison comme un autre. Ils y sont comptés à partir du registre — l'argent reçu moins
l'argent remboursé — de sorte qu'une commande remboursée est déjà prise en compte et n'est pas
soustraite deux fois.

## Produits et déclinaisons

*Administration → Boutique → Produits.* Un produit est la chose (« bonnet du club ») ; une
déclinaison est la version que quelqu'un achète réellement (« bonnet du club, marine, adulte »). Le
stock se tient par déclinaison, puisque c'est à ce niveau que l'armoire se vide.

Retirer un produit le masque de la vitrine sans le supprimer, pour que les commandes passées gardent
un sens.

<!-- requires: ai:drafting -->
Si votre club a connecté un modèle pour la rédaction (voir [Assistance par IA](/help/ai-assistance)),
le formulaire du produit a une boîte **Rédiger avec l'IA** au-dessus de la description. Écrivez
quelques mots — *maillot technique de compétition, ajusté, taille petit* — et **Rédiger le
brouillon** remplit la description dans toutes les langues. Pour un produit déjà enregistré, elle
connaît aussi son nom, et les tailles et couleurs de ses déclinaisons, pour pouvoir les énumérer ;
elle n'envoie jamais les prix, le stock ni les commandes. La description est remplie, pas
enregistrée, avant d'appuyer sur Enregistrer.
<!-- /requires -->

Chaque photo peut porter un **texte alternatif** : sous les photos d'un produit ou d'une
déclinaison, **Texte alternatif** les énumère, cochées là où il est écrit, et ouvre la page d'une
photo. La vitrine le lit à un membre qui ne peut pas voir la photo ; sans texte, c'est le nom du
produit qui est lu.

<!-- requires: ai:drafting -->
Avec un modèle pour la rédaction qui lit les images (voir [Assistance par IA](/help/ai-assistance)),
cette page a une boîte **Rédiger avec l'IA** qui décrit la photo enregistrée dans toutes les
langues — sa couleur, son logo, la façon dont l'article est présenté. Seule la photo est envoyée.
Comparez-le à la photo, puis appuyez sur Enregistrer.
<!-- /requires -->

Voyez aussi *Gérer les revenus et les dépenses d'une saison*.

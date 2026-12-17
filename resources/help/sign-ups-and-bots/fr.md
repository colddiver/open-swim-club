# Inscriptions, robots et boutons de rappel

*Administration → Gestion des utilisateurs → Utilisateurs, le Gestionnaire de saison et le tableau de
bord de l'administration.*

> **À qui s'adresse cette page :** aux dirigeants du club et aux administrateurs — à quiconque
> s'occupe des deux cartes sur les personnes qui ont commencé à s'inscrire sans aller au bout.
> Supprimer un compte exige un superutilisateur.

## La plupart des inconnus ne sont pas des personnes

N'importe qui peut ouvrir la page d'inscription, et en 2026 ce qui l'ouvre est surtout du logiciel.
Les robots remplissent tous les formulaires qu'ils trouvent : pour essayer des mots de passe volés,
pour glisser un message dans le courriel que le site renvoie, pour se fabriquer un compte qui aura
l'air ancien et digne de confiance plus tard, ou simplement parce qu'ils ont été écrits pour
s'inscrire partout. Le site d'un petit club en reçoit quelques-uns par semaine. Aucun réglage ne
les arrête sans arrêter aussi de vrais membres.

Le site en écarte la plupart sans le leur dire : un champ caché que seul un logiciel remplit, un
formulaire envoyé plus vite que quiconque ne pourrait le taper, trop de tentatives depuis une même
connexion, et un court calcul que le navigateur du visiteur fait tout seul pendant que le formulaire
se remplit. Une personne n'en voit rien, mais JavaScript doit être activé pour créer un compte. Ceux
qui passent sont pilotés par quelque chose qui se comporte comme un vrai navigateur,
et ils aboutissent sur les deux cartes — *inscrits qui ne peuvent pas se connecter*, et *ont
commencé à s'inscrire sans terminer*.

**Confirmer l'adresse ne prouve pas qu'il s'agit d'une personne.** Certains robots contrôlent la
boîte qu'ils saisissent et la confirment ; la seconde carte peut donc s'en remplir tout autant que
la première.

Depuis décembre 2026, deux autres portes sont fermées :

- **Le nom d'utilisateur ne peut plus porter de message.** Des robots s'inscrivaient avec une
  publicité comme nom d'utilisateur et l'adresse d'un inconnu comme courriel, pour que le courriel
  de confirmation livre la publicité depuis le serveur du club. Un nom d'utilisateur compte
  maintenant de 3 à 30 lettres et chiffres (points, traits d'union et traits de soulignement
  permis, sans espaces), et aucun courriel envoyé à une adresse non confirmée ne le répète.
- **Le lien du courriel de confirmation ne confirme plus à lui seul.** Il ouvre une page avec un
  bouton *Confirmer mon adresse*. Les filtres de courriel des écoles et des entreprises ouvrent
  chaque lien d'un message dès son arrivée, ce qui confirmait toute adresse de travail saisie par
  un robot. Un filtre ouvre la page ; il n'appuie pas sur le bouton. Une vraie personne fait un clic
  de plus.

## À quoi ressemble un robot

Aucun indice ne suffit seul. Plusieurs ensemble, chez quelqu'un dont personne au club n'a entendu
parler, oui.

| Indice | Exemple (inventé) | Ce qui le trahit |
| --- | --- | --- |
| Des points semés dans une adresse Gmail | `e.xa.mp.le.us.er@gmail.com` | Gmail ignore les points : c'est la même boîte que `exampleuser`. C'est ainsi qu'une adresse se fait passer pour plusieurs. |
| La même adresse avec des étiquettes `+` différentes | `nom+q4@…`, `nom+zz@…` | Chaque étiquette est une nouvelle inscription pour nous et la même boîte pour eux. |
| Un nom d'utilisateur fait d'un prénom collé à du charabia | `DavidQuorvel`, `AnnaTox` | Généré, pas choisi. Les gens prennent leur nom ou un surnom. |
| Un domaine inconnu ou jetable | `…@mailbox-temp.online` | Des adresses qui durent un jour. |
| Un filet régulier, à toute heure | une tous les deux ou trois jours, à 3 h du matin | Une famille s'inscrit d'un coup avant la saison, pas toute l'année. |

De vraies personnes utilisent aussi des adresses à points et s'inscrivent la nuit. Ce qui tranche,
c'est que quelqu'un les reconnaisse : un parent qui a téléphoné, un nageur dont un entraîneur a
parlé, un nom sur la liste de la saison dernière.

## L'adresse est peut-être celle de quelqu'un d'autre

C'est ce qui compte pour les boutons. Un robot saisit une adresse, et cette adresse est souvent
celle d'une vraie personne — quelqu'un qui n'a jamais entendu parler du club et ne s'est jamais
inscrit.

Chaque *Renvoyer le courriel* et chaque *Relancer* vers cette adresse dépose dans la boîte d'un
inconnu un courriel du club qu'il n'a pas demandé. Il le signale comme indésirable. À force, les
grands fournisseurs de messagerie classent **tout** le courrier du club comme indésirable — les
confirmations d'inscription de la saison, les reçus et les infolettres destinés aux membres qui, eux,
les attendent.

## Utiliser les boutons

**Renvoyer le courriel** — sur *inscrits qui ne peuvent pas se connecter*. Pour quelqu'un que vous
reconnaissez et qui vous dit n'avoir rien reçu. Une fois suffit : si un deuxième lien n'arrive pas
non plus, sa messagerie filtre la nôtre ; qu'il regarde dans ses indésirables, ou appelez-le. Si
vous le connaissez, activer **Peut se connecter** depuis sa fiche le fait entrer tout de suite, sans
aucun courriel.

**Envoyer un rappel / Relancer** — sur *ont commencé à s'inscrire sans terminer*. Même règle :
relancez quelqu'un que vous reconnaissez. Chaque personne peut être relancée **deux fois** ; ensuite,
la carte indique *Relancé deux fois* et le bouton disparaît. L'étape suivante est un coup de fil ou
un mot à la piscine, pas un troisième courriel.

**Pour un inconnu, ne faites rien.** Il quitte la carte de lui-même au bout de 30 jours. Un
superutilisateur peut le retirer plus tôt avec **Supprimer**, qui montre d'abord ce que contient le
compte — pour ceux-là, rien.

**N'activez jamais Peut se connecter pour quelqu'un que vous ne connaissez pas.** Ce serait offrir à
un robot un compte qui fonctionne sur le site du club.

## Faire le ménage d'un coup

Un superutilisateur peut supprimer les anciens ensemble : **Supprimer les inscriptions
abandonnées**, au-dessus de la liste des utilisateurs, dans *Gestion des utilisateurs* sous
**Inscriptions abandonnées**, et sur le tableau de bord quand il y en a. La page liste toutes les personnes inscrites
depuis au moins 30 jours (changez le nombre pour remonter plus loin ; une semaine au minimum, la
durée de validité d'un lien de confirmation), dans les deux groupes des cartes :

- **N'ont jamais confirmé leur adresse** — cochés d'emblée. Personne ne s'est jamais connecté à
  ces comptes.
- **Ont confirmé leur adresse, sans jamais terminer leur profil** — laissés décochés, car une vraie
  personne peut s'y trouver. Parcourez la liste et cochez les inconnus, ou utilisez **Tout
  sélectionner** et décochez les personnes que vous reconnaissez.

Un compte qui a commencé une inscription de saison et l'a abandonnée avant de payer perd cette
inscription inachevée avec lui ; rien ne reste derrière sans propriétaire. Un compte qui détient
quoi que ce soit d'autre — un paiement, une commande, une inscription à une compétition, une
inscription préparée pour lui par le club — est listé sans case à cocher, avec ce qu'il détient ;
s'il s'agit vraiment d'un inconnu, supprimez-le depuis sa propre fiche, qui montre ce que cela
coûte. Les administrateurs et les superutilisateurs n'y figurent jamais.

La suppression est définitive, et chacune apparaît dans l'**Historique des modifications**. Vider
l'arriéré une fois, c'est ce qui rend les cartes utiles ensuite : tout ce qui arrive est nouveau, et
vous voyez si les protections décrites plus haut tiennent les robots à l'écart.

## Ce qui se fait tout seul

- **Les deux cartes remontent sur 30 jours.** Les comptes plus anciens restent dans la liste des
  utilisateurs ; ce n'est plus une nouvelle, et presque aucun n'est une personne.
- **Les comptes jamais confirmés peuvent être purgés.** La personne qui gère le serveur peut
  supprimer ceux de plus de 30 jours avec `bin/cake prune_registrations --delete` (sans `--delete`,
  la commande se contente de les lister). Elle ne touche jamais un compte qui a été activé ou qui
  s'est connecté une seule fois ; un ancien membre désactivé ne risque donc rien.
- **Les comptes confirmés puis abandonnés ne sont jamais supprimés automatiquement.** Une vraie
  personne peut s'y trouver — c'est déjà arrivé. Un superutilisateur les supprime à la main, une fois
  sûr de son fait, un par un ou avec **Supprimer les inscriptions abandonnées**.

Voir aussi *Les comptes et qui peut faire quoi*.

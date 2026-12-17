# Importer des temps depuis un service de natation

Les résultats d'un nageur maître sont éparpillés entre les compétitions qu'il a nagées, dont la
plupart ne concernent en rien ce club. Un service de natation publie ces résultats, et ce site peut
en rapatrier les temps d'un nageur.

*Administration → Gestion des compétitions → Services de temps.*

> **Qui peut le faire :** les dirigeants du club et les administrateurs — mais la récupération est
> faite par les membres eux-mêmes.

## Qui fait quoi

![Le membre relie son compte et récupère ; un administrateur révise avant toute écriture.](figures/import-flow.svg)

**Le membre** relie son compte à son nom sur le service, puis appuie sur **Récupérer les temps**. Il
peut le faire lui-même, depuis son profil, sans rien demander à personne.

**Un administrateur** révise ce qui est revenu avant que quoi que ce soit ne soit écrit. Cette
révision est la raison d'être du dispositif : les noms et les dates de compétition d'un service
correspondent rarement exactement à ceux du club, et un nageur qui importerait directement créerait
discrètement des compétitions en double.

Les temps d'une compétition que le club possède déjà sous le numéro du service sont écrits tout de
suite, puisqu'il n'y a rien à décider. Tout le reste attend que quelqu'un l'approuve.

## Relier un nageur

Le membre cherche son propre nom dans le service et se choisit lui-même. Les nageurs maîtres changent
de club et voient leur nom orthographié différemment au fil des ans : plusieurs correspondances sont
donc normales, et le membre est la seule personne qui sache de façon fiable laquelle est la sienne.

Une identité appartient à un seul compte. Si quelqu'un d'autre l'a déjà reliée, le site le dit et ne
change rien; retirez-la d'abord de l'autre compte.

La liste **Nageurs reliés** montre ici qui est relié à quoi. Retirer un lien supprime aussi les temps
qu'il a apportés, ce qui est la bonne chose à faire quand quelqu'un s'est relié à la mauvaise
personne. Les temps saisis à la main ou apportés par un autre lien restent. Ceux importés
avant que le site ne note de quel lien vient un temps (décembre 2026) restent aussi : il ne peut pas
dire à qui ils sont.

## Réviser un import

Une session d'import arrive **En attente de révision** et contient un ensemble de compétitions,
chacune avec les temps qui s'y trouvent. Pour chaque compétition, vous faites l'un ou l'autre :

- **Accepter la correspondance.** Lorsque le site a pu rapprocher la compétition entrante d'une que
  le club possède déjà, il le signale, et vous confirmez que c'est juste.
- **Créer une nouvelle compétition.** Pour une compétition que le club n'a pas — en général une
  tenue ailleurs et nagée par un membre.

Approuvez ensuite la session, et les temps sont écrits.

Le rapprochement se fait sur l'identifiant de la compétition quand le service en fournit un, sinon
sur le jour, la longueur du bassin et le nom, dans l'une ou l'autre langue. Quand deux compétitions
conviendraient, aucune n'est proposée. Une correspondance sur le nom n'est jamais tenue pour acquise,
d'où le fait qu'elle soit proposée à la confirmation plutôt qu'appliquée.

Une compétition peut avoir plusieurs numéros dans le service, quand il présente chaque journée comme
une compétition distincte. Reliez-les tous sur la page **Importer les résultats** de la compétition,
et les résultats de chacun sont lus.

Une session peut être rejetée d'emblée, et rien n'est écrit.

## Pourquoi réviser

L'autre possibilité était de laisser les membres écrire directement dans les registres de
compétitions du club, et ce que cela produit n'est pas un temps erroné mais une compétition en
double — la même épreuve existant deux fois sous des noms légèrement différents, avec les résultats
répartis entre les deux et les records du club calculés à partir de la moitié des données.

L'étape de révision coûte quelques minutes par saison et c'est la seule chose qui sépare les
résultats du club de cette situation.

## La désactiver

La possibilité même pour les membres de se relier et de récupérer tient à un seul réglage —
*Administration → Site → Paramètres du site*, sous **Temps de natation**. Un club sans service digne
d'être importé devrait le laisser désactivé, et les écrans disparaissent.

Voyez aussi *Diriger une compétition*.

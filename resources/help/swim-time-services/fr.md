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

Rien de ce qu'un membre récupère n'atteint les registres du club avant approbation.

## Relier un nageur

Le membre cherche son propre nom dans le service et se choisit lui-même. Les nageurs maîtres changent
de club et voient leur nom orthographié différemment au fil des ans : plusieurs correspondances sont
donc normales, et le membre est la seule personne qui sache de façon fiable laquelle est la sienne.

La liste **Nageurs reliés** montre ici qui est relié à quoi. Retirer un lien peut aussi retirer les
temps qu'il a apportés, ce qui est la bonne chose à faire quand quelqu'un s'est relié à la mauvaise
personne.

## Réviser un import

Une session d'import arrive **En attente de révision** et contient un ensemble de compétitions,
chacune avec les temps qui s'y trouvent. Pour chaque compétition, vous faites l'un ou l'autre :

- **Accepter la correspondance.** Lorsque le site a pu rapprocher la compétition entrante d'une que
  le club possède déjà, il le signale, et vous confirmez que c'est juste.
- **Créer une nouvelle compétition.** Pour une compétition que le club n'a pas — en général une
  tenue ailleurs et nagée par un membre.

Approuvez ensuite la session, et les temps sont écrits.

Le rapprochement se fait sur l'identifiant de la compétition quand le service en fournit un, sinon
sur le nom et la date à un jour près. C'est volontairement assez souple pour rapprocher
*Championnats provinciaux* de *Champ. provinciaux*, et volontairement non tenu pour acquis — d'où le
fait qu'il soit proposé à la confirmation plutôt qu'appliqué.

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

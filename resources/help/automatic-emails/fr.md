# Les courriels que le site envoie tout seul

L'essentiel de ce que reçoivent les membres, personne ne l'a envoyé. Une inscription se termine et le
membre reçoit une confirmation ; un remboursement est émis et on l'en informe ; un entraîneur est
affecté et il l'apprend. Cela se produit parce qu'un **déclencheur** relie une chose faite par le
site à un modèle qu'il doit envoyer.

*Administration → Courriels → Déclencheurs.*

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

## Ce qu'est un déclencheur

![Un événement, un modèle, et qui le reçoit.](figures/trigger-anatomy.svg)

Quatre parties :

**L'événement** — ce qui s'est passé. Le site peut en annoncer une vingtaine : une inscription à la
saison terminée ou sauvegardée pour plus tard, un rabais appliqué, une inscription à une compétition
confirmée, un bénévole inscrit, une adhésion annulée, un remboursement émis, une commande de la
boutique achetée, remise, annulée ou remboursée, une commande groupée prête à récupérer, un nouveau
compte créé, un dirigeant ou un entraîneur affecté. Vous ne pouvez pas inventer d'événements
— ce sont des points fixes dans le code — mais vous décidez si chacun envoie quelque chose.

**Le modèle** — quoi envoyer. Voyez *Rédiger les courriels que le site envoie*.

**Les destinataires** — qui le reçoit, choisis par rôle plutôt que par nom, afin que cela continue de
fonctionner quand les personnes changent :

| Rôle | De qui il s'agit |
|---|---|
| Personne concernée | Celui que l'événement concerne — le membre qui s'est inscrit |
| Acteur | Celui qui a fait l'action, quand c'est quelqu'un d'autre |
| Dirigeants | Les dirigeants de cette saison |
| Entraîneurs | Les entraîneurs de cette saison |
| Superutilisateurs | Les personnes qui s'occupent du site, quelle que soit la saison |

Vous pouvez aussi ajouter des adresses fixes, pour la boîte du trésorier ou une boîte partagée qui
n'appartient à aucun membre.

**Actif ou non.** L'interrupteur de la liste active ou désactive un déclencheur sans perdre sa
configuration. Il y a aussi **Tout activer** et **Tout désactiver** — le second est bon à connaître
avant un essai ou une importation en masse, quand vous préférez que le club ne soit pas averti de
chaque ligne.

Plusieurs déclencheurs peuvent surveiller le même événement. C'est ainsi qu'une confirmation
d'inscription au membre et un avis aux dirigeants forment deux choses distinctes, formulées
différemment, activées et désactivées séparément.

## Pourquoi le même courriel n'est pas envoyé deux fois

Le site refuse d'envoyer le même courriel, au sujet de la même chose, à la même personne deux fois
dans un court laps de temps — dix minutes par défaut. Un enregistrement qui déclenche deux fois
l'événement produit donc un seul courriel.

Cela compte quand vous faites des essais. Envoyez-vous une confirmation d'inscription, changez la
formulation, déclenchez-la de nouveau aussitôt : rien n'arrive — non parce que c'est cassé, mais
parce que cela fonctionne. Attendez, ou utilisez une autre fiche.

## Quand un courriel n'arrive pas

![Où passe réellement un courriel manquant.](figures/did-it-send.svg)

**Administration → Courriels → Journal des courriels** consigne tout ce que le site a tenté, avec le
statut de chacun : envoyé, échoué ou partiel. Commencez par là, car cela règle la première question :
le site a-t-il essayé ?

S'il figure au journal comme **envoyé**, le site l'a remis au serveur de courriel et le reste
échappe à cette application : le dossier indésirable du membre, une boîte pleine, une adresse du club
que le fournisseur rejette.

S'il figure comme **échoué**, le serveur de courriel l'a refusé, ou l'adresse n'en est pas une à
laquelle on peut écrire ; l'entrée dit pourquoi. S'ils échouent tous, c'est en général la configuration
SMTP — *Administration → Site → Paramètres du site* — et le panneau d'administration avertit quand
elle manque. Un envoi qui échoue n'empêche pas le même courriel de partir aux autres.

S'il **ne figure pas du tout au journal**, rien n'a été tenté, et les raisons sont peu nombreuses :

- Le déclencheur de cet événement est désactivé, ou il n'y en a aucun.
- Le déclencheur n'a pas de modèle, ou son modèle a été supprimé. Le site inscrit une ligne dans
  son propre journal d'erreurs et passe à la suite.
- Le rôle destinataire ne désignait personne — un événement concernant un invité sans compte, une
  saison sans dirigeant enregistré.
- La personne n'a pas d'adresse courriel au dossier.
- Le même courriel lui a été envoyé quelques minutes plus tôt et a été supprimé.

## Changer ce qu'un déclencheur envoie

Modifier la formulation est un changement de modèle, non de déclencheur — le déclencheur ne fait que
le viser, de sorte que tous les déclencheurs utilisant ce modèle changent ensemble.

Changer *qui* le reçoit, ou le désactiver, est un changement de déclencheur et n'affecte que
celui-là.

Voyez aussi *Rédiger les courriels que le site envoie* et *Envoyer une infolettre, et autres
courriels de groupe*.

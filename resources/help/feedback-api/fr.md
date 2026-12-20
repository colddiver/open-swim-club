# Boucler la boucle automatiquement

Lorsqu'une personne signale un problème et que le correctif est déployé, elle devrait en être
informée. C'est cette dernière étape qui est escamotée — non par négligence, mais parce qu'au moment
où le correctif est livré, le signalement a trois semaines et plus personne ne le regarde.

Voici comment une compilation ou un déploiement peut s'en charger à votre place.

## De quoi il s'agit

Une petite API sous `/feedback/api`, authentifiée au moyen d'un jeton que vous émettez depuis la
page **[Jetons d'API](/feedback/triage/tokens)**. Un script de déploiement l'appelle lorsqu'un
correctif est livré : le signalement passe à *Livré*, une note précisant la version y est ajoutée,
et la personne qui l'a signalé en est avisée. Personne n'a à s'en souvenir.

Seule une personne autorisée à faire le tri des signalements peut émettre un jeton — accorder une
autorisation capable de fermer un signalement est au moins aussi lourd de conséquences que de le
fermer soi-même.

Il existe déjà une version manuelle : le filtre **En attente de livraison** de la file de tri
énumère tout ce qui est corrigé mais pas encore livré, et une seule pression libère le lot avec
une note de version. L'API fait la même chose, mais depuis le déploiement qui a réellement livré
— ainsi personne n'a à se rappeler quels signalements sont sortis dans quelle version.

## Émettre un jeton

Donnez-lui un nom que vous reconnaîtrez plus tard, ne cochez que le nécessaire et, si vous le
souhaitez, fixez une date d'expiration.

**Le jeton n'est affiché qu'une seule fois.** Il est conservé sous forme d'empreinte et non tel
quel : il est donc impossible de le consulter de nouveau — ni pour vous, ni pour un administrateur,
ni pour quiconque lit la base de données. Copiez-le vers sa destination avant de quitter la page.
S'il est perdu, révoquez-le et émettez-en un autre ; cela coûte moins cher que la solution inverse,
soit un secret que peut retrouver quiconque a accès à une copie de sauvegarde.

## Ce qu'il convient de lui permettre

| Portée | Ce qu'elle autorise |
|---|---|
| `reports:read` | Lire le récit, l'état et l'historique d'un signalement |
| `reports:status` | Faire passer un signalement d'un état à l'autre, y compris le fermer avec un motif |
| `reports:note` | Ajouter une note, destinée à l'auteur ou à l'interne |
| `reports:resolution` | Consigner ce qui a réellement été fait |

N'accordez à un jeton que le strict nécessaire. Un déploiement capable de faire passer un
signalement à *Livré* n'a pas besoin de pouvoir en refuser un, et si ce jeton venait à être divulgué,
la différence compterait.

Trois choses qu'aucun jeton ne peut faire, quelles que soient les cases cochées : **publier un
signalement au tableau public**, **lire une capture d'écran** et **supprimer quoi que ce soit**. La
décision de rendre une plainte publique relève du jugement éditorial et non d'une étape de
déploiement, et une capture d'écran est une image de tout ce qui se trouvait à l'écran de la
personne au moment du signalement.

## Révoquer un jeton

**Révoquer**, sur la page des jetons, l'arrête immédiatement. L'action est irréversible — une
autorisation possiblement divulguée se remplace, elle ne se réactive pas une fois l'émoi retombé.
La ligne demeure dans la liste afin qu'un signalement dont l'historique indique qu'une machine l'a
modifié précise toujours laquelle.

La liste indique la dernière utilisation de chaque jeton, ce qui est généralement la façon de
repérer celui dont plus personne n'a besoin.

## L'appeler

Le jeton se transmet dans un en-tête `Authorization`. Il n'est jamais accepté dans l'adresse, car
une adresse se retrouve dans les journaux du serveur, dans l'historique du navigateur et dans le
référent de ce qui sera cliqué ensuite.

```
POST /feedback/api/reports/FB-0412/released
Authorization: Bearer fbk_…
Content-Type: application/json

{"version": "1.4.2"}
```

Un signalement se désigne de deux façons — `FB-0412` ou `412`. La première est celle que
l'application affiche et celle qui se retrouve habituellement dans un message de validation.

Les trois autres appels suivent la même forme :

| Appel | Ce qu'il fait |
|---|---|
| `GET /feedback/api/reports/{ref}` | En lire un |
| `POST /feedback/api/reports/{ref}/status` | Le faire changer d'état — prend `status`, `note` lorsqu'un motif est exigé, et `decline_reason` pour un refus |
| `POST /feedback/api/reports/{ref}/released` | Le précédent, pour le cas courant — prend `version` |
| `POST /feedback/api/reports/{ref}/note` | Ajouter une note — `internal: true` la soustrait à l'auteur |

## À savoir avant de l'automatiser

**Répéter le même appel ne pose pas problème.** Un déploiement relancé qui livre un signalement déjà
livré obtient une réussite, et non une erreur, et n'ajoute pas de seconde note. Une compilation qui
échoue parce qu'elle a réussi deux fois est une compilation que l'on apprend à ignorer.

**Une fermeture doit toujours dire pourquoi.** *Refusé*, *Doublon* et *Impossible à reproduire*
exigent une `note`, d'un script exactement comme d'une personne, car cette phrase est la réponse que
lira l'auteur du signalement. Un appel qui en est dépourvu est refusé et rien ne bouge.

**Un refus peut aussi préciser sa nature.** `decline_reason` est facultatif et prend l'une de ces
valeurs : `needs_detail`, `already_exists`, `works_as_intended`, `out_of_scope`, `not_feasible` ou
`superseded`. Toute autre valeur est rejetée avec cette liste, et rien ne bouge. La phrase, elle, va
dans `note`.

**L'historique indique quelle machine est intervenue.** Les changements effectués de cette façon
sont consignés au nom du jeton : l'historique d'un signalement distingue donc ce qu'une personne a
décidé de ce qu'un enchaînement automatisé a fait.

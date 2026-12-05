# Historique des modifications : qui a changé quoi, et quand

Chaque modification faite par le site est conservée — l'enregistrement touché, la personne qui l'a
faite, le moment, et les valeurs avant et après. Quand une adhésion se retrouve soudain marquée
payée, qu'un entraînement a été déplacé ou qu'un réglage n'est plus ce qu'il était, la réponse est
ici.

> **Qui peut le faire :** les dirigeants du club et les administrateurs. Rien ici ne se modifie ; c'est
> le récit de ce qui s'est passé, pas un endroit pour le changer.

## Où le trouver

*Administration → Site → Historique des modifications.*

La page s'ouvre sur les sept derniers jours. Cinq chiffres en haut disent à quel point le site a
été occupé dans la période : le nombre de modifications en tout, puis combien d'enregistrements ont
été créés, mis à jour et supprimés, et combien de personnes différentes les ont faites.

## Affiner la recherche

Les filtres répondent aux questions que les gens posent vraiment :

- **Période** — le dernier jour, la dernière semaine, le dernier mois, le dernier trimestre ou la
  dernière année.
- **Table** — seulement le type d'enregistrement qui vous intéresse : adhésions, paiements,
  entraînements, réglages du site. La liste ne propose que les tables que quelqu'un a modifiées
  dans la période, de sorte qu'un choix ne mène jamais à une page vide.
- **Personne** — tout ce qu'une personne a fait. La liste comprend les personnes qui ont modifié
  quelque chose dans la période.
- **Modification** — seulement ce qui a été créé, seulement ce qui a été mis à jour, ou seulement
  ce qui a été supprimé.
- **Enregistrement** — un enregistrement par son numéro, quand vous savez déjà lequel vous
  regardez.

Chaque ligne montre jusqu'à trois des champs modifiés, avant → après. **Historique** ouvre tout ce
qui est jamais arrivé à cet enregistrement, du plus ancien en bas au plus récent en haut, chaque
modification avec tous les champs touchés.

## Ce que veut dire « en incarnation »

Quand un administrateur se connecte en tant que quelqu'un d'autre pour voir le site comme cette
personne le voit, toute modification qu'il fait est enregistrée au nom de cette personne avec
l'étiquette **en incarnation** à côté, et l'identité de l'administrateur est conservée avec
l'entrée. Personne ne peut agir au nom d'une autre personne sans que cela paraisse.

## Ce qui n'y figure pas

- **Les importations en lot** — les temps de nage tirés d'un service de résultats, les records du
  club récupérés auprès de la fédération, les résultats de compétition. Elles écrivent des centaines
  de lignes d'un coup et enterreraient tout le reste ; l'écran de l'importation dit lui-même qui
  l'a lancée et quand.
- **Le travail fait en ligne de commande** — les migrations, les semences, les importateurs qu'un
  administrateur lance sur le serveur. Il n'y a pas de personne connectée à créditer.
- **Les identifiants** — les mots de passe et les jetons de connexion ne sont jamais écrits ici. Un
  réglage du site qui contient un secret (une clé de paiement, un mot de passe de courriel) est
  enregistré comme modifié, la valeur cachée.
- **Les horodatages et les signatures** — `created`, `modified` et les colonnes qui-a-fait-quoi ne
  disent rien que l'entrée ne dise déjà.

## Combien de temps c'est conservé

Pour l'instant, indéfiniment. Les lignes sont petites, et une saison d'usage ordinaire en ajoute
quelques milliers. Quand la table aura assez grossi pour compter, une archive annuelle dans le
répertoire des sauvegardes est ce qui est prévu.

# Les sauvegardes, et les outils pour quand quelque chose cloche

Quatre écrans que personne ne lit avant d'en avoir cruellement besoin. Lisez ceci avant ce jour-là.

> **Qui peut le faire :** les administrateurs. Ces écrans peuvent détruire les données du club, et
> deux d'entre eux le font en un seul clic.

## Les sauvegardes

*Administration → Site → Sauvegarde et restauration.*

**Créer une sauvegarde** produit un seul fichier `.zip` contenant trois choses : un vidage complet de
la base de données, la médiathèque et les fichiers téléversés. C'est tout le site — prenez-en une et
vous pouvez reconstruire.

![Une sauvegarde contient les trois, et une restauration remplace les trois.](figures/backup-contents.svg)

Les sauvegardes sont listées à l'écran et peuvent être téléchargées. **Téléchargez-en une.** Une
sauvegarde rangée uniquement sur la machine que vous sauvegardez n'est pas une sauvegarde : c'est une
copie de ce qui sera perdu avec elle.

Prenez-en une avant toute opération d'ampleur : la génération d'une saison, une importation en masse,
une mise à niveau, une restauration.

## Restaurer

**Restaurer depuis une sauvegarde** prend un `.zip` téléversé, le valide d'abord, puis — après une
confirmation distincte, avec une case à cocher — remplace la base de données en service et tous les
fichiers du site par le contenu du fichier.

Tout ce qui s'est passé depuis cette sauvegarde disparaît du site. Inscriptions, paiements, temps,
présences. Il n'y a pas de bouton pour annuler, seulement la copie sauvegardée juste avant (ci-dessous).

Si la partie base de données échoue, la restauration s'arrête là. Les fichiers téléversés restent
intacts, et le message dit si la base a été modifiée. Si oui, elle contient une partie de la
sauvegarde et une partie de ce qui s'y trouvait : restaurez une sauvegarde complète avant que
quiconque utilise le site.

C'est pourquoi **le site tel qu'il est est d'abord sauvegardé**, sous **Sauvegardes enregistrées**, et le
message nomme le fichier. Pour y revenir, appuyez sur **Restaurer** à côté.
S'il ne peut pas être sauvegardé, la restauration ne commence pas. Ne décochez la case que dans ce
cas, quand il faut restaurer quand même : le disque est plein, par exemple, ou la base est trop
endommagée pour être copiée. Ces sauvegardes restent jusqu'à ce que vous appuyiez sur
**Supprimer** à côté, et chacune prend à peu près autant de place que le site : faites le ménage des
vieilles.

L'écran indique la taille maximale du fichier que le serveur accepte.

Une option mérite d'être comprise : **supprimer les fichiers absents de la sauvegarde** fait du site
une copie exacte du fichier. Laissez-la décochée et les fichiers téléversés depuis la sauvegarde
survivent — ce que vous voulez d'ordinaire quand vous réparez une erreur de base de données plutôt
que de reconstruire une machine.

## L'écran Base de données

*Administration → Site → Base de données.*

Des outils plus tranchants, pour quand vous savez exactement ce que vous faites. Quatre onglets, et
rien de ce que fait l'un ne touche les autres — l'écran retient celui où vous étiez.

**Exportation** vide la base. Le tout d'un seul bouton ou, en dessous, les tables que vous
choisissez, chacune avec ou sans ses données. Utile pour remettre une copie à un développeur sans
les renseignements personnels des membres.

**Exécuter un script SQL** exécute chaque instruction d'un fichier `.sql` que vous téléversez. Ce
peut être une sauvegarde complète restaurée par-dessus les données du club, ou un fichier d'`INSERT`
ajoutant une saison récupérée d'un chiffrier — l'écran ne fait pas la différence, alors lisez le
fichier d'abord. Si une instruction échoue, celles d'avant sont annulées et la base reste telle
qu'elle était. Un fichier qui crée ou supprime des tables fait exception, et c'est le cas d'une
sauvegarde complète : ce qui a été exécuté avant l'échec demeure, et le message le dit.

**Éditeur SQL** exécute une instruction directement. Rien ne s'interpose entre ce que vous tapez et
les données : un `DELETE` sans `WHERE` s'exécute exactement tel qu'écrit. Une
instruction à la fois.

**Réinitialiser le site** vide les données du club et recommence. Cela existe pour mettre en place un
nouveau club, non pour faire le ménage. Configurez-le de nouveau depuis le même navigateur : depuis un
autre, l'écran de configuration demande un code conservé dans un fichier sur le serveur.

Le journal des erreurs du serveur garde qui a utilisé chacun de ces outils, et quand.

Si vous vous retrouvez ici pour réparer quelque chose, prenez d'abord une sauvegarde — et préférez
les écrans ordinaires s'ils peuvent faire le travail, car ils vérifient des choses que celui-ci ne
vérifie pas.

## L'usurpation d'identité

Cela a déménagé : c'est *Administration → Gestion des utilisateurs → Usurpation d'identité*, et
c'est réservé aux **superutilisateurs**.

Deux outils s'y trouvent. **Se connecter en tant qu'un autre membre** répond à « pourquoi cela ne
fonctionne-t-il pas chez *elle* ? », la question qui se pose réellement — et la réponse tient
d'ordinaire aux données de cette personne plutôt qu'à son rôle. **La substitution de rôle** répond à
l'autre question, « que voit un entraîneur ? », et n'apparaît que sur une copie de développement du
site : modifier ses propres rôles sans rien à l'écran pour le signaler n'a pas sa place en
production.

*Les comptes et qui peut faire quoi* couvre les deux.

C'est le moyen le plus rapide de vérifier qu'un changement n'a pas caché quelque chose à ceux qui en
ont besoin, ni montré quelque chose à ceux qui ne devraient pas le voir.

## Informations système

*Administration → Site → Informations système.*

Les versions, la configuration, ce dont le serveur est capable. Rien à y modifier : c'est ce qu'on y
lit pour signaler un problème, et où confirmer que le site exécute bien la version que vous croyez
avoir déployée.

Voyez aussi *Paramètres du site* et *Signaler un problème*.

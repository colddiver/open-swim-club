# L'assistant

L'assistant répond aux questions sur l'utilisation d'Open Swim Club, dans un panneau que vous ouvrez
du haut de la page : **Assistant**, avec le signe ✦, dans l'administration et sur le site du club. Posez-lui vos questions
comme à un collègue qui connaît bien les pages d'aide : *Comment inscrire des nageurs à une
compétition organisée par un autre club?*, *Où fixer la date limite du club?*, *How do I add a
practice to the season?*

> **Qui peut l'utiliser :** les superutilisateurs, les entraîneurs et les membres de l'exécutif du club, une fois qu'un modèle est
> connecté pour la tâche *Assistant* dans [Assistance IA](/help/ai-assistance).

## Ce qu'il lit

**Les pages d'aide**, celles que vous pouvez ouvrir, dans votre langue. Pour une question sur la
façon de faire quelque chose, il les cherche, lit celles qui conviennent et répond à partir de ce
qu'elles disent, avec un lien vers chaque page utilisée. Quand l'aide ne couvre pas un sujet, il le
dit au lieu de deviner.

**Les chiffres du club**, tels que les écrans les montrent, pour des questions comme *Où en
sommes-nous cette saison?*, *Qui doit encore ses inscriptions à la Classique du printemps?* ou
*Combien de nageurs sont venus à l'entraînement la semaine dernière?* :

| Il peut lire | Comme sur |
|---|---|
| Les saisons, et celle qui est en cours | *Saisons* |
| Les finances d'une saison : revenus, dépenses et frais, surplus, réels et projetés | L'onglet *Finances* de la saison |
| Les présences comparées à ce que chaque forfait permet | L'onglet *Présences* de la saison |
| Le nombre de présences à chaque entraînement, invités compris | Le tableau de bord des entraîneurs |
| Les compétitions à venir et récentes, et le nombre de nageurs inscrits | *Compétitions* |
| Les finances d'une compétition | L'onglet *Finances* de la compétition |
| Ce que les membres doivent encore pour les inscriptions faites par le club à une compétition | Les *Fichiers d’inscriptions* de la compétition |
| Les comptes dont le profil n'a jamais été rempli | La carte sur *Utilisateurs* |
| Les problèmes de paiement en attente de tri | *Tri* |
| Les événements du club des prochaines semaines, et le nombre d'inscrits | *Événements* |

**Seulement ce que vos propres écrans vous montrent.** Chacun de ces renseignements n'est offert
qu'à quelqu'un qui peut ouvrir l'écran d'où il vient, et vérifié de nouveau avant chaque réponse :
un entraîneur peut demander les présences aux entraînements, pas les finances de la saison. Chaque
réponse donne le lien vers l'écran, pour que vous puissiez voir les chiffres vous-même.

## Ce qu'il peut préparer

Il peut préparer un écran pour vous et vous en donner le lien. **C'est vous qui terminez** : rien
n'est créé ni envoyé tant que vous n'avez pas vérifié l'écran et appuyé sur son bouton.

- **Une nouvelle saison.** *Prépare la prochaine saison comme celle-ci, du 6 septembre au 20 juin;
  les Maîtres passent au mardi.* Il remplit la page de nouvelle saison avec la saison modèle, les
  dates et votre description. Vous les vérifiez et continuez; chaque changement est montré avant
  l'ouverture de l'assistant de configuration, comme lorsque vous écrivez la description vous-même
  (voir [Créer une nouvelle saison](/help/setting-up-a-season)). La description n'est lue que si un
  modèle est connecté pour la *Lecture de documents*.
- **Un courriel.** *Écris aux membres que la piscine est fermée lundi.* Il ouvre l'éditeur de
  courriel avec un objet et un message dans chacune des langues du club. Vous choisissez les
  destinataires et un modèle, modifiez le texte à votre goût et l'envoyez.
- **Une compétition à partir de sa trousse.** La conversation ne peut pas recevoir de fichiers;
  il vous donne donc le lien vers l'assistant de nouvelle compétition, où vous déposez la trousse
  de compétition et le fichier d'épreuves (voir [Créer une compétition](/help/new-meet-wizard)).

Le lien ne fonctionne que pour vous, aussi longtemps que la conversation est conservée.

## Ce qu'il ne fait pas

**Il ne change rien lui-même.** Il ne peut rien enregistrer, envoyer, publier, rembourser ni
supprimer, et il le dit si on le lui demande. Ses réponses sont écrites par un modèle :
vérifiez-les dans la page vers laquelle il renvoie avant de vous y fier, comme pour tout conseil.

## Les conversations

Une question posée dans le panneau poursuit la même conversation jusqu'à ce que vous appuyiez sur
**Nouvelle conversation**; vous pouvez donc demander *Et ensuite?* et il comprend. **Conversations
précédentes** liste les vôtres : ouvrez-en une pour la relire ou la poursuivre, ou supprimez-la.
Vous seul voyez vos conversations, et chacune est supprimée 90 jours après sa dernière question.
Chaque appel au modèle figure aussi dans le journal des appels de l'IA, comme pour toute autre
tâche.

## Les limites

Une question peut demander quelques étapes (chercher, lire, répondre) et au plus quelques minutes;
une conversation ne peut s'allonger que jusqu'à un certain point. Quand une limite est atteinte,
l'assistant le dit : reposez la question de façon plus précise, ou commencez une nouvelle
conversation.

## Ce qui est envoyé

Votre question, la conversation jusqu'ici, les pages d'aide qu'il lit et les chiffres qu'il
consulte sont envoyés au fournisseur connecté pour la tâche *Assistant*. **Les membres ne sont pas
nommés** : il travaille avec des nombres et des totaux (« 3 membres doivent 120 $ »), à moins que le
club n'ait activé *Permettre à l'assistant d'envoyer des données de membres* dans
[Assistance IA](/help/ai-assistance). Il peut alors les nommer, pour les trois questions où un nom
aide : qui doit ses inscriptions à une compétition, qui n'a pas rempli son profil, qui nage plus que
son forfait ne le permet.

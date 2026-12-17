# L'assistance IA

Open Swim Club peut demander l'aide d'un modèle d'IA pour les tâches fastidieuses : traduire un
texte dans l'autre langue du club, lire un document, proposer une formulation. **Tout fonctionne
de la même façon sans elle.** La plupart des clubs ne brancheront jamais de modèle, et rien sur le
site n'en dépend.

Quand un modèle est branché, il ne fait que **proposer**. Ce qu'il écrit apparaît dans le
formulaire que vous remplissez, pour que vous le lisiez, le modifiiez ou l'écartiez; rien n'est
enregistré, envoyé ni créé avant que vous appuyiez vous-même sur le bouton. Une fois enregistré, le
texte est le vôtre, comme si vous l'aviez tapé.

> **Qui peut le faire :** brancher un modèle est réservé aux superutilisateurs. Profiter de l'aide
> qu'il apporte est ouvert à quiconque peut déjà utiliser l'écran où elle paraît.

## Brancher un modèle

*Administration → Site → Assistance IA.*

1. **Obtenez une clé d'API** auprès d'un fournisseur. Deux types sont pris en charge :
   - **Anthropic**, dont les modèles s'appellent Claude. Laissez l'adresse vide. Si vous laissez le
     modèle vide, `claude-opus-5-5` est utilisé.
   - **Compatible OpenAI** : OpenAI même, un service comme OpenRouter qui offre de nombreux modèles
     sous une seule clé, ou un modèle que le club fait tourner sur son propre ordinateur (Ollama,
     vLLM). Donnez comme adresse l'URL de base du service (elle se termine habituellement par
     `/v1`) et le nom du modèle.
2. **Fixez une limite de dépenses sur la clé**, dans la console du fournisseur. Open Swim Club ne
   tient aucun budget : c'est la limite de la clé qui tient, quoi qu'il arrive ici.
3. **Remplissez une connexion** avec le fournisseur, l'adresse, la clé et le modèle, puis
   enregistrez. La clé est conservée chiffrée et n'est plus jamais affichée; pour la changer,
   collez-en une nouvelle.
4. **Appuyez sur Tester** pour la connexion. Une ligne est envoyée et l'écran indique quel modèle
   a répondu, ou ce que le fournisseur a signalé comme problème.
5. **Choisissez une connexion pour chaque type de tâche** sous *Tâches*, et activez celles que le
   club veut. Une tâche désactivée, ou sans connexion, n'offre aucune aide de l'IA.

Il y a trois connexions pour que des tâches différentes puissent utiliser des modèles différents :
un modèle rapide et peu coûteux pour la traduction, un plus puissant pour lire des documents, ou un
modèle que le club fait tourner lui-même quand le contenu ne doit pas quitter le club.

## Les types de tâche

| Tâche | À quoi elle sert | Ce qui est envoyé |
|---|---|---|
| **Traduction** | Remplir l'autre langue d'un texte | Les champs à traduire et le glossaire du club |
| **Lecture de documents** | Tirer des renseignements d'un document, comme une trousse de compétition, ou remarquer ce qu'un courriel annonce | Le document, ou l'objet et le texte du courriel, avec le nom de ce que le club a déjà (piscines, nages, groupes d'âge) |
| **Aide à la rédaction** | Reformuler ou rédiger un texte ; modifier le code d'un widget, d'un bloc de thème, des styles du site ou d'un modèle de courriel selon votre description | Vos notes et le texte en cours ; pour le code, votre demande, le code et les textes publics du site (les jetons) |
| **Assistant** | Répondre à des questions sur la configuration du club | Ce dont la question a besoin; des données de membres seulement si c'est permis ci-dessous |

Chaque écran qui offre l'aide de l'IA le dit sur son bouton, avec un lien *Comment ça fonctionne*
qui mène ici. Les **limites** d'une tâche (combien de temps attendre, la longueur d'une réponse, la
quantité envoyée) peuvent rester à leurs valeurs par défaut.

## Les données des membres

La traduction, la lecture de documents et l'aide à la rédaction n'envoient **jamais** de données de
membres : ni noms, ni âges, ni inscriptions, ni paiements. Ce que chacune envoie est décidé par le
programme, et non par ce qui se trouve à l'écran.

L'assistant pourrait répondre à plus de questions avec les données des membres, d'où le réglage
**Permettre à l'assistant d'envoyer des données de membres**. Il est désactivé, et devrait le
rester à moins que le club n'en décide autrement en vertu de la loi sur la protection des
renseignements personnels qui s'applique à lui. L'activer veut dire que des noms, des âges et des
inscriptions d'enfants peuvent sortir du club vers le fournisseur. Un modèle que le club fait
tourner lui-même permet d'avoir les deux.

## Ce que ça coûte

Les fournisseurs facturent selon la quantité de texte envoyée et reçue, comptée en *jetons*
(environ trois quarts d'un mot). Traduire une page coûte au plus quelques cents; lire une longue
trousse de compétition, un peu plus.

**Le journal des appels** (*Assistance IA → Journal des appels*) compte une ligne par appel :
quand, qui, quelle tâche, quel modèle, les jetons envoyés et reçus, la durée et l'issue. *Refusé*
veut dire qu'Open Swim Club n'a pas envoyé la demande (trop longue, ou des données de membres) ou a
écarté la réponse parce qu'elle n'a pas passé une vérification; *Erreur* veut dire que le
fournisseur était injoignable ou a répondu par une erreur. Ce que le modèle a écrit n'est pas
conservé dans le journal.

## Quand la réponse est fausse

Un modèle peut se tromper tout en ayant l'air sûr de lui. Open Swim Club vérifie ce qu'il peut
avant de montrer une réponse : que les paramètres, les jetons de courriel et les liens ont survécu
à une traduction, et que chaque date ou montant tiré d'un document y est bien cité. Une réponse qui
échoue est écartée, et l'écran continue comme si l'IA était désactivée. Ce qui ne peut pas être
vérifié, c'est si la réponse est *juste*. C'est pourquoi rien n'est enregistré avant qu'une
personne l'ait lue.

## La désactiver

Seul un superutilisateur le peut. En haut des réglages d'assistance IA, désactivez **Fonctions
d'IA activées** et enregistrez : tous les boutons d'IA et l'assistant disparaissent pour tout le
monde, et plus rien n'est envoyé à un fournisseur. Pour arrêter un seul type de tâche, désactivez-le
dans sa ligne sous *Tâches*.

La désactivation conserve les connexions, les clés, les modèles et les limites : la réactiver remet
tout comme avant. Les écrans redeviennent ce qu'ils étaient sans IA, et rien de ce qui a été
enregistré ne change. Pour y mettre fin pour de bon, retirez aussi les clés.

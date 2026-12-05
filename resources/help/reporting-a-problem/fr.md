# Signaler un problème, ou demander quelque chose

Si quelque chose dans cette application est cassé, mal formulé, malcommode ou absent, un bouton
permet de le dire depuis la page où cela s'est produit. Cela parvient aux personnes qui entretiennent
le site, et vous recevez une référence pour en suivre le sort.

> **Qui peut le faire :** toute personne connectée.

## Où se trouve le bouton

![Le bouton, les quatre choix, et la référence que vous obtenez.](figures/report-flow.svg)

**En bas à droite de la page**, sous la forme d'un petit bouton *Signaler un problème*. Il n'est pas
sur toutes les pages : il apparaît sur les écrans où l'on vous demande de saisir quelque chose
(inscription, paiement, engagement à une compétition, achat en boutique), sur toutes les pages du
panneau d'administration, et sur les écrans d'entraînement.

Il s'ouvre dans un **nouvel onglet**, à dessein : la page que vous signalez reste ouverte à côté du
formulaire et vous pouvez la consulter pendant que vous écrivez.

## Choisir le type

Quatre choix, en langage courant, parce que « bogue » et « amélioration » sont des mots de
développeur et que trancher entre eux ne devrait pas être votre problème :

| | |
|---|---|
| **Quelque chose est cassé** | Cela ne fonctionne pas, affiche une erreur ou une information erronée |
| **La formulation est mauvaise** | Une traduction est inexacte, maladroite ou absente |
| **Cela pourrait mieux fonctionner** | Cela fonctionne, mais plus lentement ou plus confusément qu'il ne faudrait |
| **Il manque quelque chose** | L'application ne fait pas quelque chose dont vous avez besoin |

Chacun pose ses propres questions. Pour quelque chose de cassé, on vous demande ce que vous
attendiez ; pour une formulation, on vous demande de citer la phrase exacte.

## Écrire quelque chose d'utile

Le formulaire pose quelques questions courtes plutôt qu'une grande case, et y répondre simplement
suffit. Entre un signalement sur lequel on peut agir et un qui demande d'abord une conversation, il y
a en général quatre phrases :

> **Au lieu de :** « Les dates sont fausses. »
>
> **Essayez :** « J'ai changé la date d'achèvement pour une date ultérieure et j'ai appuyé sur
> Enregistrer. La page s'est rechargée et le sommaire en haut affichait toujours l'ancienne date. Je
> m'attendais à ce qu'il affiche ce que je venais d'enregistrer. »

Nommez le champ, ce que vous avez saisi, ce sur quoi vous avez appuyé, ce qui est apparu et ce que
vous attendiez à la place. Cela suffit généralement à reproduire le problème sans rien vous demander.

Pour une formulation, **citez la phrase exactement telle qu'elle apparaît à l'écran**. Une phrase que
l'on peut rechercher vaut mieux qu'une description de l'endroit où elle se trouve.

## Joindre une image

Faites une capture d'écran avant d'ouvrir le formulaire — Impr. écran sous Windows, Commande-Maj-4
sur un Mac — puis appuyez sur **Ctrl+V** n'importe où sur le formulaire. Elle se joint. Vous pouvez
aussi choisir un fichier.

Cela vaut la peine pour tout ce qui est visuel. Une image de l'écran répond à des questions que
personne n'a encore pensé à poser.

Les captures sont visibles par les administrateurs qui traitent votre signalement, et par personne
d'autre.

## Ce qui est joint automatiquement

La page d'où vous venez, la langue dans laquelle vous lisiez, votre navigateur et la taille de votre
fenêtre, et la version de l'application. Le formulaire vous montre la liste et vous demande si votre
signalement porte bien sur cette page — répondez non s'il s'agit d'une suggestion générale qui vous
est venue là par hasard.

**Rien de ce que vous avez saisi dans la page n'est capturé.**

### Ce que la console de la page a montré

Quand vous utilisez le bouton **Signaler un problème**, la page transmet aussi ce que votre
navigateur a enregistré pendant que vous y étiez :

- les **erreurs** — un script qui a échoué, une image ou un fichier qui ne s'est pas chargé, un
  contenu bloqué par le navigateur;
- les **avertissements et erreurs que la page a écrits dans la console du navigateur**;
- les **requêtes qui ont échoué, ont pris une seconde ou plus, ou étaient encore en attente** au
  moment du clic, avec la durée de chacune.

C'est ce qu'un développeur vous demanderait sinon d'aller chercher dans les outils de développement
du navigateur, et c'est souvent toute la réponse à « pourquoi est-ce lent » ou « pourquoi rien ne
s'est passé ».

Le formulaire l'affiche sous **Ce que la console et les requêtes de la page ont montré**, avec un
compte. Ouvrez **Voir ce qui sera envoyé** pour en lire chaque ligne avant l'envoi. La case est
cochée par défaut; décochez-la pour ne rien joindre. L'adresse d'une requête lente peut inclure ce
que vous avez tapé dans une boîte de recherche : c'est la seule façon dont quelque chose que vous
avez saisi peut l'accompagner.

Elle n'apparaît pas quand vous ouvrez le formulaire autrement, quand votre navigateur ne permet pas
aux sites de conserver des données, ou plus d'une heure après le clic. Les adresses sont nettoyées
comme celle de la page : tout ce qui ressemble à un mot de passe, une clé ou un jeton est retiré
avant l'enregistrement.

## Après l'envoi

Vous obtenez une **référence** — *FB-0042* — sur une page à elle seule. Conservez-la : c'est ainsi
que vous retrouverez le signalement, et c'est ce qu'il faut citer si vous en demandez des nouvelles.

- **Mes signalements** montre tout ce que vous avez envoyé et où chacun en est.
- **Ce que tout le monde a signalé** montre la liste entière, sans les noms, pour vérifier si quelque
  chose est déjà connu avant de le signaler. Cela vaut un coup d'œil préalable.

Toute réponse apparaît sur la page de votre signalement. Votre nom y est attaché pour qu'on puisse
revenir vers vous, et n'est jamais montré aux autres membres.

## Quand l'application se signale elle-même

Certaines choses sont signalées sans que personne n'intervienne : l'application dépose son propre
signalement quand elle plante, quand elle refuse quelque chose qu'elle venait d'offrir, ou quand un
lien pointe vers une page qui n'existe pas.

Cela veut dire que la panne est déjà connue — mais pas ce que vous essayiez de faire, et c'est
justement ce qui la rend reproductible. Si une page d'erreur vous propose **Dites-nous ce que vous
faisiez**, cette phrase vaut trente secondes.

Et une chose qui n'est pas du tout une panne : **une liste déroulante trop longue pour y choisir**.
Au-delà de cinquante options, une liste n'est plus un choix mais un défilement; la première fois
qu'une page vous en montre une, l'application dépose donc un signalement *Liste longue* qui nomme la
page et le champ. Vous n'avez rien à faire; la correction est une zone de recherche à sa place.

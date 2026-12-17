# Envoyer une infolettre, et d'autres courriels de groupe

Les courriels du club s'envoient depuis **Administration → Courriel → Envoyer un courriel**.
L'infolettre en est une forme particulière, et ce qu'il faut en comprendre, c'est que **vous n'en
écrivez pas l'essentiel**. Les nouvelles du mois, les entraînements annulés, les événements à
venir : le site possède déjà tout cela, puisque c'est là que le club le consigne. L'infolettre
l'assemble.

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

![L'écran : ce qui compose le message, qui le reçoit, et un envoi d'essai.](figures/campaign-form.svg)

## Pourquoi ce n'est pas une liste de diffusion

Cela vaut la peine d'être dit clairement, car cela change la façon de travailler.

La plupart des clubs gardent leurs informations à plusieurs endroits à la fois : un tableur des
membres, une liste de diffusion, un calendrier ailleurs, et une infolettre rédigée de zéro chaque
mois par quelqu'un qui lit les trois. Tout est saisi deux fois et les copies divergent dès février.

Ici, **le site est le registre**. Un entraînement s'annule une fois, sur l'entraînement ; une
nouvelle s'écrit une fois, comme article ; un événement existe une fois, comme événement.
L'infolettre est une *vue* de ce qui s'y trouve déjà, et la liste des destinataires est une
*interrogation* de qui est réellement inscrit — non une liste que quelqu'un entretient. Rien n'est
ressaisi, donc rien ne peut diverger.

Cela veut dire que l'infolettre ne vaut que ce que valent les enregistrements derrière elle. Annuler
correctement un entraînement dans le gestionnaire de saison, c'est ce qui le fait figurer dans la
lettre ; le dire dans un groupe de messagerie, non.

## En envoyer une

1. **Modèle.** Choisissez un modèle d'infolettre. La zone **Période de l'infolettre** apparaît dès
   ce moment — elle appartient aux modèles d'infolettre et à rien d'autre.
2. **Période.** Choisissez une date de début et une date de fin. C'est la seule chose qui décide de
   ce qui sera repris.
3. **Destinataires.** Cochez un ou plusieurs groupes — *Membres de la saison*, *Entraîneurs*,
   *Nageurs d'une compétition*, *Bénévoles d'une compétition*, *Exécutifs du club*, *Membres du
   comité* — et affinez avec les filtres qui apparaissent. L'écran s'ouvre avec *Membres de la
   saison* et *Entraîneurs* de la saison en cours cochés, le public habituel du club. Une personne
   qui fait partie de deux groupes ne reçoit le courriel qu'une fois. **Aperçu du nombre de
   destinataires** vous dit combien de personnes cela représente avant tout envoi.
4. **Envoyez-vous un essai** d'abord. Toujours. Il s'affiche exactement tel qu'il sera envoyé, avec
   l'objet préfixé de `[TEST]`.
5. Envoyez.

Tout le monde est en **copie conforme invisible** : les destinataires ne voient pas les adresses des
autres.

## Ce que la période reprend

Fixez les dates et trois choses s'assemblent d'elles-mêmes à partir des registres du club :

| Dans la lettre | Provient de |
|---|---|
| **Nouvelles** | Les articles publiés dans la période |
| **Événements** | Les événements du club datés dans la période |
| **Changements d'entraînement** | Les entraînements de la période **annulés** ou déplacés hors de leur horaire habituel |

Les changements d'entraînement sont ce pour quoi les gens ouvrent réellement la lettre. Un
entraînement annulé est listé avec sa date ; un entraînement à une heure inhabituelle est listé avec
ses vraies heures de début et de fin, pour que personne ne se présente au mauvais moment.

**Une section vide le dit plutôt que de disparaître.** « Tous les entraînements ont lieu à leurs
heures habituelles durant cette période » est une information : elle indique au membre qu'il n'y a
rien à rattraper, et cela vaut mieux qu'un blanc à interpréter.

## Écrire la partie qui vous revient

Le **corps du message** est ce que vous écrivez : le mot d'introduction, ce qu'il faut dire ce
mois-ci. Il s'insère dans le modèle autour des sections assemblées.

**Objet personnalisé** est facultatif — laissez-le vide et l'objet du modèle est utilisé.

Là où le club fonctionne en plusieurs langues, les deux figurent sur le formulaire : un corps et un
objet par langue, et chaque membre reçoit celui qui correspond à sa préférence. Un membre qui n'en a
jamais choisi reçoit la langue par défaut du club. C'est pourquoi il vaut la peine d'encourager
chacun à indiquer sa langue dans son profil.

<!-- requires: ai:drafting -->
### Le rédiger avec l'IA

Si votre club a connecté un modèle pour la rédaction (voir [Assistance par IA](/help/ai-assistance)),
le formulaire a une boîte **Rédiger avec l'IA** au-dessus de l'objet. Écrivez quelques notes —
*l'inscription à la session du printemps ouvre le 1er mars, frais inchangés, lien vers la boutique* —
et **Rédiger le brouillon** remplit l'objet et le corps du message dans toutes les langues d'un coup.
Laissez les notes vides pour faire améliorer la formulation de ce qui s'y trouve déjà : le cas
habituel d'un message commencé depuis **Envoyer un courriel sur cet événement**, dont les faits sont
justes mais les phrases sèches.

Un brouillon ne peut utiliser que les jetons de la liste du modèle, comme `{{site.name}}`.
Celui qui en invente un autre est refusé et rien n'est rempli, car un jeton inconnu arriverait aux
membres tel quel. Seuls vos notes, l'objet et le corps actuels et les noms des jetons sont envoyés :
jamais les destinataires ni le nom de qui que ce soit. Chaque champ rempli reste marqué jusqu'à ce
que vous le modifiiez ; relisez tout, puis envoyez un essai.
<!-- /requires -->

## Les autres courriels de groupe

Le même écran envoie n'importe quoi à un groupe, pas seulement des infolettres. Choisissez un modèle
qui n'est pas une infolettre et la zone de période n'apparaît tout simplement pas.

Ce sont les groupes de destinataires qui sont utiles :

- **Membres de la saison** — toutes les personnes qui ont terminé leur inscription à la saison choisie
  et ne l'ont pas annulée, y compris celles dont le chèque n'est pas encore arrivé. Une inscription
  laissée en chemin ne compte pas. Un entraîneur qui ne nage pas
  n'est pas membre : c'est pourquoi *Entraîneurs* est coché à côté dès le départ.
- **Entraîneurs** — le personnel d'entraînement de la saison, tel qu'il est défini dans l'assistant
  de saison.
- **Nageurs** et **bénévoles d'une compétition** — pour une compétition donnée, avec un filtre
  facultatif selon que leur engagement est confirmé, en attente ou annulé. C'est ainsi qu'on joint
  exactement les personnes qui vont à la compétition de samedi. Trouvez la compétition en tapant une
  partie de son nom ou de sa date ; chacune est affichée avec sa date, pour distinguer celle de cette
  année de celle de l'an dernier qui porte le même nom.
- **Exécutifs du club** — les personnes enregistrées comme dirigeant cette saison.
- **Membres du comité** — les personnes siégeant à l'un des comités du club. Une liste différente :
  les dirigeants sont élus pour une saison, un comité est un groupe permanent avec ses propres
  membres.

## Ceux qui ont demandé à ne pas les recevoir

Chaque infolettre et chaque courriel de groupe se termine par un lien pour ne plus les recevoir, et les
membres trouvent le même choix dans leur profil (*Infolettres*). Qui les arrête est laissé de côté dans
tous les groupes, et **Aperçu du nombre de destinataires** dit combien l'ont été. Le choix est
retenu par adresse : il vaut donc aussi pour les invités d'une compétition, qui n'ont pas de compte. Ils
peuvent les recevoir de nouveau à la même page ; personne au club ne peut le faire à leur place.

Cela ne touche que ce que vous envoyez à partir de cet écran. Ce que le site envoie au sujet d'une
personne, comme un reçu, une inscription ou un lien de connexion, part toujours.

## Avant d'envoyer

- **Regardez les dates dans la confirmation.** Quand vous appuyez sur Envoyer le courriel, chaque date
  que nomme le courriel est affichée avec ce que le calendrier du club contient ce jour-là. Un
  courriel sur un événement absent du calendrier, c'est le moment de le créer ; voir [Annoncer un
  événement du club par courriel](/help/announcing-club-events). Si votre club a branché l'IA, la
  confirmation énumère aussi ce qu'annonce le courriel, et un événement absent du calendrier demande
  une décision (le créer ou l'écarter) avant que le courriel parte.
- **Affichez l'aperçu du nombre de destinataires.** Un nombre qui vous surprend signifie que les
  filtres ne sont pas ce que vous croyez, et il est bien plus facile de s'en apercevoir maintenant.
- **Envoyez-vous un essai.** Un essai adressé à un utilisateur inscrit part dans sa langue.
- **Saluez tout le monde, pas une personne.** Un courriel de groupe part une seule fois, à tous les
  destinataires à la fois : un jeton de destinataire comme `{{user.first_name}}` ne peut donc pas être
  rempli pour chacun, et arriverait tel quel à tous les membres. L'essai et l'envoi refusent un
  courriel qui en contient un, en le nommant ; écrivez plutôt *Bonjour à tous*.
- **Vérifiez que la période couvre bien ce que vous vouliez.** L'erreur la plus fréquente est une
  plage qui s'arrête avant les annulations dont vous vouliez parler.

Tout ce qui est envoyé est consigné dans **Administration → Courriel → Journal des courriels**,
l'endroit où regarder quand quelqu'un dit ne pas l'avoir reçu.

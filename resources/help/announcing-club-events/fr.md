# Annoncer un événement du club par courriel

Une fête, une collecte de fonds, un souper d'équipe : c'est le courriel que les gens lisent, mais
c'est l'**événement** que le site conserve. Quand un courriel part au sujet d'un événement qui n'a
jamais été créé, l'événement manque au calendrier du club et à la page publique des événements, il
n'y a aucune page où les membres indiquent s'ils viennent, et la prochaine infolettre l'omet,
puisqu'elle lit le calendrier.

L'ordre qui fonctionne est donc : **créer l'événement d'abord, puis écrire le courriel à partir de
lui.** Le site rend ce chemin le plus rapide, et vérifie l'autre au moment de l'envoi.

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

## Écrire le courriel à partir de l'événement

1. Créez l'événement dans **Administration → Club → Événements** (nom dans chaque langue, date,
   heures, lieu, coût, description). S'il existe déjà, ouvrez-le.
2. Sur la page de l'événement, appuyez sur **Envoyer un courriel sur cet événement**.
3. L'écran de courriel de groupe s'ouvre avec l'objet et le message déjà rédigés dans chaque
   langue : quoi, quand, où, le coût, la description, et un lien vers la page de l'événement où les
   membres indiquent s'ils viennent. Les destinataires sont d'abord les membres et les entraîneurs
   de la saison de l'événement.
4. Choisissez un modèle. Le message rédigé à partir de l'événement reste tel quel ; un modèle ne
   remplit qu'une zone de message encore vide.
5. Ajustez le texte à votre goût, envoyez-vous un essai, puis envoyez.

La page de l'événement affiche ensuite le courriel sous **Annoncé par courriel**, et l'entrée du
courriel dans le **Journal des courriels** indique l'événement qu'il annonçait.

## Ce que fait la vérification à l'envoi

Chaque fois que vous appuyez sur **Envoyer le courriel**, avant la confirmation, l'écran lit l'objet
et le message à la recherche de **dates** écrites en toutes lettres, en français ou en anglais
(*dimanche 13 décembre*, *Sunday, December 13*, *2026-12-13*), et les affiche avec ce que le
calendrier du club contient ce jour-là :

- **Un événement du club ce jour-là.** Il est affiché avec une case, **Ce courriel l'annonce**.
  Cochez-la et l'événement affichera ce courriel une fois envoyé. Un courriel écrit à partir d'un
  événement a déjà son événement coché.
- **Une compétition ce jour-là.** Elle est affichée, à titre d'information.
- **Rien au calendrier du club ce jour-là.** Si le courriel parle de quelque chose qui a lieu ce
  jour-là, appuyez sur **Créer un événement ce jour-là** : le formulaire d'événement s'ouvre dans un
  nouvel onglet avec la date et la saison déjà remplies. Enregistrez-le, revenez, fermez la
  confirmation et appuyez de nouveau sur **Envoyer le courriel** : le nouvel événement est affiché
  et vous pouvez le cocher.
- **Un jour de la semaine qui ne correspond pas à la date** (*dimanche 14 décembre* alors que le 14
  est un lundi) est affiché en rouge. L'un des deux est faux dans le courriel, et mieux vaut le voir
  maintenant.

**Sans IA, la vérification ne vous empêche jamais d'envoyer.** Une date peut être une échéance, la fin d'une
session ou autre chose qu'un événement ; vous savez laquelle. Les dates passées, et celles à plus
d'un an, ne sont pas affichées. La vérification lit les dates écrites en toutes lettres : *demain*
ou *samedi prochain* ne peuvent pas être vérifiés, alors écrivez aussi la date, ce qui aide
également le lecteur.

<!-- requires: ai:extraction -->
## Si votre club a branché l'IA

Avec un modèle branché pour la lecture de documents (voir [L'assistance IA](/help/ai-assistance)), la
vérification **lit aussi le courriel** et énumère, sous **Ce qu'annonce ce courriel**, les activités
dont il parle : événements du club, compétitions, entraînements supplémentaires, et entraînements
annulés ou déplacés. Elle comprend
*demain* et *ce dimanche*, et lit chaque langue du courriel séparément. Le courriel lui-même n'est
pas modifié.

Chaque activité affiche, entre guillemets, les mots d'où elle a été lue. Le code vérifie chaque
valeur par rapport à eux : les mots doivent se trouver dans le courriel, une date doit tomber le jour
de la semaine écrit à côté, une heure de fin doit suivre l'heure de début. Une valeur qui ne tient
pas est laissée de côté. Si les versions française et anglaise donnent une date ou une heure
différente, le panneau l'indique en rouge : l'une des deux est fausse.

- **Un événement du club que le calendrier contient.** Si le courriel a été écrit à partir de cet
  événement, il est indiqué comme étant au calendrier. Sinon, les événements de ce jour-là sont
  affichés avec **Est-ce l'un de ceux-ci ?** : choisissez-le, ou **Aucun de ces événements**. Une fois
  l'événement choisi, **Ajouter un lien vers la page de l'événement** ajoute le lien dans chaque
  langue, pour que les membres indiquent s'ils viennent.
- **Un événement du club que le calendrier ne contient pas.** Le panneau indique *Ce courriel
  annonce un événement qui n'est pas au calendrier*, et **Confirmer et envoyer attend une
  décision** :
  - **Créer l'événement** ouvre le formulaire d'événement dans le panneau, rempli à partir du
    courriel : nom et description, date, heures, type d'événement, saison, coût, et le lieu quand un
    lieu porte ce nom. Les mots d'où vient chaque valeur sont affichés au-dessus du formulaire. Une
    langue dans laquelle le courriel n'est pas écrit est traduite et marquée à relire. Vérifiez, puis
    appuyez sur **Enregistrer l'événement**.
  - Ou **écartez-le** en choisissant pourquoi : *Pas un événement du club*, *Organisé par quelqu'un
    d'autre* ou *Je le créerai plus tard*. Un clic, et le courriel peut partir.
- **Une compétition.** Elle est affichée si elle est dans le système. Sinon, un lien ouvre
  l'assistant de compétition ; une compétition n'est jamais créée à partir d'un courriel.
- **Un changement d'entraînement.** Les entraînements des jours nommés sont affichés, limités à un
  groupe d'entraînement quand le courriel en nomme un. **L'annuler** ou **Changer son heure** modifie
  cet entraînement exactement comme le fait le gestionnaire de saison : il paraît dans les
  changements d'entraînement de l'infolettre et dans l'horaire des membres. Rien ne change tant que
  vous n'appuyez pas sur le bouton, et rien de cela ne retient le courriel.
- **Un entraînement supplémentaire** (*entraînement supplémentaire mardi au CEPS*). C'est un
  entraînement, pas un événement du club. Si l'horaire contient un entraînement à ces heures ce
  jour-là, il est indiqué comme étant à l'horaire. Sinon, les entraînements du jour sont affichés
  avec **C'est celui-ci**, et **Ajouter l'entraînement** ouvre le formulaire d'entraînement dans le
  panneau, rempli à partir du courriel : date, heures, saison, piscine et groupe d'entraînement,
  marqué comme horaire irrégulier. Vérifiez, puis appuyez sur **Enregistrer l'entraînement**. Ou
  écartez-le : *Pas un entraînement supplémentaire*, *Organisé par quelqu'un d'autre*, *Je
  l'ajouterai plus tard*. Le courriel peut partir dans tous les cas ; un entraînement laissé sans
  décision attend dans la liste ci-dessous.

Les dates trouvées sans IA restent affichées, sous **Autres dates dans ce courriel**, pour les jours
qu'aucune activité ne couvre.

**Ce qui est envoyé au modèle :** l'objet et le texte du message dans chaque langue, le jour de
l'envoi, et les noms des types d'événements, des compétitions, de la saison et des groupes
d'entraînement du club. Ni les destinataires, ni ce que produiraient les jetons `{{…}}`. Vos décisions
sont conservées avec l'entrée du courriel dans le Journal des courriels.

### Courriels déjà envoyés

Un événement annoncé seulement par courriel, par un courriel envoyé avant la vérification, depuis
ailleurs, ou mis de côté avec *Je le créerai plus tard*, est rattrapé ensuite. **Courriel → Annoncés
mais absents du calendrier** liste chaque événement du club et chaque entraînement supplémentaire
annoncé par un courriel envoyé et qui attend encore une décision. Les événements du club
apparaissent aussi pour une saison dans l'onglet Événements du **Gestionnaire de saison**, et tant
qu'il en reste, chaque page d'administration en indique le nombre.

Chaque entrée montre les mots dont elle a été tirée et le courriel qui l'a annoncée, avec les
événements déjà prévus ce jour-là. **C'est celui-ci** lie le courriel à cet événement. **Créer
l'événement** ouvre le formulaire de l'événement rempli à partir du courriel ; créez-le même après
la date, pour que le club en garde la trace. Ou écartez-le en indiquant pourquoi. *Je le créerai
plus tard* le garde dans la liste. Un entraînement supplémentaire propose plutôt **Ajouter
l'entraînement**, avec les entraînements du jour et **C'est celui-ci** : ajoutez-le, même après la
date, pour que les présences puissent être prises.

Chaque courriel envoyé n'est lu qu'une fois. **Lire les courriels envoyés**, sur cet écran, en lit
quelques-uns des six derniers mois, et `bin/cake campaign_event_scan` fait de même depuis une tâche
planifiée, si votre hébergement en exécute. Un courriel déjà lié à un événement n'est pas lu.
<!-- /requires -->

## Pourquoi c'est important

- Les membres ne peuvent indiquer qu'ils viennent, ou offrir et demander un transport, que sur la
  page de l'événement.
- La section des événements de l'infolettre liste les événements du club de sa période ; un
  événement qui n'existe que dans un courriel n'en fait pas partie.
- Les événements de la saison et son historique sont le registre de ce que le club a fait. Un
  courriel ne l'est pas.

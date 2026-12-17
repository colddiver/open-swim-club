# La double authentification

La double authentification (2FA) ajoute une étape à la connexion : après votre mot de passe, un code
à six chiffres fourni par une application sur votre téléphone, qui change toutes les trente
secondes. Même quelqu'un qui apprend votre mot de passe ne peut pas entrer sans le téléphone que
vous avez en poche.

> **Qui peut le faire :** tout le monde. C'est **obligatoire** pour les superadministrateurs et les
> membres du comité exécutif du club, et **facultatif** pour les membres.

## Ce qu'il vous faut

Une application d'authentification gratuite sur votre téléphone — Google Authenticator, Microsoft
Authenticator, ou celle intégrée à un gestionnaire de mots de passe comme 1Password font toutes
l'affaire. N'importe laquelle convient ; il n'en faut qu'une.

## L'activer

![Scannez le code une fois, puis l'application génère un nouveau code à chaque connexion.](figures/two-factor-setup.svg)

- **Les membres** l'activent depuis **votre profil → Compte → Activer la double authentification**.
  Un code QR s'affiche ; scannez-le avec votre application d'authentification, puis entrez le code à
  six chiffres qu'elle montre pour confirmer que les deux s'accordent. Votre mot de passe
  vous est d'abord demandé, pour que personne ne puisse le faire à votre place depuis un écran resté
  ouvert. Dès lors, chaque connexion demande un code.
- **Les superadministrateurs et les membres du comité exécutif** n'ont pas le choix — à la première connexion
  après son activation, le même écran de code QR apparaît et vous le configurez là avant de
  pouvoir continuer. Les comptes qui peuvent modifier les données et l'argent du club sont ceux qui
  ont le plus besoin de cette seconde serrure.

## Se connecter ensuite

Entrez votre mot de passe comme d'habitude, puis, à l'écran suivant, le code à six chiffres actuel
de votre application. Les codes changent toutes les trente secondes ; si l'un est refusé, attendez
le suivant et entrez celui-là.

Un lien de connexion reçu par courriel demande aussi le code. Le lien remplace votre mot de passe, pas
votre téléphone.

Après cinq codes erronés en quinze minutes, le site cesse un moment d'accepter les codes pour votre
compte, même les bons. Il en va de même pour votre mot de passe quand le site vous le redemande
pendant que vous êtes connecté, et là, la cinquième erreur vous déconnecte aussi. Attendez quinze
minutes (jusqu'au lendemain, après vingt erreurs en une journée), ou réinitialisez votre mot de passe pour repartir à zéro. Si ce n'est pas vous qui avez entré
ces codes, quelqu'un connaît votre mot de passe : réinitialisez-le.

## Si vous perdez votre téléphone

Vous ne pourrez pas produire de code, il faudra donc que quelqu'un le réinitialise pour vous — c'est
voulu, car une réinitialisation que chacun pourrait faire lui-même en annulerait tout l'intérêt.

- **Un membre ou un membre du comité exécutif** doit demander à un superadministrateur de
  réinitialiser sa double authentification. Un membre peut ensuite la réactiver avec un nouveau
  téléphone, ou la laisser désactivée — elle est facultative pour lui. Le superadministrateur peut
  réinitialiser n'importe quel compte depuis la fiche du membre : *Administration → Utilisateurs → le membre*, dans le
  panneau **Compte**, où un bouton *Réinitialiser les deux facteurs* se trouve sous l'état des deux
  facteurs du membre. Le panneau indique où en est chaque membre, même s'il n'y a rien à
  réinitialiser : c'est donc aussi là qu'on vérifie si quelqu'un l'a déjà configuré.
- **Un superadministrateur** sans autre superadministrateur pour l'aider est réinitialisé depuis la
  ligne de commande du serveur par la personne qui entretient le site.

Après une réinitialisation, la double authentification est simplement désactivée pour ce compte
jusqu'à ce qu'elle soit reconfigurée — et pour un membre du comité exécutif, la prochaine connexion le guide
pour la reconfigurer.

## La désactiver

Un membre peut la désactiver depuis **votre profil → Compte**. Les superadministrateurs et les
membres du comité exécutif ne peuvent pas la désactiver — elle est obligatoire pour ces rôles — mais ils
peuvent la réinitialiser pour passer à un nouvel appareil.

Dans les deux cas, vous entrez d'abord votre mot de passe et un code valide : faites-le donc pendant que
vous avez encore l'ancien téléphone. Vos autres appareils connectés sont déconnectés.

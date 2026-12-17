# Rédiger les courriels que le site envoie

Chaque courriel envoyé par ce site provient d'un modèle. Il y en a une trentaine, installés pour la
plupart lors de la configuration du site, et vous les modifiez plutôt que de les écrire.

*Administration → Courriels → Modèles.*

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

## Un courriel est fait de trois choses

![L'enveloppe, le corps, et les jetons qui remplissent les détails.](figures/template-parts.svg)

**L'enveloppe** est l'habillage extérieur aux couleurs du club — l'en-tête, le pied de page, les
styles. Elle contient `{{body}}` à l'endroit où va le message, elle est généralement commune et on
y touche rarement. Modifiez-la une fois et tous les courriels qui l'utilisent changent.

**Le corps** est le message : les mots propres à ce courriel-là. C'est la partie que vous modifiez.

**Les jetons** sont les blancs que le site remplit à l'envoi. `{{user.first_name}}` devient le prénom
du membre ; `{{season.name}}` devient la saison. Chaque modèle énumère les jetons qu'il peut
utiliser, car ils proviennent de ce dont le courriel *parle* : un courriel d'adhésion peut nommer le
forfait, un courriel de boutique ne le peut pas.

Les jetons de destinataire comme `{{user.first_name}}` ne fonctionnent que dans un courriel envoyé à
une seule personne. Un courriel de groupe ou une infolettre part à tous à la fois : il ne peut pas
les remplir, et l'envoi d'un courriel qui en contient un est refusé ; ses modèles saluent donc tout le
monde.

Ce qu'un jeton apporte est toujours du texte : un nom qui contient `<b>` arrive tel quel, jamais en
gras. Seuls les listes et les tableaux que le site construit lui-même, comme les articles d'une
commande, sont mis en forme.

Un jeton que le site ne reconnaît pas ne déclenche aucun avertissement. Il arrive dans la boîte de
réception du membre exactement tel que vous l'avez tapé — copiez-les donc depuis la liste plutôt que
de mémoire.

## Les trois sortes

![Chaque sorte atteint un écran différent.](figures/template-kinds.svg)

**Système / transactionnel** — la grande majorité. Une personne, un événement : une inscription
confirmée, un remboursement émis, une invitation envoyée. C'est ce qu'utilisent les déclencheurs, et
le sujet *Les courriels automatiques* explique quand chacun part.

**Infolettre** — assemblée à partir du contenu de la saison sur une période. Elle se comporte assez
différemment pour avoir son propre écran ; voyez *Envoyer une infolettre*.

**Diffusion de groupe** — un message que vous rédigez, envoyé à un groupe de votre choix.

La sorte est fixée à la création du modèle et détermine quels écrans le proposent. Un modèle
système ne paraît pas dans la liste d'envoi à un groupe, et un modèle d'infolettre est le seul à
faire apparaître la case de période.

## Les deux langues

Un modèle porte un objet et un corps **pour chaque langue utilisée par le club**, et les membres
reçoivent celui qui correspond à leur préférence.

Modifier une langue laisse l'autre intacte — et c'est là le piège. Un modèle modifié en anglais
seulement continuera d'envoyer l'ancienne formulation française aux membres francophones, sans que
rien ne vous le signale. Si vous changez l'anglais, changez le français dans la même séance.

Lorsqu'une langue manque tout à fait, le site se rabat sur la langue principale du club plutôt que de ne rien envoyer.
C'est un filet de sécurité, non un plan.

<!-- requires: ai:drafting -->
## Reformuler un modèle

Si votre club a connecté un modèle pour la rédaction (voir [Assistance par IA](/help/ai-assistance)),
le formulaire du modèle a une boîte **Rédiger avec l'IA**. Laissez ses notes vides et **Rédiger le
brouillon** reformule l'objet et le corps par défaut dans toutes les langues : plus simple, avec le
même sens. Ou dites quoi changer — *plus court, et indiquer où se garer*.

Chaque `{{jeton}}` du modèle est conservé, dans toutes les langues. Une reformulation qui en perd
un, ou en ajoute un qui n'existe pas, est refusée et rien n'est rempli : un jeton perdu est une
phrase qui cesse sans bruit de donner le nom du membre ou le lien dont il a besoin. L'enveloppe HTML
n'est jamais envoyée ni modifiée. Les champs sont remplis, pas enregistrés ; relisez les deux
langues, puis appuyez sur Enregistrer.

L'enveloppe a sa propre boîte, **Modifier avec l'IA** : dites ce qui doit changer — *mettre notre adresse
postale dans le pied de page* —, regardez l'aperçu, puis appuyez sur **Utiliser cette modification**.
`{{body}}` est toujours conservé. L'aperçu montre les jetons tels qu'ils sont écrits, et les logiciels de
courriel n'affichent pas tous un message de la même façon ; envoyez-vous-en donc un avant de vous y fier.
<!-- /requires -->

## Désactiver un modèle

Un modèle inactif n'est proposé nulle part et n'est pas envoyé. La désactivation est la bonne façon
de retirer une formulation que vous pourriez vouloir retrouver ; le supprimer casse tout déclencheur
qui le vise, et un déclencheur dont le modèle a disparu ne fait tout simplement rien le moment venu.

## Revenir à l'original

Les modèles sont installés à partir des données initiales du site, et cette copie reste disponible.
Si vous en modifiez un jusqu'à le regretter, la formulation d'origine peut être rétablie en ligne de
commande :

```
bin/cake resync_email_template <slug>
```

Cela rétablit l'objet et le corps dans toutes les langues à partir de la version livrée, en écartant
vos modifications à ce modèle.

Voyez aussi *Les courriels automatiques* et *Envoyer une infolettre, et autres courriels de groupe*.

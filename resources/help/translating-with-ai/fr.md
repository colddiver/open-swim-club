# Traduire avec l'IA

Chaque formulaire dont le texte existe en plusieurs langues affiche une case par langue : d'abord la
première langue du club, puis les autres. Lorsque votre club a branché l'IA pour la traduction, le
formulaire propose aussi de remplir les autres langues à votre place. **Il remplit le formulaire ;
il ne l'enregistre pas.** Vous lisez ce qu'il a écrit, vous le corrigez, puis vous appuyez sur le
bouton Enregistrer du formulaire.

> **Qui peut le faire :** toute personne qui peut ouvrir le formulaire. Les boutons n'apparaissent
> que si un superutilisateur a branché un modèle pour la traduction (voir
> [Assistance IA](/help/ai-assistance)).

## Écrire dans la langue de votre choix

La traduction fonctionne dans les deux sens. Rédigez un formulaire en français et faites remplir
l'anglais, ou l'inverse : chaque champ est traduit à partir d'une langue dans laquelle il a du
texte, d'abord celle dans laquelle vous utilisez le site.

## Remplir les champs vides

Au-dessus du premier champ en plusieurs langues, appuyez sur **Traduire les champs vides**.

- Chaque champ vide dont la ligne a du texte dans une autre langue est traduit et rempli : le
  français à partir de l'anglais, l'anglais à partir du français, selon le côté où vous avez écrit.
- **Un champ qui contient déjà du texte n'est pas touché**, même s'il n'est plus à jour. Ce bouton
  n'écrase jamais ce que vous avez tapé.
- Les adresses web ne sont jamais traduites.

Chaque champ rempli porte la mention *Traduction automatique : à relire avant d'enregistrer*, et le
formulaire indique au-dessus de son bouton Enregistrer que des champs ont été traduits par l'IA.
Relisez chacun d'eux. La mention disparaît dès que vous modifiez le champ ; un champ qui vous
convient tel quel peut simplement être enregistré.

## Traduire de nouveau un champ

Chaque champ a son propre bouton **Traduire** à côté de son libellé. Il traduit ce champ à partir de
l'autre langue même s'il contient déjà du texte, après vous avoir demandé de confirmer : vous
pouvez ainsi repartir de zéro sur une traduction qui ne vous plaît pas. Son infobulle indique la
langue à partir de laquelle il traduit.

## Garder les langues à jour l'une avec l'autre

Lorsque vous modifiez un champ dont l'autre langue est déjà remplie, l'autre champ propose par
exemple **Mettre à jour le texte en anglais selon cette modification**, ou en français si vous avez
modifié l'anglais. Il envoie votre texte avant et après la modification avec la traduction
actuelle, et ne change que ce que votre modification a changé : le reste du texte, que quelqu'un a
choisi, reste tel quel. Relisez le résultat comme n'importe quelle traduction.

## Avant d'enregistrer

Une fois enregistrée, une traduction automatique est une traduction comme une autre : rien ne la
signale plus tard, et la personne qui l'a enregistrée est celle qui l'a vérifiée. Relisez-la donc
d'abord, en gardant ceci en tête :

- **Les noms de personnes, de piscines et de clubs** doivent rester inchangés.
- **Les paramètres et les jetons** comme `{0}` ou `{{member.first_name}}` doivent rester exactement
  tels quels. Open Swim Club refuse une traduction qui en modifie un : si le bouton indique que la
  vérification a échoué, rien n'a été rempli. Réessayez, ou traduisez à la main.
- **Les mots du club.** Un modèle peut appeler une compétition une *rencontre* là où le club dit
  *compétition*. Ajoutez ces mots au glossaire, ci-dessous, et toutes les traductions suivantes les
  utiliseront.

## Le glossaire

*Administration → Site → Glossaire de traduction.* Chaque entrée est un terme du club dans toutes
les langues : *meet* et *compétition*, *heat sheet* et *programme des séries*, le nom de
l'organisme directeur dans chaque langue. Chaque fois qu'un texte à traduire contient un terme, sa
traduction est envoyée avec le texte et la traduction l'utilise. Ajoutez une note lorsqu'un terme
peut être mal compris : « une compétition entre clubs, pas une rencontre sociale ».

## Ce qui est envoyé

Seulement les champs à traduire et les termes du glossaire qu'ils contiennent. Rien d'autre de la
fiche, et aucune donnée des membres. Chaque demande est inscrite dans le journal des appels, sous
*Assistance IA*. Voir [Assistance IA](/help/ai-assistance) pour le fournisseur, les coûts et la façon
de tout désactiver.

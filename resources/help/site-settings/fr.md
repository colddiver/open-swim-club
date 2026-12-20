# Paramètres du site

Un seul écran contenant ce dont tout le site dépend : le nom du club, sa façon d'envoyer des
courriels, d'encaisser de l'argent, et l'adresse où il croit se trouver.

*Administration → Site → Paramètres du site.*

> **Qui peut le faire :** les dirigeants du club et les administrateurs.

La plupart de ces réglages se font une fois à l'installation et ne sont plus touchés. Les
exceptions sont ceux qui cessent de fonctionner en silence, et ceux-là méritent d'être connus.

## Les groupes

**Identité du site** — le nom du club, le titre de l'onglet du navigateur, une description,
l'adresse courriel générale du club, et l'**adresse publique de base**.

Cette dernière n'a rien de cosmétique. Chaque lien que le site met dans un courriel en est construit
: une réinitialisation de mot de passe, une invitation à compléter une inscription, un retour vers un
paiement. Pointez-la vers la mauvaise adresse et le site continue de fonctionner parfaitement pour
qui s'y trouve déjà, tandis que chaque lien envoyé par courriel expédie les gens ailleurs. C'est le
réglage qu'il vaut le plus la peine de vérifier après un déménagement ou un changement de nom. Seul un
superutilisateur le voit.

**Localisation** — fuseau horaire, devise, langues offertes par le site, pays et province du club. La
liste des langues détermine les traductions offertes aux membres et les champs de langue qui
apparaissent quand vous modifiez du contenu.

**Courriel (SMTP)** — le serveur de courriel par lequel le site envoie, avec un nom d'utilisateur et
un mot de passe. Seul un superutilisateur voit cet onglet : les réinitialisations de mot de passe y
passent, et qui le modifierait pourrait s'emparer de n'importe quel compte.

**Paiements (Stripe)** — la clé publiable, la clé secrète et la clé de signature du webhook, ainsi
que les clés de test facultatives décrites sous *Faire des essais sans que l'argent bouge*.

**Temps de natation** — un simple interrupteur déterminant si les membres peuvent relier leur compte
à un service de natation et importer leurs propres temps. Voyez *Importer des temps depuis un
service de natation*.

**Natation** — la règle des groupes d'âge, et si les nageurs peuvent corriger, avant de payer, les
inscriptions aux compétitions que le club a faites pour eux. Ce réglage est désactivé tant que vous ne l'activez pas.

## Les secrets sont chiffrés, et cela a une conséquence

![Un secret enregistré peut être remplacé, jamais relu.](figures/secret-fields.svg)

Le mot de passe SMTP et les clés Stripe sont chiffrés avant d'être enregistrés. L'écran indique
qu'une valeur est définie, jamais laquelle.

Il n'existe donc pas de « voir quel est le mot de passe » — seulement le remplacer. Si vous ignorez
si la bonne clé s'y trouve, recollez la clé plutôt que d'essayer de confirmer l'ancienne.

## Les avertissements du panneau d'administration

Le panneau vérifie trois choses et le signale quand elles ne vont pas, car chacune échoue en silence
autrement.

**Le courriel n'est pas configuré** — rien de ce que le site envoie n'arrivera. Aucune erreur ne
parvient au membre ; le courriel n'apparaît tout simplement jamais.

**Les paiements ne sont pas configurés** — les membres ne peuvent pas payer en ligne.

**Les notifications de paiement sont incomplètes** — le plus subtil des trois. Les paiements
fonctionnent toujours, mais le site n'est pas informé de ce qu'il advient de l'argent ensuite :
remboursements faits dans le tableau de bord du fournisseur, frais de traitement, rétrofacturations.
La carte **Vérification du webhook** de cet écran teste la liaison auprès du fournisseur et propose
de la réparer. Voyez *Les paiements : la trace de chaque dollar* pour ce que coûte cet écart.

### Vérifier que les clés fonctionnent, avant qu'un membre ne le découvre

Enregistrer les clés Stripe ne prouve rien en soi : une clé révoquée, ou copiée du mauvais compte,
s'enregistre exactement comme une bonne. La carte **Vérification de la liaison**, sous la section
Paiements, interroge directement le fournisseur, sans rien facturer. Elle confirme que la clé
secrète est acceptée et nomme le compte qu'elle ouvre ; que ce compte est autorisé à encaisser des
paiements et à recevoir des versements (le fournisseur peut couper l'un ou l'autre sous une clé
pourtant valide) ; que le compte règle dans la devise facturée par ce site ; et que la clé publiable
est présente et du même côté — **LIVE** ou **TEST** — que la clé secrète. Ce dernier point compte
plus qu'il n'y paraît : une clé publiable de test à côté d'une clé secrète en direct passe toutes
les vérifications côté serveur et n'échoue qu'à l'ouverture du formulaire de paiement. Appuyez sur
**Relancer la vérification** après avoir changé une clé ; sinon la réponse est conservée une heure.

Une chose ne peut pas se vérifier en interrogeant : la *clé de signature* du webhook. Le
fournisseur ne la montre qu'une fois. La preuve tient plutôt dans **Dernier événement reçu** — le
moment où un véritable événement a passé la vérification pour la dernière fois — et dans le nombre
d'événements refusés depuis. Une série de refus signifie que la clé enregistrée est mauvaise ;
**Remplacer le webhook** en émet une nouvelle et l'enregistre.

La clé de géocodage et les réglages de courriel ont chacun leur propre vérification, et toutes deux
ne s'exécutent que sur demande. **Tester la clé de géocodage** envoie une recherche d'adresse au
fournisseur — elle coûte une requête dans le forfait de la clé, d'où le choix de ne pas la lancer à
chaque ouverture de la page — et indique si la clé a été acceptée, refusée, à court de quota, ou si
le fournisseur était injoignable. **M'envoyer un message d'essai** envoie un court courriel par les
réglages SMTP enregistrés à votre propre adresse, et à aucune autre ; en cas d'échec, la plainte du
serveur de courriel lui-même est affichée, ce qui distingue un mauvais mot de passe d'un port
bloqué. Les deux utilisent les réglages tels qu'enregistrés en dernier : enregistrez un changement
avant de le tester.

Chaque avertissement mène ici, et chacun disparaît quand la chose est réellement réglée, non quand
elle est écartée.

## Faire des essais sans que l'argent bouge

Le processeur de paiement a un **mode test**, avec ses propres clés (`pk_test_…`, `sk_test_…`) et
une carte de test, `4242 4242 4242 4242`, qui paie n'importe quoi sans rien débiter à personne. Le
site s'en sert de deux façons.

**Le site entier comme bac à sable.** Mettez les clés de test dans les champs de clés habituels, et
chaque paiement par carte du site est fictif : les inscriptions à la saison, les commandes de la
boutique et les inscriptions aux compétitions passent, sont enregistrées et figurent dans les
finances exactement comme de vraies, sans que l'argent bouge. C'est la façon d'essayer le site
avant sa mise en service, ou de montrer à un club comment il fonctionne. L'en-tête de
l'administration affiche **Bac à sable : aucun argent ne bouge** tant que cela dure, et la
vérification du webhook ci-dessus fonctionne avec les clés de test comme avec les vraies. Passez aux
clés réelles avant que les membres paient quoi que ce soit de réel : sur un site qui encaisse de
vrais paiements, des clés de test déclenchent un avertissement à l'enregistrement, car chaque
paiement d'un membre semblerait alors réussir sans rien derrière.

**Une compétition répétée sur un site réel.** Une compétition test (voir *Fichiers
d'inscriptions*) est payée dans le bac à sable pendant que tout le reste du site demeure réel.
Elle a besoin de la **clé de paiement test** et de la **clé publiable de paiement test**, dont se
sert aussi le paiement test ci-dessus, et ses paiements sont tenus à l'écart de tous les montants.
La carte **Webhook du bac à sable** enregistre une seconde adresse auprès du mode test du
processeur, pour que le site soit informé de ces paiements comme des vrais ; appuyez sur
**Enregistrer le webhook du bac à sable** une fois les deux clés de test enregistrées. Sur un site
qui est déjà un bac à sable, la carte indique qu'il n'est pas nécessaire.

Seules les compétitions peuvent être répétées ainsi. Une inscription à la saison ou une commande de
la boutique faite sur un site réel est réelle, quelle que soit la carte qui la paie.

## Les versions de la politique de confidentialité

*Administration → Site → Politique de confidentialité.*

La politique de confidentialité du club, tenue sous forme d'une suite de versions plutôt que d'un
document modifiable — pour que la version acceptée par un membre reste lisible après un changement.
Ajoutez une version quand la politique change ; ne modifiez pas l'ancienne.

L'assistance IA (brancher un modèle, et ce qui peut lui être envoyé) a son propre écran, réservé
aux superutilisateurs : voyez *L'assistance IA*.

Voyez aussi *Rédiger les courriels que le site envoie* et *Les sauvegardes, et les outils pour quand
quelque chose cloche*.

<?php
/**
 * Seed data for the privacy_policies table.
 *
 * The table has a single translatable field: description (HTML).
 * Locale-prefixed keys (en_description, fr_description) are resolved
 * by AppSeed::buildTranslations() into content_translations rows.
 *
 * Only one policy is seeded — it serves as the default "latest" policy
 * returned by PrivacyPoliciesTable::findLatest(). Admins can add newer
 * versions through the admin panel without touching this seed.
 */
return [
    [
        'en_description' => <<<'HTML'
<h2>Privacy Policy</h2>
<p><em>Last updated: {{site.year}}</em></p>

<p>{{site.name}} ("we", "us", or "our") is committed to protecting the privacy and security of your personal information. This Privacy Policy describes how we collect, use, disclose, and safeguard your personal information in accordance with Canada's <em>Personal Information Protection and Electronic Documents Act</em> (PIPEDA) and, where applicable, the European Union <em>General Data Protection Regulation</em> (GDPR).</p>

<h3>1. Information We Collect</h3>
<p>We may collect the following personal information when you register as a member or use our services:</p>
<ul>
  <li>Full name, date of birth, and gender</li>
  <li>Contact information (email address, phone number, mailing address)</li>
  <li>Emergency contact information</li>
  <li>Membership and payment history</li>
  <li>Swim meet registrations and competitive results</li>
  <li>Photographs taken at club events</li>
</ul>

<h3>2. How We Use Your Information</h3>
<p>We use your personal information to:</p>
<ul>
  <li>Administer memberships and club registrations</li>
  <li>Register members for swim meets and competitions</li>
  <li>Communicate club news, schedules, and updates</li>
  <li>Process fees and maintain financial records</li>
  <li>Meet legal and regulatory obligations</li>
</ul>

<h3>3. Disclosure to Swimming Sanctioning Bodies</h3>
<p>As a registered swim club, we are required to share certain member information (including name, date of birth, gender, and competitive results) with provincial and national swimming sanctioning bodies (such as our provincial swimming association and Swimming Canada) for the purpose of membership registration, competition licensing, athlete ranking, and insurance purposes. By becoming a member of {{site.name}}, you consent to this disclosure.</p>

<h3>4. Data Sharing and Third Parties</h3>
<p>We do not sell, trade, or otherwise transfer your personal information to unrelated third parties except as described in this Policy or as required by law. We may engage trusted service providers who assist us in operating our website or conducting our activities, provided that those parties agree to keep your information confidential.</p>

<h3>5. Data Retention</h3>
<p>We retain personal information only as long as necessary to fulfil the purposes for which it was collected, or as required by applicable law. Membership records may be retained for a minimum of seven (7) years for financial audit purposes.</p>

<h3>6. Your Rights</h3>
<p>Depending on your jurisdiction, you may have the right to:</p>
<ul>
  <li>Access the personal information we hold about you</li>
  <li>Correct inaccurate or incomplete information</li>
  <li>Request deletion of your personal information (subject to legal retention requirements)</li>
  <li>Withdraw consent, where processing is based on consent</li>
  <li>Lodge a complaint with your relevant data protection authority</li>
</ul>
<p>To exercise any of these rights, please contact us at the email address listed on our <a href="/contact">Contact page</a>.</p>

<h3>7. Security</h3>
<p>We implement reasonable administrative, technical, and physical safeguards to protect your personal information against unauthorized access, disclosure, alteration, or destruction.</p>

<h3>8. Cookies and Website Usage</h3>
<p>Our website may use session cookies to maintain your login state. We do not use tracking or advertising cookies.</p>

<h3>9. Changes to This Policy</h3>
<p>We may update this Privacy Policy from time to time. The revised policy will be posted on this page with an updated date. Continued use of our services after changes are posted constitutes your acceptance of the revised policy.</p>

<h3>10. Contact Us</h3>
<p>If you have questions or concerns about this Privacy Policy or our privacy practices, please contact us via our <a href="/contact">Contact page</a>.</p>
HTML,
        'fr_description' => <<<'HTML'
<h2>Politique de confidentialité</h2>
<p><em>Dernière mise à jour : {{site.year}}</em></p>

<p>{{site.name}} (« nous » ou « notre club ») s'engage à protéger la confidentialité et la sécurité de vos renseignements personnels. La présente politique de confidentialité décrit la façon dont nous recueillons, utilisons, divulguons et protégeons vos renseignements personnels conformément à la <em>Loi sur la protection des renseignements personnels et les documents électroniques</em> (LPRPDE) du Canada et, le cas échéant, au <em>Règlement général sur la protection des données</em> (RGPD) de l'Union européenne.</p>

<h3>1. Renseignements que nous recueillons</h3>
<p>Nous pouvons recueillir les renseignements personnels suivants lorsque vous vous inscrivez comme membre ou utilisez nos services :</p>
<ul>
  <li>Nom complet, date de naissance et genre</li>
  <li>Coordonnées (adresse courriel, numéro de téléphone, adresse postale)</li>
  <li>Coordonnées d'une personne à contacter en cas d'urgence</li>
  <li>Historique des adhésions et des paiements</li>
  <li>Inscriptions aux compétitions de natation et résultats</li>
  <li>Photographies prises lors des activités du club</li>
</ul>

<h3>2. Utilisation de vos renseignements</h3>
<p>Nous utilisons vos renseignements personnels pour :</p>
<ul>
  <li>Gérer les adhésions et les inscriptions au club</li>
  <li>Inscrire les membres aux compétitions de natation</li>
  <li>Communiquer des nouvelles, des horaires et des mises à jour</li>
  <li>Traiter les paiements et tenir des registres financiers</li>
  <li>Respecter nos obligations légales et réglementaires</li>
</ul>

<h3>3. Divulgation aux organismes de réglementation de la natation</h3>
<p>En tant que club de natation affilié, nous sommes tenus de partager certains renseignements sur nos membres (notamment le nom, la date de naissance, le genre et les résultats de compétition) avec les organismes provinciaux et nationaux de réglementation de la natation (tels que notre association provinciale de natation et Natation Canada), à des fins d'inscription, d'accréditation, de classement des athlètes et d'assurance. En devenant membre de {{site.name}}, vous consentez à cette divulgation.</p>

<h3>4. Partage des données avec des tiers</h3>
<p>Nous ne vendons, n'échangeons ni ne transférons vos renseignements personnels à des tiers non liés, sauf dans les cas décrits dans la présente politique ou exigés par la loi. Nous pouvons faire appel à des fournisseurs de services de confiance qui nous aident dans l'exploitation de notre site Web ou la conduite de nos activités, à condition que ces parties s'engagent à maintenir la confidentialité de vos renseignements.</p>

<h3>5. Conservation des données</h3>
<p>Nous conservons les renseignements personnels uniquement aussi longtemps que nécessaire aux fins pour lesquelles ils ont été recueillis ou que la loi l'exige. Les dossiers d'adhésion peuvent être conservés pendant au moins sept (7) ans à des fins de vérification financière.</p>

<h3>6. Vos droits</h3>
<p>Selon votre juridiction, vous pouvez avoir le droit :</p>
<ul>
  <li>D'accéder aux renseignements personnels que nous détenons à votre sujet</li>
  <li>De corriger des renseignements inexacts ou incomplets</li>
  <li>De demander la suppression de vos renseignements personnels (sous réserve des obligations légales de conservation)</li>
  <li>De retirer votre consentement, lorsque le traitement est fondé sur le consentement</li>
  <li>De déposer une plainte auprès de l'autorité de protection des données compétente</li>
</ul>
<p>Pour exercer l'un de ces droits, veuillez nous contacter à l'adresse courriel indiquée sur notre <a href="/contact">page Contact</a>.</p>

<h3>7. Sécurité</h3>
<p>Nous mettons en œuvre des mesures de protection administratives, techniques et physiques raisonnables pour protéger vos renseignements personnels contre tout accès, divulgation, modification ou destruction non autorisés.</p>

<h3>8. Témoins et utilisation du site Web</h3>
<p>Notre site Web peut utiliser des témoins de session pour maintenir votre état de connexion. Nous n'utilisons pas de témoins de suivi ou publicitaires.</p>

<h3>9. Modifications de la présente politique</h3>
<p>Nous pouvons mettre à jour la présente politique de confidentialité de temps à autre. La politique révisée sera publiée sur cette page avec une date de mise à jour. L'utilisation continue de nos services après la publication des modifications vaut acceptation de la politique révisée.</p>

<h3>10. Contactez-nous</h3>
<p>Si vous avez des questions ou des préoccupations concernant la présente politique de confidentialité ou nos pratiques en matière de confidentialité, veuillez nous contacter via notre <a href="/contact">page Contact</a>.</p>
HTML,
    ],

];

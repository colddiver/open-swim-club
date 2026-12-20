# Site settings

One screen holding the things the whole site depends on: what the club is called, how it sends
email, how it takes money, and where it thinks it lives.

*Admin → Site → Site Settings.*

> **Who can do this:** club executives and administrators.

Most of these are set once when the site is installed and never touched again. The exceptions are
the ones that stop working silently, and those are worth knowing.

## The groups

**Site Identity** — the club's name, the browser tab title, a description, the club's generic email
address, and the **Public Base URL**.

That last one is not cosmetic. Every link the site puts in an email is built from it: a password
reset, an invitation to complete a registration, a link back to a payment. Point it at the wrong
address and the site keeps working perfectly for anybody already on it, while every emailed link
sends people somewhere else. It is the setting most worth checking after a move or a rename. Only a
superuser sees it.

**Localisation** — timezone, currency, the languages the site offers, and the club's country and
province. The languages list decides which translations the site offers members and which language
fields appear when you edit content.

**Email (SMTP)** — the mail server the site sends through, with a username and password. Only a
superuser sees this tab: a password reset travels through it, so whoever changes it could take over
any account.

**Payments (Stripe)** — the publishable key, the secret key, and the webhook signing secret, and the
optional test keys described under *Trying things out without moving money*.

**Swim Times** — a single switch for whether members may link their account to a swim service and
import their own times. See *Importing times from a swim service*.

**Swimming** — the age-group policy, and whether swimmers may correct the meet entries the club made for them
before they pay. That one is off until you turn it on.

## Secrets are encrypted, and that has a consequence

![A stored secret can be replaced but never read back.](figures/secret-fields.svg)

The SMTP password and the Stripe keys are encrypted before they are stored. The screen shows that a
value is set, never what it is.

So there is no "check what the password is" — only replace it. If you are unsure whether the right
key is in there, paste the key in again rather than trying to confirm the old one.

## The warnings in the admin panel

The panel checks three things and says so when they are not right, because each fails silently
otherwise.

**Email is not configured** — nothing the site sends will arrive. No error reaches the member; the
email simply never appears.

**Payments are not configured** — members cannot pay online.

**The payment notifications are incomplete** — the most subtle of the three. Payments still work,
but the site is not told what happens to the money afterwards: refunds made in the provider's
dashboard, processing fees, chargebacks. The **Webhook check** card on this screen tests the
connection against the provider and offers to repair it. See *Payments: the record of every dollar*
for what the gap costs.

### Checking the keys work, before a member finds out

Saving the Stripe keys proves nothing on its own: a key that has been revoked, or copied from the
wrong account, saves exactly like a good one. The **Connection check** card under the Payments
section asks the provider directly, and nothing is charged. It confirms the secret key is accepted
and names the account it opens; that the account is allowed to take payments and receive payouts
(the provider can switch either off underneath a valid key); that the account settles in the
currency this site charges in; and that the publishable key is present and on the same side —
**LIVE** or **TEST** — as the secret key. That last one matters more than it looks: a test
publishable key next to a live secret key passes every server-side check and fails only when the
payment form opens. Press **Run check now** after changing any key; otherwise the answer is kept
for an hour.

One thing cannot be checked by asking: the webhook *signing secret*. The provider shows it once and
never again. The evidence instead is **Last event received** — when a real event last passed
verification — and a count of events refused since. A run of refused events means the stored
secret is wrong; **Replace the webhook** issues a fresh one and saves it.

The geocoding key and the email settings each have a check of their own, and both run only when
pressed. **Test the geocoding key** sends one address lookup to the provider — it costs one request
against the key's plan, which is why it is not run every time the page opens — and reports whether
the key was accepted, refused, out of quota, or the provider unreachable. **Send me a test message**
sends a short email through the saved SMTP settings to your own address, and nobody else's; if it
fails, the mail server's own complaint is shown, which tells a wrong password from a blocked port.
Both use the settings as last saved, so save a change before testing it.

Each warning links here, and each disappears when the thing is actually fixed rather than when it
is dismissed.

## Trying things out without moving money

The card processor has a **test mode**, with its own keys (`pk_test_…`, `sk_test_…`) and a test
card, `4242 4242 4242 4242`, that pays for anything and charges nobody. The site uses it in two
ways.

**The whole site as a sandbox.** Put the test keys in the ordinary key fields, and every card
payment on the site is make-believe: season registrations, store orders and meet entries all go
through, are recorded, and show in the finances exactly as real ones would, and no money moves.
This is the way to try the site before it goes live, or to show a club how it works. The admin
header says **Sandbox: no money moves** for as long as it lasts, and the webhook check above works
with the test keys as it does with live ones. Switch to the live keys before members pay for
anything real: on a site that does, test keys are warned about when they are saved, because every
member's payment would then appear to succeed with nothing behind it.

**One meet rehearsed on a live site.** A test meet (see *Entry files*) is paid on the sandbox
while everything else on the site stays real. It needs the **test-payment key** and the
**test-payment publishable key**, which the test payment above uses too, and its payments are kept
out of every money figure. The **Sandbox webhook** card registers a second address with the
processor's test mode, so the site hears about those payments as it does about real ones; press
**Register the sandbox webhook** once the two test keys are saved. On a site that is already a
sandbox, the card says it is not needed.

Only meets can be rehearsed this way. A season registration or a store order made on a live site is
real, whatever card pays for it.

## Privacy releases

*Admin → Site → Privacy Policy.*

The club's privacy policy, kept as a series of releases rather than one editable document — so the
version a member agreed to stays readable after the policy changes. Add a release when the policy
changes; do not edit the old one.

AI assistance (connecting a model, and what it may be sent) has a screen of its own, for
superusers: see *AI assistance*.

See also *Writing the emails the site sends* and *Backups, and the tools for when something is
wrong*.

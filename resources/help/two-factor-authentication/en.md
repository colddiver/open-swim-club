# Two-factor authentication

Two-factor authentication (2FA) adds a second step to signing in: after your password, a six-digit
code from an app on your phone that changes every thirty seconds. Even someone who learns your
password cannot get in without the phone in your pocket.

> **Who can do this:** everyone. It is **required** for administrators and superusers, and
> **optional** for members.

## What you need

A free authenticator app on your phone — Google Authenticator, Microsoft Authenticator, or the one
built into a password manager like 1Password all work. Any of them will do; you only need one.

## Turning it on

![Scan the code once, then the app makes a fresh code whenever you sign in.](figures/two-factor-setup.svg)

- **Members** turn it on from **your profile → Account → Turn on two-factor**. You will see a QR
  code; scan it with your authenticator app, then type the six-digit code the app shows to confirm
  the two agree. From then on, each sign-in asks for a code.
- **Administrators and superusers** do not have a choice — the first time you sign in after it is
  switched on, the same QR-code screen appears and you set it up there before you can go on. The
  accounts that can change the club's data and money are the ones that most need the second lock.

## Signing in afterwards

Enter your password as usual, then, on the next screen, the current six-digit code from your app.
Codes change every thirty seconds; if one is rejected, wait for the next and enter that.

## If you lose your phone

You will not be able to produce a code, so you will need someone to reset it for you — this is
deliberate, because a reset anyone could do themselves would defeat the point.

- **A member** should ask an administrator to reset their two-factor. Once reset, you can turn it on
  again with a new phone (or leave it off — it is optional for you).
- **An administrator** should ask a superuser, who resets it from the member's own record: *Admin
  → Users → the member*, in the **Account** panel, where a *Reset two-factor* button sits under the
  member's two-factor state. The panel says where every member stands whether or not there is
  anything to reset, so it is also the place to check whether somebody ever set it up.
- **A superuser** with no other superuser to help is reset from the server command line by whoever
  maintains the site.

After a reset, two-factor is simply off for that account until it is set up again — and for an
administrator, the next sign-in walks them through setting it up afresh.

## Turning it off

A member can turn it off from **your profile → Account**. Administrators and superusers cannot turn
it off — it is required for those roles — but they can reset it to move to a new device.

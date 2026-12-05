# Change history: who changed what, and when

Every change made through the site is kept — the record it touched, the person who made it, the
moment, and the values before and after. When a membership is suddenly marked paid, a practice has
moved, or a setting is not what it was, this is where the answer is.

> **Who can do this:** club executives and administrators. Nothing here can be edited; it is a
> record of what happened, not a place to change it.

## Where it is

*Admin → Site → Change History.*

The page opens on the last seven days. Five figures at the top say how busy the site has been in
the window: changes in all, then how many were records created, updated and deleted, and how many
different people made them.

## Narrowing it down

The filters answer the questions people actually ask:

- **Window** — the last day, week, month, quarter or year.
- **Table** — only the kind of record you care about: memberships, payments, practices, site
  settings. The list offers only the tables somebody changed in the window, so a choice never
  leads to an empty page.
- **Person** — everything one person did. The list is the people who changed something in the
  window.
- **Change** — only what was created, only what was updated, or only what was deleted.
- **Record** — one record by its number, when you already know which one you are looking at.

Each row shows up to three of the fields that changed, before → after. **History** opens
everything that ever happened to that one record, oldest at the bottom, each change with every
field it touched.

## What "impersonated" means

When an administrator signs in as somebody else to see the site as they see it, any change they
make is recorded under that person's name with an **impersonated** badge beside it, and the
administrator's own identity is kept with the entry. Nobody can do something in another person's
name without it showing.

## What is not here

- **Bulk imports** — swim times pulled from a results service, club records fetched from the
  governing body, meet results. They write hundreds of rows in one go and would bury everything
  else; the import's own screen says who ran it and when.
- **Work done from the command line** — migrations, seeds, the importers an administrator runs
  on the server. There is no signed-in person to credit.
- **Credentials** — passwords and sign-in tokens are never written here. A site setting that
  holds a secret (a payment key, a mail password) is recorded as having changed, with the value
  hidden.
- **Timestamps and stamps** — `created`, `modified` and the who-did-it columns say nothing the
  entry does not already say.

## How long it is kept

For now, indefinitely. The rows are small, and a season of ordinary use adds a few thousand.
When the table has grown enough to matter, a yearly archive to the backups directory is the plan.

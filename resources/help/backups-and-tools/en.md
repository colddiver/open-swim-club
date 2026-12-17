# Backups, and the tools for when something is wrong

Four screens nobody reads until they need one badly. Read this before that day.

> **Who can do this:** administrators. These screens can destroy the club's data, and two of them
> do it in one press.

## Backups

*Admin → Site → Backup & Restore.*

**Create Backup** produces a single `.zip` holding three things: a full dump of the database, the
media library, and uploaded files. That is the whole site — take one and you can rebuild.

![A backup holds all three, and a restore replaces all three.](figures/backup-contents.svg)

Backups are listed on the screen and can be downloaded. **Download one.** A backup stored only on
the machine you are backing up is not a backup; it is a copy of the thing that will be lost with it.

Take one before anything large: a season being generated, a bulk import, an upgrade, a restore.

## Restoring

**Restore from Backup** takes an uploaded `.zip`, validates it first, and then — on a separate
confirmation, with a checkbox you have to tick — replaces the live database and every asset with
what is in the file.

Everything since that backup is gone from the site. Registrations, payments, times, attendance. There
is no undo button, only the copy saved just before (below).

If the database part fails, the restore stops there. The uploaded files are not touched, and the
message says whether the database was changed. If it was, it is part backup and part what was there:
restore a complete backup before anybody uses the site.

That is why **the site as it is now is saved first**, under **Stored Backups**, and the message names
the file. To go back to it, press **Restore** beside it. If it cannot be saved, the
restore does not start. Untick the box only then, when you need to restore anyway: the disk is full,
say, or the database is too damaged to copy. Saved backups stay until you press **Delete**
beside them, and each takes about as much room as the site, so clear out the old ones.

The screen says how large a file the server takes.

One option is worth understanding: **delete assets that are not in the backup** makes the site an
exact copy of the file. Leave it unticked and files uploaded since the backup survive, which is
usually what you want when you are recovering a database mistake rather than rebuilding a machine.

## The database screen

*Admin → Site → Database.*

Sharper tools, for when you know exactly what you are doing. Four tabs, and nothing on one of them
affects another — the screen remembers which you were last on.

**Export** dumps the database. The whole thing in one button, or, underneath, the tables you pick,
each with or without its data. Useful for handing a developer a copy without the members' personal
details.

**Run an SQL Script** executes every statement in a `.sql` file you upload. That is a whole backup
being restored over the top of the club's data, or a file of `INSERT`s adding a season recovered
from a spreadsheet — the screen does not know or care which, so read the file first. If a statement
fails, the ones before it are undone and the database is as it was. A file that creates or drops
tables is the exception, and a whole backup does: what ran before the failure stays, and the message
says so.

**SQL Editor** runs a statement directly. There is nothing between what you type and the data: a
`DELETE` without a `WHERE` is executed exactly as written. One statement at a time.

**Reset Site** empties the club's data and starts again. It exists for setting up a new club, not
for tidying. Set the site up again from the same browser: from another one, the setup screen asks for a
code kept in a file on the server.

The server's error log keeps who used each of these tools, and when.

If you find yourself here to fix something, take a backup first — and prefer the ordinary screens
if they can do the job at all, because they check things this screen does not.

## Impersonation

This moved: it is *Admin → User Management → Impersonation*, and it is **superusers only**.

There are two tools there. **Signing in as another member** answers "why does it not work for
*her*?", which is the question that actually gets asked — and the answer is usually that person's
own data rather than their role. **Role override** answers the different question "what does a coach
see?", and only appears on a development copy of the site, because changing your own roles with
nothing on screen to say so is not something to have in production.

*Accounts and who can do what* covers both.

## System info

*Admin → Site → System Info.*

Versions, configuration, what the server can do. Nothing to change here; it is what to read from
when reporting a problem, and where to confirm the site is running the version you think you
deployed.

See also *Site settings* and *Reporting a problem*.

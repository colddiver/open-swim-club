# Closing the loop automatically

When somebody reports a problem and the fix ships, they should hear about it. That last step is the
one that gets skipped — not through carelessness, but because by the time the fix is deployed the
report is three weeks old and nobody is looking at it.

This is how a build or a deployment does it instead.

## What it is

A small API under `/feedback/api`, authenticated with a token you issue on the
**[API tokens](/feedback/triage/tokens)** page. A deployment script calls it when a fix goes out;
the report moves to *Released*, a note naming the version is added, and the person who reported it
is told. Nobody has to remember.

Only somebody who can triage feedback can issue a token — handing out a credential that can close a
report is at least as consequential as closing one by hand.

There is a by-hand version of this already: the triage queue's **Awaiting release** filter lists
everything fixed but not yet out, and one press releases the lot with a version note. The API is
the same act, done by the deployment that actually shipped it — so nobody has to remember which
reports went out in which version.

## Issuing a token

Give it a name you will recognise later, tick only what it needs, and optionally set a date for it
to stop working.

**The token is shown once.** It is stored as a fingerprint rather than as itself, so there is no way
to look it up again — not for you, not for an administrator, not for anybody who reads the database.
Copy it into wherever it is going to live before you leave the page. If it is lost, withdraw it and
issue another; that is cheaper than the alternative, which is a secret that can be recovered by
anyone who can read a backup.

## What to let it do

| Scope | What it allows |
|---|---|
| `reports:read` | Read a report's narrative, status and history |
| `reports:status` | Move a report between statuses, including closing one with a reason |
| `reports:note` | Add a note, either to the reporter or internally |
| `reports:resolution` | Record what was actually done |

Give a token only what it needs. A deployment that can move a report to *Released* does not need to
be able to decline one, and if that token ever leaks the difference matters.

Three things no token can do, whatever you tick: **publish a report to the public board**, **read a
screenshot**, and **delete anything**. Whether a complaint is aired is an editorial judgement rather
than a deployment step, and a screenshot is a picture of whatever the reporter had on their screen
at the time.

## Withdrawing one

**Withdraw** on the tokens page stops it immediately. It cannot be undone — a credential that might
have leaked is replaced, not switched back on once the fuss dies down. The row stays in the list so
that a report whose history says a machine changed it still names which one.

The list shows when each token was last used, which is usually how you find the one nobody needs
any more.

## Calling it

The token goes in an `Authorization` header. It is never accepted in the address, because an
address ends up in server logs, in browser history, and in the referrer of whatever gets clicked
next.

```
POST /feedback/api/reports/FB-0412/released
Authorization: Bearer fbk_…
Content-Type: application/json

{"version": "1.4.2"}
```

A report can be named either way round — `FB-0412` or `412`. The first is what the application shows
people and what tends to end up written in a commit message.

The other three calls follow the same shape:

| Call | What it does |
|---|---|
| `GET /feedback/api/reports/{ref}` | Read one |
| `POST /feedback/api/reports/{ref}/status` | Move it — takes `status`, `note` where a reason is required, and `decline_reason` for a decline |
| `POST /feedback/api/reports/{ref}/released` | The one above, for the common case — takes `version` |
| `POST /feedback/api/reports/{ref}/note` | Add a note — `internal: true` keeps it from the reporter |

## Things worth knowing before you script it

**Running the same call twice is fine.** A retried deployment that releases an already-released
report gets a success, not an error, and does not add a second note. A build that fails because it
succeeded twice is a build people learn to ignore.

**Closing still has to say why.** *Declined*, *Duplicate* and *Cannot reproduce* need a `note`, from
a script exactly as from a person, because that sentence is the answer the reporter reads. A call
without one is refused and nothing moves.

**A decline can also say which kind of no it is.** `decline_reason` is optional, and is one of
`needs_detail`, `already_exists`, `works_as_intended`, `out_of_scope`, `not_feasible` or `superseded`.
Anything else is refused with that list, and nothing moves. The sentence goes in `note`.

**The history says which machine did it.** Changes made this way are recorded against the token's
name, so a report's history distinguishes what a person decided from what a pipeline did.

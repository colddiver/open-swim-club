# Reporting a problem, or asking for something

If something in this application is broken, badly worded, awkward, or missing, there is a button for
saying so on the page it happened on. It goes to the people who maintain the site, and you get a
reference so you can follow it.

> **Who can do this:** anyone signed in.

## Where the button is

![The button, the four choices, and the reference you come away with.](figures/report-flow.svg)

**Bottom right of the page**, as a small *Report a problem* button. It is not on every page — it
appears on the screens where you are being asked to enter something (registering, paying, entering a
meet, buying from the store), on every page of the admin panel, and on the coaching screens.

It opens in a **new tab** on purpose, so the page you are reporting about stays open beside the form
and you can look at it while you write.

## Choosing what kind

Four choices, in plain language, because "bug" and "enhancement" are developer words and picking
between them should not be your problem:

| | |
|---|---|
| **Something is broken** | It does not work, shows an error, or shows the wrong information |
| **The wording is wrong** | A translation is inaccurate, awkward or missing |
| **Something could work better** | It works, but it is slower or more confusing than it should be |
| **Something is missing** | The application cannot do something you need |

Each one asks its own questions. A broken thing is asked what you expected instead; a wording
problem is asked to quote the exact phrase.

## Writing something useful

The form asks a few short questions rather than one big box, and answering them plainly is enough.
The difference between a report somebody can act on and one that needs a conversation first is
usually four sentences:

> **Instead of:** "The dates are wrong."
>
> **Try:** "I changed the completion date to a later date and pressed Save. The page reloaded and
> the summary at the top still showed the old date. I expected it to show what I had just saved."

Name the field, what you entered, what you pressed, what appeared, and what you expected instead.
That is usually enough to reproduce it without asking you anything.

For a wording problem, **quote the phrase exactly as it appears on screen**. One phrase that can be
searched for is worth more than a description of where it is.

## Attaching a picture

Take a screenshot before you open the form — PrtScn on Windows, Command-Shift-4 on a Mac — then
press **Ctrl+V** anywhere on the form. It attaches. You can also choose a file.

This is worth doing for anything visual. A picture of the screen answers questions nobody has
thought to ask yet.

Screenshots are visible to the administrators handling your report and to nobody else.

## What is attached automatically

The page you came from, the language you were reading in, your browser and window size, and which
version of the application you were on. The form shows you the list, and asks whether your report is
really about that page — say no if it is a general suggestion you happened to think of somewhere.

**Nothing you typed into the page is captured.**

### What the page's console showed

When you use the **Report a problem** button, the page also hands over what your browser recorded
while you were on it:

- **errors** — a script that failed, a picture or file that would not load, content the browser
  blocked;
- **warnings and errors the page wrote to the browser's console**;
- **requests that failed, took a second or more, or were still waiting** when you clicked, with how
  long each took.

It is what a developer would otherwise ask you to open the browser's developer tools for, and it is
often the whole answer to "why is this slow" or "why did nothing happen".

The form shows it as **What the page's console and requests showed**, with a count. Open **See what
will be sent** to read every line before you send. It is ticked by default; untick it to leave all
of it out. The addresses of slow requests can include what you typed into a search box, which is the
one way something you typed can travel with it.

It is not there when you open the form some other way, when your browser does not allow sites to
store data, or more than an hour after you clicked. Web addresses are cleaned the same way as the
page address: anything that looks like a password, key or token is removed before it is stored.

## After you send it

You get a **reference** — *FB-0042* — on a page of its own. Keep it: it is how you find the report
again, and what to quote if you ask about it.

- **What I have reported** shows everything you have sent and where each one has got to.
- **What everyone has reported** shows the whole list with the names left out, so you can check
  whether something is already known before reporting it. Worth a look first.

Any reply appears on your report's own page. Your name is attached so somebody can come back to you,
and is never shown to other members.

## When the application reports itself

Some things are reported without anybody doing anything: the application files its own report when
it crashes, when it refuses something it had just offered, or when a link points at a page that is
not there.

That means the failure is already known — but not what you were trying to do, which is usually the
part that makes it reproducible. If an error page offers you **Tell us what you were doing**, that
sentence is worth thirty seconds.

And one thing that is not a failure at all: **a dropdown too long to choose from**. Past fifty
options a list stops being a choice and becomes a scroll, so the first time a page shows you one,
the application files a *Long list* report naming the page and the field. There is nothing for
you to do; the fix is a search box in its place.

# The assistant

The assistant answers questions about using Open Swim Club, in a panel you open from the top of
the page: **Assistant**, with the ✦ sign, in the administration and on the club site. Ask it the way you would ask a colleague
who knows the help pages well: *How do I enter swimmers in a meet another club hosts?*, *Where do I
set the club's own deadline?*, *Comment ajouter une pratique à la saison?*

> **Who can use it:** superusers, coaches and the club's executives, once a model is connected for the *Assistant*
> task in [AI assistance](/help/ai-assistance).

## What it reads

**The help pages**, the same ones you can open, in your language. For a question about how to do
something, it searches them, reads the ones that fit, and answers from what they say, with a link
to each page it used. When the help does not cover something, it says so instead of guessing.

**The club's own figures**, as the screens show them, for questions such as *Where do we stand
this season?*, *Who still owes for the entries at the Spring Classic?* or *How many came to
practice last week?*:

| It can read | As shown on |
|---|---|
| The seasons, and which is under way | *Seasons* |
| What a season offers: its packages, prices and weekly schedule | The season's *Packages* tab |
| A season's finances: revenue, expenses and fees, surplus, actual and projected | The season's *Finances* tab |
| Attendance against what each package allows | The season's *Attendance* tab |
| How many came to each practice, guests included | The coaching dashboard |
| Upcoming and recent meets, and how many swimmers are registered | *Meets* |
| A meet's finances | The meet's *Finances* tab |
| What members still owe for the entries the club made at a meet | The meet's *Entry files* |
| Accounts that never finished their profile | The card on *Users* |
| Payment problems waiting in triage | *Triage* |
| The club's events in the coming weeks, and how many signed up | *Events* |

**Only what your own screens show you.** Each of these is offered only to someone who can open the
screen it comes from, and checks again before it answers: a coach can ask about practice attendance,
not the season's finances. Each answer links the screen, so you can see the figures for yourself.

## What it can prepare

It can get a screen ready for you, and give you the link. **You finish the job yourself**: nothing
is created or sent until you check the screen and press its button.

- **A new season.** *Set up next season like this one, from September 6 to June 20; the Masters
  move to Tuesdays.* It fills in the new-season page with the template, the dates and your
  description. You check them and continue; each change is shown before the wizard opens, as when
  you type the description yourself (see [Setting up a new season](/help/setting-up-a-season)). The
  description is read only if a model is connected for *Reading documents*.
- **An email.** *Write to the members that the pool is closed on Monday.* It opens the email
  composer with a subject and a message in each of the club's languages. You choose the recipients
  and a template, change the wording as you like, and send it.
- **A page of the site.** *Make a page with this season's prices and schedule, for people who are
  thinking of joining.* It reads the season's packages and practices, and opens the new-page form
  with a title and content in each of the club's languages. You check it, save it as a draft and
  publish it, then add it to the menu (see [Pages and the menu](/help/pages-and-menu)). The
  packages and prices shown are always those on sale the day the page is read; the schedule is
  written into the page, so change it there when the season's changes.
- **A widget for the front page.** *Put our prices on the home page, with a button to that page.* It
  opens the new-widget form for a panel with a heading, a few lines, the packages and a button.
  **Next** creates it switched off and opens it in the visual editor; you check it and turn it on.
  The packages listed are those on sale the day the page is seen, so there is nothing to update (see
  [Widgets on the front page](/help/front-page-widgets)).
- **A meet from its package.** The conversation cannot take files, so it gives you the link to the
  new-meet wizard, where you drop the meet package and the events file (see
  [Setting up a meet](/help/new-meet-wizard)).

The link works for you only, for as long as the conversation is kept.

## What it does not do

**It changes nothing itself.** It cannot save, send, publish, refund or delete anything, and it
says so if asked. Its answers are written by a model: check them against the page it links to
before you rely on them, as you would any advice.

## Conversations

A question in the panel goes on with the same conversation until you press **New conversation**,
so you can ask *And then?* and it knows what you mean. **Earlier conversations** lists yours: open
one to read it again or go on with it, or delete it. Only you see your conversations, and each is
deleted 90 days after its last question. Every call to the model is also in the AI run log, as for
any other task.

## Limits

One question may take a few steps (looking up, reading, answering) and a couple of minutes at
most; a conversation may grow only so long. When a limit is reached the assistant says so: ask
again more narrowly, or start a new conversation.

## What is sent

Your question, the conversation so far, the help pages it reads and the figures it looks up go to
the provider connected for the *Assistant* task. **Members are not named**: it works with counts and
totals ("3 members owe $120"), unless the club has turned on *Let the assistant send member data*
in [AI assistance](/help/ai-assistance). Then it can name them, for the three questions where a name
helps: who owes for meet entries, whose profile is unfinished, who swims more than their package
allows.

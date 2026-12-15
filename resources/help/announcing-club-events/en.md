# Announcing a club event by email

A party, a fundraiser, a team dinner: the email is what people read, but the **event** is what the
site keeps. When an email goes out about an event that was never created, the event is missing from
the club calendar and the public events page, there is no page where members say they are coming,
and the next newsletter leaves it out, because the newsletter reads the calendar.

So the order that works is: **create the event first, then write the email from it.** The site makes
that the quicker way, and checks the other way round when you send.

> **Who can do this:** club executives and administrators.

## Write the email from the event

1. Create the event in **Admin → Club → Events** (name in each language, date, times, place,
   cost, description). If it already exists, open it.
2. On the event's page, press **Email about this event**.
3. The group email screen opens with the subject and the message already written in each language:
   what, when, where, the cost, the description, and a link to the event's page where members say
   whether they are coming. The recipients start on the members and coaches of the event's season.
4. Choose a template. The message written from the event stays as it is; a template only fills a
   message box that is still empty.
5. Change the wording as you like, send yourself a test, and send.

The event's page then shows the email under **Announced by email**, and the email's entry in the
**Email Log** shows the event it announced.

## What the check at Send does

Whenever you press **Send Email**, before you confirm, the screen reads the subject and the message
for **dates** written out in English or French (*Sunday, December 13*, *dimanche 13 décembre*,
*2026-12-13*) and shows each one with what the club calendar has that day:

- **A club event on that day.** It is listed with a box, **This email announces it**. Tick it and
  the event will show this email once it is sent. An email written from an event has its own event
  ticked already.
- **A meet on that day.** It is listed, for information.
- **Nothing in the club calendar on this day.** If the email is about something happening that day,
  press **Create an event on this day**: the event form opens in a new tab with the date and the
  season filled in. Save it, come back, close the confirmation and press **Send Email** again: the
  new event is listed and you can tick it.
- **A weekday that does not match the date** (*Sunday, December 14* when the 14th is a Monday) is
  shown in red. One of the two is wrong in the email, and it is better found now.

**Without AI, the check never stops you from sending.** A date can be a deadline, the end of a session or
anything else that is not an event; you know which. Dates in the past, and dates more than a year
away, are not listed. The check reads dates that are written out: *tomorrow* or *next Saturday*
cannot be checked, so write the date as well, which also helps the reader.

<!-- requires: ai:extraction -->
## If your club has connected AI

With a model connected for reading documents (see [AI assistance](/help/ai-assistance)), the check
also **reads the email** and lists, under **What this email announces**, the activities it is
about: club events, meets, extra practices, and practices cancelled or moved. It understands *tomorrow* and *this
Sunday*, and it reads each language of the email separately. The email itself is not changed.

Each activity shows the words it was read from, in quotation marks. Code checks every value
against them: the words must be in the email, a date must be on the weekday written beside it, an
end time must come after the start. A value that does not hold is left out. If the English and
French versions give a different date or time, the panel says so in red: one of them is wrong.

- **A club event the calendar has.** If the email was written from that event, it is shown as in
  the calendar. Otherwise, the events on that day are listed with **Is it one of these?**: choose
  it, or **None of these events**. Once it is chosen, **Add a link to the event page** adds the link in
  each language, so members can say they are coming.
- **A club event the calendar does not have.** The panel says *This email announces an event that
  is not in the calendar*, and **Confirm & Send waits for a decision**:
  - **Create the event** opens the event form in the panel, filled from the email: name and
    description, date, times, event type, season, cost, and the place when a place with that name
    exists. The words each value came from are shown above the form. A language the email was not
    written in is translated and marked for review. Check it and press **Save Event**.
  - Or **dismiss** it, choosing why: *Not a club event*, *Organized by someone else*, or *I will
    create it later*. One click, and the email can go.
- **A meet.** The meet is listed if it is in the system. If not, a link opens the meet wizard;
  meets are never created from an email.
- **A practice change.** The practices on the days named are listed, narrowed to a practice group
  when the email names one. **Cancel it** or **Change its time** changes that practice exactly as
  the season manager does, so it appears in the newsletter's practice changes and on the members'
  schedule. Nothing changes until you press the button, and none of this holds up the email.
- **An extra practice** (*extra practice Tuesday at CEPS*). It is a practice, not a club event. If
  the schedule has a practice at those times that day, it is shown as in the schedule. Otherwise
  the day's practices are listed with **It is this one**, and **Add the practice** opens the
  practice form in the panel, filled from the email: date, times, season, pool and practice group,
  marked as an irregular time. Check it and press **Save Practice**. Or dismiss it: *Not an extra
  practice*, *Organized by someone else*, *I will add it later*. The email can go either way; one
  left undecided waits on the list below.

The dates found without AI are still shown, under **Other dates in this email**, for the days no
activity covers.

**What is sent to the model:** the subject and the text of the message in each language, the day it
goes out, and the names of the club's event types, meets, season and practice groups. Not the
recipients, and not what the `{{tokens}}` would put in. Your decisions are kept with the email's
entry in the Email Log.

### Emails already sent

An event announced only by email, by an email sent before the check, from elsewhere, or set aside
with *I will create it later*, is caught afterwards. **Email → Announced but not in the calendar**
lists every club event and extra practice a sent email announced that has no decision yet. The
club events also show for a season in the **Season Manager**'s Events tab, and while any remain,
every admin page says how many.

Each entry shows the words it was read from and the email that announced it, with the events
already on that day. **It is this one** links the email to that event. **Create the event**
opens the event form filled from the email; create it even after the day, so the club keeps the
record. Or dismiss it with a reason. *I will create it later* keeps it on the list. An extra
practice offers **Add the practice** instead, with the day's practices and **It is this one**:
add it, even after the day, so its attendance can be taken.

Sent emails are read once each. **Read sent emails** on that screen reads a few from the last six
months, and `bin/cake campaign_event_scan` does the same from a scheduled task, if your host runs one. An email already
linked to an event is not read.
<!-- /requires -->

## Why it matters

- Members can only say they are coming, or offer and ask for a ride, on the event's page.
- The newsletter's events section lists the club events in its period; an event that is only in an
  email is not one of them.
- The season's events and its history are the club's record of what it did. An email is not.

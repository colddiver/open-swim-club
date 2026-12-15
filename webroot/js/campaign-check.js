/**
 * The check a group email gets when Send is pressed (Docs/ai-assistance.md, section 5.3).
 *
 * Shown in the Send confirmation. Two readings come back from the server:
 *
 * - the dates the email spells out, found by code, each with what the calendar has that day;
 * - with a model connected, the activities the email announces, each with the words it was read
 *   from and what code matched in the calendar.
 *
 * A club event the calendar does not have needs a decision before Confirm & Send works: create it
 * (the event form, in a frame, prefilled), say which event it is, or dismiss it with a reason.
 * Dismissing is one click, so nothing can stop an email; what cannot happen is one going out about
 * a missing event with nobody having looked. Everything else only informs, or offers.
 *
 * Decisions travel with the send form (campaign_check[...], club_event_ids[]); the server keeps
 * them with the email's log. Nothing here changes anything until the person presses a button.
 *
 * Configured by the JSON in #campaign-check-config; strings arrive translated.
 */
(function () {
    'use strict';

    var config = JSON.parse(document.getElementById('campaign-check-config').textContent);
    var t = config.strings;
    var box = document.getElementById('calendar-check');
    var confirmButton = document.getElementById('btn-confirm-send');
    var pending = {};
    var frameOpen = null;
    var blocked = false;

    function el(tag, cls, text) {
        var node = document.createElement(tag);
        if (cls) {
            node.className = cls;
        }
        if (text !== undefined && text !== null) {
            node.textContent = text;
        }
        return node;
    }

    function link(href, text, newTab) {
        var a = el('a', '', text);
        a.href = href;
        if (newTab) {
            a.target = '_blank';
            a.rel = 'noopener';
        }
        return a;
    }

    function button(cls, text, icon) {
        var b = el('button', 'btn btn-sm ' + cls);
        b.type = 'button';
        if (icon) {
            b.appendChild(el('i', 'bi ' + icon + ' me-1'));
        }
        b.appendChild(document.createTextNode(text));
        return b;
    }

    // A value posted with the send form, which the modal sits outside of.
    function formValue(name, value) {
        var input = el('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        input.setAttribute('form', 'campaign-form');
        input.className = 'campaign-check-value';
        box.appendChild(input);
        return input;
    }

    function quotes(list) {
        return list.map(function (q) { return '“' + q + '”'; }).join(' · ');
    }

    function refreshConfirm() {
        var waiting = Object.keys(pending).filter(function (k) { return pending[k]; }).length;
        confirmButton.disabled = blocked || waiting > 0 || frameOpen !== null;
        var note = document.getElementById('campaign-check-waiting');
        if (note) {
            note.textContent = waiting > 0 ? (waiting === 1 ? t.waitingOne : t.waitingMany.replace('{0}', waiting)) : '';
        }
    }

    // ── Adding the event page's link to each language's body ──────────────────

    function addLinkOffer(row, page) {
        var offer = button('btn-outline-primary mt-1', t.addLink, 'bi-link-45deg');
        offer.addEventListener('click', function () {
            Object.keys(config.linkTexts).forEach(function (locale) {
                var ta = document.getElementById('body-content-' + locale);
                if (!ta) {
                    return;
                }
                var html = '<p><a href="' + escHtml(page) + '">' + escHtml(config.linkTexts[locale]) + '</a></p>';
                if (ta.quill) {
                    ta.quill.clipboard.dangerouslyPasteHTML(ta.quill.getLength(), html, 'user');
                } else {
                    ta.value += html;
                }
            });
            offer.disabled = true;
            offer.lastChild.textContent = t.linkAdded;
        });
        row.appendChild(offer);
    }

    // ── One club event ────────────────────────────────────────────────────────

    function decide(a, row, decision) {
        row.querySelectorAll('.campaign-check-decision').forEach(function (n) { n.remove(); });
        var made = [];
        if (decision) {
            made.push(formValue('campaign_check[' + a.id + '][decision]', decision.decision));
            if (decision.eventId) {
                made.push(formValue('campaign_check[' + a.id + '][club_event_id]', decision.eventId));
                made.push(formValue('club_event_ids[]', decision.eventId));
            }
            if (decision.practiceId) {
                made.push(formValue('campaign_check[' + a.id + '][season_practice_id]', decision.practiceId));
            }
            if (decision.reason) {
                made.push(formValue('campaign_check[' + a.id + '][reason]', decision.reason));
            }
        }
        made.forEach(function (n) { n.classList.add('campaign-check-decision'); row.appendChild(n); });
        // An extra practice never holds the email back: the follow-up list keeps it.
        pending[a.id] = !decision && a.kind === 'club_event';
        refreshConfirm();
    }

    function missingChoices(a, row) {
        var practice = a.kind === 'extra_practice';
        var reasons = practice ? config.practiceReasons : config.reasons;
        var area = el('div', 'campaign-check-missing mt-1');
        area.appendChild(el('div', 'text-warning-emphasis', practice ? t.practiceMissing : t.missing));
        var actions = el('div', 'd-flex flex-wrap align-items-center gap-2 mt-1');
        var create = practice ? button('btn-primary', t.addPractice, 'bi-plus-lg') : button('btn-primary', t.create, 'bi-calendar-plus');
        var reason = el('select', 'form-select form-select-sm w-auto');
        reason.appendChild(el('option', '', t.dismissAs));
        reason.options[0].value = '';
        Object.keys(reasons).forEach(function (key) {
            var o = el('option', '', reasons[key]);
            o.value = key;
            reason.appendChild(o);
        });
        reason.setAttribute('aria-label', t.dismissAs);
        actions.appendChild(create);
        actions.appendChild(reason);
        area.appendChild(actions);
        var outcome = el('div', 'mt-1');
        area.appendChild(outcome);

        reason.addEventListener('change', function () {
            outcome.textContent = reason.value ? t.dismissed : '';
            decide(a, row, reason.value ? { decision: 'dismissed', reason: reason.value } : null);
        });
        create.addEventListener('click', function () {
            openForm(a, row, area);
        });
        row.appendChild(area);
    }

    function openForm(a, row, area) {
        var frame = el('iframe', 'w-100 border rounded mt-2');
        frame.style.height = '70vh';
        var practice = a.kind === 'extra_practice';
        frame.title = practice ? t.addPractice : t.create;
        frame.src = (practice ? config.practiceCreateUrl : config.createUrl) + '?suggestion=' + encodeURIComponent(a.id) + '&embed=1';
        area.appendChild(frame);
        area.querySelectorAll('button, select').forEach(function (n) { n.disabled = true; });
        frameOpen = { activity: a, row: row, area: area, frame: frame };
        refreshConfirm();
    }

    window.addEventListener('message', function (e) {
        if (e.origin !== window.location.origin || !frameOpen || !e.data || typeof e.data.type !== 'string') {
            return;
        }
        var open = frameOpen;
        if (e.data.type === 'club-event-cancelled' || e.data.type === 'practice-cancelled') {
            open.frame.remove();
            open.area.querySelectorAll('button, select').forEach(function (n) { n.disabled = false; });
            frameOpen = null;
            refreshConfirm();
        } else if (e.data.type === 'club-event-created' && String(e.data.suggestion) === String(open.activity.id)) {
            open.area.remove();
            frameOpen = null;
            var done = el('div', 'text-success mt-1');
            done.appendChild(el('i', 'bi bi-check-circle me-1'));
            done.appendChild(link(e.data.page, t.created.replace('{0}', e.data.name), true));
            open.row.appendChild(done);
            decide(open.activity, open.row, { decision: 'created', eventId: e.data.id });
            addLinkOffer(open.row, e.data.page);
        } else if (e.data.type === 'practice-created' && String(e.data.suggestion) === String(open.activity.id)) {
            open.area.remove();
            frameOpen = null;
            var added = el('div', 'text-success mt-1');
            added.appendChild(el('i', 'bi bi-check-circle me-1'));
            added.appendChild(link(e.data.page, t.practiceAdded.replace('{0}', e.data.name), true));
            open.row.appendChild(added);
            decide(open.activity, open.row, { decision: 'created', practiceId: e.data.id });
        }
    });

    // ── An extra practice ─────────────────────────────────────────────────────

    function extraPractice(a, row) {
        var same = a.inSchedule && a.practices.filter(function (p) { return p.id === a.inSchedule; })[0];
        if (same) {
            var ok = el('div', 'text-success');
            ok.appendChild(el('i', 'bi bi-check-circle me-1'));
            ok.appendChild(document.createTextNode(t.practiceInSchedule + ' '));
            ok.appendChild(link(same.url, same.name, true));
            row.appendChild(ok);
            decide(a, row, { decision: 'linked', practiceId: same.id });
            return;
        }
        if (a.practices.length) {
            row.appendChild(el('div', 'mt-1', t.practicesThatDay));
            a.practices.forEach(function (p) {
                var line = el('div', 'd-flex flex-wrap align-items-center gap-2 py-1');
                line.appendChild(link(p.url, p.name, true));
                if (p.cancelled) {
                    line.appendChild(el('span', 'text-body-secondary', t.alreadyCancelled));
                }
                var pick = button('btn-outline-primary', t.itIsThisOne);
                pick.addEventListener('click', function () {
                    row.querySelectorAll('.campaign-check-missing').forEach(function (n) { n.remove(); });
                    row.querySelectorAll('.campaign-check-picked').forEach(function (n) { n.remove(); });
                    var picked = el('div', 'text-success campaign-check-picked', t.practiceInSchedule + ' ' + p.name);
                    row.appendChild(picked);
                    decide(a, row, { decision: 'linked', practiceId: p.id });
                });
                line.appendChild(pick);
                row.appendChild(line);
            });
        }
        missingChoices(a, row);
    }

    function clubEvent(a, row) {
        pending[a.id] = true;
        var linked = config.linkedEvent && a.candidates.filter(function (c) {
            return String(c.id) === String(config.linkedEvent);
        })[0];
        if (linked) {
            // Written from this event: it is in the calendar, and already linked.
            var ok = el('div', 'text-success');
            ok.appendChild(el('i', 'bi bi-check-circle me-1'));
            ok.appendChild(document.createTextNode(t.inCalendar.replace('{0}', linked.name) + ' '));
            ok.appendChild(link(linked.url, t.open, true));
            row.appendChild(ok);
            decide(a, row, { decision: 'linked', eventId: linked.id });
            return;
        }
        if (!a.candidates.length) {
            missingChoices(a, row);
            return;
        }
        var question = el('div', 'mt-1');
        question.appendChild(el('div', '', t.whichOne));
        var name = 'campaign-check-candidate-' + a.id;
        var choices = a.candidates.map(function (c) { return { id: c.id, label: c.name + (c.time ? ' · ' + c.time : ''), url: c.url, page: c.page }; });
        choices.push({ id: 'none', label: t.noneOfThese });
        var after = el('div', '');
        choices.forEach(function (c, i) {
            var line = el('div', 'form-check');
            var radio = el('input', 'form-check-input');
            radio.type = 'radio';
            radio.name = name;
            radio.id = name + '-' + i;
            var label = el('label', 'form-check-label', c.label);
            label.htmlFor = radio.id;
            line.appendChild(radio);
            line.appendChild(label);
            if (c.url) {
                line.appendChild(document.createTextNode(' '));
                line.appendChild(link(c.url, t.open, true));
            }
            radio.addEventListener('change', function () {
                after.innerHTML = '';
                row.querySelectorAll('.campaign-check-missing').forEach(function (n) { n.remove(); });
                if (c.id === 'none') {
                    decide(a, row, null);
                    missingChoices(a, row);
                } else {
                    decide(a, row, { decision: 'linked', eventId: c.id });
                    addLinkOffer(after, c.page);
                }
            });
            question.appendChild(line);
        });
        question.appendChild(after);
        row.appendChild(question);
    }

    // ── A meet, and practice changes ──────────────────────────────────────────

    function meet(a, row) {
        if (a.meets.length) {
            a.meets.forEach(function (m) {
                var line = el('div', '');
                line.appendChild(el('i', 'bi bi-trophy me-1'));
                line.appendChild(link(m.url, t.meet.replace('{0}', m.name), true));
                row.appendChild(line);
            });
            return;
        }
        var none = el('div', 'text-warning-emphasis');
        none.appendChild(document.createTextNode(t.meetMissing + ' '));
        none.appendChild(link(a.wizardUrl, t.wizard, true));
        row.appendChild(none);
    }

    function practices(a, row) {
        if (a.unmatched) {
            row.appendChild(el('div', 'text-warning-emphasis', a.unmatched));
            return;
        }
        if (a.newTimes) {
            row.appendChild(el('div', '', t.newTimes.replace('{0}', a.newTimes)));
        }
        a.practices.forEach(function (p) {
            var line = el('div', 'd-flex flex-wrap align-items-center gap-2 py-1');
            line.appendChild(el('span', '', p.label + (p.groups ? ' · ' + p.groups : '')));
            var state = el('span', 'text-body-secondary');
            if (p.cancelled) {
                state.textContent = t.alreadyCancelled;
            } else if (p.atNewTimes) {
                state.textContent = t.alreadyAtTimes;
            } else {
                if (a.change === 'cancel') {
                    line.appendChild(practiceButton(p, { change: 'cancel' }, t.cancelIt, state));
                }
                if (a.change === 'time' && a.start && a.end) {
                    line.appendChild(practiceButton(p, { change: 'time', start: a.start, end: a.end }, t.changeTime, state));
                }
            }
            line.appendChild(state);
            row.appendChild(line);
        });
    }

    function practiceButton(p, change, label, state) {
        var b = button('btn-outline-secondary', label);
        b.addEventListener('click', function () {
            b.disabled = true;
            var body = new URLSearchParams({ practice_id: p.id, change: change.change, start: change.start || '', end: change.end || '' });
            fetch(config.practiceUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': config.csrf, 'Accept': 'application/json' },
                body: body.toString()
            })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    state.className = d.ok ? 'text-success' : 'text-danger';
                    state.textContent = d.message;
                    if (d.ok) {
                        b.remove();
                    } else {
                        b.disabled = false;
                    }
                }, function () {
                    state.className = 'text-danger';
                    state.textContent = t.failedChange;
                    b.disabled = false;
                });
        });
        return b;
    }

    // ── The panel ─────────────────────────────────────────────────────────────

    function activity(a) {
        var row = el('div', 'py-2 border-top');
        var head = el('div', 'fw-semibold');
        head.appendChild(el('i', 'bi ' + ({ club_event: 'bi-calendar-event', meet: 'bi-trophy', extra_practice: 'bi-water', practice_change: 'bi-water' }[a.kind]) + ' me-1'));
        head.appendChild(document.createTextNode(a.name));
        row.appendChild(head);
        var when = [a.when, a.place].filter(Boolean).join(' · ');
        if (when) {
            row.appendChild(el('div', '', when));
        }
        var all = [];
        Object.keys(a.quotes).forEach(function (field) { all = all.concat(a.quotes[field]); });
        if (all.length) {
            row.appendChild(el('div', 'text-body-secondary fst-italic', quotes(all)));
        }
        a.disagreements.forEach(function (d) {
            var line = el('div', 'text-danger');
            line.appendChild(el('i', 'bi bi-exclamation-octagon me-1'));
            line.appendChild(document.createTextNode(d));
            row.appendChild(line);
        });
        if (a.kind === 'club_event') {
            clubEvent(a, row);
        } else if (a.kind === 'meet') {
            meet(a, row);
        } else if (a.kind === 'extra_practice') {
            extraPractice(a, row);
        } else {
            practices(a, row);
        }
        return row;
    }

    function dateRow(d) {
        var row = el('div', 'py-1 border-top');
        row.appendChild(el('div', 'fw-semibold', d.label));
        row.appendChild(el('div', 'text-body-secondary fst-italic', quotes(d.quotes)));
        if (d.weekdayProblem) {
            row.appendChild(el('div', 'text-danger', d.weekdayProblem));
        }
        d.events.forEach(function (e) {
            var line = el('div', 'form-check');
            var tick = el('input', 'form-check-input');
            tick.type = 'checkbox';
            tick.name = 'club_event_ids[]';
            tick.value = e.id;
            tick.id = 'announce-' + e.id;
            tick.setAttribute('form', 'campaign-form');
            tick.checked = String(config.linkedEvent) === String(e.id);
            var label = el('label', 'form-check-label');
            label.htmlFor = tick.id;
            label.appendChild(link(e.url, e.name, true));
            label.appendChild(document.createTextNode((e.time ? ' · ' + e.time : '') + ' — ' + t.announces));
            line.appendChild(tick);
            line.appendChild(label);
            row.appendChild(line);
        });
        d.meets.forEach(function (m) {
            var line = el('div', '');
            line.appendChild(el('i', 'bi bi-trophy me-1'));
            line.appendChild(link(m.url, t.meet.replace('{0}', m.name), true));
            row.appendChild(line);
        });
        if (!d.events.length && !d.meets.length) {
            var none = el('div', 'text-warning-emphasis');
            none.appendChild(el('i', 'bi bi-exclamation-triangle me-1'));
            none.appendChild(document.createTextNode(t.nothing + ' '));
            none.appendChild(link(config.createUrl + '?date=' + encodeURIComponent(d.date), t.createOnDay, true));
            row.appendChild(none);
        }
        return row;
    }

    function section(title, withHelp) {
        var part = el('div', 'border rounded p-2 small mb-2');
        var head = el('div', 'd-flex align-items-center mb-1');
        head.appendChild(el('span', 'fw-semibold', title));
        if (withHelp) {
            var help = link(config.helpUrl, t.help, true);
            help.className = 'ms-auto';
            head.appendChild(help);
        }
        part.appendChild(head);
        return part;
    }

    function render(data) {
        box.innerHTML = '';
        pending = {};
        frameOpen = null;
        // A recipient token cannot be filled in an email that goes to everyone at once: it would
        // reach every member as written, so the email is not sent until it is taken out.
        blocked = !!data.recipientTokensMessage;
        if (blocked) {
            var stop = el('div', 'alert alert-danger py-2 mb-3', data.recipientTokensMessage);
            stop.setAttribute('role', 'alert');
            box.appendChild(stop);
        }
        (data.checkIds || []).forEach(function (id) { formValue('campaign_check_ids[]', id); });

        var activities = data.activities || [];
        var covered = {};
        if (data.ai === 'ok' && activities.length) {
            var part = section(t.announcesTitle, true);
            activities.forEach(function (a) {
                // A day an activity covers is not listed again below, whatever the activity is.
                if (a.date) {
                    covered[a.date] = true;
                }
                part.appendChild(activity(a));
            });
            part.appendChild(el('div', 'text-body-secondary mt-1', t.checkEach));
            part.appendChild(el('div', 'fw-semibold text-warning-emphasis', ''));
            part.lastChild.id = 'campaign-check-waiting';
            box.appendChild(part);
        } else if (data.ai === 'unavailable') {
            box.appendChild(el('div', 'small text-body-secondary mb-2', t.unavailable));
        }

        var dates = (data.dates || []).filter(function (d) { return !covered[d.date]; });
        if (dates.length) {
            var datesPart = section(activities.length ? t.otherDates : t.datesTitle, !activities.length);
            var missing = false;
            dates.forEach(function (d) {
                datesPart.appendChild(dateRow(d));
                missing = missing || (!d.events.length && !d.meets.length);
            });
            if (missing) {
                datesPart.appendChild(el('div', 'text-body-secondary mt-1', t.afterwards));
            }
            box.appendChild(datesPart);
        }
        // A campaign written from an event stays linked to it, unless its tick box is here to untick.
        var prefill = document.getElementById('prefill-club-event');
        if (prefill) {
            prefill.disabled = !!box.querySelector('input[type="checkbox"][name="club_event_ids[]"][value="' + prefill.value + '"]');
        }
        refreshConfirm();
    }

    window.CampaignCheck = {
        run: function (body) {
            window.oscBusy.status(box, t.checking);
            confirmButton.disabled = true;
            pending = {};
            blocked = false;
            return fetch(config.checkUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': config.csrf },
                body: body.toString()
            })
                .then(function (r) {
                    if (!r.ok) {
                        throw new Error(String(r.status));
                    }
                    return r.json();
                })
                .then(render)
                .catch(function () {
                    box.textContent = t.failed;
                    confirmButton.disabled = false;
                });
        }
    };
})();

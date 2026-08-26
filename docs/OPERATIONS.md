# Running the system day to day

A short guide for the Office of the Vice-Chancellor. It assumes the system is
installed and someone in IT has set up the scheduled task.

---

## The Secretary's day

**First thing.** Open the dashboard. It shows, in order of what usually matters:

1. **Today's schedule** — a timeline with a "Now" marker. Click any entry to open it.
2. **Requests awaiting review** — approve or decline straight from the list, or open
   one to see the full request first.
3. **Follow-ups due** — anything promised after a previous meeting.
4. **The next engagement, briefed** — who is coming, what they want, how many times
   they have been seen before, and what was left outstanding last time.

**Approving a request.** Open it and press *Approve*. The dialog lets you adjust the
time, choose a room and add a message before confirming. The visitor is emailed a
confirmation with a QR code for reception; reminders are queued automatically.

If the time no longer suits, use *Suggest another time* instead — the appointment moves
and the visitor is told, but it is clearly marked as an alternative you offered.

**Declining.** Always give a reason. It is sent to the requester and recorded, so the
office can show what was said if it is ever queried.

**Moving an appointment.** Either open it and press *Reschedule*, or drag it on the
calendar. Both ask for a reason, both check the new time is genuinely free, and both
email the visitor.

**When someone arrives.** Open *Check-in desk*. Find them in today's list, scan their
QR code, or search by name, reference or telephone number. Press *Check in* — the
Vice-Chancellor is notified that their visitor is waiting.

**After the meeting.** Press *Meeting finished* and record the outcome. If something was
promised, add a follow-up with an owner and a date. That follow-up appears automatically
in the visitor's brief the next time they come.

---

## Protecting the diary

*Availability* is where the shape of the week is set.

- **Working pattern** — the office hours for each day, and the lunch break. Slots are
  generated only inside these hours.
- **Blocked periods** — leave, travel, conferences, official engagements. The public
  portal stops offering those times at once. If appointments are already booked inside
  the period you are told how many, so you can move them.
- **Public holidays** — the University is treated as closed. Fixed-date holidays recur
  automatically; Easter, Eid and Farmers' Day move each year and must be added.

The fortnight preview at the top shows exactly what the current rules produce, which is
the quickest way to check a change did what you intended.

**Recurring meetings** — the weekly management meeting, the monthly Council briefing.
Set the pattern once; occurrences are created up to four months ahead. Any single
occurrence can be moved or cancelled without disturbing the rest.

---

## Confidential appointments

Marking an appointment private means colleagues without the "See details of confidential
appointments" permission see only that the time is occupied. They cannot open it, and the
detail is never sent to their browser — it is removed on the server.

Use it for genuinely sensitive engagements. Everything else is easier to cover for when
you are away if it is visible.

---

## What the Vice-Chancellor sees

A quieter screen: today's engagements, the next one briefed in full, requests referred
for a personal decision, and follow-ups owed.

*Today's schedule* gives every engagement of the day with its brief, and prints cleanly —
useful to carry into a busy morning.

---

## Reports

Nine reports, all covering a date range you choose, all exportable to PDF, Excel or CSV
with the same filters applied — what you print always matches what was on screen.

The two most often wanted:

- **Appointment summary** — totals by status, completion and cancellation rates, and the
  average time from request to decision.
- **No-shows** — who did not attend, with a count of how many times each person has done
  so. The rightmost column makes repeat offenders obvious.

---

## Keeping it healthy

**Weekly.** Glance at *Administration → Backups*. If the most recent is more than a week
old, the automatic backup is not running.

**Monthly.** Look at *Administration → Sign-in activity → Failures only*. A run of failed
attempts against one account is worth asking about.

**Whenever something looks wrong.** *Administration → Diagnostics* is a single page you
can print or screenshot for the IT Directorate. It shows PHP, extensions, directory
permissions, database size, pending migrations and whether the scheduled task is keeping up.

**The activity log** answers "who changed this, and when". It records every action with the
person, the time, their address, and — for edits — what the values were before and after.
Nothing in the system edits or deletes an entry.

---

## Answers to things people ask

**A visitor says they never got the confirmation.** *Notifications → Delivery log*, filter
by their appointment. If it says "Recorded", email is still in test mode. If it says
"Failed", the reason is shown. Resend from the appointment with *Send a message*, or
*Send a reminder now*.

**Someone wants an appointment on a day that is full.** Their request will show no times.
They can join the waiting list; if a slot frees up, the system writes to whoever has been
waiting longest for a time that fits their stated window.

**Two people asked for the same slot.** They cannot. A pending request holds its slot by
default, so the second person is never offered it. If you would rather let requests compete,
turn off "Hold the slot while a request is pending" in *Settings → Booking rules*.

**We need to close the portal for a while.** *Settings → General* → switch off "Public
appointment portal is open" and write the notice visitors should see. Existing appointments
are unaffected.

**Somebody has left the University.** *Administration → Users* → remove the account. Their
history stays in the activity log and on the appointments they approved; only their access
is withdrawn.

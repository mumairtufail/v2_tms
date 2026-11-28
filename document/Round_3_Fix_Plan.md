# TMS fix plan: issues reported from 7 November 2026

Sources: chat messages and screenshots of 7, 8 and 11 November, and the current code.
Voice notes: **not yet added** (transcription running).
Causes come from reading the code. Nothing has been reproduced in the running app or changed yet.

## Progress (not committed or pushed)

This section is newer than the Status column below.

- **Fixed, covered by new tests:** 14 (cost lines), 1 (credit limit), 5 (booked quote locked), 8 (leg dates, server side), 10 (Save changes).
- **Fixed, needs a click-through in the browser:** 2, 3, 4, 7, 9, 11, 15 (new Mailtrap option; saved settings still to be re-entered).
- **Partly addressed, cause not reproduced:** 12 (warns before booking with unsaved changes), 13 (empty Qty no longer shows "1").
- **Skipped:** 16 (Microsoft 365).
- **Waiting:** 6 (rate confirmation), voice notes.
- **Not done:** already duplicated cost lines in saved data are not cleaned up.

**Credit rules as built** (for the report): used = booked and later orders not yet invoiced, plus unpaid QuickBooks balance. At the limit no new order can be created or submitted, by staff or customer. A quote cannot be published, raised or booked if it would cross the limit. Lowering a price is allowed. Quoted orders do not count until booked.

## A. Issues, causes and fixes

| # | What was reported | Evidence | Why it happens | What we will do | Status |
|---|---|---|---|---|---|
| 1 | Credit limit not working; orders should be blocked at the limit | 7 Nov text | Blocks only once the limit is **already** reached, so the order that crosses it passes. Only booked and later orders count. Staff get a warning, not a block. (`CustomerCreditService`, `OrderUpdateService`) | Check "used + this order > limit" on the server at publish and at booking; block portal and staff as agreed (see B1) | Needs decision B1 |
| 2 | Credit balance shows "—" | IMG-20261107-WA0009 | The customer page shows only the QuickBooks balance, not what open orders already use | Show Used and Available from the same calculation the limit check uses; QuickBooks stays one part of it | Ready |
| 3 | With Num Lock off, the page behind the quote popup moves | 7 Nov text | Popup does not lock background scrolling or keep focus inside | Lock background scroll, keep focus in the popup, stop arrow keys and mouse wheel changing number boxes | Ready (limit: B3) |
| 4 | Cancel keeps the newly typed values | 7 Nov text | Cancel only hides the popup; typed values stay in memory | Copy the quote and manifest choices on open; restore on Cancel, X and outside click | Ready |
| 5 | Quote can still be changed after Booked | 7 Nov text | No lock in the screen or on the server | Make quote read-only once booked, enforced on the server; "Revert to Quoted" to edit | Confirm B4 |
| 6 | Rate confirmation shows cost, should show customer quote | 7 Nov text | By design it prints carrier cost ("Total Carrier Pay") | See B2 before changing | Needs decision B2 |
| 7 | Pickup/delivery time errors appear when they should not, and the reverse | IMG-20261107-WA0003, 0007, 0005 | The check runs before the new date/time is stored, so it judges the previous value (`datetime-picker` component) | Run the check after the value updates; add the same rules on the server | Ready |
| 8 | Next leg pickup can be before the previous leg's delivery | 7 Nov text | No check between legs exists | Add the leg-to-leg check (screen and server) | Ready |
| 9 | PCS, weight and declared value show a real 0; typing gives "0565" | IMG-20261107-WA0004, 0006 | Defaults and saved blanks are stored as 0 | Show empty box with grey hint; treat blank as 0 in totals | Ready |
| 10 | Order changes save only by publishing the quote again | 7 Nov, 6:47 | For a submitted order the only button opens the quote popup | Add a "Save changes" button that does not touch the quote or status | Ready |
| 11 | Description does not reset when the dropdown changes | IMG-20261107-WA0008 | The fuel dropdown rewrites the description only for "Fuel (surcharge)" | Reset the description on every type change, on order and manifest screens | Ready |
| 12 | Values change when marked as booked | IMG-20261107-WA0010 | Likely: booking reloads the page and drops unsaved edits | Reproduce first; then warn or save before booking | Reproduce |
| 13 | Qty/rate sometimes not updating | IMG-20261107-WA0011 (sent again 8 Nov) | Likely: an empty Qty shows a grey "1" but counts as 0. Odd values such as 999.80 are likely arrow-key or wheel steps (see 3) | Make hint and calculation agree; reproduce to confirm | Reproduce |
| 14 | Saving costs adds copies of the lines | IMG-20261108-WA0026, 0027 | Order screen and manifest screen load **all** cost lines but replace only their own group, so the rest are saved again | Each screen edits only the lines it owns, or keeps each line's order link. Then review and clean already duplicated data | Ready, **highest priority** |
| 15 | Email test fails with Mailtrap | IMG-20261111-WA0008, 0011 | Setup, not a fault: username was the email address; Mailtrap needs username `api` and an API token. The outside test with those worked | Correct the saved settings; add a Mailtrap option so the username is filled in | Ready |
| 16 | Email test fails with Microsoft 365 | IMG-20261111-WA0003, 0007, 0009, 0012 | Server rejects the sign-in. "STARTTLS required" and "Unrecognized authentication type" come from outside test tools using other settings, so they do not prove the TMS fails the same way | Their IT enables "Authenticated SMTP" for the mailbox; retest; read the TMS mail log | Depends on them (B5) |

## B. Items to agree or explain (these go in the report)

1. **Credit limit rules.** Should quoted (not yet booked) orders count? Should staff be blocked too, or allowed with an override? Unpaid invoice balance is only known if QuickBooks is connected.
2. **Rate confirmation.** This document is normally sent to the **carrier** and states what the carrier is paid. Printing the customer's price would show the carrier our margin and state the wrong pay. Recommendation: keep it as is, and add a separate customer confirmation showing the quoted amount.
3. **Num Lock.** With Num Lock off, the keyboard itself sends arrow keys. A web page cannot change that. We can only stop those keys from affecting the page behind and the number boxes.
4. **After booking.** Confirm what may still change (notes, contacts, times) and what is locked (rates).
5. **Microsoft 365 email.** Password sign-in for sending is controlled by their Microsoft tenant, and Microsoft is retiring it (confirm the current date before quoting it). If they cannot enable it, the choices are an email service such as Mailtrap, or OAuth sign-in as separate new work.

## C. Order of work

1. Money and data: 14, 1, 2, 5
2. Quote popup: 4, 3, 11, 13, 12
3. Dates: 7, 8
4. Form behaviour: 9, 10
5. Email: 15, 16
6. After B is answered: 6

Each fix gets a test, or a written check with before and after screenshots for the report.

## D. Do now (internal, keep out of the client report)

- IMG-20261111-WA0011 and 0012 show encoded sign-in data that can be decoded back to the password or token. Passwords were also entered into public test websites. Change the Mailtrap token and the Microsoft mailbox password.
- The chat export holds logins. Keep `Mubashir/` and `Mubashir.zip` out of git.

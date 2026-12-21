# NIMR Grants portal: how we build it

This file holds the standards for anyone, human or AI, who changes the portal. The app lives in `portal/` (Laravel 12, Blade views, one hand-written stylesheet). Read this before touching any page, email or status.

## What the portal is

NIMR's Grants Management Unit (GMU) runs it. The work today is the **internal seed grant**: the Early-Career Researchers' Implementation Science Seed Grant. It runs from call → concept note → GMU screening → scored concept review and ranking → full proposal → scored review → approval (GMU → DRCP → DG) → grant agreement.

The older external-grants features are hidden behind `GMU_EXTERNAL_GRANTS` (off by default). Don't delete them, and don't build new work on them.

Everyone signs in through NREIMS, but NREIMS does sign-in **only**. Profiles, roles and everything else live in the portal. Never add a feature that needs a change on the NREIMS side.

`portal/FRONTEND_MIGRATION_PLAN.md` (React/Inertia) is **superseded**. We build with **Blade, Tailwind CSS and Alpine.js**, compiled by Vite (`npm run build`; the Dockerfile and CI already run it) and served from the portal itself, never a CDN. The design system is `tailwind.config.js` (palette and scales) plus `resources/css/app.css` (tokens). `public/css/gmu.css` is **legacy**: it styles only the sign-in and welcome pages and the hidden external-grant pages. Don't add to it.

## Who it is for, and what it should feel like

| Person | What they need from us |
|---|---|
| **Applicant** (early-career researcher, often on a phone or a weak connection) | Where my application stands, what I must do next and by when, and the reassurance that nothing I typed is lost |
| **Reviewer** (any staff member GMU assigns; anonymous to applicants) | The text to judge, the criteria, a place to score, and nothing else |
| **GMU officer** | What needs action today, an audit trail for every decision, and no surprises |
| **DRCP / DG** | A short, ranked, defensible list to decide on |

The point of view, in order of priority:

1. **Fair and trustworthy.** We hand out public research money. Every page should look like it was made by a careful institution: calm, exact and consistent. Never playful about money or decisions.
2. **You always know where you stand.** Every status says what happened, who acts next and by when. Nobody should have to email GMU to ask "what's happening with my application?"
3. **Respect people's time and connection.** Pages are light and work offline from the office network, with no CDNs. Forms forgive mistakes, and work isn't lost when a connection drops.
4. **Plain words.** Use the language of the call document, not system jargon. Say "Revision requested", not "Status: CONCEPT_REVISION".

Being predictable is part of caring for the user here. Pages of the same kind look and behave the same. Put craft into clarity and details, not novelty.

## Visual rules

**The owner designs every page; we implement.** Each page's design comes from the owner as a design artifact. Build it faithfully. Don't design or restyle a page on your own; when work reaches a page with no design yet, say which page you need and wait for it.

The bar is a premium product dashboard, like the ReUI finance dashboards the owner pointed to: neutral surfaces, hairline borders, small type set carefully, colour used with purpose, real charts. These rules serve that look; when a rule gets in its way, raise it with the owner rather than working around the look. The reference design for every side-panel page is the canvas at https://claude.ai/artifact/Q1GKEQ3aAgS7DwHbYvdqwy.

- **NIMR blue `#2664EB` leads, but it doesn't do everything.** It is `primary`: links, focus, selection, done states and the lead series in a chart. Don't make whole pages blue, and don't use navy or near-navy blues (`blue-900`, `blue-950`) for surfaces, buttons or chips.
- **Ink, not navy.** Primary buttons and headings are near-black ink (`#18181B`). Greys are neutral (zinc), not slate, so they carry no blue cast.
- **Secondary hues are welcome**: violet, sky, pink, plus amber and rose for meaning. Use them to tell calls, stages and categories apart, for tinted key-figure tiles and for group rows. Each call has its own hue.
- **Green means passed or done.** The owner set this on 15 Dec 2026, replacing the 23 Nov rule of green in two places. Green (`pass`) marks a step done on the 8-step track, a check that is met, a "Yes" answer and the positive outcome of a decision ("Mark eligible"). Green (`award`) still marks an application whose status is Awarded. Emerald stays the colour of the reviewer pages. GMU's decision form (`seed/partials/decision`, 22 Dec 2026) uses no green or amber: the positive outcome is the office colour (`primary` button), sending a full proposal back a plain `secondary` button, closing rose (`stop` button); screening keeps the older green and amber until that page is reworked; a "No" answer is rose. Status pills keep their meanings below (shortlisted, recommended, approved stay blue), and green is not a brand or chart colour.
- **Each role's pages have a colour**, from the owner's designs: applicants and the call page brand blue (`primary`), the staff account pages (grant agreement, staff calls list, notifications, profile) the darker `blue-700` their design draws, the Coordinator plum (21 Dec 2026, when the owner dropped the black), the other office roles and the System administrator ink, the approval pages indigo (plum when the Coordinator signs off), the reviewer pages emerald. The colour carries the band and top bar; status colours keep their meanings inside.
- **The Coordinator's plum is set in one place**: the `office` tokens in `app.css`, ink by default, plum under `body.as-coordinator` (the layout adds it by role). On office pages use `bg-office` (bands, primary buttons, what is selected), `office-deep` (hover, controls on the band), `office-line`, `office-bright` (text on the band), `office-soft` and `office-edge` (pale surfaces); never `foreground` for these. `coordinator` is the role's colour when anyone sees it named. The approval pages use `approve` the same way. GMU's emails copy the plum, `#6D1F5E`.
- Status colour has fixed meanings:
  - **blue** (`ok`): positive status (shortlisted, recommended, approved)
  - **green** (`pass`): a step done, a check met, a yes; (`award`): Awarded
  - **amber** (`warn`): waiting on someone
  - **rose/red** (`danger`): stopped, late or blocked
  - **violet** (`review`): under review
  - **grey** (`neutral`): in progress or neutral

  Amber and red mean only these things. Never use them for decoration.
- **Keep it simple.** Show people what they need to act on and where things stand, in plain numbers. No statistics that need explaining (medians, ratios, multi-series breakdowns) unless someone asked for them.
- **Use the whole width.** Pages fill the space beside the side panel; don't box the content in a centred max-width container.
- **Cards**: a light grey head carries the title, description and actions; a white body holds the content (`x-card`, `x-kpi`). Controls are small (32px buttons), filters are segmented (`x-segmented`), tables have plain headers and hairline rows, and group rows are tinted by meaning or by call.
- Use the semantic colour names (`background`, `card`, `muted`, `border`, `primary`, `ok`, `warn`, `danger`, `review`, `neutral`, `chart-1`…`chart-5`), not raw ramps, except for charts and tints. In a badge or alert, status colours come through the `x-badge`/`x-alert` `tone`.
- **Navigation lives only in the left side panel**: light, on the page frame, with the account menu at its foot. The page itself is a white panel inset in the frame. Its thin top bar holds the breadcrumb (from `@section('context', 'A · B')`) and notifications, never navigation links. The dark panels are the Coordinator's (deep plum, with the usual entries) and the Reviewer's (`x-reviewer-panel`, 21 Dec 2026, when the owner found the plain one boring): deep emerald, it shows how many are reviewed, what is left, the reviewer's own average mark by criterion (to stay consistent), then Reviewed and the reviewer declaration. Reviews are listed on My reviews, never in the panel, and a figure goes in only if it helps them review. On small screens the side panel slides in (the menu button). Don't add a second navigation pattern.
- **One role at a time.** Someone with more than one role (their own, and Reviewer) switches between them at the top of the side panel (`x-role-switch`, `App\Support\RoleSwitch`), and the panel shows only that role's pages. A Reviewer sees their reviews and nothing else (the owner, 21 Dec 2026).
- Fonts: Geist and Geist Mono (`font-sans`, `font-mono`), bundled by Vite. Source Serif 4 (`font-serif`) sets the grant agreement's text only, as a printed document. Use mono for amounts, references and scores. Base text is 14px; captions 12–13px.
- Use tokens only. Never hard-code a hex colour or an arbitrary colour (`bg-[#…]`) in a view. The only exception is emails, where inline hex is required; copy the values from the tokens.
- Never build a Tailwind class name from pieces (`'grid-cols-' . $n`): the build can't see it. Write each full class name.

## Building blocks

Reuse these before writing new markup:

- **Layout:** `layouts/app.blade.php` (`@extends('layouts.app')`). It already shows flash messages and validation errors, so pages don't repeat them. `layouts/gmu.blade.php` is legacy.
- **Components** (`components/`, used as `<x-…>`): `page-header` (title, description, eyebrow, back link, badge/meta/actions slots), `card` (title, description, icon, actions and footer slots, `flush`, `tone`), `kpi` (key figure), `segmented` (filters and view switches), `button` (variant, size, icon), `badge` (tone, dot), `alert` (tone, title), `field` (label, help, error), `choice` (radio card), `stat`, `meter`, `empty`, `dropdown`, `icon` (Lucide, inline).
- **CSS classes** for bare controls (`resources/css/app.css`): `input`, `select`, `textarea` (grows with its text), `checkbox`, `radio`, `switch`, `label`, `help`, `error-text`, `data-table`, `prose-text`, and the call tints `tint-1`…`tint-5`.
- **Charts:** a `<canvas data-chart='@json($spec)'>`; `resources/js/charts.js` draws it with Chart.js, which loads only on pages that have one. Give every chart a screen-reader table.
- The old `components/ui/` (`x-ui.*`) belong to the legacy pages. Don't use them in new work.
- **Seed grant partials** (`seed/partials/`):
  - `status`: the one way to show a status pill
  - `track`: the 8-step progress line, our signature element
  - `content`: read-only concept note or proposal
  - `feedback`: what the applicant sees from review

Style with Tailwind classes in the view or component. If the same long class string repeats, make it a component, not a CSS class. **Don't add inline `style=""`**, except a computed width or position (a meter's fill).

### Page templates

New pages should follow one of these:

| Kind | Shape | Reference |
|---|---|---|
| **Queue / list** | `page-head` → filter row → table or list → `empty` state that says what will appear and when | `seed/submissions-index`, `seed/reviews-index` |
| **Record** | `page-head` with status pill → `track` → "what happens next" banner → content cards → side column of actions and history | `seed/application-show` |
| **Application, by step** (GMU) | The call-tinted header with the track, whose done steps open their record → four key figures → below, only what the current step needs (screening, reviews, approval, agreement); History on its own | `seed/submissions-show` with `seed/submission/*` |
| **Form** | A sticky bar with save and the one primary action → a section list with what is done → sections in the call document's order and lettering (A, B, C…) → word or page limits shown live → unsaved text kept on the device until saved | `seed/application-edit` |
| **Decision** | The thing being judged → the criteria → the decision controls last, with the consequence stated before you press | `seed/review-show`, `seed/approval-show` |
| **Ranking** (GMU) | A headline that says what waits → the call's money → the ladder, filtered by what each one needs, beside the chosen one, whose panel ends with the action. Saving brings up the next one waiting | `seed/ranking` with `resources/js/ranking.js` |
| **Marking** (concept notes) | One continuous read; under each answer, what to judge, a strip to mark it on and room for a comment; beside it the total filling up by criterion; last, the marks by criterion and the reviewer's words as the applicant will read them. Each criterion has one colour throughout. It saves by itself, with a Save draft button always in reach. Every question is marked whatever the applicant answered | `seed/review-concept` with `resources/js/concept-review.js` |
| **Dashboard** | "Needs you now" first, then the state of the call, then everything else | `seed/dashboard-applicant`, `dashboard/index` (GMU's desk) |

## Words, numbers and dates

- Status names come only from `SeedGrant::STATUS_LABELS`, and colours only from `STATUS_TONES`, through `$application->statusLabel()` and `statusTone()`: a draft GMU returned at screening reads `SeedGrant::RETURNED_LABEL` ("Returned for correction"), in amber. Never write a status label by hand in a view.
- Money: `SeedGrant::tzs($amount)` gives `TZS 2,500,000`. Budget tables show whole shillings with thousands separators.
- Dates: `j M Y` (`4 Nov 2026`), and `j M Y H:i` when the time matters. Don't use `d M Y` in new work. Use relative time (`diffForHumans`) only beside an absolute date, never alone for a deadline.
- Time is **East Africa Time** (`APP_TIMEZONE`, default `Africa/Dar_es_Salaam`). Never convert to or show UTC.
- A deadline stored as a date means **the end of that day** in Dar es Salaam. Compare with `->copy()->endOfDay()`, as `SeedCall::acceptingConceptNotes()` and `SeedReviewRound::isOverdue()` do. Never use a bare `isPast()` on a date, which treats the due day itself as late.
- Use sentence case for headings and buttons. A button says what it does: "Submit concept note", not "Submit" or "OK".
- Reviewers appear to applicants **by letter only** ("Reviewer B"). Never show a name or the confidential note to GMU. `partials/feedback` enforces this, so use it. Reviewers read a concept note blind, and never see the applicant's declaration.
- Every email has an in-portal twin. `Mail\SeedGrantNotice` sends the same headline and body as the portal notification, plus one button to the page where the person acts. Its band follows who it is for (staff blue, reviewers emerald, approvers indigo, GMU plum, decisions ink), with the key facts and why they got it; `App\Support\NotificationLook` gives the page and the email the same icons and button words.
- Write with GMU's voice: polite, direct, specific. Say "GMU has asked for changes to section B3 by 12 Dec 2026", not "Your application has been updated".

## Code rules for the seed grant

- **`App\Services\SeedGrant\Workflow` owns every status change.** Controllers call it; they never set `status` themselves. Notifications go out from there.
- **There are many calls, each with its own form.** A call switches features on and sets their numbers (questions and word limits, Section A items, years-at-NIMR limit, equipment cap, documents, scoring criteria and pass mark). Approval is the same for every call: GMU, then the DRCP, then the Director General, and only proposals recommended in the ranking go up it (the owner, 23 Nov 2026). Read a call's rules only through `$call->form()` (`App\Support\CallForm`), never from constants. Its settings lock once the call opens; only raising word limits and changing the study length stay allowed (the study length by management's decision, 2 Dec 2026). A grant agreement keeps the study length it was issued with (`SeedApplication::studyMonths()`). A small variance between calls is a setting on an existing feature, not a new feature.
- **A reviewer agrees the reviewer declaration once** (the owner, 21 Dec 2026) before any review page opens: `ReviewsController::AGREEMENT` holds the words (two points, fairness and confidentiality; no mention of conflict of interest, by the owner's decision), its middleware blocks the pages, and `users.reviewer_agreed_at` records it. Put new review pages in that controller, or behind the same check.
- **Concept reviewers have 48 hours each** (the team, 21 Dec 2026), from when GMU sends the note (`Workflow::REVIEW_HOURS`, `due_at` on the assignment), counted down with `<x-countdown hours>`: amber in the last 12 hours, red in the last 3. When it runs out before they submit, `Workflow::releaseOverdue()` takes the note back (`released_at`), tells both sides, and GMU picks someone else; their marks are kept in case GMU picks them again. It runs every minute (`gmu:seed-review-clocks`) and before a reviewer's or GMU's page opens. A submitted review always stays, and a revised note starts a fresh 48 hours. The reviewer is reminded with 24 hours left. What a reviewer has submitted is on its own page, Reviewed (`seed/reviews-done`).
- **Both stages are scored on the call's criteria** (the owner, 21 Dec 2026): `$call->form()->criteria('concept')` and `criteria('proposal')`, with the same maximum scores. A full proposal is scored criterion by criterion. A concept note is **marked answer by answer**: `$call->form()->conceptQuestions()` (from `SeedGrant::CONCEPT_QUESTIONS`, the owner's marking guide) asks whether each answer does its job, and the marks add up by criterion to 90. Applicant development and mentorship (10) is never the reviewers', because the note is read blind: **GMU marks it** (`Workflow::markDevelopment`, `CallForm::gmuCriterion()`), from screening until the decision, waiting for no review, and nothing waits for it. The total (`SeedApplication::conceptScore()`) is the reviewers' mean plus GMU's mark, out of 100; a note is ranked once it has both, never low for a missing mark. Concept scores rank the notes for GMU to shortlist from: no pass mark, GMU only, never shown to applicants. **Concept reviewers mark and comment; they do not recommend** (the owner, 21 Dec 2026), so nothing goes back to the applicant on its own: once both reviews are in, GMU decides, and a concept note is only **shortlisted or not shortlisted**, never sent back for revision (the owner, 22 Dec 2026; `Workflow::decide` refuses it). Notes sent back before then can still be in "Revision requested". Full-proposal reviewers still recommend. The pass mark and minimums belong to full proposals. Both rankings are in `RankingController`.
- **GMU works from one ranking page** (`seed/ranking`, 22 Dec 2026) for both stages: the ladder on the left, and the chosen application's marks, reviews and decision beside it (`seed/ranking/panel`, fetched when picked). On full proposals GMU ticks what goes up to the DRCP, and the money bar and the "The money ends here" line move with the ticks. Every rung shows the score and, in its own column, scientific quality and methods, because the call document breaks ties on it (then feasibility, then relevance) and a proposal under half its marks is not recommended; the score is red there. `App\Support\CallMoney` holds that arithmetic for the ranking and the desk: the best first, as far as the money left goes; one the DRCP or the DG returned is never ticked for GMU. Nothing is ranked on part of its marks or while it is being revised. GMU has no Approvals list: sign-off is on the ranking, and that address sends GMU there; the list is the DRCP's and the DG's. The decision form is one partial, `seed/partials/decision`, for both stages.
- **`App\Support\SeedGrant` holds the defaults and the fixed parts**: statuses, the track, the seed grant's sections, limits, criteria and thresholds that new calls start from. Change a default there, never in a view.
- **GMU has one dashboard** (`dashboard/index`, `App\Support\GmuDesk`; the owner, 21 Dec 2026), with or without donor funding. It is built around the work: what waits on GMU is sorted into piles of the same task (`GmuDesk::PILES`), then where every application stands, reviewers' time left, the dates ahead and the donor awards. A new thing GMU must do gets a pile there and a row in `App\Support\GmuWaiting`, which the weekly digest also reads. **A pile never opens as a list** (the owner, 21 Dec 2026: the same list for every job was lazy): each opens as a workspace shaped for its job, named in `PILES`, drawn by `dashboard/work/{name}` and fed by `App\Support\DeskWork` (screening reads one note at a time, reviewers are matched, marks are compared, sign-off is weighed against the call's money, agreements are papers, donor reports a calendar). Finish the job there where you can: the form posts to the usual route through `Workflow` with `from=desk`, and comes back to the same pile with what was done said in the desk.
- `App\Support\SeedNav` builds the side-panel entries by role, with counts for "needs action".
- The applicant role (key `pi`) is shown as **Staff**: the person who applies, leads as PI and reviews when assigned is one staff member. A review round needs `Workflow::MIN_REVIEWERS` (2); show that number, never a hard-coded one.
- Use permissions through gates and roles (`manage-seed-grants`, approval levels). Hiding a button is not access control.
- Uploads are allowed only where the call allows them: mentor letter, CV and support letters at stage 2.

## Commits and deployment

- **Do not include `Co-Authored-By` or any other AI credit in commit messages or pull requests.** The owner does not want Claude credited in this repository.
- `master` deploys automatically (`.github/workflows/build-and-deploy.yml`, to Kubernetes through `nimr-tz/platform-gitops`). John Mduda runs the servers. Never overwrite or rewrite his commits or files (`Dockerfile`, `docker/`, the workflow, his lock-file changes): merge, never force-push. Live settings are his to set in `platform-gitops`, not in this repository.

## Definition of done

Passing tests and a page that looks finished are the start of done, not the end. Before calling a change done:

1. `php artisan test` passes. It runs on SQLite in memory; the seed grant suite is `tests/Feature/SeedGrant`. Any new status path gets a test.
2. **Walk it as the user.** Go through the journey for every role it touches with the demo data (`SeedGrantDemoSeeder`; demo users `@demo.nimr.or.tz`). Look at it as a whole, not page by page. Does each step lead clearly to the next?
3. Check the page at phone width (375px): no sideways scroll, and the side panel opens from the menu button.
4. Check the empty state, the error state and the "not your turn" state, not just the happy path.
5. Read every email and notification it sends, as the person receiving it.
6. Check that green appears only where it means passed, done or Awarded, and that there's no hard-coded colour, no new inline style, and no status text written by hand. Run `npm run build` after changing classes, or the page will miss them.

## Known gaps

These are things to fix, not patterns to copy.

- Rows written before the switch to East Africa Time (19 Nov 2026) hold UTC clock times, so they show 3 hours early. This affects only local demo data; reseed it to clear.
- `STATUS_TONES` still says `info` for some in-progress states. The status partial shows `info` as grey, as intended; tidy the constant to say so.
- Older emails (`deadline-reminder`, `weekly-digest`) use `d M Y`.
- The sign-in and welcome pages and the hidden external-grant pages still use `layouts/gmu.blade.php` and `gmu.css`, with its legacy aliases (`--green`, `--navy-*`, `dot-green`). Move a page to `layouts.app` when you next work on it.

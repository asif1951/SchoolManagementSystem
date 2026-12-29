# Student Module — assumptions

Decisions made where the specification was open, or where it met what the project already had.
Each one is a deliberate choice; change it here first if you want it different.

## Architecture

1. **Identity vs enrollment.**
   - `student_profiles` is the permanent identity of a child: name (English and Bangla), BRN, date of birth, gender, religion, blood group, father, mother, guardian, address, photo, previous school.
   - The existing `students` table is the **enrollment**: one row per student per session (class, section via `class_id`, group, roll, status). Marks, attendance, fees and results already hang off these rows, so they were kept as they are. Nothing is overwritten when a student moves up: a new enrollment row is added.
   - The profile is the source of truth for personal data. The personal columns on `students` are a synchronized copy so existing pages, marksheets and reports keep working. One write path (`StudentProfileService`) updates the profile and every enrollment copy together.
2. **Student code** is the permanent 8-digit ID already in use (`YY T NNNNN`, e.g. `26100001`). It is generated once, never reused, and stays the same in every session. The spec's `26-0001` was given as an example only.
3. **Session** means the academic year (`2026`). There is no separate sessions table; classes and enrollments carry `academic_year`.
4. **Section** is part of the class row (`classes.section`), as already built, so "roll unique per session + class + section" is enforced as unique per `class_id` among live enrollments.
5. **Status** lives on the enrollment (`active`, `suspended`, `transferred`, `dropped`, `passed_out`, `inactive`). A transferred student is transferred in their latest enrollment; earlier enrollments keep the status they had.
6. **Soft delete** is used for profiles, enrollments and certificates. Student serial numbers are never reused, even after a soft delete.

## Permissions

7. Permissions are the existing role abilities (`config/abilities.php`, edited from Roles & Permissions). Every sensitive permission of the spec is an ability named `students.<permission>`:
   `override_duplicate`, `override_dues`, `request_transfer`, `approve_transfer`, `reinstate_student`, `request_change`, `approve_change`, `import_students`, `promote_students`, `issue_certificate`, `view_full_brn`.
8. **Admin = the role with `*`**, never a hard-coded name, so by default only Admin holds all of them. A school can grant any one to another role or give it to a user's role from the settings screen.
9. A user holding `approve_change` edits protected fields directly. Everyone else with edit rights who changes a protected field creates a **Change Request**, but only if they hold `request_change`; without it the edit of a protected field is refused with an explanation.
10. Seeded roles: Admin, Teacher (class teacher), Accountant (new), plus the roles that already existed (Exam controller, Finance head, Cashier).

## Duplicate prevention

11. BRN is 17 digits, stored as text (leading zeros matter), `UNIQUE` at the database level, optional. There is no override for a BRN match.
12. Without a BRN the check is: normalized name (lower-case, punctuation and honorifics such as *Md.*, *Mst.* removed) + date of birth + guardian mobile (normalized to the last 10 digits). Candidates are found with indexed columns first; the name is then compared with a similarity score (default 85%). Only a holder of `override_duplicate` may continue, with a written reason that is logged.
13. Names are compared as typed (no Bangla ↔ English transliteration).

## Data and files

14. Guardian details live on the student; there is no guardian entity and no sibling logic.
15. **Excel**: no spreadsheet library was installed in the project. Import and export read and write `.xlsx` and `.csv`; if `phpoffice/phpspreadsheet` is not present the module uses a small built-in XLSX reader/writer. Spreadsheet formula injection is neutralized on both import and export.
16. **PDF**: reports, receipts and certificates are print-optimized A4 pages (use the browser's *Save as PDF*). Server-side PDF generation is not installed.
17. **Images**: resized to 400×400 (centre crop), saved as WebP, random file names, on the `public` disk.
18. **Background jobs** use the database queue already configured (`QUEUE_CONNECTION=database`). Start a worker with `php artisan queue:work`. Progress is stored in the database and shown on screen.
19. **Languages**: labels go through Laravel translation files (`lang/en`, `lang/bn`).

## Known limitations

20. No merge tool and no duplicate-review page (as specified).
21. Transfer-in is done through Student Entry or Online Admission, with the optional previous-school field.
22. Dues for the transfer check come from admission payments and the existing fee records.

## Added while building the later stages

23. **Fuzzy duplicate rule (no BRN)**: a possible duplicate = name similarity ≥ 85% **and** (same date of birth **or** same guardian mobile). Setting: `config/student.php` → `duplicate_threshold`.
24. **Dues** for a transfer = unpaid admission fee of the session + unpaid non-monthly fee structures (`config/student.php` → `fee_cycles_counted_as_dues`). Monthly fees are not counted. The result is stored with the transfer so the decision stays explainable later.
25. **Transfer Certificates** can only come out of an approved transfer (never typed in by hand). With unpaid dues the approval is refused unless the approver holds `override_dues` and writes a reason; the reason is stored on the transfer and in the audit log. `reinstate_student` (with a reason) is the only way back from *transferred*, and the legacy status screens refuse the change.
26. **Certificate serials** are `PREFIX-YEAR-NNNNN` (TC, TS, CH, OT), counted per type and year under a row lock, never reused, even for voided certificates. A certificate is never deleted; it is voided with a reason and cannot be printed again. Every opening of the print page increments `print_count`.
27. **Receipts**: serial `AR-YEAR-NNNNN`; voiding keeps the row (reason, user, time) and removes it from totals. Payment methods: cash, bKash, Nagad, bank.
28. **Online admission**: the public form `/apply` needs no login; it is rate-limited (5 per 10 minutes per IP), has a hidden honeypot field and strict validation. The applicant is never told whether the child already exists. Approval goes through the same duplicate guard as Student Entry; a staff member with `override_duplicate` may approve a flagged application with a reason. Applications target the latest session that has classes.
29. **Automatic promotion** follows the natural order of class names (`Class 1 … Class 10`), or the explicit order in `config/student.php` → `class_order`. The target class in the next session is matched by section, shift, medium and group. The whole run is one database transaction: it applies completely or not at all.
30. **Student Subjects**: a student's *4th/optional subject* is one of the class's subjects flagged optional; by default one per student (`max_optional_subjects`). The study group and the choice are what exams and results already read (`students.study_group_id`, `student_optional_subjects`). Permission: `students.manage_subjects`, scoped to the classes a user may manage.
31. **Performance** (measured on 50,000 enrollments, MySQL 8, one request, no warm cache): search by code, name prefix or BRN ≈ 1–3 ms; student list page ≈ 0.3 s; a filtered report page < 0.1 s; unfiltered report ≈ 0.7 s (the total is cached 60 s). Statistics take several seconds to build the first time at this size and are then cached for 2 minutes. Lists sort by the indexed numeric roll (`students.roll_no`, generated).
32. **Old screens**: `/students/create`, `/students/{id}` and `/students/{id}/edit` now redirect to the Student Module. The older edit forms still work for non-protected fields; changing a protected field there needs `approve_change`, and they cannot transfer a student out or bring one back.

## Routine module

33. **One routine per class row** (class + section + shift + medium + group), so sections of one class can differ. The class module stays the source of the facts: a class's subjects, its subject teachers and its class teacher are read from it, never typed again. Copying from a sister section uses the *target* section's own subject teachers.
34. **Periods** are a bell schedule (name, start, end, break or not). One common set serves every shift; a shift that runs at other times can have a set of its own. Changing a period's time keeps the subjects placed in it; removing a period removes its cells. A standard first set (1st–4th, Break, 5th–7th) is created the first time an admin opens the module.
35. **Working days** are a school-wide setting (default Sunday–Thursday). The week is shown Saturday first.
36. **A teacher cannot be in two places at once.** The check compares clock times, so it also holds between shifts with different bells. The teacher of a period defaults to the class module's subject teacher and can be changed for one period (a substitute); the clash check applies either way.
37. **Draft and published.** Editing changes the draft. Publishing freezes a copy; teachers and read-only users see only that copy, and the editor shows "changes waiting" until the next publish. Unpublishing hides it and keeps the draft. A period that is not a subject (Games, Library, Assembly …) is kept as a label.
38. **Permissions:** `routine.manage` (make, edit, publish, set periods) and `routine.view` (see published routines; a teacher sees only their own timetable). Admin holds both; the Teacher role gets `routine.view`.
39. **Printing:** A4 landscape in the usual school layout (days down, periods across, a break column, subject with teacher, subject-and-teacher list, signatures), in English or Bangla (Bangla day names and digits). Drafts print marked DRAFT. Teacher timetables print the same way.
40. **Periods per class.** A class can have periods of its own (its own period length, its own breaks, any number of them); otherwise it uses its shift's set, otherwise the common set. When a class's periods change, what is placed moves with its position among the teaching periods (the 3rd stays the 3rd), in the draft and in the published copy; cells with nowhere to go, and cells in a period turned into a break, are dropped. A set must contain at least one teaching period.
41. **Automatic routine.** Input per class: for each subject, periods a week and the most in one day (the "weekly plan", saved per class and copyable to the other sections of the class). The generator places each period in the best free slot (spreads a subject over days and positions, avoids the same subject back to back, balances a teacher's day), hardest teachers first, tries up to 25 arrangements and keeps the one with fewest left out. A teacher is never placed at an overlapping clock time, inside the run or against routines outside it. If a plan asks for more periods than the week has, that class is refused with the numbers. What cannot be placed is reported with the reason (usually: the teacher is busy in every free period). Nothing is saved until "Use this routine"; the same seed reproduces the same result. A subject with no teacher is placed without one.
42. **Limits of the generator:** it does not know teacher preferences, unavailable days, double periods or lab rooms; it is a greedy search with one level of repair, not an exact solver, so an extremely tight timetable (every period of every teacher used) may leave a few periods out, and the report says which and why.
43. **Several teachers for one subject.** A class's subject may have any number of current teachers (e.g. Science: a Physics and a Chemistry teacher). Each one's stint is recorded separately in the history; changing the list only records who joined or left. Every teacher of a subject may enter its marks. Where one name is needed (reports, the older screens) the main teacher is the first one assigned; reports show all names. `assignSubjectTeacher()` still means "this is THE teacher" (it replaces the list); `setSubjectTeachers()` sets the whole list.
44. **In the routine**, a subject with several teachers: the editor asks which of them takes the period (one click each); the automatic builder picks, for every period, a teacher of the subject who is free at that time, sharing the periods between them evenly. A teacher is never placed in two places at overlapping times, whichever way the routine was made.
45. **One class at a time.** The owner asked to remove generating routines for many classes at once: automatic building is only available inside a class's own routine.

## Teaching Plan module

46. **Syllabus key.** A syllabus belongs to a class level (all sections), a subject and a session. A session without its own syllabus uses the latest earlier one; "copy to class or session" makes an editable copy. Deleting a chapter is reversible (soft delete); plans and logs that used it keep it.
47. **Plans.** One plan per teacher, class section and subject. A teacher may plan only what the class module assigns to them. Chapters without suggested periods share the subject's yearly periods (periods a week x 36).
48. **Session and teaching days.** A session runs 1 January to 31 December. Teaching days are the routine's working days minus Teaching Plan holidays (new, entered in Teaching Settings; the system had no holiday list) and minus exam date ranges from the Exams module. "Today" is Asia/Dhaka (the application itself runs in UTC).
49. **Periods a week** come from the class routine, else the routine's weekly plan, else 4.
50. **Auto-schedule** spreads unfinished chapters over the chosen range in proportion to planned periods, and warns when the routine has fewer periods than planned. One plan is scheduled immediately; "schedule all undated plans" and imports/exports run as background jobs.
51. **Progress.** Chapter marked complete = 100%. With topics: the average of the best coverage logged per topic (Completed 100, Partly 50). Without topics: coverage added up against planned periods. Expected = share of the chapter's teaching days passed, including today. Plan figures are weighted by planned periods. Status is "behind" only beyond the thresholds (defaults 5% amber, 15% red).
52. **Daily log.** One entry per class period per date; extra classes have no period. The day's list comes from the published routine of each class, or its draft if never published. A substitute is recorded by the class's own teacher or someone with "manage all"; the substitute sees that class but cannot edit it. Dates older than the window (default 7 days) need "edit past logs"; every change to a past date is audited.
53. **Approval** is off by default. When on, changing the dates or periods of a submitted or approved plan returns it to draft.
54. **Permissions** are the teaching.* abilities. A new "Head Teacher" role is created; teachers get teaching.own. A person can be given extra teaching permissions in Teaching Settings (needs "manage roles"), stored in users.extra_abilities.
55. **Notifications** are inside the system (shown on the Teaching dashboard); no email or SMS.
56. **PDF** is the browser's "Save as PDF" from the print pages, as in the rest of the system.

## Academic Calendar module

57. **One source of dates.** The Teaching Plan's holiday list was moved into the calendar and its table removed. Exam dates are the same data in both places (an exam with dates has a calendar entry; changing either changes the other). Weekly off days are the routine's "working days" setting.
58. **Bangla calendar.** The 2019 revised Bangladesh Bangabda: 1 Boishakh = 14 April; Boishakh to Ashwin 31 days, Kartik to Magh 30, Falgun 29 (30 in a leap year), Chaitra 30. Dates are stored only as Gregorian.
59. **Which days are closed.** Holiday, vacation and emergency closure close the school for their audience; school event, meeting and "other" only when ticked; teachers-only entries never close classes. A closing entry beats a make-up day. Exam days are working days without ordinary teaching.
60. **Attendance.** Cannot be saved on a holiday or closure, and records already on such days are not counted (percentages, reports, marksheet). On weekly off days it only warns and records stay counted, so changing the off-day setting never rewrites old attendance.
61. **Yearly events** repeat by English or Bangla date; one year can be changed or removed on its own. They cannot be for chosen classes (classes change yearly) and exams, closures and make-up days do not repeat.
62. **Emergency closure** updates routine-based daily logs, attendance and teaching-plan expectations at once. Chapter dates move only if "spread unfinished chapters again" is ticked. A make-up day follows the routine of the first lost day unless chosen otherwise.
63. **Copy last year** copies single entries by the same English date (marked tentative unless unticked), skips class-only, closure, make-up and exam entries, and never duplicates.
64. **Permissions.** calendar.view (all staff roles), calendar.manage and calendar.close (Admin and Head Teacher). Fee due dates and admission periods are calendar entries shown on the fee and online-admission screens; they do not change fee or admission rules.
65. **Language.** The calendar screens are in English with Bangla dates and Bangla event titles; the printed calendar can be English, Bangla or both. Today is Asia/Dhaka.

## Attendance module (replaces the earlier attendance screens, 2026-11-27)

66. The old `attendances` table is kept untouched as an archive. Its rows were copied into `attendance_sessions` / `attendance_records` as daily attendance (the migration fails if the counts differ). A backup CSV is in `storage/app/backups`.
67. Percentages divide by the student's *recorded* days or periods. A working day or period that was not submitted is shown as not taken and never counts against anyone.
68. Holidays and closures (declared before or after) are excluded. Records made on a closed day with the override permission are kept but not counted. Changing the weekly off days later does not change past figures. Copied old records count as working days.
69. Where one student has both modes in a range (the class changed mode), counts add days and periods; the percentage counts each date once, a period-wise date by the share of its periods attended.
70. The four statuses are fixed (Late and Leave can be switched off). Leave types are editable in Settings. Leave counts in the denominator and never as present.
71. Approving leave turns already recorded "Absent" in its dates into "Leave"; cancelling reverses that. Present and Late are not touched.
72. "Own" classes are the class teacher's classes and those where the user teaches a subject. Daily attendance needs the class teacher (or a whole-school permission). Subject teachers take periods and see their own subjects; by default they may stand in for another period of that class.
73. A submitted period creates a "class held" teaching log if none exists. Sheets are never deleted, only corrected, with history.
74. Section changes are remembered from now on (`student_class_moves`); changes made before this module have no history. A student is not listed before their admission date, though copied old records remain.
75. Academic years are calendar years, as elsewhere in the system. Half-year periods come from calendar terms, else from Settings, else two equal halves of working days.
76. PDF is made with the browser's "Save as PDF" from the print pages; Excel and CSV files are generated by the server. Noto Sans Bengali is bundled in `public/fonts`.
77. No notifications of any kind.


## Yearly periods limit (Teaching Plan, 2026-11-28)

78. Periods available = every teaching day of the calendar year (holidays, closures, weekly off and exam days excluded; make-up days included) times the subject's periods in the class's PUBLISHED routine. Without one there is no figure and no limit; the screen asks for the routine to be published.
79. Sections of a class level have equal classes in a subject (owner, 2026-11-28), so the syllabus limit is counted from one section: the first with the subject in its routine. A yearly plan uses its own section.
80. More than the limit is refused (periods, new chapters, import, copy, approval submission). Fewer is allowed after a confirmation. A plan already over (the calendar changed later) may always be reduced.


## Exam Module (replaces the earlier exam screens, 2026-11-29)

81. The old `results` table is kept untouched as an archive. Its rows are copied into one exam per year and old exam type, closed and not published, as marks out of 100; the migration stops if any row cannot be carried over. Nothing is public until a result is processed and published again.
82. A subject with no mark part configured is marked out of 100 with pass mark 33. Mark parts cannot change once marks exist for that class and subject.
83. A result is computed from the marks as they are; "Process" stores it and "Publish" shows the stored copy. Changing marks, attendance of the paper, parts, rules or the grading scale marks it out of date, and a published class refuses changes until unpublished.
84. GPA is the average of the subject grade points, with the optional-subject rule of the year. A missing mark makes a student Incomplete (no position); an absent paper is a fail. Position: fewer failed subjects, then GPA, then total; equal results share a position.
85. The old year-level weighting (combining exams by weight) is not applied: each exam has its own result. The weight is kept on the exam.
86. One exam per year can be marked final; automatic promotion reads it.
87. The public result page needs the exam, the student ID and the date of birth, is rate limited, and shows no private details. A student without a date of birth on file cannot use it.
88. A draft exam takes no marks; a closed exam only from users with `exams.manage`. Unlocking a subject needs `results.unlock`.
89. Admit cards are held back for students with unpaid dues (as counted for transfers) unless the issuer gives a reason, which is recorded.
90. A seat plan replaces the exam's earlier plan; chosen classes are seated in turn so neighbours on a bench differ while more than one class remains.
91. The old "shift students to next year" action is removed; use Student Promotion in the Student Module.


## HR module (2026-11-29)

92. Teachers and staff are one table (`employees`) told apart by kind; the two sections share screens. They are separate from login accounts and from the website's Teachers & Staff page: nothing was imported from either. An ID is shared with the login account of the same email.
93. Records are never deleted. Current / old is the status: active, retired, transferred, resigned (with date and reason). Changes are in the audit log (field names only).
94. Permissions (Admin has all; give others under Roles & Permissions): `hr.view`, `hr.manage`, `hr.salary`, `hr.committees`. Salary and bank need `hr.salary`; signatures, documents and certificates need `hr.manage` and are stored privately. Others see the NID masked.
95. The training report counts current people; a training is matched by its name.
96. A committee's term end defaults to the type's term length. An active committee past its term shows as expired. A committee with members or meetings cannot be deleted. A member who appears in attendance is given a leaving date instead of being removed.
97. The term reminder starts the type's number of days before the end (and stays up to 180 days after) until a committee of the same type with a later end exists.


## Leave management (2026-11-30)

98. Leave days are the school's working days of the Academic Calendar (weekly off days such as Friday, holidays, vacations and closures are left out; teachers-only entries do not close days). This applies to every type, maternity leave included. They are recalculated at approval.
99. Starting values (20 casual, 15 earned, 15 medical, 180 maternity; no limit for leave without pay, study and special) are placeholders the school edits. Carry-forward has no cap.
100. A balance row keeps the entitlement; used and carried forward are worked out from approved leaves. From the current year on the entitlement follows the leave type; no proration for mid-year joiners. Rows are made by `hr:leave-balances` (scheduled 1 January, needs the scheduler cron) and in any case when first needed.
101. An application is refused when pending plus used would pass the balance, when it overlaps another, or when the substitute is on leave.
102. The head teacher (a designation marked "head of school") is decided for by the President (a position marked so) of the current committee, entered by a user with `hr.committees`. Everyone else needs `hr.leave_approve`. Nobody decides their own.
103. Student attendance is the only attendance module and there is no payroll, so teacher/staff leave marks no attendance and deducts no pay.
104. Sidebar menus whose pages have sections open in two steps (HR and Exam Module).



## Teachers come from HR (redesign, 2026-11-30; replaces item 92 and parts of earlier items)

105. HR (`employees`) is the one record of a person. `users` is only the login, linked by `employees.user_id` (optional). Class teachers, subject teachers, routine, teaching plans, logs and attendance point to the HR record; who did an action (assigned, approved, entered) stays a login.
106. Subject teachers are stored by subject id. The current class teacher is the open row of `class_teacher_assignments`; there is no column on the class. The website's separate `teachers` table is gone: the public pages show current HR people with "Show on website", and publish mobile/email only when switched on.
107. The migration `2027_01_01_100000` makes an HR record for every teacher account and website profile and keeps every assignment. It cannot be rolled back: back up first. Records it makes may be Incomplete (no gender, joining date…); they cannot take leave until completed.
108. Teacher logins are created or linked on the HR profile (needs `hr.manage` and `users.manage`). The Users screen cannot make a teacher without an HR record.
109. Marking someone as left ends their class duty and subjects on that date, takes them out of routines (another teacher of the subject takes periods where free) and, unless unticked, makes the login inactive. Past plans, logs and history stay theirs. A teacher without a login can be given work.
110. Lesson plans belong to the login that wrote them.


## Accounts module, section 1: ledger core (2026-11-30)

111. Only `App\Services\Accounts\Posting` writes journal entries; the models refuse other saves and all deletes. The database also refuses a line that is not exactly one positive debit or credit. A query-builder write would bypass the application guard.
112. A voucher number is given when an entry is posted (drafts have none), one series per type per fiscal year, `{PREFIX}-{YEAR}-{SEQ:4}` by default, YEAR being the year the fiscal year starts. Format and prefixes are in `account_settings`; their screen comes with Setup.
113. The fiscal year follows from the entry's date. Locked periods are rows of `ledger_locks` (account and date range), filled later by bank reconciliation.
114. A reversal is dated today unless given, cannot precede the original, and cannot itself be reversed. The original keeps its lines, is marked reversed, and still counts in balances (the two cancel out).
115. `posting_key` (not in the request) stops the same business event being recorded twice; a reversal frees it.
116. A rejected journal goes back to draft with the remarks in the audit log. Who may approve is decided by the approval rules of section 6.


## Accounts module, section 2: setup (2026-11-30)

117. The default chart and five payment methods are made by the migration. Only "Cash" is active at first; the others are switched on when linked to a bank or wallet account.
118. System accounts (`system_key`) can be renamed and re-coded but not deleted, switched off or retyped. Any account with entries cannot be deleted, retyped or turned into a heading.
119. A new cash, bank or wallet account creates its own ledger account under the matching heading unless an unused asset account is chosen. Routing numbers are optional, 9 digits.
120. Fiscal years may not overlap or exceed two years; no default year is created. The first one made becomes active.
121. Opening balances are one posted entry per year; saving again reverses it and posts a new one.
122. A year closes only after it has ended, earlier years are closed, the next year exists without typed opening balances and nothing in it is unposted. Asset, liability and fund balances are carried per account, student and staff member; income less expense goes to "Surplus or Deficit Brought Forward". Closing cannot be undone.
123. Roles: accountant sets up and closes years; head teacher and the new "Committee President" role view only; admin does everything. Cashier gets its permissions with fee collection (section 3). Setup changes are in the audit log; the audit screen comes in section 10.


## Accounts module, section 3: student fees (2026-11-30)

124. The earlier fee screens (Collect Fees, Create Fee) are replaced. Their tables are kept untouched and their old payments are not brought into the ledger or the new dues.
125. Admission money is taken through Accounts under the Admission Fee head (see 138-141).
126. A student's amount is their own override when set (0 = not charged), else the narrowest class amount (section over group over shift). A head with neither is not charged.
127. "Skip already generated" is per student, head and period; a one-time head is charged once per person across years. A raised due is not edited; a wrong one is cancelled (see 142-143).
128. Rounding applies to the net charge (after waiver) and to the late fee; the difference goes to fee income.
129. Waivers apply when dues are raised (those covering the period's first day, or the due date for non-monthly periods); approving one later does not change raised dues.
130. Fee rules resolve school, class, head, class + head, each replacing a whole group. Head rules cover late fee, part payment and discount; advance, rounding and month order are per school or class. Minimum part payment is measured against the chosen dues.
131. A late fee is worked out on the day of collection, less what was already paid or waived on that due. If the fee is cleared and the late fee is not, the remainder stays owed.
132. A discount needs the discount permission and, if roles are listed in the rules, one of those roles. An advance is accepted only when nothing stays due, up to the monthly charge times the month limit.
133. Advance money belongs to the person across years and is used automatically when dues are raised.
134. Waivers, cancellations and refunds need `fees.approve`; the requester cannot approve their own unless admin. A receipt cannot be cancelled while a later receipt paid the same dues, or its advance was used or refunded.
135. Receipt numbers run per fiscal year. The first print is the original; later prints are marked DUPLICATE and logged. Printing through the browser menu instead of the Print button is not detected.
136. The due list and student ledger count dues of all years; Excel export comes with the reports section.
137. Cashier: collect and view. Accountant: also fee setup, generation, discount, late-fee waiver, cancel and refund requests. Head teacher: view, reports and approvals.


## Accounts: admission payments and due cancellation (2026-11-30)

138. The admission amount is set once, as the Admission Fee head's amounts; the Student Module form edits the class amounts and Fee Setup can add section, group, shift or student amounts. The head cannot be deleted, switched off or made refundable.
139. The admission fee is charged once per enrolment (session). Collecting in the Student Module raises the due (due that day) if needed and collects it under the fee rules; it needs `fees.collect` as well as the admission screen permission. Cancelling such a receipt is done in Accounts.
140. Students who paid admission through the earlier receipts get no Admission Fee due; if they paid part, only the rest is raised. Earlier receipts are not posted to the ledger and can still be voided.
141. In the admission summary a fee receipt paid by several methods is listed as "Split payment".
142. Due cancellation needs `fees.reverse` to ask and `fees.approve` to decide (not one's own, unless admin). A due with money, discount or late fee on a valid receipt is left out; advance used on it goes back to the student. The cancelled due stays, marked, and the same period can be raised again.
143. Cancellation is not a waiver or a write-off; write-off is not built.



## Accounts module, section 4: payroll (2026-11-30)

144. The salary structure is the source for payroll; the salary fields in HR are only shown as a starting point and are not changed. The school pays "basic" and the allowances; the MPO portion is stored and printed for information and never paid or posted.
145. Heads are fixed monthly amounts (no percentages). A sheet covers everyone with an included structure who had joined by the month's end and had not left before it began; part months are not pro-rated.
146. Unpaid leave = approved leave days of unpaid types in the month × (basic, or basic + allowances) ÷ 30 or the month's days. It reduces salary expense, basic first.
147. A person is on one standing sheet per month. Sheets can be made for the current or a past month. Submission and approval refuse a sheet whose figures no longer match; recalculate it. Fixed deductions larger than pay are refused; an installment is only taken from what remains.
148. Approval posts salary expense against salary payable, deduction accounts and staff advance, dated the month's end (never ahead of today). The sender cannot approve unless admin.
149. Advances and loans need approval before they are paid or posted (see 152-155).
150. An approved sheet can be reversed only when nothing is paid on it; payments are reversed first. Reversals need `payroll.approve`.
151. Roles: accountant makes and pays; head teacher views and approves; finance head and admin do both; committee president views.

152. Approval core (to be extended in section 6): the first step needs the document's approval permission (`payroll.approve`), the second `accounts.president_approve` when the amount is above the threshold set at the time of asking. The President's step records the name of the active committee's President and needs one to exist. The maker cannot approve, nor one person give both steps, except admin.
153. Only admin sets the threshold by default (`accounts.approval_rules`); empty means the President is never needed. An advance posts on the date of final approval. Advances made before this change count as approved.
154. A cash or bank repayment posts at once (no approval), gets a receipt number SR-year-number, shortens the installment schedule, and can be reversed by someone with `payroll.approve`.
155. Final settlement shows approved unpaid salary less outstanding advances and loans, and lists what is still waiting for approval. It posts nothing itself: salary is paid from its sheet and advances are repaid under Advance / Loan. No leave encashment or other dues.



## 1st and 2nd papers (2026-12-13)

153b. Two subjects of a class named as the 1st and 2nd paper of one name (`Bangla 1st Paper` / `Bangla 2nd Paper`, also `1st`/`2nd`, `I`/`II`, `1`/`2`, `১ম`/`২য়`) are one subject of the result, as in SSC and HSC: marks, full marks and pass marks are added part by part (CQ with CQ, MCQ with MCQ) and one grade is given. Marks are still entered paper by paper. Being absent from either paper fails the subject. Both papers must be alike in being optional; choosing one optional paper means sitting both. The Student Performance report keeps them apart for a test that has marks in only one of the two. Results processed earlier keep their figures until processed again.
153c. An exam may add other exams of the year to its result (`exams.shares`, set under Create Exam): for each subject, each exam's percentage is weighed by the share given, the exam itself taking the rest. Pass marks of parts and absence are judged on the exam itself; the combined mark decides grade, GPA and position. A subject an added exam had no paper of leaves that share out; a student whose marks there are not entered is Incomplete (mark them absent to count nothing). Added exams count with their own marks only, not with what they add themselves. Pass marks (not full marks) may be changed after marks are entered, until published. This replaces item 85.
153d. A class test (`exams.is_class_test`) shows in Student Performance but can never be added to an exam's result or be the final exam. Mark parts and pass marks saved for one exam are written to the year's other exams too (on by default on the screen), and a class joining a new exam takes them over; a subject whose marks are entered keeps its parts there (pass marks still change), a published result keeps everything.

## Fees paid online (2026-12-30)

- Nothing the browser or the gateway's notice says is believed: money counts only when SSLCommerz, asked by our own transaction number, confirms the amount in BDT.
- A visitor's request writes one row and leaves; receipts are made in the queue, since receipt and voucher numbers are given one at a time. A payment whose notice was lost is asked about again by the scheduler.
- The late fee is that of the day the payment was begun; the receipt is dated the day it is made.
- The school bears the gateway's charge. The receipt and the ledger hold the full amount in the "SSLCommerz" account; the charge is shown on Online Payments and entered as an expense by the accountant.
- Money that cannot become the intended receipt (the fee was paid at the counter meanwhile, a different amount, a risky payment) is marked "Needs attention" for someone with `fees.reverse` or `fees.approve`.
- A test payment never makes a receipt. With the "chosen by hand" order in Fee Rules, part payment is not offered online.

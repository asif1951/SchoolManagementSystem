<?php

/*
|--------------------------------------------------------------------------
| Abilities catalogue
|--------------------------------------------------------------------------
| Every permission the system knows about. Roles (table `roles`) are lists of
| these keys. A key can be granted two ways:
|
|   "attendance.take"      → for every class in the school
|   "attendance.take:own"  → only for classes the user is class teacher of
|
| `scoped => true` marks abilities where the ":own" form makes sense.
| Add a new ability here and it appears in the role editor automatically.
*/

return [

    'groups' => [

        'Students' => [
            'students.view'   => ['label' => 'View students',            'scoped' => true],
            'students.create' => ['label' => 'Admit (add) students',     'scoped' => true],
            'students.edit'   => ['label' => 'Edit students',            'scoped' => true],
            'students.delete' => ['label' => 'Delete students',          'scoped' => true],
        ],

        // The sensitive student actions. Each is its own permission so a school decides who holds it;
        // by default only the Admin role (which holds "*") has them.
        'Student module' => [
            'students.override_duplicate' => ['label' => 'Save a student despite a likely duplicate (a reason is required and logged)', 'scoped' => false],
            'students.view_full_brn'      => ['label' => 'See the full Birth Registration Number (others see it masked)',               'scoped' => false],
            'students.request_change'     => ['label' => 'Request a change to a protected field (name, birth date, parents, gender, BRN)', 'scoped' => false],
            'students.approve_change'     => ['label' => 'Approve or reject change requests; edit protected fields directly',          'scoped' => false],
            'students.request_transfer'   => ['label' => 'Start a transfer-out request',                                              'scoped' => false],
            'students.approve_transfer'   => ['label' => 'Approve a transfer and issue the Transfer Certificate',                     'scoped' => false],
            'students.override_dues'      => ['label' => 'Issue a Transfer Certificate even though dues are unpaid (reason logged)',   'scoped' => false],
            'students.reinstate_student'  => ['label' => 'Make a transferred student active again (reason logged)',                   'scoped' => false],
            'students.import_students'    => ['label' => 'Import students from Excel / CSV',                                          'scoped' => false],
            'students.promote_students'   => ['label' => 'Promote students (automatic and manual)',                                   'scoped' => false],
            'students.issue_certificate'  => ['label' => 'Issue certificates (Transfer, Testimonial, Character, Other)',              'scoped' => false],
            'students.view_certificates'  => ['label' => 'See the certificate register',                                              'scoped' => false],
            'students.reports'            => ['label' => 'Student report and statistics',                                             'scoped' => true],
            'students.manage_images'      => ['label' => 'Upload student photos (single and bulk)',                                   'scoped' => false],
            'students.manage_subjects'    => ['label' => 'Assign subjects to students',                                               'scoped' => true],
            'students.online_admission'   => ['label' => 'See and approve online admission applications',                            'scoped' => false],
            'students.admission_payments' => ['label' => 'See the admission payment summary and receipts',                            'scoped' => false],
        ],

        'ID Cards' => [
            'idcards.view'   => ['label' => 'See the ID card history and reprint cards',                    'scoped' => false],
            'idcards.issue'  => ['label' => 'Issue and cancel ID cards for students, teachers and staff',   'scoped' => false],
            'idcards.design' => ['label' => 'Create, edit and delete ID card designs',                      'scoped' => false],
        ],

        'Library' => [
            'library.school.view'     => ['label' => 'See the School Book Library: stock, distribution and reports',            'scoped' => false],
            'library.school.manage'   => ['label' => 'Receive, distribute, take back and write off free school books',          'scoped' => false],
            'library.business.view'   => ['label' => 'See the School Business Library: sales, purchases, money and reports',     'scoped' => false],
            'library.business.manage' => ['label' => 'Buy, sell, return, collect dues and record income and expenses',           'scoped' => false],
            'library.setup'           => ['label' => 'Manage the book catalogue, categories, types, heads and payment methods',  'scoped' => false],
            'library.transfer'        => ['label' => 'Ask to move books between the two libraries',                              'scoped' => false],
            'library.approve'         => ['label' => 'Approve or reject book transfers between the two libraries',               'scoped' => false],
        ],

        'SMS' => [
            'sms.view'      => ['label' => 'See the SMS dashboard, SMS list and SMS report',                  'scoped' => false],
            'sms.send'      => ['label' => 'Send SMS to students, guardians, teachers, staff and numbers',      'scoped' => false],
            'sms.templates' => ['label' => 'Create, edit and delete SMS templates and categories',             'scoped' => false],
            'sms.setup'     => ['label' => 'Set up SMS gateways and automatic messages',                       'scoped' => false],
        ],

        'Certificates' => [
            'certificates.view'  => ['label' => 'See issued certificates and the certificate report',          'scoped' => false],
            'certificates.issue' => ['label' => 'Issue, print, deliver and cancel certificates',               'scoped' => false],
            'certificates.setup' => ['label' => 'Set up certificate types and design certificate templates',   'scoped' => false],
        ],

        'Routine' => [
            'routine.view'   => ['label' => 'See published class and teacher routines (a teacher sees their own timetable)', 'scoped' => false],
            'routine.manage' => ['label' => 'Make, edit and publish routines; set periods and working days',                   'scoped' => false],
        ],

        'Academic Calendar' => [
            'calendar.view'   => ['label' => 'See the academic calendar',                                   'scoped' => false],
            'calendar.manage' => ['label' => 'Add and change dates, weekly off days and term dates',        'scoped' => false],
            'calendar.close'  => ['label' => 'Declare an emergency closure and make-up days',               'scoped' => false],
        ],

        'Class Test' => [
            'classtest.own'    => ['label' => 'Make class tests and enter marks for own subjects',        'scoped' => false],
            'classtest.manage' => ['label' => "See every teacher's class tests, and make or change them", 'scoped' => false],
        ],

        'Homework' => [
            'homework.own'    => ['label' => 'Give homework for own routine classes',                  'scoped' => false],
            'homework.manage' => ['label' => "See every teacher's homework, and give or change it",    'scoped' => false],
        ],

        'Teaching Plan' => [
            'teaching.own'        => ['label' => 'Own teaching plans, daily log and lesson plans',              'scoped' => false],
            'teaching.view_all'   => ['label' => "See every teacher's plans, logs, progress and reports",       'scoped' => false],
            'teaching.manage_all' => ['label' => "Create and edit any teacher's plans and logs",                'scoped' => false],
            'teaching.approve'    => ['label' => 'Approve or return yearly teaching plans',                     'scoped' => false],
            'teaching.review'     => ['label' => "Leave review comments on a teacher's progress",               'scoped' => false],
            'teaching.edit_past'  => ['label' => 'Edit daily logs older than the allowed number of days',       'scoped' => false],
            'teaching.syllabus'   => ['label' => 'Manage the Syllabus Master',                                  'scoped' => false],
            'teaching.settings'   => ['label' => 'Teaching Plan settings, holidays and personal permissions',   'scoped' => false],
        ],

        'Classes' => [
            'classes.view'   => ['label' => 'View classes',                       'scoped' => true],
            'subjects.manage' => ['label' => 'Manage the academic setup: subjects, study groups and curriculum templates', 'scoped' => false],
            'classes.manage' => ['label' => 'Create / edit / delete classes and assign class teachers', 'scoped' => false],
        ],

        'Attendance' => [
            'attendance.view'             => ['label' => 'View attendance, records and the register',                      'scoped' => true],
            'attendance.take'             => ['label' => 'Take attendance',                                                'scoped' => true],
            'attendance.edit'             => ['label' => 'Correct submitted attendance within the allowed days',           'scoped' => true],
            'attendance.edit_old'         => ['label' => 'Take or correct attendance older than the allowed days',         'scoped' => true],
            'attendance.override_holiday' => ['label' => 'Take attendance on a holiday, weekly off day or closure',        'scoped' => false],
            'attendance.leave'            => ['label' => 'Record student leave applications',                              'scoped' => true],
            'attendance.leave_approve'    => ['label' => 'Approve or reject student leave',                                'scoped' => true],
            'attendance.reports'          => ['label' => 'Attendance reports',                                             'scoped' => true],
            'attendance.export'           => ['label' => 'Export attendance reports to Excel / CSV',                       'scoped' => true],
            'attendance.print'            => ['label' => 'Print attendance sheets and registers',                          'scoped' => true],
            'attendance.settings'         => ['label' => 'Attendance settings: mode, rules and thresholds',                'scoped' => false],
        ],

        'Results' => [
            'results.view'  => ['label' => 'Open the marks-entry sheet (subject teachers see only their own subject)', 'scoped' => true],
            'results.enter' => ['label' => 'Enter / edit marks (class teacher: any unlocked subject; subject teacher: own subject)', 'scoped' => true],
            'results.compile' => ['label' => 'See the complete class result — all subjects, totals and ranking', 'scoped' => true],
            'results.lock'  => ['label' => 'Lock results',              'scoped' => true],
            'results.unlock' => ['label' => 'Unlock locked results',    'scoped' => false],
        ],

        'Exams' => [
            'exams.manage'  => ['label' => 'Set up exams: weights, result rules, grading scale, subject parts and marks', 'scoped' => false],
            'exams.publish' => ['label' => 'Open, close and publish exams / results',                                    'scoped' => false],
        ],

        'HR' => [
            'hr.view'       => ['label' => 'See teacher and staff lists, profiles, training and committees (no salary or files)', 'scoped' => false],
            'hr.manage'     => ['label' => 'Add and change teacher and staff records, documents and training',                    'scoped' => false],
            'hr.salary'     => ['label' => 'See and change salary and bank details',                                             'scoped' => false],
            'hr.committees' => ['label' => 'Manage committees, their members and meetings',                                      'scoped' => false],
            'hr.leave'         => ['label' => 'Enter and see teacher and staff leave, balances and leave reports',                'scoped' => false],
            'hr.leave_approve' => ['label' => 'Approve or reject teacher and staff leave (the head teacher)',                     'scoped' => false],
        ],

        'Accounts' => [
            'accounts.view'       => ['label' => 'See the accounts: chart, fiscal years, balances and setup',                          'scoped' => false],
            'accounts.setup'      => ['label' => 'Change the chart of accounts, fiscal years, opening balances, cash, bank and payment methods; record, correct and cancel income and expense', 'scoped' => false],
            'accounts.year_close' => ['label' => 'Close a fiscal year',                                                                'scoped' => false],
            'accounts.president_approve' => ['label' => 'Give the approval of the committee President on amounts above the limit',     'scoped' => false],
            'accounts.approval_rules'    => ['label' => 'Set the amounts above which the President must approve',                        'scoped' => false],
        ],

        'Payroll' => [
            'payroll.view'    => ['label' => 'See salaries, salary sheets and advances',                              'scoped' => false],
            'payroll.manage'  => ['label' => 'Set salaries, make salary sheets, pay salaries and give advances',    'scoped' => false],
            'payroll.approve' => ['label' => 'Approve salary sheets and reverse salary, payments or advances',      'scoped' => false],
        ],

        'Promotion' => [
            'promotion.propose' => ['label' => 'Propose yearly promotion for a class', 'scoped' => true],
            'promotion.run'     => ['label' => 'Run / approve yearly promotion',       'scoped' => false],
        ],

        'Fees & finance' => [
            'fees.view'              => ['label' => 'View fee screens and student dues', 'scoped' => false],
            'fees.view_dues'         => ['label' => 'View which students of a class have dues (read only)', 'scoped' => true],
            'fees.collect'           => ['label' => 'Collect payments and print receipts', 'scoped' => false],
            'fees.discount'          => ['label' => 'Give discounts at collection and request waivers', 'scoped' => false],
            'fees.waive_late'        => ['label' => 'Waive a late fee at collection',    'scoped' => false],
            'fees.manage_structures' => ['label' => 'Fee heads, amounts, rules, receipt settings and raising dues', 'scoped' => false],
            'fees.reverse'           => ['label' => 'Request receipt cancellations and refunds', 'scoped' => false],
            'fees.approve'           => ['label' => 'Approve waivers, receipt cancellations and refunds', 'scoped' => false],
            'fees.reports'           => ['label' => 'Due list and student ledger',       'scoped' => false],
        ],

        'Administration' => [
            'dashboard.view'  => ['label' => 'Admin dashboard',                 'scoped' => false],
            'users.manage'    => ['label' => 'Manage user accounts',            'scoped' => false],
            'roles.manage'    => ['label' => 'Manage roles and permissions',    'scoped' => false],
            'website.manage'  => ['label' => 'Manage the public website',       'scoped' => false],
            'gallery.manage'  => ['label' => 'Manage the photo gallery',        'scoped' => false],
            'audit.view'      => ['label' => 'View the audit log',              'scoped' => false],
        ],
    ],

    /*
    | Roles created by the migration. Admin can edit them (except `admin`, which
    | always has everything) and add new roles from the Roles screen.
    */
    'default_roles' => [

        'admin' => [
            'name'      => 'Administrator',
            'description' => 'Full access to everything.',
            'abilities' => ['*'],
        ],

        'teacher' => [
            'name'      => 'Teacher (class teacher)',
            'description' => 'Works only with the classes they are class teacher of.',
            'abilities' => [
                'students.view:own',
                'classes.view:own',
                'attendance.view:own', 'attendance.take:own', 'attendance.edit:own', 'attendance.leave:own',
                'attendance.reports:own', 'attendance.export:own', 'attendance.print:own',
                'results.view:own', 'results.enter:own', 'results.lock:own', 'results.compile:own',
                'promotion.propose:own',
                'fees.view_dues:own',
                'routine.view',
                'teaching.own',
                'homework.own',
                'classtest.own',
                'calendar.view',
            ],
        ],

        'head_teacher' => [
            'name'      => 'Head Teacher',
            'description' => 'Follows the teaching of the whole school: plans, daily logs and progress; approves and reviews.',
            'abilities' => [
                'teaching.own', 'teaching.view_all', 'teaching.approve', 'teaching.review', 'teaching.syllabus', 'teaching.edit_past',
                'homework.own', 'homework.manage',
                'classtest.own', 'classtest.manage',
                'classes.view', 'students.view', 'routine.view',
                'calendar.view', 'calendar.manage', 'calendar.close',
                'attendance.view', 'attendance.reports', 'attendance.export', 'attendance.print', 'attendance.leave', 'attendance.leave_approve',
                'hr.leave', 'hr.leave_approve',
                'accounts.view', 'fees.view', 'fees.view_dues', 'fees.reports', 'fees.approve',
                'payroll.view', 'payroll.approve',
            ],
        ],

        'exam_controller' => [
            'name'      => 'Exam controller',
            'description' => 'Sets up exams and result rules, oversees marking and publishes results.',
            'abilities' => [
                'exams.manage', 'exams.publish',
                'classtest.manage',
                'results.view', 'results.enter', 'results.lock', 'results.unlock', 'results.compile',
                'students.view', 'classes.view',
            ],
        ],

        'finance_head' => [
            'name'      => 'Finance head',
            'description' => 'Runs the finance department: all fee actions and reports.',
            'abilities' => [
                'students.view', 'classes.view',
                'fees.view', 'fees.view_dues', 'fees.collect', 'fees.discount',
                'fees.manage_structures', 'fees.reverse', 'fees.reports', 'fees.approve', 'fees.waive_late',
                'payroll.view', 'payroll.manage', 'payroll.approve',
            ],
        ],

        'cashier' => [
            'name'      => 'Cashier',
            'description' => 'Looks up students and collects payments.',
            'abilities' => ['students.view', 'classes.view', 'fees.view', 'fees.collect'],
        ],

        'accountant' => [
            'name'      => 'Accountant',
            'description' => 'Looks up students and their dues, collects admission and other fees, reads finance reports.',
            'abilities' => [
                'students.view', 'classes.view',
                'fees.view', 'fees.view_dues', 'fees.collect', 'fees.reports', 'fees.discount', 'fees.waive_late', 'fees.manage_structures', 'fees.reverse',
                'students.admission_payments',
                'accounts.view', 'accounts.setup', 'accounts.year_close', 'payroll.view', 'payroll.manage',
            ],
        ],

        'committee_president' => [
            'name'      => 'Committee President',
            'description' => 'Sees the accounts and gives the approvals reserved for the President.',
            'abilities' => ['accounts.view', 'payroll.view', 'accounts.president_approve'],
        ],

        'user' => [
            'name'      => 'Public user',
            'description' => 'Registered visitor — no staff access.',
            'abilities' => [],
        ],
    ],

    /** Roles that cannot be deleted or renamed (their slug is used by the code). */
    'system_roles' => ['admin', 'teacher', 'exam_controller', 'finance_head', 'cashier', 'accountant', 'user'],
];

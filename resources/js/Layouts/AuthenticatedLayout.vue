<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink.vue';
import PublicNavbar from '@/Components/PublicNavbar.vue';
import PublicFooter from '@/Components/PublicFooter.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { useTheme } from '@/composables/useTheme';

const page = usePage();

const showingNavigationDropdown = ref(false);

const user = computed(() => page.props.auth?.user);

// ✅ Admin check
const isAdmin = computed(() => user.value?.role === 'admin');

// ✅ User check (student/parent)
const isUser = computed(() => user.value?.role === 'user');

// ============================================================
// ✅ THEME — dark/light toggle
// ============================================================
const { theme, toggleTheme, initTheme } = useTheme();

onMounted(() => {
    initTheme();
});

// ============================================================
// ✅ USER DROPDOWN (navbar) — nijer click-outside logic
// ============================================================
const userDropdownOpen = ref(false);
const userDropdownRef = ref(null);

const toggleUserDropdown = () => {
    userDropdownOpen.value = !userDropdownOpen.value;
};

const closeUserDropdown = () => {
    userDropdownOpen.value = false;
};

const handleClickOutside = (event) => {
    if (userDropdownRef.value && !userDropdownRef.value.contains(event.target)) {
        userDropdownOpen.value = false;
    }
};

const handleEscape = (event) => {
    if (event.key === 'Escape') {
        userDropdownOpen.value = false;
    }
};

onMounted(() => {
    document.addEventListener('click', handleClickOutside);
    document.addEventListener('keydown', handleEscape);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleClickOutside);
    document.removeEventListener('keydown', handleEscape);
});

// ============================================================
// ✅ SCHOOL DATA — backend theke ase (page.props.school)
// ============================================================
const school = computed(() => page.props.school ?? {});

const schoolName = computed(() => school.value?.name || 'School');

const schoolLogo = computed(() => {
    const logo = school.value?.logo;
    if (!logo) return null;
    if (logo.startsWith('http')) return logo;
    return `/storage/${logo.replace(/^\/+/, '')}`;
});

// ============================================================
// NAVIGATION
// ============================================================
// Each item names the ability it needs (see config/abilities.php).
// A parent with no visible children is hidden.
// anyone who uses the Teaching Plan module in any way
const TEACHING = ['teaching.own', 'teaching.view_all', 'teaching.manage_all', 'teaching.approve', 'teaching.review'];
const TEACHING_ALL = ['teaching.view_all', 'teaching.manage_all', 'teaching.approve', 'teaching.review'];

const navigation = [
    { name: 'Dashboard', icon: 'dashboard', route: '/dashboard', ability: 'dashboard.view' },
    {
        name: 'Student Module',
        icon: 'graduation',
        route: '/student-module/students',
        ability: 'students.view',
        children: [
            { name: 'Student Entry', icon: 'students', route: '/student-module/students', ability: 'students.view' },
            { name: 'Quick Student Entry', icon: 'students', route: '/student-module/students/quick', ability: 'students.create' },
            { name: 'Admission Form', icon: 'students', route: '/student-module/admission-form', ability: ['students.create', 'students.edit'] },
            { name: 'Online Admission Report', icon: 'students', route: '/student-module/online-admissions', ability: 'students.online_admission' },
            { name: 'Admission Payment Summary', icon: 'students', route: '/student-module/admission-payments', ability: 'students.admission_payments' },
            { name: 'Import Student', icon: 'students', route: '/student-module/import', ability: 'students.import_students' },
            { name: 'Student Image Upload', icon: 'students', route: '/student-module/images', ability: 'students.manage_images' },
            { name: 'Student Subjects', icon: 'students', route: '/student-module/subjects', ability: 'students.manage_subjects' },
            { name: 'Change Requests', icon: 'students', route: '/student-module/change-requests', ability: 'students.approve_change' },
            { name: 'Student Promotion (Auto)', icon: 'students', route: '/student-module/promotion/auto', ability: 'students.promote_students' },
            { name: 'Student Promotion (Manual)', icon: 'students', route: '/student-module/promotion/manual', ability: 'students.promote_students' },
            { name: 'Transfers', icon: 'students', route: '/student-module/transfers', ability: ['students.request_transfer', 'students.approve_transfer'] },
            { name: 'Certificate Register', icon: 'students', route: '/student-module/certificates', ability: 'students.view_certificates' },
            { name: 'Student Report', icon: 'students', route: '/student-module/reports', ability: 'students.reports' },
            { name: 'Student Statistics Report', icon: 'students', route: '/student-module/statistics', ability: 'students.reports' },
        ]
    },
    {
        name: 'Attendance',
        icon: 'attendance',
        route: '/attendance',
        ability: ['attendance.view', 'attendance.take', 'attendance.reports', 'attendance.leave', 'attendance.leave_approve', 'attendance.settings'],
        children: [
            { name: 'Take Attendance', icon: 'attendance', route: '/attendance', ability: ['attendance.take', 'attendance.view'] },
            { name: 'Attendance Records', icon: 'classes', route: '/attendance/records', ability: 'attendance.view' },
            { name: 'Attendance Register', icon: 'classes', route: '/attendance/register', ability: 'attendance.view' },
            { name: 'Student Leave', icon: 'classes', route: '/attendance/leave', ability: ['attendance.leave', 'attendance.leave_approve'] },
            { name: 'Reports', icon: 'results', route: '/attendance/reports', ability: 'attendance.reports' },
            { name: 'Settings', icon: 'classes', route: '/attendance/settings', ability: 'attendance.settings' },
        ],
    },
    {
        name: 'Exam Module',
        icon: 'results',
        route: '/exam',
        ability: ['exams.manage', 'exams.publish', 'results.view', 'results.enter', 'results.compile'],
        children: [
            { name: 'Create Exam and Config', icon: 'classes', route: '/exam/create', ability: 'exams.manage', section: 'Exam Setup' },
            { name: 'Exam List and Filter', icon: 'classes', route: '/exam/list', ability: ['exams.manage', 'exams.publish'], section: 'Exam Setup' },
            { name: 'Exam Routine', icon: 'attendance', route: '/exam/routine', ability: ['exams.manage', 'exams.publish', 'results.view'], section: 'Exam Setup' },
            { name: 'Admit Card Issue', icon: 'classes', route: '/exam/admit-cards', ability: 'exams.manage', section: 'Exam Setup' },
            { name: 'Exam Seat Plan', icon: 'classes', route: '/exam/seat-plan', ability: 'exams.manage', section: 'Exam Setup' },
            { name: 'Exam Summary', icon: 'classes', route: '/exam/summary', ability: ['results.view', 'exams.manage'], section: 'Exam Setup' },
            { name: 'Mark Entry', icon: 'classes', route: '/exam/marks/entry', ability: 'results.view', section: 'Mark' },
            { name: 'Class Wise Mark Entry', icon: 'classes', route: '/exam/marks/class-entry', ability: 'results.view', section: 'Mark' },
            { name: 'Mark Entry Blank Sheet', icon: 'classes', route: '/exam/marks/blank-sheet', ability: 'results.view', section: 'Mark' },
            { name: 'Exam Wise Result', icon: 'classes', route: '/exam/results/exam-wise', ability: ['results.compile', 'exams.publish'], section: 'Result' },
            { name: 'Class Wise Result', icon: 'classes', route: '/exam/results/class-wise', ability: ['results.compile', 'exams.publish'], section: 'Result' },
            { name: 'Report Generation', icon: 'classes', route: '/exam/results/reports', ability: ['results.compile', 'exams.publish'], section: 'Result' },
            { name: 'Per Student Result', icon: 'classes', route: '/exam/results/student', ability: ['results.compile', 'exams.publish'], section: 'Result' },
            { name: 'Import Result', icon: 'classes', route: '/exam/results/import', ability: 'results.enter', section: 'Result' },
            { name: 'Export Result', icon: 'classes', route: '/exam/results/export', ability: ['results.compile', 'exams.publish'], section: 'Result' },
        ],
    },
    {
        name: 'Accounts',
        icon: 'fees',
        route: '/accounts',
        ability: ['accounts.view', 'accounts.setup', 'fees.view', 'fees.collect', 'fees.manage_structures', 'fees.approve', 'fees.discount', 'payroll.view', 'payroll.manage', 'payroll.approve', 'accounts.president_approve'],
        children: [
            { name: 'Income & Expense', icon: 'users', route: '/accounts/income-expense', ability: ['accounts.view', 'accounts.setup'] },
            { name: 'Fee Collection', icon: 'users', route: '/fees', ability: 'fees.collect', section: 'Student Fees' },
            { name: 'Receipts', icon: 'users', route: '/fees/receipts', ability: ['fees.view', 'fees.collect'], section: 'Student Fees' },
            { name: 'Student Due List', icon: 'users', route: '/fees/dues', ability: ['fees.reports', 'fees.view'], section: 'Student Fees' },
            { name: 'Student Ledger', icon: 'users', route: '/fees/ledger', ability: ['fees.reports', 'fees.view'], section: 'Student Fees' },
            { name: 'Fee Generation', icon: 'users', route: '/fees/generate', ability: 'fees.manage_structures', section: 'Student Fees' },
            { name: 'Waivers / Scholarship', icon: 'users', route: '/fees/waivers', ability: ['fees.discount', 'fees.approve', 'fees.manage_structures'], section: 'Student Fees' },
            { name: 'Due Cancellation', icon: 'users', route: '/fees/cancellations', ability: ['fees.reverse', 'fees.approve'], section: 'Student Fees' },
            { name: 'Cancel / Refund', icon: 'users', route: '/fees/requests', ability: ['fees.reverse', 'fees.approve'], section: 'Student Fees' },
            { name: 'Fee Heads', icon: 'users', route: '/fees/heads', ability: 'fees.manage_structures', section: 'Student Fees' },
            { name: 'Fee Setup', icon: 'users', route: '/fees/setup', ability: 'fees.manage_structures', section: 'Student Fees' },
            { name: 'Fee Rules', icon: 'users', route: '/fees/rules', ability: 'fees.manage_structures', section: 'Student Fees' },
            { name: 'Receipt Settings', icon: 'users', route: '/fees/receipt-settings', ability: 'fees.manage_structures', section: 'Student Fees' },
            { name: 'Salary Sheets', icon: 'users', route: '/payroll', ability: ['payroll.view', 'payroll.manage', 'payroll.approve'], section: 'Payroll' },
            { name: 'Advance / Loan', icon: 'users', route: '/payroll/advances', ability: ['payroll.view', 'payroll.manage', 'accounts.president_approve'], section: 'Payroll' },
            { name: 'Final Settlement', icon: 'users', route: '/payroll/settlement', ability: ['payroll.view', 'payroll.manage'], section: 'Payroll' },
            { name: 'Salary Structure', icon: 'users', route: '/payroll/structures', ability: ['payroll.view', 'payroll.manage'], section: 'Payroll' },
            { name: 'Salary Heads', icon: 'users', route: '/payroll/heads', ability: ['payroll.view', 'payroll.manage'], section: 'Payroll' },
            { name: 'Chart of Accounts', icon: 'users', route: '/accounts/chart', ability: ['accounts.view', 'accounts.setup'], section: 'Setup' },
            { name: 'Cash & Bank Accounts', icon: 'users', route: '/accounts/cash-bank', ability: ['accounts.view', 'accounts.setup'], section: 'Setup' },
            { name: 'Payment Methods', icon: 'users', route: '/accounts/payment-methods', ability: ['accounts.view', 'accounts.setup'], section: 'Setup' },
            { name: 'Fiscal Years', icon: 'users', route: '/accounts/years', ability: ['accounts.view', 'accounts.setup'], section: 'Setup' },
            { name: 'Opening Balances', icon: 'users', route: '/accounts/opening-balances', ability: ['accounts.view', 'accounts.setup'], section: 'Setup' },
        ],
    },
    {
        name: 'HR',
        icon: 'users',
        route: '/hr',
        ability: ['hr.view', 'hr.manage', 'hr.committees', 'hr.leave', 'hr.leave_approve'],
        children: [
            { name: 'Teacher Entry', icon: 'users', route: '/hr/teachers/create', ability: 'hr.manage', section: 'Teacher Management' },
            { name: 'Current Teachers', icon: 'users', route: '/hr/teachers', ability: ['hr.view', 'hr.manage'], section: 'Teacher Management' },
            { name: 'Old Teachers', icon: 'users', route: '/hr/teachers/old', ability: ['hr.view', 'hr.manage'], section: 'Teacher Management' },
            { name: 'Teacher ToT', icon: 'users', route: '/hr/teachers/training', ability: ['hr.view', 'hr.manage'], section: 'Teacher Management' },
            { name: 'Staff Entry', icon: 'users', route: '/hr/staff/create', ability: 'hr.manage', section: 'Staff Management' },
            { name: 'Current Staff', icon: 'users', route: '/hr/staff', ability: ['hr.view', 'hr.manage'], section: 'Staff Management' },
            { name: 'Old Staff', icon: 'users', route: '/hr/staff/old', ability: ['hr.view', 'hr.manage'], section: 'Staff Management' },
            { name: 'Staff ToT', icon: 'users', route: '/hr/staff/training', ability: ['hr.view', 'hr.manage'], section: 'Staff Management' },
            { name: 'Leave Types', icon: 'users', route: '/hr/leave/types', ability: 'hr.manage', section: 'Leave Management' },
            { name: 'Leave Application', icon: 'users', route: '/hr/leave/apply', ability: ['hr.leave', 'hr.leave_approve'], section: 'Leave Management' },
            { name: 'Leave Approval', icon: 'users', route: '/hr/leave/approval', ability: ['hr.leave_approve', 'hr.committees'], section: 'Leave Management' },
            { name: 'Leave Balance', icon: 'users', route: '/hr/leave/balance', ability: ['hr.leave', 'hr.leave_approve'], section: 'Leave Management' },
            { name: 'Leave Reports', icon: 'users', route: '/hr/leave/reports', ability: ['hr.leave', 'hr.leave_approve'], section: 'Leave Management' },
            { name: 'Committees', icon: 'users', route: '/hr/committees', ability: ['hr.view', 'hr.committees'], section: 'Committee Management' },
            { name: 'HR Setup', icon: 'users', route: '/hr/settings', ability: ['hr.manage', 'hr.committees'], section: 'Setup' },
        ],
    },
    {
        name: 'Classes',
        icon: 'classes',
        route: '/classes',
        ability: 'classes.view',
        children: [
            { name: 'Classes Management', icon: 'classes', route: '/classesmanagement', ability: 'classes.view' },
            { name: 'Create Class', icon: 'create', route: '/classes/create', ability: 'classes.manage' },
            { name: 'Subject Teachers', icon: 'users', route: '/subject-teachers', ability: 'classes.manage' },
        ]
    },
    {
        name: 'Routine',
        icon: 'attendance',
        route: '/routine',
        ability: ['routine.view', 'routine.manage'],
        children: [
            { name: 'Class Routines', icon: 'classes', route: '/routine', ability: ['routine.view', 'routine.manage'] },
            { name: 'Daily Routine', icon: 'attendance', route: '/routine/daily', ability: ['routine.view', 'routine.manage'] },
            { name: 'Off Days', icon: 'attendance', route: '/routine/off-days', ability: ['routine.view', 'routine.manage'] },
            { name: 'Teacher Routines', icon: 'users', route: '/routine/teachers', ability: ['routine.view', 'routine.manage'] },
            { name: 'Periods & Days', icon: 'classes', route: '/routine/periods', ability: 'routine.manage' },
        ]
    },
    {
        name: 'Teaching Plan',
        icon: 'results',
        route: '/teaching',
        ability: TEACHING,
        children: [
            { name: 'Today (Daily Log)', icon: 'attendance', route: '/teaching/log', ability: ['teaching.own', 'teaching.manage_all'] },
            { name: 'School Overview', icon: 'dashboard', route: '/teaching', ability: TEACHING_ALL },
            { name: 'Plans', icon: 'classes', route: '/teaching/plans', ability: TEACHING },
            { name: 'Progress & Reports', icon: 'results', route: '/teaching/progress', ability: TEACHING },
            { name: 'Setup', icon: 'classes', route: '/teaching/syllabus', ability: ['teaching.syllabus', 'teaching.settings'] },
        ]
    },
    { name: 'Academic Calendar', icon: 'attendance', route: '/calendar', ability: ['calendar.view', 'calendar.manage', 'calendar.close'] },
    {
        name: 'SMS',
        icon: 'results',
        route: '/sms',
        ability: ['sms.view', 'sms.send', 'sms.templates', 'sms.setup'],
        children: [
            { name: 'SMS Dashboard', icon: 'dashboard', route: '/sms', ability: ['sms.view', 'sms.send', 'sms.setup'] },
            { name: 'SMS Setup', icon: 'create', route: '/sms/setup', ability: ['sms.setup', 'sms.view'] },
            { name: 'SMS List', icon: 'classes', route: '/sms/templates', ability: ['sms.view', 'sms.templates', 'sms.send'] },
            { name: 'SMS Send', icon: 'users', route: '/sms/send', ability: 'sms.send' },
            { name: 'SMS Report', icon: 'results', route: '/sms/report', ability: 'sms.view' },
        ],
    },
    {
        name: 'ID Card',
        icon: 'students',
        route: '/id-cards',
        ability: ['idcards.view', 'idcards.issue', 'idcards.design'],
        children: [
            { name: 'Student ID Card', icon: 'students', route: '/id-cards/student', ability: 'idcards.issue' },
            { name: 'Teacher ID Card', icon: 'users', route: '/id-cards/teacher', ability: 'idcards.issue' },
            { name: 'Staff ID Card', icon: 'users', route: '/id-cards/staff', ability: 'idcards.issue' },
            { name: 'Card Designs', icon: 'create', route: '/id-cards/designs', ability: 'idcards.design' },
            { name: 'ID Card History', icon: 'results', route: '/id-cards/history', ability: ['idcards.view', 'idcards.issue'] },
        ],
    },
    {
        name: 'Certificates',
        icon: 'results',
        route: '/certificates',
        ability: ['certificates.view', 'certificates.issue', 'certificates.setup'],
        children: [
            { name: 'Certificate Type Setup', icon: 'classes', route: '/certificates/types', ability: 'certificates.setup' },
            { name: 'Certificate Template Setup', icon: 'create', route: '/certificates/templates', ability: 'certificates.setup' },
            { name: 'Certificate Issue', icon: 'students', route: '/certificates/issue', ability: 'certificates.issue' },
            { name: 'Certificate Delivery', icon: 'users', route: '/certificates/delivery', ability: 'certificates.issue' },
            { name: 'Certificate Report', icon: 'results', route: '/certificates/report', ability: ['certificates.view', 'certificates.issue'] },
        ],
    },
    {
        name: 'School Book Library',
        icon: 'classes',
        route: '/library/school',
        ability: ['library.school.view', 'library.school.manage'],
        children: [
            { name: 'Dashboard', icon: 'dashboard', route: '/library/school', ability: ['library.school.view', 'library.school.manage'] },
            { name: 'Books & Catalogue', icon: 'classes', route: '/library/school/books', ability: ['library.school.view', 'library.school.manage'] },
            { name: 'Stock & Receive', icon: 'create', route: '/library/school/stock', ability: ['library.school.view', 'library.school.manage'] },
            { name: 'Distribution & Return', icon: 'students', route: '/library/school/distribution', ability: ['library.school.view', 'library.school.manage'] },
            { name: 'Reports', icon: 'results', route: '/library/school/reports', ability: ['library.school.view', 'library.school.manage'] },
        ],
    },
    {
        name: 'School Business Library',
        icon: 'fees',
        route: '/library/business',
        ability: ['library.business.view', 'library.business.manage'],
        children: [
            { name: 'Dashboard', icon: 'dashboard', route: '/library/business', ability: ['library.business.view', 'library.business.manage'] },
            { name: 'Books & Pricing', icon: 'classes', route: '/library/business/books', ability: ['library.business.view', 'library.business.manage'] },
            { name: 'Customers', icon: 'users', route: '/library/business/parties/customer', ability: ['library.business.view', 'library.business.manage'] },
            { name: 'Suppliers', icon: 'users', route: '/library/business/parties/supplier', ability: ['library.business.view', 'library.business.manage'] },
            { name: 'Purchases', icon: 'create', route: '/library/business/trades/purchase', ability: ['library.business.view', 'library.business.manage'] },
            { name: 'Sales', icon: 'create', route: '/library/business/trades/sale', ability: ['library.business.view', 'library.business.manage'] },
            { name: 'Stock', icon: 'classes', route: '/library/business/stock', ability: ['library.business.view', 'library.business.manage'] },
            { name: 'Dues & Payments', icon: 'fees', route: '/library/business/dues', ability: ['library.business.view', 'library.business.manage'] },
            { name: 'Income, Expense & Cash', icon: 'fees', route: '/library/business/money', ability: ['library.business.view', 'library.business.manage'] },
            { name: 'Reports', icon: 'results', route: '/library/business/reports', ability: ['library.business.view', 'library.business.manage'] },
        ],
    },
    {
        name: 'Library Setup',
        icon: 'classes',
        route: '/library/setup',
        ability: ['library.setup', 'library.transfer', 'library.approve'],
        children: [
            { name: 'Categories, Types & Heads', icon: 'create', route: '/library/setup', ability: 'library.setup' },
            { name: 'Book Transfers', icon: 'users', route: '/library/transfers', ability: ['library.transfer', 'library.approve'] },
        ],
    },
    { name: 'Subjects', icon: 'classes', route: '/subjects', ability: 'subjects.manage' },
    { name: 'Study Groups', icon: 'classes', route: '/study-groups', ability: 'subjects.manage' },
    { name: 'Curriculum', icon: 'classes', route: '/curriculum', ability: 'subjects.manage' },
    { name: 'Shifts & Mediums', icon: 'classes', route: '/class-settings', ability: 'classes.manage' },
    {
        name: 'Website Management',
        icon: 'website',
        route: '/website-management',
        ability: 'website.manage',
        children: [
            { name: 'Website Settings', icon: 'website-settings', route: '/website-management/settings' },
            { name: 'Home Page', icon: 'home-page', route: '/website-management/home-page' },
            { name: 'About School', icon: 'about-school', route: '/website-management/about-school' },
            { name: 'Notices', icon: 'notices', route: '/website-management/notices' },
            { name: 'Events', icon: 'events', route: '/website-management/events' },
            { name: 'Contact Information', icon: 'contact-info', route: '/website-management/contact-info' },
            { name: 'Messages', icon: 'messages', route: '/website-management/messages' },
        ]
    },
    { name: 'Gallery', icon: 'gallery', route: '/gallery', ability: 'gallery.manage' },
    { name: 'Users', icon: 'users', route: '/users', ability: 'users.manage' },
    { name: 'Roles & Permissions', icon: 'users', route: '/roles', ability: 'roles.manage' },
];

// ============================================================
// ✅ ABILITY-BASED MENU
// The server shares auth.abilities; this only decides what to SHOW.
// (Every route is protected again on the server.)
// ============================================================
const abilities = computed(() => page.props.auth?.abilities ?? []);

const can = (key) => {
    if (!key) return true;
    const list = abilities.value;
    return list.includes('*') || list.includes(key) || list.includes(key + ':own');
};

// The order of the sidebar, under its headings. This list decides what comes after what; a menu left out of it
// still shows, at the end.
const MENU_GROUPS = {
    '': ['Dashboard'],
    'Academic Setup': ['Shifts & Mediums', 'Classes', 'Subjects', 'Study Groups', 'Curriculum'],
    'Students': ['Student Module', 'Attendance', 'ID Card', 'Certificates'],
    'Teaching & Exam': ['Academic Calendar', 'Routine', 'Teaching Plan', 'Exam Module'],
    'HR & Finance': ['HR', 'Accounts'],
    'Library': ['School Book Library', 'School Business Library', 'Library Setup'],
    'Communication & Website': ['SMS', 'Website Management', 'Gallery'],
    'System': ['Users', 'Roles & Permissions'],
};
const MENU_ORDER = Object.entries(MENU_GROUPS).flatMap(([group, names]) => names.map((name) => ({ name, group })));
const menuPlace = (name) => {
    const at = MENU_ORDER.findIndex((m) => m.name === name);
    return at < 0 ? MENU_ORDER.length : at;
};

const filteredNavigation = computed(() => {
    // plain public "user" accounts have no staff menu at all
    if (isUser.value) {
        return [];
    }

    const walk = (items) => items
        .filter((item) => (Array.isArray(item.ability) ? item.ability.some((a) => can(a)) : can(item.ability)))
        .map((item) => (item.children ? { ...item, children: walk(item.children) } : item))
        .filter((item) => !item.children || item.children.length > 0);

    // the first menu a person may see in a group carries the group's heading
    let last = '';

    return walk(navigation)
        .sort((a, b) => menuPlace(a.name) - menuPlace(b.name))
        .map((item) => {
            const group = MENU_ORDER[menuPlace(item.name)]?.group ?? '';
            const heading = group !== last ? group : '';
            last = group;

            return { ...item, heading };
        });
});

// ============================================================
// ✅ EXPANDED MENUS — sessionStorage e save hoy
// ============================================================
const EXPANDED_KEY = 'sidebar:expandedMenus';
const SCROLL_KEY = 'sidebar:scrollTop';

const loadExpanded = () => {
    try {
        const raw = sessionStorage.getItem(EXPANDED_KEY);
        return raw ? JSON.parse(raw) : {};
    } catch (e) {
        return {};
    }
};

const expandedMenus = ref(loadExpanded());

watch(expandedMenus, (value) => {
    try {
        sessionStorage.setItem(EXPANDED_KEY, JSON.stringify(value));
    } catch (e) {
        // ignore storage errors
    }
}, { deep: true });

// Menus whose children carry a `section` open in two steps: the menu shows its sections, and one section at a
// time shows its pages.
const SECTION_KEY = 'sidebar:openSections';
const loadSections = () => {
    try {
        return JSON.parse(sessionStorage.getItem(SECTION_KEY)) || {};
    } catch (e) {
        return {};
    }
};
const openSections = ref(loadSections());

watch(openSections, (value) => {
    try {
        sessionStorage.setItem(SECTION_KEY, JSON.stringify(value));
    } catch (e) {
        // ignore storage errors
    }
}, { deep: true });

const activeSection = (menuName) => navigation.find((item) => item.name === menuName)?.children?.find((child) => child.name === activeMenu.value)?.section ?? null;

const toggleSection = (menuName, section) => {
    openSections.value[menuName] = openSections.value[menuName] === section ? null : section;
};

const toggleMenu = (menuName) => {
    expandedMenus.value[menuName] = !expandedMenus.value[menuName];

    // a menu being opened shows only its sections, except the one holding the current page
    if (expandedMenus.value[menuName]) {
        openSections.value[menuName] = activeSection(menuName);
    }
};

const isMenuExpanded = (menuName) => {
    return expandedMenus.value[menuName] || false;
};

// ✅ Sidebar scroll position preserve
const navScrollRef = ref(null);

const saveScroll = () => {
    try {
        if (navScrollRef.value) {
            sessionStorage.setItem(SCROLL_KEY, String(navScrollRef.value.scrollTop));
        }
    } catch (e) {
        // ignore storage errors
    }
};

onMounted(() => {
    try {
        const saved = sessionStorage.getItem(SCROLL_KEY);
        if (saved && navScrollRef.value) {
            navScrollRef.value.scrollTop = parseInt(saved, 10) || 0;
        }
    } catch (e) {
        // ignore storage errors
    }
});

// ============================================================
// ✅ ACTIVE MENU
// ============================================================
const currentRoute = computed(() => {
    const url = page.url || window.location.pathname;
    return url;
});

const activeMenu = ref('Dashboard');

const normalizePath = (path) => {
    const clean = (path || '').split('?')[0].split('#')[0].replace(/\/+$/, '');
    return clean || '/';
};

const routeMatches = (path, route) => {
    if (!route || route === '/') return false;
    return path === route || path.startsWith(route + '/');
};

const updateActiveMenu = () => {
    const currentPath = normalizePath(currentRoute.value);

    const candidates = [];
    for (const item of navigation) {
        if (item.children) {
            for (const child of item.children) {
                candidates.push({ name: child.name, route: child.route, parent: item.name });
            }
        }
        candidates.push({ name: item.name, route: item.route, parent: null });
    }

    candidates.sort((a, b) => b.route.length - a.route.length);

    const match = candidates.find(c => routeMatches(currentPath, c.route));

    if (match) {
        activeMenu.value = match.name;
        if (match.parent) {
            expandedMenus.value[match.parent] = true;

            const section = activeSection(match.parent);
            if (section) {
                openSections.value[match.parent] = section;
            }
        }
    }
};

watch(currentRoute, () => {
    updateActiveMenu();
    closeUserDropdown();
}, { immediate: true });

const isParentActive = (item) => {
    return !!(item.children && item.children.some(child => activeMenu.value === child.name));
};

const isLeafActive = (item) => {
    return activeMenu.value === item.name && !item.children;
};

// A page is fetched as soon as its menu entry is pointed at (or touched), so the click opens it at once. The copy is
// kept for a few seconds only, and thrown away when anything is saved.
let warmTimer = null;
const cool = () => clearTimeout(warmTimer);
const warm = (item, wait = 80) => {
    cool();
    if (item.children || !item.route || item.route === window.location.pathname) return;
    warmTimer = setTimeout(() => router.prefetch(item.route, { method: 'get' }, { cacheFor: '10s' }), wait);
};
const stopFlush = router.on('start', (event) => {
    if (event.detail.visit.method !== 'get') router.flushAll();
});
onBeforeUnmount(() => {
    cool();
    stopFlush();
});

const selectMenu = (item) => {
    if (item.children) {
        toggleMenu(item.name);
        return;
    }

    activeMenu.value = item.name;
    showingNavigationDropdown.value = false;

    if (item.route) {
        router.visit(item.route);
    }
};

const selectChildMenu = (childItem) => {
    activeMenu.value = childItem.name;
    showingNavigationDropdown.value = false;

    if (childItem.route) {
        router.visit(childItem.route);
    }
};

const closeMobileMenu = () => {
    showingNavigationDropdown.value = false;
};
</script>

<template>
    <!-- ========================================================= -->
    <!-- ✅ USER LAYOUT — PublicNavbar + slot + PublicFooter       -->
    <!-- ========================================================= -->
    <div v-if="isUser" class="min-h-screen flex flex-col bg-slate-50 dark:bg-slate-950 transition-colors duration-300">
        <PublicNavbar />

        <main class="flex-1 w-full">
            <div class="mx-auto w-full max-w-[1600px]">
                <slot />
            </div>
        </main>

        <PublicFooter />
    </div>

    <!-- ========================================================= -->
    <!-- ✅ ADMIN / TEACHER LAYOUT — আগের মতোই                     -->
    <!-- ========================================================= -->
    <div v-else class="min-h-screen bg-slate-50 dark:bg-slate-950 transition-colors duration-300">

        <!-- MOBILE OVERLAY -->
        <div
            v-if="showingNavigationDropdown"
            class="fixed inset-0 z-40 bg-slate-950/50 backdrop-blur-sm lg:hidden"
            @click="closeMobileMenu"
        ></div>

        <!-- SIDEBAR -->
        <aside
            class="
                fixed inset-y-0 left-0 z-50
                flex w-[280px] flex-col
                bg-brand-900
                text-white
                border-r border-black/20
                transition-transform duration-300 ease-in-out
                lg:translate-x-0
            "
            :class="
                showingNavigationDropdown
                    ? 'translate-x-0'
                    : '-translate-x-full'
            "
        >

            <!-- SIDEBAR HEADER -->
            <div class="relative flex h-20 shrink-0 items-center justify-between border-b border-white/10 px-5 sm:px-6">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-white overflow-hidden">
                        <img v-if="schoolLogo" :src="schoolLogo" :alt="schoolName" class="h-full w-full object-contain p-1" />
                        <ApplicationLogo v-else class="h-7 w-auto fill-current text-blue-600" />
                    </div>

                    <div class="min-w-0">
                        <h1 class="truncate text-base font-bold tracking-tight">
                            {{ schoolName }}
                        </h1>
                        <p class="mt-0.5 truncate text-[11px] font-medium uppercase tracking-wider text-brand-300">
                            Management System
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    class="rounded-lg p-2 text-brand-200 transition hover:bg-white/10 hover:text-white lg:hidden"
                    @click="closeMobileMenu"
                >
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- SIDEBAR NAVIGATION -->
            <div
                ref="navScrollRef"
                @scroll.passive="saveScroll"
                class="sidebar-scroll flex-1 overflow-y-auto px-3 py-5 sm:px-4 sm:py-6"
            >
                <div class="mb-4 flex items-center justify-between px-3">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.16em] text-brand-300">
                        Main Menu
                    </p>

                    <span class="rounded border border-white/15 bg-white/5 px-2 py-0.5 text-[9px] font-semibold text-brand-200 uppercase">
                        {{ isAdmin ? 'ADMIN' : (user?.role ?? 'USER') }}
                    </span>
                </div>

                <nav class="space-y-1">
                    <template v-for="item in filteredNavigation" :key="item.name">
                        <p v-if="item.heading" class="px-3 pb-1 pt-4 text-[10px] font-semibold uppercase tracking-[0.16em] text-brand-300">{{ item.heading }}</p>

                        <!-- Parent Menu Item -->
                        <button
                            type="button"
                            @click="selectMenu(item)"
                            @mouseenter="warm(item)"
                            @mouseleave="cool"
                            @touchstart.passive="warm(item, 0)"
                            class="group relative flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm font-medium transition-colors duration-150"
                            :class="
                                isLeafActive(item)
                                    ? 'bg-white/15 text-white'
                                    : isParentActive(item)
                                        ? 'bg-white/10 text-white'
                                        : 'text-brand-200 hover:bg-white/5 hover:text-white'
                            "
                        >
                            <span
                                class="absolute -left-3 top-1/2 h-5 w-[3px] -translate-y-1/2 rounded-r bg-brand-300 transition-all duration-300 sm:-left-4"
                                :class="(isLeafActive(item) || isParentActive(item)) ? 'opacity-100' : 'opacity-0'"
                            ></span>

                            <div class="flex min-w-0 items-center gap-3">
                                <span
                                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg transition-colors duration-200"
                                    :class="
                                        isLeafActive(item)
                                            ? 'bg-white/20 text-white'
                                            : isParentActive(item)
                                                ? 'bg-blue-500/20 text-blue-300'
                                                : 'bg-white/5 text-brand-200 group-hover:bg-white/10 group-hover:text-white'
                                    "
                                >
                                    <svg v-if="item.icon === 'dashboard'" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 12l9-9 9 9M5 10v10h5v-6h4v6h5V10" />
                                    </svg>
                                    <svg v-else-if="item.icon === 'graduation'" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 3L1.5 8.25 12 13.5l8.5-4.25V15m-14-4.4V16c0 1.4 2.9 3 6.5 3s6.5-1.6 6.5-3v-5.4" />
                                    </svg>
                                    <svg v-else-if="item.icon === 'students'" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 20h5v-2a4 4 0 00-4-4h-1M9 20H4v-2a4 4 0 014-4h1m8-5a4 4 0 11-8 0 4 4 0 018 0zm-6 5a4 4 0 014-4" />
                                    </svg>
                                    <svg v-else-if="item.icon === 'student-management'" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                                    </svg>
                                    <svg v-else-if="item.icon === 'student-result'" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                    <svg v-else-if="item.icon === 'users'" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2m7-8a4 4 0 100-8 4 4 0 000 8zm9 8v-2a4 4 0 00-3-3.87m-1-8a4 4 0 010 7.75" />
                                    </svg>
                                    <svg v-else-if="item.icon === 'classes'" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 19.5A2.5 2.5 0 016.5 17H20M4 19.5A2.5 2.5 0 014 17V5a2 2 0 012-2h14v14H6.5A2.5 2.5 0 004 19.5z" />
                                    </svg>
                                    <svg v-else-if="item.icon === 'attendance'" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 11l3 3L22 4M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11" />
                                    </svg>
                                    <svg v-else-if="item.icon === 'gallery'" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg>
                                    <svg v-else-if="item.icon === 'exams'" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a3 3 0 006 0M9 5h6m-6 8h6m-6 4h4" />
                                    </svg>
                                    <svg v-else-if="item.icon === 'results'" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 19V9m7 10V5m7 14v-7M3 19h18" />
                                    </svg>
                                    <svg v-else-if="item.icon === 'fees'" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8c-2.21 0-4 1.343-4 3s1.79 3 4 3 4 1.343 4 3-1.79 3-4 3m0-12V5m0 14v-2M5 12h14" />
                                    </svg>
                                    <svg v-else-if="item.icon === 'reports'" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 19V5a2 2 0 012-2h12a2 2 0 012 2v14M8 17v-5m4 5V8m4 9v-7" />
                                    </svg>
                                    <svg v-else-if="item.icon === 'website'" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 21a9 9 0 100-18 9 9 0 000 18zM3.6 9h16.8M3.6 15h16.8M12 3a15 15 0 010 18M12 3a15 15 0 000 18" />
                                    </svg>
                                    <svg v-else-if="item.icon === 'create'" class="h-[18px] w-[18px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4v16m8-8H4" />
                                    </svg>
                                </span>

                                <span class="truncate">
                                    {{ item.name }}
                                </span>
                            </div>

                            <svg
                                v-if="item.children"
                                class="h-4 w-4 shrink-0 transition-transform duration-300"
                                :class="[
                                    isMenuExpanded(item.name) ? 'rotate-180' : '',
                                    isParentActive(item) ? 'text-white' : 'text-brand-300 group-hover:text-brand-100'
                                ]"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>

                        <!-- Child Menu Items -->
                        <div
                            v-if="item.children"
                            class="grid transition-[grid-template-rows,opacity] duration-300 ease-in-out"
                            :class="isMenuExpanded(item.name) ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0'"
                        >
                            <div class="overflow-hidden">
                                <div class="ml-[1.35rem] mt-1 space-y-0.5 border-l border-white/10 pb-1 pl-3">
                                    <template v-for="(child, index) in item.children" :key="child.name">
                                    <button v-if="child.section && child.section !== item.children[index - 1]?.section" type="button" @click="toggleSection(item.name, child.section)" :aria-expanded="openSections[item.name] === child.section" class="flex w-full items-center justify-between gap-2 rounded-lg text-left px-3 py-2.5 text-[10px] font-semibold uppercase tracking-widest text-brand-300 hover:text-white"><span>{{ child.section }}</span><svg class="h-3.5 w-3.5 shrink-0 transition-transform duration-200" :class="openSections[item.name] === child.section ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" /></svg></button>
                                    <button
                                                                                type="button"
                                        v-show="!child.section || openSections[item.name] === child.section"
                                        @click="selectChildMenu(child)"
                                        @mouseenter="warm(child)"
                                        @mouseleave="cool"
                                        @touchstart.passive="warm(child, 0)"
                                        class="group/child relative flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-sm transition-all duration-200"
                                        :class="
                                            activeMenu === child.name
                                                ? 'bg-white/15 font-medium text-white'
                                                : 'text-brand-200 hover:bg-white/5 hover:text-white'
                                        "
                                    >
                                        <span
                                            class="absolute -left-[1.04rem] top-1/2 h-1.5 w-1.5 -translate-y-1/2 rounded-full ring-2 ring-brand-900 transition-colors duration-200"
                                            :class="activeMenu === child.name ? 'bg-brand-300' : 'bg-brand-700 group-hover/child:bg-brand-300'"
                                        ></span>

                                        <svg v-if="child.icon === 'classes'" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 19.5A2.5 2.5 0 016.5 17H20M4 19.5A2.5 2.5 0 014 17V5a2 2 0 012-2h14v14H6.5A2.5 2.5 0 004 19.5z" />
                                        </svg>
                                        <svg v-else-if="child.icon === 'create'" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4v16m8-8H4" />
                                        </svg>
                                        <svg v-else-if="child.icon === 'fees'" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 8c-2.21 0-4 1.343-4 3s1.79 3 4 3 4 1.343 4 3-1.79 3-4 3m0-12V5m0 14v-2M5 12h14" />
                                        </svg>
                                        <svg v-else-if="child.icon === 'create-fee'" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4v16m8-8H4" />
                                        </svg>
                                        <svg v-else-if="child.icon === 'website-settings'" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        </svg>
                                        <svg v-else-if="child.icon === 'home-page'" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 12l9-9 9 9M5 10v10h5v-6h4v6h5V10" />
                                        </svg>
                                        <svg v-else-if="child.icon === 'about-school'" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                        <svg v-else-if="child.icon === 'teachers-staff'" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 20h5v-2a4 4 0 00-4-4h-1M9 20H4v-2a4 4 0 014-4h1m8-5a4 4 0 11-8 0 4 4 0 018 0zm-6 5a4 4 0 014-4" />
                                        </svg>
                                        <svg v-else-if="child.icon === 'notices'" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z" />
                                        </svg>
                                        <svg v-else-if="child.icon === 'events'" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                        </svg>
                                        <svg v-else-if="child.icon === 'gallery'" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                        </svg>
                                        <svg v-else-if="child.icon === 'contact-info'" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
                                        </svg>
                                        <svg v-else-if="child.icon === 'messages'" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 10h.01M12 10h.01M16 10h.01M21 12c0 4.418-4.03 8-9 8a9.86 9.86 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                        </svg>

                                        <span class="truncate text-[13px]">
                                            {{ child.name }}
                                        </span>
                                    </button>
                                    </template>
                                </div>
                            </div>
                        </div>

                    </template>
                </nav>
            </div>

            <!-- SIDEBAR USER -->
            <div class="border-t border-white/10 p-3 sm:p-4">
                <div class="flex items-center gap-3 rounded-xl border border-white/5 bg-white/5 p-3 transition-colors duration-200 hover:bg-white/[0.08]">
                    <div class="relative shrink-0">
                        <div class="flex h-10 w-10 items-center justify-center rounded-full bg-brand-600 text-sm font-semibold text-white ring-1 ring-white/20">
                            {{ user?.name?.charAt(0)?.toUpperCase() ?? 'U' }}
                        </div>
                        <span class="absolute -bottom-0.5 -right-0.5 h-3 w-3 rounded-full bg-emerald-400 ring-2 ring-slate-950"></span>
                    </div>

                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-white">
                            {{ user?.name ?? 'User' }}
                        </p>
                        <p class="truncate text-xs text-brand-300">
                            {{ user?.email ?? 'user@example.com' }}
                        </p>
                    </div>
                </div>
            </div>

        </aside>

        <!-- MAIN CONTENT -->
        <div class="lg:pl-[280px]">

            <!-- TOP NAVBAR -->
            <nav class="sticky top-0 z-30 border-b border-slate-200 dark:border-slate-800 bg-white/95 dark:bg-slate-900/95 shadow-sm backdrop-blur transition-colors duration-300">
                <div class="flex h-16 items-center justify-between px-4 sm:h-18 sm:px-6 lg:h-20 lg:px-8">

                    <!-- LEFT -->
                    <div class="flex min-w-0 items-center gap-3 sm:gap-4">
                        <button
                            type="button"
                            class="rounded-xl p-2.5 text-slate-500 dark:text-slate-400 transition hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-800 dark:hover:text-slate-100 lg:hidden"
                            @click="showingNavigationDropdown = !showingNavigationDropdown"
                        >
                            <svg v-if="!showingNavigationDropdown" class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                            </svg>
                            <svg v-else class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>

                        <div class="flex items-center gap-2 lg:hidden">
                            <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-white dark:bg-slate-800 sm:h-10 sm:w-10 overflow-hidden shadow-sm">
                                <img
                                    v-if="schoolLogo"
                                    :src="schoolLogo"
                                    :alt="schoolName"
                                    class="h-full w-full object-contain p-0.5"
                                />
                                <ApplicationLogo v-else class="h-5 w-auto fill-current text-blue-600 sm:h-6" />
                            </div>
                            <span class="hidden font-bold text-slate-800 dark:text-slate-100 sm:block truncate max-w-[150px]">
                                {{ schoolName }}
                            </span>
                        </div>

                        <div class="hidden min-w-0 lg:block">
                            <p class="text-[10px] font-semibold uppercase tracking-[0.15em] text-slate-400 dark:text-slate-500">
                                Administration
                            </p>
                            <h2 class="mt-0.5 truncate text-lg font-bold text-slate-800 dark:text-slate-100">
                                {{ activeMenu }}
                            </h2>
                        </div>

                        <div class="hidden min-w-0 md:block lg:hidden">
                            <h2 class="truncate text-base font-bold text-slate-800 dark:text-slate-100">
                                {{ activeMenu }}
                            </h2>
                        </div>
                    </div>

                    <!-- RIGHT -->
                    <div class="flex shrink-0 items-center gap-1 sm:gap-2 lg:gap-4">

                        <!-- BACK TO SITE -->
                        <Link
                            href="/"
                            title="Back to Site"
                            aria-label="Back to Site"
                            class="inline-flex h-9 sm:h-10 items-center justify-center whitespace-nowrap rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-2.5 sm:px-3.5 text-xs sm:text-sm font-semibold text-slate-600 dark:text-slate-200 transition-all duration-200 hover:border-blue-400 hover:bg-slate-50 dark:hover:bg-slate-700 hover:text-blue-600 dark:hover:text-blue-300 active:scale-95"
                        >
                            <span>Back to Site</span>
                        </Link>

                        <!-- THEME TOGGLE -->
                        <button
                            type="button"
                            @click="toggleTheme"
                            :title="theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'"
                            :aria-label="theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'"
                            class="relative inline-flex h-9 w-9 sm:h-10 sm:w-10 items-center justify-center rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-600 dark:text-amber-300 transition-all duration-300 hover:border-blue-400 dark:hover:border-amber-400 hover:bg-slate-50 dark:hover:bg-slate-700 active:scale-95"
                        >
                            <svg v-if="theme === 'dark'" class="h-4 w-4 sm:h-5 sm:w-5 transition-transform duration-300 hover:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
                            </svg>
                            <svg v-else class="h-4 w-4 sm:h-5 sm:w-5 transition-transform duration-300 hover:-rotate-12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                            </svg>
                        </button>

                        <div class="hidden h-8 w-px bg-slate-200 dark:bg-slate-700 sm:block"></div>

                        <!-- USER DROPDOWN -->
                        <div ref="userDropdownRef" class="relative">
                            <button
                                type="button"
                                @click.stop="toggleUserDropdown"
                                class="flex items-center gap-2 rounded-xl px-1.5 py-1 transition hover:bg-slate-50 dark:hover:bg-slate-800 focus:outline-none sm:gap-3 sm:px-2"
                            >
                                <div class="flex h-9 w-9 items-center justify-center rounded-full bg-brand-700 text-sm font-semibold text-white sm:h-10 sm:w-10">
                                    {{ user?.name?.charAt(0)?.toUpperCase() ?? 'U' }}
                                </div>

                                <div class="hidden text-left sm:block">
                                    <p class="max-w-[120px] truncate text-sm font-semibold text-slate-700 dark:text-slate-200 lg:max-w-[150px]">
                                        {{ user?.name ?? 'User' }}
                                    </p>
                                    <p class="text-xs capitalize text-slate-400 dark:text-slate-500">
                                        {{ user?.role ?? 'Administrator' }}
                                    </p>
                                </div>

                                <svg class="hidden h-4 w-4 text-slate-400 dark:text-slate-500 sm:block" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>

                            <Transition
                                enter-active-class="transition ease-out duration-200"
                                enter-from-class="opacity-0 scale-95"
                                enter-to-class="opacity-100 scale-100"
                                leave-active-class="transition ease-in duration-75"
                                leave-from-class="opacity-100 scale-100"
                                leave-to-class="opacity-0 scale-95"
                            >
                                <div
                                    v-if="userDropdownOpen"
                                    class="absolute right-0 z-50 mt-2 w-56 origin-top-right overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 py-1 shadow-xl ring-1 ring-black ring-opacity-5 dark:ring-white/5"
                                    @click="closeUserDropdown"
                                >
                                    <div class="border-b border-slate-100 dark:border-slate-800 px-4 py-4">
                                        <p class="text-sm font-bold text-slate-800 dark:text-slate-100">
                                            {{ user?.name ?? 'User' }}
                                        </p>
                                        <p class="mt-1 truncate text-xs text-slate-500 dark:text-slate-400">
                                            {{ user?.email ?? '' }}
                                        </p>
                                    </div>

                                    <Link
                                        :href="route('profile.edit')"
                                        class="block w-full px-4 py-2 text-start text-sm font-medium leading-5 text-slate-700 dark:text-slate-200 transition duration-150 ease-in-out hover:bg-slate-100 dark:hover:bg-slate-800 focus:outline-none"
                                    >
                                        Profile
                                    </Link>

                                    <Link
                                        :href="route('logout')"
                                        method="post"
                                        as="button"
                                        class="block w-full px-4 py-2 text-start text-sm font-medium leading-5 text-slate-700 dark:text-slate-200 transition duration-150 ease-in-out hover:bg-slate-100 dark:hover:bg-slate-800 focus:outline-none"
                                    >
                                        Log Out
                                    </Link>
                                </div>
                            </Transition>
                        </div>
                    </div>
                </div>

                <!-- MOBILE MENU -->
                <div v-if="showingNavigationDropdown" class="border-t border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-lg lg:hidden">
                    <div class="max-h-[calc(100vh-4rem)] overflow-y-auto px-3 py-4 sm:px-5">
                        <div class="space-y-1">
                            <template v-for="item in filteredNavigation" :key="item.name">
                                <p v-if="item.heading" class="px-4 pb-1 pt-4 text-[10px] font-semibold uppercase tracking-widest text-slate-500 dark:text-slate-400">{{ item.heading }}</p>
                                <button
                                    type="button"
                                    @click="selectMenu(item)"
                            @mouseenter="warm(item)"
                            @mouseleave="cool"
                            @touchstart.passive="warm(item, 0)"
                                    class="flex w-full items-center justify-between rounded-xl px-4 py-3 text-left text-sm font-medium transition"
                                    :class="
                                        activeMenu === item.name || (item.children && item.children.some(child => activeMenu === child.name))
                                            ? 'bg-blue-600 text-white'
                                            : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'
                                    "
                                >
                                    <span>{{ item.name }}</span>

                                    <svg
                                        v-if="item.children"
                                        class="h-4 w-4 transition-transform duration-200"
                                        :class="isMenuExpanded(item.name) ? 'rotate-180' : ''"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                    >
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                    </svg>
                                </button>

                                <div
                                    v-if="item.children && isMenuExpanded(item.name)"
                                    class="ml-4 space-y-0.5 border-l-2 border-slate-200 dark:border-slate-700 pl-3"
                                >
                                    <template v-for="(child, index) in item.children" :key="child.name">
                                    <button v-if="child.section && child.section !== item.children[index - 1]?.section" type="button" @click="toggleSection(item.name, child.section)" :aria-expanded="openSections[item.name] === child.section" class="flex w-full items-center justify-between gap-2 rounded-lg text-left px-4 py-2.5 text-[10px] font-semibold uppercase tracking-widest text-slate-500 hover:text-slate-800 dark:hover:text-slate-200"><span>{{ child.section }}</span><svg class="h-3.5 w-3.5 shrink-0 transition-transform duration-200" :class="openSections[item.name] === child.section ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" /></svg></button>
                                    <button
                                        type="button"
                                        v-show="!child.section || openSections[item.name] === child.section"
                                        @click="selectChildMenu(child)"
                                        @mouseenter="warm(child)"
                                        @mouseleave="cool"
                                        @touchstart.passive="warm(child, 0)"
                                        class="flex w-full items-center gap-2 rounded-lg px-4 py-2.5 text-left text-sm transition"
                                        :class="
                                            activeMenu === child.name
                                                ? 'bg-blue-600/10 text-blue-600 font-medium'
                                                : 'text-slate-500 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800'
                                        "
                                    >
                                        <span>{{ child.name }}</span>
                                    </button>
                                    </template>
                                </div>
                            </template>
                        </div>

                        <div class="mt-4 border-t border-slate-200 dark:border-slate-700 pt-4">
                            <div class="mb-3 px-3">
                                <p class="text-sm font-bold text-slate-800 dark:text-slate-100">
                                    {{ user?.name ?? 'User' }}
                                </p>
                                <p class="mt-1 truncate text-xs text-slate-500 dark:text-slate-400">
                                    {{ user?.email ?? '' }}
                                </p>
                            </div>

                            <ResponsiveNavLink :href="route('profile.edit')" @click="closeMobileMenu">
                                Profile
                            </ResponsiveNavLink>

                            <ResponsiveNavLink :href="route('logout')" method="post" as="button" @click="closeMobileMenu">
                                Log Out
                            </ResponsiveNavLink>
                        </div>
                    </div>
                </div>
            </nav>

            <!-- PAGE HEADER -->
            <header v-if="$slots.header" class="border-b border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 transition-colors duration-300">
                <div class="mx-auto max-w-[1600px] px-4 py-5 sm:px-6 sm:py-6 lg:px-8">
                    <slot name="header" />
                </div>
            </header>

            <!-- PAGE CONTENT -->
            <main class="min-h-[calc(100vh-4rem)] bg-slate-50 dark:bg-slate-950 sm:min-h-[calc(100vh-4.5rem)] lg:min-h-[calc(100vh-5rem)] transition-colors duration-300">
                <div class="mx-auto w-full max-w-[1600px]">
                    <slot />
                </div>
            </main>

            <!-- FOOTER -->
            <footer class="border-t border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-4 py-4 sm:px-6 lg:px-8 transition-colors duration-300">
                <div class="flex flex-col items-center justify-between gap-2 text-center sm:flex-row sm:text-left">
                    <p class="text-xs text-slate-400 dark:text-slate-500">
                        © {{ new Date().getFullYear() }} {{ schoolName }}
                    </p>
                    <p class="text-xs text-slate-400 dark:text-slate-500">
                        Admin Dashboard
                    </p>
                </div>
            </footer>

        </div>
    </div>
</template>

<style scoped>
.sidebar-scroll {
    scrollbar-width: thin;
    scrollbar-color: rgba(148, 163, 184, 0.25) transparent;
}

.sidebar-scroll::-webkit-scrollbar {
    width: 6px;
}

.sidebar-scroll::-webkit-scrollbar-track {
    background: transparent;
}

.sidebar-scroll::-webkit-scrollbar-thumb {
    background: rgba(148, 163, 184, 0.2);
    border-radius: 9999px;
}

.sidebar-scroll::-webkit-scrollbar-thumb:hover {
    background: rgba(148, 163, 184, 0.4);
}
</style>
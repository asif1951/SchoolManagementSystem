<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import PublicNavbar from '@/Components/PublicNavbar.vue';
import PublicFooter from '@/Components/PublicFooter.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { useTheme } from '@/composables/useTheme';
import {
    AcademicCapIcon, ArrowTopRightOnSquareIcon, ArrowRightStartOnRectangleIcon, Bars3Icon, BanknotesIcon, BookOpenIcon, BuildingLibraryIcon,
    BuildingOffice2Icon, CalendarDaysIcon, ChatBubbleLeftRightIcon, CheckBadgeIcon, ChevronDownIcon, ClipboardDocumentCheckIcon, ClipboardDocumentListIcon, ClockIcon,
    Cog6ToothIcon, DocumentCheckIcon, EnvelopeIcon, GlobeAltIcon, IdentificationIcon, LanguageIcon, LightBulbIcon, MagnifyingGlassIcon, MoonIcon, PencilSquareIcon, PhotoIcon,
    PresentationChartLineIcon, ReceiptPercentIcon, RectangleGroupIcon, ShieldCheckIcon, Squares2X2Icon, SunIcon, UserCircleIcon,
    UserGroupIcon, UsersIcon, XMarkIcon,
} from '@heroicons/vue/24/outline';

const page = usePage();

// messages of the website's Contact page nobody has opened yet
const unread = computed(() => Number(page.props.unreadMessages || 0));
const unreadLabel = computed(() => (unread.value > 99 ? '99+' : unread.value));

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
            { name: 'Student Entry', icon: 'students', route: '/student-module/students', ability: 'students.view', section: 'Admission' },
            { name: 'Quick Student Entry', icon: 'students', route: '/student-module/students/quick', ability: 'students.create', section: 'Admission' },
            { name: 'Import Student', icon: 'students', route: '/student-module/import', ability: 'students.import_students', section: 'Admission' },
            { name: 'Admission Form', icon: 'students', route: '/student-module/admission-form', ability: ['students.create', 'students.edit'], section: 'Admission' },
            { name: 'Online Admission Report', icon: 'students', route: '/student-module/online-admissions', ability: 'students.online_admission', section: 'Admission' },
            { name: 'Admission Payment Summary', icon: 'students', route: '/student-module/admission-payments', ability: 'students.admission_payments', section: 'Admission' },
            { name: 'Student Image Upload', icon: 'students', route: '/student-module/images', ability: 'students.manage_images', section: 'Student Records' },
            { name: 'Student Subjects', icon: 'students', route: '/student-module/subjects', ability: 'students.manage_subjects', section: 'Student Records' },
            { name: 'Change Requests', icon: 'students', route: '/student-module/change-requests', ability: 'students.approve_change', section: 'Student Records' },
            { name: 'Student Promotion (Auto)', icon: 'students', route: '/student-module/promotion/auto', ability: 'students.promote_students', section: 'Promotion & Transfer' },
            { name: 'Student Promotion (Manual)', icon: 'students', route: '/student-module/promotion/manual', ability: 'students.promote_students', section: 'Promotion & Transfer' },
            { name: 'Transfers', icon: 'students', route: '/student-module/transfers', ability: ['students.request_transfer', 'students.approve_transfer'], section: 'Promotion & Transfer' },
            { name: 'Certificate Register', icon: 'students', route: '/student-module/certificates', ability: 'students.view_certificates', section: 'Reports' },
            { name: 'Student Report', icon: 'students', route: '/student-module/reports', ability: 'students.reports', section: 'Reports' },
            { name: 'Student Statistics Report', icon: 'students', route: '/student-module/statistics', ability: 'students.reports', section: 'Reports' },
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
            { name: 'Exam Seat Plan', icon: 'classes', route: '/exam/seat-plan', ability: 'exams.manage', section: 'Exam Setup' },
            { name: 'Admit Card Issue', icon: 'classes', route: '/exam/admit-cards', ability: 'exams.manage', section: 'Exam Setup' },
            { name: 'Exam Duty (Room Teachers)', icon: 'attendance', route: '/exam/duty', ability: 'exams.manage', section: 'Exam Setup' },
            { name: 'Exam Summary', icon: 'classes', route: '/exam/summary', ability: ['results.view', 'exams.manage'], section: 'Exam Setup' },
            { name: 'Mark Entry Blank Sheet', icon: 'classes', route: '/exam/marks/blank-sheet', ability: 'results.view', section: 'Marks' },
            { name: 'Mark Entry', icon: 'classes', route: '/exam/marks/entry', ability: 'results.view', section: 'Marks' },
            { name: 'Class Wise Mark Entry', icon: 'classes', route: '/exam/marks/class-entry', ability: 'results.view', section: 'Marks' },
            { name: 'Exam Wise Result', icon: 'classes', route: '/exam/results/exam-wise', ability: ['results.compile', 'exams.publish'], section: 'Result' },
            { name: 'Class Wise Result', icon: 'classes', route: '/exam/results/class-wise', ability: ['results.compile', 'exams.publish'], section: 'Result' },
            { name: 'Per Student Result', icon: 'classes', route: '/exam/results/student', ability: ['results.compile', 'exams.publish'], section: 'Result' },
            { name: 'Student Performance', icon: 'classes', route: '/exam/results/performance', ability: ['results.compile', 'exams.publish'], section: 'Result' },
            { name: 'Report Generation', icon: 'classes', route: '/exam/results/reports', ability: ['results.compile', 'exams.publish'], section: 'Result' },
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
            { name: 'Online Payments', icon: 'users', route: '/fees/online', ability: ['fees.view', 'fees.reports', 'fees.manage_structures'], section: 'Student Fees' },
            { name: 'Student Due List', icon: 'users', route: '/fees/dues', ability: ['fees.reports', 'fees.view'], section: 'Student Fees' },
            { name: 'Student Ledger', icon: 'users', route: '/fees/ledger', ability: ['fees.reports', 'fees.view'], section: 'Student Fees' },
            { name: 'Fee Generation', icon: 'users', route: '/fees/generate', ability: 'fees.manage_structures', section: 'Student Fees' },
            { name: 'Waivers / Scholarship', icon: 'users', route: '/fees/waivers', ability: ['fees.discount', 'fees.approve', 'fees.manage_structures'], section: 'Student Fees' },
            { name: 'Cancel / Refund', icon: 'users', route: '/fees/requests', ability: ['fees.reverse', 'fees.approve'], section: 'Student Fees' },
            { name: 'Due Cancellation', icon: 'users', route: '/fees/cancellations', ability: ['fees.reverse', 'fees.approve'], section: 'Student Fees' },
            { name: 'Fee Heads', icon: 'users', route: '/fees/heads', ability: 'fees.manage_structures', section: 'Fee Setup' },
            { name: 'Fee Setup', icon: 'users', route: '/fees/setup', ability: 'fees.manage_structures', section: 'Fee Setup' },
            { name: 'Fee Rules', icon: 'users', route: '/fees/rules', ability: 'fees.manage_structures', section: 'Fee Setup' },
            { name: 'Receipt Settings', icon: 'users', route: '/fees/receipt-settings', ability: 'fees.manage_structures', section: 'Fee Setup' },
            { name: 'Salary Sheets', icon: 'users', route: '/payroll', ability: ['payroll.view', 'payroll.manage', 'payroll.approve'], section: 'Payroll' },
            { name: 'Advance / Loan', icon: 'users', route: '/payroll/advances', ability: ['payroll.view', 'payroll.manage', 'accounts.president_approve'], section: 'Payroll' },
            { name: 'Final Settlement', icon: 'users', route: '/payroll/settlement', ability: ['payroll.view', 'payroll.manage'], section: 'Payroll' },
            { name: 'Salary Heads', icon: 'users', route: '/payroll/heads', ability: ['payroll.view', 'payroll.manage'], section: 'Payroll' },
            { name: 'Salary Structure', icon: 'users', route: '/payroll/structures', ability: ['payroll.view', 'payroll.manage'], section: 'Payroll' },
            { name: 'Fiscal Years', icon: 'users', route: '/accounts/years', ability: ['accounts.view', 'accounts.setup'], section: 'Accounts Setup' },
            { name: 'Chart of Accounts', icon: 'users', route: '/accounts/chart', ability: ['accounts.view', 'accounts.setup'], section: 'Accounts Setup' },
            { name: 'Cash & Bank Accounts', icon: 'users', route: '/accounts/cash-bank', ability: ['accounts.view', 'accounts.setup'], section: 'Accounts Setup' },
            { name: 'Payment Methods', icon: 'users', route: '/accounts/payment-methods', ability: ['accounts.view', 'accounts.setup'], section: 'Accounts Setup' },
            { name: 'Opening Balances', icon: 'users', route: '/accounts/opening-balances', ability: ['accounts.view', 'accounts.setup'], section: 'Accounts Setup' },
        ],
    },
    { name: 'Teachers', icon: 'users', route: '/hr/teachers', ability: ['hr.view', 'hr.manage'] },
    { name: 'Staff', icon: 'users', route: '/hr/staff', ability: ['hr.view', 'hr.manage'] },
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
            { name: 'Teacher Routines', icon: 'users', route: '/routine/teachers', ability: ['routine.view', 'routine.manage'] },
            { name: 'Daily Routine', icon: 'attendance', route: '/routine/daily', ability: ['routine.view', 'routine.manage'] },
            { name: 'Off Days', icon: 'attendance', route: '/routine/off-days', ability: ['routine.view', 'routine.manage'] },
            { name: 'Periods & Days', icon: 'classes', route: '/routine/periods', ability: 'routine.manage' },
        ]
    },
    { name: 'Class Test', icon: 'results', route: '/class-tests', ability: ['classtest.own', 'classtest.manage'] },
    { name: 'Homework', icon: 'classes', route: '/homework', ability: ['homework.own', 'homework.manage'] },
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
            { name: 'SMS Send', icon: 'users', route: '/sms/send', ability: 'sms.send' },
            { name: 'SMS List', icon: 'classes', route: '/sms/templates', ability: ['sms.view', 'sms.templates', 'sms.send'] },
            { name: 'SMS Report', icon: 'results', route: '/sms/report', ability: 'sms.view' },
            { name: 'SMS Setup', icon: 'create', route: '/sms/setup', ability: ['sms.setup', 'sms.view'] },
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
            { name: 'Certificate Issue', icon: 'students', route: '/certificates/issue', ability: 'certificates.issue' },
            { name: 'Certificate Delivery', icon: 'users', route: '/certificates/delivery', ability: 'certificates.issue' },
            { name: 'Certificate Report', icon: 'results', route: '/certificates/report', ability: ['certificates.view', 'certificates.issue'] },
            { name: 'Certificate Type Setup', icon: 'classes', route: '/certificates/types', ability: 'certificates.setup' },
            { name: 'Certificate Template Setup', icon: 'create', route: '/certificates/templates', ability: 'certificates.setup' },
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
            { name: 'Messages', icon: 'messages', route: '/website-management/messages' },
            { name: 'Slider & Welcome Photos', icon: 'home-page', route: '/website-management/home-page', section: 'Home Page' },
            { name: 'Chairman', icon: 'about-school', route: '/website-management/chairman', section: 'Home Page' },
            { name: 'Principal', icon: 'about-school', route: '/website-management/principal', section: 'Home Page' },
            { name: 'Campus Tour', icon: 'home-page', route: '/website-management/campus-tour', section: 'Home Page' },
            { name: 'Achievements', icon: 'events', route: '/website-management/achievements', section: 'Home Page' },
            { name: 'About Us', icon: 'about-school', route: '/website-management/about-us', section: 'About' },
            { name: 'History', icon: 'about-school', route: '/website-management/history', section: 'About' },
            { name: 'Vision & Mission', icon: 'about-school', route: '/website-management/vision-mission', section: 'About' },
            { name: 'Founder & Donor List', icon: 'about-school', route: '/website-management/founders-and-donors', section: 'About' },
            { name: 'Governing Body', icon: 'about-school', route: '/website-management/governing-body', section: 'About' },
            { name: 'Ex Governing Body', icon: 'about-school', route: '/website-management/ex-governing-body', section: 'About' },
            { name: 'Our Ex Principals', icon: 'about-school', route: '/website-management/ex-principals', section: 'About' },
            { name: 'Administrators', icon: 'about-school', route: '/website-management/administrators', section: 'About' },
            { name: 'Information Pages', icon: 'about-school', route: '/website-management/information', section: 'Menu Pages' },
            { name: 'Academic Pages', icon: 'about-school', route: '/website-management/academic-pages', section: 'Menu Pages' },
            { name: 'Book List', icon: 'about-school', route: '/website-management/book-list', section: 'Menu Pages' },
            { name: 'Why Study Here', icon: 'home-page', route: '/website-management/why-study-here', section: 'Menu Pages' },
            { name: 'Admission Pages', icon: 'about-school', route: '/website-management/admission-pages', section: 'Menu Pages' },
            { name: 'Student Pages', icon: 'about-school', route: '/website-management/student-pages', section: 'Menu Pages' },
            { name: 'Facility Pages', icon: 'about-school', route: '/website-management/facilities', section: 'Menu Pages' },
            { name: 'Result Pages', icon: 'about-school', route: '/website-management/result-pages', section: 'Menu Pages' },
            { name: 'Notices', icon: 'notices', route: '/website-management/notices', section: 'Notices & Events' },
            { name: 'News & Events', icon: 'events', route: '/website-management/events', section: 'Notices & Events' },
            { name: 'Upcoming Events', icon: 'events', route: '/website-management/upcoming-events', section: 'Notices & Events' },
            { name: 'Job Circular', icon: 'about-school', route: '/website-management/job-circulars', section: 'Notices & Events' },
            { name: 'Contact Information', icon: 'contact-info', route: '/website-management/contact-info', section: 'Website Setup' },
            { name: 'Bangla Translations', icon: 'about-school', route: '/website-management/translations', section: 'Website Setup' },
            { name: 'Website Settings', icon: 'website-settings', route: '/website-management/settings', section: 'Website Setup' },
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
// still shows, at the end. Inside a menu the daily work comes first and its setup last.
const MENU_GROUPS = {
    '': ['Dashboard'],
    'Academic Setup': ['Shifts & Mediums', 'Classes', 'Study Groups', 'Subjects', 'Curriculum', 'Academic Calendar'],
    'Students': ['Student Module', 'Attendance', 'ID Card', 'Certificates'],
    'Teaching': ['Routine', 'Teaching Plan', 'Homework'],
    'Exams & Results': ['Class Test', 'Exam Module'],
    'Accounts & Finance': ['Accounts'],
    'Teachers & Staff': ['Teachers', 'Staff', 'HR'],
    'Library': ['School Book Library', 'School Business Library', 'Library Setup'],
    'Communication': ['SMS'],
    'Website': ['Website Management', 'Gallery'],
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

const activeSection = (menuName) => (activeParent.value === menuName
    ? navigation.find((item) => item.name === menuName)?.children?.find((child) => child.name === activeMenu.value)?.section ?? null
    : null);

const toggleSection = (menuName, section) => {
    openSections.value[menuName] = openSections.value[menuName] === section ? null : section;
};

const toggleMenu = (menuName) => {
    // one menu open at a time, so the sidebar stays short
    const open = !expandedMenus.value[menuName];
    expandedMenus.value = open ? { [menuName]: true } : {};

    // a menu being opened shows only its sections, except the one holding the current page
    if (open) {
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

// a page's name is not unique (both libraries have a Dashboard and Reports), so the menu it sits in is kept too
const activeMenu = ref('Dashboard');
const activeParent = ref(null);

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
        activeParent.value = match.parent;
        if (match.parent) {
            expandedMenus.value = { [match.parent]: true };

            const section = activeSection(match.parent);
            if (section) {
                openSections.value[match.parent] = section;
            }
        }
    }
};

watch(() => normalizePath(currentRoute.value), () => {
    updateActiveMenu();
    closeUserDropdown();
}, { immediate: true });

const isParentActive = (item) => {
    return activeParent.value === item.name;
};

const isChildActive = (parent, child) => {
    return activeParent.value === parent.name && activeMenu.value === child.name;
};

const isLeafActive = (item) => {
    return !activeParent.value && activeMenu.value === item.name && !item.children;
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

const closeMobileMenu = () => {
    showingNavigationDropdown.value = false;
};

// ============================================================
// LOOK — icons, menu search, breadcrumb
// ============================================================
const ICONS = {
    'Dashboard': Squares2X2Icon, 'Shifts & Mediums': ClockIcon, 'Classes': BuildingOffice2Icon, 'Subjects': BookOpenIcon, 'Study Groups': RectangleGroupIcon,
    'Curriculum': LanguageIcon, 'Student Module': AcademicCapIcon, 'Attendance': ClipboardDocumentCheckIcon, 'ID Card': IdentificationIcon,
    'Certificates': CheckBadgeIcon, 'Academic Calendar': CalendarDaysIcon, 'Routine': PresentationChartLineIcon, 'Teaching Plan': LightBulbIcon,
    'Exam Module': DocumentCheckIcon, 'Class Test': PencilSquareIcon, 'Homework': ClipboardDocumentListIcon, 'Teachers': AcademicCapIcon, 'Staff': UsersIcon, 'HR': UserGroupIcon, 'Accounts': BanknotesIcon, 'School Book Library': BuildingLibraryIcon,
    'School Business Library': ReceiptPercentIcon, 'Library Setup': Cog6ToothIcon, 'SMS': ChatBubbleLeftRightIcon, 'Website Management': GlobeAltIcon,
    'Gallery': PhotoIcon, 'Users': UsersIcon, 'Roles & Permissions': ShieldCheckIcon,
};
const iconFor = (name) => ICONS[name] ?? Squares2X2Icon;

// typing narrows the menu to the pages that match
const menuQuery = ref('');
const searching = computed(() => menuQuery.value.trim() !== '');
const shownNavigation = computed(() => {
    const q = menuQuery.value.trim().toLowerCase();
    if (!q) return filteredNavigation.value;

    const hit = (text) => (text ?? '').toLowerCase().includes(q);

    return filteredNavigation.value
        .map((item) => {
            if (hit(item.name) || !item.children) return hit(item.name) ? { ...item, heading: '' } : null;
            const children = item.children.filter((c) => hit(c.name) || hit(c.section)).map((c) => ({ ...c, section: undefined }));
            return children.length ? { ...item, heading: '', children } : null;
        })
        .filter(Boolean);
});
const openFirstMatch = () => {
    const first = shownNavigation.value[0];
    const target = first?.children?.[0] ?? first;
    if (searching.value && target?.route) {
        menuQuery.value = '';
        showingNavigationDropdown.value = false;
        router.visit(target.route);
    }
};
const picked = (item, parent = null) => {
    activeMenu.value = item.name;
    activeParent.value = parent;
    menuQuery.value = '';
    showingNavigationDropdown.value = false;
};

const crumb = computed(() => {
    if (activeParent.value) return activeParent.value;

    return MENU_ORDER[menuPlace(activeMenu.value)]?.group || 'Administration';
});

const initial = computed(() => user.value?.name?.charAt(0)?.toUpperCase() ?? 'U');

// the admin palette (app.css) applies only while this layout shows the staff panel
onMounted(() => document.documentElement.classList.toggle('admin', !isUser.value));
onBeforeUnmount(() => document.documentElement.classList.remove('admin'));
</script>

<template>
    <!-- a plain website account sees the public site around its page -->
    <div v-if="isUser" class="flex min-h-screen flex-col bg-slate-50 dark:bg-slate-950">
        <PublicNavbar />
        <main class="w-full flex-1">
            <div class="mx-auto w-full max-w-[1600px]"><slot /></div>
        </main>
        <PublicFooter />
    </div>

    <!-- staff panel -->
    <div v-else class="min-h-screen">
        <div v-if="showingNavigationDropdown" class="fixed inset-0 z-40 bg-slate-950/60 lg:hidden" @click="closeMobileMenu"></div>

        <aside class="admin-sidebar fixed inset-y-0 left-0 z-50 flex w-[272px] max-w-[85vw] flex-col text-white transition-transform duration-200 lg:translate-x-0" :class="showingNavigationDropdown ? 'translate-x-0' : '-translate-x-full'">
            <div class="flex h-[72px] shrink-0 items-center gap-3 px-5">
                <div class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-white shadow-lg">
                    <img v-if="schoolLogo" :src="schoolLogo" :alt="schoolName" decoding="sync" class="h-full w-full object-contain p-1" />
                    <ApplicationLogo v-else class="h-7 w-auto fill-current text-brand-600" />
                </div>
                <div class="min-w-0 flex-1">
                    <h1 class="truncate text-[15px] font-bold tracking-tight">{{ schoolName }}</h1>
                    <p class="truncate text-[11px] font-medium uppercase tracking-wider text-indigo-300/80">Management System</p>
                </div>
                <button type="button" class="rounded-lg p-2 text-indigo-200 hover:bg-white/10 lg:hidden" aria-label="Close menu" @click="closeMobileMenu">
                    <XMarkIcon class="h-5 w-5" aria-hidden="true" />
                </button>
            </div>

            <div class="px-4 pb-3">
                <div class="relative">
                    <MagnifyingGlassIcon class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-indigo-300/70" aria-hidden="true" />
                    <input v-model="menuQuery" type="search" placeholder="Search menu…" aria-label="Search menu" class="h-9 w-full rounded-xl border border-white/10 bg-white/5 pl-9 pr-3 text-sm text-white placeholder-indigo-300/60 focus:border-indigo-400 focus:ring-0" @keydown.enter="openFirstMatch" @keydown.esc="menuQuery = ''" />
                </div>
            </div>

            <div ref="navScrollRef" class="sidebar-scroll flex-1 overflow-y-auto px-3 pb-6" @scroll.passive="saveScroll">
                <nav class="space-y-0.5" aria-label="Main menu">
                    <template v-for="item in shownNavigation" :key="item.name">
                        <p v-if="item.heading" class="px-3 pb-1.5 pt-4 text-[10px] font-bold uppercase tracking-[0.16em] text-indigo-300/60">{{ item.heading }}</p>

                        <component
                            :is="item.children ? 'button' : Link"
                            :href="item.children ? undefined : item.route"
                            :type="item.children ? 'button' : undefined"
                            :aria-expanded="item.children ? searching || isMenuExpanded(item.name) : undefined"
                            :aria-current="isLeafActive(item) ? 'page' : undefined"
                            class="group flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left text-sm font-medium transition-colors"
                            :class="isLeafActive(item) ? 'admin-active text-white' : isParentActive(item) ? 'bg-white/10 text-white' : 'text-indigo-100/75 hover:bg-white/5 hover:text-white'"
                            @click="item.children ? toggleMenu(item.name) : picked(item)"
                            @mouseenter="warm(item)"
                            @mouseleave="cool"
                            @touchstart.passive="warm(item, 0)"
                        >
                            <component :is="iconFor(item.name)" class="h-[19px] w-[19px] shrink-0" :class="isParentActive(item) ? 'text-indigo-300' : ''" aria-hidden="true" />
                            <span class="min-w-0 flex-1 truncate">{{ item.name }}</span>
                            <ChevronDownIcon v-if="item.children" class="h-4 w-4 shrink-0 text-indigo-300/60 transition-transform duration-200" :class="searching || isMenuExpanded(item.name) ? 'rotate-180' : ''" aria-hidden="true" />
                        </component>

                        <Transition name="menu">
                        <div v-if="item.children && (searching || isMenuExpanded(item.name))" class="grid grid-rows-[1fr]">
                        <div class="min-h-0 overflow-hidden">
                        <div class="ml-[1.35rem] space-y-0.5 border-l border-white/10 py-1 pl-3">
                            <template v-for="(child, index) in item.children" :key="child.name">
                                <button v-if="child.section && child.section !== item.children[index - 1]?.section" type="button" :aria-expanded="openSections[item.name] === child.section" class="flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2 text-left text-xs font-semibold transition-colors hover:bg-white/5 hover:text-white" :class="openSections[item.name] === child.section ? 'text-white' : 'text-indigo-200/80'" @click="toggleSection(item.name, child.section)">
                                    <span>{{ child.section }}</span>
                                    <ChevronDownIcon class="h-3.5 w-3.5 shrink-0 transition-transform" :class="openSections[item.name] === child.section ? 'rotate-180' : ''" aria-hidden="true" />
                                </button>
                                <Link
                                    v-show="!child.section || openSections[item.name] === child.section"
                                    :href="child.route"
                                    :aria-current="isChildActive(item, child) ? 'page' : undefined"
                                    class="block truncate rounded-lg px-3 py-2 text-[13px] lg:py-1.5 transition-colors"
                                    :class="isChildActive(item, child) ? 'admin-active text-white' : 'text-indigo-100/65 hover:bg-white/5 hover:text-white'"
                                    @click="picked(child, item.name)"
                                    @mouseenter="warm(child)"
                                    @mouseleave="cool"
                                    @touchstart.passive="warm(child, 0)"
                                >{{ child.name }}<span v-if="unread && child.route === '/website-management/messages'" class="ml-2 rounded-full bg-rose-600 px-1.5 py-0.5 text-[10px] font-bold text-white">{{ unreadLabel }}</span></Link>
                            </template>
                        </div>
                        </div>
                        </div>
                        </Transition>
                    </template>
                    <p v-if="!shownNavigation.length" class="px-3 py-6 text-center text-sm text-indigo-200/70">Nothing matches “{{ menuQuery }}”.</p>
                </nav>
            </div>

            <div class="border-t border-white/10 p-3">
                <div class="flex items-center gap-3 rounded-xl bg-white/5 p-2.5">
                    <div class="admin-active flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-sm font-bold">{{ initial }}</div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold">{{ user?.name ?? 'User' }}</p>
                        <p class="truncate text-xs capitalize text-indigo-300/80">{{ user?.role }}</p>
                    </div>
                    <Link :href="route('logout')" method="post" as="button" class="rounded-lg p-2 text-indigo-200 hover:bg-white/10 hover:text-white" title="Log out" aria-label="Log out">
                        <ArrowRightStartOnRectangleIcon class="h-5 w-5" aria-hidden="true" />
                    </Link>
                </div>
            </div>
        </aside>

        <div class="flex min-h-screen flex-col lg:pl-[272px]">
            <header class="sticky top-0 z-30 flex h-16 items-center justify-between gap-3 border-b border-slate-200/70 bg-white/90 px-3 backdrop-blur sm:px-6 lg:px-8 dark:border-slate-800 dark:bg-slate-900/90">
                <div class="flex min-w-0 items-center gap-3">
                    <button type="button" class="btn !px-2.5 lg:!hidden" aria-label="Open menu" @click="showingNavigationDropdown = true">
                        <Bars3Icon class="h-5 w-5" aria-hidden="true" />
                    </button>
                    <div class="min-w-0">
                        <p class="truncate text-[11px] font-semibold uppercase tracking-wider text-brand-600 dark:text-brand-300">{{ crumb }}</p>
                        <h2 class="truncate text-base font-bold text-slate-900 sm:text-lg dark:text-white">{{ activeMenu }}</h2>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <Link v-if="can('website.manage')" href="/website-management/messages" class="btn relative !px-2.5" :title="unread ? `${unread} new message(s) from the website` : 'Messages from the website'" :aria-label="unread ? `${unread} new message(s) from the website` : 'Messages from the website'">
                        <EnvelopeIcon class="h-5 w-5" aria-hidden="true" />
                        <span v-if="unread" class="absolute -right-1.5 -top-1.5 min-w-[1.25rem] rounded-full bg-rose-600 px-1 text-center text-[11px] font-bold leading-5 text-white" aria-hidden="true">{{ unreadLabel }}</span>
                    </Link>
                    <Link href="/" class="btn !px-2.5 sm:!px-3.5" title="Back to Site" aria-label="Back to Site">
                        <ArrowTopRightOnSquareIcon class="h-4 w-4" aria-hidden="true" /><span class="hidden sm:inline">Back to Site</span>
                    </Link>
                    <button type="button" class="btn !px-2.5" :title="theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'" :aria-label="theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'" @click="toggleTheme">
                        <SunIcon v-if="theme === 'dark'" class="h-5 w-5 text-amber-300" aria-hidden="true" />
                        <MoonIcon v-else class="h-5 w-5" aria-hidden="true" />
                    </button>

                    <div ref="userDropdownRef" class="relative">
                        <button type="button" class="flex items-center gap-2 rounded-xl py-1 pl-1 pr-1.5 hover:bg-slate-100 dark:hover:bg-slate-800" aria-label="Account menu" :aria-expanded="userDropdownOpen" @click.stop="toggleUserDropdown">
                            <span class="admin-active flex h-9 w-9 items-center justify-center rounded-full text-sm font-bold text-white">{{ initial }}</span>
                            <span class="hidden max-w-[140px] truncate text-sm font-semibold text-slate-700 sm:block dark:text-slate-200">{{ user?.name ?? 'User' }}</span>
                            <ChevronDownIcon class="hidden h-4 w-4 text-slate-400 sm:block" aria-hidden="true" />
                        </button>
                        <div v-if="userDropdownOpen" class="panel absolute right-0 z-50 mt-2 w-60 overflow-hidden py-1 shadow-xl" @click="closeUserDropdown">
                            <div class="border-b border-slate-100 px-4 py-3 dark:border-slate-800">
                                <p class="truncate text-sm font-bold text-slate-900 dark:text-white">{{ user?.name ?? 'User' }}</p>
                                <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ user?.email ?? '' }}</p>
                            </div>
                            <Link :href="route('profile.edit')" class="flex w-full items-center gap-2.5 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800">
                                <UserCircleIcon class="h-4 w-4" aria-hidden="true" />Profile
                            </Link>
                            <Link :href="route('logout')" method="post" as="button" class="flex w-full items-center gap-2.5 px-4 py-2.5 text-start text-sm font-medium text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10">
                                <ArrowRightStartOnRectangleIcon class="h-4 w-4" aria-hidden="true" />Log Out
                            </Link>
                        </div>
                    </div>
                </div>
            </header>

            <div v-if="$slots.header" class="border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <div class="mx-auto max-w-[1600px] px-4 py-5 sm:px-6 lg:px-8"><slot name="header" /></div>
            </div>

            <main class="w-full flex-1">
                <div class="mx-auto w-full max-w-[1600px]"><slot /></div>
            </main>

            <footer class="px-4 py-4 text-center text-xs text-slate-400 sm:px-6 lg:px-8 dark:text-slate-500">
                © {{ new Date().getFullYear() }} {{ schoolName }}
            </footer>
        </div>
    </div>
</template>

<style scoped>
.menu-enter-active, .menu-leave-active { transition: grid-template-rows .18s ease, opacity .18s ease; }
.menu-enter-from, .menu-leave-to { grid-template-rows: 0fr; opacity: 0; }
.sidebar-scroll { scrollbar-gutter: stable; scrollbar-width: thin; scrollbar-color: rgba(165, 180, 252, 0.25) transparent; }
</style>

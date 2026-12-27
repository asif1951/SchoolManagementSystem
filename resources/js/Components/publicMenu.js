// The public website's menu. An entry without an `href` is shown but opens nothing yet:
// give it an `href` when its page is built.
const list = (...labels) => labels.map((label) => ({ label }))

export default [
    { label: 'Home', href: '/' },
    { label: 'About', items: [{ label: 'About Us', href: '/about' }, { label: 'History', href: '/history' }, { label: 'Our Vision & Mission', href: '/vision-mission' }, { label: 'Founder & Donor List', href: '/founders-and-donors' }, { label: 'Campus Tour', href: '/campus-tour' }, { label: 'Achievements', href: '/achievements' }, { label: 'Honorable Chairman', href: '/honorable-chairman' }, { label: 'Governing Body', href: '/governing-body' }, { label: 'Ex Governing Body', href: '/ex-governing-body' }, { label: 'Our Principal', href: '/our-principal' }, { label: 'Our Ex Principals', href: '/ex-principals' }, { label: 'Administrators', href: '/administrators' }] },
    { label: 'Information', items: [{ label: 'Teaching Permission & Recognition Letter', href: '/teaching-permission' }, { label: 'Nationalization', href: '/nationalization' }, { label: 'Statistics Report', href: '/statistics-report' }, { label: 'Govt. Approval Letter', href: '/govt-approval' }, { label: 'MPO Information', href: '/mpo-information' }, { label: 'Citizen Charter', href: '/citizen-charter' }] },
    { label: 'Academic', items: [...list('Class Schedule', 'Academic Calendar', 'Syllabus', 'Book List'), { label: 'Our Teachers', href: '/teachers' }, ...list('Our Former Teachers'), { label: 'Staff', href: '/staff' }, ...list('Academic Rules', 'Leave Information', 'Holiday List')] },
    { label: 'Admission', items: list('Why Study Here', 'How to Apply', 'Admission Test', 'Admission Policy', 'Registration System', 'Admission Notice', 'Admission Result') },
    { label: 'Student', items: list('Tuition Fees', 'Mobile Banking', 'Daily Activities', 'Exam Schedule', 'Student Uniform', 'Exam System', 'Rules & Regulations', 'Scholarship') },
    { label: 'Facilities', items: [{ label: 'Library', href: '/library' }, { label: 'Playground', href: '/facilities/playground' }, { label: 'Physics Lab', href: '/facilities/physics-lab' }, { label: 'Chemistry Lab', href: '/facilities/chemistry-lab' }, { label: 'Biology Lab', href: '/facilities/biology-lab' }, { label: 'ICT Lab', href: '/facilities/ict-lab' }, { label: 'Extra Activities', href: '/facilities/extra-activities' }, { label: 'Auditorium', href: '/facilities/auditorium' }, { label: 'Transport', href: '/facilities/transport' }, { label: 'Hostel', href: '/facilities/hostel' }] },
    { label: 'Result', items: list('Exam Result', 'Academic Result', 'Evaluation Result', 'Board Exam Result', 'Scholarship Result') },
    { label: 'Others', items: [{ label: 'Notice', href: '/notices' }, { label: 'News & Events', href: '/events-and-programs' }, { label: 'Upcoming Events', href: '/upcoming-events' }, { label: 'Gallery', href: '/photo-gallery' }, { label: 'Exam Routine', href: '/exam-routine' }, { label: 'Job Circular', href: '/jobs' }, ...list('FAQ')] },
    { label: 'Contact', href: '/contact' },
]

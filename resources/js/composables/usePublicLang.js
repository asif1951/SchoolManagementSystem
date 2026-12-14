import { ref } from 'vue'

// English / Bangla for the public website's own words. What the school writes itself (notices, about text,
// names) is shown as it was written. The choice is remembered in this browser.
const stored = typeof window !== 'undefined' ? window.localStorage.getItem('publicLang') : null
const lang = ref(stored === 'bn' ? 'bn' : 'en')

const bn = {
    // header
    'EIIN': 'ইআইআইএন', 'Institution Code': 'প্রতিষ্ঠান কোড', 'Estd': 'স্থাপিত', 'Online Admission': 'অনলাইন ভর্তি',
    'Login': 'লগইন', 'Register': 'রেজিস্টার', 'Logout': 'লগআউট', 'Dashboard': 'ড্যাশবোর্ড', 'Profile': 'প্রোফাইল', 'Menu': 'মেনু',
    'Latest Notices': 'সর্বশেষ নোটিশ', 'No notice has been published yet.': 'এখনো কোনো নোটিশ প্রকাশিত হয়নি।',
    // menu
    'Home': 'হোম', 'About': 'পরিচিতি', 'Information': 'তথ্য', 'Academic': 'একাডেমিক', 'Admission': 'ভর্তি', 'Student': 'শিক্ষার্থী',
    'Facilities': 'সুবিধাসমূহ', 'Result': 'ফলাফল', 'Others': 'অন্যান্য', 'Contact': 'যোগাযোগ',
    'About Us': 'আমাদের সম্পর্কে', 'History': 'ইতিহাস', 'Our Vision & Mission': 'লক্ষ্য ও উদ্দেশ্য', 'Founder & Donor List': 'প্রতিষ্ঠাতা ও দাতা তালিকা',
    'Campus Tour': 'ক্যাম্পাস পরিদর্শন', 'Achievements': 'অর্জনসমূহ', 'Honorable Chairman': 'মাননীয় সভাপতি', 'Governing Body': 'পরিচালনা পর্ষদ',
    'Ex Governing Body': 'প্রাক্তন পরিচালনা পর্ষদ', 'Our Principal': 'আমাদের অধ্যক্ষ', 'Our Ex Principals': 'প্রাক্তন অধ্যক্ষবৃন্দ', 'Administrators': 'প্রশাসকবৃন্দ',
    'Teaching Permission & Recognition Letter': 'পাঠদান অনুমতি ও স্বীকৃতিপত্র', 'Nationalization': 'জাতীয়করণ', 'Statistics Report': 'পরিসংখ্যান প্রতিবেদন',
    'Govt. Approval Letter': 'সরকারি অনুমোদনপত্র', 'MPO Information': 'এমপিও তথ্য', 'Citizen Charter': 'সিটিজেন চার্টার',
    'Class Schedule': 'ক্লাস রুটিন', 'Academic Calendar': 'একাডেমিক ক্যালেন্ডার', 'Syllabus': 'সিলেবাস', 'Book List': 'বইয়ের তালিকা',
    'Our Teachers': 'আমাদের শিক্ষকবৃন্দ', 'Our Former Teachers': 'প্রাক্তন শিক্ষকবৃন্দ', 'Staff': 'কর্মচারী', 'Academic Rules': 'একাডেমিক নিয়মাবলি',
    'Attendance Sheet': 'হাজিরা খাতা', 'Leave Information': 'ছুটির তথ্য', 'Holiday List': 'ছুটির তালিকা',
    'Why Study Here': 'কেন এখানে পড়বেন', 'How to Apply': 'আবেদনের নিয়ম', 'Admission Test': 'ভর্তি পরীক্ষা', 'Admission Policy': 'ভর্তি নীতিমালা',
    'Registration System': 'রেজিস্ট্রেশন পদ্ধতি', 'Admission Notice': 'ভর্তি বিজ্ঞপ্তি', 'Admission Result': 'ভর্তি ফলাফল',
    'Student List': 'শিক্ষার্থী তালিকা', 'Tuition Fees': 'বেতন ও ফি', 'Mobile Banking': 'মোবাইল ব্যাংকিং', 'Daily Activities': 'দৈনিক কার্যক্রম',
    'Exam Schedule': 'পরীক্ষার সময়সূচি', 'Student Uniform': 'ইউনিফর্ম', 'Exam System': 'পরীক্ষা পদ্ধতি', 'Rules & Regulations': 'নিয়ম-কানুন', 'Scholarship': 'বৃত্তি',
    'Library': 'গ্রন্থাগার', 'Playground': 'খেলার মাঠ', 'Physics Lab': 'পদার্থবিজ্ঞান ল্যাব', 'Chemistry Lab': 'রসায়ন ল্যাব', 'Biology Lab': 'জীববিজ্ঞান ল্যাব',
    'ICT Lab': 'আইসিটি ল্যাব', 'Extra Activities': 'সহশিক্ষা কার্যক্রম', 'Auditorium': 'মিলনায়তন', 'Transport': 'পরিবহন', 'Hostel': 'ছাত্রাবাস',
    'Exam Result': 'পরীক্ষার ফলাফল', 'Academic Result': 'একাডেমিক ফলাফল', 'Evaluation Result': 'মূল্যায়ন ফলাফল', 'Board Exam Result': 'বোর্ড পরীক্ষার ফলাফল', 'Scholarship Result': 'বৃত্তির ফলাফল',
    'Notice': 'নোটিশ', 'News': 'সংবাদ', 'Gallery': 'গ্যালারি', 'Event': 'অনুষ্ঠান', 'Routine': 'রুটিন', 'Download': 'ডাউনলোড', 'Job Circular': 'নিয়োগ বিজ্ঞপ্তি', 'FAQ': 'জিজ্ঞাসা',
    // home page
    "Chairman's Message": 'সভাপতির বাণী', "Principal's Message": 'অধ্যক্ষের বাণী', 'Chairman': 'সভাপতি', 'Principal': 'অধ্যক্ষ',
    "Chairman's name": 'সভাপতির নাম', "Principal's name": 'অধ্যক্ষের নাম',
    "The chairman's message will be added here.": 'সভাপতির বাণী এখানে যুক্ত হবে।', "The principal's message will be added here.": 'অধ্যক্ষের বাণী এখানে যুক্ত হবে।',
    'Read More': 'আরও পড়ুন', 'Find More': 'বিস্তারিত', 'View All': 'সব দেখুন', 'View All Notices': 'সব নোটিশ', 'View All Teachers': 'সব শিক্ষক দেখুন',
    'Experienced and dedicated teachers': 'অভিজ্ঞ ও আন্তরিক শিক্ষক', 'Modern learning facilities': 'আধুনিক শিক্ষা সুবিধা', 'Safe and friendly environment': 'নিরাপদ ও বন্ধুসুলভ পরিবেশ',
    'A short introduction to the school will appear here. Write it in Website Management → About School.': 'বিদ্যালয়ের সংক্ষিপ্ত পরিচিতি এখানে দেখাবে।',
    'Notices': 'নোটিশ বোর্ড', 'Others Notice': 'অন্যান্য নোটিশ', 'Facebook Page': 'ফেসবুক পেজ',
    "Add the school's Facebook page link in Website Management → Settings to show it here.": 'ফেসবুক পেজের লিংক যুক্ত করলে এখানে দেখাবে।',
    'Achievement title': 'অর্জনের শিরোনাম', 'News & Events': 'সংবাদ ও অনুষ্ঠান', 'Upcoming Events': 'আসন্ন অনুষ্ঠান', 'No upcoming event.': 'কোনো আসন্ন অনুষ্ঠান নেই।', 'No news or event yet.': 'এখনো কোনো সংবাদ বা অনুষ্ঠান নেই।',
    'Photo Gallery': 'ফটো গ্যালারি', 'No photo has been added yet.': 'এখনো কোনো ছবি যুক্ত হয়নি।',
    'Our Teachers & Staff': 'আমাদের শিক্ষক ও কর্মচারী', 'Teacher': 'শিক্ষক', 'Call': 'কল', 'Email': 'ইমেইল',
    'Teachers will appear here once added from the admin panel.': 'অ্যাডমিন প্যানেল থেকে শিক্ষক যুক্ত করলে এখানে দেখাবে।',
    'Statistics': 'পরিসংখ্যান', 'Our school family in numbers': 'সংখ্যায় আমাদের বিদ্যালয় পরিবার', 'Students': 'শিক্ষার্থী', 'Teachers': 'শিক্ষক', 'Classes': 'শ্রেণি', 'Years': 'বছর',
    'Visitor Counter': 'ভিজিটর সংখ্যা', 'Today': 'আজ', 'This Week': 'এই সপ্তাহে', 'This Month': 'এই মাসে', 'This Year': 'এই বছরে', 'Total': 'মোট',
    // achievements
    'Achievement': 'অর্জন', 'View Details': 'বিস্তারিত দেখুন', 'Search achievements...': 'অর্জন খুঁজুন...', 'All years': 'সব বছর', 'Showing': 'দেখানো হচ্ছে', 'of': '/', 'Photos': 'টি ছবি', 'Grid': 'গ্রিড', 'List': 'তালিকা',
    'No achievement found.': 'কোনো অর্জন পাওয়া যায়নি।', 'No achievement has been added yet.': 'এখনো কোনো অর্জন যুক্ত হয়নি।', 'More achievements': 'আরও অর্জন', 'All achievements': 'সব অর্জন',
    'Previous': 'আগের', 'Next': 'পরের', 'Close': 'বন্ধ করুন', 'Home': 'হোম',
    'Our Vision': 'আমাদের ভিশন', 'Our Mission': 'আমাদের মিশন', 'Core Values': 'মূল মূল্যবোধ', 'Related pages': 'সম্পর্কিত পাতা', 'This page will be written soon.': 'এই পাতাটি শিগগিরই লেখা হবে।',
    'Search places...': 'জায়গা খুঁজুন...', 'All': 'সব', 'Campus': 'ক্যাম্পাস', 'Classroom': 'শ্রেণিকক্ষ', 'Laboratory': 'ল্যাবরেটরি', 'Office': 'অফিস', 'Other': 'অন্যান্য', 'Take a look': 'ঘুরে দেখুন', 'Video': 'ভিডিও', 'Watch video': 'ভিডিও দেখুন', 'Show photos': 'ছবি দেখুন', 'No place found.': 'কোনো জায়গা পাওয়া যায়নি।', 
    // footer
    'Quick Links': 'প্রয়োজনীয় লিংক', 'Follow Us': 'আমাদের অনুসরণ করুন', 'Social links will appear here once added.': 'সোশ্যাল লিংক যুক্ত করলে এখানে দেখাবে।',
    'All Rights Reserved.': 'সর্বস্বত্ব সংরক্ষিত।', 'Developed By': 'নির্মাণে',
}

export function usePublicLang() {
    const t = (text) => (lang.value === 'bn' ? bn[text] ?? text : text)
    const setLang = (value) => {
        lang.value = value
        window.localStorage.setItem('publicLang', value)
    }
    // figures and dates in the chosen language
    const num = (value) => (lang.value === 'bn' ? String(value).replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]) : String(value))
    const locale = () => (lang.value === 'bn' ? 'bn-BD' : 'en-GB')

    return { lang, setLang, t, num, locale }
}

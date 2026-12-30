import { router } from '@inertiajs/vue3'
import { ref } from 'vue'

// English / Bangla for the public website. The website's own words are here; what the school writes (notices,
// about text, names) comes translated from the server, which reads the choice from the `publicLang` cookie.
// The choice is remembered in this browser.
const stored = typeof window !== 'undefined' ? window.localStorage.getItem('publicLang') : null
const lang = ref(stored === 'bn' ? 'bn' : 'en')

const bn = {
    'Search...': 'খুঁজুন...', 'Nothing found.': 'কিছু পাওয়া যায়নি।',
    // Pay Fees Online
    'Pay Fees Online': 'অনলাইনে ফি দিন', 'Online payment has not started yet. Please pay at the school office.': 'অনলাইন পেমেন্ট এখনো চালু হয়নি। বিদ্যালয়ের অফিসে ফি দিন।', 'Show my fees': 'আমার ফি দেখুন',
    'Could not load. Please try again.': 'আনা যায়নি। আবার চেষ্টা করুন।', 'No student matches these details. Check the student ID and date of birth.': 'এই তথ্যে কোনো শিক্ষার্থী পাওয়া যায়নি। আইডি ও জন্মতারিখ মিলিয়ে দেখুন।',
    'late fee': 'বিলম্ব ফি', 'Nothing is due. Thank you.': 'কোনো ফি বাকি নেই। ধন্যবাদ।', 'Total chosen': 'মোট', 'Pay a part only (optional)': 'আংশিক দিতে চাইলে (ঐচ্ছিক)', 'Pay': 'পরিশোধ করুন',
    'Opening the payment page…': 'পেমেন্ট পেজ খোলা হচ্ছে…', 'bKash, Nagad, Rocket, cards and internet banking, through SSLCommerz.': 'বিকাশ, নগদ, রকেট, কার্ড ও ইন্টারনেট ব্যাংকিং, SSLCommerz-এর মাধ্যমে।',
    'Earlier online payments': 'আগের অনলাইন পেমেন্ট', 'Being confirmed': 'নিশ্চিত করা হচ্ছে', 'Paid': 'পরিশোধিত', 'Received by the school': 'বিদ্যালয় পেয়েছে', 'Refunded': 'ফেরত দেওয়া হয়েছে',
    'The payment page could not be opened. Please try again in a moment.': 'পেমেন্ট পেজ খোলা যায়নি। একটু পরে আবার চেষ্টা করুন।', 'Your earlier payment is still being confirmed. Please wait a little.': 'আপনার আগের পেমেন্ট এখনো নিশ্চিত করা হচ্ছে। একটু অপেক্ষা করুন।',
    'The least that can be paid online is ৳ 10.': 'অনলাইনে কমপক্ষে ৳ ১০ দেওয়া যায়।', 'The most that can be paid online at once is ৳ 5,00,000.': 'অনলাইনে একবারে সর্বোচ্চ ৳ ৫,০০,০০০ দেওয়া যায়।', 'Part payment is not allowed.': 'আংশিক পরিশোধ করা যাবে না।',
    'Some of the chosen dues are no longer open. Choose again.': 'বেছে নেওয়া কিছু ফি আর বাকি নেই। আবার বেছে নিন।',
    'Your payment is being confirmed': 'আপনার পেমেন্ট নিশ্চিত করা হচ্ছে', 'When many pay together this can take some time. You need not pay again. You may close this page: the receipt will be here.': 'অনেকে একসাথে ফি দিলে কিছুটা সময় লাগতে পারে। আবার টাকা দিতে হবে না। পেজটি বন্ধ করতে পারেন, রসিদ এখানেই থাকবে।',
    'Payment complete': 'পেমেন্ট সম্পন্ন', 'Thank you. The receipt is below.': 'ধন্যবাদ। রসিদ নিচে দেওয়া হলো।', 'The school has received your payment': 'বিদ্যালয় আপনার পেমেন্ট পেয়েছে', 'The office will make the receipt. You need not pay again.': 'অফিস থেকে রসিদ তৈরি করা হবে। আবার টাকা দিতে হবে না।',
    'This payment was refunded': 'এই পেমেন্ট ফেরত দেওয়া হয়েছে', 'The school office can tell you more.': 'বিস্তারিত জানতে বিদ্যালয়ের অফিসে যোগাযোগ করুন।', 'The payment is not finished': 'পেমেন্ট শেষ হয়নি',
    'If money was taken from your account, wait a little: it is confirmed by itself. Otherwise you can pay again.': 'অ্যাকাউন্ট থেকে টাকা কেটে থাকলে একটু অপেক্ষা করুন, নিজে থেকেই নিশ্চিত হবে। না কাটলে আবার দিতে পারেন।',
    'The payment was cancelled': 'পেমেন্ট বাতিল করা হয়েছে', 'No fee was paid. You can try again.': 'কোনো ফি দেওয়া হয়নি। আবার চেষ্টা করতে পারেন।', 'The payment did not go through': 'পেমেন্ট সফল হয়নি', 'The payment was not finished in time': 'সময়ের মধ্যে পেমেন্ট শেষ হয়নি',
    'Payment no': 'পেমেন্ট নম্বর', 'Receipt no': 'রসিদ নম্বর', 'Print or save as PDF': 'প্রিন্ট বা পিডিএফ', 'Pay again': 'আবার দিন', 'Back to my fees': 'আমার ফি-তে ফিরে যান',
    // the Student pages
    'Fee': 'ফি', 'When': 'কখন', 'Amount': 'পরিমাণ', 'Section': 'শাখা', 'Monthly': 'মাসিক', 'One time': 'এককালীন', 'Yearly': 'বার্ষিক', 'Per exam': 'প্রতি পরীক্ষা', 'As announced': 'ঘোষণা অনুযায়ী',
    'All students': 'সকল শিক্ষার্থী', 'All others': 'অন্য সকলে', 'No fee has been published yet.': 'এখনো কোনো ফি প্রকাশিত হয়নি।', 'How to pay by mobile banking': 'মোবাইল ব্যাংকিংয়ে ফি দেওয়ার নিয়ম',
    'Grading system': 'গ্রেডিং পদ্ধতি', 'Marks (%)': 'নম্বর (%)', 'Grade point': 'গ্রেড পয়েন্ট',
    // the Information pages
    'Search documents...': 'নথি খুঁজুন...', 'View': 'দেখুন', 'Memo no': 'স্মারক নং', 'Date of issue': 'ইস্যুর তারিখ', 'Open in new tab': 'নতুন ট্যাবে খুলুন',
    'No document found.': 'কোনো নথি পাওয়া যায়নি।', 'Nothing has been published yet.': 'এখনো কিছু প্রকাশিত হয়নি।',
    // the Academic pages
    'Chapter': 'অধ্যায়', 'Type': 'ধরন',
    'Download PDF': 'পিডিএফ ডাউনলোড', 'Could not make the file. Please try again.': 'ফাইলটি তৈরি করা যায়নি। আবার চেষ্টা করুন।',
    'Session': 'শিক্ষাবর্ষ', 'Period': 'পিরিয়ড', 'Break': 'বিরতি', 'No class routine has been published yet.': 'এখনো কোনো ক্লাস রুটিন প্রকাশিত হয়নি।',
    'Previous month': 'আগের মাস', 'Next month': 'পরের মাস', 'Events of this month': 'এই মাসের কার্যক্রম', 'Nothing is planned this month.': 'এই মাসে কোনো কার্যক্রম নেই।',
    'School closed': 'বিদ্যালয় বন্ধ', 'Tentative': 'সম্ভাব্য', 'For': 'প্রযোজ্য',
    'Holiday': 'ছুটি', 'Vacation': 'অবকাশ', 'Emergency closure': 'জরুরি বন্ধ', 'Make-up day': 'বিকল্প ক্লাসের দিন', 'Exam': 'পরীক্ষা', 'Term / semester': 'সাময়িক', 'School event': 'বিদ্যালয়ের অনুষ্ঠান',
    'Parent meeting': 'অভিভাবক সভা', 'Result publication': 'ফল প্রকাশ', 'Admission period': 'ভর্তির সময়', 'Fee due date': 'ফি জমার শেষ তারিখ',
    'Weekly holiday': 'সাপ্তাহিক ছুটি', 'Search holidays...': 'ছুটি খুঁজুন...', 'No holiday found.': 'কোনো ছুটি পাওয়া যায়নি।', 'No holiday has been added for this year yet.': 'এই বছরের কোনো ছুটি এখনো যুক্ত হয়নি।',
    'Occasion': 'উপলক্ষ', 'day': 'দিন', 'days': 'দিন',
    'chapters': 'টি অধ্যায়', 'chapter': 'টি অধ্যায়', 'No syllabus has been added yet.': 'এখনো কোনো সিলেবাস যুক্ত হয়নি।',
    'Search by book, subject or author...': 'বই, বিষয় বা লেখক দিয়ে খুঁজুন...', 'Book': 'বই', 'The book list has not been published yet.': 'বইয়ের তালিকা এখনো প্রকাশিত হয়নি।',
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
    'Library Books': 'গ্রন্থাগারের বই', 'Search by title, author or publisher...': 'বইয়ের নাম, লেখক বা প্রকাশক দিয়ে খুঁজুন...', 'All categories': 'সব ধরন', 'All classes': 'সব শ্রেণি', 'Category': 'ধরন', 'Class': 'শ্রেণি', 'Author': 'লেখক', 'Publisher': 'প্রকাশক', 'Edition': 'সংস্করণ', 'Available': 'আছে', 'Not available now': 'এখন নেই', 'No book found.': 'কোনো বই পাওয়া যায়নি।', 'No book has been listed yet.': 'এখনো কোনো বই তালিকাভুক্ত হয়নি।',
    // home page
    "Chairman's Message": 'সভাপতির বাণী', "Principal's Message": 'অধ্যক্ষের বাণী', 'Chairman': 'সভাপতি', 'Principal': 'অধ্যক্ষ',
    "Chairman's name": 'সভাপতির নাম', "Principal's name": 'অধ্যক্ষের নাম',
    "The chairman's message will be added here.": 'সভাপতির বাণী এখানে যুক্ত হবে।', "The principal's message will be added here.": 'অধ্যক্ষের বাণী এখানে যুক্ত হবে।',
    'Read More': 'আরও পড়ুন', 'Find More': 'বিস্তারিত', 'View All': 'সব দেখুন', 'View All Notices': 'সব নোটিশ', 'Our Staff': 'আমাদের কর্মচারীবৃন্দ', 'Total': 'মোট', 'Search by name...': 'নাম দিয়ে খুঁজুন...', 'All designations': 'সব পদবি', 'No one found.': 'কাউকে পাওয়া যায়নি।', 'View Profile': 'প্রোফাইল দেখুন', 'Back to list': 'তালিকায় ফিরুন', 'Personal Information': 'ব্যক্তিগত তথ্য', 'Professional Information': 'পেশাগত তথ্য', 'Designation': 'পদবি', 'Subject': 'বিষয়', 'Joining Date': 'যোগদানের তারিখ', 'Date of Birth': 'জন্ম তারিখ', 'National ID': 'জাতীয় পরিচয়পত্র', 'Father\'s Name': 'পিতার নাম', 'Mother\'s Name': 'মাতার নাম', 'Mobile': 'মোবাইল', 'Qualification': 'শিক্ষাগত যোগ্যতা', 'Experience': 'অভিজ্ঞতা', 'Present Address': 'বর্তমান ঠিকানা', 'Permanent Address': 'স্থায়ী ঠিকানা', 'Staff Member': 'কর্মচারী', 'Albums': 'অ্যালবাম', 'All albums': 'সব অ্যালবাম', 'Other photos': 'অন্যান্য ছবি', 'Search albums...': 'অ্যালবাম খুঁজুন...', 'No album found.': 'কোনো অ্যালবাম পাওয়া যায়নি।', 'View All Events': 'সব অনুষ্ঠান', 'Events': 'অনুষ্ঠান', 'All events': 'সব অনুষ্ঠান', 'Past events': 'আগের অনুষ্ঠান', 'Search events...': 'অনুষ্ঠান খুঁজুন...', 'No event found.': 'কোনো অনুষ্ঠান পাওয়া যায়নি।', 'View All Teachers': 'সব শিক্ষক দেখুন',
    'Experienced and dedicated teachers': 'অভিজ্ঞ ও আন্তরিক শিক্ষক', 'Modern learning facilities': 'আধুনিক শিক্ষা সুবিধা', 'Safe and friendly environment': 'নিরাপদ ও বন্ধুসুলভ পরিবেশ',
    'A short introduction to the school will appear here. Write it in Website Management → About School.': 'বিদ্যালয়ের সংক্ষিপ্ত পরিচিতি এখানে দেখাবে।',
    'Notices': 'নোটিশ বোর্ড', 'Others Notice': 'অন্যান্য নোটিশ', 'Facebook Page': 'ফেসবুক পেজ',
    'Important': 'গুরুত্বপূর্ণ', 'File': 'ফাইল', 'All notices': 'সব নোটিশ', 'Latest notices': 'সাম্প্রতিক নোটিশ', 'No notice found.': 'কোনো নোটিশ পাওয়া যায়নি।', 'Search notices...': 'নোটিশ খুঁজুন...', 'Open full page': 'পুরো পাতা খুলুন',
    "Add the school's Facebook page link in Website Management → Settings to show it here.": 'ফেসবুক পেজের লিংক যুক্ত করলে এখানে দেখাবে।',
    'All news & events': 'সব সংবাদ ও অনুষ্ঠান', 'Search news & events...': 'সংবাদ ও অনুষ্ঠান খুঁজুন...', 'No description available.': 'কোনো বিবরণ নেই।', 'Nothing found.': 'কিছু পাওয়া যায়নি।',
    'Achievement title': 'অর্জনের শিরোনাম', 'News & Events': 'সংবাদ ও অনুষ্ঠান', 'Upcoming Events': 'আসন্ন অনুষ্ঠান', 'No upcoming event.': 'কোনো আসন্ন অনুষ্ঠান নেই।', 'No news or event yet.': 'এখনো কোনো সংবাদ বা অনুষ্ঠান নেই।',
    'Photo Gallery': 'ফটো গ্যালারি', 'No photo has been added yet.': 'এখনো কোনো ছবি যুক্ত হয়নি।',
    'Our Teachers & Staff': 'আমাদের শিক্ষক ও কর্মচারী', 'Teacher': 'শিক্ষক', 'Call': 'কল', 'Email': 'ইমেইল',
    'Teachers will appear here once added from the admin panel.': 'অ্যাডমিন প্যানেল থেকে শিক্ষক যুক্ত করলে এখানে দেখাবে।',
    'Statistics': 'পরিসংখ্যান', 'Our school family in numbers': 'সংখ্যায় আমাদের বিদ্যালয় পরিবার', 'Students': 'শিক্ষার্থী', 'Teachers': 'শিক্ষক', 'Classes': 'শ্রেণি', 'Years': 'বছর',
    'Call now': 'কল করুন', 'Visitor Counter': 'ভিজিটর সংখ্যা', 'Today': 'আজ', 'This Week': 'এই সপ্তাহে', 'This Month': 'এই মাসে', 'This Year': 'এই বছরে', 'Total': 'মোট',
    // achievements
    'Achievement': 'অর্জন', 'View Details': 'বিস্তারিত দেখুন', 'Search achievements...': 'অর্জন খুঁজুন...', 'All years': 'সব বছর', 'Showing': 'দেখানো হচ্ছে', 'of': '/', 'Photos': 'টি ছবি', 'Grid': 'গ্রিড', 'List': 'তালিকা',
    'No achievement found.': 'কোনো অর্জন পাওয়া যায়নি।', 'No achievement has been added yet.': 'এখনো কোনো অর্জন যুক্ত হয়নি।', 'More achievements': 'আরও অর্জন', 'All achievements': 'সব অর্জন',
    'Previous': 'আগের', 'Next': 'পরের', 'Close': 'বন্ধ করুন', 'Home': 'হোম',
    'Our Vision': 'আমাদের ভিশন', 'Our Mission': 'আমাদের মিশন', 'Core Values': 'মূল মূল্যবোধ', 'Related pages': 'সম্পর্কিত পাতা', 'This page will be written soon.': 'এই পাতাটি শিগগিরই লেখা হবে।',
    'Search places...': 'জায়গা খুঁজুন...', 'All': 'সব', 'Campus': 'ক্যাম্পাস', 'Classroom': 'শ্রেণিকক্ষ', 'Laboratory': 'ল্যাবরেটরি', 'Office': 'অফিস', 'Other': 'অন্যান্য', 'Take a look': 'ঘুরে দেখুন', 'Video': 'ভিডিও', 'Watch video': 'ভিডিও দেখুন', 'Show photos': 'ছবি দেখুন', 'No place found.': 'কোনো জায়গা পাওয়া যায়নি।', 
    // footer
    'Quick Links': 'প্রয়োজনীয় লিংক', 'Follow Us': 'আমাদের অনুসরণ করুন', 'Social links will appear here once added.': 'সোশ্যাল লিংক যুক্ত করলে এখানে দেখাবে।',
    'All Rights Reserved.': 'সর্বস্বত্ব সংরক্ষিত।', 'Developed By': 'নির্মাণে',
    'is a trusted institution, committed to providing quality education and building a brighter future for every child.': 'একটি আস্থার শিক্ষা প্রতিষ্ঠান, যা প্রতিটি শিশুর মানসম্মত শিক্ষা ও উজ্জ্বল ভবিষ্যৎ গড়তে প্রতিশ্রুতিবদ্ধ।',
    'Our school': 'আমাদের বিদ্যালয়',
    // popups
    'Published': 'প্রকাশিত', 'No description available for this notice.': 'এই নোটিশের কোনো বিবরণ নেই।', 'No description available for this event.': 'এই অনুষ্ঠানের কোনো বিবরণ নেই।',
    // about
    'About Our School': 'আমাদের বিদ্যালয় সম্পর্কে', 'Our Story': 'আমাদের গল্প', 'Discover our journey, our mission, and the values that shape every child who walks through our doors.': 'আমাদের পথচলা, লক্ষ্য আর সেই মূল্যবোধ জানুন, যা প্রতিটি শিশুকে গড়ে তোলে।',
    'Total Students': 'মোট শিক্ষার্থী', 'Total Teachers': 'মোট শিক্ষক', 'Years of Excellence': 'গৌরবের বছর', 'Building a Better Future': 'উন্নত ভবিষ্যৎ গড়ার প্রত্যয়',
    'Our school is committed to providing a safe, supportive and inspiring learning environment where every student can grow, learn and achieve their dreams.': 'আমাদের বিদ্যালয় এমন একটি নিরাপদ, সহায়ক ও অনুপ্রেরণাদায়ক পরিবেশ দিতে প্রতিশ্রুতিবদ্ধ, যেখানে প্রতিটি শিক্ষার্থী বেড়ে উঠতে, শিখতে ও স্বপ্ন পূরণ করতে পারে।',
    'Contact Us': 'যোগাযোগ করুন', 'Meet Our Teachers': 'আমাদের শিক্ষকদের জানুন', 'What Drives Us': 'যা আমাদের এগিয়ে নেয়', 'Our Mission, Vision & Values': 'আমাদের লক্ষ্য, স্বপ্ন ও মূল্যবোধ', 'Our Values': 'আমাদের মূল্যবোধ',
    'Founder': 'প্রতিষ্ঠাতা', 'Co-Founder': 'সহ-প্রতিষ্ঠাতা', 'Donor': 'দাতা', 'Life Donor': 'আজীবন দাতা', 'Land Donor': 'জমিদাতা', 'Search by name...': 'নাম দিয়ে খুঁজুন...', 'No one found.': 'কাউকে পাওয়া যায়নি।', 'View details': 'বিস্তারিত দেখুন',
    'Administrator': 'প্রশাসক', 'Academic Coordinator': 'একাডেমিক সমন্বয়ক', 'Administrative Officer': 'প্রশাসনিক কর্মকর্তা', 'Office Manager': 'অফিস ব্যবস্থাপক', 'Accounts Officer': 'হিসাব কর্মকর্তা', 'IT Officer': 'আইটি কর্মকর্তা',
    'Head Teacher': 'প্রধান শিক্ষক', 'Acting Principal': 'ভারপ্রাপ্ত অধ্যক্ষ', 'Acting Head Teacher': 'ভারপ্রাপ্ত প্রধান শিক্ষক', 'Vice Chairman':'সহ-সভাপতি', 'Member Secretary': 'সদস্য সচিব', 'Founder Member': 'প্রতিষ্ঠাতা সদস্য', 'Donor Member': 'দাতা সদস্য', 'Guardian Member': 'অভিভাবক সদস্য', 'Teacher Representative': 'শিক্ষক প্রতিনিধি', 'Member': 'সদস্য',
    'Exam Routine': 'পরীক্ষার রুটিন', 'Search by class...': 'শ্রেণি দিয়ে খুঁজুন...', 'Subjects': 'টি বিষয়', 'Exam running': 'পরীক্ষা চলছে', 'Upcoming': 'আসন্ন', 'View routine': 'রুটিন দেখুন', 'No routine found.': 'কোনো রুটিন পাওয়া যায়নি।', 'There is no exam routine right now.': 'এখন কোনো পরীক্ষার রুটিন নেই।', 'Class': 'শ্রেণি', 'Date': 'তারিখ', 'Day': 'বার', 'Time': 'সময়', 'Instructions': 'নির্দেশনা', 'Saturday': 'শনিবার', 'Sunday': 'রবিবার', 'Monday': 'সোমবার', 'Tuesday': 'মঙ্গলবার', 'Wednesday': 'বুধবার', 'Thursday': 'বৃহস্পতিবার', 'Friday': 'শুক্রবার',
    'Search by post...': 'পদ দিয়ে খুঁজুন...', 'Last day today': 'আজই শেষ দিন', 'day left': 'দিন বাকি', 'days left': 'দিন বাকি', 'Vacancy': 'শূন্য পদ', 'Salary': 'বেতন', 'Last date': 'আবেদনের শেষ তারিখ', 'No job found.': 'কোনো চাকরি পাওয়া যায়নি।', 'There is no open job right now.': 'এখন কোনো নিয়োগ বিজ্ঞপ্তি নেই।',
    'Full time': 'পূর্ণকালীন', 'Part time': 'খণ্ডকালীন', 'Contractual': 'চুক্তিভিত্তিক', 'Guest': 'অতিথি', 'Any': 'যে কেউ', 'Male': 'পুরুষ', 'Female': 'মহিলা', 'Job type': 'চাকরির ধরন', 'Location': 'কর্মস্থল', 'Gender': 'লিঙ্গ', 'Age limit': 'বয়সসীমা', 'Application fee': 'আবেদন ফি', 'Interview': 'সাক্ষাৎকার',
    'Education': 'শিক্ষাগত যোগ্যতা', 'Responsibilities': 'দায়িত্বসমূহ', 'Requirements & documents': 'শর্ত ও প্রয়োজনীয় কাগজপত্র', 'How to apply': 'আবেদনের নিয়ম', 'All jobs': 'সব বিজ্ঞপ্তি', 'Official circular': 'মূল বিজ্ঞপ্তি', 'Open the signed circular': 'স্বাক্ষরিত বিজ্ঞপ্তি দেখুন',
    'More about how to apply': 'আবেদনের আরও তথ্য', 'Send your CV by email': 'ইমেইলে আপনার সিভি পাঠান', 'View details & how to apply': 'বিস্তারিত ও আবেদনের নিয়ম দেখুন',
    'Make your CV as a PDF or Word file. Add your photo and the papers asked for above.': 'আপনার সিভি PDF বা Word ফাইলে তৈরি করুন। আপনার ছবি এবং উপরে চাওয়া কাগজপত্র যুক্ত করুন।', 'Email it to this address:': 'এই ঠিকানায় ইমেইল করুন:', 'Write this in the subject:': 'সাবজেক্টে এটি লিখুন:',
    'Copy email address': 'ইমেইল ঠিকানা কপি করুন', 'Copied': 'কপি হয়েছে', 'Open my email app': 'আমার ইমেইল অ্যাপ খুলুন', 'Send it before': 'এই তারিখের আগে পাঠান:', 'Please follow “More about how to apply” on this page.': 'এই পাতার “আবেদনের আরও তথ্য” অনুসরণ করুন।',
    'More About Us':'আমাদের সম্পর্কে আরও', 'Get to know our school': 'আমাদের বিদ্যালয়কে জানুন',
    'Our Journey': 'আমাদের পথচলা','School History': 'বিদ্যালয়ের ইতিহাস', 'Meet Our Team': 'আমাদের দলকে জানুন', 'Experienced and dedicated team members.': 'অভিজ্ঞ ও আন্তরিক সদস্যবৃন্দ।',
    'Want your child to learn with us?': 'আপনার সন্তানকে আমাদের এখানে পড়াতে চান?', 'Visit our campus, meet our teachers and see how we help every child grow.': 'ক্যাম্পাস ঘুরে দেখুন, শিক্ষকদের সাথে কথা বলুন এবং জানুন আমরা কীভাবে প্রতিটি শিশুকে গড়ে তুলি।',
    'Back to Home': 'হোমে ফিরুন',
    // teachers
    'Teachers & Staff': 'শিক্ষক ও কর্মচারী', 'Our': 'আমাদের', '& Staff': 'ও কর্মচারী', 'Dedicated educators, inspiring minds,': 'নিবেদিত শিক্ষক, অনুপ্রেরণার উৎস,', 'building a brighter future.': 'উজ্জ্বল ভবিষ্যৎ গড়ছেন।',
    'Dedicated Team': 'নিবেদিত দল', 'Our teachers are not just educators, they are mentors, guides and inspiration for every student. With their experience, passion and commitment, they help shape the future of our children.': 'আমাদের শিক্ষকরা শুধু পাঠদান করেন না; তাঁরা প্রতিটি শিক্ষার্থীর পরামর্শক, পথপ্রদর্শক ও অনুপ্রেরণা। অভিজ্ঞতা, আন্তরিকতা ও নিষ্ঠা দিয়ে তাঁরা আমাদের সন্তানদের ভবিষ্যৎ গড়েন।',
    'Departments': 'বিভাগ', 'Department': 'বিভাগ', 'Years Average Experience': 'বছর গড় অভিজ্ঞতা', 'Why Choose Us': 'কেন আমাদের বেছে নেবেন', 'Faculty': 'শিক্ষকমণ্ডলী', 'Qualified, experienced and passionate educators.': 'যোগ্য, অভিজ্ঞ ও আন্তরিক শিক্ষকবৃন্দ।',
    'Search teacher...': 'শিক্ষক খুঁজুন...', 'Results found:': 'পাওয়া গেছে:', 'Clear': 'মুছুন', 'No teachers found': 'কোনো শিক্ষক পাওয়া যায়নি', 'No teachers available': 'কোনো শিক্ষক নেই', 'Try adjusting your search or filter criteria.': 'অন্যভাবে খুঁজে দেখুন।', 'Teachers will appear here once added.': 'শিক্ষক যুক্ত করলে এখানে দেখাবে।',
    // contact
    'We are always here to help. Feel free to reach out': 'আমরা সবসময় সাহায্যের জন্য প্রস্তুত। যেকোনো প্রশ্ন,', 'for any queries, suggestions or support.': 'পরামর্শ বা সহায়তার জন্য যোগাযোগ করুন।',
    'Get in Touch': 'যোগাযোগ রাখুন', 'Our Contact Information': 'আমাদের যোগাযোগের তথ্য', 'You can reach us through the following contact details': 'নিচের ঠিকানায় আমাদের সাথে যোগাযোগ করতে পারেন', 'or visit our school during office hours.': 'অথবা অফিস চলাকালীন বিদ্যালয়ে আসুন।',
    'Our Address': 'আমাদের ঠিকানা', 'Address will appear here once added.': 'ঠিকানা যুক্ত করলে এখানে দেখাবে।', 'Phone': 'ফোন', 'Office Hours': 'অফিস সময়', 'Saturday - Thursday\n9:00 AM - 3:00 PM': 'শনিবার - বৃহস্পতিবার\nসকাল ৯টা - বিকাল ৩টা',
    'View larger map': 'বড় মানচিত্রে দেখুন', 'Map will appear here once added.': 'মানচিত্র যুক্ত করলে এখানে দেখাবে।', 'Send Us a Message': 'আমাদের বার্তা পাঠান', 'Get In Touch': 'যোগাযোগ করুন',
    "Have a question or need assistance? Fill out the form below": 'কোনো প্রশ্ন বা সহায়তা দরকার? নিচের ফর্মটি পূরণ করুন,', "and we'll get back to you as soon as possible.": 'আমরা যত দ্রুত সম্ভব উত্তর দেব।',
    'Message sent successfully!': 'বার্তা পাঠানো হয়েছে!', "We'll get back to you within 24 hours.": '২৪ ঘণ্টার মধ্যে আমরা যোগাযোগ করব।', 'Your Name *': 'আপনার নাম *', 'Your Email *': 'আপনার ইমেইল *', 'Your Message *': 'আপনার বার্তা *', 'Subject': 'বিষয়',
    'General Inquiry': 'সাধারণ জিজ্ঞাসা', 'Academic / Result': 'একাডেমিক / ফলাফল', 'Fees & Payment': 'ফি ও পেমেন্ট', 'Complaint': 'অভিযোগ', 'Send Message': 'বার্তা পাঠান', 'Sending…': 'পাঠানো হচ্ছে…',
    'Please fill in your name, email and message.': 'আপনার নাম, ইমেইল ও বার্তা লিখুন।', 'Could not send your message. Please try again.': 'বার্তা পাঠানো যায়নি। আবার চেষ্টা করুন।', 'Need immediate help?': 'জরুরি সাহায্য দরকার?', 'Call us at': 'অফিস সময়ে কল করুন:', 'the school phone': 'বিদ্যালয়ের ফোনে', 'during office hours.': ' ',
    // result
    'Examination Result': 'পরীক্ষার ফলাফল', 'Enter the student ID and date of birth to see a published result.': 'প্রকাশিত ফলাফল দেখতে শিক্ষার্থী আইডি ও জন্মতারিখ দিন।', 'No result has been published yet.': 'এখনো কোনো ফলাফল প্রকাশিত হয়নি।',
    'Year': 'বছর', 'Examination': 'পরীক্ষা', 'Student ID': 'শিক্ষার্থী আইডি', 'Date of birth': 'জন্মতারিখ', 'Show result': 'ফলাফল দেখুন', 'Searching…': 'খোঁজা হচ্ছে…', 'Too many attempts. Please wait a minute and try again.': 'অনেকবার চেষ্টা হয়েছে। এক মিনিট পরে আবার চেষ্টা করুন।', 'The result could not be loaded.': 'ফলাফল আনা যায়নি।',
    'pass': 'উত্তীর্ণ', 'fail': 'অনুত্তীর্ণ', 'incomplete': 'অসম্পূর্ণ', 'Pass': 'উত্তীর্ণ', 'Fail': 'অনুত্তীর্ণ', 'Passed': 'উত্তীর্ণ', 'Failed': 'অনুত্তীর্ণ', 'Incomplete': 'অসম্পূর্ণ',
    'Print': 'প্রিন্ট', 'roll': 'রোল', 'GPA': 'জিপিএ', 'Grade': 'গ্রেড', 'Position': 'অবস্থান', 'Marks': 'নম্বর', 'Full': 'পূর্ণমান', 'Point': 'পয়েন্ট', 'Absent': 'অনুপস্থিত', 'optional': 'ঐচ্ছিক',
    'Class Test Result': 'ক্লাস টেস্টের ফলাফল', 'Class test': 'ক্লাস টেস্ট', 'Highest': 'সর্বোচ্চ', 'All subjects': 'সব বিষয়', 'The result could not be loaded. Please try again in a moment.': 'ফলাফল আনা যায়নি। একটু পরে আবার চেষ্টা করুন।',
    'Many people are looking at results now. Yours will come by itself, please keep this page open.': 'এখন অনেকে একসাথে ফলাফল দেখছেন। আপনার ফলাফল নিজে থেকেই আসবে, পেজটি খোলা রাখুন।',
    'No published result matches these details. Check the exam, student ID and date of birth.': 'এই তথ্যে কোনো প্রকাশিত ফলাফল পাওয়া যায়নি। পরীক্ষা, শিক্ষার্থী আইডি ও জন্মতারিখ মিলিয়ে দেখুন।',
    'No published result matches these details. Check the student ID and date of birth.': 'এই তথ্যে কোনো প্রকাশিত ফলাফল পাওয়া যায়নি। শিক্ষার্থী আইডি ও জন্মতারিখ মিলিয়ে দেখুন।',
    'No published class test matches these details. Check the student ID and date of birth.': 'এই তথ্যে কোনো প্রকাশিত ক্লাস টেস্ট পাওয়া যায়নি। শিক্ষার্থী আইডি ও জন্মতারিখ মিলিয়ে দেখুন।',
}

const hasCookie = (value) => document.cookie.split('; ').includes(`publicLang=${value}`)
const writeCookie = (value) => { document.cookie = `publicLang=${value}; path=/; max-age=31536000; SameSite=Lax` }
const reload = () => router.reload({ preserveScroll: true, preserveState: true })

// the server has not finished translating something on this page: ask again shortly, twice at most
let asked = { url: '', times: 0 }
export function awaitTranslation() {
    const url = window.location.href
    if (asked.url !== url) asked = { url, times: 0 }
    if (asked.times >= 2) return null
    return setTimeout(() => { asked.times++; reload() }, 2500)
}

// a choice remembered before the server could read it
export function syncLang() {
    if (lang.value === 'bn' && !hasCookie('bn')) {
        writeCookie('bn')
        reload()
    }
}

export function usePublicLang() {
    const t = (text) => (lang.value === 'bn' ? bn[text] ?? text : text)
    const setLang = (value) => {
        if (lang.value === value) return
        lang.value = value          // the website's own words change at once
        window.localStorage.setItem('publicLang', value)
        writeCookie(value)
        reload()                    // and what the school wrote arrives a moment later
    }
    // figures and dates in the chosen language
    const num = (value) => (lang.value === 'bn' ? String(value).replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]) : String(value))
    const locale = () => (lang.value === 'bn' ? 'bn-BD' : 'en-GB')

    return { lang, setLang, t, num, locale }
}

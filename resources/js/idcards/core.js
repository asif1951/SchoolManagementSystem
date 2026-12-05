// The ID card model shared by the designer, the previews and printing.
// A card is drawn on a 540 × 856 sheet (856 × 540 lying down): ten units are one millimetre of a CR80 card.

export const TYPES = { student: 'Student', teacher: 'Teacher', staff: 'Staff' }

// A certificate (paper: 'a4') is the same kind of drawing on a bigger sheet.
export const size = (layout) => {
    const lying = layout?.orientation === 'landscape'
    if (layout?.paper === 'a4') return lying ? { w: 1188, h: 840, mmW: 297, mmH: 210 } : { w: 840, h: 1188, mmW: 210, mmH: 297 }
    return lying ? { w: 856, h: 540, mmW: 85.6, mmH: 54 } : { w: 540, h: 856, mmW: 54, mmH: 85.6 }
}

export const FONTS = [
    { key: 'figtree', label: 'Figtree', css: "'Figtree', sans-serif" },
    { key: 'poppins', label: 'Poppins', css: "'Poppins', sans-serif" },
    { key: 'montserrat', label: 'Montserrat', css: "'Montserrat', sans-serif" },
    { key: 'roboto', label: 'Roboto', css: "'Roboto', sans-serif" },
    { key: 'oswald', label: 'Oswald', css: "'Oswald', sans-serif" },
    { key: 'playfair', label: 'Playfair Display', css: "'Playfair Display', serif" },
    { key: 'merriweather', label: 'Merriweather', css: "'Merriweather', serif" },
    { key: 'great-vibes', label: 'Great Vibes (script)', css: "'Great Vibes', cursive" },
    { key: 'hind-siliguri', label: 'Hind Siliguri (বাংলা)', css: "'Hind Siliguri', sans-serif" },
    { key: 'noto-serif-bengali', label: 'Noto Serif Bengali (বাংলা)', css: "'Noto Serif Bengali', serif" },
    { key: 'serif', label: 'Times', css: "'Times New Roman', serif" },
    { key: 'mono', label: 'Monospace', css: "ui-monospace, 'Courier New', monospace" },
]

export const fontCss = (key) => (FONTS.find((f) => f.key === key) || FONTS[0]).css

export const FONT_HREF = 'https://fonts.bunny.net/css?family=figtree:400,500,600,700,800|poppins:400,500,600,700,800|montserrat:400,500,600,700,800|roboto:400,500,700|oswald:400,500,600,700|playfair-display:400,600,700|merriweather:400,700|great-vibes:400|hind-siliguri:400,500,600,700|noto-serif-bengali:400,600,700&display=swap'

const COMMON = [['name', 'Name'], ['name_bn', 'Name (Bangla)'], ['id', 'ID number']]
const PERSONAL = [['dob', 'Date of birth'], ['gender', 'Gender'], ['father', "Father's name"], ['mother', "Mother's name"], ['address', 'Address']]
const OWN = {
    student: [['class', 'Class'], ['section', 'Section'], ['class_section', 'Class and section'], ['roll', 'Roll'], ['session', 'Session'], ['group', 'Group'], ['shift', 'Shift'], ['blood_group', 'Blood group'], ['guardian', 'Guardian'], ['guardian_mobile', 'Guardian mobile']],
    teacher: [['designation', 'Designation'], ['department', 'Subject / department'], ['blood_group', 'Blood group'], ['phone', 'Mobile'], ['email', 'Email'], ['joining_date', 'Joining date']],
    staff: [['designation', 'Designation'], ['blood_group', 'Blood group'], ['phone', 'Mobile'], ['email', 'Email'], ['joining_date', 'Joining date']],
}
const CARD = [['serial', 'Card serial'], ['issue_date', 'Issue date'], ['valid_until', 'Valid until']]
const SCHOOL = [['school_name', 'School name'], ['school_motto', 'School motto'], ['school_address', 'School address'], ['school_phone', 'School phone'], ['school_email', 'School email']]

export const fieldGroups = (type) => [
    { label: 'Person', fields: [...COMMON, ...OWN[type], ...PERSONAL] },
    { label: 'Card', fields: CARD },
    { label: 'School', fields: SCHOOL },
]

/** made-up details, for designing before anyone is chosen */
export const sample = (type, school) => ({
    name: type === 'student' ? 'Nusrat Jahan Mim' : type === 'teacher' ? 'Md. Rafiqul Islam' : 'Abdul Karim',
    name_bn: type === 'student' ? 'নুসরাত জাহান মিম' : type === 'teacher' ? 'মোঃ রফিকুল ইসলাম' : 'আব্দুল করিম',
    id: type === 'student' ? '26100042' : type === 'teacher' ? '26200007' : '26300003',
    photo: '', class: 'Class 8', section: 'A', class_section: 'Class 8 A', roll: '12', session: String(new Date().getFullYear()), group: 'Science', shift: 'Morning',
    blood_group: 'B+', dob: '02 Apr 2012', gender: 'Female', father: 'Karim Uddin', mother: 'Salma Begum', guardian: 'Karim Uddin', guardian_mobile: '01712-345678',
    address: 'Station Road, Dhaka', designation: type === 'teacher' ? 'Assistant Teacher' : 'Office Assistant', department: 'Mathematics', phone: '01812-345678', email: 'name@example.com', joining_date: '15 Jan 2019',
    serial: 'ID-2026-00001', issue_date: '01 Jan 2026', valid_until: '31 Dec 2026',
    ...school,
})

/** "Roll: {roll}" with the person's details put in */
export const fill = (text, data) => String(text ?? '').replace(/\{(\w+)\}/g, (m, k) => (k in data ? String(data[k] || (ALWAYS.includes(k) ? '—' : '')) : m))

/** a card always has these lines: with nothing on record they show a dash instead of disappearing */
const ALWAYS = ['blood_group', 'guardian_mobile']
const missing = (key, data) => !data[key] && !ALWAYS.includes(key)

/**
 * A line made of details nobody has (no blood group, no Bangla name) is left off the card. A label such as "Blood"
 * names the detail it belongs to in `needs`, and goes with it.
 */
export const isBlank = (el, data) => {
    if (el.needs && el.needs in data && missing(el.needs, data)) return true
    const keys = [...String(el.text ?? '').matchAll(/\{(\w+)\}/g)].map((m) => m[1]).filter((k) => k in data)
    return keys.length > 0 && keys.every((k) => missing(k, data))
}

const fieldIn = (value) => value.replace(/[{}]/g, '')

export const fileUrl = (path) => (path ? `/storage/${String(path).replace(/^\/+/, '')}` : '')

export const uid = () => 'e' + Math.random().toString(36).slice(2, 10)

const base = () => ({ id: uid(), rotate: 0, opacity: 1, locked: false, hidden: false, radius: 0, borderWidth: 0, borderColor: '#000000', bg: '' })

export const text = (x, y, w, h, value, o = {}) => ({ ...base(), type: 'text', x, y, w, h, text: value, font: 'poppins', size: 24, weight: 400, italic: false, underline: false, uppercase: false, shrink: true, wrap: false, needs: '', color: '#111827', align: 'center', valign: 'middle', lineHeight: 1.25, letterSpacing: 0, ...o })
export const image = (x, y, w, h, source, o = {}) => ({ ...base(), type: 'image', x, y, w, h, source, src: '', fit: source === 'photo' ? 'cover' : 'contain', ...o })
export const shape = (x, y, w, h, bg, o = {}) => ({ ...base(), type: 'shape', x, y, w, h, bg, bg2: '', angle: 180, ...o })
export const qr = (x, y, s, o = {}) => ({ ...base(), type: 'qr', x, y, w: s, h: s, color: '#000000', bg: '#ffffff', radius: 8, ...o })

// ------------------------------------------------------------------ ready-made designs

export const THEMES = [
    { key: 'violet', name: 'Royal Violet', style: 'band', dark: '#2e1b55', main: '#50308a', accent: '#f5b301', paper: '#ffffff', ink: '#1c1033', soft: '#f6f4fb', head: 'poppins' },
    { key: 'ocean', name: 'Ocean Wave', style: 'wave', dark: '#0b3c5d', main: '#1479a8', accent: '#5fd0c5', paper: '#ffffff', ink: '#0b2536', soft: '#eef8fb', head: 'montserrat' },
    { key: 'emerald', name: 'Emerald Side', style: 'side', dark: '#064e3b', main: '#047857', accent: '#fbbf24', paper: '#fbfefc', ink: '#052e22', soft: '#ecfdf5', head: 'poppins' },
    { key: 'minimal', name: 'Clean Minimal', style: 'minimal', dark: '#111827', main: '#374151', accent: '#ef4444', paper: '#ffffff', ink: '#111827', soft: '#f3f4f6', head: 'montserrat' },
    { key: 'midnight', name: 'Midnight Gold', style: 'dark', dark: '#0b1020', main: '#151c36', accent: '#d4af37', paper: '#0f1530', ink: '#f8f5ea', soft: '#1b2447', head: 'playfair' },
    { key: 'sunset', name: 'Sunset', style: 'wave', dark: '#9f1239', main: '#e11d48', accent: '#fb923c', paper: '#fffaf7', ink: '#3f0d1c', soft: '#fff1ec', head: 'poppins' },
]

const LINES = {
    student: [['Roll', '{roll}'], ['Session', '{session}'], ['Blood', '{blood_group}'], ['Guardian', '{guardian_mobile}']],
    teacher: [['Subject', '{department}'], ['Blood', '{blood_group}'], ['Mobile', '{phone}'], ['Joined', '{joining_date}']],
    staff: [['Blood', '{blood_group}'], ['Mobile', '{phone}'], ['Joined', '{joining_date}'], ['Born', '{dob}']],
}

export function preset(themeKey, type, orientation = 'portrait') {
    const t = THEMES.find((x) => x.key === themeKey) || THEMES[0]
    const land = orientation === 'landscape'
    const W = land ? 856 : 540
    const H = land ? 540 : 856
    const dark = t.style === 'dark'
    const light = t.style === 'minimal'
    const muted = dark ? '#b9b4a4' : '#64748b'
    const headInk = dark ? t.accent : light ? t.ink : '#ffffff'
    const subInk = light ? t.accent : '#ffffffcc'
    const title = `${TYPES[type].toUpperCase()} ID CARD`
    const subtitle = type === 'student' ? '{class_section}' : '{designation}'
    const rows = [['ID No', '{id}'], ...LINES[type]]
    const els = []

    // the decoration behind the header
    const headH = land ? 150 : t.style === 'wave' ? 262 : 220
    if (t.style === 'band' || dark) els.push(shape(0, 0, W, headH, t.main, { bg2: t.dark, angle: 160 }), shape(0, headH, W, dark ? 4 : 10, t.accent))
    if (t.style === 'wave') els.push(shape(-W * 0.25, land ? -200 : -250, W * 1.5, land ? 350 : 540, t.main, { bg2: t.dark, angle: 135, radius: 900 }), shape(W - 120, -70, 190, 190, '#ffffff1f', { radius: 900 }))
    if (t.style === 'side') els.push(shape(0, 0, W, headH, t.dark), shape(0, headH, W, 8, t.accent), shape(0, headH + 8, 18, H - headH - 8, t.main, { bg2: t.dark }))
    if (light) els.push(shape(0, 0, W, 14, t.accent))
    if (dark) els.push(shape(12, 12, W - 24, H - 24, '', { borderWidth: 3, borderColor: t.accent, radius: 22 }))

    if (land) {
        els.push(image(36, 28, 96, 96, 'logo'))
        els.push(text(150, 28, W - 182, 62, '{school_name}', { size: 38, weight: 700, color: headInk, align: 'left', font: t.head }))
        els.push(text(150, 90, W - 182, 32, title, { size: 19, weight: 600, letterSpacing: 4, color: subInk, align: 'left' }))
        els.push(image(46, 182, 220, 262, 'photo', { radius: 18, borderWidth: 6, borderColor: t.accent }))
        els.push(text(296, 174, 520, 52, '{name}', { size: 36, weight: 700, color: t.ink, align: 'left', font: t.head }))
        els.push(text(296, 228, 520, 34, subtitle, { size: 22, weight: 600, color: dark ? t.accent : t.main, align: 'left' }))
        rows.slice(0, 5).forEach(([k, v], i) => {
            els.push(text(296, 276 + i * 36, 130, 34, k, { size: 19, color: muted, align: 'left', shrink: false, needs: fieldIn(v) }))
            els.push(text(430, 276 + i * 36, 250, 34, v, { size: 21, weight: 600, color: t.ink, align: 'left' }))
        })
        els.push(qr(702, 332, 118))
        els.push(shape(0, H - 66, W, 66, dark ? t.accent : t.dark))
        els.push(text(36, H - 58, 420, 50, 'Valid until: {valid_until}', { size: 19, weight: 500, color: dark ? t.dark : '#ffffff', align: 'left' }))
        els.push(text(500, H - 58, 320, 50, '{serial}', { size: 19, weight: 500, color: dark ? t.dark : '#ffffff', align: 'right' }))
    } else {
        els.push(image(224, 26, 92, 92, 'logo'))
        els.push(text(30, 122, 480, 52, '{school_name}', { size: 34, weight: 700, color: headInk, font: t.head }))
        els.push(text(40, 172, 460, 30, title, { size: 17, weight: 600, letterSpacing: 4, color: subInk }))
        els.push(image(160, 242, 220, 220, 'photo', { radius: light || t.style === 'side' ? 24 : 900, borderWidth: 7, borderColor: dark || t.style === 'wave' ? t.accent : t.main }))
        els.push(text(30, 474, 480, 48, '{name}', { size: 34, weight: 700, color: t.ink, font: t.head }))
        els.push(text(110, 526, 320, 38, subtitle, { size: 20, weight: 600, color: dark ? t.dark : '#ffffff', bg: dark ? t.accent : t.main, radius: 900 }))
        rows.slice(0, 5).forEach(([k, v], i) => {
            els.push(text(76, 576 + i * 36, 150, 34, k, { size: 20, color: muted, align: 'left', shrink: false, needs: fieldIn(v) }))
            els.push(text(232, 576 + i * 36, 260, 34, v, { size: 21, weight: 600, color: t.ink, align: 'left' }))
        })
        els.push(shape(0, 772, W, 84, dark ? t.main : t.soft))
        els.push(text(34, 780, 240, 30, 'Valid until', { size: 15, color: muted, align: 'left', needs: 'valid_until' }))
        els.push(text(34, 810, 240, 30, '{valid_until}', { size: 19, weight: 600, color: t.ink, align: 'left' }))
        els.push(shape(344, 810, 160, 2, muted))
        els.push(text(334, 816, 180, 28, 'Principal', { size: 15, color: muted }))
    }

    const back = []
    const note = 'This card is the property of the school and cannot be transferred.'
    back.push(shape(0, 0, W, 16, t.main, { bg2: t.accent, angle: 90 }))
    back.push(text(40, 40, W - 80, 36, 'If found, please return to', { size: 19, color: muted }))
    back.push(text(36, 80, W - 72, 48, '{school_name}', { size: 30, weight: 700, color: dark ? t.accent : t.main, font: t.head }))
    back.push(text(50, 132, W - 100, land ? 62 : 96, '{school_address}', { size: 20, color: t.ink }))
    if (land) {
        back.push(text(50, 198, W - 100, 32, 'Phone: {school_phone}', { size: 20, weight: 600, color: t.ink }))
        back.push(qr(60, 258, 180))
        back.push(text(268, 266, 550, 36, '{name}', { size: 25, weight: 600, color: t.ink, align: 'left' }))
        back.push(text(268, 306, 550, 32, 'ID: {id}', { size: 20, color: t.ink, align: 'left' }))
        back.push(text(268, 338, 550, 32, 'Card: {serial}', { size: 18, color: muted, align: 'left' }))
        back.push(text(268, 378, 540, 60, note, { size: 17, color: muted, align: 'left', shrink: false }))
    } else {
        back.push(text(50, 236, W - 100, 32, 'Phone: {school_phone}', { size: 20, weight: 600, color: t.ink }))
        back.push(text(50, 270, W - 100, 32, '{school_email}', { size: 18, color: t.ink }))
        back.push(qr(160, 336, 220))
        back.push(text(40, 576, W - 80, 36, 'ID: {id}', { size: 23, weight: 600, color: t.ink }))
        back.push(text(40, 612, W - 80, 30, 'Card: {serial}', { size: 18, color: muted }))
        back.push(text(70, 662, W - 140, 90, note, { size: 18, color: muted, shrink: false }))
    }
    back.push(shape(0, H - 66, W, 66, dark ? t.accent : t.dark))
    back.push(text(30, H - 58, W - 60, 50, '{school_motto}', { size: 19, italic: true, color: dark ? t.dark : '#ffffff' }))

    const bg = () => ({ color: t.paper, color2: dark ? t.dark : '', angle: 180, image: '', imageOpacity: 1 })

    return {
        orientation, radius: 30, borderWidth: dark ? 0 : 2, borderColor: '#cbd5e1',
        front: { bg: bg(), elements: els },
        back: { enabled: true, bg: bg(), elements: back },
    }
}

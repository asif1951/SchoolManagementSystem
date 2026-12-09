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
// Five different layouts, each in two colours: ten designs for every kind of card. Each layout has its own front,
// back, portrait and landscape arrangement, so they differ in structure and not only in colour.

export const THEMES = [
    { key: 'violet', name: 'Executive Band · Royal Violet', style: 'band', dark: '#2e1b55', main: '#50308a', accent: '#f5b301', paper: '#ffffff', ink: '#1c1033', soft: '#f6f4fb', head: 'poppins' },
    { key: 'ocean', name: 'Executive Band · Ocean Blue', style: 'band', dark: '#0b3c5d', main: '#1479a8', accent: '#5fd0c5', paper: '#ffffff', ink: '#0b2536', soft: '#eef8fb', head: 'montserrat' },
    { key: 'emerald', name: 'Photo Split · Emerald', style: 'split', dark: '#064e3b', main: '#047857', accent: '#fbbf24', paper: '#ffffff', ink: '#052e22', soft: '#ecfdf5', head: 'poppins' },
    { key: 'crimson', name: 'Photo Split · Crimson', style: 'split', dark: '#7f1d1d', main: '#b91c1c', accent: '#f59e0b', paper: '#ffffff', ink: '#2a0a0a', soft: '#fef2f2', head: 'montserrat' },
    { key: 'sunset', name: 'Diagonal Edge · Sunset', style: 'diagonal', dark: '#9f1239', main: '#e11d48', accent: '#fb923c', paper: '#fffaf7', ink: '#3f0d1c', soft: '#fff1ec', head: 'poppins' },
    { key: 'indigo', name: 'Diagonal Edge · Indigo Sky', style: 'diagonal', dark: '#1e1b4b', main: '#4f46e5', accent: '#22d3ee', paper: '#fbfbff', ink: '#14123a', soft: '#eef2ff', head: 'montserrat' },
    { key: 'minimal', name: 'Clean Line · Slate Red', style: 'minimal', dark: '#111827', main: '#374151', accent: '#ef4444', paper: '#ffffff', ink: '#111827', soft: '#f3f4f6', head: 'montserrat' },
    { key: 'navy', name: 'Clean Line · Navy Sky', style: 'minimal', dark: '#0f2744', main: '#1d4ed8', accent: '#0ea5e9', paper: '#ffffff', ink: '#0f172a', soft: '#eff6ff', head: 'poppins' },
    { key: 'midnight', name: 'Midnight Premium · Gold', style: 'dark', dark: '#0b1020', main: '#151c36', accent: '#d4af37', paper: '#0f1530', ink: '#f8f5ea', soft: '#1b2447', head: 'playfair', muted: '#b9b4a4' },
    { key: 'teal', name: 'Midnight Premium · Teal', style: 'dark', dark: '#031514', main: '#0b2e2e', accent: '#5eead4', paper: '#06201f', ink: '#effcfa', soft: '#0f3a38', head: 'playfair', muted: '#9bb8b5' },
]

const LINES = {
    student: [['Roll', '{roll}'], ['Session', '{session}'], ['Blood', '{blood_group}'], ['Guardian', '{guardian_mobile}']],
    teacher: [['Subject', '{department}'], ['Blood', '{blood_group}'], ['Mobile', '{phone}'], ['Joined', '{joining_date}']],
    staff: [['Blood', '{blood_group}'], ['Mobile', '{phone}'], ['Joined', '{joining_date}'], ['Born', '{dob}']],
}

const WHITE = '#ffffff'
const left = { align: 'left' }

/** a small caption with its value under it, as one block (the caption goes when the value is missing) */
const cell = (x, y, w, k, v, c, o = {}) => [
    text(x, y, w, 24, k, { size: o.cap ?? 16, color: c.muted, ...left, shrink: false, needs: fieldIn(v), letterSpacing: o.spacing ?? 0, uppercase: !!o.upper }),
    text(x, y + 24, w, o.h ?? 36, v, { size: o.size ?? 22, weight: 600, color: c.ink, ...left }),
]

/** a caption and its value on one row */
const line = (x, y, w, k, v, c, o = {}) => [
    text(x, y, o.kw ?? 150, o.h ?? 36, k, { size: o.size ?? 19, color: c.muted, ...left, shrink: false, needs: fieldIn(v) }),
    text(x + (o.kw ?? 150) + 6, y, w - (o.kw ?? 150) - 6, o.h ?? 36, v, { size: (o.size ?? 19) + 2, weight: 600, color: c.ink, ...left }),
]

// ---- 1. Executive Band: a coloured header band, a round photo in the middle, the facts in rows
function band(t, c, W, H, land, title, subtitle, rows) {
    const els = []
    const headH = land ? 150 : 220
    els.push(shape(0, 0, W, headH, t.main, { bg2: t.dark, angle: 160 }), shape(0, headH, W, 10, t.accent))

    if (land) {
        els.push(image(36, 28, 96, 96, 'logo'))
        els.push(text(150, 28, W - 182, 62, '{school_name}', { size: 38, weight: 700, color: WHITE, ...left, font: t.head }))
        els.push(text(150, 90, W - 182, 32, title, { size: 19, weight: 600, letterSpacing: 4, color: '#ffffffcc', ...left }))
        els.push(image(46, 182, 220, 262, 'photo', { radius: 18, borderWidth: 6, borderColor: t.accent }))
        els.push(text(296, 174, 520, 52, '{name}', { size: 36, weight: 700, color: t.ink, ...left, font: t.head }))
        els.push(text(296, 228, 520, 34, subtitle, { size: 22, weight: 600, color: t.main, ...left }))
        rows.slice(0, 5).forEach(([k, v], i) => els.push(...line(296, 276 + i * 36, 384, k, v, c, { size: 19, h: 34, kw: 134 })))
        els.push(qr(702, 332, 118))
        els.push(shape(0, H - 66, W, 66, t.dark))
        els.push(text(36, H - 58, 420, 50, 'Valid until: {valid_until}', { size: 19, weight: 500, color: WHITE, ...left }))
        els.push(text(500, H - 58, 320, 50, '{serial}', { size: 19, weight: 500, color: WHITE, align: 'right' }))
    } else {
        els.push(image(224, 26, 92, 92, 'logo'))
        els.push(text(30, 122, 480, 52, '{school_name}', { size: 34, weight: 700, color: WHITE, font: t.head }))
        els.push(text(40, 172, 460, 30, title, { size: 17, weight: 600, letterSpacing: 4, color: '#ffffffcc' }))
        els.push(image(160, 242, 220, 220, 'photo', { radius: 900, borderWidth: 7, borderColor: t.main }))
        els.push(text(30, 474, 480, 48, '{name}', { size: 34, weight: 700, color: t.ink, font: t.head }))
        els.push(text(110, 526, 320, 38, subtitle, { size: 20, weight: 600, color: WHITE, bg: t.main, radius: 900 }))
        rows.slice(0, 5).forEach(([k, v], i) => els.push(...line(76, 576 + i * 36, 416, k, v, c, { size: 20, h: 34, kw: 150 })))
        els.push(shape(0, 772, W, 84, t.soft))
        els.push(text(34, 780, 240, 30, 'Valid until', { size: 15, color: c.muted, ...left, needs: 'valid_until' }))
        els.push(text(34, 810, 240, 30, '{valid_until}', { size: 19, weight: 600, color: t.ink, ...left }))
        els.push(shape(344, 810, 160, 2, c.muted))
        els.push(text(334, 816, 180, 28, 'Principal', { size: 15, color: c.muted }))
    }

    return els
}

// ---- 2. Photo Split: a big coloured half with the photo straddling the line, ID and QR beside it
function split(t, c, W, H, land, title, subtitle, rows) {
    const els = []
    const lines = rows.slice(1)

    if (land) {
        els.push(shape(0, 0, 300, H, t.main, { bg2: t.dark, angle: 160 }), shape(300, 0, 10, H, t.accent), shape(-60, H - 170, 220, 220, '#ffffff14', { radius: 900 }))
        els.push(image(110, 26, 80, 80, 'logo'))
        els.push(image(50, 124, 200, 256, 'photo', { radius: 20, borderWidth: 6, borderColor: WHITE }))
        els.push(text(50, 398, 200, 44, '{id}', { size: 23, weight: 700, color: t.dark, bg: t.accent, radius: 900 }))
        els.push(text(50, 452, 200, 30, 'ID NUMBER', { size: 13, weight: 600, letterSpacing: 4, color: '#ffffffcc' }))
        els.push(text(336, 32, 484, 46, '{school_name}', { size: 31, weight: 700, color: t.main, ...left, font: t.head }))
        els.push(text(336, 80, 484, 26, title, { size: 15, weight: 600, letterSpacing: 4, color: c.muted, ...left }))
        els.push(shape(336, 120, 70, 6, t.accent))
        els.push(text(336, 146, 484, 56, '{name}', { size: 40, weight: 700, color: t.ink, ...left, font: t.head }))
        els.push(text(336, 204, 484, 34, subtitle, { size: 23, weight: 600, color: t.main, ...left }))
        lines.forEach(([k, v], i) => els.push(...line(336, 262 + i * 42, 340, k, v, c, { size: 19, h: 38, kw: 124 })))
        els.push(qr(704, 270, 116))
        els.push(shape(336, H - 62, 484, 2, t.soft))
        els.push(text(336, H - 52, 240, 40, 'Valid until: {valid_until}', { size: 17, color: c.muted, ...left }))
        els.push(text(580, H - 52, 240, 40, '{serial}', { size: 17, color: c.muted, align: 'right' }))
    } else {
        els.push(shape(0, 0, W, 400, t.main, { bg2: t.dark, angle: 160 }), shape(W - 200, -70, 300, 300, '#ffffff14', { radius: 900 }), shape(W - 110, 130, 190, 190, '#ffffff10', { radius: 900 }), shape(0, 400, W, 8, t.accent))
        els.push(image(36, 34, 76, 76, 'logo'))
        els.push(text(126, 30, 384, 52, '{school_name}', { size: 30, weight: 700, color: WHITE, ...left, font: t.head }))
        els.push(text(126, 84, 384, 28, title, { size: 15, weight: 600, letterSpacing: 3, color: t.accent, ...left }))
        els.push(image(36, 150, 236, 296, 'photo', { radius: 22, borderWidth: 6, borderColor: WHITE }))
        els.push(text(296, 160, 208, 24, 'ID NUMBER', { size: 14, weight: 600, letterSpacing: 3, color: t.accent, ...left, shrink: false }))
        els.push(text(296, 186, 208, 50, '{id}', { size: 32, weight: 700, color: WHITE, ...left }))
        els.push(qr(312, 272, 176))
        els.push(text(36, 470, 468, 50, '{name}', { size: 34, weight: 700, color: t.ink, ...left, font: t.head }))
        els.push(text(36, 522, 468, 34, subtitle, { size: 21, weight: 600, color: t.main, ...left }))
        els.push(shape(36, 568, 70, 6, t.accent))
        lines.forEach(([k, v], i) => els.push(...line(36, 590 + i * 44, 468, k, v, c, { size: 19, h: 38, kw: 150 })))
        els.push(shape(0, 792, W, 64, t.main, { bg2: t.dark, angle: 90 }))
        els.push(text(36, 804, 270, 40, 'Valid until: {valid_until}', { size: 17, weight: 500, color: WHITE, ...left }))
        els.push(text(310, 804, 194, 40, '{serial}', { size: 17, color: '#ffffffcc', align: 'right' }))
    }

    return els
}

// ---- 3. Diagonal Edge: a slanted colour sheet across the top, a ring photo and a grid of facts
function diagonal(t, c, W, H, land, title, subtitle, rows) {
    const els = []
    const lines = rows.slice(1)

    if (land) {
        els.push(shape(-150, -140, 500, 820, t.accent, { rotate: 10 }), shape(-170, -140, 500, 820, t.main, { bg2: t.dark, angle: 160, rotate: 10 }))
        els.push(image(100, 30, 90, 90, 'logo'))
        els.push(image(80, 150, 200, 200, 'photo', { radius: 900, borderWidth: 8, borderColor: WHITE }))
        els.push(text(70, 376, 220, 44, '{id}', { size: 23, weight: 700, color: t.dark, bg: WHITE, radius: 900 }))
        els.push(text(70, 428, 220, 26, 'ID NUMBER', { size: 13, weight: 600, letterSpacing: 4, color: '#ffffffcc' }))
        els.push(text(400, 32, 420, 48, '{school_name}', { size: 30, weight: 700, color: t.main, ...left, font: t.head }))
        els.push(text(400, 82, 420, 26, title, { size: 15, weight: 600, letterSpacing: 4, color: c.muted, ...left }))
        els.push(text(400, 140, 420, 58, '{name}', { size: 40, weight: 700, color: t.ink, ...left, font: t.head }))
        els.push(text(400, 200, 420, 34, subtitle, { size: 22, weight: 600, color: t.main, ...left }))
        lines.forEach(([k, v], i) => els.push(...cell(400 + (i % 2) * 220, 262 + Math.floor(i / 2) * 84, 200, k, v, c)))
        els.push(shape(400, 442, 420, 2, t.soft))
        els.push(text(400, 454, 220, 34, 'Valid until {valid_until}', { size: 17, color: c.muted, ...left }))
        els.push(text(620, 454, 200, 34, '{serial}', { size: 17, color: c.muted, align: 'right' }))
    } else {
        els.push(shape(-100, -170, 760, 430, t.accent, { rotate: -10 }), shape(-100, -190, 760, 430, t.main, { bg2: t.dark, angle: 160, rotate: -10 }))
        els.push(text(34, 34, 390, 56, '{school_name}', { size: 30, weight: 700, color: WHITE, ...left, font: t.head }))
        els.push(text(34, 92, 390, 26, title, { size: 15, weight: 600, letterSpacing: 4, color: '#ffffffcc', ...left }))
        els.push(image(434, 26, 76, 76, 'logo'))
        els.push(image(155, 170, 230, 230, 'photo', { radius: 900, borderWidth: 8, borderColor: WHITE }))
        els.push(text(30, 424, 480, 52, '{name}', { size: 35, weight: 700, color: t.ink, font: t.head }))
        els.push(text(110, 480, 320, 38, subtitle, { size: 20, weight: 600, color: WHITE, bg: t.main, radius: 900 }))
        els.push(...cell(40, 548, 210, 'ID NO', '{id}', c))
        lines.forEach(([k, v], i) => { const n = i + 1; els.push(...cell(40 + (n % 2) * 250, 548 + Math.floor(n / 2) * 78, 210, k, v, c)) })
        els.push(...cell(290, 704, 210, 'Valid until', '{valid_until}', c))
        els.push(shape(0, 800, W, 56, t.dark))
        els.push(text(30, 808, W - 60, 40, '{serial}', { size: 18, weight: 500, letterSpacing: 2, color: WHITE }))
    }

    return els
}

// ---- 4. Clean Line: white, thin rules, a square photo and the name set large beside it
function minimal(t, c, W, H, land, title, subtitle, rows) {
    const els = []
    const lines = rows.slice(1)
    els.push(shape(0, H - 12, W, 12, t.accent), shape(0, 0, 14, H - 12, t.main))

    if (land) {
        els.push(image(44, 28, 64, 64, 'logo'))
        els.push(text(124, 28, 520, 36, '{school_name}', { size: 26, weight: 700, color: t.ink, ...left, font: t.head }))
        els.push(text(124, 66, 520, 24, title, { size: 14, weight: 600, letterSpacing: 4, color: c.muted, ...left }))
        els.push(shape(44, 108, 772, 2, t.soft))
        els.push(image(44, 134, 200, 252, 'photo', { radius: 10 }))
        els.push(text(272, 134, 300, 22, 'NAME', { size: 13, weight: 600, letterSpacing: 4, color: c.muted, ...left, shrink: false }))
        els.push(text(272, 158, 300, 92, '{name}', { size: 32, weight: 700, color: t.ink, ...left, font: t.head, wrap: true, valign: 'top', lineHeight: 1.15 }))
        els.push(text(272, 262, 300, 22, 'DESIGNATION', { size: 13, weight: 600, letterSpacing: 4, color: c.muted, ...left, shrink: false }))
        els.push(text(272, 286, 300, 38, subtitle, { size: 22, weight: 600, color: t.main, ...left }))
        els.push(text(272, 338, 300, 22, 'ID NO', { size: 13, weight: 600, letterSpacing: 4, color: c.muted, ...left, shrink: false }))
        els.push(text(272, 362, 300, 38, '{id}', { size: 24, weight: 700, color: t.ink, ...left }))
        els.push(qr(690, 130, 126))
        els.push(...cell(610, 276, 206, 'Valid until', '{valid_until}', c, { size: 20 }))
        els.push(shape(44, 416, 772, 2, t.soft))
        lines.forEach(([k, v], i) => els.push(...cell(44 + i * 196, 428, 186, k, v, c, { size: 20, cap: 15, h: 34 })))
    } else {
        els.push(image(44, 40, 64, 64, 'logo'))
        els.push(text(122, 40, 382, 38, '{school_name}', { size: 25, weight: 700, color: t.ink, ...left, font: t.head }))
        els.push(text(122, 80, 382, 24, title, { size: 14, weight: 600, letterSpacing: 3, color: c.muted, ...left }))
        els.push(shape(44, 128, 452, 2, t.soft))
        els.push(image(44, 154, 200, 262, 'photo', { radius: 10 }))
        els.push(text(268, 154, 228, 22, 'NAME', { size: 13, weight: 600, letterSpacing: 4, color: c.muted, ...left, shrink: false }))
        els.push(text(268, 178, 228, 100, '{name}', { size: 28, weight: 700, color: t.ink, ...left, font: t.head, wrap: true, valign: 'top', lineHeight: 1.15 }))
        els.push(text(268, 290, 228, 22, 'DESIGNATION', { size: 13, weight: 600, letterSpacing: 4, color: c.muted, ...left, shrink: false }))
        els.push(text(268, 314, 228, 38, subtitle, { size: 20, weight: 600, color: t.main, ...left }))
        els.push(text(268, 366, 228, 22, 'ID NO', { size: 13, weight: 600, letterSpacing: 4, color: c.muted, ...left, shrink: false }))
        els.push(text(268, 390, 228, 36, '{id}', { size: 24, weight: 700, color: t.ink, ...left }))
        lines.forEach(([k, v], i) => {
            els.push(shape(44, 446 + i * 52, 452, 1, t.soft))
            els.push(...line(44, 456 + i * 52, 452, k, v, c, { size: 19, h: 34, kw: 150 }))
        })
        els.push(shape(44, 654, 452, 1, t.soft))
        els.push(qr(40, 676, 124))
        els.push(...cell(184, 694, 150, 'Valid until', '{valid_until}', c, { size: 19 }))
        els.push(shape(356, 764, 140, 2, c.muted))
        els.push(text(346, 770, 160, 26, 'Principal', { size: 15, color: c.muted }))
    }

    return els
}

// ---- 5. Midnight Premium: a dark card with a fine border and an oval portrait
function dark(t, c, W, H, land, title, subtitle, rows) {
    const els = []
    els.push(shape(14, 14, W - 28, H - 28, '', { borderWidth: 2, borderColor: t.accent, radius: 24 }))

    if (land) {
        els.push(image(44, 34, 80, 80, 'logo'))
        els.push(text(140, 36, 560, 46, '{school_name}', { size: 32, weight: 700, color: t.accent, ...left, font: t.head }))
        els.push(text(140, 86, 560, 26, title, { size: 15, weight: 600, letterSpacing: 5, color: c.muted, ...left }))
        els.push(shape(44, 128, 768, 2, t.accent))
        els.push(image(60, 156, 200, 262, 'photo', { radius: 900, borderWidth: 5, borderColor: t.accent }))
        els.push(text(290, 164, 380, 56, '{name}', { size: 36, weight: 700, color: t.ink, ...left, font: t.head }))
        els.push(text(290, 222, 380, 32, subtitle, { size: 21, weight: 600, letterSpacing: 2, color: t.accent, ...left }))
        const all = [['ID', '{id}'], ...rows.slice(1)]
        all.forEach(([k, v], i) => els.push(text(290 + (i % 2) * 250, 296 + Math.floor(i / 2) * 44, 240, 38, `${k}: ${v}`, { size: 19, color: t.ink, ...left })))
        els.push(qr(690, 160, 122))
        els.push(shape(44, 458, 768, 1, t.accent))
        els.push(text(44, 468, 380, 40, 'Valid until: {valid_until}', { size: 17, color: c.muted, ...left }))
        els.push(text(436, 468, 376, 40, '{serial}', { size: 17, color: c.muted, align: 'right' }))
    } else {
        els.push(image(224, 40, 92, 92, 'logo'))
        els.push(text(30, 142, 480, 48, '{school_name}', { size: 32, weight: 700, color: t.accent, font: t.head }))
        els.push(shape(190, 200, 160, 2, t.accent))
        els.push(text(40, 212, 460, 26, title, { size: 15, weight: 600, letterSpacing: 6, color: c.muted }))
        els.push(image(150, 260, 240, 300, 'photo', { radius: 900, borderWidth: 5, borderColor: t.accent }))
        els.push(text(30, 580, 480, 50, '{name}', { size: 32, weight: 700, color: t.ink, font: t.head }))
        els.push(text(30, 632, 480, 30, subtitle, { size: 20, weight: 600, letterSpacing: 2, color: t.accent }))
        const all = [['ID', '{id}'], ...rows.slice(1)]
        all.forEach(([k, v], i) => els.push(text(50 + (i % 2) * 230, 684 + Math.floor(i / 2) * 40, 220, 36, `${k}: ${v}`, { size: 18, color: t.ink, ...left })))
        els.push(text(50, 786, 440, 34, 'Valid until {valid_until}', { size: 16, color: c.muted }))
    }

    return els
}

const FRONTS = { band, split, diagonal, minimal, dark }

/** the back is the same facts for every design, dressed to match: only the decoration differs */
function backOf(t, c, W, H, land) {
    const els = []
    const note = 'This card is the property of the school and cannot be transferred.'
    const ink = t.ink
    const onDark = t.style === 'dark'

    if (t.style === 'band') els.push(shape(0, 0, W, 16, t.main, { bg2: t.accent, angle: 90 }), shape(0, H - 66, W, 66, t.dark))
    if (t.style === 'split') els.push(shape(0, H - 66, W, 66, t.main, { bg2: t.dark, angle: 90 }), shape(0, H - 74, W, 8, t.accent), shape(0, land ? 250 : 320, W, land ? 200 : 270, t.soft))
    if (t.style === 'diagonal') els.push(shape(-80, H - 120, W + 200, 160, t.main, { bg2: t.dark, angle: 160, rotate: land ? -2 : -4 }), shape(W - 150, -80, 260, 160, t.main, { rotate: 25, opacity: 0.9 }))
    if (t.style === 'minimal') els.push(shape(0, H - 12, W, 12, t.accent), shape(0, 0, 14, H - 12, t.main))
    if (onDark) els.push(shape(14, 14, W - 28, H - 28, '', { borderWidth: 2, borderColor: t.accent, radius: 24 }))

    const head = onDark ? t.accent : t.main
    els.push(text(40, 40, W - 80, 36, 'If found, please return to', { size: 19, color: c.muted }))
    els.push(text(36, 80, W - 72, 48, '{school_name}', { size: 30, weight: 700, color: head, font: t.head }))
    els.push(text(50, 132, W - 100, land ? 62 : 96, '{school_address}', { size: 20, color: ink }))

    if (land) {
        els.push(text(50, 198, W - 100, 32, 'Phone: {school_phone}', { size: 20, weight: 600, color: ink }))
        els.push(qr(60, 258, 180))
        els.push(text(268, 266, 550, 36, '{name}', { size: 25, weight: 600, color: ink, ...left }))
        els.push(text(268, 306, 550, 32, 'ID: {id}', { size: 20, color: ink, ...left }))
        els.push(text(268, 338, 550, 32, 'Card: {serial}', { size: 18, color: c.muted, ...left }))
        els.push(text(268, 378, 540, 60, note, { size: 17, color: c.muted, ...left, shrink: false }))
    } else {
        els.push(text(50, 236, W - 100, 32, 'Phone: {school_phone}', { size: 20, weight: 600, color: ink }))
        els.push(text(50, 270, W - 100, 32, '{school_email}', { size: 18, color: ink }))
        els.push(qr(160, 336, 220))
        els.push(text(40, 576, W - 80, 36, 'ID: {id}', { size: 23, weight: 600, color: ink }))
        els.push(text(40, 612, W - 80, 30, 'Card: {serial}', { size: 18, color: c.muted }))
        els.push(text(70, 662, W - 140, 90, note, { size: 18, color: c.muted, shrink: false }))
    }

    const footInk = t.style === 'band' || t.style === 'split' || t.style === 'diagonal' ? WHITE : c.muted
    els.push(text(30, H - 58, W - 60, 50, '{school_motto}', { size: 19, italic: true, color: footInk }))

    return els
}

export function preset(themeKey, type, orientation = 'portrait') {
    const t = THEMES.find((x) => x.key === themeKey) || THEMES[0]
    const land = orientation === 'landscape'
    const W = land ? 856 : 540
    const H = land ? 540 : 856
    const c = { ink: t.ink, muted: t.muted || '#64748b' }
    const title = `${TYPES[type].toUpperCase()} ID CARD`
    const subtitle = type === 'student' ? '{class_section}' : '{designation}'
    const rows = [['ID No', '{id}'], ...LINES[type]]
    const bg = () => ({ color: t.paper, color2: t.style === 'dark' ? t.dark : '', angle: 180, image: '', imageOpacity: 1 })

    return {
        orientation, radius: 30, borderWidth: t.style === 'dark' ? 0 : 2, borderColor: '#cbd5e1',
        front: { bg: bg(), elements: FRONTS[t.style](t, c, W, H, land, title, subtitle, rows) },
        back: { enabled: true, bg: bg(), elements: backOf(t, c, W, H, land) },
    }
}

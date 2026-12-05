// Certificates are drawn with the same elements as ID cards, on an A4 sheet: four units are one millimetre
// (1188 × 840 lying down, 840 × 1188 upright).
import { FONTS, fill, image, shape, text, qr } from '@/idcards/core'

export { FONTS }

export const THEMES = [
    { key: 'gold', name: 'Classic Gold', style: 'frame', paper: '#fffdf6', main: '#8a6a14', accent: '#d4af37', ink: '#2b2210', soft: '#6b5d3a', head: 'playfair', body: 'merriweather' },
    { key: 'violet', name: 'Royal Violet', style: 'corners', paper: '#ffffff', main: '#50308a', accent: '#f5b301', ink: '#1c1033', soft: '#5b5470', head: 'playfair', body: 'figtree' },
    { key: 'ocean', name: 'Ocean Blue', style: 'bands', paper: '#fbfdff', main: '#0b3c5d', accent: '#1479a8', ink: '#0b2536', soft: '#4a6274', head: 'montserrat', body: 'figtree' },
    { key: 'emerald', name: 'Emerald', style: 'side', paper: '#fbfefc', main: '#064e3b', accent: '#fbbf24', ink: '#052e22', soft: '#3f6355', head: 'playfair', body: 'merriweather' },
    { key: 'maroon', name: 'Formal Maroon', style: 'frame', paper: '#ffffff', main: '#7f1d1d', accent: '#b45309', ink: '#2a0a0a', soft: '#6b4a4a', head: 'merriweather', body: 'merriweather' },
    { key: 'minimal', name: 'Clean Minimal', style: 'line', paper: '#ffffff', main: '#111827', accent: '#ef4444', ink: '#111827', soft: '#6b7280', head: 'montserrat', body: 'figtree' },
]

export function preset(themeKey, orientation = 'landscape') {
    const t = THEMES.find((x) => x.key === themeKey) || THEMES[0]
    const tall = orientation === 'portrait'
    const W = tall ? 840 : 1188
    const H = tall ? 1188 : 840
    const els = []
    const mid = (w) => Math.round((W - w) / 2)

    if (t.style === 'frame') els.push(shape(22, 22, W - 44, H - 44, '', { borderWidth: 12, borderColor: t.main }), shape(44, 44, W - 88, H - 88, '', { borderWidth: 3, borderColor: t.accent }),
        ...[[34, 34], [W - 70, 34], [34, H - 70], [W - 70, H - 70]].map(([x, y]) => shape(x, y, 36, 36, t.accent, { rotate: 45 })))
    if (t.style === 'corners') els.push(shape(-170, -170, 360, 360, t.main, { radius: 900 }), shape(-190, -190, 360, 360, t.accent, { radius: 900, opacity: 0.35 }),
        shape(W - 190, H - 190, 360, 360, t.main, { radius: 900 }), shape(W - 170, H - 170, 360, 360, t.accent, { radius: 900, opacity: 0.35 }),
        shape(30, 30, W - 60, H - 60, '', { borderWidth: 3, borderColor: t.accent }))
    if (t.style === 'bands') els.push(shape(0, 0, W, 26, t.main, { bg2: t.accent, angle: 90 }), shape(0, H - 26, W, 26, t.accent, { bg2: t.main, angle: 90 }),
        shape(34, 54, W - 68, H - 108, '', { borderWidth: 2, borderColor: t.accent }))
    if (t.style === 'side') els.push(shape(0, 0, 40, H, t.main), shape(40, 0, 10, H, t.accent), shape(74, 30, W - 104, H - 60, '', { borderWidth: 2, borderColor: t.main }))
    if (t.style === 'line') els.push(shape(40, 40, W - 80, H - 80, '', { borderWidth: 2, borderColor: t.main }), shape(mid(120), 40, 120, 8, t.accent))

    const top = tall ? 100 : 66
    els.push(image(mid(100), top, 100, 100, 'logo'))
    els.push(text(90, top + 106, W - 180, 56, '{school_name}', { size: tall ? 38 : 44, weight: 700, color: t.main, font: t.head }))
    els.push(text(120, top + 162, W - 240, 28, '{school_address}', { size: 18, color: t.soft, font: t.body }))
    const titleAt = top + (tall ? 240 : 208)
    els.push(text(90, titleAt, W - 180, 72, '{certificate_title}', { size: 50, weight: 700, color: t.ink, font: t.head, uppercase: true, letterSpacing: 3 }))
    els.push(shape(mid(220), titleAt + 78, 220, 4, t.accent))
    const metaAt = titleAt + 100
    els.push(text(110, metaAt, 340, 30, 'No: {number}', { size: 18, weight: 600, color: t.soft, align: 'left', font: t.body }))
    els.push(text(W - 450, metaAt, 340, 30, 'Date: {issue_date}', { size: 18, weight: 600, color: t.soft, align: 'right', font: t.body }))
    els.push(text(110, metaAt + 46, W - 220, tall ? 320 : 190, '{body}', { size: tall ? 28 : 26, color: t.ink, font: t.body, wrap: true, lineHeight: 1.75 }))

    // signatures, seal and the code that proves the sheet is genuine
    const line = H - (tall ? 170 : 140)
    const sig = (x, label) => els.push(shape(x, line, 220, 2, t.soft), text(x, line + 6, 220, 30, label, { size: 17, color: t.soft, font: t.body }))
    sig(tall ? 90 : 120, 'Class Teacher')
    sig(W - (tall ? 310 : 340), 'Principal')
    const seal = tall ? line - 190 : line - 62
    els.push(shape(mid(116), seal, 116, 116, '', { radius: 900, borderWidth: 4, borderColor: t.accent }), shape(mid(96), seal + 10, 96, 96, '', { radius: 900, borderWidth: 1, borderColor: t.accent }))
    els.push(text(mid(84), seal + 36, 84, 44, 'OFFICIAL\nSEAL', { size: 14, weight: 700, color: t.accent, font: t.body, letterSpacing: 1 }))
    els.push(qr(W - 190, tall ? 80 : 74, 88))
    els.push(text(W - 210, tall ? 172 : 166, 128, 22, 'Scan to verify', { size: 13, color: t.soft, font: t.body }))

    return {
        paper: 'a4', orientation: tall ? 'portrait' : 'landscape', radius: 0, borderWidth: 0, borderColor: '#cbd5e1',
        front: { bg: { color: t.paper, color2: '', angle: 180, image: '', imageOpacity: 1 }, elements: els },
        back: { enabled: false, bg: { color: '#ffffff', color2: '', angle: 180, image: '', imageOpacity: 1 }, elements: [] },
    }
}

const SHARED = [['name', 'Name'], ['father', "Father's name"], ['mother', "Mother's name"], ['dob', 'Date of birth'], ['gender', 'Gender'], ['address', 'Address'], ['id', 'ID number']]
const OWN = {
    student: [['class_section', 'Class and section'], ['class', 'Class'], ['section', 'Section'], ['roll', 'Roll'], ['session', 'Session'], ['group', 'Group'], ['blood_group', 'Blood group']],
    teacher: [['designation', 'Designation'], ['department', 'Subject / department'], ['joining_date', 'Joining date'], ['leaving_date', 'Leaving date'], ['blood_group', 'Blood group']],
    staff: [['designation', 'Designation'], ['joining_date', 'Joining date'], ['leaving_date', 'Leaving date'], ['blood_group', 'Blood group']],
    other: [['detail', 'Detail']],
}
const WORDS = [['son_daughter', 'son / daughter'], ['he_she', 'he / she'], ['He_She', 'He / She'], ['his_her', 'his / her'], ['His_Her', 'His / Her'], ['him_her', 'him / her']]
const SHEET = [['certificate_title', 'Certificate title'], ['body', 'Certificate wording'], ['number', 'Certificate number'], ['issue_date', 'Issue date'], ['note', 'Note / reason']]
const SCHOOL = [['school_name', 'School name'], ['school_motto', 'School motto'], ['school_address', 'School address'], ['school_phone', 'School phone'], ['school_email', 'School email']]

export const fieldGroups = (audience) => [
    { label: 'Person', fields: audience === 'other' ? [['name', 'Name'], ...OWN.other] : [...SHARED, ...OWN[audience]] },
    { label: 'Certificate', fields: SHEET },
    { label: 'School', fields: SCHOOL },
]

/** the words that can be put into the wording of a type */
export const wordingFields = (audience) => [...fieldGroups(audience)[0].fields, ...(audience === 'other' ? [] : WORDS), ['note', 'Note / reason'], ['school_name', 'School name'], ['issue_date', 'Issue date']]

export const BLANK = '__________'
export const fillWords = (words, data) => String(words ?? '').replace(/\{([A-Za-z_]{1,30})\}/g, (m, k) => (data[k] ? String(data[k]) : BLANK))

/** made-up details, for designing before anyone is chosen */
export const sample = (type, school) => {
    const data = {
        name: type.audience === 'student' ? 'Nusrat Jahan Mim' : type.audience === 'teacher' ? 'Md. Rafiqul Islam' : 'Abdul Karim',
        father: 'Karim Uddin', mother: 'Salma Begum', dob: '02 Apr 2012', gender: 'Female', address: 'Station Road, Dhaka', id: '26100042',
        class: 'Class 8', section: 'A', class_section: 'Class 8 A', roll: '12', session: String(new Date().getFullYear()), group: 'Science', blood_group: 'B+',
        designation: type.audience === 'teacher' ? 'Assistant Teacher' : 'Office Assistant', department: 'Mathematics', joining_date: '15 Jan 2019', leaving_date: '31 Dec 2025', detail: 'Guest speaker',
        son_daughter: 'daughter', he_she: 'she', He_She: 'She', his_her: 'her', His_Her: 'Her', him_her: 'her',
        note: 'outstanding results in the annual examination', number: 'XXX-2026-00001', serial: 'XXX-2026-00001', issue_date: '01 Jan 2026', certificate_title: type.title, type_name: type.name, photo: '',
        ...school,
    }
    data.body = fillWords(type.body, data)
    return data
}

export { fill }

// A4 sheets of the public website, drawn in the browser: the same sheet is downloaded as a PDF or printed, so the
// server has nothing to do. Loaded only when a visitor presses one of the buttons.
import { wrap } from '@/lib/routinePdf'

const SHORT = 1240, LONG = 1754, M = 70, HEAD = 255
const FONT = 'Arial, "Noto Sans Bengali", "Nirmala UI", sans-serif'
export const NAVY = '#12306b'

const picture = (src) => new Promise((done) => {
    if (!src) return done(null)
    const img = new Image()
    img.onload = () => done(img)
    img.onerror = () => done(null)
    img.src = src
})

/** what every sheet needs before drawing */
async function prepare(school) {
    const [logo] = await Promise.all([picture(school.logo && `/storage/${school.logo}`), document.fonts?.load('400 20px "Noto Sans Bengali"').catch(() => null)])
    return { school, logo }
}

/** an empty page with the school's name and the title on it */
function blank({ school, logo }, title, sub, landscape) {
    const [W, H] = landscape ? [LONG, SHORT] : [SHORT, LONG]
    const canvas = document.createElement('canvas')
    canvas.width = W
    canvas.height = H
    const g = canvas.getContext('2d')
    const font = (size, bold) => { g.font = `${bold ? 700 : 400} ${size}px ${FONT}` }
    const text = (value, x, y, size, { bold = false, color = '#111827', align = 'center', max = W - 2 * M } = {}) => {
        font(size, bold)
        g.textAlign = align
        g.fillStyle = color
        g.fillText(String(value), x, y, max)
    }
    const box = (color, x, y, w, h) => {
        g.fillStyle = color
        g.fillRect(x, y, w, h)
    }
    /** the words of a text on as many lines as the width needs */
    const fold = (value, size, bold, width) => {
        font(size, bold)
        const out = []
        for (const word of String(value ?? '').split(/\s+/)) {
            const next = out.length ? `${out.at(-1)} ${word}` : word
            if (out.length && g.measureText(next).width > width) out.push(word)
            else out[Math.max(0, out.length - 1)] = next
        }
        return out
    }
    /** the same, smaller when it would need too many lines */
    const fit = (value, size, bold, width, most) => {
        for (; ; size -= 2) {
            const rows = fold(value, size, bold, width)
            if (size <= 14 || (rows.length <= most && rows.every((l) => g.measureText(l).width <= width))) return { size, rows: rows.slice(0, most) }
        }
    }

    box('#fff', 0, 0, W, H)
    if (logo) {
        const s = 120 / Math.max(logo.width, logo.height)
        g.drawImage(logo, M, 50, logo.width * s, logo.height * s)
    }
    const max = W - 2 * (M + 140)
    text(school.name, W / 2, 95, 46, { bold: true, color: NAVY, max })
    if (school.address) text(school.address, W / 2, 135, 24, { color: '#4b5563', max })
    text(title, W / 2, 180, 28, { bold: true, max })
    if (sub) text(sub, W / 2, 222, 28, { bold: true, color: NAVY, max })
    g.lineWidth = 1.5
    g.strokeStyle = '#94a3b8'

    return { canvas, g, W, H, text, box, fold, fit }
}

/**
 * A list as a table over as many pages as it needs.
 * columns: [{ title, width (a share), bold, center }]; rows: [[cell, …]], or { group: 'Class 6' } for a line across the table.
 * A cell is a text, or a list of texts of which the first is the main one.
 */
export async function tableSheet({ school, title, sub, columns, rows, landscape = false }) {
    const ready = await prepare(school)
    const LINE = 30, PAD = 14, HEADER = 50
    const pages = []
    let p, y, top
    const open = () => {
        p = blank(ready, title, sub, landscape)
        pages.push(p)
        y = HEAD
        p.box(NAVY, M, y, p.W - 2 * M, HEADER)
        columns.forEach((c, i) => p.text(c.title, c.center ? xs[i] + ws[i] / 2 : xs[i] + 12, y + 33, 22, { bold: true, color: '#fff', align: c.center ? 'center' : 'left', max: ws[i] - 20 }))
        y += HEADER
        top = y
    }
    const width = (landscape ? LONG : SHORT) - 2 * M
    const share = columns.reduce((a, c) => a + c.width, 0)
    const ws = columns.map((c) => (c.width / share) * width)
    const xs = ws.map((_, i) => M + ws.slice(0, i).reduce((a, b) => a + b, 0))
    open()
    const bottom = p.H - 80

    rows.forEach((row, n) => {
        if (row.group !== undefined) {
            // never the last line of a page
            if (y + 44 + LINE + 2 * PAD > bottom) open()
            p.box('#e8eefb', M, y, width, 44)
            p.g.strokeRect(M, y, width, 44)
            p.text(row.group, M + 12, y + 30, 23, { bold: true, color: NAVY, align: 'left' })
            y += 44
            return
        }
        const cells = row.map((cell, i) => [cell].flat().filter((v) => v !== null && v !== undefined && v !== '').flatMap((part, k) => {
            const bold = !!columns[i].bold && k === 0
            const size = k === 0 ? 22 : 20
            return p.fold(part, size, bold, ws[i] - 24).map((value) => ({ value, size, bold, color: k === 0 ? '#111827' : '#4b5563' }))
        }))
        let left = Math.max(1, ...cells.map((c) => c.length))
        let from = 0
        const room = () => Math.floor((bottom - y - 2 * PAD) / LINE)
        if (left > room() && y > top) open()
        // a row longer than a page goes on on the next one
        while (left > 0) {
            const take = Math.max(1, Math.min(left, room()))
            const h = take * LINE + 2 * PAD
            cells.forEach((lines, i) => {
                p.g.strokeRect(xs[i], y, ws[i], h)
                lines.slice(from, from + take).forEach((l, k) => p.text(l.value, columns[i].center ? xs[i] + ws[i] / 2 : xs[i] + 12, y + PAD + k * LINE + 23, l.size, { bold: l.bold, color: l.color, align: columns[i].center ? 'center' : 'left', max: ws[i] - 20 }))
            })
            y += h
            left -= take
            from += take
            if (left > 0) open()
        }
    })
    if (pages.length > 1) pages.forEach((page, i) => page.text(`${i + 1} / ${pages.length}`, page.W / 2, page.H - 35, 20, { color: '#6b7280' }))

    return finish(pages)
}

/** a class's week: days down, periods across */
export async function scheduleSheet({ school, title, routine, t, num }) {
    const p = blank(await prepare(school), title, [routine.name, routine.shift_name, routine.medium_name].filter(Boolean).join(' · '), true)
    const { g, W, H, text, box, fit } = p
    const top = HEAD, head = 90, dayWidth = 190
    const breaks = routine.periods.filter((x) => x.is_break).length
    const unit = (W - 2 * M - dayWidth) / (routine.periods.length - breaks * 0.35)      // a break is narrower than a lesson
    const row = Math.min(170, (H - 60 - top - head) / routine.days.length)

    box(NAVY, M, top, W - 2 * M, head)
    text(t('Day'), M + dayWidth / 2, top + 54, 24, { bold: true, color: '#fff' })
    routine.days.forEach((d, i) => {
        g.strokeRect(M, top + head + i * row, dayWidth, row)
        text(t(d.name), M + dayWidth / 2, top + head + i * row + row / 2 + 8, 24, { bold: true, max: dayWidth - 16 })
    })

    let x = M + dayWidth
    routine.periods.forEach((period) => {
        const w = period.is_break ? unit * 0.65 : unit, middle = x + w / 2, max = w - 14
        text(t(period.name), middle, top + 32, 23, { bold: true, color: '#fff', max })
        period.time.split(' – ').forEach((time, i) => text(num(time) + (i ? '' : ' –'), middle, top + 56 + i * 22, 18, { color: '#dbe5fb', max }))
        if (period.is_break) box('#fef7e0', x, top + head, w, row * routine.days.length)
        routine.days.forEach((d, i) => {
            const y = top + head + i * row
            g.strokeRect(x, y, w, row)
            const lesson = routine.cells[`${d.id}-${period.id}`]
            if (period.is_break || !lesson) return text(period.is_break ? t('Break') : '—', middle, y + row / 2 + 7, 20, { color: period.is_break ? '#92400e' : '#94a3b8', max })
            const subject = fit(lesson.subject ?? '—', 23, true, max, 3)
            const teacher = lesson.teacher ? fit(lesson.teacher, 18, false, max, 2) : { size: 0, rows: [] }
            let at = y + (row - subject.rows.length * (subject.size + 4) - teacher.rows.length * (teacher.size + 4)) / 2
            subject.rows.forEach((l) => { at += subject.size + 4; text(l, middle, at - 6, subject.size, { bold: true, max }) })
            teacher.rows.forEach((l) => { at += teacher.size + 4; text(l, middle, at - 6, teacher.size, { color: '#4b5563', max }) })
        })
        x += w
    })

    return finish([p])
}

/** a month: days = [null | { day, closed, events: [title] }], starting with the first weekday of `weekdays` */
export async function monthSheet({ school, title, sub, weekdays, days, closed }) {
    const p = blank(await prepare(school), title, sub, true)
    const { g, W, H, text, box, fit } = p
    const w = (W - 2 * M) / 7, head = 46, weeks = Math.ceil(days.length / 7)
    const h = Math.min(170, (H - 95 - HEAD - head) / weeks)
    box(NAVY, M, HEAD, W - 2 * M, head)
    weekdays.forEach((name, i) => text(name, M + i * w + w / 2, HEAD + 31, 22, { bold: true, color: '#fff', max: w - 12 }))

    for (let i = 0; i < weeks * 7; i++) {
        const d = days[i], x = M + (i % 7) * w, y = HEAD + head + Math.floor(i / 7) * h
        if (d?.closed) box('#fdecec', x, y, w, h)
        g.strokeRect(x, y, w, h)
        if (!d) continue
        text(d.day, x + 12, y + 30, 24, { bold: true, align: 'left', color: d.closed ? '#b91c1c' : '#111827' })
        // as many events as there is room for; the rest are counted (the list on the next page has them all)
        const most = Math.floor((h - 44) / 24)
        let used = 0
        d.events.forEach((name, n) => {
            if (used >= most) return
            const more = d.events.length - n
            if (used === most - 1 && more > 1) {
                text(`+${more}`, x + 12, y + 56 + used * 24, 17, { align: 'left', color: '#4b5563' })
                used++
                return
            }
            fit(name, 18, false, w - 24, Math.min(2, most - used)).rows.forEach((l) => text(l, x + 12, y + 56 + used++ * 24, 18, { align: 'left', max: w - 24 }))
        })
    }
    const y = HEAD + head + weeks * h + 18
    box('#fdecec', M, y, 24, 20)
    g.strokeRect(M, y, 24, 20)
    text(closed, M + 36, y + 17, 19, { align: 'left', color: '#4b5563' })

    return finish([p])
}

const finish = (pages) => ({ width: pages[0].W, height: pages[0].H, images: pages.map((p) => p.canvas.toDataURL('image/jpeg', 0.92)) })

/** several sheets of the same shape as one */
export const join = (...sheets) => ({ ...sheets[0], images: sheets.flatMap((s) => s.images) })

export function download(sheet, name) {
    const bytes = sheet.images.map((image) => Uint8Array.from(atob(image.split(',')[1]), (c) => c.charCodeAt(0)))
    const url = URL.createObjectURL(wrap(bytes, sheet.width, sheet.height))
    const a = document.createElement('a')
    a.href = url
    a.download = `${name}.pdf`.replace(/[\s—\\/:*?"<>|]+/g, '-')
    document.body.append(a)
    a.click()
    a.remove()
    setTimeout(() => URL.revokeObjectURL(url), 60000)
}

/** only the sheet is printed, not the website around it */
export async function print(sheet, name) {
    document.getElementById('paper-print')?.remove()
    const frame = document.createElement('iframe')
    frame.id = 'paper-print'
    frame.title = name
    frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0'
    document.body.append(frame)
    const doc = frame.contentDocument
    const style = doc.createElement('style')
    style.textContent = `@page{size:A4 ${sheet.width > sheet.height ? 'landscape' : 'portrait'};margin:0}html,body{margin:0}img{display:block;width:100%;max-height:100vh;object-fit:contain;break-inside:avoid}img+img{break-before:page}`
    doc.head.append(style)
    await Promise.all(sheet.images.map((src) => {
        const img = doc.createElement('img')
        img.src = src
        doc.body.append(img)
        return img.decode()
    }))
    frame.contentWindow.focus()
    frame.contentWindow.print()
}

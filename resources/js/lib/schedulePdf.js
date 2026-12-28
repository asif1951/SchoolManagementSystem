// A class's weekly routine as one A4 landscape sheet, drawn in the browser. The same sheet is downloaded as a PDF or
// printed, so the server has nothing to do. Loaded only when a visitor presses one of the buttons.
import { wrap } from '@/lib/routinePdf'

const W = 1754, H = 1240, M = 70
const FONT = 'Arial, "Noto Sans Bengali", "Nirmala UI", sans-serif'
const NAVY = '#12306b'

const picture = (src) => new Promise((done) => {
    if (!src) return done(null)
    const img = new Image()
    img.onload = () => done(img)
    img.onerror = () => done(null)
    img.src = src
})

async function sheet(routine, year, school, t, num) {
    const [logo] = await Promise.all([picture(school.logo && `/storage/${school.logo}`), document.fonts?.load('400 20px "Noto Sans Bengali"').catch(() => null)])
    const canvas = document.createElement('canvas')
    canvas.width = W
    canvas.height = H
    const g = canvas.getContext('2d')
    const font = (size, bold) => { g.font = `${bold ? 700 : 400} ${size}px ${FONT}` }
    const text = (value, x, y, size, { bold = false, color = '#111827', max = W - 2 * M } = {}) => {
        font(size, bold)
        g.textAlign = 'center'
        g.fillStyle = color
        g.fillText(String(value), x, y, max)
    }
    // the words of a cell on as many lines as they need, smaller when they need too many
    const lines = (value, size, bold, width, most) => {
        for (; ; size -= 2) {
            font(size, bold)
            const out = ['']
            for (const word of String(value).split(/\s+/)) {
                const next = out.at(-1) ? `${out.at(-1)} ${word}` : word
                if (out.at(-1) && g.measureText(next).width > width) out.push(word)
                else out[out.length - 1] = next
            }
            if (size <= 14 || (out.length <= most && out.every((l) => g.measureText(l).width <= width))) return { size, rows: out.slice(0, most) }
        }
    }

    g.fillStyle = '#fff'
    g.fillRect(0, 0, W, H)
    if (logo) {
        const s = 120 / Math.max(logo.width, logo.height)
        g.drawImage(logo, M, 50, logo.width * s, logo.height * s)
    }
    const room = W - 2 * (M + 140)
    text(school.name, W / 2, 95, 46, { bold: true, color: NAVY, max: room })
    if (school.address) text(school.address, W / 2, 135, 24, { color: '#4b5563', max: room })
    text(`${t('Class Schedule')} ${num(year)}`, W / 2, 180, 28, { bold: true, max: room })
    text([routine.name, routine.shift_name, routine.medium_name].filter(Boolean).join(' · '), W / 2, 222, 28, { bold: true, color: NAVY, max: room })

    const top = 255, head = 90, dayWidth = 190
    const rest = W - 2 * M - dayWidth
    const breaks = routine.periods.filter((p) => p.is_break).length
    const unit = rest / (routine.periods.length - breaks * 0.35)      // a break is narrower than a lesson
    const widths = routine.periods.map((p) => (p.is_break ? unit * 0.65 : unit))
    const row = Math.min(170, (H - 60 - top - head) / routine.days.length)

    g.fillStyle = NAVY
    g.fillRect(M, top, W - 2 * M, head)
    text(t('Day'), M + dayWidth / 2, top + 54, 24, { bold: true, color: '#fff' })
    g.lineWidth = 1.5
    g.strokeStyle = '#94a3b8'
    routine.days.forEach((d, i) => {
        g.strokeRect(M, top + head + i * row, dayWidth, row)
        text(t(d.name), M + dayWidth / 2, top + head + i * row + row / 2 + 8, 24, { bold: true, max: dayWidth - 16 })
    })

    let x = M + dayWidth
    routine.periods.forEach((p, n) => {
        const w = widths[n], middle = x + w / 2, max = w - 14
        text(t(p.name), middle, top + 32, 23, { bold: true, color: '#fff', max })
        p.time.split(' – ').forEach((time, i) => text(num(time) + (i ? '' : ' –'), middle, top + 56 + i * 22, 18, { color: '#dbe5fb', max }))
        if (p.is_break) {
            g.fillStyle = '#fef7e0'
            g.fillRect(x, top + head, w, row * routine.days.length)
        }
        routine.days.forEach((d, i) => {
            const y = top + head + i * row
            g.strokeRect(x, y, w, row)
            const lesson = routine.cells[`${d.id}-${p.id}`]
            if (p.is_break || !lesson) return text(p.is_break ? t('Break') : '—', middle, y + row / 2 + 7, 20, { color: p.is_break ? '#92400e' : '#94a3b8', max })
            const subject = lines(lesson.subject ?? '—', 23, true, max, 3)
            const teacher = lesson.teacher ? lines(lesson.teacher, 18, false, max, 2) : { size: 0, rows: [] }
            let at = y + (row - subject.rows.length * (subject.size + 4) - teacher.rows.length * (teacher.size + 4)) / 2
            subject.rows.forEach((l) => { at += subject.size + 4; text(l, middle, at - 6, subject.size, { bold: true, max }) })
            teacher.rows.forEach((l) => { at += teacher.size + 4; text(l, middle, at - 6, teacher.size, { color: '#4b5563', max }) })
        })
        x += w
    })

    return canvas.toDataURL('image/jpeg', 0.92)
}

export async function downloadSchedule(...args) {
    const [routine, year] = args
    const image = await sheet(...args)
    const url = URL.createObjectURL(wrap([Uint8Array.from(atob(image.split(',')[1]), (c) => c.charCodeAt(0))], W, H))
    const a = document.createElement('a')
    a.href = url
    a.download = `class-routine-${routine.name}-${year}.pdf`.replace(/[\s—\\/:*?"<>|]+/g, '-')
    document.body.append(a)
    a.click()
    a.remove()
    setTimeout(() => URL.revokeObjectURL(url), 60000)
}

/** only the sheet is printed, not the website around it */
export async function printSchedule(...args) {
    const image = await sheet(...args)
    document.getElementById('schedule-print')?.remove()
    const frame = document.createElement('iframe')
    frame.id = 'schedule-print'
    frame.title = args[0].name
    frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0'
    document.body.append(frame)
    const doc = frame.contentDocument
    const style = doc.createElement('style')
    style.textContent = '@page{size:A4 landscape;margin:0}html,body{margin:0}img{display:block;width:100%;max-height:100vh;object-fit:contain}'
    const img = doc.createElement('img')
    img.src = image
    doc.head.append(style)
    doc.body.append(img)
    await img.decode()
    frame.contentWindow.focus()
    frame.contentWindow.print()
}

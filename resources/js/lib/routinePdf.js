// An exam routine as an A4 PDF, made in the browser: the pages are drawn on a canvas (so the browser shapes Bangla
// correctly) and wrapped as JPEG pages in a minimal PDF file. No library, nothing asked of the server.

const W = 1240, H = 1754, M = 90, ROWS = 22
const FONT = 'Arial, "Noto Sans Bengali", "Nirmala UI", sans-serif'

function page(card, school, logo, t, rows, offset, last) {
    const canvas = document.createElement('canvas')
    canvas.width = W
    canvas.height = H
    const g = canvas.getContext('2d')
    const text = (value, x, y, size, { bold = false, align = 'left', color = '#111827', max = W - 2 * M } = {}) => {
        g.font = `${bold ? 700 : 400} ${size}px ${FONT}`
        g.textAlign = align
        g.fillStyle = color
        g.fillText(String(value), x, y, max)
    }

    g.fillStyle = '#fff'
    g.fillRect(0, 0, W, H)
    g.strokeStyle = school.color
    g.lineWidth = 4
    g.strokeRect(40, 40, W - 80, H - 80)

    if (logo) {
        const s = 130 / Math.max(logo.width, logo.height)
        g.drawImage(logo, M, 85, logo.width * s, logo.height * s)
    }
    const room = W - 2 * (M + 150)
    text(school.name, W / 2, 140, 48, { bold: true, align: 'center', color: school.color, max: room })
    if (school.address) text(school.address, W / 2, 190, 26, { align: 'center', color: '#4b5563', max: room })

    g.fillStyle = school.color
    g.fillRect(M, 255, W - 2 * M, 66)
    text(t('Exam Routine'), W / 2, 300, 34, { bold: true, align: 'center', color: '#fff' })
    text(`${t(card.exam)} ${card.year}`, W / 2, 380, 32, { bold: true, align: 'center' })
    text(`${t('Class')}: ${t(card.class)}`, W / 2, 428, 28, { align: 'center' })

    const cols = [['#', 70], [t('Date'), 210], [t('Day'), 185], [t('Time'), 265], [t('Subject'), W - 2 * M - 730]]
    const top = 475, h = 44
    g.lineWidth = 1.5
    g.strokeStyle = '#94a3b8'
    const line = (cells, y, head) => {
        let x = M
        if (head) {
            g.fillStyle = '#eef2f7'
            g.fillRect(M, y, W - 2 * M, h)
        }
        cells.forEach((value, i) => {
            g.strokeRect(x, y, cols[i][1], h)
            text(value, x + 12, y + 31, 23, { bold: head || i === 4, max: cols[i][1] - 24 })
            x += cols[i][1]
        })
    }
    line(cols.map((c) => c[0]), top, true)
    rows.forEach((p, i) => line([offset + i + 1, p.date, t(p.weekday), p.time, t(p.subject)], top + h * (i + 1), false))

    if (last && card.instructions) {
        let y = top + h * (rows.length + 1) + 55
        g.font = `400 23px ${FONT}`
        const lines = []
        for (const para of `${t('Instructions')}: ${t(card.instructions)}`.split('\n')) {
            let cur = ''
            for (const word of para.split(/\s+/).filter(Boolean)) {
                const next = cur ? `${cur} ${word}` : word
                if (cur && g.measureText(next).width > W - 2 * M) {
                    lines.push(cur)
                    cur = word
                } else cur = next
            }
            if (cur) lines.push(cur)
        }
        for (const l of lines) {
            if (y > H - 80) break
            text(l, M, y, 23, { color: '#374151' })
            y += 34
        }
    }

    const data = atob(canvas.toDataURL('image/jpeg', 0.9).split(',')[1])
    return Uint8Array.from(data, (c) => c.charCodeAt(0))
}

/** JPEG pages (all of one size, in pixels) as a PDF; A4, upright or lying */
export function wrap(images, width = W, height = H) {
    const [pw, ph] = width > height ? [842, 595] : [595, 842]
    const enc = new TextEncoder()
    const parts = [], offsets = []
    let size = 0
    const push = (chunk) => {
        const bytes = typeof chunk === 'string' ? enc.encode(chunk) : chunk
        parts.push(bytes)
        size += bytes.length
    }
    const obj = (n, ...body) => {
        offsets[n] = size
        push(`${n} 0 obj\n`)
        body.forEach(push)
        push('\nendobj\n')
    }

    push('%PDF-1.4\n')
    obj(1, '<< /Type /Catalog /Pages 2 0 R >>')
    obj(2, `<< /Type /Pages /Count ${images.length} /Kids [${images.map((_, i) => `${3 + i * 3} 0 R`).join(' ')}] >>`)
    images.forEach((jpeg, i) => {
        const n = 3 + i * 3
        const draw = `q ${pw} 0 0 ${ph} 0 0 cm /I Do Q`
        obj(n, `<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${pw} ${ph}] /Resources << /XObject << /I ${n + 2} 0 R >> >> /Contents ${n + 1} 0 R >>`)
        obj(n + 1, `<< /Length ${draw.length} >>\nstream\n${draw}\nendstream`)
        obj(n + 2, `<< /Type /XObject /Subtype /Image /Width ${width} /Height ${height} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${jpeg.length} >>\nstream\n`, jpeg, '\nendstream')
    })
    const count = 3 + images.length * 3
    const xref = size
    push(`xref\n0 ${count}\n0000000000 65535 f \n`)
    for (let n = 1; n < count; n++) push(`${String(offsets[n]).padStart(10, '0')} 00000 n \n`)
    push(`trailer\n<< /Size ${count} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF`)

    return new Blob(parts, { type: 'application/pdf' })
}

/** Synchronous on purpose: it runs inside the click, so the browser lets the new tab open. */
export function routinePdf(card, school, logo, t) {
    const chunks = []
    for (let i = 0; i < Math.max(card.papers.length, 1); i += ROWS) chunks.push(card.papers.slice(i, i + ROWS))

    return wrap(chunks.map((rows, i) => page(card, school, logo, t, rows, i * ROWS, i === chunks.length - 1)))
}

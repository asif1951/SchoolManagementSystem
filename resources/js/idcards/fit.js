// Shrinking long text to fit its box, for every line on the page at once. Measuring one line at a time makes the browser
// lay the page out again after each change; here all sizes are written first and then all are read, so a sheet of two
// hundred cards costs the same few layouts as a single card.

const queue = new Set()
let waiting = false

export function requestFit(job) {
    queue.add(job)
    if (!waiting) {
        waiting = true
        requestAnimationFrame(run)
    }
}

export function cancelFit(job) {
    queue.delete(job)
}

function run() {
    waiting = false
    let lines = [...queue].map((job) => job()).filter(Boolean)
    queue.clear()

    // everyone is first tried at the chosen size: most lines already fit
    for (const l of lines) l.node.style.fontSize = l.size + 'px'
    lines = lines.filter((l) => l.shrink && !fits(l))
    for (const l of lines) Object.assign(l, { low: 6, high: l.size - 1, best: 6 })

    // then the largest size that fits is found by halving
    while (lines.length) {
        for (const l of lines) {
            l.try = Math.ceil((l.low + l.high) / 2)
            l.node.style.fontSize = l.try + 'px'
        }
        const ok = lines.map(fits)
        lines.forEach((l, i) => {
            if (ok[i]) {
                l.best = l.try
                l.low = l.try + 1
            } else l.high = l.try - 1
        })
        lines = lines.filter((l) => {
            if (l.low <= l.high) return true
            l.node.style.fontSize = l.best + 'px'
            return false
        })
    }
}

const fits = ({ node }) => node.scrollWidth <= node.clientWidth + 1 && node.offsetHeight <= node.parentElement.clientHeight + 1

// one listener for the whole page: when a font arrives, the lines on screen are measured again
const mounted = new Set()
let listening = false

export function watchFonts(job) {
    mounted.add(job)
    if (!listening && document.fonts) {
        listening = true
        document.fonts.addEventListener('loadingdone', () => mounted.forEach(requestFit))
    }
    return () => {
        mounted.delete(job)
        cancelFit(job)
    }
}

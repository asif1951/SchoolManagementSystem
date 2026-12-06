// Message length the way phones count it (the server counts the same way; this is only for the counter on screen).
const GSM = "@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà"
const EXT = '^{}\\[~]|€\f'

export function count(text) {
    if (!text) return { chars: 0, segments: 0, unicode: false, per: 160 }
    let units = 0
    let gsm = true
    for (const ch of text) {
        if (GSM.includes(ch)) units++
        else if (EXT.includes(ch)) units += 2
        else { gsm = false; break }
    }
    if (gsm) return { chars: [...text].length, segments: units <= 160 ? 1 : Math.ceil(units / 153), unicode: false, per: units <= 160 ? 160 : 153 }
    units = text.length    // UTF-16 code units, as phones count
    return { chars: [...text].length, segments: units <= 70 ? 1 : Math.ceil(units / 67), unicode: true, per: units <= 70 ? 70 : 67 }
}

export const STATUS = {
    scheduled: ['Scheduled', 'bg-violet-100 text-violet-700'], pending: ['Waiting', 'bg-amber-100 text-amber-700'], sending: ['Sending', 'bg-amber-100 text-amber-700'],
    sent: ['Accepted', 'bg-blue-100 text-blue-700'], delivered: ['Delivered', 'bg-emerald-100 text-emerald-700'], failed: ['Failed', 'bg-red-100 text-red-700'],
}

export const cost = (n) => (n === null || n === undefined ? '—' : Number(n).toLocaleString(undefined, { maximumFractionDigits: 4 }))

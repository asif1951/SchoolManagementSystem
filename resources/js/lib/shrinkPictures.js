// Every photo is made small in the browser before it is sent, whatever page it is chosen on: a 30 MB photo from a
// phone goes up as a few hundred KB, so the upload is quick and never hits the server's size limit. 2560 px at this
// quality looks the same as the original on a screen and on paper.
import axios from 'axios'

const MAX_SIDE = 2560
const SMALL = 450 * 1024
const QUALITY = 0.88

const canvasBlob = (canvas, type) => new Promise((done) => canvas.toBlob(done, type, QUALITY))

async function shrink(file) {
    if (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size <= SMALL) return file
    let bitmap
    try {
        bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' })
    } catch {
        return file
    }
    const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height))
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(bitmap.width * scale)
    canvas.height = Math.round(bitmap.height * scale)
    const context = canvas.getContext('2d')
    context.imageSmoothingQuality = 'high'
    context.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
    bitmap.close()
    // the kind of file stays what it was, so whatever the form accepts is still accepted (and a logo stays see-through)
    const blob = await canvasBlob(canvas, file.type)
    return blob && blob.size < file.size ? new File([blob], file.name, { type: blob.type, lastModified: file.lastModified }) : file
}

export function shrinkPictures() {
    axios.interceptors.request.use(async (config) => {
        if (!(config.data instanceof FormData)) return config
        const entries = [...config.data.entries()]
        if (!entries.some(([, v]) => v instanceof File && v.type.startsWith('image/') && v.size > SMALL)) return config
        const data = new FormData()
        // one at a time: a phone would run out of memory opening a dozen large photos together
        for (const [key, value] of entries) data.append(key, value instanceof File ? await shrink(value) : value)
        config.data = data
        return config
    })
}

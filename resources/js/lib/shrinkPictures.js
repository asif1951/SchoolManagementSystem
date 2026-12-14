// Every photo is made small in the browser before it is sent, whatever page it is chosen on: a 30 MB photo from a
// phone goes up as a few hundred KB (under 1 MB), so the upload is quick and never hits the server's size limit. It
// starts at 2560 px and a high quality and only steps down while the file is still too big.
import axios from 'axios'

const SIDES = [2560, 2200, 1920]
const QUALITIES = [0.88, 0.84, 0.8]      // below 0.8 the eye starts to notice
const SMALL = 450 * 1024
const TARGET = 900 * 1024

const canvasBlob = (canvas, type, quality) => new Promise((done) => canvas.toBlob(done, type, quality))

function draw(bitmap, side) {
    const scale = Math.min(1, side / Math.max(bitmap.width, bitmap.height))
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(bitmap.width * scale)
    canvas.height = Math.round(bitmap.height * scale)
    const context = canvas.getContext('2d')
    context.imageSmoothingQuality = 'high'
    context.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
    return canvas
}

function seeThrough(canvas) {
    const { data } = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height)
    for (let i = 3; i < data.length; i += 4) if (data[i] < 255) return true
    return false
}

async function shrink(file) {
    if (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size <= SMALL) return file
    let bitmap
    try {
        bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' })
    } catch {
        return file
    }
    let type = file.type
    let blob = null
    search: for (const side of SIDES) {
        const canvas = draw(bitmap, side)
        // a PNG cannot be made smaller by quality: a photo saved as PNG becomes a JPEG, a logo stays see-through
        if (type === 'image/png') {
            blob = await canvasBlob(canvas, type)
            if (blob && blob.size <= TARGET) break
            if (seeThrough(canvas)) continue
            type = 'image/jpeg'
        }
        for (const quality of QUALITIES) {
            blob = await canvasBlob(canvas, type, quality)
            if (blob && blob.size <= TARGET) break search
        }
    }
    bitmap.close()
    if (!blob || blob.size >= file.size) return file
    const name = blob.type === file.type ? file.name : file.name.replace(/\.[^.]*$/, '') + '.jpg'
    return new File([blob], name, { type: blob.type, lastModified: file.lastModified })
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

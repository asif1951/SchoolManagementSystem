<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import CardFace from '@/Components/IdCards/CardFace.vue'
import ColorField from '@/Components/IdCards/ColorField.vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import axios from 'axios'
import { FONTS, FONT_HREF, image, qr, shape, size, text, uid } from '@/idcards/core'

const props = defineProps({
    design: { type: Object, default: null },
    type: { type: [String, Object], required: true },
    // what is being designed: its ready-made looks, the details it can print, and where it is saved
    kit: { type: Object, required: true },
    preset: { type: String, default: '' },
    orientation: { type: String, default: 'portrait' },
    school: { type: Object, required: true },
    can: { type: Object, default: () => ({}) },
    errors: { type: Object, default: () => ({}) },
})

const clone = (v) => JSON.parse(JSON.stringify(v))

const layout = ref(props.design ? clone(props.design.layout) : props.kit.preset(props.preset || props.kit.themes[0].key, props.orientation))
const name = ref(props.design?.name ?? `${props.kit.label} — ${(props.kit.themes.find((t) => t.key === props.preset) || props.kit.themes[0]).name}`.slice(0, 100))
const side = ref('front')
const selectedId = ref('')
const zoom = ref(0.7)
const stage = ref(null)
// the card is made to fit the space there is: a phone, a tablet or a wide screen
const fitZoom = () => {
    const room = (stage.value?.clientWidth || 600) - 50
    zoom.value = Math.max(props.kit.minZoom, Math.min(0.7, Math.floor((room / dims.value.w) * 20) / 20))
}
const preview = ref(false)
const saving = ref(false)

const dims = computed(() => size(layout.value))
const face = computed(() => layout.value[side.value])
const selected = computed(() => face.value.elements.find((e) => e.id === selectedId.value) || null)

// ---------------------------------------------------------------- whose details the card shows
const person = ref(null)
const data = computed(() => ({ ...props.kit.sample(props.school), ...(person.value ? { ...blankData.value, ...person.value.data } : {}) }))
const blankData = computed(() => Object.fromEntries(props.kit.fields[0].fields.map(([k]) => [k, ''])))
const find = ref('')
const found = ref([])
let findTimer = null
watch(find, (q) => {
    clearTimeout(findTimer)
    if (q.trim().length < 2) { found.value = []; return }
    findTimer = setTimeout(async () => {
        const res = await axios.get(...props.kit.people(q))
        found.value = res.data.slice(0, 8).map((p) => props.kit.person(p, props.school))
    }, 300)
})

// ---------------------------------------------------------------- undo, redo and unsaved changes
const history = ref([JSON.stringify(layout.value)])
const at = ref(0)
const savedAs = ref(JSON.stringify([name.value, layout.value]))
// compared after a pause, not on every pixel of a drag
const changed = ref(false)
const compare = () => { changed.value = JSON.stringify([name.value, layout.value]) !== savedAs.value }
const dirty = computed(() => !props.design || changed.value)
let histTimer = null
let travelling = false

const remember = () => {
    clearTimeout(histTimer)
    compare()
    const now = JSON.stringify(layout.value)
    if (now === history.value[at.value]) return
    history.value = [...history.value.slice(0, at.value + 1), now].slice(-80)
    at.value = history.value.length - 1
}
watch(layout, () => {
    if (travelling) { travelling = false; compare(); return }
    clearTimeout(histTimer)
    histTimer = setTimeout(remember, 350)
}, { deep: true })

const travel = (step) => {
    remember()
    const to = at.value + step
    if (to < 0 || to >= history.value.length) return
    at.value = to
    travelling = true
    layout.value = JSON.parse(history.value[to])
}

// ---------------------------------------------------------------- elements
const add = (el) => {
    face.value.elements.push(el)
    selectedId.value = el.id
}
const mid = (w, h) => [Math.round((dims.value.w - w) / 2), Math.round((dims.value.h - h) / 2)]
const addText = () => add(text(...mid(300, 50), 300, 50, 'Your text', { size: 28, weight: 600 }))
const addField = (event) => {
    const key = event.target.value
    event.target.value = ''
    if (key) add(text(...mid(340, 44), 340, 44, `{${key}}`, { size: 24 }))
}
const addPhoto = () => add(image(...mid(200, 200), 200, 200, 'photo', { radius: 16 }))
const addLogo = () => add(image(...mid(110, 110), 110, 110, 'logo'))
const addBox = () => add(shape(...mid(240, 120), 240, 120, '#50308a', { radius: 14 }))
const addCircle = () => add(shape(...mid(140, 140), 140, 140, '#f5b301', { radius: 900 }))
const addLine = () => add(shape(...mid(300, 4), 300, 4, '#334155'))
const addQr = () => add(qr(...mid(160, 160), 160))

const remove = () => {
    if (!selected.value) return
    face.value.elements = face.value.elements.filter((e) => e.id !== selectedId.value)
    selectedId.value = ''
}
const duplicate = () => {
    if (!selected.value) return
    add({ ...clone(selected.value), id: uid(), x: selected.value.x + 20, y: selected.value.y + 20, locked: false })
}
const reorder = (id, step) => {
    const list = face.value.elements
    const i = list.findIndex((e) => e.id === id)
    const to = step === 'top' ? list.length - 1 : step === 'bottom' ? 0 : i + step
    if (i < 0 || to < 0 || to >= list.length) return
    list.splice(to, 0, ...list.splice(i, 1))
}
const centre = (axis) => {
    const e = selected.value
    if (axis === 'x') e.x = Math.round((dims.value.w - e.w) / 2)
    else e.y = Math.round((dims.value.h - e.h) / 2)
}
const layerName = (e) => e.type === 'text' ? e.text || 'Text' : e.type === 'qr' ? 'QR code' : e.type === 'image' ? { photo: 'Photo', logo: 'School logo', upload: 'Picture / signature' }[e.source] : e.radius >= 400 ? 'Circle / curve' : e.h <= 8 ? 'Line' : 'Box'

// ---------------------------------------------------------------- dragging and resizing
const guides = ref({ x: false, y: false })
let drag = null

const grab = (event, el, corner = null) => {
    if (el.locked) return
    event.preventDefault()
    event.stopPropagation()
    document.activeElement?.blur?.()
    selectedId.value = el.id
    drag = { el: face.value.elements.find((e) => e.id === el.id), corner, px: event.clientX, py: event.clientY, x: el.x, y: el.y, w: el.w, h: el.h }
    window.addEventListener('pointermove', move)
    window.addEventListener('pointerup', drop)
    window.addEventListener('pointercancel', drop)
}
const snap = (v) => Math.round(v / 2) * 2
const move = (event) => {
    if (!drag) return
    const dx = (event.clientX - drag.px) / zoom.value
    const dy = (event.clientY - drag.py) / zoom.value
    const e = drag.el
    if (!drag.corner) {
        let x = snap(drag.x + dx)
        let y = snap(drag.y + dy)
        const cx = (dims.value.w - e.w) / 2
        const cy = (dims.value.h - e.h) / 2
        guides.value = { x: Math.abs(x - cx) < 8, y: Math.abs(y - cy) < 8 }
        e.x = guides.value.x ? Math.round(cx) : x
        e.y = guides.value.y ? Math.round(cy) : y
        return
    }
    const west = drag.corner.includes('w')
    const north = drag.corner.includes('n')
    let w = Math.max(4, snap(drag.w + (west ? -dx : dx)))
    let h = Math.max(2, snap(drag.h + (north ? -dy : dy)))
    if (event.shiftKey || e.type === 'qr') h = Math.max(2, Math.round(w * (drag.h / drag.w)))
    e.w = w
    e.h = h
    e.x = west ? drag.x + drag.w - w : drag.x
    e.y = north ? drag.y + drag.h - h : drag.y
}
const drop = () => {
    drag = null
    guides.value = { x: false, y: false }
    window.removeEventListener('pointermove', move)
    window.removeEventListener('pointerup', drop)
    window.removeEventListener('pointercancel', drop)
}

const handles = computed(() => {
    const e = selected.value
    if (!e || preview.value || e.hidden) return null
    return { left: e.x + 'px', top: e.y + 'px', width: e.w + 'px', height: e.h + 'px', transform: e.rotate ? `rotate(${e.rotate}deg)` : undefined }
})
const knob = (c) => {
    const s = (window.matchMedia('(pointer: coarse)').matches ? 24 : 14) / zoom.value
    return {
        position: 'absolute', width: s + 'px', height: s + 'px', background: '#fff', border: `${2 / zoom.value}px solid #2563eb`, borderRadius: '50%', pointerEvents: 'auto', touchAction: 'none',
        left: c.includes('w') ? -s / 2 + 'px' : undefined, right: c.includes('e') ? -s / 2 + 'px' : undefined,
        top: c.includes('n') ? -s / 2 + 'px' : undefined, bottom: c.includes('s') ? -s / 2 + 'px' : undefined,
        cursor: c === 'nw' || c === 'se' ? 'nwse-resize' : 'nesw-resize',
    }
}

const keys = (event) => {
    if (['INPUT', 'TEXTAREA', 'SELECT'].includes(event.target.tagName)) return
    const k = event.key.toLowerCase()
    if ((event.ctrlKey || event.metaKey) && k === 'z') { event.preventDefault(); travel(event.shiftKey ? 1 : -1); return }
    if ((event.ctrlKey || event.metaKey) && k === 'y') { event.preventDefault(); travel(1); return }
    if ((event.ctrlKey || event.metaKey) && k === 's') { event.preventDefault(); save(); return }
    const e = selected.value
    if (!e) return
    if ((event.ctrlKey || event.metaKey) && k === 'd') { event.preventDefault(); duplicate(); return }
    if (k === 'delete' || k === 'backspace') { event.preventDefault(); remove(); return }
    if (k === 'escape') { selectedId.value = ''; return }
    const step = event.shiftKey ? 10 : 1
    const by = { arrowleft: ['x', -step], arrowright: ['x', step], arrowup: ['y', -step], arrowdown: ['y', step] }[k]
    if (by && !e.locked) { event.preventDefault(); e[by[0]] += by[1] }
}

// ---------------------------------------------------------------- the whole card
const turn = (to) => {
    if (layout.value.orientation === to) return
    const from = dims.value
    layout.value.orientation = to
    const next = dims.value
    const fx = next.w / from.w
    const fy = next.h / from.h
    for (const s of ['front', 'back']) {
        for (const e of layout.value[s].elements) {
            // the box moves with the card; its shape and text keep their proportions
            const k = Math.min(fx, fy)
            const cx = (e.x + e.w / 2) * fx
            const cy = (e.y + e.h / 2) * fy
            const wide = e.type === 'shape'
            e.w = Math.round(e.w * (wide ? fx : k))
            e.h = Math.max(2, Math.round(e.h * (wide ? fy : k)))
            e.x = Math.round(cx - e.w / 2)
            e.y = Math.round(cy - e.h / 2)
            if (e.type === 'text') e.size = Math.max(8, Math.round(e.size * k))
        }
    }
}

const startFrom = (key) => {
    if (!confirm('Replace the whole card with this ready-made design? You can undo it.')) return
    remember()
    layout.value = props.kit.preset(key, layout.value.orientation)
    selectedId.value = ''
}

// every colour on the card, so a whole theme can be changed in a few clicks
const colourKeys = ['color', 'bg', 'bg2', 'borderColor', 'color2']
const palette = computed(() => {
    const seen = new Map()
    const note = (c) => { if (c && c.length === 7) seen.set(c, (seen.get(c) || 0) + 1) }
    for (const s of ['front', 'back']) {
        note(layout.value[s].bg.color)
        note(layout.value[s].bg.color2)
        for (const e of layout.value[s].elements) {
            note(e.bg); note(e.bg2)
            if (e.color) note(e.color)
            if (e.borderWidth) note(e.borderColor)
        }
    }
    return [...seen.entries()].sort((a, b) => b[1] - a[1]).slice(0, 8).map(([c]) => c)
})
let swapping = null
const recolour = (from, to) => {
    // while the picker is being dragged, keep changing the same set of places
    if (!swapping || swapping.value !== from) {
        const spots = []
        for (const s of ['front', 'back']) {
            for (const o of [layout.value[s].bg, ...layout.value[s].elements]) for (const k of colourKeys) if (o[k] === from) spots.push([o, k])
        }
        swapping = { spots, value: from }
    }
    for (const [o, k] of swapping.spots) o[k] = to
    swapping.value = to
}
const fontAll = (event) => {
    const font = event.target.value
    event.target.value = ''
    if (!font) return
    for (const s of ['front', 'back']) for (const e of layout.value[s].elements) if (e.type === 'text') e.font = font
}

// ---------------------------------------------------------------- pictures
const uploading = ref(false)
const uploadError = ref('')
const upload = async (event, then) => {
    const file = event.target.files?.[0]
    event.target.value = ''
    if (!file) return
    uploading.value = true
    uploadError.value = ''
    const body = new FormData()
    body.append('image', file)
    try {
        const res = await axios.post(route(props.kit.routes.upload), body)
        then(res.data.path)
    } catch (e) {
        uploadError.value = e.response?.data?.errors?.image?.[0] || 'The picture could not be uploaded (JPG, PNG or WebP, up to 4 MB).'
    } finally {
        uploading.value = false
    }
}
const newPicture = (path) => add(image(...mid(200, 90), 200, 90, 'upload', { src: path }))

// ---------------------------------------------------------------- saving
const save = (asNew = false) => {
    if (saving.value) return
    saving.value = true
    const body = props.kit.body(name.value, layout.value)
    const options = {
        preserveScroll: true, preserveState: 'errors',
        onSuccess: () => { savedAs.value = JSON.stringify([name.value, layout.value]); changed.value = false },
        onFinish: () => { saving.value = false },
    }
    if (props.design && !asNew) router.put(route(props.kit.routes.update, props.design.id), body, { ...options, preserveState: true })
    else router.post(route(props.kit.routes.store), asNew ? { ...body, name: `${name.value} (copy)`.slice(0, 100) } : body, options)
}

let stopGuard = null
const unload = (event) => { if (dirty.value && at.value > 0) { event.preventDefault(); event.returnValue = '' } }
onMounted(() => {
    window.addEventListener('keydown', keys)
    window.addEventListener('beforeunload', unload)
    stopGuard = router.on('before', (event) => {
        if (!saving.value && event.detail.visit.method === 'get' && dirty.value && at.value > 0 && !confirm('Leave without saving your changes?')) event.preventDefault()
    })
    fitZoom()
    window.addEventListener('orientationchange', fitZoom)
})
onBeforeUnmount(() => {
    window.removeEventListener('keydown', keys)
    window.removeEventListener('beforeunload', unload)
    window.removeEventListener('orientationchange', fitZoom)
    stopGuard?.()
    drop()
    clearTimeout(histTimer)
    clearTimeout(findTimer)
})
watch(side, () => { selectedId.value = '' })
watch(name, compare)
watch(() => layout.value.orientation, fitZoom, { flush: 'post' })

const input = 'h-8 w-full rounded-md border border-slate-300 bg-white px-2 text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100'
const select = input + ' !py-0'
const label = 'mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400'
const btn = 'rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium hover:bg-slate-100 disabled:opacity-40 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800'
const on = '!border-brand-700 !bg-brand-700 !text-white'
const panel = 'rounded-xl border border-slate-200 bg-white p-3 dark:border-slate-800 dark:bg-slate-900'
const heading = 'mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500'
</script>

<template>
    <Head :title="kit.title"><link rel="stylesheet" :href="FONT_HREF" /></Head>

    <AuthenticatedLayout>
        <div class="min-h-screen bg-slate-50 text-slate-800 dark:bg-slate-950 dark:text-slate-200">
            <div class="mx-auto max-w-[1500px] px-3 py-4 sm:px-5">
                <header class="mb-3 flex flex-wrap items-center gap-2">
                    <Link :href="route(kit.routes.index)" :class="btn">← Designs</Link>
                    <input v-model="name" type="text" maxlength="100" aria-label="Design name" :class="[input, 'max-w-xs font-semibold']" />
                    <span class="rounded bg-brand-100 px-2 py-1 text-xs font-semibold text-brand-800">{{ kit.badge }}</span>
                    <span class="ml-auto flex flex-wrap gap-1.5">
                        <button type="button" :class="btn" :disabled="at === 0" title="Ctrl+Z" @click="travel(-1)">↶ Undo</button>
                        <button type="button" :class="btn" :disabled="at >= history.length - 1" title="Ctrl+Y" @click="travel(1)">↷ Redo</button>
                        <button type="button" :class="[btn, preview ? on : '']" @click="preview = !preview; selectedId = ''">👁 Preview</button>
                        <button v-if="design" type="button" :class="btn" :disabled="saving" @click="save(true)">Save as new</button>
                        <button type="button" class="rounded-md bg-brand-700 px-4 py-1.5 text-sm font-semibold text-white hover:bg-brand-800 disabled:opacity-50" :disabled="saving || !name.trim()" @click="save(false)">{{ saving ? 'Saving…' : kit.saveText }}</button>
                    </span>
                </header>

                <div v-if="Object.keys(errors).length" class="mb-3 rounded-md border border-red-300 bg-red-50 px-4 py-2 text-sm text-red-800" role="alert">{{ Object.values(errors)[0] }}</div>

                <div class="grid grid-cols-1 gap-3 lg:grid-cols-[250px_minmax(0,1fr)_280px]">
                    <!-- left: add, card, theme -->
                    <aside class="order-2 space-y-3 lg:order-1">
                        <section :class="panel">
                            <h2 :class="heading">Add to {{ kit.noun }}</h2>
                            <div class="grid grid-cols-2 gap-1.5">
                                <button type="button" :class="btn" @click="addText">Text</button>
                                <button type="button" :class="btn" @click="addPhoto">Photo</button>
                                <button type="button" :class="btn" @click="addLogo">School logo</button>
                                <button type="button" :class="btn" @click="addQr">QR code</button>
                                <button type="button" :class="btn" @click="addBox">Box</button>
                                <button type="button" :class="btn" @click="addCircle">Circle</button>
                                <button type="button" :class="btn" @click="addLine">Line</button>
                                <label :class="[btn, 'cursor-pointer text-center']">{{ uploading ? 'Uploading…' : 'Signature / image' }}<input type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" @change="upload($event, newPicture)" /></label>
                            </div>
                            <select :class="[select, 'mt-2']" aria-label="Add a person's detail" @change="addField">
                                <option value="">+ Add information…</option>
                                <optgroup v-for="g in kit.fields" :key="g.label" :label="g.label"><option v-for="[k, n] in g.fields" :key="k" :value="k">{{ n }}</option></optgroup>
                            </select>
                            <p v-if="uploadError" class="mt-2 text-xs text-red-600" role="alert">{{ uploadError }}</p>
                        </section>

                        <section :class="panel">
                            <h2 :class="heading">{{ kit.noun }}</h2>
                            <div class="mb-2 grid grid-cols-2 gap-1.5">
                                <button v-for="o in ['portrait', 'landscape']" :key="o" type="button" :class="[btn, 'capitalize', layout.orientation === o ? on : '']" @click="turn(o)">{{ o }}</button>
                            </div>
                            <label v-if="kit.twoSided" :class="label">Corner roundness<input v-model.number="layout.radius" type="range" min="0" max="80" class="w-full" /></label>
                            <label :class="label">Border thickness<input v-model.number="layout.borderWidth" type="range" min="0" max="24" class="w-full" /></label>
                            <ColorField v-model="layout.borderColor" label="Border colour" />
                            <label v-if="kit.twoSided" class="mt-2 flex items-center gap-2 text-sm"><input v-model="layout.back.enabled" type="checkbox" class="rounded border-slate-300" /> Print a back side</label>
                        </section>

                        <section :class="panel">
                            <h2 :class="heading">Background · {{ side }}</h2>
                            <div class="space-y-2">
                                <ColorField v-model="face.bg.color" label="Colour" />
                                <ColorField v-model="face.bg.color2" label="Second colour (gradient)" optional />
                                <label v-if="face.bg.color2" :class="label">Gradient angle<input v-model.number="face.bg.angle" type="range" min="0" max="360" step="5" class="w-full" /></label>
                                <div class="flex gap-1.5">
                                    <label :class="[btn, 'cursor-pointer']">Background image<input type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" @change="upload($event, (p) => (face.bg.image = p))" /></label>
                                    <button v-if="face.bg.image" type="button" :class="[btn, 'text-red-700']" @click="face.bg.image = ''">Remove</button>
                                </div>
                                <label v-if="face.bg.image" :class="label">Image strength<input v-model.number="face.bg.imageOpacity" type="range" min="0" max="1" step="0.05" class="w-full" /></label>
                            </div>
                        </section>

                        <section :class="panel">
                            <h2 :class="heading">Theme</h2>
                            <span :class="label">Click a colour to change it everywhere</span>
                            <div class="mb-2 flex flex-wrap gap-1.5">
                                <input v-for="(c, i) in palette" :key="i" type="color" :value="c" :aria-label="'Replace colour ' + c" class="h-8 w-9 cursor-pointer rounded border border-slate-300 p-0.5 dark:border-slate-700" @input="recolour(c, $event.target.value)" @change="swapping = null" />
                            </div>
                            <select :class="[select, 'mb-2']" aria-label="Use one font everywhere" @change="fontAll"><option value="">One font for all text…</option><option v-for="f in FONTS" :key="f.key" :value="f.key">{{ f.label }}</option></select>
                            <span :class="label">Start again from</span>
                            <div class="grid grid-cols-2 gap-1.5">
                                <button v-for="t in kit.themes" :key="t.key" type="button" :class="[btn, 'flex items-center gap-1.5 text-left']" @click="startFrom(t.key)"><span class="h-3 w-3 flex-none rounded-full" :style="{ background: t.main }"></span>{{ t.name }}</button>
                            </div>
                        </section>
                    </aside>

                    <!-- middle: the card -->
                    <main class="order-1 min-w-0 lg:order-2">
                        <div :class="[panel, 'flex flex-wrap items-center gap-2']">
                            <div v-if="kit.twoSided" class="flex gap-1">
                                <button v-for="s in ['front', 'back']" :key="s" type="button" :class="[btn, 'capitalize', side === s ? on : '']" @click="side = s">{{ s }}</button>
                            </div>
                            <label class="flex items-center gap-2 text-xs">Zoom <input v-model.number="zoom" type="range" :min="kit.minZoom" max="1.4" step="0.05" /><span class="w-9 tabular-nums">{{ Math.round(zoom * 100) }}%</span></label>
                            <div v-if="can.people" class="relative ml-auto w-full sm:w-60">
                                <input v-model="find" type="search" autocomplete="off" :placeholder="person ? 'Showing: ' + person.name : 'Preview with a real person…'" :class="input" />
                                <ul v-if="found.length" class="absolute z-30 mt-1 max-h-60 w-full overflow-auto rounded-md border border-slate-200 bg-white shadow-lg dark:border-slate-700 dark:bg-slate-900">
                                    <li v-for="p in found" :key="p.person_id"><button type="button" class="block w-full px-3 py-1.5 text-left text-sm hover:bg-slate-100 dark:hover:bg-slate-800" @click="person = p; find = ''">{{ p.name }} <span class="text-xs text-slate-500">{{ p.detail }}</span></button></li>
                                </ul>
                            </div>
                            <button v-if="person" type="button" :class="btn" @click="person = null">Sample</button>
                        </div>

                        <div ref="stage" class="mt-3 overflow-auto rounded-xl border border-slate-200 bg-[radial-gradient(#cbd5e1_1px,transparent_1px)] [background-size:16px_16px] p-3 sm:p-6 dark:border-slate-800 dark:bg-[radial-gradient(#334155_1px,transparent_1px)]" @pointerdown.self="selectedId = ''">
                            <div v-if="preview" class="flex flex-wrap items-start justify-center gap-6">
                                <div class="shadow-2xl"><CardFace :layout="layout" side="front" :data="data" :scale="zoom" /></div>
                                <div v-if="layout.back.enabled" class="shadow-2xl"><CardFace :layout="layout" side="back" :data="data" :scale="zoom" /></div>
                            </div>
                            <div v-else class="relative mx-auto shadow-2xl" :style="{ width: dims.w * zoom + 'px' }">
                                <CardFace :layout="layout" :side="side" :data="data" :scale="zoom" editing @grab="grab" @blank="selectedId = ''" />
                                <!-- selection and guides sit above the card, so they are never clipped by it -->
                                <div class="pointer-events-none absolute left-0 top-0 origin-top-left" :style="{ width: dims.w + 'px', height: dims.h + 'px', transform: `scale(${zoom})` }">
                                    <div v-if="guides.x" class="absolute inset-y-0 left-1/2 w-px bg-pink-500"></div>
                                    <div v-if="guides.y" class="absolute inset-x-0 top-1/2 h-px bg-pink-500"></div>
                                    <div v-if="handles" class="absolute" :style="{ ...handles, outline: `${2 / zoom}px dashed #2563eb` }">
                                        <template v-if="!selected.locked"><span v-for="c in ['nw', 'ne', 'sw', 'se']" :key="c" :style="knob(c)" @pointerdown="grab($event, selected, c)"></span></template>
                                    </div>
                                </div>
                            </div>
                            <p v-if="side === 'back' && !layout.back.enabled && !preview" class="mt-3 text-center text-xs text-amber-700">The back side is switched off and will not be printed.</p>
                        </div>
                        <p class="mt-2 text-center text-xs text-slate-500">Drag to move · corners to resize (Shift keeps the shape) · arrow keys to nudge · Delete, Ctrl+D, Ctrl+Z, Ctrl+S</p>
                    </main>

                    <!-- right: the selected element and the layers -->
                    <aside class="order-3 space-y-3">
                        <section :class="panel">
                            <h2 :class="heading">Selected element</h2>
                            <p v-if="!selected" class="text-sm text-slate-500">Click anything on the {{ kit.noun.toLowerCase() }} (or in the list below) to change it.</p>
                            <div v-else class="space-y-2">
                                <div class="flex flex-wrap gap-1.5">
                                    <button type="button" :class="btn" @click="duplicate">Duplicate</button>
                                    <button type="button" :class="[btn, selected.locked ? on : '']" @click="selected.locked = !selected.locked">{{ selected.locked ? 'Locked' : 'Lock' }}</button>
                                    <button type="button" :class="[btn, 'text-red-700']" @click="remove">Delete</button>
                                    <button type="button" :class="btn" @click="centre('x')">Centre ↔</button>
                                    <button type="button" :class="btn" @click="centre('y')">Centre ↕</button>
                                    <button type="button" :class="btn" @click="reorder(selected.id, 'top')">To front</button>
                                    <button type="button" :class="btn" @click="reorder(selected.id, 'bottom')">To back</button>
                                </div>

                                <template v-if="selected.type === 'text'">
                                    <label :class="label">Text <span class="font-normal">({name}, {roll} … are filled in)</span><textarea v-model="selected.text" rows="2" maxlength="500" :class="[input, '!h-auto py-1']"></textarea></label>
                                    <label :class="label">Font<select v-model="selected.font" :class="select"><option v-for="f in FONTS" :key="f.key" :value="f.key">{{ f.label }}</option></select></label>
                                    <div class="grid grid-cols-2 gap-2">
                                        <label :class="label">Size<input v-model.number="selected.size" type="number" min="6" max="200" :class="input" /></label>
                                        <label :class="label">Weight<select v-model.number="selected.weight" :class="select"><option :value="400">Regular</option><option :value="500">Medium</option><option :value="600">Semibold</option><option :value="700">Bold</option><option :value="800">Extra bold</option></select></label>
                                    </div>
                                    <ColorField v-model="selected.color" label="Text colour" />
                                    <div class="flex flex-wrap gap-1.5">
                                        <button v-for="a in ['left', 'center', 'right']" :key="a" type="button" :class="[btn, 'capitalize', selected.align === a ? on : '']" @click="selected.align = a">{{ a }}</button>
                                        <button type="button" :class="[btn, 'italic', selected.italic ? on : '']" @click="selected.italic = !selected.italic">I</button>
                                        <button type="button" :class="[btn, 'underline', selected.underline ? on : '']" @click="selected.underline = !selected.underline">U</button>
                                        <button type="button" :class="[btn, selected.uppercase ? on : '']" @click="selected.uppercase = !selected.uppercase">AA</button>
                                    </div>
                                    <div class="grid grid-cols-2 gap-2">
                                        <label :class="label">Vertical<select v-model="selected.valign" :class="select"><option value="top">Top</option><option value="middle">Middle</option><option value="bottom">Bottom</option></select></label>
                                        <label :class="label">Letter spacing<input v-model.number="selected.letterSpacing" type="number" min="-5" max="40" step="0.5" :class="input" /></label>
                                        <label :class="label">Line height<input v-model.number="selected.lineHeight" type="number" min="0.8" max="3" step="0.05" :class="input" /></label>
                                    </div>
                                    <label class="flex items-center gap-2 text-sm"><input v-model="selected.shrink" type="checkbox" class="rounded border-slate-300" /> Shrink long text to fit</label>
                                    <label class="flex items-center gap-2 text-sm"><input v-model="selected.wrap" type="checkbox" class="rounded border-slate-300" /> Continue on several lines</label>
                                    <label :class="label">Show only when the person has<select v-model="selected.needs" :class="select"><option value="">Always show</option><optgroup v-for="g in kit.fields" :key="g.label" :label="g.label"><option v-for="[k, n] in g.fields" :key="k" :value="k">{{ n }}</option></optgroup></select></label>
                                    <ColorField v-model="selected.bg" label="Background" optional />
                                </template>

                                <template v-else-if="selected.type === 'image'">
                                    <label :class="label">Shows<select v-model="selected.source" :class="select"><option value="photo">Person's photo</option><option value="logo">School logo</option><option value="upload">Uploaded picture / signature</option></select></label>
                                    <label v-if="selected.source === 'upload'" :class="[btn, 'inline-block cursor-pointer']">{{ uploading ? 'Uploading…' : selected.src ? 'Change picture' : 'Choose picture' }}<input type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" @change="upload($event, (p) => (selected.src = p))" /></label>
                                    <label :class="label">Fit<select v-model="selected.fit" :class="select"><option value="cover">Fill the frame</option><option value="contain">Show the whole picture</option></select></label>
                                    <ColorField v-model="selected.bg" label="Background" optional />
                                </template>

                                <template v-else-if="selected.type === 'shape'">
                                    <ColorField v-model="selected.bg" label="Fill colour" optional />
                                    <ColorField v-model="selected.bg2" label="Second colour (gradient)" optional />
                                    <label v-if="selected.bg2" :class="label">Gradient angle<input v-model.number="selected.angle" type="range" min="0" max="360" step="5" class="w-full" /></label>
                                </template>

                                <template v-else>
                                    <p class="text-xs text-slate-500">{{ kit.qrNote }}</p>
                                    <ColorField v-model="selected.color" label="Code colour" />
                                    <ColorField v-model="selected.bg" label="Background" optional />
                                </template>

                                <label :class="label">Corner roundness<input type="range" min="0" max="200" :value="Math.min(selected.radius, 200)" class="w-full" @input="selected.radius = Number($event.target.value) >= 200 ? 900 : Number($event.target.value)" /></label>
                                <label :class="label">Border thickness<input v-model.number="selected.borderWidth" type="range" min="0" max="30" class="w-full" /></label>
                                <ColorField v-if="selected.borderWidth" v-model="selected.borderColor" label="Border colour" />
                                <label :class="label">Opacity<input v-model.number="selected.opacity" type="range" min="0" max="1" step="0.05" class="w-full" /></label>
                                <label :class="label">Rotate<input v-model.number="selected.rotate" type="range" min="-180" max="180" step="1" class="w-full" /></label>
                                <div class="grid grid-cols-4 gap-1.5">
                                    <label v-for="k in ['x', 'y', 'w', 'h']" :key="k" :class="label">{{ k.toUpperCase() }}<input v-model.number="selected[k]" type="number" :class="[input, '!px-1 text-xs']" /></label>
                                </div>
                            </div>
                        </section>

                        <section :class="panel">
                            <h2 :class="heading">Layers · {{ side }} <span class="font-normal normal-case">(top first)</span></h2>
                            <ul class="max-h-72 space-y-1 overflow-auto">
                                <li v-for="e in [...face.elements].reverse()" :key="e.id" :class="['flex items-center gap-1 rounded-md border px-2 py-1 text-xs', e.id === selectedId ? 'border-brand-600 bg-brand-50 dark:bg-slate-800' : 'border-slate-200 dark:border-slate-800']">
                                    <button type="button" :class="['min-w-0 flex-1 truncate text-left', e.hidden ? 'text-slate-400 line-through' : '']" @click="selectedId = e.id; preview = false">{{ layerName(e) }}</button>
                                    <button type="button" title="Move up" aria-label="Move up" @click="reorder(e.id, 1)">▲</button>
                                    <button type="button" title="Move down" aria-label="Move down" @click="reorder(e.id, -1)">▼</button>
                                    <button type="button" :title="e.hidden ? 'Show' : 'Hide'" :aria-label="e.hidden ? 'Show' : 'Hide'" @click="e.hidden = !e.hidden">{{ e.hidden ? '🚫' : '👁' }}</button>
                                    <button type="button" :title="e.locked ? 'Unlock' : 'Lock'" :aria-label="e.locked ? 'Unlock' : 'Lock'" @click="e.locked = !e.locked">{{ e.locked ? '🔒' : '🔓' }}</button>
                                </li>
                            </ul>
                        </section>
                    </aside>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

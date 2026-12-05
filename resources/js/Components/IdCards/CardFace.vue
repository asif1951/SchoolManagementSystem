<script setup>
import { computed } from 'vue'
import QrcodeVue from 'qrcode.vue'
import TextBox from './TextBox.vue'
import { fileUrl, fill, fontCss, isBlank, size } from '@/idcards/core'

// One side of a card. The designer, the previews and the printed page all draw with this, so they never differ.
const props = defineProps({
    layout: { type: Object, required: true },
    side: { type: String, default: 'front' },
    data: { type: Object, required: true },
    scale: { type: Number, default: 0.5 },
    editing: { type: Boolean, default: false },
    square: { type: Boolean, default: false },       // no rounded corners (printing on pre-cut PVC cards)
})
const emit = defineEmits(['grab', 'blank'])

const s = computed(() => size(props.layout))
const face = computed(() => props.layout[props.side])

const paint = (c1, c2, angle) => (c2 ? `linear-gradient(${angle}deg, ${c1 || 'transparent'}, ${c2})` : c1 || 'transparent')

const card = computed(() => ({
    position: 'absolute', left: 0, top: 0, width: s.value.w + 'px', height: s.value.h + 'px', overflow: 'hidden',
    transform: `scale(${props.scale})`, transformOrigin: 'top left',
    borderRadius: (props.square ? 0 : props.layout.radius) + 'px',
    background: paint(face.value.bg.color, face.value.bg.color2, face.value.bg.angle),
    lineHeight: 1.25, textAlign: 'left',
}))

const shown = computed(() => face.value.elements.filter((e) => !e.hidden && (props.editing || e.type !== 'text' || !isBlank(e, props.data))))

const box = (e) => ({
    position: 'absolute', left: e.x + 'px', top: e.y + 'px', width: e.w + 'px', height: e.h + 'px', boxSizing: 'border-box',
    transform: e.rotate ? `rotate(${e.rotate}deg)` : undefined, opacity: e.opacity, overflow: 'hidden',
    borderRadius: e.radius + 'px', border: e.borderWidth ? `${e.borderWidth}px solid ${e.borderColor}` : undefined,
    background: e.type === 'shape' ? paint(e.bg, e.bg2, e.angle) : e.bg || undefined,
    cursor: props.editing && !e.locked ? 'move' : undefined,
    pointerEvents: props.editing && e.locked ? 'none' : undefined,
    userSelect: props.editing ? 'none' : undefined, touchAction: props.editing ? 'none' : undefined,
})

const textCss = (e) => ({
    width: '100%', height: '100%', display: 'flex', flexDirection: 'column', overflow: 'hidden',
    justifyContent: { top: 'flex-start', middle: 'center', bottom: 'flex-end' }[e.valign],
    fontFamily: fontCss(e.font), fontWeight: e.weight, fontStyle: e.italic ? 'italic' : 'normal',
    textDecoration: e.underline ? 'underline' : 'none', textTransform: e.uppercase ? 'uppercase' : 'none',
    color: e.color, textAlign: e.align, lineHeight: e.lineHeight, letterSpacing: e.letterSpacing + 'px', padding: e.bg ? '0 10px' : 0, boxSizing: 'border-box',
})

const source = (e) => fileUrl(e.source === 'photo' ? props.data.photo : e.source === 'logo' ? props.data.logo : e.src)
const initials = computed(() => String(props.data.name || '?').split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0]).join('').toUpperCase())
// a certificate's code opens its online copy; a card's holds the details
const code = computed(() => props.data.verify || [props.data.school_name, props.data.name, 'ID: ' + (props.data.id || ''), 'Card: ' + (props.data.serial || '')].join('\n'))
</script>

<template>
    <div :style="{ position: 'relative', width: s.w * scale + 'px', height: s.h * scale + 'px', flex: 'none' }">
        <div class="idc-face" :style="card" @pointerdown.self="editing && emit('blank')">
            <img v-if="face.bg.image" :src="fileUrl(face.bg.image)" alt="" draggable="false" :style="{ position: 'absolute', inset: 0, width: '100%', height: '100%', objectFit: 'cover', opacity: face.bg.imageOpacity, pointerEvents: 'none' }" />

            <div v-for="e in shown" :key="side + e.id" :style="box(e)" @pointerdown="editing && emit('grab', $event, e)">
                <TextBox v-if="e.type === 'text'" :el="e" :value="fill(e.text, data)" :css="textCss(e)" />

                <template v-else-if="e.type === 'image'">
                    <img v-if="source(e)" :src="source(e)" alt="" draggable="false" :style="{ width: '100%', height: '100%', objectFit: e.fit, display: 'block' }" />
                    <svg v-else-if="e.source === 'photo'" viewBox="0 0 100 100" preserveAspectRatio="xMidYMid slice" width="100%" height="100%"><rect width="100" height="100" fill="#e2e8f0" /><text x="50" y="52" text-anchor="middle" dominant-baseline="middle" font-size="34" font-weight="700" fill="#64748b">{{ initials }}</text></svg>
                    <div v-else-if="editing" style="width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; border: 3px dashed #94a3b8; color: #475569; font-size: 18px; background: #f1f5f9aa; box-sizing: border-box; text-align: center">{{ e.source === 'logo' ? 'School logo' : 'Picture / signature' }}</div>
                </template>

                <div v-else-if="e.type === 'qr'" style="width: 100%; height: 100%; padding: 6%; box-sizing: border-box">
                    <QrcodeVue :value="code" :size="300" level="M" render-as="svg" :foreground="e.color" :background="e.bg || '#ffffff'" style="width: 100%; height: 100%; display: block" />
                </div>
            </div>

            <div v-if="layout.borderWidth" :style="{ position: 'absolute', inset: 0, border: `${layout.borderWidth}px solid ${layout.borderColor}`, borderRadius: (square ? 0 : layout.radius) + 'px', pointerEvents: 'none', boxSizing: 'border-box' }"></div>
            <slot />
        </div>
    </div>
</template>

<style>
.idc-face, .idc-face * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.idc-face img { max-width: none; }
</style>

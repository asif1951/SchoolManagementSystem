<script setup>
import { divisions, height, project, width } from '@/lib/bangladesh'

// A dotted map of Bangladesh that sits behind the statistics: lines run from the school to every division.
const lines = divisions.map((d) => {
    const bend = { x: (project.x + d.x) / 2, y: (project.y + d.y) / 2 - Math.abs(project.x - d.x) * 0.25 - 20 }
    return { name: d.name, x: d.x, y: d.y, d: `M${project.x} ${project.y}Q${bend.x} ${bend.y} ${d.x} ${d.y}` }
})
</script>

<template>
    <svg :viewBox="`-30 -30 ${width + 60} ${height + 60}`" preserveAspectRatio="xMidYMid meet" aria-hidden="true">
        <defs>
            <pattern id="bd-dots" width="12" height="12" patternUnits="userSpaceOnUse">
                <circle cx="6" cy="6" r="3.8" fill="#9dbbf5" />
            </pattern>
        </defs>
        <path v-for="d in divisions" :key="d.name" :d="d.d" fill="url(#bd-dots)" fill-opacity="0.55" stroke="#9dbbf5" stroke-opacity="0.7" stroke-width="2" stroke-linejoin="round" />

        <path v-for="l in lines" :key="`l-${l.name}`" :d="l.d" fill="none" stroke="#e8b949" stroke-opacity="0.65" stroke-width="2.5" stroke-dasharray="7 9" class="flow" />
        <circle v-for="l in lines" :key="`c-${l.name}`" :cx="l.x" :cy="l.y" r="5" fill="#e8b949" fill-opacity="0.85" />

        <circle :cx="project.x" :cy="project.y" r="10" fill="#e8b949" class="pulse" />
        <circle :cx="project.x" :cy="project.y" r="10" fill="#e8b949" stroke="#ffffff" stroke-width="3" />
    </svg>
</template>

<style scoped>
.flow { animation: flow 2.4s linear infinite; }
@keyframes flow { to { stroke-dashoffset: -32; } }
.pulse { animation: pulse 2s ease-out infinite; }
@keyframes pulse { from { r: 10px; opacity: 0.7; } to { r: 44px; opacity: 0; } }
@media (prefers-reduced-motion: reduce) { .flow, .pulse { animation: none; } }
</style>

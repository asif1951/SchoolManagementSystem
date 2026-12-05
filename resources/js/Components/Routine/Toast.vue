<script setup>
/** Kept so that the routine pages can say something of their own; the system's one toast shows it. */
import { toast } from '@/toast'

defineExpose({ show: (type, text) => toast(text, type) })
</script>

<template><span hidden /></template>

<script setup>
import { computed } from 'vue'
import { Loader2 } from '@lucide/vue'

const props = defineProps({
  size: {
    type: String,
    default: 'sm',
    validator: (v) => ['xs', 'sm', 'md', 'lg'].includes(v)
  },
  tone: {
    type: String,
    default: 'current',
    validator: (v) => ['current', 'brand', 'muted'].includes(v)
  },
  label: {
    type: String,
    default: ''
  }
})

const SIZE_CLASSES = {
  xs: 'w-3 h-3',
  sm: 'w-3.5 h-3.5',
  md: 'w-4 h-4',
  lg: 'w-5 h-5'
}

const TONE_CLASSES = {
  current: '',
  brand: 'text-brand-400',
  muted: 'text-slate-400'
}

const spinnerClass = computed(() => [
  SIZE_CLASSES[props.size] || SIZE_CLASSES.sm,
  TONE_CLASSES[props.tone] || '',
  'animate-spin shrink-0'
])
</script>

<template>
  <span
    v-if="label"
    class="inline-flex items-center gap-1.5"
    role="status"
    aria-live="polite"
  >
    <Loader2 :class="spinnerClass" aria-hidden="true" />
    <span>{{ label }}</span>
  </span>
  <Loader2 v-else :class="spinnerClass" aria-hidden="true" />
</template>

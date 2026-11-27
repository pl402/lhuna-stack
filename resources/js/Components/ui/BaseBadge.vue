<script setup>
import { computed } from 'vue'

const props = defineProps({
  tone: {
    type: String,
    default: 'neutral',
    validator: (v) => ['neutral', 'brand', 'success', 'warning', 'danger', 'info'].includes(v)
  },
  size: {
    type: String,
    default: 'sm',
    validator: (v) => ['xs', 'sm'].includes(v)
  },
  mono: {
    type: Boolean,
    default: false
  },
  pill: {
    type: Boolean,
    default: false
  },
  dot: {
    type: Boolean,
    default: false
  },
  pulse: {
    type: Boolean,
    default: false
  }
})

const TONE_CLASSES = {
  neutral: 'bg-dark-surface border-dark-border text-slate-400',
  brand: 'bg-brand-500/15 border-brand-500/30 text-brand-300',
  success: 'bg-success-bg/15 border-success-border/30 text-success-fg',
  warning: 'bg-warning-bg/15 border-warning-border/30 text-warning-fg',
  danger: 'bg-danger-bg/15 border-danger-border/35 text-danger-fg',
  info: 'bg-info-bg/15 border-info-border/30 text-info-fg'
}

const DOT_CLASSES = {
  neutral: 'bg-slate-400',
  brand: 'bg-brand-400',
  success: 'bg-success',
  warning: 'bg-warning',
  danger: 'bg-danger',
  info: 'bg-info'
}

const SIZE_CLASSES = {
  xs: 'px-1.5 py-0.5 text-[10px]',
  sm: 'px-2 py-0.5 text-[11px]'
}

const badgeClass = computed(() => [
  'inline-flex items-center gap-1 border font-semibold leading-none shrink-0',
  props.pill ? 'rounded-full' : 'rounded-md',
  props.mono ? 'font-mono' : '',
  SIZE_CLASSES[props.size] || SIZE_CLASSES.sm,
  TONE_CLASSES[props.tone] || TONE_CLASSES.neutral
])
</script>

<template>
  <span :class="badgeClass">
    <span
      v-if="dot"
      class="w-1.5 h-1.5 rounded-full shrink-0"
      :class="[DOT_CLASSES[tone] || DOT_CLASSES.neutral, pulse ? 'animate-pulse' : '']"
      aria-hidden="true"
    ></span>
    <slot />
  </span>
</template>

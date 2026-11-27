<script setup>
import { computed } from 'vue'
import LoadingSpinner from './LoadingSpinner.vue'

const props = defineProps({
  variant: {
    type: String,
    default: 'secondary',
    validator: (v) => ['primary', 'secondary', 'ghost', 'danger', 'success'].includes(v)
  },
  solid: {
    type: Boolean,
    default: false
  },
  size: {
    type: String,
    default: 'sm',
    validator: (v) => ['xs', 'sm', 'md'].includes(v)
  },
  type: {
    type: String,
    default: 'button'
  },
  loading: {
    type: Boolean,
    default: false
  },
  disabled: {
    type: Boolean,
    default: false
  },
  iconOnly: {
    type: Boolean,
    default: false
  },
  block: {
    type: Boolean,
    default: false
  }
})

const ICON_SIZE_CLASSES = {
  xs: 'p-1',
  sm: 'p-1.5',
  md: 'p-2'
}

const TEXT_SIZE_CLASSES = {
  xs: 'px-2 py-1 text-[11px] gap-1',
  sm: 'px-3 py-1.5 text-xs gap-1.5',
  md: 'px-4 py-2 text-xs font-semibold gap-2'
}

const variantClasses = computed(() => {
  if (props.variant === 'primary') {
    return 'bg-brand-500 hover:bg-brand-400 active:scale-95 disabled:active:scale-100 text-on-brand border-transparent font-semibold shadow-sm'
  }
  if (props.variant === 'secondary') {
    return 'bg-dark-base/70 hover:bg-dark-surface text-slate-200 hover:text-slate-50 border-dark-border hover:border-brand-500/40'
  }
  if (props.variant === 'ghost') {
    return 'bg-transparent border-transparent text-slate-400 hover:text-slate-100 hover:bg-dark-base/70 hover:border-dark-border'
  }
  if (props.variant === 'danger') {
    return props.solid
      ? 'bg-danger hover:bg-danger/90 text-on-danger border-transparent font-semibold shadow-sm'
      : 'bg-danger-bg/15 hover:bg-danger-bg/25 border-danger-border/35 text-danger-fg'
  }
  if (props.variant === 'success') {
    return props.solid
      ? 'bg-success hover:bg-success/90 text-on-success border-transparent font-semibold shadow-sm'
      : 'bg-success-bg/15 hover:bg-success-bg/25 border-success-border/35 text-success-fg'
  }
  return ''
})

const sizeClasses = computed(() => {
  if (props.iconOnly) {
    return ['touch-target', ICON_SIZE_CLASSES[props.size] || ICON_SIZE_CLASSES.sm]
  }
  return TEXT_SIZE_CLASSES[props.size] || TEXT_SIZE_CLASSES.sm
})
</script>

<template>
  <button
    :type="type"
    :disabled="disabled || loading"
    class="inline-flex items-center justify-center font-medium border rounded-lg transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500/35 disabled:opacity-45 disabled:cursor-not-allowed shrink-0"
    :class="[variantClasses, sizeClasses, block ? 'w-full' : '']"
  >
    <LoadingSpinner v-if="loading" :size="size === 'xs' ? 'xs' : 'sm'" />
    <slot />
  </button>
</template>

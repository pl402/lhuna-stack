<script setup>
import { computed, ref } from 'vue'

defineOptions({ inheritAttrs: false })

const props = defineProps({
  modelValue: {
    type: [String, Number],
    default: ''
  },
  size: {
    type: String,
    default: 'sm',
    validator: (v) => ['xs', 'sm', 'md'].includes(v)
  },
  surface: {
    type: String,
    default: 'base',
    validator: (v) => ['base', 'surface'].includes(v)
  },
  disabled: {
    type: Boolean,
    default: false
  },
  block: {
    type: Boolean,
    default: true
  }
})

const emit = defineEmits(['update:modelValue', 'change'])

const selectRef = ref(null)

const SIZE_CLASSES = {
  xs: 'px-2 py-1 text-[11px]',
  sm: 'px-2.5 py-1.5 text-xs',
  md: 'px-3 py-2 text-sm'
}

const SURFACE_CLASSES = {
  base: 'bg-dark-base',
  surface: 'bg-dark-surface'
}

const controlClass = computed(() => [
  props.block ? 'w-full' : 'w-auto',
  'rounded-lg border border-dark-border text-slate-100 transition',
  'focus:outline-none focus:border-brand-500 focus-visible:ring-2 focus-visible:ring-brand-500/30',
  'disabled:opacity-55 disabled:cursor-not-allowed',
  SIZE_CLASSES[props.size] || SIZE_CLASSES.sm,
  SURFACE_CLASSES[props.surface] || SURFACE_CLASSES.base
])

function onChange(event) {
  emit('update:modelValue', event.target.value)
  emit('change', event)
}

function focus() {
  selectRef.value?.focus()
}

defineExpose({ focus, selectRef })
</script>

<template>
  <select
    ref="selectRef"
    v-bind="$attrs"
    :value="modelValue"
    :disabled="disabled"
    :class="controlClass"
    @change="onChange"
  >
    <slot />
  </select>
</template>

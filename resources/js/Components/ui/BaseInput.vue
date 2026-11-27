<script setup>
import { computed, ref } from 'vue'

defineOptions({ inheritAttrs: false })

const props = defineProps({
  modelValue: {
    type: [String, Number],
    default: ''
  },
  type: {
    type: String,
    default: 'text'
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
  mono: {
    type: Boolean,
    default: false
  },
  multiline: {
    type: Boolean,
    default: false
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

const emit = defineEmits(['update:modelValue'])

const inputRef = ref(null)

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
  props.block ? 'w-full' : 'min-w-0',
  'rounded-lg border border-dark-border text-slate-100 placeholder:text-slate-500 transition',
  'focus:outline-none focus:border-brand-500 focus-visible:ring-2 focus-visible:ring-brand-500/30',
  'disabled:opacity-55 disabled:cursor-not-allowed',
  SIZE_CLASSES[props.size] || SIZE_CLASSES.sm,
  SURFACE_CLASSES[props.surface] || SURFACE_CLASSES.base,
  props.mono ? 'font-mono' : ''
])

function onInput(event) {
  const val = event.target.value
  emit('update:modelValue', props.type === 'number' && val !== '' ? Number(val) : val)
}

function focus() {
  inputRef.value?.focus()
}

defineExpose({ focus, inputRef })
</script>

<template>
  <textarea
    v-if="multiline"
    ref="inputRef"
    v-bind="$attrs"
    :value="modelValue"
    :disabled="disabled"
    :class="controlClass"
    @input="onInput"
  ></textarea>
  <input
    v-else
    ref="inputRef"
    v-bind="$attrs"
    :type="type"
    :value="modelValue"
    :disabled="disabled"
    :class="controlClass"
    @input="onInput"
  />
</template>

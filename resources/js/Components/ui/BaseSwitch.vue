<script setup>
const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false
  },
  disabled: {
    type: Boolean,
    default: false
  },
  ariaLabel: {
    type: String,
    default: ''
  }
})

const emit = defineEmits(['update:modelValue'])

function toggle() {
  if (props.disabled) return
  emit('update:modelValue', !props.modelValue)
}
</script>

<template>
  <button
    type="button"
    role="switch"
    :aria-checked="modelValue ? 'true' : 'false'"
    :aria-label="ariaLabel || undefined"
    :disabled="disabled"
    @click="toggle"
    class="relative inline-flex h-5 w-9 shrink-0 rounded-full border transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500/35 disabled:opacity-45 disabled:cursor-not-allowed"
    :class="modelValue ? 'bg-brand-500 border-brand-400' : 'bg-dark-surface border-dark-border'"
  >
    <span
      class="absolute top-0.5 left-0.5 h-3.5 w-3.5 rounded-full bg-white transition-transform"
      :class="modelValue ? 'translate-x-4' : ''"
    ></span>
  </button>
</template>

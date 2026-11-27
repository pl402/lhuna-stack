<script setup>
const props = defineProps({
  modelValue: {
    type: [String, Number, Boolean],
    required: true
  },
  items: {
    type: Array,
    default: () => []
  },
  size: {
    type: String,
    default: 'sm',
    validator: (v) => ['xs', 'sm'].includes(v)
  },
  surface: {
    type: String,
    default: 'base',
    validator: (v) => ['base', 'surface'].includes(v)
  },
  ariaLabel: {
    type: String,
    default: ''
  },
  responsiveLabels: {
    type: Boolean,
    default: false
  }
})

const emit = defineEmits(['update:modelValue', 'change'])

function selectTab(item) {
  if (item.disabled) return
  if (item.value !== props.modelValue) {
    emit('update:modelValue', item.value)
  }
  emit('change', item.value)
}
</script>

<template>
  <div
    role="tablist"
    :aria-label="ariaLabel || undefined"
    class="inline-flex flex-wrap items-center gap-0.5 p-0.5 rounded-lg border border-dark-border shrink-0"
    :class="surface === 'surface' ? 'bg-dark-surface' : 'bg-dark-base/80'"
  >
    <button
      v-for="item in items"
      :key="item.value"
      type="button"
      role="tab"
      :aria-selected="modelValue === item.value ? 'true' : 'false'"
      :disabled="Boolean(item.disabled)"
      :title="item.title || undefined"
      class="inline-flex items-center gap-1.5 rounded-md font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500/35 disabled:opacity-45 disabled:cursor-not-allowed"
      :class="[
        size === 'xs' ? 'px-2 py-1 text-[11px]' : 'px-2.5 py-1 text-xs',
        modelValue === item.value
          ? 'bg-brand-500 text-on-brand shadow-sm'
          : 'text-slate-400 hover:text-slate-100'
      ]"
      @click="selectTab(item)"
    >
      <component :is="item.icon" v-if="item.icon" class="w-3 h-3 shrink-0" aria-hidden="true" />
      <span :class="responsiveLabels && item.icon ? 'hidden lg:inline' : ''">{{ item.label }}</span>
      <span
        v-if="item.dot"
        class="w-1.5 h-1.5 rounded-full animate-pulse shrink-0"
        :class="modelValue === item.value ? 'bg-on-brand' : 'bg-success'"
        :title="item.dotTitle || undefined"
      ></span>
      <span
        v-else-if="item.badge !== undefined && item.badge !== null && item.badge !== ''"
        class="px-1 rounded text-[10px] font-mono leading-tight"
        :class="modelValue === item.value ? 'bg-on-brand/20 text-on-brand' : 'bg-dark-elevated text-slate-400'"
      >
        {{ item.badge }}
      </span>
    </button>
  </div>
</template>

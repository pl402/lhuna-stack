<script setup>
defineProps({
  icon: {
    type: [Object, Function],
    default: null
  },
  title: {
    type: String,
    default: ''
  },
  description: {
    type: String,
    default: ''
  },
  variant: {
    type: String,
    default: 'plain',
    validator: (v) => ['dashed', 'plain', 'compact'].includes(v)
  }
})
</script>

<template>
  <div
    :class="
      variant === 'dashed'
        ? 'rounded-xl border border-dashed border-dark-border p-4 text-center space-y-2'
        : variant === 'compact'
          ? 'px-3 py-2 text-xs text-slate-400 flex flex-col items-start gap-1'
          : 'flex flex-col items-center justify-center p-6 text-center gap-2'
    "
  >
    <slot name="icon">
      <component
        :is="icon"
        v-if="icon"
        :class="
          variant === 'dashed'
            ? 'w-5 h-5 text-brand-400/80 mx-auto shrink-0'
            : 'w-6 h-6 text-slate-500 shrink-0'
        "
        aria-hidden="true"
      />
    </slot>

    <div v-if="title || description || $slots.default" class="space-y-0.5">
      <p
        v-if="title"
        :class="
          variant === 'compact'
            ? 'text-xs text-slate-400'
            : 'text-xs font-medium text-slate-200'
        "
      >
        {{ title }}
      </p>
      <p
        v-if="description"
        :class="
          variant === 'compact'
            ? 'text-[11px] text-slate-500'
            : 'text-[11px] text-slate-400'
        "
      >
        {{ description }}
      </p>
      <slot />
    </div>

    <div v-if="$slots.action" :class="variant === 'dashed' ? 'pt-0.5' : 'pt-1'">
      <slot name="action" />
    </div>
  </div>
</template>

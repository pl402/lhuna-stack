<script setup>
import { computed, onBeforeUnmount, shallowRef, watch } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { useTheme } from '@/themes/lhunaTheme.js'

defineProps({
  orbSize: {
    type: String,
    default: 'w-72 h-72'
  },
  orbBlur: {
    type: String,
    default: 'blur-[90px]'
  },
  orbOpacity: {
    type: String,
    default: 'group-hover:opacity-10'
  },
  tag: {
    type: String,
    default: 'div'
  },
  rounded: {
    type: String,
    default: 'rounded-xl'
  },
  shadow: {
    type: String,
    default: 'shadow-lg shadow-black/20'
  }
})

const page = usePage()
const { themeState } = useTheme()
const cardRef = shallowRef(null)
const mouseX = shallowRef('50%')
const mouseY = shallowRef('50%')

const showOrbs = computed(() => page.props.themeOrbs !== false && themeState.orbs)

let rafId = null
let pendingClientX = 0
let pendingClientY = 0

function cancelPendingFrame() {
  if (rafId !== null) {
    cancelAnimationFrame(rafId)
    rafId = null
  }
}

function resolveCardElement() {
  const target = cardRef.value
  if (!target) return null
  if (target instanceof HTMLElement) return target
  return target.$el instanceof HTMLElement ? target.$el : null
}

function handleMouseMove(event) {
  if (!showOrbs.value || !cardRef.value) return
  pendingClientX = event.clientX
  pendingClientY = event.clientY
  if (rafId !== null) return

  rafId = requestAnimationFrame(() => {
    rafId = null
    if (!showOrbs.value) return
    const el = resolveCardElement()
    if (!el) return
    const rect = el.getBoundingClientRect()
    mouseX.value = `${pendingClientX - rect.left}px`
    mouseY.value = `${pendingClientY - rect.top}px`
  })
}

watch(showOrbs, (enabled) => {
  if (!enabled) cancelPendingFrame()
})

onBeforeUnmount(() => {
  cancelPendingFrame()
})
</script>

<template>
  <component
    :is="tag"
    ref="cardRef"
    @mousemove="handleMouseMove"
    :class="[
      'relative overflow-hidden bg-dark-surface border border-dark-border hover:border-brand-500/50 transition-colors duration-300 group',
      rounded,
      shadow
    ]"
    :style="showOrbs ? { '--card-mouse-x': mouseX, '--card-mouse-y': mouseY } : undefined"
  >
    <div
      v-if="showOrbs"
      :class="[
        'absolute bg-brand-500 rounded-full transition-opacity duration-500 pointer-events-none -translate-x-1/2 -translate-y-1/2 opacity-0',
        orbSize,
        orbBlur,
        orbOpacity
      ]"
      :style="{ left: 'var(--card-mouse-x)', top: 'var(--card-mouse-y)' }"
    ></div>

    <slot name="overlay" />

    <div class="relative z-10 h-full w-full">
      <slot />
    </div>
  </component>
</template>

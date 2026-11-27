<script setup>
import { computed, nextTick, onUnmounted, ref, watch } from 'vue'

defineOptions({
  inheritAttrs: false
})

const FOCUSABLE_SELECTOR =
  'button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'

const props = defineProps({
  open: {
    type: Boolean,
    default: false
  },
  anchor: {
    type: Object,
    default: () => ({ left: 12, bottom: 64 })
  },
  placement: {
    type: String,
    default: 'top',
    validator: (v) => ['top', 'bottom'].includes(v)
  },
  role: {
    type: String,
    default: 'menu',
    validator: (v) => ['menu', 'dialog'].includes(v)
  },
  ariaLabel: {
    type: String,
    default: ''
  },
  ignoreSelector: {
    type: String,
    default: ''
  },
  panelClass: {
    type: String,
    default: ''
  }
})

const emit = defineEmits(['update:open', 'close'])

const popoverRef = ref(null)
let listenersAttached = false
let previousActiveElement = null
let restoreFocusOnClose = false

const positionStyle = computed(() => {
  const left = `${props.anchor?.left ?? 12}px`
  if (props.placement === 'bottom' || (props.anchor && 'top' in props.anchor && !('bottom' in props.anchor))) {
    return {
      left,
      top: `${props.anchor?.top ?? 56}px`
    }
  }
  return {
    left,
    bottom: `${props.anchor?.bottom ?? 64}px`
  }
})

function getFocusableElements() {
  const el = popoverRef.value
  if (!el) return []
  return Array.from(el.querySelectorAll(FOCUSABLE_SELECTOR)).filter(
    (node) => node instanceof HTMLElement && node.offsetParent !== null
  )
}

function getMenuItems() {
  const el = popoverRef.value
  if (!el) return []
  const explicit = Array.from(el.querySelectorAll('[role="menuitem"]:not([disabled])')).filter(
    (node) => node instanceof HTMLElement && node.offsetParent !== null
  )
  if (explicit.length > 0) return explicit
  return Array.from(el.querySelectorAll('button:not([disabled]), a[href]')).filter(
    (node) => node instanceof HTMLElement && node.offsetParent !== null
  )
}

function restorePreviousFocus() {
  const target = previousActiveElement
  previousActiveElement = null
  restoreFocusOnClose = false
  if (target instanceof HTMLElement && target.isConnected) {
    target.focus({ preventScroll: true })
  }
}

function closePopover(shouldRestoreFocus = false) {
  if (!props.open) return
  restoreFocusOnClose = shouldRestoreFocus
  emit('update:open', false)
  emit('close')
}

function onKeydown(event) {
  if (event.key === 'Escape') {
    event.preventDefault()
    event.stopPropagation()
    closePopover(true)
    return
  }

  if (props.role === 'menu' && ['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
    const items = getMenuItems()
    if (items.length === 0) return
    event.preventDefault()
    const currentIndex = items.indexOf(document.activeElement)
    let nextIndex = 0
    if (event.key === 'ArrowDown') {
      nextIndex = currentIndex >= 0 ? (currentIndex + 1) % items.length : 0
    } else if (event.key === 'ArrowUp') {
      nextIndex = currentIndex >= 0 ? (currentIndex - 1 + items.length) % items.length : items.length - 1
    } else if (event.key === 'Home') {
      nextIndex = 0
    } else if (event.key === 'End') {
      nextIndex = items.length - 1
    }
    items[nextIndex]?.focus()
  }
}

function onPointerDown(event) {
  const el = popoverRef.value
  if (!el || el.contains(event.target)) return
  if (props.ignoreSelector && event.target instanceof Element && event.target.closest(props.ignoreSelector)) {
    return
  }
  closePopover(false)
}

function attachListeners() {
  if (listenersAttached || typeof window === 'undefined') return
  window.addEventListener('keydown', onKeydown, true)
  window.addEventListener('pointerdown', onPointerDown, true)
  listenersAttached = true
}

function detachListeners() {
  if (!listenersAttached || typeof window === 'undefined') return
  window.removeEventListener('keydown', onKeydown, true)
  window.removeEventListener('pointerdown', onPointerDown, true)
  listenersAttached = false
}

watch(
  () => props.open,
  async (isOpen, wasOpen) => {
    if (isOpen) {
      previousActiveElement = typeof document !== 'undefined' ? document.activeElement : null
      restoreFocusOnClose = false
      attachListeners()
      await nextTick()
      const el = popoverRef.value
      if (!el) return
      const preferred =
        el.querySelector('[autofocus]') ||
        (props.role === 'menu' ? getMenuItems()[0] : getFocusableElements()[0]) ||
        el
      if (preferred instanceof HTMLElement) {
        preferred.focus({ preventScroll: true })
      }
    } else {
      const focusWasInside =
        typeof document !== 'undefined' &&
        popoverRef.value &&
        popoverRef.value.contains(document.activeElement)
      detachListeners()
      if (wasOpen && (restoreFocusOnClose || focusWasInside)) {
        await nextTick()
        restorePreviousFocus()
      } else {
        previousActiveElement = null
        restoreFocusOnClose = false
      }
    }
  },
  { immediate: true }
)

onUnmounted(() => {
  detachListeners()
})
</script>

<template>
  <Teleport to="body">
    <Transition :name="placement === 'bottom' ? 'drawer-drop' : 'popover-up'">
      <div
        v-if="open"
        ref="popoverRef"
        v-scroll-shadow
        tabindex="-1"
        :role="role"
        :aria-label="ariaLabel || undefined"
        class="fixed z-popover focus:outline-none"
        :class="panelClass"
        :style="positionStyle"
        v-bind="$attrs"
      >
        <slot :close="() => closePopover(true)" />
      </div>
    </Transition>
  </Teleport>
</template>

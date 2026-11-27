<script setup>
import { CheckCircle2, AlertTriangle, Info, XCircle, X } from '@lucide/vue'
import { useToast } from '@/composables/useToast.js'

const { toasts, dismiss } = useToast()

const GROUP_STYLES = {
  main: {
    bar: 'bg-success',
    title: 'text-success-fg',
    icon: CheckCircle2
  },
  success: {
    bar: 'bg-success',
    title: 'text-success-fg',
    icon: CheckCircle2
  },
  error: {
    bar: 'bg-danger',
    title: 'text-danger-fg',
    icon: XCircle
  },
  alert: {
    bar: 'bg-warning',
    title: 'text-warning-fg',
    icon: AlertTriangle
  },
  info: {
    bar: 'bg-info',
    title: 'text-info-fg',
    icon: Info
  }
}

function resolveStyle(group) {
  return GROUP_STYLES[group] || GROUP_STYLES.info
}
</script>

<template>
  <div
    class="fixed inset-x-0 top-0 sm:inset-auto sm:top-4 sm:right-4 z-toast flex flex-col items-end gap-2.5 p-4 pointer-events-none max-w-sm w-full"
    aria-live="polite"
    aria-atomic="false"
  >
    <TransitionGroup name="toast-slide">
      <div
        v-for="item in toasts"
        :key="item.id"
        role="status"
        class="pointer-events-auto w-full flex items-stretch overflow-hidden bg-dark-surface border border-dark-border rounded-xl shadow-xl surface-glass"
      >
        <div
          class="flex items-center justify-center w-10 shrink-0 text-white"
          :class="resolveStyle(item.group).bar"
        >
          <component :is="resolveStyle(item.group).icon" class="w-4 h-4" aria-hidden="true" />
        </div>
        <div class="flex-1 min-w-0 px-3 py-2.5 flex items-start justify-between gap-2">
          <div class="min-w-0">
            <p
              v-if="item.title"
              class="text-xs font-semibold leading-tight"
              :class="resolveStyle(item.group).title"
            >
              {{ item.title }}
            </p>
            <p v-if="item.text" class="text-xs text-slate-300 mt-0.5 break-words">
              {{ item.text }}
            </p>
          </div>
          <button
            type="button"
            class="touch-target -mr-1 -mt-1 p-1 rounded-md text-slate-400 hover:text-slate-100 hover:bg-dark-elevated transition"
            aria-label="Cerrar notificación"
            @click="dismiss(item.id)"
          >
            <X class="w-3.5 h-3.5" aria-hidden="true" />
          </button>
        </div>
      </div>
    </TransitionGroup>
  </div>
</template>

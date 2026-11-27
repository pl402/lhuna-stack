<script setup>
import { computed, ref, useId } from 'vue'
import { X } from '@lucide/vue'
import BaseButton from '@/Components/ui/BaseButton.vue'
import { useTopLayerDialog } from '@/composables/useTopLayerDialog.js'

const props = defineProps({
  open: {
    type: Boolean,
    default: false
  },
  ariaLabelledby: {
    type: String,
    default: ''
  },
  ariaLabel: {
    type: String,
    default: ''
  },
  title: {
    type: String,
    default: ''
  },
  subtitle: {
    type: String,
    default: ''
  },
  showClose: {
    type: Boolean,
    default: true
  },
  closeLabel: {
    type: String,
    default: 'Cerrar'
  },
  preventClose: {
    type: Boolean,
    default: false
  },
  variant: {
    type: String,
    default: 'center',
    validator: (v) => ['center', 'top', 'lightbox'].includes(v)
  },
  maxWidth: {
    type: String,
    default: '2xl',
    validator: (v) => ['sm', 'md', 'lg', 'xl', '2xl', '3xl', '4xl', '5xl'].includes(v)
  },
  panelClass: {
    type: String,
    default: ''
  }
})

const emit = defineEmits(['update:open', 'open', 'close'])

const MAX_WIDTH_CLASSES = {
  sm: 'sm:max-w-sm',
  md: 'sm:max-w-md',
  lg: 'sm:max-w-lg',
  xl: 'sm:max-w-xl',
  '2xl': 'sm:max-w-2xl',
  '3xl': 'sm:max-w-3xl',
  '4xl': 'sm:max-w-4xl',
  '5xl': 'sm:max-w-5xl'
}

const dialogRef = ref(null)
const generatedTitleId = useId()

const resolvedLabelledby = computed(() => {
  if (props.ariaLabelledby) return props.ariaLabelledby
  if (props.title) return generatedTitleId
  return ''
})

const resolvedPanelClass = computed(() => {
  if (props.panelClass) return props.panelClass
  return [
    'w-[calc(100vw-2rem)] bg-dark-surface border border-dark-border rounded-2xl shadow-2xl text-slate-100',
    MAX_WIDTH_CLASSES[props.maxWidth] || MAX_WIDTH_CLASSES['2xl']
  ].join(' ')
})

const {
  requestClose,
  onDialogClose,
  onDialogCancel,
  onPointerDown,
  onPointerUp
} = useTopLayerDialog(dialogRef, () => props.open, {
  preventClose: () => props.preventClose,
  onOpen: () => emit('open'),
  onClose: () => {
    emit('update:open', false)
    emit('close')
  }
})

defineExpose({
  close: requestClose,
  dialogRef
})
</script>

<template>
  <dialog
    ref="dialogRef"
    role="dialog"
    aria-modal="true"
    :closedby="preventClose ? 'none' : 'any'"
    :aria-labelledby="resolvedLabelledby || undefined"
    :aria-label="!resolvedLabelledby && ariaLabel ? ariaLabel : undefined"
    class="base-dialog p-0 overflow-hidden"
    :class="[`base-dialog--${variant}`, resolvedPanelClass]"
    @close="onDialogClose"
    @cancel.prevent="onDialogCancel"
    @pointerdown="onPointerDown"
    @pointerup="onPointerUp"
  >
    <div
      v-if="$slots.header || title"
      class="flex items-center justify-between gap-3 px-4 py-3 border-b border-dark-border"
    >
      <slot name="header" :title-id="resolvedLabelledby" :close="requestClose">
        <div class="min-w-0">
          <h2 :id="resolvedLabelledby" class="text-sm font-semibold text-slate-100 truncate">
            {{ title }}
          </h2>
          <p v-if="subtitle" class="text-xs text-slate-400 mt-0.5">{{ subtitle }}</p>
        </div>
      </slot>
      <BaseButton
        v-if="showClose"
        variant="ghost"
        size="sm"
        icon-only
        :disabled="preventClose"
        :aria-label="closeLabel"
        title="Cerrar (Esc)"
        @click="requestClose"
      >
        <X class="w-4 h-4" />
      </BaseButton>
    </div>

    <slot :close="requestClose" />

    <div v-if="$slots.footer" class="px-4 py-3 border-t border-dark-border">
      <slot name="footer" :close="requestClose" />
    </div>
  </dialog>
</template>

<style scoped>
.base-dialog {
  opacity: 0;
  transition-property: opacity, transform, display, overlay;
  transition-duration: 0.22s;
  transition-timing-function: cubic-bezier(0.16, 1, 0.3, 1);
  transition-behavior: allow-discrete;
}

.base-dialog--center {
  margin: auto;
}

.base-dialog--top {
  margin: 10dvh auto auto;
}

.base-dialog--lightbox {
  margin: auto;
}

@media (prefers-reduced-motion: no-preference) {
  .base-dialog--center {
    transform: translateY(8px) scale(0.96);
  }

  .base-dialog--top {
    transform: translateY(-10px) scale(0.97);
  }

  .base-dialog--lightbox {
    transform: scale(0.95);
  }
}

.base-dialog[open]:where(:not([data-closing])) {
  opacity: 1;
}

@starting-style {
  .base-dialog[open]:where(:not([data-closing])) {
    opacity: 0;
  }
}

@media (prefers-reduced-motion: no-preference) {
  .base-dialog[open]:where(:not([data-closing])) {
    transform: none;
  }

  @starting-style {
    .base-dialog--center[open]:where(:not([data-closing])) {
      transform: translateY(8px) scale(0.96);
    }

    .base-dialog--top[open]:where(:not([data-closing])) {
      transform: translateY(-10px) scale(0.97);
    }

    .base-dialog--lightbox[open]:where(:not([data-closing])) {
      transform: scale(0.95);
    }
  }
}

.base-dialog:modal {
  overscroll-behavior: contain;
}

.base-dialog::backdrop {
  overflow: hidden;
  overscroll-behavior: contain;
  background-color: rgb(var(--color-overlay-backdrop) / 0);
  backdrop-filter: blur(0px);
  transition-property: background-color, backdrop-filter, display, overlay;
  transition-duration: 0.22s;
  transition-timing-function: ease-out;
  transition-behavior: allow-discrete;
}

.base-dialog[open]:where(:not([data-closing]))::backdrop {
  background-color: rgb(var(--color-overlay-backdrop) / 0.72);
  backdrop-filter: blur(4px);
}

.base-dialog--lightbox[open]:where(:not([data-closing]))::backdrop {
  background-color: rgb(var(--color-overlay-backdrop) / 0.85);
  backdrop-filter: blur(6px);
}

@starting-style {
  .base-dialog[open]:where(:not([data-closing]))::backdrop {
    background-color: rgb(var(--color-overlay-backdrop) / 0);
    backdrop-filter: blur(0px);
  }
}

@media (prefers-reduced-motion: reduce) {
  .base-dialog,
  .base-dialog::backdrop {
    transition-duration: 0.1s;
  }
}
</style>

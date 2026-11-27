<script setup>
import { ref } from 'vue'
import { ChevronDown } from '@lucide/vue'
import BaseButton from '@/Components/ui/BaseButton.vue'
import BasePopover from '@/Components/ui/BasePopover.vue'

const props = defineProps({
  label: {
    type: String,
    default: 'Opciones'
  },
  items: {
    type: Array,
    default: () => []
  },
  variant: {
    type: String,
    default: 'secondary'
  },
  size: {
    type: String,
    default: 'sm'
  },
  placement: {
    type: String,
    default: 'bottom',
    validator: (v) => ['top', 'bottom'].includes(v)
  },
  disabled: {
    type: Boolean,
    default: false
  }
})

const emit = defineEmits(['select'])

const triggerRef = ref(null)
const isOpen = ref(false)
const anchor = ref({ left: 12, top: 56 })

function updateAnchor() {
  const el = triggerRef.value
  if (!el || typeof window === 'undefined') return
  const rect = el.getBoundingClientRect()
  const left = Math.max(8, Math.min(rect.left, window.innerWidth - 224))
  if (props.placement === 'top') {
    anchor.value = {
      left,
      bottom: Math.max(8, window.innerHeight - rect.top + 6)
    }
  } else {
    anchor.value = {
      left,
      top: Math.max(8, rect.bottom + 6)
    }
  }
}

function toggleMenu() {
  if (props.disabled) return
  if (!isOpen.value) {
    updateAnchor()
    isOpen.value = true
  } else {
    isOpen.value = false
  }
}

function handleItemClick(item, close) {
  if (item?.disabled) return
  if (typeof item?.onClick === 'function') {
    item.onClick(item)
  }
  emit('select', item)
  close()
}
</script>

<template>
  <div ref="triggerRef" class="inline-block text-left">
    <BaseButton
      data-menu-trigger="true"
      :variant="variant"
      :size="size"
      :disabled="disabled"
      aria-haspopup="menu"
      :aria-expanded="isOpen"
      @click="toggleMenu"
    >
      <span>{{ label }}</span>
      <ChevronDown
        class="w-3.5 h-3.5 transition-transform duration-150"
        :class="isOpen ? 'rotate-180' : ''"
        aria-hidden="true"
      />
    </BaseButton>

    <BasePopover
      v-model:open="isOpen"
      :anchor="anchor"
      :placement="placement"
      role="menu"
      :aria-label="label"
      ignore-selector="[data-menu-trigger='true']"
      panel-class="w-52 rounded-xl border border-dark-border bg-dark-elevated p-1 shadow-xl"
    >
      <template #default="{ close }">
        <slot :close="close">
          <button
            v-for="(item, index) in items"
            :key="item.value ?? item.label ?? index"
            type="button"
            role="menuitem"
            :disabled="item.disabled"
            class="flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-xs font-medium text-left transition-colors disabled:opacity-45 disabled:cursor-not-allowed"
            :class="
              item.danger
                ? 'text-danger-fg hover:bg-danger-bg/15 focus-visible:bg-danger-bg/15'
                : 'text-slate-200 hover:bg-dark-surface hover:text-slate-100 focus-visible:bg-dark-surface'
            "
            @click="handleItemClick(item, close)"
          >
            <component
              :is="item.icon"
              v-if="item.icon"
              class="w-4 h-4 shrink-0 opacity-85"
              aria-hidden="true"
            />
            <span class="truncate">{{ item.label }}</span>
          </button>
        </slot>
      </template>
    </BasePopover>
  </div>
</template>

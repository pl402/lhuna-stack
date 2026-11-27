<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { ChevronsUpDown, Plus, X } from '@lucide/vue'

const props = defineProps({
  modelValue: {
    type: Array,
    default: () => []
  },
  options: {
    type: Array,
    default: () => []
  },
  placeholder: {
    type: String,
    default: 'Selecciona opciones...'
  },
  disabled: {
    type: Boolean,
    default: false
  }
})

const emit = defineEmits(['update:modelValue'])

const rootRef = ref(null)
const inputRef = ref(null)
const isOpen = ref(false)
const query = ref('')
const activeIndex = ref(-1)

function getOptionLabel(option) {
  if (option == null) return ''
  if (typeof option === 'object') return String(option.name ?? option.label ?? '')
  return String(option)
}

function getOptionValue(option) {
  if (option == null) return ''
  if (typeof option === 'object') return option.value ?? option.id ?? option.name ?? ''
  return option
}

const selectedItems = computed(() => (Array.isArray(props.modelValue) ? props.modelValue : []))

const availableOptions = computed(() => {
  const selectedKeys = new Set(selectedItems.value.map((item) => getOptionValue(item)))
  const normalizedQuery = query.value.toLowerCase().replace(/\s+/g, '')
  const source = Array.isArray(props.options) ? props.options : []

  return source.filter((opt) => {
    if (selectedKeys.has(getOptionValue(opt))) return false
    if (normalizedQuery === '') return true
    return getOptionLabel(opt).toLowerCase().replace(/\s+/g, '').includes(normalizedQuery)
  })
})

function openDropdown() {
  if (props.disabled) return
  isOpen.value = true
  activeIndex.value = availableOptions.value.findIndex((opt) => !opt?.disabled)
}

function closeDropdown() {
  isOpen.value = false
  activeIndex.value = -1
}

function toggleDropdown() {
  if (props.disabled) return
  if (isOpen.value) {
    closeDropdown()
  } else {
    openDropdown()
    inputRef.value?.focus()
  }
}

function addTag(option) {
  if (props.disabled || option?.disabled) return
  const optKey = getOptionValue(option)
  if (selectedItems.value.some((item) => getOptionValue(item) === optKey)) return
  emit('update:modelValue', [...selectedItems.value, option])
  query.value = ''
  activeIndex.value = availableOptions.value.findIndex((opt) => !opt?.disabled)
}

function removeTag(option) {
  if (props.disabled) return
  const targetKey = getOptionValue(option)
  emit(
    'update:modelValue',
    selectedItems.value.filter((item) => getOptionValue(item) !== targetKey)
  )
}

function onInput(event) {
  query.value = event.target.value
  if (!isOpen.value) {
    isOpen.value = true
  }
  activeIndex.value = availableOptions.value.findIndex((opt) => !opt?.disabled)
}

function moveHighlight(step) {
  const list = availableOptions.value
  if (list.length === 0) return
  let idx = activeIndex.value
  for (let i = 0; i < list.length; i++) {
    idx = (idx + step + list.length) % list.length
    if (!list[idx]?.disabled) {
      activeIndex.value = idx
      return
    }
  }
}

function onKeydown(event) {
  if (props.disabled) return
  if (event.key === 'ArrowDown') {
    event.preventDefault()
    if (!isOpen.value) {
      openDropdown()
      return
    }
    moveHighlight(1)
  } else if (event.key === 'ArrowUp') {
    event.preventDefault()
    if (!isOpen.value) {
      openDropdown()
      return
    }
    moveHighlight(-1)
  } else if (event.key === 'Enter' && isOpen.value) {
    const candidate = availableOptions.value[activeIndex.value]
    if (candidate && !candidate.disabled) {
      event.preventDefault()
      addTag(candidate)
    }
  } else if (event.key === 'Backspace' && query.value === '' && selectedItems.value.length > 0) {
    const last = selectedItems.value[selectedItems.value.length - 1]
    removeTag(last)
  } else if (event.key === 'Escape' && isOpen.value) {
    event.preventDefault()
    closeDropdown()
  }
}

function handlePointerDownOutside(event) {
  if (rootRef.value && !rootRef.value.contains(event.target)) {
    closeDropdown()
  }
}

onMounted(() => {
  document.addEventListener('pointerdown', handlePointerDownOutside)
})

onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', handlePointerDownOutside)
})

function focus() {
  inputRef.value?.focus()
}

defineExpose({ focus })
</script>

<template>
  <div ref="rootRef" class="mt-1">
    <div class="relative">
      <input
        ref="inputRef"
        type="text"
        role="combobox"
        :aria-expanded="isOpen"
        aria-autocomplete="list"
        :value="query"
        :placeholder="placeholder"
        :disabled="disabled"
        class="w-full rounded-lg border border-dark-border bg-dark-base pl-3 pr-9 py-2 text-sm text-slate-100 placeholder:text-slate-500 transition focus:outline-none focus:border-brand-500 focus-visible:ring-2 focus-visible:ring-brand-500/30 disabled:opacity-55 disabled:cursor-not-allowed"
        @focus="openDropdown"
        @input="onInput"
        @keydown="onKeydown"
      />
      <button
        type="button"
        tabindex="-1"
        :disabled="disabled"
        aria-label="Mostrar opciones"
        class="absolute inset-y-0 right-0 flex items-center px-2.5 text-slate-400 hover:text-slate-200 disabled:opacity-45 disabled:cursor-not-allowed transition"
        @click="toggleDropdown"
      >
        <ChevronsUpDown class="w-4 h-4" aria-hidden="true" />
      </button>

      <Transition
        enter-active-class="transition ease-out duration-150"
        enter-from-class="opacity-0 scale-95"
        enter-to-class="opacity-100 scale-100"
        leave-active-class="transition ease-in duration-100"
        leave-from-class="opacity-100 scale-100"
        leave-to-class="opacity-0 scale-95"
      >
        <ul
          v-if="isOpen"
          role="listbox"
          class="absolute z-50 mt-1 max-h-60 w-full overflow-auto rounded-xl border border-dark-border bg-dark-elevated py-1 text-sm shadow-xl"
        >
          <li
            v-if="availableOptions.length === 0"
            class="select-none px-3 py-2 text-xs text-slate-400"
          >
            Lista vacía
          </li>
          <li
            v-for="(opcion, index) in availableOptions"
            :key="getOptionValue(opcion) || getOptionLabel(opcion) || index"
            role="option"
            class="flex items-center justify-between gap-2 select-none px-3 py-2 cursor-pointer transition-colors"
            :class="[
              opcion?.disabled ? 'opacity-45 cursor-not-allowed text-slate-500' : '',
              activeIndex === index
                ? 'bg-brand-500/15 text-brand-400'
                : 'text-slate-200 hover:bg-dark-surface/60'
            ]"
            @mouseenter="activeIndex = index"
            @mousedown.prevent="addTag(opcion)"
          >
            <span class="truncate">{{ getOptionLabel(opcion) }}</span>
            <Plus class="w-4 h-4 shrink-0 opacity-80" aria-hidden="true" />
          </li>
        </ul>
      </Transition>
    </div>

    <div v-if="selectedItems.length > 0" class="flex flex-wrap gap-1.5 mt-2">
      <span
        v-for="(opcion, index) in selectedItems"
        :key="getOptionValue(opcion) || getOptionLabel(opcion) || index"
        class="inline-flex items-center gap-1 rounded-full border border-brand-500/30 bg-brand-500/15 pl-2.5 pr-1 py-0.5 text-xs font-medium text-brand-400"
      >
        <span class="truncate max-w-[14rem]">{{ getOptionLabel(opcion) }}</span>
        <button
          type="button"
          :disabled="disabled"
          :aria-label="`Quitar ${getOptionLabel(opcion)}`"
          class="inline-flex items-center justify-center rounded-full p-0.5 text-brand-400/80 hover:text-brand-400 hover:bg-brand-500/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500/40 disabled:opacity-45 disabled:cursor-not-allowed transition"
          @click="removeTag(opcion)"
        >
          <X class="w-3.5 h-3.5" aria-hidden="true" />
        </button>
      </span>
    </div>
  </div>
</template>

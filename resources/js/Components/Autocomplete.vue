<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Check, ChevronsUpDown } from '@lucide/vue'

const props = defineProps({
  modelValue: {
    type: [Object, String, Number],
    default: null
  },
  options: {
    type: Array,
    default: () => []
  },
  placeholder: {
    type: String,
    default: 'Buscar...'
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

const selectedOption = computed(() => {
  if (props.modelValue == null) return null
  if (typeof props.modelValue === 'object') {
    const val = getOptionValue(props.modelValue)
    const label = getOptionLabel(props.modelValue)
    if (val === '' && label === '') return null
    return props.options.find((opt) => getOptionValue(opt) === val) ?? props.modelValue
  }
  return props.options.find((opt) => getOptionValue(opt) === props.modelValue) ?? null
})

watch(
  selectedOption,
  (val) => {
    if (!isOpen.value) {
      query.value = getOptionLabel(val)
    }
  },
  { immediate: true }
)

const filteredOptions = computed(() => {
  const normalizedQuery = query.value.toLowerCase().replace(/\s+/g, '')
  const list = Array.isArray(props.options) ? props.options : []
  if (normalizedQuery === '') return list
  return list.filter((opt) =>
    getOptionLabel(opt).toLowerCase().replace(/\s+/g, '').includes(normalizedQuery)
  )
})

function isOptionSelected(option) {
  if (!selectedOption.value) return false
  return getOptionValue(option) === getOptionValue(selectedOption.value)
}

function openDropdown(showAll = false) {
  if (props.disabled) return
  if (showAll) {
    query.value = ''
  }
  isOpen.value = true
  const idx = filteredOptions.value.findIndex((opt) => !opt?.disabled)
  activeIndex.value = idx
}

function closeDropdown(restoreQuery = true) {
  isOpen.value = false
  activeIndex.value = -1
  if (restoreQuery) {
    query.value = getOptionLabel(selectedOption.value)
  }
}

function toggleDropdown() {
  if (props.disabled) return
  if (isOpen.value) {
    closeDropdown(true)
  } else {
    openDropdown(true)
    inputRef.value?.focus()
  }
}

function selectOption(option) {
  if (props.disabled || option?.disabled) return
  emit('update:modelValue', option)
  query.value = getOptionLabel(option)
  closeDropdown(false)
}

function onInput(event) {
  query.value = event.target.value
  if (!isOpen.value) {
    isOpen.value = true
  }
  activeIndex.value = filteredOptions.value.findIndex((opt) => !opt?.disabled)
}

function moveHighlight(step) {
  const list = filteredOptions.value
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
      openDropdown(false)
      return
    }
    moveHighlight(1)
  } else if (event.key === 'ArrowUp') {
    event.preventDefault()
    if (!isOpen.value) {
      openDropdown(false)
      return
    }
    moveHighlight(-1)
  } else if (event.key === 'Enter' && isOpen.value) {
    const candidate = filteredOptions.value[activeIndex.value]
    if (candidate && !candidate.disabled) {
      event.preventDefault()
      selectOption(candidate)
    }
  } else if (event.key === 'Escape' && isOpen.value) {
    event.preventDefault()
    closeDropdown(true)
  }
}

function handlePointerDownOutside(event) {
  if (rootRef.value && !rootRef.value.contains(event.target)) {
    closeDropdown(true)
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
  <div ref="rootRef" class="relative mt-1">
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
        @focus="openDropdown(false)"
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
    </div>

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
          v-if="filteredOptions.length === 0"
          class="select-none px-3 py-2 text-xs text-slate-400"
        >
          Sin resultados
        </li>
        <li
          v-for="(opcion, index) in filteredOptions"
          :key="getOptionValue(opcion) || getOptionLabel(opcion) || index"
          role="option"
          :aria-selected="isOptionSelected(opcion)"
          class="relative flex items-center gap-2 select-none px-3 py-2 cursor-pointer transition-colors"
          :class="[
            opcion?.disabled ? 'opacity-45 cursor-not-allowed text-slate-500' : '',
            activeIndex === index
              ? 'bg-brand-500/15 text-brand-400'
              : isOptionSelected(opcion)
                ? 'text-slate-100 bg-dark-surface/60'
                : 'text-slate-200 hover:bg-dark-surface/60'
          ]"
          @mouseenter="activeIndex = index"
          @mousedown.prevent="selectOption(opcion)"
        >
          <span class="w-4 flex items-center justify-center shrink-0">
            <Check
              v-if="isOptionSelected(opcion)"
              class="w-4 h-4 text-brand-400"
              aria-hidden="true"
            />
          </span>
          <span
            class="truncate"
            :class="isOptionSelected(opcion) ? 'font-semibold' : 'font-normal'"
          >
            {{ getOptionLabel(opcion) }}
          </span>
        </li>
      </ul>
    </Transition>
  </div>
</template>

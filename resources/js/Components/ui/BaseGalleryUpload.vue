<script setup>
import { computed, onBeforeUnmount, ref } from "vue";
import BaseButton from "./BaseButton.vue";
import LhunaIcon from "../lhuna/LhunaIcon.vue";

const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  accept: { type: String, default: "image/*" },
  maxFiles: { type: Number, default: 12 },
  coverLabel: { type: String, default: "Portada" },
  storagePrefix: { type: String, default: "/storage/" },
  disabled: { type: Boolean, default: false },
});

const emit = defineEmits(["update:modelValue"]);

const fileInput = ref(null);
const isDragging = ref(false);
const objectUrls = new Map();

const items = computed(() => (Array.isArray(props.modelValue) ? props.modelValue : []));
const canAddMore = computed(() => !props.disabled && items.value.length < props.maxFiles);

const resolveSrc = (item) => {
  if (typeof item === "string") {
    if (
      item.startsWith("http://") ||
      item.startsWith("https://") ||
      item.startsWith("/") ||
      item.startsWith("data:") ||
      item.startsWith("blob:")
    ) {
      return item;
    }
    const prefix = props.storagePrefix.endsWith("/")
      ? props.storagePrefix
      : `${props.storagePrefix}/`;
    return `${prefix}${item.replace(/^\/+/, "")}`;
  }

  if (typeof File !== "undefined" && item instanceof File) {
    if (!objectUrls.has(item)) {
      objectUrls.set(item, URL.createObjectURL(item));
    }
    return objectUrls.get(item);
  }

  return "";
};

const itemLabel = (item, index) => {
  if (typeof File !== "undefined" && item instanceof File) {
    return item.name;
  }
  if (typeof item === "string") {
    return item.split("/").pop() || `Imagen ${index + 1}`;
  }
  return `Imagen ${index + 1}`;
};

const addFiles = (fileList) => {
  if (!canAddMore.value || !fileList?.length) return;
  const remaining = Math.max(0, props.maxFiles - items.value.length);
  const next = Array.from(fileList).slice(0, remaining);
  if (!next.length) return;
  emit("update:modelValue", [...items.value, ...next]);
};

const onFileChange = (event) => {
  addFiles(event.target.files);
  if (event.target) {
    event.target.value = "";
  }
};

const onDrop = (event) => {
  isDragging.value = false;
  if (props.disabled) return;
  addFiles(event.dataTransfer?.files);
};

const moveItem = (index, delta) => {
  if (props.disabled) return;
  const target = index + delta;
  if (target < 0 || target >= items.value.length) return;
  const next = [...items.value];
  const [moved] = next.splice(index, 1);
  next.splice(target, 0, moved);
  emit("update:modelValue", next);
};

const makeCover = (index) => {
  if (props.disabled || index <= 0 || index >= items.value.length) return;
  const next = [...items.value];
  const [selected] = next.splice(index, 1);
  next.unshift(selected);
  emit("update:modelValue", next);
};

const removeItem = (index) => {
  if (props.disabled || index < 0 || index >= items.value.length) return;
  const removed = items.value[index];
  if (typeof File !== "undefined" && removed instanceof File && objectUrls.has(removed)) {
    URL.revokeObjectURL(objectUrls.get(removed));
    objectUrls.delete(removed);
  }
  const next = items.value.filter((_, idx) => idx !== index);
  emit("update:modelValue", next);
};

const openPicker = () => {
  if (!canAddMore.value) return;
  fileInput.value?.click();
};

onBeforeUnmount(() => {
  for (const url of objectUrls.values()) {
    URL.revokeObjectURL(url);
  }
  objectUrls.clear();
});
</script>

<template>
  <div class="space-y-3">
    <div
      class="rounded-xl border border-dashed p-4 transition-colors"
      :class="[
        isDragging
          ? 'border-brand-500 bg-brand-500/10'
          : 'border-dark-border bg-dark-base/70 hover:border-brand-500/60',
        disabled ? 'cursor-not-allowed opacity-60' : 'cursor-pointer',
      ]"
      @click="openPicker"
      @dragover.prevent="isDragging = !disabled"
      @dragleave.prevent="isDragging = false"
      @drop.prevent="onDrop"
    >
      <input
        ref="fileInput"
        type="file"
        multiple
        :accept="accept"
        :disabled="disabled"
        class="hidden"
        @change="onFileChange"
      />
      <div class="flex flex-col items-center justify-center gap-2 text-center sm:flex-row sm:justify-between sm:text-left">
        <div class="flex items-center gap-3">
          <div class="flex h-10 w-10 items-center justify-center rounded-lg border border-dark-border bg-dark-elevated text-brand-400">
            <LhunaIcon icon="file-image" class="h-5 w-5" />
          </div>
          <div>
            <p class="text-sm font-medium text-slate-100">
              Arrastra fotos o haz clic para seleccionar
            </p>
            <p class="text-xs text-slate-400">
              {{ items.length }} / {{ maxFiles }} imágenes · La primera será la {{ coverLabel.toLowerCase() }}.
            </p>
          </div>
        </div>
        <BaseButton
          type="button"
          variant="secondary"
          size="sm"
          :disabled="!canAddMore"
          @click.stop="openPicker"
        >
          <LhunaIcon icon="plus" class="h-3.5 w-3.5" />
          Agregar fotos
        </BaseButton>
      </div>
    </div>

    <div v-if="items.length" class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4">
      <div
        v-for="(item, index) in items"
        :key="`${itemLabel(item, index)}-${index}`"
        class="group relative overflow-hidden rounded-xl border bg-dark-elevated transition-colors"
        :class="index === 0 ? 'border-brand-500/70' : 'border-dark-border'"
      >
        <div class="aspect-square w-full overflow-hidden bg-dark-base">
          <img
            :src="resolveSrc(item)"
            :alt="itemLabel(item, index)"
            class="h-full w-full object-cover"
          />
        </div>

        <div
          v-if="index === 0"
          class="absolute left-2 top-2 inline-flex items-center gap-1 rounded-md bg-brand-500 px-2 py-0.5 text-[11px] font-semibold text-white shadow"
        >
          <LhunaIcon icon="star" class="h-3 w-3" />
          {{ coverLabel }}
        </div>

        <div class="flex items-center justify-between gap-1 border-t border-dark-border bg-dark-surface px-2 py-1.5">
          <div class="flex items-center gap-1">
            <button
              type="button"
              class="rounded p-1 text-slate-300 transition hover:bg-dark-elevated hover:text-white disabled:opacity-30"
              :disabled="disabled || index === 0"
              title="Mover a la izquierda"
              @click="moveItem(index, -1)"
            >
              <LhunaIcon icon="chevron-left" class="h-3.5 w-3.5" />
            </button>
            <button
              type="button"
              class="rounded p-1 text-slate-300 transition hover:bg-dark-elevated hover:text-white disabled:opacity-30"
              :disabled="disabled || index === items.length - 1"
              title="Mover a la derecha"
              @click="moveItem(index, 1)"
            >
              <LhunaIcon icon="chevron-right" class="h-3.5 w-3.5" />
            </button>
          </div>

          <div class="flex items-center gap-1">
            <button
              v-if="index !== 0"
              type="button"
              class="rounded p-1 text-amber-400 transition hover:bg-dark-elevated hover:text-amber-300 disabled:opacity-30"
              :disabled="disabled"
              :title="`Usar como ${coverLabel.toLowerCase()}`"
              @click="makeCover(index)"
            >
              <LhunaIcon icon="star" class="h-3.5 w-3.5" />
            </button>
            <button
              type="button"
              class="rounded p-1 text-rose-400 transition hover:bg-dark-elevated hover:text-rose-300 disabled:opacity-30"
              :disabled="disabled"
              title="Eliminar imagen"
              @click="removeItem(index)"
            >
              <LhunaIcon icon="trash" class="h-3.5 w-3.5" />
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

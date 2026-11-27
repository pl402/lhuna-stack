<script setup>
import LhunaGlowCard from '@/Components/lhuna/GlowCard.vue'

defineProps({
  orbSize: String,
  orbBlur: String,
  orbOpacity: String,
  tag: String,
  rounded: String,
  shadow: String
})
</script>

<template>
  <LhunaGlowCard v-bind="{ ...$attrs, ...$props }">
    <template v-for="(_, name) in $slots" #[name]="slotData">
      <slot :name="name" v-bind="slotData || {}" />
    </template>
  </LhunaGlowCard>
</template>

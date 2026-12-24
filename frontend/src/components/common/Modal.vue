<template>
  <div v-if="isOpen" class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4" role="dialog" aria-modal="true" :aria-label="title">
    <div class="fixed inset-0 bg-primary/50 backdrop-blur-sm" @click="close"></div>
    <div
      class="bg-white border border-border rounded-md shadow-lg w-full p-4 sm:p-6 relative z-10 max-h-[90dvh] overflow-y-auto"
      :class="sizeClass"
    >
      <div class="flex justify-between items-center gap-3 mb-4">
        <h3 class="font-display font-bold text-h4 text-primary truncate">{{ title }}</h3>
        <button @click="close" class="h-10 w-10 shrink-0 flex items-center justify-center rounded-md text-secondary hover:bg-neutral hover:text-primary" aria-label="Tutup">
          <span class="material-icons-outlined">close</span>
        </button>
      </div>
      <div class="font-body text-body-md">
        <slot></slot>
      </div>
      <div v-if="$slots.footer" class="mt-6 flex flex-col-reverse sm:flex-row sm:justify-end gap-2 sm:gap-3">
        <slot name="footer"></slot>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  isOpen: { type: Boolean, default: false },
  title: { type: String, required: true },
  size: { type: String, default: 'md' },
})

const emit = defineEmits(['close'])
const close = () => emit('close')

const sizeClass = computed(() => {
  const map = {
    sm: 'max-w-sm',
    md: 'max-w-md',
    lg: 'max-w-2xl',
    xl: 'max-w-3xl',
  }
  return map[props.size] || map.md
})
</script>

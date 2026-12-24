<template>
  <div
    v-if="show"
    role="status"
    aria-live="polite"
    class="fixed bottom-4 inset-x-4 sm:inset-x-auto sm:right-4 z-50 bg-white border border-border rounded-md shadow-md p-4 flex items-start gap-3 sm:w-full sm:max-w-sm"
  >
    <span class="material-icons-outlined mt-0.5 shrink-0" :class="iconClass">{{ icon }}</span>
    <div class="flex-1 min-w-0">
      <h4 class="font-label font-semibold text-label-md text-primary">{{ title }}</h4>
      <p class="font-body text-body-sm text-secondary mt-0.5 break-words">{{ message }}</p>
    </div>
    <button @click="close" class="h-8 w-8 flex items-center justify-center rounded-sm text-secondary hover:bg-neutral hover:text-primary shrink-0" aria-label="Tutup notifikasi">
      <span class="material-icons-outlined text-[18px]">close</span>
    </button>
  </div>
</template>

<script setup>
import { computed } from 'vue'

const props = defineProps({
  show: { type: Boolean, default: false },
  type: { type: String, default: 'info' },
  title: { type: String, required: true },
  message: { type: String, required: true },
})

const emit = defineEmits(['close'])

const iconClass = computed(() => {
  switch (props.type) {
    case 'success': return 'text-green-600'
    case 'error': return 'text-red-600'
    case 'warning': return 'text-yellow-600'
    default: return 'text-blue-600'
  }
})

const icon = computed(() => {
  switch (props.type) {
    case 'success': return 'check_circle'
    case 'error': return 'error'
    case 'warning': return 'warning'
    default: return 'info'
  }
})

const close = () => emit('close')
</script>

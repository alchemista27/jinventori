<template>
  <header class="h-16 bg-surface border-b border-border flex items-center justify-between gap-3 px-4 md:px-6 shadow-sm z-10 shrink-0">
    <div class="flex items-center gap-2 min-w-0">
      <button
        type="button"
        class="h-10 w-10 -ml-2 flex items-center justify-center rounded-md text-primary hover:bg-neutral transition-colors shrink-0"
        :aria-label="sidebarCollapsed ? 'Perluas sidebar' : 'Ciutkan atau buka menu sidebar'"
        @click="emit('toggle-sidebar')"
      >
        <span class="material-icons-outlined text-[22px]">menu</span>
      </button>
      <div class="font-body text-body-md sm:text-body-lg font-medium text-primary truncate">
        {{ pageTitle }}
      </div>
    </div>
    <div class="flex items-center gap-2 sm:gap-3 shrink-0">
      <div class="hidden sm:flex items-center gap-2 text-sm min-w-0">
        <span class="font-semibold truncate max-w-[160px]">{{ authStore.user?.full_name }}</span>
        <span class="text-secondary bg-neutral border border-border px-2 py-0.5 rounded-sm text-xs uppercase font-label shrink-0">{{ authStore.user?.role }}</span>
      </div>
      <button
        type="button"
        @click="logout"
        class="h-10 w-10 flex items-center justify-center rounded-md border border-border text-secondary hover:bg-neutral hover:text-primary transition-colors shrink-0"
        aria-label="Logout"
        title="Logout"
      >
        <span class="material-icons-outlined text-[20px]">logout</span>
      </button>
    </div>
  </header>
</template>

<script setup>
import { computed } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { useRouter, useRoute } from 'vue-router'

defineProps({
  sidebarCollapsed: { type: Boolean, default: false },
})

const emit = defineEmits(['toggle-sidebar'])

const authStore = useAuthStore()
const router = useRouter()
const route = useRoute()

const routeTitles = {
  dashboard: 'Dashboard',
  deliveries: 'Pengiriman',
  'driver-tasks': 'Tugas Pengiriman',
  'driver-delivery-detail': 'Detail Pengiriman',
  products: 'Master Barang',
  categories: 'Kategori Barang',
  inventory: 'Stok & Log Inventori',
  customers: 'Data Konsumen',
  drivers: 'Data Supir',
  users: 'Manajemen Pengguna',
}

const pageTitle = computed(() => {
  if (route.meta?.title) return route.meta.title
  if (route.name && routeTitles[route.name]) return routeTitles[route.name]
  return route.name ? String(route.name).charAt(0).toUpperCase() + String(route.name).slice(1) : ''
})

const logout = () => {
  authStore.logout()
  router.push('/login')
}
</script>

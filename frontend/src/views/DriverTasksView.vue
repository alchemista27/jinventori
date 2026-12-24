<template>
  <div class="space-y-4 max-w-2xl mx-auto">
    <div class="flex items-center justify-between gap-3">
      <div>
        <h2 class="font-display font-bold text-xl text-primary">Tugas Pengiriman</h2>
        <p class="text-sm text-secondary">Konfirmasi muat, keberangkatan, dan bukti terkirim.</p>
      </div>
      <button
        type="button"
        @click="fetchTasks"
        class="h-11 w-11 flex items-center justify-center rounded-sm bg-surface border border-border text-primary hover:bg-neutral shrink-0"
        aria-label="Muat ulang daftar tugas"
      >
        <span class="material-icons-outlined text-[20px]" :class="deliveryStore.isLoading ? 'animate-spin' : ''">refresh</span>
      </button>
    </div>

    <div class="grid grid-cols-2 gap-2 bg-surface p-1 rounded-md border border-border">
      <button
        type="button"
        @click="activeTab = 'active'"
        class="py-2.5 rounded-sm font-label text-sm font-semibold transition-colors"
        :class="activeTab === 'active' ? 'bg-tertiary text-on-tertiary' : 'text-secondary hover:text-primary'"
      >
        Perlu Diproses ({{ activeCount }})
      </button>
      <button
        type="button"
        @click="activeTab = 'done'"
        class="py-2.5 rounded-sm font-label text-sm font-semibold transition-colors"
        :class="activeTab === 'done' ? 'bg-tertiary text-on-tertiary' : 'text-secondary hover:text-primary'"
      >
        Riwayat ({{ doneCount }})
      </button>
    </div>

    <div v-if="deliveryStore.isLoading" class="flex justify-center py-12">
      <span class="material-icons-outlined animate-spin text-tertiary text-4xl">refresh</span>
    </div>

    <div v-else-if="filteredTasks.length === 0" class="bg-surface border border-border rounded-md p-8 text-center text-secondary text-sm">
      {{ activeTab === 'active' ? 'Tidak ada tugas pengiriman aktif.' : 'Belum ada riwayat pengiriman.' }}
    </div>

    <div v-else class="space-y-3">
      <router-link
        v-for="task in filteredTasks"
        :key="task.id"
        :to="`/driver/deliveries/${task.id}`"
        class="block bg-surface border border-border rounded-md p-4 shadow-sm hover:border-tertiary transition-colors"
      >
        <div class="flex items-start justify-between gap-2 mb-2">
          <span class="font-label font-bold text-sm text-primary">{{ task.tracking_number }}</span>
          <span class="px-2 py-0.5 text-[11px] rounded-sm border font-label shrink-0" :class="statusMeta(task.status).badge">
            {{ statusMeta(task.status).label }}
          </span>
        </div>

        <div class="font-display font-bold text-base text-primary">{{ task.customer_name }}</div>
        <div class="text-sm text-secondary mt-0.5 line-clamp-2">{{ task.delivery_address }}</div>

        <div class="flex items-center justify-between gap-2 mt-3 pt-3 border-t border-border text-xs text-secondary">
          <div class="flex items-center gap-1">
            <span class="material-icons-outlined text-[16px]">inventory_2</span>
            <span>{{ task.item_count }} jenis · {{ task.total_quantity }} unit</span>
          </div>
          <span class="text-tertiary font-label font-semibold flex items-center">
            {{ actionHint(task.status) }}
            <span class="material-icons-outlined text-[16px] ml-0.5">chevron_right</span>
          </span>
        </div>
      </router-link>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useDeliveryStore } from '@/stores/delivery'
import { statusMeta } from '@/lib/delivery'

const deliveryStore = useDeliveryStore()
const activeTab = ref('active')

const activeStatuses = ['assigned', 'loaded', 'in_transit']
const activeCount = computed(() => deliveryStore.deliveries.filter((d) => activeStatuses.includes(d.status)).length)
const doneCount = computed(() => deliveryStore.deliveries.filter((d) => !activeStatuses.includes(d.status)).length)

const filteredTasks = computed(() => {
  return deliveryStore.deliveries.filter((d) =>
    activeTab.value === 'active' ? activeStatuses.includes(d.status) : !activeStatuses.includes(d.status)
  )
})

const actionHint = (status) => {
  if (status === 'assigned') return 'Konfirmasi Muat'
  if (status === 'loaded') return 'Konfirmasi Jalan'
  if (status === 'in_transit') return 'Upload Bukti'
  return 'Lihat Detail'
}

const fetchTasks = async () => {
  try {
    await deliveryStore.fetchDeliveries()
  } catch (e) {
    console.error('Failed to fetch driver tasks', e)
  }
}

onMounted(fetchTasks)
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap justify-between items-center gap-3">
      <div class="text-xs text-secondary font-body">
        <span v-if="lastUpdated">Pembaruan terakhir: {{ lastUpdated }}</span>
        <span v-else>Memuat ringkasan gudang &amp; pengiriman...</span>
      </div>
      <div class="flex items-center gap-2">
        <button
          type="button"
          @click="fetchSummary"
          :disabled="isLoading"
          class="bg-surface border border-border text-primary hover:bg-neutral px-3 py-2 rounded-sm text-sm font-label flex items-center gap-1.5"
        >
          <span class="material-icons-outlined text-[18px]" :class="isLoading ? 'animate-spin' : ''">refresh</span>
          Refresh
        </button>
        <router-link
          to="/deliveries"
          class="bg-tertiary text-on-tertiary hover:brightness-90 px-3.5 py-2 rounded-sm text-sm font-label flex items-center gap-1.5 whitespace-nowrap"
        >
          <span class="material-icons-outlined text-[18px]">add</span>
          Buat Surat Jalan
        </router-link>
      </div>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3 sm:gap-4">
      <div class="bg-surface border border-border rounded-md p-4 shadow-sm">
        <div class="text-xs font-label uppercase text-secondary">Menunggu Muat</div>
        <div class="font-display font-bold text-2xl text-amber-700 mt-1 tabular-nums">{{ kpi.assigned_count }}</div>
        <div class="text-[11px] text-secondary mt-0.5">surat jalan</div>
      </div>
      <div class="bg-surface border border-border rounded-md p-4 shadow-sm">
        <div class="text-xs font-label uppercase text-secondary">Dimuat (Hold)</div>
        <div class="font-display font-bold text-2xl text-blue-700 mt-1 tabular-nums">{{ kpi.loaded_count }}</div>
        <div class="text-[11px] text-secondary mt-0.5">surat jalan</div>
      </div>
      <div class="bg-surface border border-border rounded-md p-4 shadow-sm">
        <div class="text-xs font-label uppercase text-secondary">Sedang Jalan</div>
        <div class="font-display font-bold text-2xl text-tertiary mt-1 tabular-nums">{{ kpi.in_transit_count }}</div>
        <div class="text-[11px] text-secondary mt-0.5">surat jalan</div>
      </div>
      <div class="bg-surface border border-border rounded-md p-4 shadow-sm">
        <div class="text-xs font-label uppercase text-secondary">Terkirim Hari Ini</div>
        <div class="font-display font-bold text-2xl text-green-700 mt-1 tabular-nums">{{ kpi.delivered_today_count }}</div>
        <div class="text-[11px] text-secondary mt-0.5">surat jalan</div>
      </div>
      <div class="bg-surface border border-border rounded-md p-4 shadow-sm">
        <div class="text-xs font-label uppercase text-secondary">Total Di-Hold</div>
        <div class="font-display font-bold text-2xl text-primary mt-1 tabular-nums">{{ kpi.total_held_units }}</div>
        <div class="text-[11px] text-secondary mt-0.5">unit barang</div>
      </div>
      <div class="bg-surface border border-border rounded-md p-4 shadow-sm">
        <div class="text-xs font-label uppercase text-secondary">Stok Menipis</div>
        <div class="font-display font-bold text-2xl mt-1 tabular-nums" :class="kpi.low_stock_count > 0 ? 'text-red-600' : 'text-primary'">
          {{ kpi.low_stock_count }}
        </div>
        <div class="text-[11px] text-secondary mt-0.5">SKU</div>
      </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 sm:gap-6">
      <div class="lg:col-span-2 bg-surface rounded-md border border-border p-4 sm:p-6 shadow-sm min-w-0">
        <div class="flex flex-wrap justify-between items-center gap-2 mb-4">
          <h2 class="font-display font-bold text-lg text-primary">Pengiriman Aktif</h2>
          <router-link to="/deliveries" class="text-xs font-label text-tertiary hover:underline">Lihat semua</router-link>
        </div>

        <div v-if="activeDeliveries.length === 0" class="text-center py-10 text-secondary text-sm">
          Belum ada pengiriman aktif saat ini.
        </div>
        <div v-else class="space-y-3">
          <div
            v-for="item in activeDeliveries"
            :key="item.id"
            class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 bg-neutral/60 border border-border rounded-sm"
          >
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center gap-2">
                <span class="font-label font-bold text-sm text-primary">{{ item.tracking_number }}</span>
                <span class="px-2 py-0.5 text-[11px] rounded-sm border font-label" :class="statusMeta(item.status).badge">
                  {{ statusMeta(item.status).label }}
                </span>
              </div>
              <div class="text-sm font-medium text-primary mt-1 truncate">{{ item.customer_name }}</div>
              <div class="text-xs text-secondary truncate">
                Supir: {{ item.driver_name || '-' }}
                <span v-if="item.vehicle_plate">({{ item.vehicle_plate }})</span>
                · {{ item.item_count }} jenis / {{ item.total_quantity }} unit
              </div>
            </div>
            <div class="text-xs text-secondary sm:text-right shrink-0">
              <div v-if="item.departed_at">Berangkat: {{ formatDateTime(item.departed_at) }}</div>
              <div v-else-if="item.loaded_at">Dimuat: {{ formatDateTime(item.loaded_at) }}</div>
              <div v-else>Dijadwalkan: {{ formatDateTime(item.scheduled_at) }}</div>
            </div>
          </div>
        </div>
      </div>

      <div class="bg-surface rounded-md border border-border p-4 sm:p-6 shadow-sm">
        <div class="flex justify-between items-center mb-4">
          <h2 class="font-display font-bold text-lg text-primary">Stok Menipis</h2>
          <router-link to="/inventory" class="text-xs font-label text-tertiary hover:underline">Kelola stok</router-link>
        </div>
        <div v-if="lowStockItems.length === 0" class="text-center py-10 text-secondary text-sm">
          Semua stok tersedia dalam batas aman.
        </div>
        <div v-else class="space-y-2.5">
          <div v-for="item in lowStockItems" :key="item.product_id" class="flex items-center justify-between gap-2 p-2.5 bg-red-50/60 border border-red-100 rounded-sm">
            <div class="min-w-0">
              <div class="text-sm font-medium text-primary truncate">{{ item.product_name }}</div>
              <div class="text-xs text-secondary">{{ item.sku }} · Fisik {{ item.stock_quantity }} / Hold {{ item.held_quantity }}</div>
            </div>
            <div class="text-right shrink-0">
              <div class="text-sm font-bold text-red-600 tabular-nums">{{ item.available_quantity }} {{ item.unit }}</div>
              <div class="text-[10px] text-secondary">Min {{ item.low_stock_threshold }}</div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onMounted, onUnmounted, reactive, ref } from 'vue'
import api from '@/services/api'
import { formatDateTime, statusMeta } from '@/lib/delivery'

const isLoading = ref(false)
const lastUpdated = ref('')
const activeDeliveries = ref([])
const lowStockItems = ref([])
const kpi = reactive({
  assigned_count: 0,
  loaded_count: 0,
  in_transit_count: 0,
  delivered_today_count: 0,
  total_products: 0,
  total_stock_units: 0,
  total_held_units: 0,
  low_stock_count: 0,
})

let pollTimer = null

const fetchSummary = async () => {
  isLoading.value = true
  try {
    const res = await api.get('/dashboard/summary')
    Object.assign(kpi, res.data.kpi || {})
    activeDeliveries.value = res.data.active_deliveries || []
    lowStockItems.value = res.data.low_stock_items || []
    lastUpdated.value = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' })
  } catch (error) {
    console.error('Failed to fetch dashboard summary', error)
  } finally {
    isLoading.value = false
  }
}

onMounted(() => {
  fetchSummary()
  pollTimer = setInterval(fetchSummary, 20000)
})

onUnmounted(() => {
  if (pollTimer) clearInterval(pollTimer)
})
</script>

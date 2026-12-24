<template>
  <div class="space-y-6">
    <div>
      <h2 class="font-display font-bold text-xl sm:text-h3 text-primary">Stok &amp; Log Inventori</h2>
      <p class="font-body text-secondary text-sm">Pantau stok fisik, stok di-hold, dan stok tersedia.</p>
    </div>

    <div class="flex gap-4 sm:gap-6 border-b border-border overflow-x-auto">
      <button
        @click="activeTab = 'stocks'"
        class="pb-3 font-label text-label-md transition-colors border-b-2 whitespace-nowrap shrink-0"
        :class="activeTab === 'stocks' ? 'border-tertiary text-tertiary' : 'border-transparent text-secondary hover:text-primary'"
      >
        Stok Saat Ini
      </button>
      <button
        @click="activeTab = 'logs'"
        class="pb-3 font-label text-label-md transition-colors border-b-2 whitespace-nowrap shrink-0"
        :class="activeTab === 'logs' ? 'border-tertiary text-tertiary' : 'border-transparent text-secondary hover:text-primary'"
      >
        Riwayat Pergerakan
      </button>
    </div>

    <div v-if="activeTab === 'stocks'" class="space-y-4">
      <div class="flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-4 bg-surface p-3 sm:p-4 rounded-md border border-border">
        <div class="flex-1 min-w-0">
          <input v-model="searchQuery" @input="debounceSearch" type="text" placeholder="Cari SKU atau nama barang..." class="w-full bg-white text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
        </div>
        <div class="flex items-center space-x-2 shrink-0">
          <input type="checkbox" id="low_stock" v-model="filterLowStock" @change="fetchInventory" class="w-4 h-4 text-tertiary border-border rounded focus:ring-tertiary">
          <label for="low_stock" class="font-label text-label-md text-primary cursor-pointer whitespace-nowrap">Stok menipis saja</label>
        </div>
      </div>

      <div v-if="inventoryStore.isLoading" class="flex justify-center py-10">
        <span class="material-icons-outlined animate-spin text-tertiary text-4xl">refresh</span>
      </div>
      <DataTable v-else :columns="stockColumns" :data="inventoryStore.stocks">
        <template #stock_quantity="{ item }">
          <span class="font-medium tabular-nums">{{ item.stock_quantity }} {{ item.unit }}</span>
        </template>
        <template #held_quantity="{ item }">
          <span class="tabular-nums" :class="Number(item.held_quantity) > 0 ? 'text-blue-700 font-semibold' : 'text-secondary'">
            {{ item.held_quantity }} {{ item.unit }}
          </span>
        </template>
        <template #available_quantity="{ item }">
          <div class="flex items-center space-x-1.5">
            <span class="font-bold tabular-nums" :class="Number(item.available_quantity) <= Number(item.low_stock_threshold) ? 'text-red-600' : 'text-primary'">
              {{ item.available_quantity }} {{ item.unit }}
            </span>
            <span v-if="Number(item.available_quantity) <= Number(item.low_stock_threshold)" class="material-icons-outlined text-red-600 text-[16px]" title="Stok tersedia menipis">warning</span>
          </div>
        </template>
        <template #actions="{ item }">
          <button @click="openAdjustModal(item)" class="bg-surface border border-tertiary text-tertiary hover:bg-tertiary hover:text-white transition-colors px-3 py-2 rounded-sm text-sm font-medium flex items-center whitespace-nowrap">
            <span class="material-icons-outlined text-[16px] mr-1">edit_square</span> Sesuaikan
          </button>
        </template>
      </DataTable>
    </div>

    <div v-else class="space-y-4">
      <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3">
        <select v-model="logTypeFilter" @change="fetchLogs" class="w-full sm:w-56 bg-surface text-primary border border-border rounded-sm px-3 py-2 text-sm">
          <option value="">Semua tipe pergerakan</option>
          <option value="hold">Hold Kirim</option>
          <option value="hold_release">Lepas Hold</option>
          <option value="delivery_out">Terkirim (Keluar)</option>
          <option value="restock">Barang Masuk</option>
          <option value="damage">Barang Rusak</option>
          <option value="correction">Koreksi Stok</option>
          <option value="return">Retur</option>
          <option value="initial">Stok Awal</option>
        </select>
        <button @click="fetchLogs" class="text-tertiary hover:underline text-sm flex items-center shrink-0 self-start sm:self-auto">
          <span class="material-icons-outlined text-[16px] mr-1">refresh</span> Refresh
        </button>
      </div>

      <div v-if="inventoryStore.isLoading" class="flex justify-center py-10">
        <span class="material-icons-outlined animate-spin text-tertiary text-4xl">refresh</span>
      </div>
      <DataTable v-else :columns="logColumns" :data="inventoryStore.logs">
        <template #created_at="{ item }">
          {{ formatDateTime(item.created_at) }}
        </template>
        <template #adjustment_type="{ item }">
          <span :class="badgeClass(item.adjustment_type)" class="px-2 py-0.5 text-xs rounded-sm font-medium whitespace-nowrap">
            {{ formatType(item.adjustment_type) }}
          </span>
        </template>
        <template #quantity_change="{ item }">
          <span v-if="Number(item.quantity_change) !== 0" class="font-bold tabular-nums" :class="Number(item.quantity_change) > 0 ? 'text-green-600' : 'text-red-600'">
            {{ Number(item.quantity_change) > 0 ? '+' : '' }}{{ item.quantity_change }}
          </span>
          <span v-else class="text-secondary">0</span>
        </template>
        <template #held_change="{ item }">
          <span v-if="Number(item.held_change) !== 0" class="font-bold tabular-nums" :class="Number(item.held_change) > 0 ? 'text-blue-700' : 'text-amber-700'">
            {{ Number(item.held_change) > 0 ? '+' : '' }}{{ item.held_change }}
          </span>
          <span v-else class="text-secondary">-</span>
        </template>
        <template #stock_before="{ item }">
          <span class="tabular-nums">{{ item.stock_before }} &rarr; {{ item.stock_after }}</span>
          <span v-if="item.held_before !== null && item.held_after !== null && Number(item.held_before) !== Number(item.held_after)" class="block text-xs text-secondary tabular-nums">
            Hold: {{ item.held_before }} &rarr; {{ item.held_after }}
          </span>
        </template>
      </DataTable>
    </div>

    <Modal :isOpen="isAdjustModalOpen" title="Penyesuaian Stok Fisik" @close="isAdjustModalOpen = false">
      <div v-if="selectedItem" class="mb-4 p-3 bg-neutral border border-border rounded-sm space-y-1">
        <div class="text-xs text-secondary">Barang</div>
        <div class="font-bold text-primary">{{ selectedItem.sku }} — {{ selectedItem.product_name }}</div>
        <div class="grid grid-cols-3 gap-2 pt-2 text-xs">
          <div>
            <span class="text-secondary block">Fisik</span>
            <strong class="text-primary">{{ selectedItem.stock_quantity }} {{ selectedItem.unit }}</strong>
          </div>
          <div>
            <span class="text-secondary block">Di-Hold</span>
            <strong class="text-blue-700">{{ selectedItem.held_quantity }} {{ selectedItem.unit }}</strong>
          </div>
          <div>
            <span class="text-secondary block">Tersedia</span>
            <strong class="text-tertiary">{{ selectedItem.available_quantity }} {{ selectedItem.unit }}</strong>
          </div>
        </div>
      </div>

      <form @submit.prevent="submitAdjustment" class="space-y-4">
        <div>
          <label class="block font-label text-label-md text-primary mb-1">Tipe Penyesuaian</label>
          <select v-model="form.adjustment_type" required class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
            <option value="restock">Barang Masuk</option>
            <option value="damage">Barang Rusak</option>
            <option value="correction">Koreksi Stok</option>
            <option value="return">Retur</option>
            <option value="other">Lainnya</option>
          </select>
        </div>

        <div>
          <label class="block font-label text-label-md text-primary mb-1">
            Perubahan Jumlah <span class="text-xs font-normal text-secondary">(Gunakan minus (-) untuk mengurangi)</span>
          </label>
          <input v-model.number="form.quantity_change" type="number" required class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
          <p v-if="form.quantity_change && projectedStock < 0" class="text-red-600 text-xs mt-1">
            Stok tidak boleh minus ({{ projectedStock }}).
          </p>
          <p v-else-if="form.quantity_change && projectedStock < Number(selectedItem?.held_quantity || 0)" class="text-red-600 text-xs mt-1">
            Stok akhir ({{ projectedStock }}) tidak boleh kurang dari stok di-hold ({{ selectedItem?.held_quantity }}).
          </p>
          <p v-else-if="form.quantity_change" class="text-green-600 text-xs mt-1">
            Stok fisik akhir: {{ projectedStock }} · Tersedia akhir: {{ projectedStock - Number(selectedItem?.held_quantity || 0) }}
          </p>
        </div>

        <div>
          <label class="block font-label text-label-md text-primary mb-1">Keterangan / Alasan</label>
          <textarea v-model="form.notes" rows="2" class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary" placeholder="Contoh: Barang masuk pemasok, rusak di rak..."></textarea>
        </div>

        <div class="flex flex-col-reverse sm:flex-row sm:justify-end pt-4 gap-2 sm:gap-3">
          <button type="button" @click="isAdjustModalOpen = false" class="bg-transparent border border-tertiary text-tertiary px-4 py-2.5 sm:py-2 rounded-sm hover:bg-tertiary/10 font-label text-label-md">Batal</button>
          <button type="submit" class="bg-tertiary text-on-tertiary px-4 py-2.5 sm:py-2 rounded-sm hover:brightness-90 font-label text-label-md" :disabled="isSaving || isInvalidAdjustment">
            {{ isSaving ? 'Menyimpan...' : 'Simpan Penyesuaian' }}
          </button>
        </div>
      </form>
    </Modal>

    <Toast :show="toast.show" :type="toast.type" :title="toast.title" :message="toast.message" @close="toast.show = false" />
  </div>
</template>

<script setup>
import { ref, reactive, onMounted, computed, watch } from 'vue'
import { useInventoryStore } from '@/stores/inventory'
import { formatDateTime } from '@/lib/delivery'
import { extractApiError } from '@/lib/errors'
import DataTable from '@/components/common/DataTable.vue'
import Modal from '@/components/common/Modal.vue'
import Toast from '@/components/common/Toast.vue'

const inventoryStore = useInventoryStore()
const activeTab = ref('stocks')

const stockColumns = [
  { key: 'sku', label: 'SKU' },
  { key: 'product_name', label: 'Nama Barang' },
  { key: 'stock_quantity', label: 'Stok Fisik' },
  { key: 'held_quantity', label: 'Di-Hold' },
  { key: 'available_quantity', label: 'Tersedia' },
  { key: 'low_stock_threshold', label: 'Batas Min.' },
  { key: 'actions', label: 'Aksi' },
]
const searchQuery = ref('')
const filterLowStock = ref(false)
let searchTimeout = null

const logColumns = [
  { key: 'created_at', label: 'Waktu' },
  { key: 'product_name', label: 'Barang' },
  { key: 'adjustment_type', label: 'Tipe' },
  { key: 'quantity_change', label: 'Fisik' },
  { key: 'held_change', label: 'Hold' },
  { key: 'stock_before', label: 'Perubahan' },
  { key: 'user_name', label: 'Oleh' },
  { key: 'notes', label: 'Keterangan' },
]
const logTypeFilter = ref('')

const isAdjustModalOpen = ref(false)
const selectedItem = ref(null)
const isSaving = ref(false)
const form = reactive({ adjustment_type: 'restock', quantity_change: '', notes: '' })

const projectedStock = computed(() => {
  if (!selectedItem.value || form.quantity_change === '' || form.quantity_change === null) return 0
  return Number(selectedItem.value.stock_quantity) + Number(form.quantity_change)
})

const isInvalidAdjustment = computed(() => {
  if (!form.quantity_change || Number(form.quantity_change) === 0) return true
  if (projectedStock.value < 0) return true
  if (projectedStock.value < Number(selectedItem.value?.held_quantity || 0)) return true
  return false
})

const toast = reactive({ show: false, type: 'info', title: '', message: '' })

const fetchInventory = () => {
  inventoryStore.fetchInventory({
    search: searchQuery.value,
    low_stock: filterLowStock.value,
  })
}

const debounceSearch = () => {
  clearTimeout(searchTimeout)
  searchTimeout = setTimeout(fetchInventory, 300)
}

const fetchLogs = () => {
  inventoryStore.fetchLogs({
    adjustment_type: logTypeFilter.value || undefined,
  })
}

const openAdjustModal = (item) => {
  selectedItem.value = item
  form.adjustment_type = 'restock'
  form.quantity_change = ''
  form.notes = ''
  isAdjustModalOpen.value = true
}

const submitAdjustment = async () => {
  if (isInvalidAdjustment.value) return
  isSaving.value = true
  try {
    await inventoryStore.adjustStock({
      product_id: selectedItem.value.product_id,
      adjustment_type: form.adjustment_type,
      quantity_change: Number(form.quantity_change),
      notes: form.notes,
    })
    showToast('success', 'Berhasil', 'Stok berhasil disesuaikan.')
    isAdjustModalOpen.value = false
    fetchInventory()
    fetchLogs()
  } catch (error) {
    showToast('error', 'Gagal', extractApiError(error, 'Gagal menyesuaikan stok.'))
  } finally {
    isSaving.value = false
  }
}

const showToast = (type, title, message) => {
  toast.type = type
  toast.title = title
  toast.message = message
  toast.show = true
  setTimeout(() => { toast.show = false }, 3000)
}

const badgeClass = (type) => {
  const map = {
    initial: 'bg-blue-100 text-blue-800',
    restock: 'bg-green-100 text-green-800',
    damage: 'bg-red-100 text-red-800',
    correction: 'bg-yellow-100 text-yellow-800',
    return: 'bg-purple-100 text-purple-800',
    hold: 'bg-blue-100 text-blue-800',
    hold_release: 'bg-amber-100 text-amber-800',
    delivery_out: 'bg-teal-100 text-teal-800',
    other: 'bg-gray-100 text-gray-800',
  }
  return map[type] || map.other
}

const formatType = (type) => {
  const map = {
    initial: 'Stok Awal',
    restock: 'Barang Masuk',
    damage: 'Barang Rusak',
    correction: 'Koreksi Stok',
    return: 'Retur',
    hold: 'Hold Kirim',
    hold_release: 'Lepas Hold',
    delivery_out: 'Terkirim',
    other: 'Lainnya',
  }
  return map[type] || type
}

watch(activeTab, (newVal) => {
  if (newVal === 'logs' && inventoryStore.logs.length === 0) {
    fetchLogs()
  }
})

onMounted(fetchInventory)
</script>

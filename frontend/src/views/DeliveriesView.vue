<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3">
      <div>
        <h2 class="font-display font-bold text-xl sm:text-h3 text-primary">Pengiriman</h2>
        <p class="font-body text-secondary text-sm">Atur surat jalan, tujuan konsumen, dan supir pengantar.</p>
      </div>
      <button @click="openCreateModal" class="w-full sm:w-auto bg-tertiary text-on-tertiary font-label text-label-md rounded-sm px-4 py-2.5 sm:py-2 hover:brightness-90 transition-all flex items-center justify-center whitespace-nowrap">
        <span class="material-icons-outlined text-[18px] mr-1">add</span> Buat Surat Jalan
      </button>
    </div>

    <div class="flex flex-col md:flex-row gap-3 bg-surface p-3 sm:p-4 rounded-md border border-border">
      <input
        v-model="search"
        @input="debounceSearch"
        placeholder="Cari no. surat jalan, konsumen, alamat, atau supir..."
        class="flex-1 min-w-0 bg-white text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary"
      >
      <select v-model="statusFilter" @change="fetchDeliveries" class="w-full md:w-48 bg-white text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
        <option value="">Semua status</option>
        <option v-for="s in DELIVERY_STATUSES" :key="s.value" :value="s.value">{{ s.label }}</option>
      </select>
      <select v-model="driverFilter" @change="fetchDeliveries" class="w-full md:w-48 bg-white text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
        <option value="">Semua supir</option>
        <option v-for="drv in driverStore.drivers" :key="drv.id" :value="drv.id">{{ drv.full_name }}</option>
      </select>
    </div>

    <div v-if="deliveryStore.isLoading" class="flex justify-center py-10">
      <span class="material-icons-outlined animate-spin text-tertiary text-4xl">refresh</span>
    </div>
    <DataTable v-else :columns="columns" :data="deliveryStore.deliveries">
      <template #tracking_number="{ item }">
        <span class="font-label font-bold text-primary">{{ item.tracking_number }}</span>
      </template>
      <template #customer_name="{ item }">
        <div class="font-medium text-primary">{{ item.customer_name }}</div>
        <div class="text-xs text-secondary truncate max-w-[200px]">{{ item.customer_city || item.delivery_address }}</div>
      </template>
      <template #driver_name="{ item }">
        <div>{{ item.driver_name || '-' }}</div>
        <div v-if="item.vehicle_plate" class="text-xs text-secondary">{{ item.vehicle_plate }}</div>
      </template>
      <template #items_summary="{ item }">
        <span class="tabular-nums text-sm">{{ item.item_count }} jenis · {{ item.total_quantity }} unit</span>
      </template>
      <template #status="{ item }">
        <span class="px-2 py-0.5 text-xs rounded-sm border font-label whitespace-nowrap" :class="statusMeta(item.status).badge">
          {{ statusMeta(item.status).label }}
        </span>
      </template>
      <template #scheduled_at="{ item }">{{ formatDateTime(item.scheduled_at) }}</template>
      <template #actions="{ item }">
        <div class="flex items-center gap-0.5 whitespace-nowrap">
          <button @click="showDetail(item)" class="h-10 w-10 flex items-center justify-center rounded-sm text-secondary hover:text-tertiary hover:bg-neutral" aria-label="Detail surat jalan" title="Detail">
            <span class="material-icons-outlined text-[19px]">visibility</span>
          </button>
          <button
            v-if="item.status === 'assigned'"
            @click="openEditModal(item)"
            class="h-10 w-10 flex items-center justify-center rounded-sm text-secondary hover:text-primary hover:bg-neutral"
            aria-label="Edit surat jalan"
            title="Edit"
          >
            <span class="material-icons-outlined text-[19px]">edit</span>
          </button>
          <button
            v-if="['assigned', 'loaded', 'in_transit'].includes(item.status)"
            @click="openCancelModal(item)"
            class="h-10 w-10 flex items-center justify-center rounded-sm text-secondary hover:text-red-600 hover:bg-red-50"
            aria-label="Batalkan surat jalan"
            title="Batalkan"
          >
            <span class="material-icons-outlined text-[19px]">cancel</span>
          </button>
        </div>
      </template>
    </DataTable>

    <Modal :isOpen="isFormOpen" :title="formMode === 'create' ? 'Buat Surat Jalan' : 'Edit Surat Jalan'" size="lg" @close="isFormOpen = false">
      <form @submit.prevent="submitForm" class="space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block font-label text-label-md text-primary mb-1">Konsumen Tujuan</label>
            <select v-model="form.customer_id" required class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
              <option value="" disabled>Pilih Konsumen</option>
              <option v-for="c in customerStore.customers" :key="c.id" :value="c.id">
                {{ c.customer_code }} — {{ c.name }} ({{ c.city || c.address }})
              </option>
            </select>
          </div>

          <div>
            <label class="block font-label text-label-md text-primary mb-1">Supir Pengantar</label>
            <select v-model="form.driver_id" required class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
              <option value="" disabled>Pilih Supir</option>
              <option v-for="d in driverStore.drivers" :key="d.id" :value="d.id">
                {{ d.full_name }} {{ d.vehicle_plate ? `(${d.vehicle_plate})` : '' }}
              </option>
            </select>
          </div>
        </div>

        <div>
          <label class="block font-label text-label-md text-primary mb-1">Jadwal Pengiriman <span class="text-xs font-normal text-secondary">(Opsional)</span></label>
          <input v-model="form.scheduled_at" type="datetime-local" class="w-full sm:w-72 bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
        </div>

        <div class="space-y-2.5 border-t border-border pt-3">
          <div class="flex justify-between items-center">
            <label class="font-label text-label-md text-primary">Daftar Barang</label>
            <button type="button" @click="addItemRow" class="text-xs font-label font-semibold text-tertiary hover:underline flex items-center py-1">
              <span class="material-icons-outlined text-[16px] mr-0.5">add</span> Tambah Baris
            </button>
          </div>

          <div
            v-for="(row, idx) in form.items"
            :key="idx"
            class="grid grid-cols-12 gap-2 items-center"
          >
            <select v-model="row.product_id" required class="col-span-12 sm:col-span-8 min-w-0 bg-surface text-primary border border-border rounded-sm px-2.5 py-2.5 sm:py-2 text-sm outline-none focus:border-tertiary">
              <option value="" disabled>Pilih Barang</option>
              <option v-for="p in productStore.products" :key="p.id" :value="p.id">
                {{ p.sku }} — {{ p.name }} (tersedia: {{ p.available_quantity }} {{ p.unit }})
              </option>
            </select>
            <input v-model.number="row.quantity" type="number" min="1" required placeholder="Qty" aria-label="Jumlah barang" class="col-span-9 sm:col-span-3 bg-surface text-primary border border-border rounded-sm px-2.5 py-2.5 sm:py-2 text-sm outline-none focus:border-tertiary">
            <button type="button" @click="removeItemRow(idx)" :disabled="form.items.length === 1" class="col-span-3 sm:col-span-1 h-10 flex items-center justify-center rounded-sm text-secondary hover:text-red-600 hover:bg-red-50 disabled:opacity-30" aria-label="Hapus baris">
              <span class="material-icons-outlined text-[18px]">delete</span>
            </button>
          </div>
          <p class="text-xs text-secondary">
            Stok baru di-hold setelah supir konfirmasi barang masuk mobil.
          </p>
        </div>

        <div>
          <label class="block font-label text-label-md text-primary mb-1">Catatan <span class="text-xs font-normal text-secondary">(Opsional)</span></label>
          <textarea v-model="form.notes" rows="2" class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary"></textarea>
        </div>

        <div class="flex flex-col-reverse sm:flex-row sm:justify-end pt-3 gap-2 sm:gap-3">
          <button type="button" @click="isFormOpen = false" class="bg-transparent border border-tertiary text-tertiary px-4 py-2.5 sm:py-2 rounded-sm hover:bg-tertiary/10 font-label text-label-md">Batal</button>
          <button type="submit" :disabled="isSaving" class="bg-tertiary text-on-tertiary px-4 py-2.5 sm:py-2 rounded-sm hover:brightness-90 font-label text-label-md">
            {{ isSaving ? 'Menyimpan...' : (formMode === 'create' ? 'Simpan Surat Jalan' : 'Simpan Perubahan') }}
          </button>
        </div>
      </form>
    </Modal>

    <Modal :isOpen="!!detail" title="Detail Surat Jalan" size="lg" @close="closeDetail">
      <div v-if="detail" class="space-y-4 text-sm text-primary">
        <div class="flex items-center justify-between gap-2">
          <div>
            <div class="text-xs text-secondary">No. Surat Jalan</div>
            <div class="font-display font-bold text-lg">{{ detail.tracking_number }}</div>
          </div>
          <span class="px-2.5 py-1 text-xs rounded-sm border font-label" :class="statusMeta(detail.status).badge">
            {{ statusMeta(detail.status).label }}
          </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3.5 bg-neutral rounded-sm border border-border">
          <div>
            <div class="text-xs text-secondary">Konsumen / Tujuan</div>
            <div class="font-semibold">{{ detail.customer_name }}</div>
            <div class="text-xs text-secondary">{{ detail.customer_phone || '-' }}</div>
            <div class="text-xs mt-1">{{ detail.delivery_address }}</div>
          </div>
          <div>
            <div class="text-xs text-secondary">Supir &amp; Armada</div>
            <div class="font-semibold">{{ detail.driver_name || '-' }}</div>
            <div class="text-xs text-secondary">{{ detail.driver_phone || '-' }}</div>
            <div class="text-xs mt-1">{{ detail.vehicle_type || '-' }} {{ detail.vehicle_plate ? `(${detail.vehicle_plate})` : '' }}</div>
          </div>
        </div>

        <div>
          <div class="font-label font-bold text-xs uppercase text-secondary mb-2">Daftar Barang</div>
          <div class="border border-border rounded-sm overflow-hidden">
            <table class="w-full text-left text-xs">
              <thead class="bg-neutral border-b border-border">
                <tr>
                  <th class="px-3 py-2">Barang</th>
                  <th class="px-3 py-2 text-right">Jumlah</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="it in detail.items" :key="it.id" class="border-b border-border last:border-b-0">
                  <td class="px-3 py-2">
                    <div class="font-medium">{{ it.product_name_snapshot }}</div>
                    <div class="text-secondary">{{ it.sku_snapshot }}</div>
                  </td>
                  <td class="px-3 py-2 text-right font-semibold tabular-nums">{{ it.quantity }} {{ it.unit_snapshot }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div v-if="detail.has_proof" class="space-y-2">
          <div class="font-label font-bold text-xs uppercase text-secondary">Foto Bukti Terkirim</div>
          <div v-if="proofLoading" class="text-xs text-secondary">Memuat foto bukti...</div>
          <a v-else-if="proofDisplayUrl" :href="proofDisplayUrl" target="_blank" rel="noopener noreferrer" class="block">
            <img :src="proofDisplayUrl" alt="Foto bukti pengiriman" class="w-full rounded-sm border border-border object-contain max-h-80 bg-neutral">
          </a>
          <div v-if="detail.delivery_notes" class="text-xs text-secondary bg-neutral p-2.5 rounded-sm">
            Catatan pengantaran: {{ detail.delivery_notes }}
          </div>
        </div>

        <div class="border-t border-border pt-3 space-y-2">
          <div class="font-label font-bold text-xs uppercase text-secondary">Riwayat Status</div>
          <div v-for="h in detail.history" :key="h.id" class="border-l-2 border-tertiary pl-3 py-0.5">
            <div class="font-bold text-xs">{{ statusMeta(h.status).label }}</div>
            <div class="text-secondary text-[11px]">{{ formatDateTime(h.created_at) }} · {{ h.changed_by_name || '-' }}</div>
            <div v-if="h.notes" class="text-xs">{{ h.notes }}</div>
          </div>
        </div>
      </div>
    </Modal>

    <Modal :isOpen="!!cancelTarget" title="Batalkan Pengiriman" size="sm" @close="cancelTarget = null">
      <form @submit.prevent="submitCancel" class="space-y-4">
        <p class="text-sm">
          Batalkan surat jalan <strong>{{ cancelTarget?.tracking_number }}</strong>?
          <span v-if="cancelTarget && ['loaded', 'in_transit'].includes(cancelTarget.status)" class="block mt-1 text-amber-700">
            Stok yang sedang di-hold akan dikembalikan ke stok tersedia.
          </span>
        </p>
        <div>
          <label class="block font-label text-label-md text-primary mb-1">Alasan Pembatalan</label>
          <textarea v-model="cancelReason" rows="2" required placeholder="Tuliskan alasan pembatalan..." class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary"></textarea>
        </div>
        <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2">
          <button type="button" @click="cancelTarget = null" class="bg-transparent border border-secondary text-secondary px-4 py-2 rounded-sm font-label text-label-md">Tutup</button>
          <button type="submit" :disabled="isSaving" class="bg-red-600 text-white px-4 py-2 rounded-sm hover:brightness-90 font-label text-label-md">
            {{ isSaving ? 'Memproses...' : 'Ya, Batalkan' }}
          </button>
        </div>
      </form>
    </Modal>

    <Toast :show="toast.show" :type="toast.type" :title="toast.title" :message="toast.message" @close="toast.show = false" />
  </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue'
import api from '@/services/api'
import { useDeliveryStore } from '@/stores/delivery'
import { useCustomerStore } from '@/stores/customers'
import { useDriverStore } from '@/stores/drivers'
import { useProductStore } from '@/stores/product'
import { DELIVERY_STATUSES, formatDateTime, statusMeta } from '@/lib/delivery'
import { extractApiError } from '@/lib/errors'
import DataTable from '@/components/common/DataTable.vue'
import Modal from '@/components/common/Modal.vue'
import Toast from '@/components/common/Toast.vue'

const deliveryStore = useDeliveryStore()
const customerStore = useCustomerStore()
const driverStore = useDriverStore()
const productStore = useProductStore()

const columns = [
  { key: 'tracking_number', label: 'No. Surat Jalan' },
  { key: 'customer_name', label: 'Konsumen / Tujuan' },
  { key: 'driver_name', label: 'Supir' },
  { key: 'items_summary', label: 'Barang' },
  { key: 'status', label: 'Status' },
  { key: 'scheduled_at', label: 'Jadwal' },
  { key: 'actions', label: 'Aksi' },
]

const search = ref('')
const statusFilter = ref('')
const driverFilter = ref('')
let searchTimeout = null

const isFormOpen = ref(false)
const formMode = ref('create')
const editingId = ref(null)
const isSaving = ref(false)

const form = reactive({
  customer_id: '',
  driver_id: '',
  scheduled_at: '',
  notes: '',
  items: [{ product_id: '', quantity: 1 }],
})

const detail = ref(null)
const proofBlobUrl = ref('')
const proofLoading = ref(false)
const proofDisplayUrl = computed(() => detail.value?.proof_url || proofBlobUrl.value || '')

const cancelTarget = ref(null)
const cancelReason = ref('')

const toast = reactive({ show: false, type: 'info', title: '', message: '' })

const showToast = (type, title, message) => {
  toast.type = type
  toast.title = title
  toast.message = message
  toast.show = true
  setTimeout(() => { toast.show = false }, 3500)
}

const revokeProofBlob = () => {
  if (proofBlobUrl.value) {
    URL.revokeObjectURL(proofBlobUrl.value)
    proofBlobUrl.value = ''
  }
}

const fetchDeliveries = async () => {
  try {
    await deliveryStore.fetchDeliveries({
      search: search.value || undefined,
      status: statusFilter.value || undefined,
      driver_id: driverFilter.value || undefined,
    })
  } catch (e) {
    showToast('error', 'Gagal', extractApiError(e, 'Gagal memuat data pengiriman.'))
  }
}

const debounceSearch = () => {
  clearTimeout(searchTimeout)
  searchTimeout = setTimeout(fetchDeliveries, 300)
}

const loadMasterData = () => Promise.all([
  customerStore.fetchCustomers(),
  driverStore.fetchDrivers(),
  productStore.fetchProducts(),
])

const addItemRow = () => {
  form.items.push({ product_id: '', quantity: 1 })
}

const removeItemRow = (idx) => {
  if (form.items.length > 1) form.items.splice(idx, 1)
}

const openCreateModal = async () => {
  await loadMasterData()
  formMode.value = 'create'
  editingId.value = null
  form.customer_id = ''
  form.driver_id = ''
  form.scheduled_at = ''
  form.notes = ''
  form.items = [{ product_id: '', quantity: 1 }]
  isFormOpen.value = true
}

const openEditModal = async (item) => {
  await loadMasterData()
  try {
    const full = await deliveryStore.fetchDetail(item.id)
    formMode.value = 'edit'
    editingId.value = item.id
    form.customer_id = full.customer_id || ''
    form.driver_id = full.driver_id || ''
    form.scheduled_at = full.scheduled_at ? full.scheduled_at.slice(0, 16).replace(' ', 'T') : ''
    form.notes = full.notes || ''
    form.items = (full.items || []).map((it) => ({
      product_id: Number(it.product_id),
      quantity: Number(it.quantity),
    }))
    if (form.items.length === 0) form.items.push({ product_id: '', quantity: 1 })
    isFormOpen.value = true
  } catch (e) {
    showToast('error', 'Gagal', extractApiError(e, 'Gagal memuat detail surat jalan.'))
  }
}

const submitForm = async () => {
  isSaving.value = true
  try {
    const payload = {
      customer_id: Number(form.customer_id),
      driver_id: Number(form.driver_id),
      scheduled_at: form.scheduled_at || null,
      notes: form.notes,
      items: form.items.map((it) => ({ product_id: Number(it.product_id), quantity: Number(it.quantity) })),
    }
    if (formMode.value === 'create') {
      await api.post('/deliveries', payload)
      showToast('success', 'Berhasil', 'Surat jalan dibuat. Menunggu konfirmasi muat supir.')
    } else {
      await api.put(`/deliveries/${editingId.value}`, payload)
      showToast('success', 'Berhasil', 'Surat jalan diperbarui.')
    }
    isFormOpen.value = false
    await fetchDeliveries()
  } catch (e) {
    showToast('error', 'Gagal', extractApiError(e, 'Gagal menyimpan surat jalan.'))
  } finally {
    isSaving.value = false
  }
}

const showDetail = async (item) => {
  revokeProofBlob()
  try {
    detail.value = await deliveryStore.fetchDetail(item.id)
    if (detail.value.has_proof && !detail.value.proof_url) {
      proofLoading.value = true
      try {
        proofBlobUrl.value = await deliveryStore.fetchProofBlobUrl(item.id)
      } catch {
        proofBlobUrl.value = ''
      } finally {
        proofLoading.value = false
      }
    }
  } catch (e) {
    showToast('error', 'Gagal', extractApiError(e, 'Gagal memuat detail pengiriman.'))
  }
}

const closeDetail = () => {
  revokeProofBlob()
  detail.value = null
}

const openCancelModal = (item) => {
  cancelTarget.value = item
  cancelReason.value = ''
}

const submitCancel = async () => {
  if (!cancelTarget.value) return
  isSaving.value = true
  try {
    const res = await api.post(`/deliveries/${cancelTarget.value.id}/cancel`, { notes: cancelReason.value })
    showToast('success', 'Dibatalkan', res.data.message || 'Surat jalan dibatalkan.')
    cancelTarget.value = null
    await fetchDeliveries()
  } catch (e) {
    showToast('error', 'Gagal', extractApiError(e, 'Gagal membatalkan pengiriman.'))
  } finally {
    isSaving.value = false
  }
}

onMounted(async () => {
  await driverStore.fetchDrivers()
  await fetchDeliveries()
})

onUnmounted(revokeProofBlob)
</script>

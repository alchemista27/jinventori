<template>
  <div class="space-y-4 max-w-2xl mx-auto pb-8">
    <div class="flex items-center gap-3">
      <router-link to="/driver" class="h-11 w-11 flex items-center justify-center rounded-sm bg-surface border border-border text-primary hover:bg-neutral shrink-0" aria-label="Kembali ke daftar tugas">
        <span class="material-icons-outlined text-[20px]">arrow_back</span>
      </router-link>
      <div class="min-w-0">
        <h2 class="font-display font-bold text-lg text-primary truncate">{{ order?.tracking_number || 'Detail Pengiriman' }}</h2>
        <p class="text-xs text-secondary">Muat &rarr; Jalan &rarr; Bukti Terkirim</p>
      </div>
    </div>

    <div v-if="isLoading" class="flex justify-center py-12">
      <span class="material-icons-outlined animate-spin text-tertiary text-4xl">refresh</span>
    </div>

    <div v-else-if="loadError" class="bg-red-50 border border-red-200 text-red-700 rounded-md p-4 text-sm">
      {{ loadError }}
    </div>

    <template v-else-if="order">
      <div class="bg-surface border border-border rounded-md p-4 space-y-3 shadow-sm">
        <div class="flex items-center justify-between gap-2">
          <span class="text-xs uppercase font-label text-secondary">Status</span>
          <span class="px-2.5 py-1 text-xs rounded-sm border font-label font-semibold" :class="statusMeta(order.status).badge">
            {{ statusMeta(order.status).label }}
          </span>
        </div>

        <div class="border-t border-border pt-3 space-y-1">
          <div class="font-display font-bold text-base text-primary">{{ order.customer_name }}</div>
          <div v-if="order.customer_contact" class="text-xs text-secondary">PIC: {{ order.customer_contact }}</div>
          <div class="text-sm text-primary">{{ order.delivery_address }}</div>
          <a
            v-if="order.customer_phone"
            :href="`tel:${order.customer_phone}`"
            class="inline-flex items-center gap-1.5 mt-2 px-3.5 py-2.5 bg-neutral border border-border rounded-sm text-xs font-label font-semibold text-tertiary"
          >
            <span class="material-icons-outlined text-[16px]">call</span>
            Hubungi {{ order.customer_phone }}
          </a>
        </div>

        <div v-if="order.notes" class="text-xs text-secondary bg-neutral p-2.5 rounded-sm border border-border">
          Catatan gudang: {{ order.notes }}
        </div>
      </div>

      <div class="bg-surface border border-border rounded-md p-4 space-y-3 shadow-sm">
        <h3 class="font-label font-bold text-xs uppercase text-secondary">Daftar Barang</h3>
        <div class="divide-y divide-border">
          <div v-for="item in order.items" :key="item.id" class="py-2.5 flex items-center justify-between gap-3">
            <div class="min-w-0">
              <div class="font-medium text-sm text-primary">{{ item.product_name_snapshot }}</div>
              <div class="text-xs text-secondary">{{ item.sku_snapshot }}</div>
            </div>
            <div class="font-display font-bold text-base text-primary tabular-nums shrink-0">
              {{ item.quantity }} {{ item.unit_snapshot }}
            </div>
          </div>
        </div>
      </div>

      <div v-if="order.status === 'assigned'" class="bg-amber-50 border border-amber-200 rounded-md p-4 space-y-3">
        <p class="text-sm text-amber-900">
          Pastikan semua barang sudah masuk kendaraan. Setelah dikonfirmasi, stok di gudang otomatis di-hold.
        </p>
        <button
          type="button"
          :disabled="isSubmitting"
          @click="confirmLoad"
          class="w-full bg-tertiary text-on-tertiary font-label font-bold text-sm rounded-sm py-3.5 px-4 hover:brightness-90 disabled:opacity-50 flex items-center justify-center gap-2"
        >
          <span class="material-icons-outlined text-[20px]">inventory</span>
          {{ isSubmitting ? 'Memproses...' : 'Konfirmasi Barang Masuk Mobil' }}
        </button>
      </div>

      <div v-else-if="order.status === 'loaded'" class="bg-blue-50 border border-blue-200 rounded-md p-4 space-y-3">
        <p class="text-sm text-blue-900">
          Barang sudah di-hold. Tekan saat mulai berangkat menuju alamat tujuan.
        </p>
        <button
          type="button"
          :disabled="isSubmitting"
          @click="confirmDepart"
          class="w-full bg-tertiary text-on-tertiary font-label font-bold text-sm rounded-sm py-3.5 px-4 hover:brightness-90 disabled:opacity-50 flex items-center justify-center gap-2"
        >
          <span class="material-icons-outlined text-[20px]">local_shipping</span>
          {{ isSubmitting ? 'Memproses...' : 'Konfirmasi Jalan / Berangkat' }}
        </button>
      </div>

      <form v-else-if="order.status === 'in_transit'" @submit.prevent="submitDeliver" class="bg-surface border border-tertiary rounded-md p-4 space-y-4 shadow-sm">
        <div>
          <h3 class="font-display font-bold text-base text-primary">Konfirmasi Barang Terkirim</h3>
          <p class="text-xs text-secondary mt-0.5">Unggah foto bukti penerimaan. Stok dikurangi permanen setelah bukti tersimpan.</p>
        </div>

        <div class="space-y-3">
          <div class="font-label text-sm text-primary">Foto Bukti Terkirim <span class="text-red-600">*</span></div>
          <div class="grid grid-cols-2 gap-2.5">
            <label class="flex items-center justify-center gap-2 py-3 px-3 border border-border rounded-sm bg-neutral hover:border-tertiary cursor-pointer text-sm font-label font-semibold text-primary">
              <span class="material-icons-outlined text-[20px] text-tertiary">photo_camera</span>
              Buka Kamera
              <input type="file" accept="image/*" capture="environment" class="hidden" @change="onFileSelected">
            </label>
            <label class="flex items-center justify-center gap-2 py-3 px-3 border border-border rounded-sm bg-neutral hover:border-tertiary cursor-pointer text-sm font-label font-semibold text-primary">
              <span class="material-icons-outlined text-[20px] text-tertiary">photo_library</span>
              Pilih Galeri
              <input type="file" accept="image/*" class="hidden" @change="onFileSelected">
            </label>
          </div>
          <div v-if="proofFile" class="text-xs text-secondary truncate">File siap diunggah: {{ proofFile.name }}</div>
          <img v-if="proofPreview" :src="proofPreview" alt="Preview foto bukti" class="w-full rounded-sm border border-border max-h-64 object-contain bg-neutral">
        </div>

        <div>
          <label for="deliver-notes" class="block font-label text-sm text-primary mb-1">Catatan Penerima <span class="text-xs font-normal text-secondary">(Opsional)</span></label>
          <textarea id="deliver-notes" v-model="deliverNotes" rows="2" placeholder="Nama penerima dan kondisi barang" class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 text-sm outline-none focus:border-tertiary"></textarea>
        </div>

        <button
          type="submit"
          :disabled="isSubmitting || !proofFile"
          class="w-full bg-tertiary text-on-tertiary font-label font-bold text-sm rounded-sm py-3.5 px-4 hover:brightness-90 disabled:opacity-50 flex items-center justify-center gap-2"
        >
          <span class="material-icons-outlined text-[20px]">check_circle</span>
          {{ isSubmitting ? 'Mengunggah & Menyimpan...' : 'Konfirmasi Barang Terkirim' }}
        </button>
      </form>

      <div v-else-if="order.status === 'delivered' && order.has_proof" class="bg-green-50 border border-green-200 rounded-md p-4 space-y-2">
        <div class="font-label font-bold text-xs uppercase text-green-800">Bukti Pengiriman Tersimpan</div>
        <a v-if="existingProofDisplayUrl" :href="existingProofDisplayUrl" target="_blank" rel="noopener noreferrer" class="block">
          <img :src="existingProofDisplayUrl" alt="Foto bukti terkirim" class="w-full rounded-sm border border-green-200 max-h-72 object-contain bg-white">
        </a>
        <div v-if="order.delivery_notes" class="text-xs text-green-900">Catatan: {{ order.delivery_notes }}</div>
      </div>

      <div class="bg-surface border border-border rounded-md p-4 space-y-2 shadow-sm">
        <h3 class="font-label font-bold text-xs uppercase text-secondary">Riwayat Status</h3>
        <div v-for="h in order.history" :key="h.id" class="border-l-2 border-tertiary pl-3 py-1">
          <div class="font-bold text-xs text-primary">{{ statusMeta(h.status).label }}</div>
          <div class="text-[11px] text-secondary">{{ formatDateTime(h.created_at) }} · {{ h.changed_by_name || '-' }}</div>
          <div v-if="h.notes" class="text-xs text-primary">{{ h.notes }}</div>
        </div>
      </div>
    </template>

    <Toast :show="toast.show" :type="toast.type" :title="toast.title" :message="toast.message" @close="toast.show = false" />
  </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import api from '@/services/api'
import { useDeliveryStore } from '@/stores/delivery'
import { compressImage, formatDateTime, statusMeta } from '@/lib/delivery'
import { extractApiError } from '@/lib/errors'
import Toast from '@/components/common/Toast.vue'

const route = useRoute()
const deliveryStore = useDeliveryStore()

const order = ref(null)
const isLoading = ref(false)
const loadError = ref('')
const isSubmitting = ref(false)

const proofFile = ref(null)
const proofPreview = ref('')
const deliverNotes = ref('')
const existingProofBlobUrl = ref('')
const existingProofDisplayUrl = computed(() => order.value?.proof_url || existingProofBlobUrl.value || '')

const toast = reactive({ show: false, type: 'info', title: '', message: '' })

const showToast = (type, title, message) => {
  toast.type = type
  toast.title = title
  toast.message = message
  toast.show = true
  setTimeout(() => { toast.show = false }, 4000)
}

const revokeExistingBlob = () => {
  if (existingProofBlobUrl.value) {
    URL.revokeObjectURL(existingProofBlobUrl.value)
    existingProofBlobUrl.value = ''
  }
}

const fetchDetail = async () => {
  isLoading.value = true
  loadError.value = ''
  try {
    order.value = await deliveryStore.fetchDetail(route.params.id)
    revokeExistingBlob()
    if (order.value.has_proof && !order.value.proof_url) {
      try {
        existingProofBlobUrl.value = await deliveryStore.fetchProofBlobUrl(order.value.id)
      } catch {
        existingProofBlobUrl.value = ''
      }
    }
  } catch (e) {
    loadError.value = extractApiError(e, 'Gagal memuat detail pengiriman.')
  } finally {
    isLoading.value = false
  }
}

const confirmLoad = async () => {
  isSubmitting.value = true
  try {
    const res = await api.post(`/deliveries/${order.value.id}/load`, {})
    showToast('success', 'Stok Di-Hold', res.data.message || 'Barang dikonfirmasi masuk mobil.')
    await fetchDetail()
  } catch (e) {
    showToast('error', 'Gagal Konfirmasi Muat', extractApiError(e, 'Gagal mengonfirmasi barang masuk mobil.'))
  } finally {
    isSubmitting.value = false
  }
}

const confirmDepart = async () => {
  isSubmitting.value = true
  try {
    const res = await api.post(`/deliveries/${order.value.id}/depart`, {})
    showToast('success', 'Berangkat', res.data.message || 'Status perjalanan diperbarui.')
    await fetchDetail()
  } catch (e) {
    showToast('error', 'Gagal', extractApiError(e, 'Gagal mengonfirmasi keberangkatan.'))
  } finally {
    isSubmitting.value = false
  }
}

const onFileSelected = async (event) => {
  const file = event.target.files?.[0]
  event.target.value = ''
  if (!file) return
  try {
    const compressed = await compressImage(file, 1280, 0.8)
    proofFile.value = compressed
    if (proofPreview.value) URL.revokeObjectURL(proofPreview.value)
    proofPreview.value = URL.createObjectURL(compressed)
  } catch (e) {
    showToast('error', 'Foto Tidak Valid', e.message || 'Gagal memproses foto.')
  }
}

const submitDeliver = async () => {
  if (!proofFile.value) {
    showToast('error', 'Foto Wajib', 'Unggah foto bukti terkirim terlebih dahulu.')
    return
  }
  isSubmitting.value = true
  try {
    const formData = new FormData()
    formData.append('proof_photo', proofFile.value)
    if (deliverNotes.value.trim()) {
      formData.append('notes', deliverNotes.value.trim())
    }
    const res = await api.post(`/deliveries/${order.value.id}/deliver`, formData)
    showToast('success', 'Terkirim', res.data.message || 'Pengiriman selesai dan stok dikurangi permanen.')
    proofFile.value = null
    if (proofPreview.value) {
      URL.revokeObjectURL(proofPreview.value)
      proofPreview.value = ''
    }
    deliverNotes.value = ''
    await fetchDetail()
  } catch (e) {
    showToast('error', 'Gagal', extractApiError(e, 'Gagal mengonfirmasi barang terkirim.'))
  } finally {
    isSubmitting.value = false
  }
}

onMounted(fetchDetail)

onUnmounted(() => {
  if (proofPreview.value) URL.revokeObjectURL(proofPreview.value)
  revokeExistingBlob()
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3">
      <div>
        <h2 class="font-display font-bold text-xl sm:text-h3 text-primary">Data Konsumen</h2>
        <p class="font-body text-secondary text-sm">Master data tujuan pengiriman barang.</p>
      </div>
      <button @click="openModal('create')" class="w-full sm:w-auto bg-tertiary text-on-tertiary font-label text-label-md rounded-sm px-4 py-2.5 sm:py-2 hover:brightness-90 transition-all flex items-center justify-center whitespace-nowrap">
        <span class="material-icons-outlined text-[18px] mr-1">add</span> Tambah Konsumen
      </button>
    </div>

    <div class="bg-surface p-3 sm:p-4 rounded-md border border-border">
      <input
        v-model="searchQuery"
        @input="debounceSearch"
        type="text"
        placeholder="Cari kode, nama konsumen, PIC, telepon, atau kota..."
        class="w-full bg-white text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary"
      >
    </div>

    <div v-if="customerStore.isLoading" class="flex justify-center py-10">
      <span class="material-icons-outlined animate-spin text-tertiary text-4xl">refresh</span>
    </div>
    <DataTable v-else :columns="columns" :data="customerStore.customers">
      <template #customer_code="{ item }">
        <span class="font-label font-semibold text-primary">{{ item.customer_code }}</span>
      </template>
      <template #address="{ item }">
        <div class="max-w-xs truncate" :title="item.address">{{ item.address }}</div>
      </template>
      <template #actions="{ item }">
        <div class="flex items-center gap-0.5 whitespace-nowrap">
          <button @click="openModal('edit', item)" class="h-10 w-10 flex items-center justify-center rounded-sm text-secondary hover:text-tertiary hover:bg-neutral" aria-label="Edit konsumen">
            <span class="material-icons-outlined text-[19px]">edit</span>
          </button>
          <button @click="confirmDelete(item)" class="h-10 w-10 flex items-center justify-center rounded-sm text-secondary hover:text-red-600 hover:bg-red-50" aria-label="Hapus konsumen">
            <span class="material-icons-outlined text-[19px]">delete</span>
          </button>
        </div>
      </template>
    </DataTable>

    <Modal :isOpen="isModalOpen" :title="modalMode === 'create' ? 'Tambah Konsumen' : 'Edit Konsumen'" @close="isModalOpen = false">
      <form @submit.prevent="saveCustomer" class="space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block font-label text-label-md text-primary mb-1">
              Kode <span v-if="modalMode === 'create'" class="text-xs font-normal text-secondary">(Opsional)</span>
            </label>
            <input v-model="form.customer_code" :required="modalMode === 'edit'" type="text" placeholder="Otomatis CST-xxx" class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
          </div>
          <div>
            <label class="block font-label text-label-md text-primary mb-1">Kota</label>
            <input v-model="form.city" type="text" placeholder="Jakarta Selatan" class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
          </div>
        </div>
        <div>
          <label class="block font-label text-label-md text-primary mb-1">Nama Konsumen / Toko</label>
          <input v-model="form.name" type="text" required class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block font-label text-label-md text-primary mb-1">PIC / Kontak</label>
            <input v-model="form.contact_person" type="text" class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
          </div>
          <div>
            <label class="block font-label text-label-md text-primary mb-1">No. Telepon</label>
            <input v-model="form.phone" type="text" class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
          </div>
        </div>
        <div>
          <label class="block font-label text-label-md text-primary mb-1">Alamat Lengkap</label>
          <textarea v-model="form.address" rows="2" required class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary"></textarea>
        </div>
        <div>
          <label class="block font-label text-label-md text-primary mb-1">Catatan</label>
          <textarea v-model="form.notes" rows="2" class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary" placeholder="Jam buka, patokan lokasi, dll..."></textarea>
        </div>
        <div class="flex flex-col-reverse sm:flex-row sm:justify-end pt-4 gap-2 sm:gap-3">
          <button type="button" @click="isModalOpen = false" class="bg-transparent border border-tertiary text-tertiary px-4 py-2.5 sm:py-2 rounded-sm hover:bg-tertiary/10 font-label text-label-md">Batal</button>
          <button type="submit" :disabled="isSaving" class="bg-tertiary text-on-tertiary px-4 py-2.5 sm:py-2 rounded-sm hover:brightness-90 font-label text-label-md">
            {{ isSaving ? 'Menyimpan...' : 'Simpan' }}
          </button>
        </div>
      </form>
    </Modal>

    <Modal :isOpen="isDeleteOpen" title="Konfirmasi Hapus" @close="isDeleteOpen = false">
      <p>Apakah Anda yakin ingin menghapus konsumen <strong>{{ selectedCustomer?.name }}</strong>?</p>
      <div class="flex flex-col-reverse sm:flex-row sm:justify-end pt-6 gap-2 sm:gap-3">
        <button @click="isDeleteOpen = false" class="bg-transparent border border-secondary text-secondary px-4 py-2.5 sm:py-2 rounded-sm font-label text-label-md">Batal</button>
        <button @click="deleteCustomer" :disabled="isSaving" class="bg-transparent border border-red-600 text-red-600 px-4 py-2.5 sm:py-2 rounded-sm hover:bg-red-50 font-label text-label-md">Ya, Hapus</button>
      </div>
    </Modal>

    <Toast :show="toast.show" :type="toast.type" :title="toast.title" :message="toast.message" @close="toast.show = false" />
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue'
import { useCustomerStore } from '@/stores/customers'
import api from '@/services/api'
import { extractApiError } from '@/lib/errors'
import DataTable from '@/components/common/DataTable.vue'
import Modal from '@/components/common/Modal.vue'
import Toast from '@/components/common/Toast.vue'

const customerStore = useCustomerStore()

const columns = [
  { key: 'customer_code', label: 'Kode' },
  { key: 'name', label: 'Nama Konsumen' },
  { key: 'contact_person', label: 'PIC' },
  { key: 'phone', label: 'Telepon' },
  { key: 'city', label: 'Kota' },
  { key: 'address', label: 'Alamat' },
  { key: 'actions', label: 'Aksi' },
]

const searchQuery = ref('')
let searchTimeout = null

const isModalOpen = ref(false)
const isDeleteOpen = ref(false)
const modalMode = ref('create')
const isSaving = ref(false)
const selectedCustomer = ref(null)
const toast = reactive({ show: false, type: 'info', title: '', message: '' })

const defaultForm = { customer_code: '', name: '', contact_person: '', phone: '', address: '', city: '', notes: '' }
const form = reactive({ ...defaultForm })

const fetchCustomers = () => {
  customerStore.fetchCustomers({ search: searchQuery.value })
}

const debounceSearch = () => {
  clearTimeout(searchTimeout)
  searchTimeout = setTimeout(fetchCustomers, 300)
}

const openModal = (mode, customer = null) => {
  modalMode.value = mode
  if (mode === 'edit' && customer) {
    selectedCustomer.value = customer
    Object.assign(form, {
      customer_code: customer.customer_code || '',
      name: customer.name || '',
      contact_person: customer.contact_person || '',
      phone: customer.phone || '',
      address: customer.address || '',
      city: customer.city || '',
      notes: customer.notes || '',
    })
  } else {
    selectedCustomer.value = null
    Object.assign(form, defaultForm)
  }
  isModalOpen.value = true
}

const saveCustomer = async () => {
  isSaving.value = true
  try {
    if (modalMode.value === 'create') {
      await api.post('/customers', form)
      showToast('success', 'Berhasil', 'Data konsumen ditambahkan.')
    } else {
      await api.put(`/customers/${selectedCustomer.value.id}`, form)
      showToast('success', 'Berhasil', 'Data konsumen diperbarui.')
    }
    isModalOpen.value = false
    fetchCustomers()
  } catch (error) {
    showToast('error', 'Gagal', extractApiError(error, 'Gagal menyimpan data konsumen.'))
  } finally {
    isSaving.value = false
  }
}

const confirmDelete = (customer) => {
  selectedCustomer.value = customer
  isDeleteOpen.value = true
}

const deleteCustomer = async () => {
  isSaving.value = true
  try {
    await api.delete(`/customers/${selectedCustomer.value.id}`)
    showToast('success', 'Berhasil', 'Data konsumen dihapus.')
    isDeleteOpen.value = false
    fetchCustomers()
  } catch (error) {
    showToast('error', 'Gagal', extractApiError(error, 'Gagal menghapus konsumen.'))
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

onMounted(fetchCustomers)
</script>

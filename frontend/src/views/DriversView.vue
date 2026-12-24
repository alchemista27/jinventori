<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3">
      <div>
        <h2 class="font-display font-bold text-xl sm:text-h3 text-primary">Data Supir</h2>
        <p class="font-body text-secondary text-sm">Daftar supir dan armada pengiriman.</p>
      </div>
      <button v-if="authStore.isAdmin" @click="openModal('create')" class="w-full sm:w-auto bg-tertiary text-on-tertiary font-label text-label-md rounded-sm px-4 py-2.5 sm:py-2 hover:brightness-90 transition-all flex items-center justify-center whitespace-nowrap">
        <span class="material-icons-outlined text-[18px] mr-1">add</span> Tambah Supir
      </button>
    </div>

    <div class="bg-surface p-3 sm:p-4 rounded-md border border-border">
      <input
        v-model="searchQuery"
        @input="debounceSearch"
        type="text"
        placeholder="Cari kode, nama, username, plat nomor, atau telepon..."
        class="w-full bg-white text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary"
      >
    </div>

    <div v-if="driverStore.isLoading" class="flex justify-center py-10">
      <span class="material-icons-outlined animate-spin text-tertiary text-4xl">refresh</span>
    </div>
    <DataTable v-else :columns="columns" :data="driverStore.drivers">
      <template #driver_code="{ item }">
        <span class="font-label font-semibold text-primary">{{ item.driver_code }}</span>
      </template>
      <template #vehicle="{ item }">
        <span>{{ item.vehicle_type || '-' }}</span>
        <span v-if="item.vehicle_plate" class="text-xs text-secondary block">{{ item.vehicle_plate }}</span>
      </template>
      <template #active_deliveries="{ item }">
        <span class="px-2 py-0.5 text-xs rounded-sm font-label" :class="Number(item.active_deliveries) > 0 ? 'bg-teal-100 text-teal-800' : 'bg-neutral text-secondary'">
          {{ item.active_deliveries || 0 }} aktif
        </span>
      </template>
      <template #actions="{ item }">
        <div v-if="authStore.isAdmin" class="flex items-center gap-0.5 whitespace-nowrap">
          <button @click="openModal('edit', item)" class="h-10 w-10 flex items-center justify-center rounded-sm text-secondary hover:text-tertiary hover:bg-neutral" aria-label="Edit supir">
            <span class="material-icons-outlined text-[19px]">edit</span>
          </button>
          <button @click="confirmDelete(item)" class="h-10 w-10 flex items-center justify-center rounded-sm text-secondary hover:text-red-600 hover:bg-red-50" aria-label="Hapus supir">
            <span class="material-icons-outlined text-[19px]">delete</span>
          </button>
        </div>
        <span v-else class="text-xs text-secondary">Lihat saja</span>
      </template>
    </DataTable>

    <Modal :isOpen="isModalOpen" :title="modalMode === 'create' ? 'Tambah Supir & Akun Login' : 'Edit Data Supir'" @close="isModalOpen = false">
      <form @submit.prevent="saveDriver" class="space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block font-label text-label-md text-primary mb-1">Nama Lengkap</label>
            <input v-model="form.full_name" type="text" required class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
          </div>
          <div>
            <label class="block font-label text-label-md text-primary mb-1">
              Kode Supir <span v-if="modalMode === 'create'" class="text-xs font-normal text-secondary">(Opsional)</span>
            </label>
            <input v-model="form.driver_code" :required="modalMode === 'edit'" type="text" placeholder="Otomatis DRV-xxx" class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block font-label text-label-md text-primary mb-1">Username Login</label>
            <input v-model="form.username" type="text" required class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
          </div>
          <div>
            <label class="block font-label text-label-md text-primary mb-1">
              Password <span v-if="modalMode === 'edit'" class="text-xs font-normal text-secondary">(Opsional)</span>
            </label>
            <input v-model="form.password" type="password" :required="modalMode === 'create'" minlength="6" class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block font-label text-label-md text-primary mb-1">No. Telepon</label>
            <input v-model="form.phone" type="text" class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
          </div>
          <div>
            <label class="block font-label text-label-md text-primary mb-1">No. SIM</label>
            <input v-model="form.license_number" type="text" class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label class="block font-label text-label-md text-primary mb-1">Jenis Kendaraan</label>
            <input v-model="form.vehicle_type" type="text" placeholder="Pickup Box, Engkel..." class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
          </div>
          <div>
            <label class="block font-label text-label-md text-primary mb-1">Plat Nomor</label>
            <input v-model="form.vehicle_plate" type="text" placeholder="B 1234 XYZ" class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
          </div>
        </div>
        <div class="flex flex-col-reverse sm:flex-row sm:justify-end pt-4 gap-2 sm:gap-3">
          <button type="button" @click="isModalOpen = false" class="bg-transparent border border-tertiary text-tertiary px-4 py-2.5 sm:py-2 rounded-sm hover:bg-tertiary/10 font-label text-label-md">Batal</button>
          <button type="submit" :disabled="isSaving" class="bg-tertiary text-on-tertiary px-4 py-2.5 sm:py-2 rounded-sm hover:brightness-90 font-label text-label-md">
            {{ isSaving ? 'Menyimpan...' : 'Simpan' }}
          </button>
        </div>
      </form>
    </Modal>

    <Modal :isOpen="isDeleteOpen" title="Konfirmasi Nonaktifkan" @close="isDeleteOpen = false">
      <p>Apakah Anda yakin ingin menonaktifkan supir <strong>{{ selectedDriver?.full_name }}</strong>?</p>
      <div class="flex flex-col-reverse sm:flex-row sm:justify-end pt-6 gap-2 sm:gap-3">
        <button @click="isDeleteOpen = false" class="bg-transparent border border-secondary text-secondary px-4 py-2.5 sm:py-2 rounded-sm font-label text-label-md">Batal</button>
        <button @click="deleteDriver" :disabled="isSaving" class="bg-transparent border border-red-600 text-red-600 px-4 py-2.5 sm:py-2 rounded-sm hover:bg-red-50 font-label text-label-md">Ya, Nonaktifkan</button>
      </div>
    </Modal>

    <Toast :show="toast.show" :type="toast.type" :title="toast.title" :message="toast.message" @close="toast.show = false" />
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useDriverStore } from '@/stores/drivers'
import { useAuthStore } from '@/stores/auth'
import api from '@/services/api'
import { extractApiError } from '@/lib/errors'
import DataTable from '@/components/common/DataTable.vue'
import Modal from '@/components/common/Modal.vue'
import Toast from '@/components/common/Toast.vue'

const driverStore = useDriverStore()
const authStore = useAuthStore()

const columns = computed(() => {
  const base = [
    { key: 'driver_code', label: 'Kode' },
    { key: 'full_name', label: 'Nama Supir' },
    { key: 'username', label: 'Username' },
    { key: 'phone', label: 'Telepon' },
    { key: 'vehicle', label: 'Kendaraan' },
    { key: 'active_deliveries', label: 'Tugas Aktif' },
  ]
  if (authStore.isAdmin) base.push({ key: 'actions', label: 'Aksi' })
  return base
})

const searchQuery = ref('')
let searchTimeout = null

const isModalOpen = ref(false)
const isDeleteOpen = ref(false)
const modalMode = ref('create')
const isSaving = ref(false)
const selectedDriver = ref(null)
const toast = reactive({ show: false, type: 'info', title: '', message: '' })

const defaultForm = {
  full_name: '',
  driver_code: '',
  username: '',
  password: '',
  phone: '',
  license_number: '',
  vehicle_type: '',
  vehicle_plate: '',
}
const form = reactive({ ...defaultForm })

const fetchDrivers = () => {
  driverStore.fetchDrivers({ search: searchQuery.value })
}

const debounceSearch = () => {
  clearTimeout(searchTimeout)
  searchTimeout = setTimeout(fetchDrivers, 300)
}

const openModal = (mode, driver = null) => {
  modalMode.value = mode
  if (mode === 'edit' && driver) {
    selectedDriver.value = driver
    Object.assign(form, {
      full_name: driver.full_name || '',
      driver_code: driver.driver_code || '',
      username: driver.username || '',
      password: '',
      phone: driver.phone || '',
      license_number: driver.license_number || '',
      vehicle_type: driver.vehicle_type || '',
      vehicle_plate: driver.vehicle_plate || '',
    })
  } else {
    selectedDriver.value = null
    Object.assign(form, defaultForm)
  }
  isModalOpen.value = true
}

const saveDriver = async () => {
  isSaving.value = true
  try {
    if (modalMode.value === 'create') {
      await api.post('/drivers', form)
      showToast('success', 'Berhasil', 'Data supir dan akun login berhasil dibuat.')
    } else {
      const payload = { ...form }
      if (!payload.password) delete payload.password
      await api.put(`/drivers/${selectedDriver.value.id}`, payload)
      showToast('success', 'Berhasil', 'Data supir diperbarui.')
    }
    isModalOpen.value = false
    fetchDrivers()
  } catch (error) {
    showToast('error', 'Gagal', extractApiError(error, 'Gagal menyimpan data supir.'))
  } finally {
    isSaving.value = false
  }
}

const confirmDelete = (driver) => {
  selectedDriver.value = driver
  isDeleteOpen.value = true
}

const deleteDriver = async () => {
  isSaving.value = true
  try {
    await api.delete(`/drivers/${selectedDriver.value.id}`)
    showToast('success', 'Berhasil', 'Supir dinonaktifkan.')
    isDeleteOpen.value = false
    fetchDrivers()
  } catch (error) {
    showToast('error', 'Gagal', extractApiError(error, 'Gagal menonaktifkan supir.'))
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

onMounted(fetchDrivers)
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3">
      <div>
        <h2 class="font-display font-bold text-xl sm:text-h3 text-primary">Manajemen Pengguna</h2>
        <p class="font-body text-secondary text-sm">Kelola akun admin, petugas gudang, dan supir.</p>
      </div>
      <button @click="openModal('create')" class="w-full sm:w-auto bg-tertiary text-on-tertiary font-label text-label-md rounded-sm px-4 py-2.5 sm:py-2 hover:brightness-90 transition-all flex items-center justify-center whitespace-nowrap">
        <span class="material-icons-outlined text-[18px] mr-1">add</span> Tambah User
      </button>
    </div>

    <DataTable :columns="columns" :data="users">
      <template #role="{ item }">
        <span class="px-2 py-0.5 text-xs rounded-sm font-label uppercase" :class="roleBadge(item.role)">
          {{ item.role }}
        </span>
      </template>
      <template #actions="{ item }">
        <div class="flex items-center gap-0.5 whitespace-nowrap">
          <button @click="openModal('edit', item)" class="h-10 w-10 flex items-center justify-center rounded-sm text-secondary hover:text-tertiary hover:bg-neutral" aria-label="Edit user">
            <span class="material-icons-outlined text-[19px]">edit</span>
          </button>
          <button @click="confirmDelete(item)" class="h-10 w-10 flex items-center justify-center rounded-sm text-secondary hover:text-red-600 hover:bg-red-50 disabled:opacity-40" :disabled="Number(item.id) === Number(authStore.user?.id)" aria-label="Hapus user">
            <span class="material-icons-outlined text-[19px]">delete</span>
          </button>
        </div>
      </template>
    </DataTable>

    <Modal :isOpen="isModalOpen" :title="modalMode === 'create' ? 'Tambah User Baru' : 'Edit User'" @close="isModalOpen = false">
      <form @submit.prevent="saveUser" class="space-y-4">
        <div>
          <label class="block font-label text-label-md text-primary mb-1">Nama Lengkap</label>
          <input v-model="form.full_name" type="text" required class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
        </div>
        <div>
          <label class="block font-label text-label-md text-primary mb-1">Username</label>
          <input v-model="form.username" type="text" required class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
        </div>
        <div>
          <label class="block font-label text-label-md text-primary mb-1">Password <span v-if="modalMode === 'edit'" class="text-xs text-secondary font-normal">(Kosongkan jika tidak diubah)</span></label>
          <input v-model="form.password" type="password" :required="modalMode === 'create'" minlength="6" class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
        </div>
        <div>
          <label class="block font-label text-label-md text-primary mb-1">Role</label>
          <select v-model="form.role" class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
            <option value="gudang">Gudang</option>
            <option value="supir">Supir</option>
            <option value="admin">Admin</option>
          </select>
          <p v-if="form.role === 'supir'" class="text-xs text-secondary mt-1">
            Untuk mengisi kendaraan &amp; SIM, kelola lewat <router-link to="/drivers" class="text-tertiary hover:underline" @click="isModalOpen = false">Data Supir</router-link>.
          </p>
        </div>
        <div class="flex flex-col-reverse sm:flex-row sm:justify-end pt-4 gap-2 sm:gap-3">
          <button type="button" @click="isModalOpen = false" class="bg-transparent border border-tertiary text-tertiary px-4 py-2.5 sm:py-2 rounded-sm hover:bg-tertiary/10 font-label text-label-md">Batal</button>
          <button type="submit" class="bg-tertiary text-on-tertiary px-4 py-2.5 sm:py-2 rounded-sm hover:brightness-90 font-label text-label-md" :disabled="isSaving">{{ isSaving ? 'Menyimpan...' : 'Simpan' }}</button>
        </div>
      </form>
    </Modal>

    <Modal :isOpen="isDeleteOpen" title="Konfirmasi Hapus" @close="isDeleteOpen = false">
      <p>Apakah Anda yakin ingin menonaktifkan pengguna <strong>{{ selectedUser?.full_name }}</strong>?</p>
      <div class="flex flex-col-reverse sm:flex-row sm:justify-end pt-6 gap-2 sm:gap-3">
        <button @click="isDeleteOpen = false" class="bg-transparent border border-secondary text-secondary px-4 py-2.5 sm:py-2 rounded-sm font-label text-label-md">Batal</button>
        <button @click="deleteUser" class="bg-transparent border border-red-600 text-red-600 px-4 py-2.5 sm:py-2 rounded-sm hover:bg-red-50 font-label text-label-md" :disabled="isSaving">Ya, Nonaktifkan</button>
      </div>
    </Modal>

    <Toast :show="toast.show" :type="toast.type" :title="toast.title" :message="toast.message" @close="toast.show = false" />
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import api from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import { extractApiError } from '@/lib/errors'
import DataTable from '@/components/common/DataTable.vue'
import Modal from '@/components/common/Modal.vue'
import Toast from '@/components/common/Toast.vue'

const authStore = useAuthStore()

const columns = [
  { key: 'full_name', label: 'Nama Lengkap' },
  { key: 'username', label: 'Username' },
  { key: 'role', label: 'Role' },
  { key: 'actions', label: 'Aksi' },
]

const users = ref([])
const isModalOpen = ref(false)
const isDeleteOpen = ref(false)
const modalMode = ref('create')
const isSaving = ref(false)
const selectedUser = ref(null)
const toast = reactive({ show: false, type: 'info', title: '', message: '' })

const defaultForm = { username: '', password: '', full_name: '', role: 'gudang' }
const form = reactive({ ...defaultForm })

const roleBadge = (role) => {
  if (role === 'admin') return 'bg-blue-100 text-blue-800'
  if (role === 'gudang') return 'bg-teal-100 text-teal-800'
  if (role === 'supir') return 'bg-amber-100 text-amber-800'
  return 'bg-neutral text-secondary'
}

const fetchUsers = async () => {
  try {
    const res = await api.get('/users')
    users.value = res.data
  } catch (error) {
    showToast('error', 'Gagal memuat data', 'Tidak dapat mengambil daftar user.')
  }
}

const openModal = (mode, user = null) => {
  modalMode.value = mode
  if (mode === 'edit' && user) {
    selectedUser.value = user
    Object.assign(form, { username: user.username, full_name: user.full_name, role: user.role, password: '' })
  } else {
    selectedUser.value = null
    Object.assign(form, defaultForm)
  }
  isModalOpen.value = true
}

const saveUser = async () => {
  isSaving.value = true
  try {
    if (modalMode.value === 'create') {
      await api.post('/users', form)
      showToast('success', 'Berhasil', 'User baru telah ditambahkan.')
    } else {
      const data = { ...form }
      if (!data.password) delete data.password
      await api.put(`/users/${selectedUser.value.id}`, data)
      showToast('success', 'Berhasil', 'Data user telah diperbarui.')
    }
    isModalOpen.value = false
    fetchUsers()
  } catch (error) {
    showToast('error', 'Gagal', extractApiError(error, 'Gagal menyimpan data.'))
  } finally {
    isSaving.value = false
  }
}

const confirmDelete = (user) => {
  selectedUser.value = user
  isDeleteOpen.value = true
}

const deleteUser = async () => {
  isSaving.value = true
  try {
    await api.delete(`/users/${selectedUser.value.id}`)
    showToast('success', 'Berhasil', 'User telah dinonaktifkan.')
    isDeleteOpen.value = false
    fetchUsers()
  } catch (error) {
    showToast('error', 'Gagal', extractApiError(error, 'Gagal menghapus user.'))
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

onMounted(fetchUsers)
</script>

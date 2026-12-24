<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3">
      <h2 class="font-display font-bold text-xl sm:text-h3 text-primary">Manajemen Kategori</h2>
      <button @click="openModal('create')" class="w-full sm:w-auto bg-tertiary text-on-tertiary font-label text-label-md rounded-sm px-4 py-2.5 sm:py-2 hover:brightness-90 transition-all flex items-center justify-center whitespace-nowrap">
        <span class="material-icons-outlined text-[18px] mr-1">add</span> Tambah Kategori
      </button>
    </div>

    <!-- Data Table -->
    <DataTable :columns="columns" :data="categories">
      <template #product_count="{ item }">
        <span class="px-2 py-1 text-xs rounded-sm bg-blue-100 text-blue-800 font-medium">
          {{ item.product_count }} Produk
        </span>
      </template>
      <template #actions="{ item }">
        <div class="flex items-center gap-0.5 whitespace-nowrap">
          <button @click="openModal('edit', item)" class="h-10 w-10 flex items-center justify-center rounded-sm text-secondary hover:text-tertiary hover:bg-neutral" aria-label="Edit kategori">
            <span class="material-icons-outlined text-[19px]">edit</span>
          </button>
          <button @click="confirmDelete(item)" class="h-10 w-10 flex items-center justify-center rounded-sm text-secondary hover:text-red-600 hover:bg-red-50" aria-label="Hapus kategori">
            <span class="material-icons-outlined text-[19px]">delete</span>
          </button>
        </div>
      </template>
    </DataTable>

    <!-- Create/Edit Modal -->
    <Modal :isOpen="isModalOpen" :title="modalMode === 'create' ? 'Tambah Kategori' : 'Edit Kategori'" @close="isModalOpen = false">
      <form @submit.prevent="saveCategory" class="space-y-4">
        <div>
          <label class="block font-label text-label-md text-primary mb-1">Nama Kategori</label>
          <input v-model="form.name" type="text" required class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary">
        </div>
        <div>
          <label class="block font-label text-label-md text-primary mb-1">Deskripsi <span class="text-xs text-secondary font-normal">(Opsional)</span></label>
          <textarea v-model="form.description" rows="3" class="w-full bg-surface text-primary border border-border rounded-sm px-3 py-2 outline-none focus:border-tertiary"></textarea>
        </div>

        <div class="flex flex-col-reverse sm:flex-row sm:justify-end pt-4 gap-2 sm:gap-3">
          <button type="button" @click="isModalOpen = false" class="bg-transparent border border-tertiary text-tertiary px-4 py-2.5 sm:py-2 rounded-sm hover:bg-tertiary/10 font-label text-label-md">Batal</button>
          <button type="submit" class="bg-tertiary text-on-tertiary px-4 py-2.5 sm:py-2 rounded-sm hover:brightness-90 font-label text-label-md" :disabled="isSaving">{{ isSaving ? 'Menyimpan...' : 'Simpan' }}</button>
        </div>
      </form>
    </Modal>

    <!-- Delete Confirmation Modal -->
    <Modal :isOpen="isDeleteOpen" title="Konfirmasi Hapus" @close="isDeleteOpen = false">
      <p>Apakah Anda yakin ingin menghapus kategori <strong>{{ selectedCategory?.name }}</strong>?</p>
      <div v-if="selectedCategory?.product_count > 0" class="mt-4 p-3 bg-red-50 border-l-4 border-red-500 text-red-700 text-sm">
        Kategori ini tidak dapat dihapus karena masih terhubung dengan {{ selectedCategory.product_count }} produk aktif.
      </div>
      <div class="flex flex-col-reverse sm:flex-row sm:justify-end pt-6 gap-2 sm:gap-3">
        <button @click="isDeleteOpen = false" class="bg-transparent border border-secondary text-secondary px-4 py-2.5 sm:py-2 rounded-sm font-label text-label-md">Batal</button>
        <button v-if="selectedCategory?.product_count == 0" @click="deleteCategory" class="bg-transparent border border-red-600 text-red-600 px-4 py-2.5 sm:py-2 rounded-sm hover:bg-red-50 font-label text-label-md" :disabled="isSaving">Ya, Hapus</button>
      </div>
    </Modal>

    <Toast :show="toast.show" :type="toast.type" :title="toast.title" :message="toast.message" @close="toast.show = false" />
  </div>
</template>

<script setup>
import { ref, reactive, onMounted, computed } from 'vue'
import { useProductStore } from '@/stores/product'
import api from '@/services/api'
import { extractApiError } from '@/lib/errors'
import DataTable from '@/components/common/DataTable.vue'
import Modal from '@/components/common/Modal.vue'
import Toast from '@/components/common/Toast.vue'

const productStore = useProductStore()
const categories = computed(() => productStore.categories)

const columns = [
  { key: 'name', label: 'Nama Kategori' },
  { key: 'description', label: 'Deskripsi' },
  { key: 'product_count', label: 'Jumlah Produk' },
  { key: 'actions', label: 'Aksi' }
]

const isModalOpen = ref(false)
const isDeleteOpen = ref(false)
const modalMode = ref('create')
const isSaving = ref(false)
const selectedCategory = ref(null)

const toast = reactive({ show: false, type: 'info', title: '', message: '' })

const defaultForm = { name: '', description: '' }
const form = reactive({ ...defaultForm })

const openModal = (mode, category = null) => {
  modalMode.value = mode
  if (mode === 'edit' && category) {
    selectedCategory.value = category
    Object.assign(form, { name: category.name, description: category.description })
  } else {
    Object.assign(form, defaultForm)
  }
  isModalOpen.value = true
}

const saveCategory = async () => {
  isSaving.value = true
  try {
    if (modalMode.value === 'create') {
      await api.post('/categories', form)
      showToast('success', 'Berhasil', 'Kategori baru telah ditambahkan.')
    } else {
      await api.put(`/categories/${selectedCategory.value.id}`, form)
      showToast('success', 'Berhasil', 'Data kategori telah diperbarui.')
    }
    isModalOpen.value = false
    productStore.fetchCategories()
  } catch (error) {
    showToast('error', 'Gagal', extractApiError(error, 'Gagal menyimpan data.'))
  } finally {
    isSaving.value = false
  }
}

const confirmDelete = (category) => {
  selectedCategory.value = category
  isDeleteOpen.value = true
}

const deleteCategory = async () => {
  isSaving.value = true
  try {
    await api.delete(`/categories/${selectedCategory.value.id}`)
    showToast('success', 'Berhasil', 'Kategori telah dihapus.')
    isDeleteOpen.value = false
    productStore.fetchCategories()
  } catch (error) {
    showToast('error', 'Gagal', extractApiError(error, 'Gagal menghapus kategori.'))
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

onMounted(() => {
  productStore.fetchCategories()
})
</script>

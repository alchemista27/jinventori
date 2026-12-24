<template>
  <div class="min-h-dvh bg-neutral flex items-center justify-center p-4">
    <div class="bg-surface border border-border rounded-lg shadow-lg w-full max-w-md p-5 sm:p-8">
      <div class="text-center mb-8">
        <h1 class="font-display font-bold text-h3 text-primary tracking-wide">
          J<span class="text-tertiary">INVENTORI</span>
        </h1>
        <p class="font-body text-body-sm text-secondary mt-2">Sistem Inventori &amp; Tracking Pengiriman</p>
      </div>

      <form @submit.prevent="handleLogin" class="space-y-5">
        <div
          v-if="errorMessage"
          role="alert"
          class="p-3 bg-red-50 border border-red-200 rounded-sm text-sm text-red-700"
        >
          {{ errorMessage }}
        </div>

        <div>
          <label for="login-username" class="block font-label text-label-md text-primary mb-1">Username</label>
          <input
            id="login-username"
            v-model="form.username"
            type="text"
            required
            autocomplete="username"
            class="w-full bg-surface text-primary border border-border rounded-sm px-3.5 py-2.5 font-body focus:border-tertiary focus:ring-2 focus:ring-tertiary/30 outline-none transition-all"
            placeholder="Masukkan username"
          >
        </div>

        <div>
          <label for="login-password" class="block font-label text-label-md text-primary mb-1">Password</label>
          <input
            id="login-password"
            v-model="form.password"
            type="password"
            required
            autocomplete="current-password"
            class="w-full bg-surface text-primary border border-border rounded-sm px-3.5 py-2.5 font-body focus:border-tertiary focus:ring-2 focus:ring-tertiary/30 outline-none transition-all"
            placeholder="Masukkan password"
          >
        </div>

        <button
          type="submit"
          :disabled="isLoading"
          class="w-full bg-tertiary text-on-tertiary font-label text-label-md rounded-sm px-5 py-3 hover:brightness-90 transition-all disabled:opacity-50 flex justify-center items-center"
        >
          <span v-if="isLoading" class="material-icons-outlined animate-spin mr-2">refresh</span>
          {{ isLoading ? 'Memproses...' : 'Masuk' }}
        </button>
      </form>
    </div>
  </div>
</template>

<script setup>
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const router = useRouter()
const authStore = useAuthStore()

const form = reactive({ username: '', password: '' })
const isLoading = ref(false)
const errorMessage = ref('')

const handleLogin = async () => {
  isLoading.value = true
  errorMessage.value = ''

  try {
    await authStore.login(form.username, form.password)
    router.push(authStore.isSupir ? '/driver' : '/')
  } catch (error) {
    errorMessage.value = typeof error === 'string' ? error : 'Username atau password salah.'
  } finally {
    isLoading.value = false
  }
}
</script>

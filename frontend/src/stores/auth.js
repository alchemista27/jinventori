import { defineStore } from 'pinia'

export const useAuthStore = defineStore('auth', {
  state: () => ({
    user: JSON.parse(localStorage.getItem('user')) || null,
    token: localStorage.getItem('token') || null,
  }),
  getters: {
    isAuthenticated: (state) => !!state.token,
    isAdmin: (state) => state.user?.role === 'admin',
    isGudang: (state) => state.user?.role === 'gudang',
    isSupir: (state) => state.user?.role === 'supir',
    canManageInventory: (state) => ['admin', 'gudang'].includes(state.user?.role),
  },
  actions: {
    setAuth(user, token) {
      this.user = user
      this.token = token
      localStorage.setItem('user', JSON.stringify(user))
      localStorage.setItem('token', token)
    },
    logout() {
      this.user = null
      this.token = null
      localStorage.removeItem('user')
      localStorage.removeItem('token')
    },
    async login(username, password) {
      const api = (await import('../services/api')).default
      try {
        const response = await api.post('/auth/login', { username, password })
        this.setAuth(response.data.user, response.data.token)
        return response.data.user
      } catch (error) {
        throw error.response?.data?.messages?.error || error.response?.data?.error || 'Login gagal'
      }
    },
    async fetchProfile() {
      if (!this.token) return
      const api = (await import('../services/api')).default
      try {
        const response = await api.get('/auth/me')
        this.user = response.data.user
        localStorage.setItem('user', JSON.stringify(this.user))
      } catch (error) {
        this.logout()
      }
    },
  },
})

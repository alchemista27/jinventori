import { defineStore } from 'pinia'
import api from '../services/api'

export const useDriverStore = defineStore('driver', {
  state: () => ({
    drivers: [],
    isLoading: false,
  }),
  actions: {
    async fetchDrivers(params = {}) {
      this.isLoading = true
      try {
        const res = await api.get('/drivers', { params })
        this.drivers = res.data
      } catch (error) {
        console.error('Failed to fetch drivers:', error)
      } finally {
        this.isLoading = false
      }
    },
  },
})

import { defineStore } from 'pinia'
import api from '../services/api'

export const useDeliveryStore = defineStore('delivery', {
  state: () => ({
    deliveries: [],
    isLoading: false,
  }),
  actions: {
    async fetchDeliveries(params = {}) {
      this.isLoading = true
      try {
        const res = await api.get('/deliveries', { params })
        this.deliveries = res.data
      } catch (error) {
        console.error('Failed to fetch deliveries:', error)
        throw error
      } finally {
        this.isLoading = false
      }
    },
    async fetchDetail(id) {
      const res = await api.get(`/deliveries/${id}`)
      return res.data
    },
    async fetchProofBlobUrl(id) {
      const res = await api.get(`/deliveries/${id}/proof`, { responseType: 'blob' })
      return URL.createObjectURL(res.data)
    },
  },
})

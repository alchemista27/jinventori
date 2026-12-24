import { defineStore } from 'pinia'
import api from '../services/api'

export const useCustomerStore = defineStore('customer', {
  state: () => ({
    customers: [],
    isLoading: false,
  }),
  actions: {
    async fetchCustomers(params = {}) {
      this.isLoading = true
      try {
        const res = await api.get('/customers', { params })
        this.customers = res.data
      } catch (error) {
        console.error('Failed to fetch customers:', error)
      } finally {
        this.isLoading = false
      }
    },
  },
})

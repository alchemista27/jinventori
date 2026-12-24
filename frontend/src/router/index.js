import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/login',
      name: 'login',
      component: () => import('../views/LoginView.vue'),
    },
    {
      path: '/',
      name: 'dashboard',
      component: () => import('../views/DashboardView.vue'),
      meta: { requiresAuth: true, roles: ['admin', 'gudang'], title: 'Dashboard' },
    },
    {
      path: '/deliveries',
      name: 'deliveries',
      component: () => import('../views/DeliveriesView.vue'),
      meta: { requiresAuth: true, roles: ['admin', 'gudang'], title: 'Pengiriman' },
    },
    {
      path: '/driver',
      name: 'driver-tasks',
      component: () => import('../views/DriverTasksView.vue'),
      meta: { requiresAuth: true, roles: ['supir'], title: 'Tugas Pengiriman' },
    },
    {
      path: '/driver/deliveries/:id',
      name: 'driver-delivery-detail',
      component: () => import('../views/DriverDeliveryDetailView.vue'),
      meta: { requiresAuth: true, roles: ['supir'], title: 'Detail Pengiriman' },
    },
    {
      path: '/products',
      name: 'products',
      component: () => import('../views/ProductsView.vue'),
      meta: { requiresAuth: true, roles: ['admin', 'gudang'], title: 'Master Barang' },
    },
    {
      path: '/categories',
      name: 'categories',
      component: () => import('../views/CategoriesView.vue'),
      meta: { requiresAuth: true, roles: ['admin', 'gudang'], title: 'Kategori Barang' },
    },
    {
      path: '/inventory',
      name: 'inventory',
      component: () => import('../views/InventoryView.vue'),
      meta: { requiresAuth: true, roles: ['admin', 'gudang'], title: 'Stok & Log Inventori' },
    },
    {
      path: '/customers',
      name: 'customers',
      component: () => import('../views/CustomersView.vue'),
      meta: { requiresAuth: true, roles: ['admin', 'gudang'], title: 'Data Konsumen' },
    },
    {
      path: '/drivers',
      name: 'drivers',
      component: () => import('../views/DriversView.vue'),
      meta: { requiresAuth: true, roles: ['admin', 'gudang'], title: 'Data Supir' },
    },
    {
      path: '/users',
      name: 'users',
      component: () => import('../views/UsersView.vue'),
      meta: { requiresAuth: true, roles: ['admin'], title: 'Manajemen Pengguna' },
    },
    {
      path: '/:pathMatch(.*)*',
      redirect: () => {
        const authStore = useAuthStore()
        if (!authStore.isAuthenticated) return '/login'
        return authStore.isSupir ? '/driver' : '/'
      },
    },
  ],
})

router.beforeEach((to, from, next) => {
  const authStore = useAuthStore()

  if (to.meta.requiresAuth && !authStore.isAuthenticated) {
    next({ name: 'login' })
  } else if (to.name === 'login' && authStore.isAuthenticated) {
    next({ name: authStore.isSupir ? 'driver-tasks' : 'dashboard' })
  } else if (to.meta.roles && !to.meta.roles.includes(authStore.user?.role)) {
    next({ name: authStore.isSupir ? 'driver-tasks' : 'dashboard' })
  } else {
    next()
  }
})

export default router

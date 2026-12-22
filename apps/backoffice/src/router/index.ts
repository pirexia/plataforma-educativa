/** `REQ-BO-007`, `interfaz.md §2.4`: las guardas de sesión, MFA y capacidad llegan con las pantallas (tramo 2). */
import { createRouter, createWebHistory } from 'vue-router'

import HomeView from '@/views/HomeView.vue'

export default createRouter({
  history: createWebHistory(),
  routes: [{ path: '/', name: 'home', component: HomeView }],
})

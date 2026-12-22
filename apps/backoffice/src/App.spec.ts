// REQ-BO-007 (1.6f-a): la raíz monta el router y el título traducido.
import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import App from './App.vue'
import { i18n } from './i18n'
import router from './router'

describe('App', () => {
  it('pinta el título en el idioma activo', async () => {
    i18n.global.locale.value = 'de'
    await router.push('/')
    const wrapper = mount(App, { global: { plugins: [router, i18n] } })
    await flushPromises()

    expect(wrapper.get('h1').text()).toBe('Plattformverwaltung')
  })
})

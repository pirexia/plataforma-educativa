// REQ-BO-007 (1.6f-a): la raíz aplica el idioma del administrador (`GET /me`) y titula el documento.
import { describe, expect, it } from 'vitest'

import { emptyPage, fakeApi, meBody, mountApp, resetApp } from './testing/harness'

resetApp()

describe('App', () => {
  it('pinta el marco en el idioma de la cuenta', async () => {
    fakeApi({
      'GET /me': [200, meBody({ locale: 'de' })],
      'GET /tenants': [200, emptyPage],
      'GET /modules': [200, { data: [] }],
    })
    const { body } = await mountApp('/')

    expect(body.get('h1').text()).toBe('Schulen')
    expect(document.documentElement.lang).toBe('de')
    expect(document.title).toBe('Schulen · Plattformverwaltung')
  })
})

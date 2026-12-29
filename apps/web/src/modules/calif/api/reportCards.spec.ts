import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { apiFetch } from '@/api/client'
import { i18n } from '@/i18n'
import { validateReportCard, validateReportCards } from './reportCards'

vi.mock('@/api/client', () => ({ apiFetch: vi.fn() }))

// REQ-CALIF-002 (1.17-b1, ADR-082 §4.5, #1175): las validaciones envían el idioma mostrado.
describe('REQ-CALIF-002 validación de boletines', () => {
  const shown = i18n.global.locale.value

  beforeEach(() => vi.mocked(apiFetch).mockReset())
  afterEach(() => {
    i18n.global.locale.value = shown
  })

  it.each(['es', 'en', 'de', 'fr'] as const)('envía Accept-Language %s', async (locale) => {
    i18n.global.locale.value = locale

    await validateReportCard('01A')
    await validateReportCards('01E', ['01A'])

    expect(vi.mocked(apiFetch).mock.calls.map(([, init]) => init?.headers)).toEqual([
      { 'Accept-Language': locale },
      { 'Accept-Language': locale },
    ])
  })
})

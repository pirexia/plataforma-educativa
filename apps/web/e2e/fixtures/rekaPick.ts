import type { Page } from '@playwright/test'

/**
 * Elige una opción de un desplegable de Reka. Con la lista larga (grupos acumulados), Reka convierte el desplazamiento en más
 * altura del desplegable y las opciones se mueven bajo el puntero; el salto de `scrollIntoView` de Playwright no llega a
 * asentarse. Se desplaza a pasos, como un dedo, hasta que la opción queda dentro.
 */
export async function pick(page: Page, name: string, action: 'click' | 'tap'): Promise<void> {
  const option = page.getByRole('option', { name, exact: true })

  await option.evaluate(async (el) => {
    const view = el.closest('[data-reka-select-viewport]') as HTMLElement
    const frame = () => new Promise((done) => requestAnimationFrame(done))
    let still = 0

    for (let step = 0; step < 500 && still < 5; step++) {
      const item = el.getBoundingClientRect()
      const box = view.getBoundingClientRect()
      const delta =
        item.bottom > box.bottom ? item.bottom - box.bottom : Math.min(0, item.top - box.top)

      still = Math.abs(delta) < 1 ? still + 1 : 0
      if (still === 0) view.scrollTop += Math.sign(delta) * Math.min(Math.abs(delta), 80)
      await frame()
    }
  })
  await option[action]()
}

export async function choose(page: Page, combobox: string, option: string): Promise<void> {
  await page.getByRole('combobox', { name: combobox, exact: true }).click()
  await pick(page, option, 'click')
}

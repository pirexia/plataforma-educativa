import AxeBuilder from '@axe-core/playwright'
import { expect, type Page } from '@playwright/test'

/** Envoltorio propio de `@axe-core/playwright` (`RNF-MANT-007`): ningún incumplimiento WCAG 2.2 A/AA en la pantalla pintada. */
export async function expectNoWcagViolations(page: Page, context: string): Promise<void> {
  const result = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
    .analyze()
  const violations = result.violations.map((v) => ({
    id: v.id,
    nodes: v.nodes.map((n) => n.target.join(' ')),
  }))

  expect(violations, `WCAG 2.2 AA en ${context}`).toEqual([])
}

/** #677: cualquier infracción de CSP durante la pasada la hace fallar, con la directiva y la página. */
export default async function (): Promise<void> {
  const response = await fetch('http://127.0.0.1:5173/__csp-reports')
  const reports = (await response.json()) as Record<string, string>[]
  const summary = [
    ...new Set(
      reports.map(
        (r) => `${r['violated-directive']} · ${r['blocked-uri']} · ${r['document-uri']}`,
      ),
    ),
  ]

  if (summary.length > 0) {
    throw new Error(`Infracciones de la CSP (#677):\n${summary.join('\n')}`)
  }
}

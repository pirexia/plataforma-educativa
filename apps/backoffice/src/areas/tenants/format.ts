export function formatDateTime(value: string | null, locale: string): string | null {
  return value === null
    ? null
    : new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' }).format(
        new Date(value),
      )
}

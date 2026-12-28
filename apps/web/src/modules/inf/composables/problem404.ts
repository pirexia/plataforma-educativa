/** `funcional.md §13.6.2` punto 3: el `404` se explica con un texto que no distingue sus causas. */
import { ApiError } from '@/api/client'
import { actionErrorText } from './problem'

type Translate = (key: string, params?: Record<string, unknown>) => string

export function readErrorText(err: unknown, t: Translate, notFoundKey: string): string {
  return err instanceof ApiError && err.status === 404 ? t(notFoundKey) : actionErrorText(err, t)
}

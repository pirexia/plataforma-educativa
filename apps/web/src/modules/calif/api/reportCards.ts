/**
 * `REQ-CALIF/api.md §4` y `boletines-1.17-b.md §6` (`1.17-b1`, `REQ-CALIF-002`): emisiones, boletines, descarga,
 * validación y ajustes. La URL de descarga es firmada y de caducidad corta: nunca se guarda ni se muestra.
 */
import { apiFetch } from '@/api/client'
import { i18n } from '@/i18n'
import type {
  Paginated,
  PublicId,
  ReportCard,
  ReportCardDownload,
  ReportCardRun,
  ReportCardSettings,
  ReportCardValidationBatch,
} from '../types'
import { query } from './query'

/** Versión vigente del texto de la acción de validar (§6); el texto vive en `locales`. */
export const REPORT_CARD_STATEMENT_VERSION = '1'

/**
 * `ADR-082 §4.5`: la evidencia registra el idioma **mostrado**. El texto de la acción sale en el de la interfaz, así que
 * las dos llamadas de validación lo envían (#1175).
 */
function shownLanguage(): Record<string, string> {
  return { 'Accept-Language': i18n.global.locale.value }
}

/** P7: máximo por lote. */
export const REPORT_CARD_MAX_BATCH = 100

export interface ListReportCardsParams {
  academic_year?: PublicId
  group_evaluation?: PublicId[]
  page?: number
  per_page?: number
  sort?: string
}

export function listReportCards(
  params: ListReportCardsParams = {},
): Promise<Paginated<ReportCard>> {
  return apiFetch<Paginated<ReportCard>>(`/report-cards${query(params)}`)
}

export function listReportCardRuns(
  params: ListReportCardsParams = {},
): Promise<Paginated<ReportCardRun>> {
  return apiFetch<Paginated<ReportCardRun>>(`/report-card-runs${query(params)}`)
}

export function createReportCardRun(groupEvaluation: PublicId): Promise<{ data: ReportCardRun[] }> {
  return apiFetch<{ data: ReportCardRun[] }>('/report-card-runs', {
    method: 'POST',
    body: JSON.stringify({ group_evaluation: groupEvaluation }),
  })
}

export function getReportCardDownload(id: PublicId): Promise<ReportCardDownload> {
  return apiFetch<ReportCardDownload>(`/report-cards/${encodeURIComponent(id)}/download`)
}

export function validateReportCard(id: PublicId): Promise<unknown> {
  return apiFetch(`/report-cards/${encodeURIComponent(id)}/validation`, {
    method: 'POST',
    headers: shownLanguage(),
    body: JSON.stringify({ statement_version: REPORT_CARD_STATEMENT_VERSION }),
  })
}

export function validateReportCards(
  groupEvaluation: PublicId,
  reportCards: PublicId[],
): Promise<ReportCardValidationBatch> {
  return apiFetch<ReportCardValidationBatch>(
    `/group-evaluations/${encodeURIComponent(groupEvaluation)}/report-card-validations`,
    {
      method: 'POST',
      headers: shownLanguage(),
      body: JSON.stringify({
        statement_version: REPORT_CARD_STATEMENT_VERSION,
        report_cards: reportCards,
      }),
    },
  )
}

export function getReportCardSettings(): Promise<ReportCardSettings> {
  return apiFetch<ReportCardSettings>('/report-card-settings')
}

export interface ReportCardSettingsUpdate {
  footer_translations?: Record<string, string | null>
  tutor_validation_required?: boolean
}

export function updateReportCardSettings(
  payload: ReportCardSettingsUpdate,
): Promise<ReportCardSettings> {
  return apiFetch<ReportCardSettings>('/report-card-settings', {
    method: 'PATCH',
    body: JSON.stringify(payload),
  })
}

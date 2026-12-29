/**
 * `interfaz-1.16-d.md §5`: cerrar, reabrir y publicar una evaluación de grupo. Las usan el listado y (desde `1.16-d2`) la
 * cabecera de la rejilla. `confirm_missing` **nunca** viaja en el primer intento de cierre (`CA-CALIF-086`); un
 * `409 already_closed`/`not_closed` (otra persona se adelantó) muestra el mensaje y recarga esa evaluación.
 */
import { ref } from 'vue'
import { useConfirm } from '@/components/useConfirm'
import { useT } from '@/i18n'
import {
  closeGroupEvaluation,
  getGroupEvaluation,
  publishGroupEvaluation,
  reopenGroupEvaluation,
} from '../api'
import type { GroupEvaluation } from '../types'
import { actionErrorText, conflictCode, missingCompetencies, missingGrades } from './problem'

export function useEvaluationActions(onUpdated: (evaluation: GroupEvaluation) => void) {
  const t = useT()
  const confirmation = useConfirm()
  const busy = ref(false)
  const message = ref('')
  const error = ref('')
  /** `boletines-1.17-b.md §7`: evaluación cuya publicación frenan boletines sin validar. */
  const notValidated = ref<GroupEvaluation | null>(null)

  function describe(evaluation: GroupEvaluation): { name: string; group: string } {
    return { name: evaluation.evaluation_period_name, group: evaluation.group_name ?? '' }
  }

  async function fail(err: unknown, evaluation: GroupEvaluation): Promise<void> {
    error.value = actionErrorText(err, t)

    const code = conflictCode(err)

    if (code === 'calif.conflict.report_cards_not_validated') notValidated.value = evaluation

    if (code === 'calif.conflict.already_closed' || code === 'calif.conflict.not_closed') {
      try {
        onUpdated(await getGroupEvaluation(evaluation.public_id))
      } catch {
        /* se conserva el mensaje del conflicto */
      }
    }
  }

  async function run(
    evaluation: GroupEvaluation,
    action: () => Promise<GroupEvaluation>,
    success: string,
  ): Promise<boolean> {
    busy.value = true

    try {
      onUpdated(await action())
      message.value = t(success)

      return true
    } catch (err) {
      await fail(err, evaluation)

      return false
    } finally {
      busy.value = false
    }
  }

  /** Un solo diálogo aunque falten notas y valoraciones (`interfaz-competencias-1.16.md §5`). */
  function pendingText(err: unknown, code: string): string {
    const competencies = missingCompetencies(err)

    if (code === 'calif.conflict.missing_competencies') {
      return t('calif.evaluations.missing.competencies', { count: competencies ?? 0 })
    }

    const count = missingGrades(err) ?? 0

    return competencies === null
      ? t('calif.evaluations.missing.description', { count })
      : t('calif.evaluations.missing.both', { count, competencies })
  }

  function start(): void {
    message.value = ''
    error.value = ''
    notValidated.value = null
  }

  /** `true` solo si la evaluación ha quedado cerrada por esta acción. */
  async function close(evaluation: GroupEvaluation): Promise<boolean> {
    start()

    const confirmed = await confirmation.ask({
      title: t('calif.evaluations.close.title', describe(evaluation)),
      description: t('calif.evaluations.close.description'),
      confirmLabel: t('calif.evaluations.close.confirm', describe(evaluation)),
    })

    if (!confirmed) return false

    busy.value = true

    let pending: string | null = null

    try {
      onUpdated(await closeGroupEvaluation(evaluation.public_id))
      message.value = t('calif.evaluations.flash.closed')

      return true
    } catch (err) {
      const code = conflictCode(err)

      if (
        code === 'calif.conflict.missing_grades' ||
        code === 'calif.conflict.missing_competencies'
      ) {
        pending = pendingText(err, code)
      } else {
        await fail(err, evaluation)
      }
    } finally {
      busy.value = false
    }

    if (pending === null) return false

    const anyway = await confirmation.ask({
      title: t('calif.evaluations.missing.title', describe(evaluation)),
      description: pending,
      confirmLabel: t('calif.evaluations.missing.confirm', describe(evaluation)),
      destructive: true,
    })

    if (!anyway) return false

    return run(
      evaluation,
      () => closeGroupEvaluation(evaluation.public_id, true),
      'calif.evaluations.flash.closed',
    )
  }

  async function publish(evaluation: GroupEvaluation): Promise<void> {
    start()

    const confirmed = await confirmation.ask({
      title: t('calif.evaluations.publish.title', describe(evaluation)),
      description: t('calif.evaluations.publish.description'),
      confirmLabel: t('calif.evaluations.publish.confirm', describe(evaluation)),
    })

    if (confirmed) {
      await run(
        evaluation,
        () => publishGroupEvaluation(evaluation.public_id),
        'calif.evaluations.flash.published',
      )
    }
  }

  /** El motivo lo pide el diálogo de reapertura; `false` = dejarlo abierto con el error. */
  async function reopen(evaluation: GroupEvaluation, reason: string): Promise<boolean> {
    start()

    return run(
      evaluation,
      () => reopenGroupEvaluation(evaluation.public_id, reason),
      'calif.evaluations.flash.reopened',
    )
  }

  return { confirmation, busy, message, error, notValidated, start, close, publish, reopen }
}

#!/usr/bin/env bash
# Exige que la skill del procedimiento esté cargada antes de abrir un PR, mezclarlo o lanzar el E2E real.
#
# Eventos (cableados en .claude/settings.json):
#   PostToolUse(Skill) y UserPromptSubmit: anotan la skill cargada en esta sesión.
#   PreToolUse(Bash): bloquea (exit 2) si falta la skill del comando.
#   SessionStart(clear|compact): olvida lo anotado, porque el contexto se ha vaciado o resumido.
#
# Solo actúa en la sesión orquestadora: un subagente lleva sus skills precargadas en su definición.
# NO se ejecuta en los hilos en la nube de un proyecto de claude.ai, que no cargan los hooks del
# repositorio; allí rige CLAUDE.md §2 («Carga de skills»). Si falta jq o el identificador de sesión,
# deja pasar: es una guardia de proceso, no de seguridad.
set -u

command -v jq >/dev/null 2>&1 || exit 0
input="$(cat)"
field() { printf '%s' "$input" | jq -r "$1 // empty" 2>/dev/null; }

session="$(field '.session_id')"
[[ "$session" =~ ^[A-Za-z0-9_-]+$ ]] || exit 0
state="${SKILLS_STATE_DIR:-${TMPDIR:-/tmp}/claude-skills-cargadas}/$session"

mark() { mkdir -p "$state" && : >"$state/${1##*:}"; }

case "$(field '.hook_event_name')" in
  SessionStart)
    [[ "$(field '.source')" =~ ^(clear|compact)$ ]] && rm -rf "$state"
    exit 0 ;;
  UserPromptSubmit)
    [[ "$(field '.prompt')" =~ ^/([a-z0-9-]+)([[:space:]]|$) ]] && mark "${BASH_REMATCH[1]}"
    exit 0 ;;
  PostToolUse)
    skill="$(field '.tool_input.skill')"
    [[ "$(field '.tool_name')" == "Skill" && "$skill" =~ ^[A-Za-z0-9_:-]+$ && -z "$(field '.agent_id')" ]] && mark "$skill"
    exit 0 ;;
  PreToolUse) ;;
  *) exit 0 ;;
esac

[ -z "$(field '.agent_id')" ] || exit 0
tool="$(field '.tool_name')"
command="$(field '.tool_input.command')"
# Une las continuaciones de línea (barra invertida + salto de línea).
bs=$'\\\n'
command="${command//"$bs"/ }"

# Solo cuenta el comando en posición de orden (inicio de línea o tras ; && || | $( ), no citado como texto.
# Admite delante if/then/do/!, env, timeout N y asignaciones VAR=valor.
start='(^|[;&|(])[[:space:]]*((if|then|do|else|while|!|time|env|timeout [0-9]+[smh]?|[A-Za-z_][A-Za-z0-9_]*=[^[:space:]]*)[[:space:]]+)*'
has() { printf '%s\n' "$command" | grep -qE -- "$start$1"; }

require() {
  [ -e "$state/$1" ] && return 0
  echo "BLOQUEADO por .claude/hooks/require-skills.sh: antes de $2 carga la skill '$1' con la herramienta Skill y repite el comando." >&2
  exit 2
}

gh='gh( (-R|--repo) [^ ]+)?'
if [ "$tool" = "mcp__github__create_pull_request" ]; then
  require pr-check "abrir un PR"
elif [ "$tool" = "mcp__github__merge_pull_request" ]; then
  require espera-ci "mezclar un PR"
fi
[ "$tool" = "Bash" ] || exit 0

# `--help` no hace nada; `--merge` es la mezcla manual de reconciliación, fuera de espera-ci (RUNBOOK §3c.2).
if { has "$gh pr create" && ! has "$gh pr create [^;&|]*--help"; } ||
  has 'gh api [^;&|]*repos/[^ ]+/[^ ]+/pulls([[:space:]]+[^;&|]*)?[[:space:]](-f|-F|--field|--raw-field|--input)' ||
  has 'gh api [^;&|]*(-X|--method)[ =]?POST [^;&|]*repos/[^ ]+/[^ ]+/pulls([[:space:]]|$)'; then
  require pr-check "abrir un PR"
fi
if { has "$gh pr merge" && ! has "$gh pr merge [^;&|]*--(merge|help)([[:space:]]|$)"; } ||
  { has 'gh api [^;&|]*pulls/[^ /]+/merge' && has 'gh api [^;&|]*(-X|--method)[ =]?PUT' && ! has 'gh api [^;&|]*merge_method=merge'; }; then
  require espera-ci "mezclar un PR"
fi
if has 'npm (--prefix [^ ]+ )?run test:e2e:real' || has '((bash|sh) )?[^ ;&|=]*e2e-real[^ ;&|]*\.sh'; then
  require espera-e2e "lanzar el E2E real"
fi
exit 0

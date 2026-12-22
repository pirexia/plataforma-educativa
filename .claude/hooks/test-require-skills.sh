#!/usr/bin/env bash
# Pruebas de require-skills.sh. Uso: .claude/hooks/test-require-skills.sh
set -u
hook="$(dirname "$0")/require-skills.sh"
SKILLS_STATE_DIR="$(mktemp -d)"; export SKILLS_STATE_DIR
trap 'rm -rf "$SKILLS_STATE_DIR"' EXIT
ok=0; fail=0

run() { printf '%s' "$1" | "$hook" >/dev/null 2>&1; echo $?; }
check() { # descripción, esperado, json
  local got; got="$(run "$3")"
  if [ "$got" = "$2" ]; then ok=$((ok + 1)); else fail=$((fail + 1)); echo "FALLA: $1 (esperado $2, obtenido $got)"; fi
}
bash_in() { jq -nc --arg c "$1" --arg s "${2:-s1}" --arg a "${3:-}" \
  '{hook_event_name:"PreToolUse",session_id:$s,tool_name:"Bash",tool_input:{command:$c}} + (if $a=="" then {} else {agent_id:$a} end)'; }
skill_in() { jq -nc --arg k "$1" --arg s "${2:-s1}" --arg a "${3:-}" \
  '{hook_event_name:"PostToolUse",session_id:$s,tool_name:"Skill",tool_input:{skill:$k}} + (if $a=="" then {} else {agent_id:$a} end)'; }
start_in() { jq -nc --arg o "$1" '{hook_event_name:"SessionStart",session_id:"s1",source:$o}'; }

create='gh pr create --base develop'
rest='gh api repos/o/r/pulls -f title=x -f head=y'
rest_post='gh api -X POST repos/o/r/pulls --input body.json'
merge='gh api -X PUT repos/o/r/pulls/12/merge -f merge_method=squash'
e2e='cd apps/web && npm run test:e2e:real:prl'

check "crear PR sin pr-check" 2 "$(bash_in "$create")"
check "crear PR por REST sin pr-check" 2 "$(bash_in "$rest")"
check "crear PR con POST sin pr-check" 2 "$(bash_in "$rest_post")"
check "mezclar sin espera-ci" 2 "$(bash_in "$merge")"
check "gh pr merge tras && sin espera-ci" 2 "$(bash_in 'true && gh pr merge 3 --squash')"
check "E2E real sin espera-e2e" 2 "$(bash_in "$e2e")"
check "listar PR no exige nada" 0 "$(bash_in 'gh api repos/o/r/pulls?state=open')"
check "citar el comando no exige nada" 0 "$(bash_in 'grep -n "gh pr create" fichero')"
check "leer si está mezclado no exige nada" 0 "$(bash_in 'gh api repos/o/r/pulls/12/merge')"
check "un subagente no se bloquea" 0 "$(bash_in "$create" s1 agente1)"
check "la carga de un subagente no cuenta" 0 "$(skill_in pr-check s1 agente1)"
check "... y la sesión sigue bloqueada" 2 "$(bash_in "$create")"
check "cargar pr-check" 0 "$(skill_in pr-check)"
check "con pr-check se crea" 0 "$(bash_in "$create")"
check "pr-check no vale para mezclar" 2 "$(bash_in "$merge")"
check "otra sesión sigue bloqueada" 2 "$(bash_in "$create" s2)"
check "skill con prefijo de plugin" 0 "$(skill_in x:espera-ci)"
check "con espera-ci se mezcla" 0 "$(bash_in "$merge")"
check "/espera-e2e tecleada" 0 '{"hook_event_name":"UserPromptSubmit","session_id":"s1","prompt":"/espera-e2e prl"}'
check "con /espera-e2e se lanza" 0 "$(bash_in "$e2e")"
check "resume no olvida" 0 "$(start_in resume)"
check "... sigue permitido" 0 "$(bash_in "$create")"
check "compact olvida" 0 "$(start_in compact)"
check "... vuelve a exigir" 2 "$(bash_in "$create")"
check "entrada vacía deja pasar" 0 ''

for c in 'E2E_ONLY=core npm run test:e2e:real' 'CONTAINER_RUNTIME=docker npm run test:e2e:real:alum' 'timeout 600 npm run test:e2e:real' 'bash scripts/e2e-real-api.sh'; do
  check "E2E sin skill: $c" 2 "$(bash_in "$c" s3)"
done
check "GH_TOKEN delante" 2 "$(bash_in 'GH_TOKEN=x gh pr create' s3)"
check "if gh pr merge" 2 "$(bash_in 'if gh pr merge 1 --squash; then :; fi' s3)"
check "gh -R" 2 "$(bash_in 'gh -R o/r pr merge 1 --squash' s3)"
check "continuación de línea" 2 "$(bash_in $'gh api repos/o/r/pulls \\\n  -f title=x' s3)"
check "mezcla manual --merge" 0 "$(bash_in 'gh pr merge 1 --merge' s3)"
check "gh pr merge --help" 0 "$(bash_in 'gh pr merge --help' s3)"
check "MCP crear PR" 2 '{"hook_event_name":"PreToolUse","session_id":"s3","tool_name":"mcp__github__create_pull_request","tool_input":{}}'
check "MCP mezclar PR" 2 '{"hook_event_name":"PreToolUse","session_id":"s3","tool_name":"mcp__github__merge_pull_request","tool_input":{}}'

echo "$ok pasan, $fail fallan"
[ "$fail" -eq 0 ]

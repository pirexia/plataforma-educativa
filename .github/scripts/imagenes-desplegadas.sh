#!/usr/bin/env bash
# Imágenes de terceros que se despliegan, leídas de un checkout (ADR-090, anexo §2.2; OPEN-090-16). Se leen del
# commit de `staging`, no de `develop`: lo que corre puede ir por detrás del repositorio. Desde la entrega E2 van
# por etiqueta y digest; las de un
# commit de `staging` anterior, solo por etiqueta. Garage no entra: solo existe en desarrollo y CI (ADR-076).
# Uso: imagenes-desplegadas.sh <directorio-del-checkout>   → una línea `id referencia` por imagen.
# Falla si no encuentra alguna: una imagen que desaparece del escaneo sin aviso es el peor resultado.
set -euo pipefail

raiz="${1:?uso: imagenes-desplegadas.sh <directorio>}"

emitir() { # <id> <referencia>
  if [[ ! "$2" =~ ^[a-z0-9._-]+(/[a-z0-9._-]+)+(:[A-Za-z0-9._-]+)?(@sha256:[0-9a-f]{64})?$ ]]; then
    echo "::error::No se ha podido leer la imagen de '$1' (obtenido: '$2')" >&2
    exit 1
  fi
  printf '%s %s\n' "$1" "$2"
}

de_quadlet() { sed -n 's/^Image=//p' "$raiz/infra/quadlet/$1.container" | head -n1; }

emitir postgres "$(de_quadlet postgres)"
emitir redis "$(de_quadlet redis)"
emitir mailpit "$(de_quadlet mailpit)"
emitir traefik "$(sed -n 's/^TRAEFIK_IMAGE="\([^"]*\)".*/\1/p' "$raiz/infra/install-lib.sh" | head -n1)"

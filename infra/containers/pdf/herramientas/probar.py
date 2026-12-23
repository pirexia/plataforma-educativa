#!/usr/bin/env python3
"""Prueba HTTP real del servicio `pdf` levantado (CA-PDF-003, -004, -005, -007 y -009; servicio-pdf.md §7).

Uso: CONTAINER_RUNTIME=docker python3 infra/containers/pdf/herramientas/probar.py IMAGEN
Sale con código distinto de 0 si alguna comprobación falla. No sustituye a la suite de conformidad (T2/T3).
"""

import json
import sys

from arnes import Service, asset, png, run

MARKER = 'MARCADORSECRETO7431'
FAILURES = []


def check(name, condition, detail=''):
    print(f'{"ok   " if condition else "FALLA"} {name}{"" if condition else f"  {detail}"}')
    if not condition:
        FAILURES.append(name)


def payload(**overrides):
    base = {
        'html': '<html lang="de"><head><title>t</title></head><body><h1>Grüße ñ ç ß œ € ·</h1>'
                '<img src="logo.png" alt="Logo"></body></html>',
        'css': '@page { size: A4; margin: 15mm } body { font-family: "Noto Sans" }',
        'locale': 'de', 'profile': 'archival', 'title': 'Prueba',
        'assets': {'logo.png': asset('image/png', png(8, 8, (20, 60, 120)))},
    }
    base.update(overrides)

    return base


def error_code(response):
    status, _, body = response
    try:
        return status, json.loads(body)['code']
    except (ValueError, KeyError, TypeError):
        return status, body[:80]


def main(image):
    with Service(image) as service:
        for profile in ('accessible', 'archival'):
            status, headers, body = service.render(payload(profile=profile))
            check(f'render {profile}: 200 y PDF', status == 200 and body.startswith(b'%PDF-')
                  and headers.get('x-pdf-pages') == '1' and headers.get('x-pdf-profile') == profile, (status, body[:80]))
        for url in ('http://example.com/x.png', 'file:///etc/passwd', 'http://127.0.0.1:8000/healthz', 'no-hay.png'):
            got = error_code(service.render(payload(html=f'<img src="{url}" alt="{MARKER}">', title=MARKER)))
            check(f'recurso no declarado ({url}): 422 resource_missing', got == (422, 'resource_missing'), got)
        eps = asset('image/png', b'%!PS-Adobe-3.0 EPSF-3.0\n%%BoundingBox: 0 0 1 1\n')
        got = error_code(service.render(payload(assets={'logo.png': eps})))
        check('EPS disfrazado de PNG: 400', got == (400, 'invalid_request'), got)
        # Solo la cabecera: el servicio debe contestar sin esperar (ni leer) el cuerpo.
        got = error_code(service.request('POST', '/render', b'{}', {'Content-Length': str(9 * 1024 * 1024)}, timeout=10))
        check('cuerpo de más de 8 MiB: 413 sin leerlo', got == (413, 'too_large'), got)
        ok = service.render(payload(html=f'<p>{MARKER}</p>', title=MARKER, assets={}))
        check('documento con marcador: 200', ok[0] == 200, ok[2][:80])
        logs = service.logs()
        check('los registros llevan el código', '"code": "resource_missing"' in logs, logs[-400:])
        check('el marcador no aparece en los registros', MARKER not in logs)
        check('sin Ghostscript', service.exec('sh', '-c', 'command -v gs').returncode != 0)
        uid = service.exec('id', '-u').stdout.strip()
        check('usuario sin privilegios', uid == '10001', uid)
        check('raíz de solo lectura', service.exec('touch', '/app/x').returncode != 0)

    # CA-PDF-007: con un tope corto, un documento largo muere y el siguiente se sigue atendiendo.
    slow = '<table>' + ''.join(f'<tr><td>Fila {i}</td><td>texto de relleno {i}</td></tr>' for i in range(20000)) + '</table>'
    with Service(image, command=('gunicorn', '--config', 'gunicorn.conf.py', '--timeout', '2', 'app:app')) as service:
        try:
            status = service.render(payload(html=slow, assets={}))[0]
        except OSError as error:
            status = type(error).__name__
        except Exception as error:  # http.client: conexión cerrada sin respuesta
            status = type(error).__name__
        check('render que supera el tope: falla', status != 200, status)
        check('el tiempo máximo mató al proceso', 'WORKER TIMEOUT' in service.logs())
        status = service.render(payload(assets={'logo.png': asset('image/png', png(8, 8, (0, 0, 0)))}))[0]
        check('el siguiente documento se genera', status == 200, status)

    inspect = run('image', 'inspect', '--format', '{{.Config.User}}', image).stdout.strip()
    check('la imagen declara usuario numérico', inspect == '10001:10001', inspect)

    print(f'{len(FAILURES)} comprobaciones fallidas' if FAILURES else 'Servicio correcto.')

    return 1 if FAILURES else 0


if __name__ == '__main__':
    if len(sys.argv) != 2:
        sys.exit(__doc__)
    sys.exit(main(sys.argv[1]))

#!/usr/bin/env python3
"""Puerta de salida de T1 (servicio-pdf.md §6; ADR-078 §5.4): 1.200 boletines sintéticos en serie contra el servicio real
con 2 CPU y 512 MB (lo que tiene staging), más un listado de 1.200 filas y la espera de avisos urgentes simulada.

Uso: CONTAINER_RUNTIME=docker python3 infra/containers/pdf/herramientas/medir.py IMAGEN [--documentos 1200]
Sale con código distinto de 0 si no se cumplen los umbrales. Datos inventados: ningún dato real (ADR-030).

Con `--plantilla FICHERO` (CA-CALIF-063, REQ-CALIF-002) no usa su boletín de imitación sino los cuerpos del boletín real
que escribe `apps/api/tests/Support/Pdf/report-card-payloads.php` (uno por idioma, en rotación).

Simulación de colas (§6): un único consumidor atiende dos colas por prioridad. Cada `--cada` segundos llega un aviso a la
cola urgente; se atiende antes que el siguiente boletín, así que su espera es lo que tarda el documento en curso.
"""

import argparse
import json
import statistics
import sys
import time
from html import escape

from arnes import RUNTIME, Service, asset, png, run

TEXTS = {
    'es-ES': ('Boletín de calificaciones', 'Alumno', 'Materia', '1.ª', '2.ª', '3.ª', 'Faltas', 'Observaciones',
              'Página', 'de', 'Trabaja con constancia, participa en clase y entrega las tareas a tiempo. ñ ç ß œ € ·'),
    'en': ('School report', 'Student', 'Subject', '1st', '2nd', '3rd', 'Absences', 'Comments',
           'Page', 'of', 'Works steadily, takes part in class and hands in assignments on time. ñ ç ß œ € ·'),
    'de': ('Zeugnis', 'Schüler', 'Fach', '1.', '2.', '3.', 'Fehlzeiten', 'Bemerkungen',
           'Seite', 'von', 'Arbeitet stetig, beteiligt sich am Unterricht und gibt Aufgaben pünktlich ab. ñ ç ß œ € ·'),
    'fr': ('Bulletin scolaire', 'Élève', 'Matière', '1er', '2e', '3e', 'Absences', 'Observations',
           'Page', 'sur', 'Travaille avec régularité, participe en classe et rend ses devoirs à temps. ñ ç ß œ € ·'),
}
SUBJECTS = ['Lengua', 'Matemáticas', 'Inglés', 'Francés', 'Deutsch', 'Historia', 'Biología', 'Física', 'Química',
            'Música', 'Plástica', 'Educación Física', 'Tecnología', 'Filosofía', 'Tutoría']
SEAL = (b'<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80" viewBox="0 0 80 80">'
        b'<circle cx="40" cy="40" r="36" fill="none" stroke="#1d3c6e" stroke-width="3"/>'
        b'<path d="M20 45 L40 20 L60 45 Z" fill="#1d3c6e"/><rect x="28" y="45" width="24" height="16" fill="#8aa0c8"/></svg>')
LOGO = png(400, 120, (29, 60, 110))


def css(page, of):
    return (
        '@page { size: A4; margin: 18mm 14mm; @bottom-right { content: "' + page + ' " counter(page) " ' + of
        + ' " counter(pages); font-size: 8pt } }'
        'body { font-family: "Noto Sans"; font-size: 9pt }'
        'header { display: flex; justify-content: space-between; align-items: center }'
        'header img.logo { width: 45mm } header img.seal { width: 18mm }'
        'table { width: 100%; border-collapse: collapse; margin-top: 4mm }'
        'thead { display: table-header-group }'
        'th, td { border: 0.3pt solid #777; padding: 1.2mm 2mm; text-align: left }'
        'th { background: #e4e9f3 } tbody tr:nth-child(even) { background: #f6f8fb }'
    )


def report_card(number, locale):
    title, student, subject, t1, t2, t3, absences, comments, page, of, remark = TEXTS[locale]
    name = f'{student} Ficticio {number:04d}'
    rows = ''.join(
        f'<tr><th scope="row">{escape(s)}</th><td>{5 + (number + i) % 6}</td><td>{5 + (number + 2 * i) % 6}</td>'
        f'<td>{5 + (number + 3 * i) % 6}</td><td>{(number + i) % 4}</td><td>{escape(remark[:45])}</td></tr>'
        for i, s in enumerate(SUBJECTS))
    html = (
        f'<!doctype html><html lang="{locale}"><head><title>{escape(title)}</title></head><body>'
        f'<header><img class="logo" src="logo.png" alt="Colegio Ficticio"><h1>{escape(title)}</h1>'
        f'<img class="seal" src="sello.svg" alt="Sello"></header>'
        f'<p>{escape(name)} · Colegio Ficticio de Prueba · 2026/2027</p>'
        f'<table><thead><tr><th scope="col">{subject}</th><th scope="col">{t1}</th><th scope="col">{t2}</th>'
        f'<th scope="col">{t3}</th><th scope="col">{absences}</th><th scope="col">{comments}</th></tr></thead>'
        f'<tbody>{rows}</tbody></table><h2>{comments}</h2>' + f'<p>{escape(remark)} {escape(remark)}</p>' * (6 + 14 * (number % 2))  # una o dos páginas
        + '</body></html>'
    )

    return {'html': html, 'css': css(page, of), 'locale': locale, 'profile': 'archival', 'title': f'{title} {number:04d}',
            'assets': {'logo.png': asset('image/png', LOGO), 'sello.svg': asset('image/svg+xml', SEAL)}}


def listing(rows):
    body = ''.join(f'<tr><td>{i:04d}</td><td>Alumno Ficticio {i:04d}</td><td>Grupo {i % 24}</td>'
                   f'<td>alumno{i:04d}@example.com</td></tr>' for i in range(rows))
    html = (f'<html lang="es-ES"><head><title>Listado</title></head><body><h1>Listado</h1><table><thead><tr>'
            f'<th scope="col">N.º</th><th scope="col">Nombre</th><th scope="col">Grupo</th><th scope="col">Correo</th>'
            f'</tr></thead><tbody>{body}</tbody></table></body></html>')

    return {'html': html, 'css': css('Página', 'de'), 'locale': 'es-ES', 'profile': 'accessible', 'title': 'Listado',
            'assets': {}}


def memory(service):
    """(pico en bytes, eventos de falta de memoria) del cgroup del contenedor, v2 o v1."""
    peak = service.read_first('/sys/fs/cgroup/memory.peak', '/sys/fs/cgroup/memory/memory.max_usage_in_bytes')
    events = service.read_first('/sys/fs/cgroup/memory.events', '/sys/fs/cgroup/memory/memory.oom_control') or ''
    kills = sum(int(line.split()[1]) for line in events.splitlines() if line.startswith('oom_kill '))

    return (int(peak) if peak else None), kills


def current(service):
    value = service.read_first('/sys/fs/cgroup/memory.current', '/sys/fs/cgroup/memory/memory.usage_in_bytes')

    return int(value) if value else None


def mib(value):
    return 'sin dato' if value is None else f'{value / 1024 / 1024:.0f} MiB'


def p95(values):
    return sorted(values)[max(0, -(-95 * len(values) // 100) - 1)] if values else 0.0


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument('imagen')
    parser.add_argument('--documentos', type=int, default=1200)
    parser.add_argument('--cada', type=float, default=10.0, help='segundos entre avisos urgentes simulados')
    parser.add_argument('--plantilla', help='JSON con cuerpos de POST /render del boletín real')
    args = parser.parse_args()
    templates = None
    if args.plantilla:
        with open(args.plantilla, encoding='utf-8') as handle:
            templates = json.load(handle)

    with Service(args.imagen, extra=('--cpus', '2')) as service:
        time.sleep(2)
        idle = current(service)
        times, urgent_waits, failures, pages, size = [], [], [], {}, 0
        start = time.monotonic()
        next_urgent = start + args.cada
        for number in range(1, args.documentos + 1):
            while next_urgent <= time.monotonic():
                urgent_waits.append(time.monotonic() - next_urgent)
                next_urgent += args.cada
            if templates:
                document = templates[number % len(templates)]
            else:
                document = report_card(number, list(TEXTS)[number % len(TEXTS)])
            began = time.monotonic()
            try:
                status, headers, body = service.render(document)
            except Exception as error:
                status, headers, body = type(error).__name__, {}, b''
            times.append(time.monotonic() - began)
            if status != 200 or not body.startswith(b'%PDF-'):
                failures.append((number, status, body[:80]))
            else:
                pages[headers['x-pdf-pages']] = pages.get(headers['x-pdf-pages'], 0) + 1
                size += len(body)
            if number % 100 == 0:
                print(f'  {number}/{args.documentos} en {time.monotonic() - start:.0f} s', flush=True)
        total = time.monotonic() - start
        peak, kills = memory(service)

        began = time.monotonic()
        try:
            listing_status = service.render(listing(1200))[0]
        except Exception as error:
            listing_status = type(error).__name__
        listing_time = time.monotonic() - began
        final_peak, final_kills = memory(service)

    info = run('version', '--format', '{{.Server.Version}}', check=False).stdout.strip()
    print(f'\nRuntime: {RUNTIME} {info} · límites: 2 CPU, 512 MiB sin intercambio · imagen: {args.imagen}')
    print(f'Boletines: {args.documentos} en serie, perfil archival, 4 idiomas; páginas por documento: {pages}; '
          f'{size / max(1, args.documentos) / 1024:.0f} KiB de media')
    print(f'Total: {total:.0f} s ({total / 60:.1f} min) · mediana {statistics.median(times):.3f} s · '
          f'p95 {p95(times):.3f} s · máximo {max(times):.3f} s · fallos: {len(failures)} {failures[:3]}')
    print(f'Memoria: en reposo {mib(idle)} · pico del lote {mib(peak)} · muertes por memoria {kills}')
    print(f'Listado de 1.200 filas: {listing_status} en {listing_time:.1f} s · pico acumulado {mib(final_peak)} · '
          f'muertes por memoria {final_kills}')
    print(f'Aviso urgente simulado (cada {args.cada:g} s): {len(urgent_waits)} avisos · '
          f'espera p95 {p95(urgent_waits):.3f} s · máxima {max(urgent_waits, default=0):.3f} s')

    ok = (not failures and total <= 30 * 60 and max(times) <= 60 and peak is not None and peak <= 512 * 1024 * 1024
          and final_kills == 0 and args.documentos >= 1200)
    print('UMBRALES DE §6: ' + ('CUMPLIDOS' if ok else 'NO CUMPLIDOS (o muestra menor de 1.200)'))

    return 0 if ok else 1


if __name__ == '__main__':
    sys.exit(main())

"""Utilidades comunes de probar.py y medir.py: levantan el servicio `pdf` real con su endurecimiento y le hablan por HTTP.

El runtime se elige con CONTAINER_RUNTIME (`podman` por defecto o `docker`, ADR-080 §5.3). Solo biblioteca estándar.
"""

import base64
import http.client
import json
import os
import struct
import subprocess
import time
import uuid
import zlib

RUNTIME = os.environ.get('CONTAINER_RUNTIME') or os.environ.get('CONTAINER_CLI') or 'podman'
if RUNTIME not in ('podman', 'docker'):
    raise SystemExit(f'CONTAINER_RUNTIME no válido: {RUNTIME} (admitidos: podman, docker)')


def run(*args, check=True):
    done = subprocess.run([RUNTIME, *args], capture_output=True, text=True)
    if check and done.returncode != 0:
        raise SystemExit(f'{RUNTIME} {" ".join(args[:3])}… falló ({done.returncode}): {done.stderr.strip()}')

    return done


class Service:
    """Contenedor del servicio con los mismos límites que en producción, con el puerto publicado solo en 127.0.0.1."""

    def __init__(self, image, extra=(), command=()):
        self.image, self.extra, self.command = image, tuple(extra), tuple(command)
        self.name = f'pdf-prueba-{uuid.uuid4().hex[:8]}'

    def __enter__(self):
        run('run', '-d', '--name', self.name, '--read-only', '--tmpfs', '/tmp:size=64m', '--cap-drop', 'ALL',
            '--security-opt', 'no-new-privileges', '--memory', '512m', '--memory-swap', '512m', *self.extra,
            '-p', '127.0.0.1::8000', self.image, *self.command)
        self.port = int(run('port', self.name, '8000/tcp').stdout.strip().splitlines()[0].rsplit(':', 1)[1])
        for _ in range(100):
            try:
                if self.request('GET', '/healthz', timeout=2)[0] == 200:
                    return self
            except OSError:
                pass
            except http.client.HTTPException:
                pass
            time.sleep(0.2)
        logs = self.logs()
        self.__exit__(None, None, None)
        raise SystemExit(f'El servicio no llegó a estar sano:\n{logs}')

    def __exit__(self, *exc):
        run('rm', '-f', self.name, check=False)

    def request(self, method, path, body=None, headers=None, timeout=90):
        connection = http.client.HTTPConnection('127.0.0.1', self.port, timeout=timeout)
        try:
            connection.request(method, path, body=body, headers=headers or {})
            response = connection.getresponse()

            return response.status, {k.lower(): v for k, v in response.getheaders()}, response.read()
        finally:
            connection.close()

    def render(self, payload, timeout=90):
        return self.request('POST', '/render', json.dumps(payload).encode(),
                            {'Content-Type': 'application/json'}, timeout)

    def logs(self):
        done = run('logs', self.name, check=False)

        return done.stdout + done.stderr

    def exec(self, *command):
        return run('exec', self.name, *command, check=False)

    def read_first(self, *paths):
        for path in paths:
            done = self.exec('cat', path)
            if done.returncode == 0:
                return done.stdout

        return None


def asset(content_type, content):
    return {'type': content_type, 'content': base64.b64encode(content).decode()}


def png(width, height, rgb):
    """PNG liso sin dependencias (logotipo sintético)."""
    def chunk(kind, data):
        return struct.pack('>I', len(data)) + kind + data + struct.pack('>I', zlib.crc32(kind + data))

    row = b'\x00' + bytes(rgb) * width

    return (b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', width, height, 8, 2, 0, 0, 0))
            + chunk(b'IDAT', zlib.compress(row * height)) + chunk(b'IEND', b''))

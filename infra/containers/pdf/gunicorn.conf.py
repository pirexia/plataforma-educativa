# Servidor del envoltorio (ADR-078 §3.2.1): pone los límites que el código propio no reimplementa.
bind = '0.0.0.0:8000'
worker_class = 'sync'
workers = 2  # concurrencia fija (ADR-078 §5.3)
timeout = 60  # tope por render (OPEN-PDF-04); por encima del cliente HTTP (75 s) no llega nada
graceful_timeout = 30
# Reciclado por número de peticiones (la memoria del motor crece); las comprobaciones de salud cuentan.
max_requests = 200
max_requests_jitter = 50
preload_app = True  # WeasyPrint se importa una vez, antes de crear los procesos
limit_request_line = 4094
limit_request_fields = 50
limit_request_field_size = 8190
# Raíz de solo lectura: nada de socket de control en $HOME y los latidos en memoria.
control_socket_disable = True
worker_tmp_dir = '/dev/shm'
# Sin registro de accesos; errores por stderr sin contenido de las peticiones.
accesslog = None
errorlog = '-'
loglevel = 'info'

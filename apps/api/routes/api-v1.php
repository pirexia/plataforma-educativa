<?php

// Rutas de negocio versionadas (REST + OpenAPI, INV-006). Cada módulo de
// app/Modules/ registra aquí sus rutas, o desde su propio ServiceProvider,
// conforme se implementen (paso 1.1 en adelante).

require base_path('app/Modules/Core/Http/routes.php');
require base_path('app/Modules/Auth/Http/routes.php');
require base_path('app/Modules/Curso/Http/routes.php');
require base_path('app/Modules/Acad/Http/routes.php');
require base_path('app/Modules/FamUnit/Http/routes.php');
require base_path('app/Modules/Prl/Http/routes.php');
require base_path('app/Modules/Alum/Http/routes.php');
require base_path('app/Modules/Asistencia/Http/routes.php');
require base_path('app/Modules/Calif/Http/routes.php');
require base_path('app/Modules/Inf/Http/routes.php');

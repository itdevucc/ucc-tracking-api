<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('tracking:import-bookings --limit=1000')->everyThirtyMinutes()->withoutOverlapping();

// Despacha únicamente shipments cuyo intervalo de consulta ya venció.
Schedule::command('tracking:dispatch')->everyTenMinutes()->withoutOverlapping();

// Evita consultar dos veces los mismos bookings si el lote anterior sigue en curso.
Schedule::command('tracking:recover-failed --apply')
    ->twiceDailyAt(1, 13, 5)
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/tracking-recover-failed.log'));

// Evita que dos ejecuciones seleccionen el mismo lote de respuestas pendientes.
Schedule::command('tracking:recover-bls --pending --apply')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/tracking-recover-bls.log'));

// Evita que dos ejecuciones reprocesen los mismos callbacks pendientes.
Schedule::command('hapag-live:reprocess --apply')
    ->hourlyAt(15)
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/hapag-live-reprocess.log'));

// Vincula ubicaciones pendientes con el catálogo.
Schedule::command('tracking:link-location-catalog')->daily()->withoutOverlapping();

// Aplica los mensajes recibidos por el servicio msc:consume.
Schedule::command('msc:process --limit=1000')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/msc-service-bus-process.log'));

// Una pausa por errores no equivale al cierre del viaje.
Schedule::command('tracking:hapag-live-stop-completed --apply --isolated')
    ->everyTenMinutes()
    ->withoutOverlapping()
    ->runInBackground()
    ->appendOutputTo(storage_path('logs/hapag-live-stop.log'));

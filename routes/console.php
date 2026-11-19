<?php

use Illuminate\Support\Facades\Schedule;

/*
| En el servidor se necesita una tarea programada que ejecute cada minuto:
|   php artisan schedule:run
| (cron en Linux, o el Programador de tareas en Windows)
*/

// Reintenta e-CF pendientes/contingencia y consulta los que están en proceso
Schedule::command('ecf:process')->everyMinute()->withoutOverlapping(10);

// Foto del inventario valorizado al cierre del mes anterior (día 1, antes de abrir)
Schedule::command('inventory:snapshot')->monthlyOn(1, '00:05')->withoutOverlapping(60);

// Respaldo diario de la base de datos (hora configurable con BACKUP_TIME)
Schedule::command('backup:run')->dailyAt(config('pos.backup_time'))->withoutOverlapping(60);

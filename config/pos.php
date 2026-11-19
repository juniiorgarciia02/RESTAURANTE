<?php

return [

    // "Permitir vender sin existencia" se configura en Empresa (company_settings).

    /*
    | Monto a partir del cual una factura de consumo (B02/E32) debe llevar
    | identificación del comprador.
    */
    'final_consumer_id_threshold' => env('POS_FINAL_CONSUMER_ID_THRESHOLD', 250000),

    /*
    | Prefijo del número interno de factura.
    */
    'invoice_prefix' => env('POS_INVOICE_PREFIX', 'FAC-'),

    /*
    | Días de validez de una pre-cuenta / cotización (precios informativos).
    */
    'quote_valid_days' => (int) env('POS_QUOTE_VALID_DAYS', 3),

    /*
    | Facturación electrónica: reintentos antes de marcar el documento para
    | revisión manual, y simulación de "sin conexión" para el proveedor sandbox.
    */
    // Con espera creciente (1, 2, 4... hasta 30 min) se reintenta durante ECF_RETRY_HOURS
    'ecf_max_attempts' => env('ECF_MAX_ATTEMPTS', 500),
    'ecf_retry_hours' => env('ECF_RETRY_HOURS', 72),

    // Programa openssl para abrir certificados .p12 con cifrado antiguo (vacío = se busca solo)
    'openssl_path' => env('OPENSSL_PATH'),
    // Servicios /fe/... de recepción: exigir el token de /fe/autenticacion (si se publicó esa URL en la DGII)
    'ecf_receptor_token' => (bool) env('ECF_RECEPTOR_TOKEN', false),
    'ecf_sandbox_offline' => (bool) env('ECF_SANDBOX_OFFLINE', false),

    /*
    | Ruta de mysqldump para los respaldos. Vacío = se busca en Laragon o en el PATH.
    */
    'mysqldump_path' => env('MYSQLDUMP_PATH'),

    /*
    | Respaldo automático diario (requiere la tarea "schedule:run" cada minuto).
    | BACKUP_COPY_PATH: carpeta en OTRO disco o USB donde se copia cada
    | respaldo (p. ej. D:\Respaldos o E:\Respaldos). Vacío = solo copia local.
    */
    'backup_time' => env('BACKUP_TIME', '22:30'),
    'backup_copy_path' => env('BACKUP_COPY_PATH'),
    'backup_keep' => (int) env('BACKUP_KEEP', 30),

];

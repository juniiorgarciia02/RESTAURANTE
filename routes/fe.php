<?php

use App\Http\Controllers\EcfReceptorController;
use Illuminate\Support\Facades\Route;

/*
| Servicios públicos de facturación electrónica (los llaman la DGII y otros contribuyentes).
| Sin sesión, sin CSRF y sin usuario. Las rutas son las que fija la DGII: en el portal se
| escribe solo el dominio (https://<dominio>) y la DGII agrega /fe/...
| Se registran en minúsculas y como aparecen en el portal (ValidacionCertificado).
*/

Route::prefix('fe')->middleware('throttle:300,1')->group(function () {
    Route::get('autenticacion/api/semilla', [EcfReceptorController::class, 'semilla'])->name('fe.semilla');
    Route::get('autenticacion/api/Semilla', [EcfReceptorController::class, 'semilla']);
    Route::post('autenticacion/api/validacioncertificado', [EcfReceptorController::class, 'validarCertificado'])->name('fe.validacion');
    Route::post('autenticacion/api/ValidacionCertificado', [EcfReceptorController::class, 'validarCertificado']);
    Route::post('recepcion/api/ecf', [EcfReceptorController::class, 'recepcion'])->name('fe.recepcion');
    Route::post('aprobacioncomercial/api/ecf', [EcfReceptorController::class, 'aprobacion'])->name('fe.aprobacion');
});

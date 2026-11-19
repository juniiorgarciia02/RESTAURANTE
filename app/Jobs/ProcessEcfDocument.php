<?php

namespace App\Jobs;

use App\Services\Ecf\EcfService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Envía un e-CF al PSFE. Se despacha después de responder al cajero
 * (dispatchAfterResponse) para no demorar la fila; si falla, el comando
 * programado `ecf:process` lo reintenta.
 */
class ProcessEcfDocument implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public Model $document)
    {
    }

    public function handle(EcfService $service): void
    {
        $service->process($this->document->fresh());
    }
}

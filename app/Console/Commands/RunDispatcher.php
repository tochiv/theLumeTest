<?php

namespace App\Console\Commands;

use App\Actions\DispatchRequests;
use App\Actions\RecoverLostJobs;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;

#[Signature('measurement:dispatch {--once : один шаг и выход} {--max-time=3600 : через сколько секунд выйти, чтобы Docker запустил заново}')]
#[Description('Диспетчер: раздаёт воркерам столько запросов, сколько позволяют лимиты, и возвращает в работу потерянное')]
class RunDispatcher extends Command
{
    private bool $stopped = false;

    public function handle(DispatchRequests $dispatch, RecoverLostJobs $recoverLost): int
    {
        $this->trap([SIGTERM, SIGINT], function () {
            $this->stopped = true;
        });

        $stopAt = now()->addSeconds((int) $this->option('max-time'));

        do {
            $dispatch->handle();
            $recoverLost->handle();

            if ($this->option('once')) {
                break;
            }

            Sleep::for(config('measurement.dispatch_interval'))->seconds();
        } while (! $this->stopped && now()->isBefore($stopAt));

        return self::SUCCESS;
    }
}

<?php

namespace App\Jobs;

use App\Services\TelegramCommandService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessTelegramUpdateJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(public array $update)
    {
    }

    public function handle(TelegramCommandService $commandService): void
    {
        $commandService->handleUpdate($this->update);
    }
}

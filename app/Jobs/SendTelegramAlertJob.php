<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendTelegramAlertJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public string $message,
        public ?string $requiredPermission = null,
        public ?array $chatIds = null,
        public array $options = []
    ) {
    }

    public function backoff(): array
    {
        return [10, 60, 180];
    }

    public function handle(TelegramService $telegram): void
    {
        $targets = $this->resolveRecipients();
        $prefix = trim((string) config('telegram.test_alert_prefix', ''));
        $body = $this->message;

        if ($prefix !== '' && !str_starts_with($body, $prefix)) {
            $body = "{$prefix} {$body}";
        }

        foreach ($targets as $chatId) {
            $telegram->sendMessage($chatId, $body, $this->options);
        }
    }

    /**
     * @return list<string>
     */
    protected function resolveRecipients(): array
    {
        if (is_array($this->chatIds)) {
            return collect($this->chatIds)
                ->filter(fn ($id) => !empty($id))
                ->map(fn ($id) => (string) $id)
                ->unique()
                ->values()
                ->all();
        }

        $users = User::query()
            ->where('aktif', true)
            ->whereNotNull('telegram_chat_id')
            ->get();

        if ($this->requiredPermission !== null && $this->requiredPermission !== '') {
            $users = $users->filter(fn (User $user) => $user->can($this->requiredPermission));
        }

        return $users
            ->pluck('telegram_chat_id')
            ->filter()
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();
    }
}

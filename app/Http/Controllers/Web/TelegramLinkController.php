<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\TelegramLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class TelegramLinkController extends Controller
{
    public function show(Request $request): View
    {
        $schemaReady = Schema::hasColumns('users', ['telegram_chat_id', 'telegram_linked_at'])
            && Schema::hasTable('telegram_link_tokens');

        return view('telegram.link', [
            'user' => $request->user(),
            'schemaReady' => $schemaReady,
        ]);
    }

    public function generate(Request $request, TelegramLinkService $linkService): RedirectResponse
    {
        if (!Schema::hasTable('telegram_link_tokens') || !Schema::hasColumn('users', 'telegram_chat_id')) {
            return back()->with('error', 'Tabel/kolom Telegram belum tersedia di database. Jalankan: php artisan migrate');
        }

        $generated = $linkService->generateCode($request->user());

        return back()->with([
            'telegram_link_code' => $generated['code'],
            'telegram_link_expires_at' => $generated['expires_at']->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB',
            'success' => 'Kode penautan Telegram berhasil dibuat (berlaku 10 menit).',
        ]);
    }

    public function unlink(Request $request, TelegramLinkService $linkService): RedirectResponse
    {
        if (!Schema::hasColumn('users', 'telegram_chat_id')) {
            return back()->with('error', 'Kolom telegram_chat_id belum tersedia. Jalankan: php artisan migrate');
        }

        $linkService->unlinkUser($request->user());

        return back()->with('success', 'Tautan akun Telegram berhasil diputuskan.');
    }
}

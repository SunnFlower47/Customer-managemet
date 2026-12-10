<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\TelegramLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TelegramLinkController extends Controller
{
    public function show(Request $request): View
    {
        return view('telegram.link', [
            'user' => $request->user(),
        ]);
    }

    public function generate(Request $request, TelegramLinkService $linkService): RedirectResponse
    {
        $generated = $linkService->generateCode($request->user());

        return back()->with([
            'telegram_link_code' => $generated['code'],
            'telegram_link_expires_at' => $generated['expires_at']->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB',
            'success' => 'Kode penautan Telegram berhasil dibuat (berlaku 10 menit).',
        ]);
    }

    public function unlink(Request $request, TelegramLinkService $linkService): RedirectResponse
    {
        $linkService->unlinkUser($request->user());

        return back()->with('success', 'Tautan akun Telegram berhasil diputuskan.');
    }
}

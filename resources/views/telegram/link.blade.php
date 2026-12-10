@extends('layouts.app')

@section('title', 'Hubungkan Bot Telegram')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div class="app-card bg-white border border-gray-200 rounded-2xl p-6 space-y-4">
        <div>
            <p class="text-xs uppercase tracking-wide text-indigo-500 font-semibold">Integrasi Telegram</p>
            <h1 class="text-lg font-bold text-gray-900">Hubungkan Akun Telegram</h1>
            <p class="text-sm text-gray-600 mt-1">
                Buat kode satu kali pakai (berlaku 10 menit), lalu kirim <code>/link KODE</code> melalui <strong>private chat</strong> ke bot Telegram.
            </p>
        </div>

        @if(!($schemaReady ?? true))
            <div class="bg-amber-50 border border-amber-200 text-amber-900 px-4 py-3 rounded-xl text-xs">
                Migrasi database Telegram belum dijalankan. Jalankan <code>php artisan migrate</code> terlebih dahulu.
            </div>
        @endif

        @if(session('error'))
            <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
                {{ session('error') }}
            </div>
        @endif

        @if(session('success'))
            <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">
                {{ session('success') }}
            </div>
        @endif

        @if(session('telegram_link_code'))
            <div class="bg-indigo-50 border border-indigo-200 text-indigo-900 px-4 py-4 rounded-xl space-y-2">
                <p class="text-xs font-semibold uppercase tracking-wide">Kode Link Sekali Pakai</p>
                <p class="text-2xl font-mono font-bold tracking-wider select-all">/link {{ session('telegram_link_code') }}</p>
                <p class="text-xs text-indigo-700">Berlaku hingga: {{ session('telegram_link_expires_at') }}</p>
            </div>
        @endif

        <div class="border border-gray-200 rounded-xl p-4 bg-gray-50 flex items-center justify-between gap-4">
            <div>
                <p class="text-sm font-semibold text-gray-900">Status Tautan</p>
                @if($user->hasLinkedTelegram())
                    <p class="text-xs text-green-700 mt-0.5">Terhubung ke Chat ID: <code>{{ $user->telegram_chat_id }}</code></p>
                @else
                    <p class="text-xs text-gray-600 mt-0.5">Belum terhubung dengan Telegram.</p>
                @endif
            </div>

            <div class="flex items-center gap-2">
                <form action="{{ route('telegram.link-code') }}" method="POST">
                    @csrf
                    <button type="submit" class="bg-indigo-600 text-white px-4 py-2 rounded-xl text-sm font-semibold hover:bg-indigo-700 transition">
                        Buat Kode Link
                    </button>
                </form>

                @if($user->hasLinkedTelegram())
                    <form action="{{ route('telegram.unlink') }}" method="POST">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="bg-red-50 text-red-700 border border-red-200 px-4 py-2 rounded-xl text-sm font-semibold hover:bg-red-100 transition">
                            Putuskan
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

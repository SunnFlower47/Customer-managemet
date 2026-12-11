@extends('layouts.app')

@section('title', 'Unmapped PPPoE Users - ' . $mikrotik->nama)

@section('content')
<div class="space-y-6 lg:space-y-8">
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div class="flex items-center gap-3 sm:gap-4">
            <div class="w-12 h-12 sm:w-14 sm:h-14 bg-gradient-to-br from-orange-500 to-amber-600 rounded-2xl flex items-center justify-center shadow-lg text-white text-xl">
                <i class="fas fa-unlink"></i>
            </div>
            <div>
                <h1 class="text-2xl sm:text-3xl font-bold text-gray-900">PPPoE Belum Terhubung</h1>
                <p class="mt-0.5 text-xs sm:text-sm text-gray-600">
                    Router <strong>{{ $mikrotik->nama }}</strong> • {{ $users->count() }} secret belum tertaut ke pelanggan
                </p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <form action="{{ route('mikrotik.sync', $mikrotik->id) }}" method="POST" class="inline">
                @csrf
                <button type="submit" onclick="return confirm('Sync ulang PPPoE dari router ini?')"
                        class="px-4 py-2 text-xs sm:text-sm font-semibold bg-emerald-600 text-white rounded-xl hover:bg-emerald-700 transition">
                    <i class="fas fa-sync mr-1.5"></i>Sync Ulang
                </button>
            </form>
            <a href="{{ route('mikrotik.show', $mikrotik->id) }}"
               class="px-4 py-2 text-xs sm:text-sm font-semibold border border-gray-200 bg-white text-gray-700 rounded-xl hover:bg-gray-50 transition">
                <i class="fas fa-arrow-left mr-1.5"></i>Kembali ke Detail
            </a>
        </div>
    </div>

    {{-- Alert Info --}}
    <div class="bg-blue-50 border border-blue-200 rounded-2xl p-4 flex items-start gap-3 text-xs sm:text-sm text-blue-900">
        <i class="fas fa-info-circle text-blue-600 mt-0.5"></i>
        <div>
            <p class="font-bold">2 Cara Cepat Menangani PPPoE Belum Terhubung:</p>
            <ul class="mt-1 space-y-0.5 text-xs text-blue-800">
                <li>• <strong>Tautkan Pelanggan:</strong> Jika pelanggan sudah ada di database tapi gagal sinkron (misal <em>salah ketik username PPPoE</em>), pilih pelanggannya dan sistem otomatis memperbaiki PPPoE-nya.</li>
                <li>• <strong>Buat Pelanggan:</strong> Jika benar-benar pelanggan baru, form tambah pelanggan otomatis mengisi username PPPoE, paket yang cocok, dan langsung menautkannya ke router ini.</li>
            </ul>
        </div>
    </div>

    {{-- Main Card --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="p-5 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-bold text-gray-900">Daftar Secret Unmapped ({{ $users->count() }})</h2>
                <p class="text-xs text-gray-500">Cari username PPPoE atau profile untuk mempercepat pemetaan</p>
            </div>
            <form method="GET" action="{{ route('mikrotik.unmapped', $mikrotik->id) }}" class="flex gap-2 w-full sm:w-auto">
                <input type="text" name="search" value="{{ $search ?? request('search') }}"
                       placeholder="Cari username / profile..."
                       class="flex-1 sm:w-64 px-3.5 py-2 text-xs sm:text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500">
                <button type="submit" class="px-4 py-2 text-xs sm:text-sm font-semibold bg-indigo-600 text-white rounded-xl hover:bg-indigo-700">
                    Cari
                </button>
            </form>
        </div>

        {{-- Desktop Table --}}
        <div class="hidden lg:block overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gradient-to-r from-orange-500 to-amber-600 text-white">
                    <tr>
                        <th class="px-5 py-3 text-left text-[11px] font-bold uppercase tracking-wider">Username PPPoE</th>
                        <th class="px-5 py-3 text-left text-[11px] font-bold uppercase tracking-wider">Status</th>
                        <th class="px-5 py-3 text-left text-[11px] font-bold uppercase tracking-wider">Password</th>
                        <th class="px-5 py-3 text-left text-[11px] font-bold uppercase tracking-wider">Profile</th>
                        <th class="px-5 py-3 text-right text-[11px] font-bold uppercase tracking-wider">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 text-sm">
                    @forelse($users as $user)
                    <tr class="hover:bg-orange-50/40 transition">
                        <td class="px-5 py-3.5">
                            <span class="font-mono font-bold text-gray-900 text-xs">{{ $user->username }}</span>
                            @if($user->remote_address || $user->mac_address)
                            <div class="text-[11px] text-gray-500 font-mono mt-0.5">
                                {{ $user->remote_address ?? '' }} {{ $user->mac_address ? '• ' . $user->mac_address : '' }}
                            </div>
                            @endif
                        </td>
                        <td class="px-5 py-3.5">
                            @if($user->is_active)
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-800">Online</span>
                            @else
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-gray-100 text-gray-600">Offline</span>
                            @endif
                        </td>
                        <td class="px-5 py-3.5 font-mono text-xs text-gray-600">
                            @can('manage-mikrotik')
                                {{ $user->password ?? '******' }}
                            @else
                                ••••••••
                            @endcan
                        </td>
                        <td class="px-5 py-3.5">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg text-xs font-mono font-semibold bg-gray-100 text-gray-800">
                                {{ $user->profile ?? '-' }}
                            </span>
                        </td>
                        <td class="px-5 py-3.5 text-right">
                            <div class="inline-flex items-center gap-2">
                                @can('manage-mikrotik')
                                <button type="button"
                                        x-data
                                        x-on:click="$dispatch('open-link-customer', {
                                            id: {{ $user->id }},
                                            username: @js($user->username),
                                            profile: @js($user->profile ?? ''),
                                            actionUrl: @js(route('mikrotik.link-customer', $user->id))
                                        })"
                                        class="inline-flex items-center px-3 py-1.5 text-xs font-semibold rounded-xl border border-indigo-200 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 transition">
                                    <i class="fas fa-link mr-1.5"></i>Tautkan Pelanggan
                                </button>
                                <a href="{{ route('mikrotik.create-customer', $user->id) }}"
                                   class="inline-flex items-center px-3 py-1.5 text-xs font-semibold rounded-xl bg-indigo-600 text-white hover:bg-indigo-700 transition shadow-xs">
                                    <i class="fas fa-user-plus mr-1.5"></i>Buat Pelanggan
                                </a>
                                @endcan
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-6 py-12 text-center text-gray-500">
                            <div class="flex flex-col items-center">
                                <i class="fas fa-check-circle text-emerald-500 text-4xl mb-3"></i>
                                <p class="font-bold text-gray-900">Semua Beres!</p>
                                <p class="text-xs mt-1">Semua user PPPoE pada router ini sudah terhubung dengan pelanggan.</p>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Mobile Cards --}}
        <div class="lg:hidden divide-y divide-gray-100">
            @forelse($users as $user)
            <div class="p-4 space-y-3 text-xs">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-mono font-bold text-gray-900">{{ $user->username }}</span>
                    <span class="px-2 py-0.5 rounded-lg font-mono bg-gray-100 text-gray-700">{{ $user->profile ?? '-' }}</span>
                </div>
                <div class="grid grid-cols-2 gap-2 text-gray-500">
                    <div class="bg-gray-50 p-2 rounded-lg">
                        <span class="block text-[10px] uppercase text-gray-400">Password</span>
                        <span class="font-mono">
                            @can('manage-mikrotik')
                                {{ $user->password ?? '***' }}
                            @else
                                ••••••••
                            @endcan
                        </span>
                    </div>
                    <div class="bg-gray-50 p-2 rounded-lg">
                        <span class="block text-[10px] uppercase text-gray-400">Status / IP</span>
                        <span class="font-mono">{{ $user->is_active ? 'Online' : 'Offline' }} {{ $user->remote_address ? '• ' . $user->remote_address : '' }}</span>
                    </div>
                </div>
                @can('manage-mikrotik')
                <div class="grid grid-cols-2 gap-2">
                    <button type="button"
                            x-data
                            x-on:click="$dispatch('open-link-customer', {
                                id: {{ $user->id }},
                                username: @js($user->username),
                                profile: @js($user->profile ?? ''),
                                actionUrl: @js(route('mikrotik.link-customer', $user->id))
                            })"
                            class="py-2 rounded-xl border border-indigo-200 bg-indigo-50 text-indigo-700 font-semibold text-center">
                        <i class="fas fa-link mr-1"></i>Tautkan
                    </button>
                    <a href="{{ route('mikrotik.create-customer', $user->id) }}"
                       class="py-2 rounded-xl bg-indigo-600 text-white font-semibold text-center">
                        <i class="fas fa-user-plus mr-1"></i>Buat Baru
                    </a>
                </div>
                @endcan
            </div>
            @empty
            <div class="p-8 text-center text-gray-500 text-sm">Semua user sudah terhubung.</div>
            @endforelse
        </div>
    </div>
</div>

@include('mikrotik.partials.link-customer-modal')
@endsection

@extends('layouts.app')

@section('title', 'Pengaturan Sistem')

@section('content')
<div class="space-y-6 lg:space-y-8">
    <div class="page-header">
        <div class="flex items-center gap-3 sm:gap-4">
            <div class="w-12 h-12 sm:w-16 sm:h-16 bg-gradient-to-br from-indigo-500 to-indigo-600 rounded-2xl flex items-center justify-center shadow-lg text-white text-xl sm:text-2xl">
                <i class="fas fa-cog"></i>
            </div>
            <div>
                <h1 class="page-header__title text-slate-900">Pengaturan Sistem</h1>
                <p class="mt-1 text-xs sm:text-sm text-gray-500">Kelola pengaturan sistem, backup database, dan manajemen role</p>
            </div>
        </div>
        </div>

        <!-- Tabs Navigation -->
    <div class="settings-tabs-shell">
        <div class="app-card app-card--soft">
        <nav class="tab-scroll flex space-x-2 sm:space-x-4 overflow-x-auto pb-2" aria-label="Tabs">
            <button type="button" class="tab-button-mobile flex-shrink-0 active" data-settings-tab="profile" id="tab-profile">
                <div class="flex flex-col items-center p-2 sm:p-3 min-w-[70px] sm:min-w-[80px]">
                    <div class="w-8 h-8 sm:w-10 sm:h-10 bg-blue-100 rounded-lg flex items-center justify-center mb-1 sm:mb-2">
                        <i class="fas fa-user text-blue-600 text-sm sm:text-base"></i>
                    </div>
                    <span class="text-[10px] sm:text-xs font-semibold text-center leading-tight">Profil</span>
                </div>
            </button>
            <button type="button" class="tab-button-mobile flex-shrink-0" data-settings-tab="backup" id="tab-backup">
                <div class="flex flex-col items-center p-2 sm:p-3 min-w-[70px] sm:min-w-[80px]">
                    <div class="w-8 h-8 sm:w-10 sm:h-10 bg-gray-100 rounded-lg flex items-center justify-center mb-1 sm:mb-2">
                        <i class="fas fa-database text-gray-600 text-sm sm:text-base"></i>
                    </div>
                    <span class="text-[10px] sm:text-xs font-semibold text-center leading-tight">Backup</span>
                </div>
            </button>
            <button type="button" class="tab-button-mobile flex-shrink-0" data-settings-tab="roles" id="tab-roles">
                <div class="flex flex-col items-center p-2 sm:p-3 min-w-[70px] sm:min-w-[80px]">
                    <div class="w-8 h-8 sm:w-10 sm:h-10 bg-gray-100 rounded-lg flex items-center justify-center mb-1 sm:mb-2">
                        <i class="fas fa-shield-alt text-gray-600 text-sm sm:text-base"></i>
                    </div>
                    <span class="text-[10px] sm:text-xs font-semibold text-center leading-tight">Role</span>
                </div>
            </button>
            <button type="button" class="tab-button-mobile flex-shrink-0" data-settings-tab="company" id="tab-company">
                <div class="flex flex-col items-center p-2 sm:p-3 min-w-[70px] sm:min-w-[80px]">
                    <div class="w-8 h-8 sm:w-10 sm:h-10 bg-gray-100 rounded-lg flex items-center justify-center mb-1 sm:mb-2">
                        <i class="fas fa-building text-gray-600 text-sm sm:text-base"></i>
                    </div>
                    <span class="text-[10px] sm:text-xs font-semibold text-center leading-tight">Perusahaan</span>
                </div>
            </button>
            @can('view-audit-trail')
            <button type="button" class="tab-button-mobile flex-shrink-0" data-settings-tab="audit" id="tab-audit">
                <div class="flex flex-col items-center p-2 sm:p-3 min-w-[70px] sm:min-w-[80px]">
                    <div class="w-8 h-8 sm:w-10 sm:h-10 bg-gray-100 rounded-lg flex items-center justify-center mb-1 sm:mb-2">
                        <i class="fas fa-history text-gray-600 text-sm sm:text-base"></i>
                    </div>
                    <span class="text-[10px] sm:text-xs font-semibold text-center leading-tight">Audit</span>
                </div>
            </button>
            @endcan
            <button type="button" class="tab-button-mobile flex-shrink-0" data-settings-tab="telegram" id="tab-telegram">
                <div class="flex flex-col items-center p-2 sm:p-3 min-w-[70px] sm:min-w-[80px]">
                    <div class="w-8 h-8 sm:w-10 sm:h-10 bg-sky-100 rounded-lg flex items-center justify-center mb-1 sm:mb-2">
                        <i class="fas fa-paper-plane text-sky-600 text-sm sm:text-base"></i>
                    </div>
                    <span class="text-[10px] sm:text-xs font-semibold text-center leading-tight">Telegram</span>
                </div>
            </button>
            <button type="button" class="tab-button-mobile flex-shrink-0" data-settings-tab="billing" id="tab-billing">
                <div class="flex flex-col items-center p-2 sm:p-3 min-w-[70px] sm:min-w-[80px]">
                    <div class="w-8 h-8 sm:w-10 sm:h-10 bg-emerald-100 rounded-lg flex items-center justify-center mb-1 sm:mb-2">
                        <i class="fas fa-file-invoice-dollar text-emerald-600 text-sm sm:text-base"></i>
                    </div>
                    <span class="text-[10px] sm:text-xs font-semibold text-center leading-tight">Tagihan</span>
                </div>
            </button>
            <button type="button" class="tab-button-mobile flex-shrink-0" data-settings-tab="genieacs" id="tab-genieacs">
                <div class="flex flex-col items-center p-2 sm:p-3 min-w-[70px] sm:min-w-[80px]">
                    <div class="w-8 h-8 sm:w-10 sm:h-10 bg-teal-100 rounded-lg flex items-center justify-center mb-1 sm:mb-2">
                        <i class="fas fa-wifi text-teal-600 text-sm sm:text-base"></i>
                    </div>
                    <span class="text-[10px] sm:text-xs font-semibold text-center leading-tight">GenieACS</span>
                </div>
            </button>
        </nav>
        <div class="tab-scroll-indicator sm:hidden">
            <span class="text-[11px] font-medium text-slate-500 flex items-center gap-2">
                <i class="fas fa-arrows-alt-h text-xs"></i>
                Geser untuk melihat menu lainnya
            </span>
                </div>
        </div>

        <!-- Tab Content -->
        <div class="app-card" id="settings-tab-content-wrapper">
            <!-- Profile Tab -->
            <div id="content-profile" class="tab-content space-y-5" data-settings-content="profile">
                <div>
                <p class="text-xs uppercase tracking-wide text-indigo-500 font-semibold">Update Profil Akun</p>
                <h2 class="text-base font-semibold text-gray-900">Perbarui informasi akun Anda</h2>
            </div>

            <form action="{{ route('settings.update-profile') }}" method="POST" class="space-y-4">
                        @csrf
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                            <i class="fas fa-user mr-2 text-indigo-500"></i>Nama Lengkap
                        </label>
                                <input type="text" name="name" value="{{ auth()->user()?->name ?? '' }}"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white" required>
                            </div>
                            <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">
                            <i class="fas fa-envelope mr-2 text-indigo-500"></i>Email
                        </label>
                                <input type="email" name="email" value="{{ auth()->user()?->email ?? '' }}"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white" required>
                            </div>
                        </div>

                        <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                        <i class="fas fa-lock mr-2 text-indigo-500"></i>Password Saat Ini
                    </label>
                            <input type="password" name="current_password"
                           class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white" required>
                        </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Password Baru (Opsional)</label>
                                <input type="password" name="password"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white">
                            </div>
                            <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Konfirmasi Password Baru</label>
                                <input type="password" name="password_confirmation"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white">
                            </div>
                        </div>

                <div class="inline-actions pt-4 border-t border-gray-200">
                    <button type="submit" class="flex-1 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white px-5 py-3 rounded-xl text-sm font-semibold hover:shadow-lg transition">
                                <i class="fas fa-save mr-2"></i>Simpan Perubahan
                            </button>
                        </div>
                    </form>

                    <!-- Telegram Bot Account Linking -->
                    <div class="mt-6 pt-6 border-t border-gray-200 space-y-3">
                        <div class="flex items-center justify-between gap-4">
                            <div>
                                <p class="text-xs uppercase tracking-wide text-indigo-500 font-semibold">Bot Telegram</p>
                                <h3 class="text-sm font-semibold text-gray-900">Tautan Notifikasi & Kontrol Telegram</h3>
                                <p class="text-xs text-gray-600">
                                    Status:
                                    @if(auth()->user()?->hasLinkedTelegram())
                                        <span class="text-green-700 font-semibold">Terhubung (Chat ID: {{ auth()->user()->telegram_chat_id }})</span>
                                    @else
                                        <span class="text-gray-600">Belum terhubung</span>
                                    @endif
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                <form action="{{ route('telegram.link-code') }}" method="POST">
                                    @csrf
                                    <button type="submit" class="bg-indigo-600 text-white px-4 py-2 rounded-xl text-xs font-semibold hover:bg-indigo-700 transition">
                                        Buat Kode /link (10 menit)
                                    </button>
                                </form>
                                @if(auth()->user()?->hasLinkedTelegram())
                                    <form action="{{ route('telegram.unlink') }}" method="POST">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="bg-red-50 text-red-700 border border-red-200 px-3 py-2 rounded-xl text-xs font-semibold hover:bg-red-100 transition">
                                            Putuskan
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                        @if(session('telegram_link_code'))
                            <div class="bg-indigo-50 border border-indigo-200 text-indigo-900 px-4 py-3 rounded-xl text-xs space-y-1">
                                <p class="font-semibold">Kirim pesan berikut di <strong>private chat</strong> ke Bot Telegram:</p>
                                <p class="text-base font-mono font-bold select-all">/link {{ session('telegram_link_code') }}</p>
                                <p class="text-indigo-700">Berlaku hingga: {{ session('telegram_link_expires_at') }}</p>
                            </div>
                        @endif
                    </div>
            </div>


            <!-- Backup Tab -->
            <div id="content-backup" class="tab-content hidden space-y-5" data-settings-content="backup">
            <div>
                <p class="text-xs uppercase tracking-wide text-indigo-500 font-semibold">Backup Database</p>
                <h2 class="text-base font-semibold text-gray-900">Kelola backup database</h2>
            </div>

                    <!-- Create Backup -->
            <div class="app-card bg-gray-50 border-gray-200 space-y-4">
                <div>
                    <p class="text-xs uppercase tracking-wide text-indigo-500 font-semibold">Buat Backup Manual</p>
                    <h3 class="text-sm font-semibold text-gray-900">Backup database sekarang</h3>
                </div>

                        <!-- Success Message -->
                        @if(session('success'))
                    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">
                                <i class="fas fa-check-circle mr-2"></i>{{ session('success') }}
                            </div>
                        @endif

                        <!-- Warning Message -->
                        @if(session('warning'))
                    <div class="bg-yellow-50 border border-yellow-200 text-yellow-700 px-4 py-3 rounded-xl text-sm">
                                <i class="fas fa-exclamation-triangle mr-2"></i>{{ session('warning') }}
                            </div>
                        @endif

                        <!-- Error Message -->
                        @if(session('error'))
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
                                <i class="fas fa-exclamation-triangle mr-2"></i>{{ session('error') }}
                            </div>
                        @endif

                        <!-- Backup Error Message -->
                        @if($errors && $errors->has('backup'))
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
                                <i class="fas fa-exclamation-triangle mr-2"></i>{{ $errors->first('backup') }}
                            </div>
                        @endif

                <div class="bg-white border border-gray-200 rounded-xl p-4 space-y-4">
                    <div>
                        <p class="text-sm font-semibold text-gray-900 mb-1">Backup Database</p>
                        <p class="text-xs text-gray-600">
                                Backup database yang kompatibel dengan sistem restore dan phpMyAdmin import.
                            </p>
                    </div>

                    <form action="{{ route('settings.create-backup') }}" method="POST" class="space-y-4">
                                @csrf
                        <div>
                            <label class="block text-sm font-semibold text-gray-700 mb-2">Catatan (Opsional)</label>
                                    <textarea name="notes" rows="3"
                                      class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white"
                                              placeholder="Masukkan catatan untuk backup ini..."></textarea>
                                </div>
                        <button type="submit" class="bg-gradient-to-r from-indigo-600 to-indigo-700 text-white px-5 py-3 rounded-xl hover:shadow-lg transition text-sm font-semibold">
                                    <i class="fas fa-download mr-2"></i>Buat Backup Database
                                </button>
                            </form>

                    <div class="p-3 bg-blue-50 border border-blue-200 rounded-xl">
                                <p class="text-xs text-blue-700">
                                    <i class="fas fa-info-circle mr-1"></i>
                                    <strong>Fitur:</strong> Backup ini dapat digunakan untuk restore sistem dan import phpMyAdmin tanpa error foreign key constraint.
                                </p>
                            </div>
                        </div>
                    </div>


                    <!-- Backup History -->
            <div class="space-y-4">
                    <div>
                    <p class="text-xs uppercase tracking-wide text-indigo-500 font-semibold">Riwayat Backup</p>
                    <h3 class="text-sm font-semibold text-gray-900">Daftar backup Laravel (disimpan di storage privat)</h3>
                </div>

                        <!-- Desktop Table -->
                <div class="hidden lg:block overflow-x-auto">
                    <table class="data-table min-w-full divide-y divide-gray-200">
                        <thead class="bg-gradient-to-r from-indigo-500 to-indigo-600">
                            <tr>
                                <th class="px-5 py-3 text-left text-[11px] font-bold text-white uppercase tracking-wider">
                                    <i class="fas fa-file mr-2"></i>File
                                </th>
                                <th class="px-5 py-3 text-left text-[11px] font-bold text-white uppercase tracking-wider">
                                    <i class="fas fa-weight mr-2"></i>Ukuran
                                </th>
                                <th class="px-5 py-3 text-left text-[11px] font-bold text-white uppercase tracking-wider">
                                    <i class="fas fa-shield-alt mr-2"></i>Lokasi
                                </th>
                                <th class="px-5 py-3 text-left text-[11px] font-bold text-white uppercase tracking-wider">
                                    <i class="fas fa-calendar mr-2"></i>Waktu Backup
                                </th>
                                <th class="px-5 py-3 text-left text-[11px] font-bold text-white uppercase tracking-wider">
                                    <i class="fas fa-cog mr-2"></i>Aksi
                                </th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-200">
                            @forelse($backups as $backup)
                            <tr class="hover:bg-indigo-50 transition">
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <p class="text-sm font-semibold text-gray-900 truncate max-w-xs">{{ $backup['filename'] }}</p>
                                    <p class="text-[11px] text-gray-500">Backup ZIP Laravel</p>
                                        </td>
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <p class="text-xs text-gray-700">{{ $backup['size_human'] }}</p>
                                        </td>
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-800 border border-slate-200">
                                        Storage Privat
                                    </span>
                                        </td>
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <p class="text-xs text-gray-700">{{ $backup['last_modified']->format('d/m/Y H:i:s') }}</p>
                                        </td>
                                <td class="px-5 py-4 whitespace-nowrap text-xs font-medium">
                                    <a href="{{ route('settings.backup.download', $backup['filename']) }}"
                                       class="inline-flex items-center gap-1 text-blue-600 hover:text-blue-900 transition">
                                        <i class="fas fa-download"></i> Download
                                    </a>
                                        </td>
                                    </tr>
                                    @empty
                                    <tr>
                                <td colspan="5" class="px-5 py-16 text-center">
                                    <div class="flex flex-col items-center">
                                        <i class="fas fa-database text-gray-400 text-4xl mb-2"></i>
                                        <p class="text-gray-500">Belum ada backup</p>
                                    </div>
                                        </td>
                                    </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <!-- Mobile Cards -->
                <div class="lg:hidden space-y-2">
                    @forelse($backups as $backup)
                    <div class="mobile-card border border-gray-200 rounded-xl px-4 py-3">
                        <div class="flex items-start gap-3">
                            <div class="h-10 w-10 bg-indigo-50 rounded-lg flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-database text-indigo-600 text-sm"></i>
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-gray-900 truncate">{{ $backup['filename'] }}</p>
                                <div class="flex flex-wrap gap-2 mt-2 items-center">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-800 border border-slate-200">
                                        Storage Privat
                                    </span>
                                    <span class="text-xs text-gray-500">{{ $backup['size_human'] }}</span>
                                </div>
                                <p class="text-xs text-gray-500 mt-2">
                                    <i class="fas fa-calendar mr-1"></i>{{ $backup['last_modified']->format('d/m/Y H:i:s') }}
                                </p>
                            </div>
                        </div>
                        <div class="mt-3">
                            <a href="{{ route('settings.backup.download', $backup['filename']) }}"
                               class="inline-flex items-center justify-center w-full px-3 py-2 bg-gradient-to-r from-blue-500 to-blue-600 text-white rounded-xl hover:shadow-md transition text-xs font-semibold">
                                <i class="fas fa-download mr-1"></i>Download
                            </a>
                        </div>
                    </div>
                    @empty
                    <div class="app-card text-center py-12">
                        <div class="flex flex-col items-center">
                            <i class="fas fa-database text-gray-300 text-4xl mb-4"></i>
                            <h3 class="text-base font-semibold text-gray-900 mb-2">Belum ada backup</h3>
                            <p class="text-sm text-gray-500">Belum ada backup database yang tersedia.</p>
                        </div>
                    </div>
                    @endforelse
                </div>
            </div>
            </div>

            <!-- Roles Tab -->
            <div id="content-roles" class="tab-content hidden space-y-5" data-settings-content="roles">
            <div>
                <p class="text-xs uppercase tracking-wide text-indigo-500 font-semibold">Role & Permission Management</p>
                <h2 class="text-base font-semibold text-gray-900">Kelola role dan permission</h2>
            </div>

                    @can('manage-roles')
            <div class="app-card bg-gray-50 border-gray-200 space-y-4">
                <div>
                    <p class="text-xs uppercase tracking-wide text-indigo-500 font-semibold">Buat Role Baru</p>
                    <h3 class="text-sm font-semibold text-gray-900">Tambah role baru</h3>
                </div>
                <form action="{{ route('settings.create-role') }}" method="POST" class="space-y-4">
                            @csrf
                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Nama Role</label>
                                <input type="text" name="name"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white"
                                       placeholder="Masukkan nama role" required>
                            </div>

                    <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Permissions</label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 max-h-60 overflow-y-auto border border-gray-200 rounded-xl p-3 bg-white">
                                    @foreach($permissions as $permission)
                            <label class="flex items-center space-x-2 cursor-pointer hover:bg-gray-50 p-2 rounded-lg">
                                        <input type="checkbox" name="permissions[]" value="{{ $permission->name }}"
                                       class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                <span class="text-xs text-gray-700">{{ $permission->name }}</span>
                                    </label>
                                    @endforeach
                                </div>
                            </div>

                    <div>
                        <button type="submit" class="bg-gradient-to-r from-indigo-600 to-indigo-700 text-white px-5 py-3 rounded-xl hover:shadow-lg transition text-sm font-semibold">
                                    <i class="fas fa-plus mr-2"></i>Buat Role
                                </button>
                            </div>
                        </form>
                    </div>
                    @endcan

                    <!-- Roles List -->
            <div class="space-y-3">
                    <div>
                    <p class="text-xs uppercase tracking-wide text-indigo-500 font-semibold">Daftar Role</p>
                    <h3 class="text-sm font-semibold text-gray-900">Role yang tersedia</h3>
                </div>
                <div class="space-y-2">
                            @foreach($roles as $role)
                    <div class="app-card border border-gray-200 space-y-3">
                                <div class="flex justify-between items-start">
                                    <div>
                                <h4 class="text-sm font-semibold text-gray-900">{{ ucfirst($role->name) }}</h4>
                                <p class="text-xs text-gray-500">{{ $role->permissions->count() }} permissions</p>
                                    </div>
                                    @can('manage-roles')
                            <div class="inline-flex gap-2">
                                        <button onclick="editRole('{{ $role->id }}', '{{ $role->name }}', {{ $role->permissions->pluck('name')->toJson() }})"
                                        class="text-blue-600 hover:text-blue-900 transition"
                                                title="Edit Role">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button onclick="deleteRole('{{ $role->id }}', '{{ $role->name }}')"
                                        class="text-red-600 hover:text-red-900 transition"
                                                title="Delete Role">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                    @endcan
                                </div>
                        <div class="flex flex-wrap gap-1.5">
                                        @foreach($role->permissions as $permission)
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-blue-100 text-blue-800 border border-blue-200">
                                            {{ $permission->name }}
                                        </span>
                                        @endforeach
                                </div>
                            </div>
                            @endforeach
                    </div>
                </div>
            </div>


            <!-- Company Profile Tab -->
            <div id="content-company" class="tab-content hidden space-y-5" data-settings-content="company">
            <div>
                <p class="text-xs uppercase tracking-wide text-indigo-500 font-semibold">Profil Perusahaan</p>
                <h2 class="text-base font-semibold text-gray-900">Kelola informasi perusahaan</h2>
            </div>

            <form action="{{ route('settings.update-company-profile') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                        @csrf
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Nama Perusahaan (Utama)</label>
                                <input type="text" name="nama_perusahaan" value="{{ $companyProfile->nama_perusahaan ?? '' }}"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white" required>
                                <p class="text-xs text-gray-500 mt-1">Nama yang akan digunakan di sistem</p>
                            </div>
                            <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Email Support</label>
                                <input type="email" name="email_support" value="{{ $companyProfile->email_support ?? '' }}"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white" required>
                            </div>
                        </div>

                        <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Nama Lengkap Perusahaan</label>
                            <input type="text" name="nama_lengkap_perusahaan" value="{{ $companyProfile->nama_lengkap_perusahaan ?? '' }}"
                           class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white"
                                   placeholder="Contoh: Baraya Citra Mandiri">
                            <p class="text-xs text-gray-500 mt-1">Nama lengkap untuk dokumen resmi dan tampilan</p>
                        </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Inisial Perusahaan</label>
                                <input type="text" name="inisial_perusahaan" value="{{ $companyProfile->inisial_perusahaan ?? '' }}"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white"
                                       placeholder="Contoh: ANDRI" maxlength="10">
                                <p class="text-xs text-gray-500 mt-1">Inisial untuk logo dan branding (auto-generate jika kosong)</p>
                            </div>
                            <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Prefix Kode Pembayaran</label>
                                <input type="text" name="payment_code_prefix" value="{{ $companyProfile->payment_code_prefix ?? 'PAY' }}"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white"
                                       maxlength="3" placeholder="PAY" required>
                                <p class="text-xs text-gray-500 mt-1">Maksimal 3 karakter (contoh: PAY, INV, BIL)</p>
                            </div>
                        </div>

                        <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Alamat</label>
                            <textarea name="alamat" rows="3"
                              class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white" required>{{ $companyProfile->alamat ?? '' }}</textarea>
                        </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">Nomor Kontak</label>
                                <input type="text" name="nomor_kontak" value="{{ $companyProfile->nomor_kontak ?? '' }}"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white" required>
                            </div>
                            <div>
                        <label class="block text-sm font-semibold text-gray-700 mb-2">WhatsApp</label>
                                <input type="text" name="whatsapp" value="{{ $companyProfile->whatsapp ?? '' }}"
                               class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white">
                            </div>
                        </div>

                        <!-- Payment Methods Section -->
                        <div class="mt-6 pt-6 border-t border-gray-200">
                            <div class="mb-4">
                                <p class="text-xs uppercase tracking-wide text-indigo-500 font-semibold">Metode Pembayaran</p>
                                <h3 class="text-base font-semibold text-gray-900">Kelola informasi metode pembayaran</h3>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        <i class="fas fa-mobile-alt mr-2 text-indigo-500"></i>Nomor DANA
                                    </label>
                                    <input type="text" name="dana_phone" value="{{ $companyProfile->dana_phone ?? '' }}"
                                           class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white"
                                           placeholder="+62 877-2666-1964">
                                    <p class="text-xs text-gray-500 mt-1">Nomor telepon untuk pembayaran via DANA</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        <i class="fas fa-university mr-2 text-indigo-500"></i>No. Rekening Mandiri
                                    </label>
                                    <input type="text" name="mandiri_account" value="{{ $companyProfile->mandiri_account ?? '' }}"
                                           class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white"
                                           placeholder="1234567890">
                                    <p class="text-xs text-gray-500 mt-1">Nomor rekening Bank Mandiri</p>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-4">
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        <i class="fas fa-user mr-2 text-indigo-500"></i>Nama Rekening Mandiri
                                    </label>
                                    <input type="text" name="mandiri_account_name" value="{{ $companyProfile->mandiri_account_name ?? '' }}"
                                           class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white"
                                           placeholder="Nama Pemilik Rekening">
                                    <p class="text-xs text-gray-500 mt-1">Nama pemilik rekening Bank Mandiri</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">
                                        <i class="fab fa-whatsapp mr-2 text-indigo-500"></i>WhatsApp Pembayaran
                                    </label>
                                    <input type="text" name="payment_whatsapp" value="{{ $companyProfile->payment_whatsapp ?? '' }}"
                                           class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white"
                                           placeholder="+62 812-3456-7890">
                                    <p class="text-xs text-gray-500 mt-1">Nomor WhatsApp untuk kirim bukti pembayaran</p>
                                </div>
                            </div>
                        </div>

                        <!-- Pengaturan Pajak & Komponen Harga Section -->
                        <div class="mt-6 pt-6 border-t border-gray-200">
                            <div class="mb-4">
                                <p class="text-xs uppercase tracking-wide text-indigo-500 font-semibold">Pengaturan Pajak</p>
                                <h3 class="text-base font-semibold text-gray-900">Komponen Harga Paket (%)</h3>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">PPN (%)</label>
                                    <input type="number" step="0.01" name="ppn_persen" value="{{ $companyProfile->ppn_persen ?? '11.00' }}"
                                           class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white">
                                    <p class="text-xs text-gray-500 mt-1">Pajak Pertambahan Nilai</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">BHP (%)</label>
                                    <input type="number" step="0.01" name="bhp_persen" value="{{ $companyProfile->bhp_persen ?? '0.50' }}"
                                           class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white">
                                    <p class="text-xs text-gray-500 mt-1">Biaya Hak Penggunaan</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">USO (%)</label>
                                    <input type="number" step="0.01" name="uso_persen" value="{{ $companyProfile->uso_persen ?? '1.25' }}"
                                           class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white">
                                    <p class="text-xs text-gray-500 mt-1">Universal Service Obligation</p>
                                </div>
                            </div>
                        </div>

                            <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Website</label>
                                <input type="url" name="website" value="{{ $companyProfile->website ?? '' }}"
                           class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white">
                        </div>

                        <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Logo Perusahaan</label>
                            <input type="file" name="logo" accept="image/*"
                           class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white">
                            @if($companyProfile && $companyProfile->logo_path)
                            <div class="mt-2">
                        <img src="{{ $companyProfile->logo_url }}?v={{ time() }}" alt="Current Logo" class="h-16 sm:h-20 w-auto object-contain border border-gray-200 rounded-xl p-2">
                            </div>
                            @endif
                        </div>

                        <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Deskripsi</label>
                            <textarea name="deskripsi" rows="4"
                              class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white">{{ $companyProfile->deskripsi ?? '' }}</textarea>
                        </div>

                <div class="inline-actions pt-4 border-t border-gray-200">
                    <button type="submit" class="flex-1 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white px-5 py-3 rounded-xl text-sm font-semibold hover:shadow-lg transition">
                                <i class="fas fa-save mr-2"></i>Simpan Profil Perusahaan
                            </button>
                        </div>
                    </form>
            </div>


            <!-- Audit Trail Tab -->
            @can('view-audit-trail')
            <div id="content-audit" class="tab-content hidden space-y-5" data-settings-content="audit">
                <div>
                    <p class="text-xs uppercase tracking-wide text-indigo-500 font-semibold">Audit Trail</p>
                    <h2 class="text-base font-semibold text-gray-900">Log aktivitas sistem</h2>
                </div>

                <div class="app-card space-y-4">
                    <a href="{{ route('audit-trails.index') }}"
                       class="inline-flex items-center justify-center px-5 py-3 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white rounded-xl hover:shadow-lg transition text-sm font-semibold">
                        <i class="fas fa-external-link-alt mr-2"></i>Buka Audit Trail
                    </a>
                </div>

                <div class="app-card space-y-4">
                    <div>
                        <p class="text-xs uppercase tracking-wide text-indigo-500 font-semibold">Informasi Audit Trail</p>
                        <h3 class="text-sm font-semibold text-gray-900">Tentang audit trail</h3>
                    </div>

                        <div class="bg-gray-50 border border-gray-100 rounded-xl px-4 py-3">
                            <h4 class="text-xs font-semibold text-gray-900 mb-2 flex items-center">
                                <i class="fas fa-eye mr-2 text-green-600"></i>Yang Dicatat
                            </h4>
                            <ul class="text-xs text-gray-600 space-y-1">
                                <li>• Perubahan data Pelanggan</li>
                                <li>• Perubahan data Pembayaran</li>
                                <li>• Perubahan data User</li>
                                <li>• Perubahan data Paket</li>
                            </ul>
                        </div>

                        <div class="bg-gray-50 border border-gray-100 rounded-xl px-4 py-3">
                            <h4 class="text-xs font-semibold text-gray-900 mb-2 flex items-center">
                                <i class="fas fa-shield-alt mr-2 text-purple-600"></i>Keamanan
                            </h4>
                            <ul class="text-xs text-gray-600 space-y-1">
                                <li>• IP Address tercatat</li>
                                <li>• User Agent tercatat</li>
                                <li>• Timestamp lengkap</li>
                                <li>• Old & New Values</li>
                            </ul>
                        </div>
                    </div>

                    <div class="p-3 bg-blue-50 border border-blue-200 rounded-xl">
                        <div class="flex items-start gap-2">
                            <i class="fas fa-lightbulb text-blue-600 mt-0.5"></i>
                            <div>
                                <h4 class="text-xs font-semibold text-blue-900 mb-1">Tips</h4>
                                <p class="text-xs text-blue-800">
                                    Audit Trail membantu melacak semua perubahan data dalam sistem.
                                    Klik tombol "Buka Audit Trail" di atas untuk melihat log lengkap aktivitas sistem.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            @endcan

            <!-- Telegram Settings Tab -->
            <div id="content-telegram" class="tab-content hidden space-y-6" data-settings-content="telegram">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-4 border-b border-gray-100">
                    <div>
                        <p class="text-xs uppercase tracking-wide text-indigo-500 font-semibold">Bot Telegram</p>
                        <h2 class="text-base font-semibold text-gray-900">Pengaturan Operasional & Notifikasi Telegram</h2>
                        <p class="text-xs text-gray-500 mt-0.5">
                            Token bot dan webhook secret tetap tersimpan aman di file <code>.env</code> server dan tidak disimpan ke database.
                        </p>
                    </div>
                    <span class="self-start sm:self-center inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold {{ $telegramSettings['is_enabled'] ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-700' }}">
                        <span class="w-2 h-2 rounded-full mr-1.5 {{ $telegramSettings['is_enabled'] ? 'bg-emerald-500' : 'bg-gray-400' }}"></span>
                        {{ $telegramSettings['is_enabled'] ? 'Bot Aktif' : 'Bot Nonaktif' }}
                    </span>
                </div>

                @if(!($telegramSchemaReady ?? true))
                    <div class="bg-amber-50 border border-amber-200 text-amber-900 px-4 py-3.5 rounded-xl text-xs space-y-1">
                        <p class="font-semibold"><i class="fas fa-database mr-1.5"></i>Migrasi Database Telegram Belum Dijalankan</p>
                        <p>Kolom <code>users.telegram_chat_id</code> atau tabel <code>telegram_settings</code> belum ada di database aktif. Jalankan <code>php artisan migrate</code> agar fitur penautan dan penyimpanan pengaturan Telegram aktif.</p>
                    </div>
                @endif

                @if(session('success'))
                    <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl text-sm">
                        <i class="fas fa-check-circle mr-2"></i>{{ session('success') }}
                    </div>
                @endif
                @if(session('error'))
                    <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-xl text-sm">
                        <i class="fas fa-exclamation-triangle mr-2"></i>{{ session('error') }}
                    </div>
                @endif

                <!-- Status Kredensial .env & Aksi Webhook/Test -->
                <div class="bg-gray-50 border border-gray-200 rounded-2xl p-4 sm:p-5 space-y-4">
                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                        <div class="space-y-1">
                            <h3 class="text-sm font-semibold text-gray-900">Status Kredensial Environment (.env)</h3>
                            <p class="text-xs text-gray-600 break-all">
                                URL Webhook: <code class="bg-white px-2 py-0.5 rounded border border-gray-200 text-indigo-700">{{ $telegramEnvStatus['webhook_url'] }}</code>
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold {{ $telegramEnvStatus['has_bot_token'] ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                <i class="fas {{ $telegramEnvStatus['has_bot_token'] ? 'fa-check-circle' : 'fa-times-circle' }} mr-1.5"></i>
                                TELEGRAM_BOT_TOKEN: {{ $telegramEnvStatus['has_bot_token'] ? 'Terpasang' : 'Kosong' }}
                            </span>
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold {{ $telegramEnvStatus['has_webhook_secret'] ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                <i class="fas {{ $telegramEnvStatus['has_webhook_secret'] ? 'fa-shield-alt' : 'fa-exclamation-circle' }} mr-1.5"></i>
                                WEBHOOK_SECRET: {{ $telegramEnvStatus['has_webhook_secret'] ? 'Terpasang' : 'Kosong' }}
                            </span>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2.5 pt-3 border-t border-gray-200">
                        <form action="{{ route('settings.telegram.test') }}" method="POST">
                            @csrf
                            <button type="submit" class="inline-flex items-center bg-indigo-600 text-white px-4 py-2.5 rounded-xl text-xs font-semibold hover:bg-indigo-700 shadow-sm transition">
                                <i class="fas fa-plug mr-1.5"></i>Test Koneksi Bot (getMe)
                            </button>
                        </form>
                        <form action="{{ route('settings.telegram.webhook.sync') }}" method="POST">
                            @csrf
                            <button type="submit" class="inline-flex items-center bg-emerald-600 text-white px-4 py-2.5 rounded-xl text-xs font-semibold hover:bg-emerald-700 shadow-sm transition">
                                <i class="fas fa-link mr-1.5"></i>Pasang Webhook
                            </button>
                        </form>
                        <form action="{{ route('settings.telegram.webhook.delete') }}" method="POST">
                            @csrf
                            <button type="submit" class="inline-flex items-center bg-amber-50 text-amber-800 border border-amber-200 px-4 py-2.5 rounded-xl text-xs font-semibold hover:bg-amber-100 transition">
                                <i class="fas fa-unlink mr-1.5"></i>Hapus Webhook (Polling)
                            </button>
                        </form>
                        <a href="{{ route('telegram.link') }}" class="inline-flex items-center bg-white text-gray-700 border border-gray-300 px-4 py-2.5 rounded-xl text-xs font-semibold hover:bg-gray-50 transition">
                            <i class="fas fa-qrcode mr-1.5"></i>Buat Kode /link Akun Saya
                        </a>
                    </div>
                </div>

                <!-- Form Pengaturan Operasional Telegram -->
                <form action="{{ route('settings.telegram.update') }}" method="POST" class="space-y-6 bg-white border border-gray-200 rounded-2xl p-4 sm:p-6">
                    @csrf
                    @method('PUT')

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-stretch">
                        <label class="flex items-center justify-between gap-4 border border-gray-200 rounded-xl p-4 bg-gray-50 cursor-pointer hover:bg-gray-100/70 transition">
                            <div>
                                <p class="text-sm font-semibold text-gray-900">Aktifkan Alert & Kontrol Telegram</p>
                                <p class="text-xs text-gray-500 mt-0.5">Matikan sementara seluruh notifikasi keluar saat maintenance</p>
                            </div>
                            <input type="checkbox" name="is_enabled" value="1" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 h-5 w-5 flex-shrink-0"
                                   {{ old('is_enabled', $telegramSettings['is_enabled']) ? 'checked' : '' }}>
                        </label>

                        <div class="border border-gray-200 rounded-xl p-4 bg-gray-50">
                            <label class="block text-xs font-semibold text-gray-700 mb-1.5">Mode Transport Bot</label>
                            <select name="mode" class="w-full px-3.5 py-2.5 border border-gray-200 rounded-xl text-sm font-medium bg-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                                <option value="webhook" {{ old('mode', $telegramSettings['mode']) === 'webhook' ? 'selected' : '' }}>Webhook (Server dengan HTTPS Publik)</option>
                                <option value="polling" {{ old('mode', $telegramSettings['mode']) === 'polling' ? 'selected' : '' }}>Polling (php artisan telegram:poll via Supervisor)</option>
                            </select>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <h3 class="text-xs uppercase tracking-wide text-indigo-500 font-semibold">Threshold Anti-Spam, Anti-Flap & Keamanan</h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1.5">Cooldown Alert (detik)</label>
                                <input type="number" min="0" max="86400" name="alert_cooldown_seconds"
                                       value="{{ old('alert_cooldown_seconds', $telegramSettings['alert_cooldown_seconds']) }}"
                                       class="w-full px-3.5 py-2.5 border border-gray-200 rounded-xl text-sm bg-gray-50 focus:bg-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1.5">Anti-Flap ONU/OLT (jumlah poll)</label>
                                <input type="number" min="1" max="20" name="alert_anti_flap_polls"
                                       value="{{ old('alert_anti_flap_polls', $telegramSettings['alert_anti_flap_polls']) }}"
                                       class="w-full px-3.5 py-2.5 border border-gray-200 rounded-xl text-sm bg-gray-50 focus:bg-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1.5">Anti-Flap Minimum Durasi (menit)</label>
                                <input type="number" min="0" max="120" name="alert_anti_flap_minutes"
                                       value="{{ old('alert_anti_flap_minutes', $telegramSettings['alert_anti_flap_minutes']) }}"
                                       class="w-full px-3.5 py-2.5 border border-gray-200 rounded-xl text-sm bg-gray-50 focus:bg-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1.5">Kegagalan MikroTik Beruntun (DOWN)</label>
                                <input type="number" min="1" max="20" name="mikrotik_down_consecutive_failures"
                                       value="{{ old('mikrotik_down_consecutive_failures', $telegramSettings['mikrotik_down_consecutive_failures']) }}"
                                       class="w-full px-3.5 py-2.5 border border-gray-200 rounded-xl text-sm bg-gray-50 focus:bg-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1.5">Ambang Gangguan Massal (ONU)</label>
                                <input type="number" min="2" max="100" name="mass_outage_threshold"
                                       value="{{ old('mass_outage_threshold', $telegramSettings['mass_outage_threshold']) }}"
                                       class="w-full px-3.5 py-2.5 border border-gray-200 rounded-xl text-sm bg-gray-50 focus:bg-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1.5">Window Gangguan Massal (detik)</label>
                                <input type="number" min="10" max="3600" name="mass_outage_window_seconds"
                                       value="{{ old('mass_outage_window_seconds', $telegramSettings['mass_outage_window_seconds']) }}"
                                       class="w-full px-3.5 py-2.5 border border-gray-200 rounded-xl text-sm bg-gray-50 focus:bg-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1.5">Batas Aksi Isolir/Unisolir per Jam</label>
                                <input type="number" min="1" max="200" name="action_rate_limit_per_hour"
                                       value="{{ old('action_rate_limit_per_hour', $telegramSettings['action_rate_limit_per_hour']) }}"
                                       class="w-full px-3.5 py-2.5 border border-gray-200 rounded-xl text-sm bg-gray-50 focus:bg-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1.5">Masa Berlaku Konfirmasi (detik)</label>
                                <input type="number" min="15" max="600" name="confirmation_ttl_seconds"
                                       value="{{ old('confirmation_ttl_seconds', $telegramSettings['confirmation_ttl_seconds']) }}"
                                       class="w-full px-3.5 py-2.5 border border-gray-200 rounded-xl text-sm bg-gray-50 focus:bg-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-gray-700 mb-1.5">Masa Berlaku Kode /link (menit)</label>
                                <input type="number" min="1" max="60" name="link_token_ttl_minutes"
                                       value="{{ old('link_token_ttl_minutes', $telegramSettings['link_token_ttl_minutes']) }}"
                                       class="w-full px-3.5 py-2.5 border border-gray-200 rounded-xl text-sm bg-gray-50 focus:bg-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                            </div>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <h3 class="text-xs uppercase tracking-wide text-indigo-500 font-semibold">Kategori Notifikasi Keluar</h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                            @php
                                $toggleItems = [
                                    'notify_onu_alerts' => 'ONU Down / LOS / Dying Gasp & Mass Outage',
                                    'notify_olt_alerts' => 'OLT Unreachable & Pemulihan',
                                    'notify_mikrotik_health' => 'Kesehatan Router MikroTik (DOWN / UP)',
                                    'notify_payment_proof' => 'Bukti Pembayaran Pelanggan Masuk',
                                    'notify_overdue_summary' => 'Ringkasan Harian Tagihan Overdue',
                                    'notify_isolir_events' => 'Hasil Isolir & Alert Batas Auto-Isolir',
                                ];
                            @endphp
                            @foreach($toggleItems as $field => $label)
                                <label class="flex items-center gap-3 border border-gray-200 rounded-xl p-3.5 bg-gray-50/70 cursor-pointer hover:bg-indigo-50/40 hover:border-indigo-200 transition">
                                    <input type="checkbox" name="{{ $field }}" value="1"
                                           class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 h-4 w-4 flex-shrink-0"
                                           {{ old($field, $telegramSettings[$field]) ? 'checked' : '' }}>
                                    <span class="text-xs font-medium text-gray-700 leading-snug">{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div class="pt-4 border-t border-gray-200 flex justify-end">
                        <button type="submit" class="w-full sm:w-auto bg-gradient-to-r from-indigo-600 to-indigo-700 text-white px-6 py-3 rounded-xl text-sm font-semibold hover:shadow-lg transition">
                            <i class="fas fa-save mr-2"></i>Simpan Pengaturan Telegram
                        </button>
                    </div>
                </form>

                <!-- Daftar Akun Admin yang Sudah Tertaut -->
                <div class="bg-white border border-gray-200 rounded-2xl p-4 sm:p-6 space-y-4">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-900">Akun Admin / Operator Tertaut ({{ $telegramLinkedUsers->count() }})</h3>
                        <p class="text-xs text-gray-500 mt-0.5">Hanya akun aktif terhubung dengan permission sesuai yang dapat menerima alert atau menjalankan perintah bot.</p>
                    </div>

                    @if($telegramLinkedUsers->isEmpty())
                        <div class="rounded-xl border border-dashed border-gray-200 bg-gray-50 px-4 py-5 text-center text-xs text-gray-500">
                            Belum ada akun yang terhubung ke Telegram. Klik <strong>Buat Kode /link Akun Saya</strong> di atas untuk menautkan akun.
                        </div>
                    @else
                        <div class="overflow-x-auto rounded-xl border border-gray-200">
                            <table class="min-w-full text-xs divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-2.5 text-left font-semibold text-gray-600">Nama</th>
                                        <th class="px-4 py-2.5 text-left font-semibold text-gray-600">Role</th>
                                        <th class="px-4 py-2.5 text-left font-semibold text-gray-600">Chat ID</th>
                                        <th class="px-4 py-2.5 text-left font-semibold text-gray-600">Tertaut Pada</th>
                                        <th class="px-4 py-2.5 text-right font-semibold text-gray-600">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 bg-white">
                                    @foreach($telegramLinkedUsers as $linkedUser)
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-4 py-2.5 font-medium text-gray-900">{{ $linkedUser->name }}</td>
                                            <td class="px-4 py-2.5 text-gray-600">
                                                <span class="inline-flex px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 font-semibold">{{ $linkedUser->role }}</span>
                                            </td>
                                            <td class="px-4 py-2.5 font-mono text-gray-700">{{ $linkedUser->telegram_chat_id }}</td>
                                            <td class="px-4 py-2.5 text-gray-500">
                                                {{ $linkedUser->telegram_linked_at ? $linkedUser->telegram_linked_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB' : '-' }}
                                            </td>
                                            <td class="px-4 py-2.5 text-right">
                                                <form action="{{ route('settings.telegram.unlink-user', $linkedUser) }}" method="POST" class="inline">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="text-rose-600 hover:text-rose-800 font-semibold">Putuskan</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Billing Settings Tab -->
            <div id="content-billing" class="tab-content hidden space-y-6" data-settings-content="billing">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <p class="text-xs uppercase tracking-wide text-emerald-600 font-semibold">Otomasi Billing</p>
                        <h2 class="text-base font-semibold text-gray-900">Pengaturan Generate Tagihan Bulanan</h2>
                        <p class="text-xs text-gray-500 mt-1">Atur jadwal penerbitan tagihan otomatis dan aturan penagihan untuk pelanggan baru.</p>
                    </div>
                    <form action="{{ route('settings.billing.run-now') }}" method="POST">
                        @csrf
                        <button type="submit"
                                class="inline-flex items-center px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs sm:text-sm font-semibold shadow-sm transition">
                            <i class="fas fa-play mr-2"></i>Generate Tagihan Sekarang
                        </button>
                    </form>
                </div>

                @if(empty($billingSchemaReady))
                    <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs sm:text-sm text-amber-800">
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        Tabel <code>billing_settings</code> belum tersedia di database. Jalankan <code>php artisan migrate</code> agar pengaturan dapat disimpan.
                    </div>
                @endif

                <form action="{{ route('settings.billing.update') }}" method="POST" class="space-y-5">
                    @csrf
                    @method('PUT')

                    <div class="rounded-2xl border border-gray-200 bg-gray-50/70 p-4 sm:p-5 space-y-4">
                        <label class="flex items-start gap-3 cursor-pointer">
                            <input type="checkbox"
                                   id="billing_auto_generate_enabled"
                                   name="auto_generate_enabled"
                                   value="1"
                                   class="mt-1 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500"
                                   @checked($billingSettings['auto_generate_enabled'] ?? true)>
                            <div>
                                <span class="block text-sm font-semibold text-gray-900">Aktifkan Auto-Generate Tagihan (Cronjob)</span>
                                <span class="block text-xs text-gray-500 mt-0.5">Saat aktif, scheduler harian otomatis menerbitkan tagihan pada jam yang ditentukan sesuai mode yang dipilih tanpa duplikasi.</span>
                            </div>
                        </label>

                        <div id="billing-disabled-notice"
                             class="{{ ($billingSettings['auto_generate_enabled'] ?? true) ? 'hidden' : '' }} rounded-xl border border-slate-200 bg-white px-4 py-3 text-xs text-slate-600">
                            <i class="fas fa-pause-circle mr-1.5 text-slate-400"></i>
                            Auto-generate via cronjob sedang <strong>nonaktif</strong>. Tagihan hanya akan dibuat saat Anda klik tombol <strong>Generate Tagihan Sekarang</strong> atau dari menu Pembayaran.
                        </div>

                        <div id="billing-schedule-options"
                             class="grid grid-cols-1 md:grid-cols-3 gap-4 pt-2 transition-opacity duration-150 {{ ($billingSettings['auto_generate_enabled'] ?? true) ? '' : 'opacity-60' }}">
                            <div>
                                <label for="billing_generation_mode" class="block text-sm font-semibold text-gray-700 mb-2">
                                    Mode Penerbitan Tagihan
                                </label>
                                <select id="billing_generation_mode"
                                        name="generation_mode"
                                        class="w-full px-4 py-3 border border-gray-200 rounded-xl bg-white text-sm font-medium focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
                                    <option value="monthly_first" @selected(($billingSettings['generation_mode'] ?? 'monthly_first') === 'monthly_first')>
                                        Serentak Awal Bulan (Semua Pelanggan Aktif)
                                    </option>
                                    <option value="per_payment_date" @selected(($billingSettings['generation_mode'] ?? 'monthly_first') === 'per_payment_date')>
                                        Bertahap Sesuai Tanggal Bayar Pelanggan
                                    </option>
                                </select>
                                <p id="billing-mode-hint-monthly"
                                   class="text-xs text-gray-500 mt-1.5 {{ ($billingSettings['generation_mode'] ?? 'monthly_first') === 'monthly_first' ? '' : 'hidden' }}">
                                    Semua pelanggan aktif langsung dibuatkan tagihan bulan berjalan mulai tanggal terbit bulanan.
                                </p>
                                <p id="billing-mode-hint-per-date"
                                   class="text-xs text-gray-500 mt-1.5 {{ ($billingSettings['generation_mode'] ?? 'monthly_first') === 'per_payment_date' ? '' : 'hidden' }}">
                                    Tagihan terbit bertahap setiap hari saat memasuki <code>tanggal_pembayaran</code> masing-masing pelanggan (aman untuk tgl 29–31 di Februari).
                                </p>
                            </div>

                            <div>
                                <label for="billing_generate_time" class="block text-sm font-semibold text-gray-700 mb-2">
                                    Jam Eksekusi Otomatis (WIB)
                                </label>
                                <input type="time"
                                       id="billing_generate_time"
                                       name="generate_time"
                                       value="{{ old('generate_time', $billingSettings['generate_time'] ?? '08:00') }}"
                                       class="w-full px-4 py-3 border border-gray-200 rounded-xl bg-white text-sm font-medium focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"
                                       required>
                                <p class="text-xs text-gray-500 mt-1.5">Format 24 jam (WIB, default 08:00). Berlaku untuk mode Serentak maupun Bertahap.</p>
                            </div>

                            <div id="billing-monthly-day-group"
                                 class="{{ ($billingSettings['generation_mode'] ?? 'monthly_first') === 'monthly_first' ? '' : 'hidden' }}">
                                <label for="billing_monthly_generate_day" class="block text-sm font-semibold text-gray-700 mb-2">
                                    Tanggal Terbit Bulanan
                                </label>
                                <input type="number"
                                       id="billing_monthly_generate_day"
                                       name="monthly_generate_day"
                                       min="1"
                                       max="28"
                                       value="{{ old('monthly_generate_day', $billingSettings['monthly_generate_day'] ?? 1) }}"
                                       class="w-full px-4 py-3 border border-gray-200 rounded-xl bg-white text-sm font-medium focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"
                                       @required(($billingSettings['generation_mode'] ?? 'monthly_first') === 'monthly_first')>
                                <p class="text-xs text-gray-500 mt-1.5">Nilai 1–28 (default: 1). Jika cron sempat terlewat pada tanggal tsb, hari berikutnya otomatis catch-up.</p>
                            </div>

                            <div id="billing-per-date-info"
                                 class="{{ ($billingSettings['generation_mode'] ?? 'monthly_first') === 'per_payment_date' ? '' : 'hidden' }} rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 text-xs text-emerald-900 flex items-start gap-2.5">
                                <i class="fas fa-calendar-check text-emerald-600 mt-0.5"></i>
                                <div>
                                    <p class="font-semibold">Mengikuti Tanggal Bayar per Pelanggan</p>
                                    <p class="mt-1 text-emerald-800">Tidak perlu tanggal terbit global. Scheduler berjalan setiap hari pada jam eksekusi di atas dan hanya menerbitkan tagihan pelanggan yang tanggal bayarnya sudah tiba.</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-gray-200 bg-white p-4 sm:p-5 space-y-4">
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900">Aturan Pelanggan Baru</h3>
                            <p class="text-xs text-gray-500 mt-0.5">Menentukan apakah pelanggan yang <code>tanggal_mulai</code>-nya di bulan berjalan langsung ditagih paket bulan ini atau mulai bulan depan.</p>
                        </div>

                        <label class="flex items-start gap-3 cursor-pointer">
                            <input type="checkbox"
                                   id="bill_new_customer_immediately"
                                   name="bill_new_customer_immediately"
                                   value="1"
                                   class="mt-1 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500"
                                   @checked($billingSettings['bill_new_customer_immediately'] ?? false)>
                            <div>
                                <span class="block text-sm font-semibold text-gray-900">Tagih Pelanggan Baru di Bulan Pemasangan (Prabayar)</span>
                                <span class="block text-xs text-gray-500 mt-0.5">
                                    Jika <strong>nonaktif (Pascabayar — rekomendasi default)</strong>, pelanggan yang baru mulai bulan ini tidak ditagih bulan ini dan baru mulai ditagih bulan berikutnya.
                                </span>
                            </div>
                        </label>

                        <div id="billing-cutoff-day-group"
                             class="max-w-md {{ ($billingSettings['bill_new_customer_immediately'] ?? false) ? '' : 'hidden' }}">
                            <label for="new_customer_cutoff_day" class="block text-sm font-semibold text-gray-700 mb-2">
                                Batas Tanggal Pemasangan / Cutoff Day (Opsional, 1–31)
                            </label>
                            <input type="number"
                                   id="new_customer_cutoff_day"
                                   name="new_customer_cutoff_day"
                                   min="1"
                                   max="31"
                                   placeholder="Kosongkan jika tanpa batas"
                                   value="{{ old('new_customer_cutoff_day', $billingSettings['new_customer_cutoff_day'] ?? '') }}"
                                   class="w-full px-4 py-3 border border-gray-200 rounded-xl bg-gray-50 focus:bg-white text-sm font-medium focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
                            <p class="text-xs text-gray-500 mt-1.5">
                                Contoh: isi <strong>20</strong> agar pelanggan yang pasang tanggal 21–31 tidak kena tagihan penuh bulan ini (mulai ditagih bulan depan).
                            </p>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-gray-200 bg-white p-4 sm:p-5 space-y-3">
                        <label class="flex items-start gap-3 cursor-pointer">
                            <input type="checkbox"
                                   name="include_bayar_double"
                                   value="1"
                                   class="mt-1 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500"
                                   @checked($billingSettings['include_bayar_double'] ?? true)>
                            <div>
                                <span class="block text-sm font-semibold text-gray-900">Ikutkan Pelanggan Status "Bayar Double"</span>
                                <span class="block text-xs text-gray-500 mt-0.5">Selain status <code>aktif</code>, pelanggan berstatus <code>bayar double</code> juga ikut dibuatkan tagihan bulanan.</span>
                            </div>
                        </label>
                    </div>

                    <div class="rounded-2xl border border-rose-200 bg-rose-50/40 p-4 sm:p-5 space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-xs uppercase tracking-wide text-rose-600 font-semibold">Otomasi Isolir</p>
                                <h3 class="text-sm font-semibold text-gray-900">Auto-Isolir Pelanggan Menunggak (MikroTik)</h3>
                                <p class="text-xs text-gray-500 mt-0.5">Mengisolir PPPoE pelanggan secara otomatis jika tagihan <code>belum_bayar</code> melewati tanggal jatuh tempo + masa tenggang.</p>
                            </div>
                        </div>

                        <label class="flex items-start gap-3 cursor-pointer">
                            <input type="checkbox"
                                   id="billing_auto_isolir_enabled"
                                   name="auto_isolir_enabled"
                                   value="1"
                                   class="mt-1 rounded border-gray-300 text-rose-600 focus:ring-rose-500"
                                   @checked($billingSettings['auto_isolir_enabled'] ?? false)>
                            <div>
                                <span class="block text-sm font-semibold text-gray-900">Aktifkan Auto-Isolir Otomatis (Cronjob)</span>
                                <span class="block text-xs text-gray-500 mt-0.5">Jika nonaktif (default aman), job auto-isolir tidak akan memutus koneksi pelanggan mana pun.</span>
                            </div>
                        </label>

                        <div id="billing-isolir-disabled-notice"
                             class="{{ ($billingSettings['auto_isolir_enabled'] ?? false) ? 'hidden' : '' }} rounded-xl border border-slate-200 bg-white px-4 py-3 text-xs text-slate-600">
                            <i class="fas fa-shield-alt mr-1.5 text-slate-400"></i>
                            Auto-isolir sedang <strong>nonaktif</strong>. Isolir hanya dilakukan secara manual dari menu Pelanggan atau Bot Telegram.
                        </div>

                        <div id="billing-isolir-options"
                             class="{{ ($billingSettings['auto_isolir_enabled'] ?? false) ? '' : 'hidden' }} space-y-4 pt-1">
                            <label class="flex items-start gap-3 cursor-pointer rounded-xl border border-amber-200 bg-amber-50/70 p-3.5">
                                <input type="checkbox"
                                       id="billing_auto_isolir_dry_run"
                                       name="auto_isolir_dry_run"
                                       value="1"
                                       class="mt-1 rounded border-gray-300 text-amber-600 focus:ring-amber-500"
                                       @checked($billingSettings['auto_isolir_dry_run'] ?? true)>
                                <div>
                                    <span class="block text-sm font-semibold text-amber-900">Mode Simulasi / Dry-Run (Disarankan saat uji coba)</span>
                                    <span class="block text-xs text-amber-800 mt-0.5">Saat dicentang, sistem hanya mencatat daftar kandidat isolir tanpa mengeksekusi ke router MikroTik. Hapus centang jika siap isolir nyata.</span>
                                </div>
                            </label>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                <div>
                                    <label for="billing_auto_isolir_time" class="block text-sm font-semibold text-gray-700 mb-2">
                                        Jam Eksekusi Auto-Isolir (WIB)
                                    </label>
                                    <input type="time"
                                           id="billing_auto_isolir_time"
                                           name="auto_isolir_time"
                                           value="{{ old('auto_isolir_time', $billingSettings['auto_isolir_time'] ?? '09:30') }}"
                                           class="w-full px-4 py-3 border border-gray-200 rounded-xl bg-white text-sm font-medium focus:ring-2 focus:ring-rose-500 focus:border-rose-500">
                                    <p class="text-xs text-gray-500 mt-1.5">Default 09:30 WIB (setelah jam generate tagihan).</p>
                                </div>

                                <div>
                                    <label for="billing_auto_isolir_grace_days" class="block text-sm font-semibold text-gray-700 mb-2">
                                        Masa Tenggang / Grace Period (Hari)
                                    </label>
                                    <input type="number"
                                           id="billing_auto_isolir_grace_days"
                                           name="auto_isolir_grace_days"
                                           min="0"
                                           max="30"
                                           value="{{ old('auto_isolir_grace_days', $billingSettings['auto_isolir_grace_days'] ?? 3) }}"
                                           class="w-full px-4 py-3 border border-gray-200 rounded-xl bg-white text-sm font-medium focus:ring-2 focus:ring-rose-500 focus:border-rose-500">
                                    <p class="text-xs text-gray-500 mt-1.5">Hari toleransi setelah tanggal jatuh tempo (0–30, default 3 hari).</p>
                                </div>

                                <div>
                                    <label for="billing_auto_isolir_max_per_run" class="block text-sm font-semibold text-gray-700 mb-2">
                                        Batas Maksimal per Eksekusi
                                    </label>
                                    <input type="number"
                                           id="billing_auto_isolir_max_per_run"
                                           name="auto_isolir_max_per_run"
                                           min="1"
                                           max="500"
                                           value="{{ old('auto_isolir_max_per_run', $billingSettings['auto_isolir_max_per_run'] ?? 20) }}"
                                           class="w-full px-4 py-3 border border-gray-200 rounded-xl bg-white text-sm font-medium focus:ring-2 focus:ring-rose-500 focus:border-rose-500">
                                    <p class="text-xs text-gray-500 mt-1.5">Pengaman anti-mass-isolir: jika kandidat melebihi angka ini, eksekusi dibatalkan & kirim alert.</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs text-slate-600 space-y-1.5">
                        <p class="font-semibold text-slate-800"><i class="fas fa-clock mr-1.5 text-slate-500"></i>Konfigurasi Cronjob Server (1 baris cukup untuk semua jadwal Laravel)</p>
                        <code class="block bg-slate-900 text-emerald-300 px-3 py-2 rounded-lg overflow-x-auto">* * * * * cd {{ base_path() }} &amp;&amp; php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</code>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit"
                                class="bg-gradient-to-r from-emerald-600 to-emerald-700 text-white px-6 py-3 rounded-xl text-sm font-semibold hover:shadow-lg transition">
                            <i class="fas fa-save mr-2"></i>Simpan Pengaturan Tagihan
                        </button>
                    </div>
                </form>
            </div>

            <!-- GenieACS (TR-069 / Remote ONT) Tab -->
            <div id="content-genieacs" class="tab-content hidden space-y-6" data-settings-content="genieacs">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <p class="text-xs uppercase tracking-wide text-teal-600 font-semibold">GenieACS (TR-069 / CWMP)</p>
                        <h2 class="text-base font-semibold text-gray-900">Pengaturan Integrasi Remote ONT & WiFi</h2>
                        <p class="text-xs text-gray-500 mt-1">URL NBI dan kredensial autentikasi GenieACS tersimpan aman di file <code>.env</code> server dan tidak disimpan di database.</p>
                    </div>
                    <div class="flex items-center gap-2">
                        @if(!empty($genieAcsEnvStatus['mock_mode']))
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">
                                <i class="fas fa-flask mr-1.5"></i>Mode Simulasi (Mock)
                            </span>
                        @else
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-teal-100 text-teal-800">
                                <i class="fas fa-satellite-dish mr-1.5"></i>Mode Live NBI API
                            </span>
                        @endif
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold {{ !empty($genieAcsSettings['is_enabled']) ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-600' }}">
                            <span class="w-2 h-2 rounded-full mr-1.5 {{ !empty($genieAcsSettings['is_enabled']) ? 'bg-emerald-500' : 'bg-gray-400' }}"></span>
                            {{ !empty($genieAcsSettings['is_enabled']) ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                </div>

                @if(empty($genieAcsEnvStatus['table_ready']))
                    <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-800">
                        <p class="font-semibold"><i class="fas fa-database mr-1.5"></i>Migrasi Database GenieACS Belum Dijalankan</p>
                        <p class="mt-1">Tabel <code>genieacs_settings</code> belum tersedia. Jalankan <code>php artisan migrate</code> agar pengaturan operasional dapat disimpan.</p>
                    </div>
                @endif

                @if(!empty($genieAcsEnvStatus['insecure_public_http']))
                    <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800">
                        <p class="font-semibold"><i class="fas fa-shield-alt mr-1.5"></i>Peringatan Keamanan NBI API</p>
                        <p class="mt-1"><code>GENIEACS_NBI_URL</code> memakai HTTP publik tanpa TLS. Disarankan menggunakan Nginx Reverse Proxy HTTPS + Basic/Bearer Auth + IP Whitelist.</p>
                    </div>
                @endif

                <!-- Environment Status & Quick Actions -->
                <div class="rounded-2xl border border-gray-200 bg-gray-50/70 p-4 space-y-4">
                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                        <div class="space-y-1">
                            <p class="text-xs font-semibold text-gray-800">Status Koneksi Environment (<code>.env</code>)</p>
                            <p class="text-xs text-gray-600">
                                NBI URL: <code class="bg-white border border-gray-200 px-2 py-0.5 rounded">{{ $genieAcsEnvStatus['nbi_url'] ?: '(kosong)' }}</code>
                                · Auth: <strong class="uppercase">{{ $genieAcsEnvStatus['auth_type'] ?? 'none' }}</strong>
                                @if(($genieAcsEnvStatus['auth_type'] ?? 'none') !== 'none')
                                    ({{ !empty($genieAcsEnvStatus['auth_configured']) ? 'Terpasang' : 'Belum Lengkap' }})
                                @endif
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2 text-xs">
                            <span class="px-2.5 py-1 rounded-lg bg-white border border-gray-200 text-gray-700 font-semibold">
                                ONT ACS: {{ $genieAcsStats['devices_count'] ?? 0 }}
                            </span>
                            <span class="px-2.5 py-1 rounded-lg bg-teal-50 border border-teal-200 text-teal-700 font-semibold">
                                Hybrid OLT+ACS: {{ $genieAcsStats['hybrid_count'] ?? 0 }}
                            </span>
                            <span class="px-2.5 py-1 rounded-lg bg-indigo-50 border border-indigo-200 text-indigo-700 font-semibold">
                                Riwayat Task: {{ $genieAcsStats['tasks_count'] ?? 0 }}
                            </span>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <form action="{{ route('settings.genieacs.test') }}" method="POST">
                            @csrf
                            <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition">
                                <i class="fas fa-plug mr-1.5"></i>Test Koneksi GenieACS
                            </button>
                        </form>
                        <form action="{{ route('settings.genieacs.sync') }}" method="POST">
                            @csrf
                            <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold transition">
                                <i class="fas fa-sync mr-1.5"></i>Sync Perangkat Sekarang
                            </button>
                        </form>
                        <a href="{{ route('onus.index') }}" class="px-4 py-2 rounded-xl bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-xs font-semibold transition">
                            <i class="fas fa-list mr-1.5"></i>Buka All ONUs
                        </a>
                    </div>
                </div>

                <!-- Operational Settings Form -->
                <form action="{{ route('settings.genieacs.update') }}" method="POST" class="space-y-5">
                    @csrf
                    @method('PUT')

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <label class="flex items-start justify-between gap-3 p-4 rounded-2xl border border-gray-200 bg-white cursor-pointer">
                            <div>
                                <p class="text-sm font-semibold text-gray-900">Aktifkan Integrasi GenieACS</p>
                                <p class="text-xs text-gray-500 mt-0.5">Mengaktifkan sync perangkat & aksi remote ONT (WiFi, Summon, Reboot) di halaman All ONUs & Detail ONU.</p>
                            </div>
                            <input type="checkbox" name="is_enabled" value="1" {{ !empty($genieAcsSettings['is_enabled']) ? 'checked' : '' }} class="mt-1 h-4 w-4 rounded border-gray-300 text-teal-600 focus:ring-teal-500">
                        </label>

                        <label class="flex items-start justify-between gap-3 p-4 rounded-2xl border border-gray-200 bg-white cursor-pointer">
                            <div>
                                <p class="text-sm font-semibold text-gray-900">Auto-Sync Terjadwal</p>
                                <p class="text-xs text-gray-500 mt-0.5">Tarik data perangkat GenieACS secara berkala melalui Laravel Scheduler (<code>genieacs:sync</code>).</p>
                            </div>
                            <input type="checkbox" name="auto_sync_enabled" value="1" {{ !empty($genieAcsSettings['auto_sync_enabled']) ? 'checked' : '' }} class="mt-1 h-4 w-4 rounded border-gray-300 text-teal-600 focus:ring-teal-500">
                        </label>

                        <label class="flex items-start justify-between gap-3 p-4 rounded-2xl border border-gray-200 bg-white cursor-pointer">
                            <div>
                                <p class="text-sm font-semibold text-gray-900">Auto-Tautkan Pelanggan via PPPoE</p>
                                <p class="text-xs text-gray-500 mt-0.5">Jika ONT belum tertaut pelanggan, cocokkan otomatis username PPPoE WAN dari GenieACS dengan data pelanggan.</p>
                            </div>
                            <input type="checkbox" name="auto_link_by_pppoe" value="1" {{ !empty($genieAcsSettings['auto_link_by_pppoe']) ? 'checked' : '' }} class="mt-1 h-4 w-4 rounded border-gray-300 text-teal-600 focus:ring-teal-500">
                        </label>

                        <label class="flex items-start justify-between gap-3 p-4 rounded-2xl border border-gray-200 bg-white cursor-pointer">
                            <div>
                                <p class="text-sm font-semibold text-gray-900">Gunakan Connection Request (Real-Time)</p>
                                <p class="text-xs text-gray-500 mt-0.5">Langsung "colek" ONT saat ganti WiFi/Reboot. Jika tidak terjangkau, perintah otomatis masuk antrean (HTTP 202).</p>
                            </div>
                            <input type="checkbox" name="use_connection_request" value="1" {{ !empty($genieAcsSettings['use_connection_request']) ? 'checked' : '' }} class="mt-1 h-4 w-4 rounded border-gray-300 text-teal-600 focus:ring-teal-500">
                        </label>
                    </div>

                    <!-- Flexible PPPoE Write Toggle -->
                    <div class="rounded-2xl border border-amber-200 bg-amber-50/60 p-4">
                        <label class="flex items-start justify-between gap-3 cursor-pointer">
                            <div>
                                <p class="text-sm font-semibold text-amber-900">
                                    <i class="fas fa-exclamation-triangle mr-1.5 text-amber-600"></i>Izinkan Ubah Akun PPPoE WAN via GenieACS (Opsional)
                                </p>
                                <p class="text-xs text-amber-800 mt-1">
                                    Default <strong>nonaktif (Read-Only PPPoE)</strong> agar aman dari risiko modem putus koneksi jika salah ketik. Aktifkan kapan saja jika jaringan Anda memakai VLAN TR-069 terpisah atau membutuhkan edit PPPoE jarak jauh.
                                </p>
                            </div>
                            <input type="checkbox" name="allow_pppoe_write" value="1" {{ !empty($genieAcsSettings['allow_pppoe_write']) ? 'checked' : '' }} class="mt-1 h-4 w-4 rounded border-amber-400 text-amber-600 focus:ring-amber-500">
                        </label>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1.5">Interval Sync (menit)</label>
                            <input type="number" name="sync_interval_minutes" min="1" max="1440" value="{{ old('sync_interval_minutes', $genieAcsSettings['sync_interval_minutes'] ?? 15) }}" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl bg-white text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1.5">Batas Status Online ACS (menit)</label>
                            <input type="number" name="online_threshold_minutes" min="1" max="1440" value="{{ old('online_threshold_minutes', $genieAcsSettings['online_threshold_minutes'] ?? 15) }}" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl bg-white text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1.5">Default WLAN 2.4 GHz Index</label>
                            <input type="number" name="default_wlan_24_index" min="1" max="16" value="{{ old('default_wlan_24_index', $genieAcsSettings['default_wlan_24_index'] ?? 1) }}" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl bg-white text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1.5">Default WLAN 5 GHz Index</label>
                            <input type="number" name="default_wlan_5_index" min="1" max="16" value="{{ old('default_wlan_5_index', $genieAcsSettings['default_wlan_5_index'] ?? 5) }}" class="w-full px-3 py-2.5 border border-gray-200 rounded-xl bg-white text-sm">
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="bg-gradient-to-r from-emerald-600 to-emerald-700 text-white px-6 py-3 rounded-xl text-sm font-semibold hover:shadow-lg transition">
                            <i class="fas fa-save mr-2"></i>Simpan Pengaturan GenieACS
                        </button>
                    </div>
                </form>

                <!-- Quick Setup Guide -->
                <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-slate-700"><i class="fas fa-book mr-1.5 text-teal-600"></i>Panduan Cepat Setup Server GenieACS (.env)</p>
                        <p class="text-xs text-slate-600 mt-1">Jika server GenieACS sudah terpasang (panduan lengkap Docker Compose &amp; Nginx HTTPS ada di <code>backend/docs/genieacs/SETUP_GENIEACS.md</code>), ubah variabel berikut di <code>.env</code>:</p>
                    </div>
                    <pre class="rounded-xl p-3 text-xs overflow-x-auto font-mono leading-relaxed" style="background-color:#0f172a;color:#86efac;">GENIEACS_ENABLED=true
GENIEACS_MOCK_MODE=false
GENIEACS_NBI_URL=https://acs-api.domainkamu.com
GENIEACS_AUTH_TYPE=bearer
GENIEACS_AUTH_TOKEN=ISI_TOKEN_NGINX_REVERSE_PROXY_ANDA</pre>
                    <p class="text-[11px] text-slate-500">Setelah ubah <code>.env</code>, jalankan <code>php artisan config:clear</code> lalu cek status lewat tombol <strong>Test Koneksi GenieACS</strong> atau perintah <code>php artisan genieacs:doctor</code>.</p>
                </div>
            </div>
        </div>
    </div>
</div> <!-- end settings tabs wrapper -->

<!-- Edit Role Modal -->
<div id="editRoleModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden z-50">
    <div class="flex items-center justify-center min-h-screen p-4">
        <div class="app-card max-w-2xl w-full max-h-[90vh] overflow-y-auto space-y-4">
            <div>
                <p class="text-xs uppercase tracking-wide text-indigo-500 font-semibold">Edit Role</p>
                <h3 class="text-base font-semibold text-gray-900">Perbarui role</h3>
            </div>
            <form id="editRoleForm" method="POST" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Nama Role</label>
                    <input type="text" id="editRoleName" name="name"
                           class="w-full px-4 py-3 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 transition duration-200 text-sm font-medium bg-gray-50 focus:bg-white"
                           required>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Permissions</label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 max-h-60 overflow-y-auto border border-gray-200 rounded-xl p-3 bg-white">
                        @foreach($permissions as $permission)
                        <label class="flex items-center space-x-2 cursor-pointer hover:bg-gray-50 p-2 rounded-lg">
                            <input type="checkbox" name="permissions[]" value="{{ $permission->name }}"
                                   class="edit-permission-checkbox rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            <span class="text-xs text-gray-700">{{ $permission->name }}</span>
                        </label>
                        @endforeach
                    </div>
                </div>

                <div class="inline-actions pt-4 border-t border-gray-200">
                    <button type="button" onclick="closeEditRoleModal()"
                            class="flex-1 border border-gray-200 text-gray-700 px-5 py-3 rounded-xl text-sm font-semibold hover:bg-gray-50 transition text-center">
                        Batal
                    </button>
                    <button type="submit" class="flex-1 bg-gradient-to-r from-indigo-600 to-indigo-700 text-white px-5 py-3 rounded-xl text-sm font-semibold hover:shadow-lg transition">
                        <i class="fas fa-save mr-2"></i>Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.tab-button {
    @apply px-2 sm:px-3 py-2 text-xs sm:text-sm font-medium text-gray-500 border-b-2 border-transparent hover:text-gray-700 hover:border-gray-300 transition-all duration-200 whitespace-nowrap relative;
}

.tab-button.active {
    @apply text-blue-600 border-blue-600 font-semibold bg-blue-50;
    position: relative;
}

.tab-button.active::before {
    content: '';
    position: absolute;
    bottom: -2px;
    left: 50%;
    transform: translateX(-50%);
    width: 30px;
    height: 3px;
    background: linear-gradient(90deg, #3b82f6, #1d4ed8);
    border-radius: 2px;
    box-shadow: 0 2px 4px rgba(59, 130, 246, 0.3);
}

.tab-button-mobile {
    @apply bg-white border border-gray-200 rounded-xl hover:shadow-md transition-all duration-200;
    min-width: 70px;
}

.tab-button-mobile.active {
    @apply bg-indigo-50 border-indigo-200 shadow-md;
    position: relative;
}

.tab-button-mobile.active::before {
    content: '';
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    height: 2px;
    background: linear-gradient(90deg, #6366f1, #4f46e5);
    border-radius: 0 0 12px 12px;
}

.tab-button-mobile.active .w-8,
.tab-button-mobile.active .w-10 {
    @apply bg-indigo-100;
}

.tab-button-mobile.active .fas {
    @apply text-indigo-600;
}

.tab-button-mobile.active span {
    @apply text-indigo-600 font-semibold;
}

.tab-button-mobile:hover:not(.active) {
    @apply border-gray-300 bg-gray-50;
}

.tab-button-mobile:hover:not(.active) .w-8,
.tab-button-mobile:hover:not(.active) .w-10 {
    @apply bg-gray-200;
}

.tab-button-mobile:hover:not(.active) .fas {
    @apply text-gray-700;
}

.tab-scroll::-webkit-scrollbar {
    height: 4px;
}

.tab-scroll::-webkit-scrollbar-track {
    background: #e2e8f0;
    border-radius: 999px;
}

.tab-scroll::-webkit-scrollbar-thumb {
    background: linear-gradient(90deg, #6366f1, #4f46e5);
    border-radius: 999px;
}

.tab-scroll-indicator {
    padding-top: 0.35rem;
}

/* Hide scrollbar for mobile tabs */
.scrollbar-hide {
    -ms-overflow-style: none;
    scrollbar-width: none;
}

.scrollbar-hide::-webkit-scrollbar {
    display: none;
}

.tab-content {
    @apply transition duration-150;
    display: block;
    min-height: 200px;
    position: relative;
    width: 100%;
}

.tab-content.hidden {
    display: none !important;
    visibility: hidden !important;
    opacity: 0 !important;
    height: 0 !important;
    max-height: 0 !important;
    overflow: hidden !important;
    pointer-events: none !important;
    margin: 0 !important;
    padding: 0 !important;
}

.tab-content:not(.hidden) {
    position: relative !important;
    width: 100% !important;
    display: block !important;
    visibility: visible !important;
    opacity: 1 !important;
    height: auto !important;
    overflow: visible !important;
    min-height: 200px !important;
    pointer-events: auto !important;
}

#settings-tab-content-wrapper {
    position: relative;
    min-height: 220px;
    overflow: visible;
    width: 100%;
    display: block;
}

#settings-tab-content-wrapper > .tab-content {
    width: 100%;
    box-sizing: border-box;
}

/* Mobile responsive adjustments */
@media (max-width: 640px) {
    .tab-button {
        @apply px-2 py-1 text-xs;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const tabButtons = Array.from(document.querySelectorAll('[data-settings-tab]'));
    const tabContents = Array.from(document.querySelectorAll('[data-settings-content]'));

    if (!tabButtons.length || !tabContents.length) {
        return;
    }

    const validTabs = tabContents.map(el => el.dataset.settingsContent);
    const pickValid = value => (value && validTabs.includes(value)) ? value : null;
    const params = new URLSearchParams(window.location.search);
    const initialTab =
        pickValid(params.get('tab')) ||
        pickValid(window.location.hash.replace('#', '')) ||
        pickValid(localStorage.getItem('settingsActiveTab')) ||
        validTabs[0];

    const showTab = (tabName, { skipSave = false } = {}) => {
        if (!validTabs.includes(tabName)) {
            return;
        }

        const activeContent = tabContents.find(c => c.dataset.settingsContent === tabName);
        if (!activeContent) {
            return;
        }

        tabContents.forEach(content => {
            if (content !== activeContent) {
                content.classList.add('hidden');
                content.style.setProperty('display', 'none', 'important');
            }
        });

        activeContent.classList.remove('hidden');
        activeContent.style.setProperty('display', 'block', 'important');

        tabButtons.forEach(button => {
            const isActive = button.dataset.settingsTab === tabName;
            button.classList.toggle('active', isActive);
        });

        if (!skipSave) {
            localStorage.setItem('settingsActiveTab', tabName);
            window.location.hash = tabName;
        }
    };

    tabButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            showTab(this.dataset.settingsTab);
        });
    });

    showTab(initialTab, { skipSave: true });

    window.addEventListener('hashchange', function() {
        const hashTab = pickValid(window.location.hash.replace('#', ''));
        if (hashTab) {
            showTab(hashTab, { skipSave: true });
        }
    });

    // Dynamic Billing Settings form controls
    const billingAutoToggle = document.getElementById('billing_auto_generate_enabled');
    const billingDisabledNotice = document.getElementById('billing-disabled-notice');
    const billingScheduleOptions = document.getElementById('billing-schedule-options');
    const billingModeSelect = document.getElementById('billing_generation_mode');
    const billingMonthlyDayGroup = document.getElementById('billing-monthly-day-group');
    const billingMonthlyDayInput = document.getElementById('billing_monthly_generate_day');
    const billingPerDateInfo = document.getElementById('billing-per-date-info');
    const billingHintMonthly = document.getElementById('billing-mode-hint-monthly');
    const billingHintPerDate = document.getElementById('billing-mode-hint-per-date');
    const billingPrepaidToggle = document.getElementById('bill_new_customer_immediately');
    const billingCutoffGroup = document.getElementById('billing-cutoff-day-group');
    const billingIsolirToggle = document.getElementById('billing_auto_isolir_enabled');
    const billingIsolirDisabledNotice = document.getElementById('billing-isolir-disabled-notice');
    const billingIsolirOptions = document.getElementById('billing-isolir-options');

    const syncBillingFormVisibility = () => {
        if (billingAutoToggle && billingDisabledNotice && billingScheduleOptions) {
            const enabled = billingAutoToggle.checked;
            billingDisabledNotice.classList.toggle('hidden', enabled);
            billingScheduleOptions.classList.toggle('opacity-60', !enabled);
        }

        if (billingModeSelect && billingMonthlyDayGroup && billingPerDateInfo) {
            const isMonthly = billingModeSelect.value === 'monthly_first';
            billingMonthlyDayGroup.classList.toggle('hidden', !isMonthly);
            billingPerDateInfo.classList.toggle('hidden', isMonthly);
            if (billingHintMonthly) billingHintMonthly.classList.toggle('hidden', !isMonthly);
            if (billingHintPerDate) billingHintPerDate.classList.toggle('hidden', isMonthly);
            if (billingMonthlyDayInput) {
                billingMonthlyDayInput.required = isMonthly;
                if (!billingMonthlyDayInput.value) {
                    billingMonthlyDayInput.value = '1';
                }
            }
        }

        if (billingPrepaidToggle && billingCutoffGroup) {
            billingCutoffGroup.classList.toggle('hidden', !billingPrepaidToggle.checked);
        }

        if (billingIsolirToggle && billingIsolirDisabledNotice && billingIsolirOptions) {
            const isolirOn = billingIsolirToggle.checked;
            billingIsolirDisabledNotice.classList.toggle('hidden', isolirOn);
            billingIsolirOptions.classList.toggle('hidden', !isolirOn);
        }
    };

    billingAutoToggle?.addEventListener('change', syncBillingFormVisibility);
    billingModeSelect?.addEventListener('change', syncBillingFormVisibility);
    billingPrepaidToggle?.addEventListener('change', syncBillingFormVisibility);
    billingIsolirToggle?.addEventListener('change', syncBillingFormVisibility);
    syncBillingFormVisibility();
});

// Role management
function editRole(roleId, roleName, permissions) {
    // Set form action
    document.getElementById('editRoleForm').action = `/settings/roles/${roleId}`;

    // Set role name
    document.getElementById('editRoleName').value = roleName;

    // Clear all checkboxes first
    document.querySelectorAll('.edit-permission-checkbox').forEach(checkbox => {
        checkbox.checked = false;
    });

    // Check permissions that are assigned to this role
    permissions.forEach(permission => {
        const checkbox = document.querySelector(`.edit-permission-checkbox[value="${permission}"]`);
        if (checkbox) {
            checkbox.checked = true;
        }
    });

    // Show modal
    document.getElementById('editRoleModal').classList.remove('hidden');
}

function closeEditRoleModal() {
    document.getElementById('editRoleModal').classList.add('hidden');
}

function deleteRole(roleId, roleName) {
    Swal.fire({
        title: 'Konfirmasi Hapus',
        text: `Apakah Anda yakin ingin menghapus role "${roleName}"?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Ya, Hapus!',
        cancelButtonText: 'Batal'
    }).then((result) => {
        if (result.isConfirmed) {
            // Create form and submit
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = `/settings/roles/${roleId}`;

            const csrfToken = document.createElement('input');
            csrfToken.type = 'hidden';
            csrfToken.name = '_token';
            csrfToken.value = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            const methodField = document.createElement('input');
            methodField.type = 'hidden';
            methodField.name = '_method';
            methodField.value = 'DELETE';

            form.appendChild(csrfToken);
            form.appendChild(methodField);
            document.body.appendChild(form);
            form.submit();
        }
    });
}
</script>
@endsection

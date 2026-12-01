<x-filament-panels::page>
    @php
        $mails = $this->mails();
        $selected = $this->selectedMail();
        $messages = $this->inboxMessages();
        $viewed = $this->viewedMessage();
        $domains = $this->domains();
        $stats = $this->stats();

        $label = 'block text-sm font-medium text-gray-700 dark:text-gray-200';
        $input = 'block w-full rounded-lg border-gray-300 bg-white text-sm text-gray-900 shadow-sm transition focus:border-primary-500 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100';
        $btnPrimary = 'inline-flex items-center justify-center gap-1.5 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500';
        $btnSecondary = 'inline-flex items-center justify-center gap-1.5 rounded-lg bg-white px-3 py-2 text-sm font-medium text-gray-700 shadow-sm ring-1 ring-inset ring-gray-300 transition hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-200 dark:ring-gray-600 dark:hover:bg-gray-700';
        $btnDanger = 'inline-flex items-center justify-center gap-1.5 rounded-lg bg-danger-600 px-3 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-danger-700';
        $card = 'rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-white/10';
        $muted = 'text-sm text-gray-500 dark:text-gray-400';
    @endphp

    <div class="space-y-6">
        {{-- Stats --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="{{ $card }}">
                <p class="{{ $muted }}">Temp Mail Tersimpan</p>
                <p class="mt-1 text-2xl font-bold text-gray-900 dark:text-white">{{ $stats['mails'] }}</p>
            </div>
            <div class="{{ $card }}">
                <p class="{{ $muted }}">Pesan Masuk</p>
                <p class="mt-1 text-2xl font-bold text-gray-900 dark:text-white">{{ $stats['messages'] }}</p>
            </div>
            <div class="{{ $card }}">
                <p class="{{ $muted }}">Inbox Aktif</p>
                <p class="mt-1 truncate text-lg font-bold text-gray-900 dark:text-white">{{ $selected?->email ?? '-' }}</p>
            </div>
        </div>

        {{-- Generate --}}
        <div class="{{ $card }}">
            <h2 class="text-base font-semibold text-gray-900 dark:text-white">Generate Temp Mail</h2>
            <p class="mt-1 {{ $muted }}">
                Bikin alamat email sekali pakai. Email masuk (OTP/kode verifikasi) otomatis muncul di inbox.
                Domain diatur di <code class="rounded bg-gray-100 px-1 dark:bg-gray-900">TEMPMAIL_DOMAINS</code> (.env).
            </p>

            <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-12">
                <div class="md:col-span-4">
                    <label class="{{ $label }}">Username</label>
                    <div class="mt-1 flex gap-2">
                        <input type="text" wire:model.live.debounce.500ms="username" placeholder="budi.pratama42" class="{{ $input }}">
                        <button type="button" wire:click="randomUsername" class="{{ $btnSecondary }}" title="Random username">🎲</button>
                    </div>
                    <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">Kosongkan = auto generate</p>
                    @error('username')
                        <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="md:col-span-3">
                    <label class="{{ $label }}">Domain</label>
                    <select wire:model.live="domain" class="{{ $input }} mt-1">
                        @forelse ($domains as $domain)
                            <option value="{{ $domain }}">{{ $domain }}</option>
                        @empty
                            <option value="">— belum ada domain, isi TEMPMAIL_DOMAINS —</option>
                        @endforelse
                    </select>
                    @error('domain')
                        <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </div>

                <div class="md:col-span-3">
                    <label class="{{ $label }}">Keterangan</label>
                    <input type="text" wire:model.live.debounce.500ms="keterangan" placeholder="buat daftar CapCut" class="{{ $input }} mt-1">
                </div>

                <div class="flex items-end md:col-span-2">
                    <button type="button" wire:click="generate" wire:loading.attr="disabled" class="{{ $btnPrimary }} w-full">
                        <span wire:loading.remove wire:target="generate">Generate</span>
                        <span wire:loading wire:target="generate">Proses...</span>
                    </button>
                </div>
            </div>
        </div>

        {{-- List + Inbox --}}
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-12">
            {{-- Daftar temp mail --}}
            <div class="{{ $card }} lg:col-span-5">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Daftar Temp Mail</h2>
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari email..." class="{{ $input }} max-w-[180px] py-1.5 text-xs">
                </div>

                <div class="mt-3 max-h-[520px] divide-y divide-gray-200 overflow-y-auto dark:divide-gray-700">
                    @forelse ($mails as $mail)
                        <div wire:key="mail-{{ $mail->id }}"
                             class="flex items-start justify-between gap-2 py-2.5 {{ $selected && $selected->id === $mail->id ? 'rounded-lg bg-primary-50 px-2 dark:bg-primary-500/10' : '' }}">
                            <button type="button" wire:click="selectMail({{ $mail->id }})" class="min-w-0 flex-1 text-left">
                                <span class="block truncate text-sm font-medium text-gray-900 dark:text-gray-100">{{ $mail->email }}</span>
                                <span class="mt-0.5 block truncate text-xs text-gray-500 dark:text-gray-400">
                                    {{ $mail->keterangan ?: 'Tanpa keterangan' }}
                                </span>
                            </button>

                            <div class="flex shrink-0 items-center gap-1">
                                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                                    {{ $mail->messages_count }}
                                </span>
                                <button type="button"
                                        x-data="{ copied: false }"
                                        @click="navigator.clipboard.writeText(@js($mail->email)); copied = true; setTimeout(() => copied = false, 1200)"
                                        class="rounded p-1.5 text-gray-400 hover:bg-gray-100 hover:text-gray-600 dark:hover:bg-gray-700"
                                        title="Copy email">
                                    <span x-show="!copied">📋</span>
                                    <span x-show="copied" x-cloak>✅</span>
                                </button>
                                <button type="button" wire:click="deleteMail({{ $mail->id }})"
                                        wire:confirm="Yakin hapus {{ $mail->email }}? Semua pesannya ikut terhapus."
                                        class="rounded p-1.5 text-gray-400 hover:bg-danger-50 hover:text-danger-600 dark:hover:bg-danger-500/10"
                                        title="Hapus">
                                    🗑️
                                </button>
                            </div>
                        </div>
                    @empty
                        <p class="py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                            @if ($search !== '')
                                Tidak ada temp mail yang cocok dengan "{{ $search }}".
                            @else
                                Belum ada temp mail. Generate dulu di atas.
                            @endif
                        </p>
                    @endforelse
                </div>

                @if ($mails->total() > \App\Filament\Pages\TempMail::PER_PAGE_OPTIONS[0])
                    <x-filament::pagination
                        :paginator="$mails"
                        :page-options="\App\Filament\Pages\TempMail::PER_PAGE_OPTIONS"
                        current-page-option-property="perPage"
                        class="mt-3 border-t border-gray-200 pt-3 dark:border-gray-700"
                    />
                @endif
            </div>

            {{-- Inbox --}}
            <div class="{{ $card }} lg:col-span-7">
                @if ($selected)
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="{{ $muted }}">Inbox aktif (auto refresh 10 detik)</p>
                            <div class="mt-1 flex items-center gap-2">
                                <span class="truncate text-base font-bold text-gray-900 dark:text-white">{{ $selected->email }}</span>
                                <button type="button"
                                        x-data="{ copied: false }"
                                        @click="navigator.clipboard.writeText(@js($selected->email)); copied = true; setTimeout(() => copied = false, 1200)"
                                        class="rounded p-1 text-gray-400 hover:text-gray-600 dark:hover:text-gray-200"
                                        title="Copy email">
                                    <span x-show="!copied">📋</span>
                                    <span x-show="copied" x-cloak>✅</span>
                                </button>
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <button type="button" wire:click="openSaveModal" class="{{ $btnSecondary }}">💾 Simpan ke Email</button>
                            <button type="button" wire:click="openManualModal" class="{{ $btnSecondary }}">✉️ Tambah Pesan</button>
                            <button type="button" wire:click="closeInbox" class="{{ $btnSecondary }}">Tutup</button>
                        </div>
                    </div>

                    <div wire:poll.10s="refreshMessages" class="mt-4 max-h-[460px] divide-y divide-gray-200 overflow-y-auto dark:divide-gray-700">
                        @forelse ($messages as $message)
                            <button wire:key="message-{{ $message->id }}" type="button" wire:click="viewMessage({{ $message->id }})"
                                    class="flex w-full items-start justify-between gap-2 py-3 text-left hover:bg-gray-50 dark:hover:bg-gray-700/40">
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-medium text-gray-900 dark:text-gray-100">
                                        {{ $message->subject ?: '(Tanpa subject)' }}
                                    </span>
                                    <span class="mt-0.5 block truncate text-xs text-gray-500 dark:text-gray-400">
                                        Dari: {{ $message->sender }}
                                    </span>
                                    <span class="mt-0.5 line-clamp-2 block text-xs text-gray-400 dark:text-gray-500">
                                        {{ \Illuminate\Support\Str::limit($message->display_body, 120) }}
                                    </span>
                                </span>
                                <span class="shrink-0 text-xs text-gray-400 dark:text-gray-500">
                                    {{ optional($message->received_at)->format('d/m H:i') }}
                                </span>
                            </button>
                        @empty
                            <div class="py-12 text-center">
                                <p class="text-sm text-gray-500 dark:text-gray-400">Inbox masih kosong.</p>
                                <p class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                                    Pakai alamat ini buat daftar app — OTP masuk otomatis ke sini.
                                </p>
                            </div>
                        @endforelse
                    </div>
                @else
                    <div class="py-16 text-center">
                        <p class="text-sm text-gray-500 dark:text-gray-400">Pilih temp mail di kiri buat lihat isi inbox.</p>
                    </div>
                @endif
            </div>
        </div>

        {{-- Modal: baca pesan --}}
        @if ($viewed)
            <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-gray-900/50 p-4 sm:items-center">
                <div class="w-full max-w-2xl rounded-xl bg-white shadow-xl dark:bg-gray-800">
                    <div class="flex items-start justify-between gap-3 border-b border-gray-200 p-4 dark:border-gray-700">
                        <div class="min-w-0">
                            <h3 class="text-base font-semibold text-gray-900 dark:text-white">{{ $viewed->subject ?: '(Tanpa subject)' }}</h3>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                Dari: {{ $viewed->sender }} • {{ optional($viewed->received_at)->format('d/m/Y H:i') }}
                            </p>
                        </div>
                        <button type="button" wire:click="closeMessage" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200">✕</button>
                    </div>

                    <pre class="max-h-[50vh] overflow-auto whitespace-pre-wrap break-words p-4 text-sm text-gray-800 dark:text-gray-200">{{ $viewed->display_body }}</pre>

                    <div class="flex justify-between gap-2 border-t border-gray-200 p-4 dark:border-gray-700">
                        <button type="button" wire:click="deleteMessage({{ $viewed->id }})" wire:confirm="Hapus pesan ini?" class="{{ $btnDanger }}">Hapus Pesan</button>
                        <button type="button" wire:click="closeMessage" class="{{ $btnSecondary }}">Tutup</button>
                    </div>
                </div>
            </div>
        @endif

        {{-- Modal: simpan ke Email --}}
        @if ($showSaveModal)
            <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-gray-900/50 p-4 sm:items-center">
                <div class="w-full max-w-md rounded-xl bg-white p-4 shadow-xl dark:bg-gray-800">
                    <h3 class="text-base font-semibold text-gray-900 dark:text-white">Simpan ke Menu Email</h3>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        {{ $selected?->email }} — password disimpan terenkripsi.
                    </p>

                    <div class="mt-4 space-y-3">
                        <div>
                            <label class="{{ $label }}">Password akun</label>
                            <input type="text" wire:model.live.debounce.300ms="savePassword" class="{{ $input }} mt-1" placeholder="password akun app">
                            @error('savePassword')
                                <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label class="{{ $label }}">Keterangan</label>
                            <input type="text" wire:model.live.debounce.300ms="saveKeterangan" class="{{ $input }} mt-1" placeholder="Email utama">
                        </div>
                    </div>

                    <div class="mt-4 flex justify-end gap-2">
                        <button type="button" wire:click="closeSaveModal" class="{{ $btnSecondary }}">Batal</button>
                        <button type="button" wire:click="saveToEmail" class="{{ $btnPrimary }}">Simpan</button>
                    </div>
                </div>
            </div>
        @endif

        {{-- Modal: tambah pesan manual --}}
        @if ($showManualModal)
            <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-gray-900/50 p-4 sm:items-center">
                <div class="w-full max-w-md rounded-xl bg-white p-4 shadow-xl dark:bg-gray-800">
                    <h3 class="text-base font-semibold text-gray-900 dark:text-white">Tambah Pesan Manual</h3>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        Buat testing / catat OTP yang dikirim manual ke {{ $selected?->email }}.
                    </p>

                    <div class="mt-4 space-y-3">
                        <div>
                            <label class="{{ $label }}">Dari (sender)</label>
                            <input type="text" wire:model.live.debounce.300ms="manualSender" class="{{ $input }} mt-1" placeholder="noreply@spotify.com">
                            @error('manualSender')
                                <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label class="{{ $label }}">Subject</label>
                            <input type="text" wire:model.live.debounce.300ms="manualSubject" class="{{ $input }} mt-1" placeholder="Kode verifikasi kamu">
                        </div>
                        <div>
                            <label class="{{ $label }}">Isi pesan</label>
                            <textarea wire:model.live.debounce.300ms="manualBody" rows="4" class="{{ $input }} mt-1" placeholder="Kode OTP: 123456"></textarea>
                        </div>
                    </div>

                    <div class="mt-4 flex justify-end gap-2">
                        <button type="button" wire:click="closeManualModal" class="{{ $btnSecondary }}">Batal</button>
                        <button type="button" wire:click="addManualMessage" class="{{ $btnPrimary }}">Tambah</button>
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>

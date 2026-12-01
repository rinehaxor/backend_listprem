<?php

namespace App\Filament\Pages;

use App\Models\TempMail as TempMailModel;
use App\Models\TempMailMessage;
use App\Services\TempMailService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\WithPagination;

class TempMail extends Page
{
    use WithPagination;

    /**
     * Pilihan jumlah temp mail per halaman di daftar
     */
    public const PER_PAGE_OPTIONS = [10, 25, 50];

    protected static ?string $navigationIcon = 'heroicon-o-at-symbol';

    protected static ?string $navigationLabel = 'Temp Mail';

    protected static ?string $title = 'Temp Mail';

    protected static ?int $navigationSort = 4;

    protected static string $view = 'filament.pages.temp-mail';

    // ---- Form generate ----
    public string $username = '';

    public string $domain = '';

    public string $keterangan = '';

    public string $search = '';

    public int $perPage = 10;

    // ---- Inbox aktif ----
    public ?int $selectedId = null;

    public ?int $viewMessageId = null;

    // ---- Modal simpan ke Email ----
    public bool $showSaveModal = false;

    public string $savePassword = '';

    public string $saveKeterangan = '';

    // ---- Modal tambah pesan manual ----
    public bool $showManualModal = false;

    public string $manualSender = '';

    public string $manualSubject = '';

    public string $manualBody = '';

    public function mount(): void
    {
        $this->domain = app(TempMailService::class)->domains()[0] ?? '';
    }

    /**
     * Domain tersedia buat dropdown
     */
    public function domains(): array
    {
        return app(TempMailService::class)->domains();
    }

    /**
     * Query daftar temp mail (terbaru dulu), sudah terfilter pencarian
     */
    protected function mailsQuery(): Builder
    {
        return TempMailModel::query()
            ->when($this->search !== '', function ($query) {
                $query->where(function ($query) {
                    $query->where('email', 'like', '%' . $this->search . '%')
                        ->orWhere('keterangan', 'like', '%' . $this->search . '%');
                });
            });
    }

    /**
     * Daftar temp mail per halaman + jumlah pesan
     */
    public function mails(): LengthAwarePaginator
    {
        return $this->mailsQuery()
            ->withCount('messages')
            ->latest('id')
            ->paginate($this->perPage());
    }

    /**
     * Angka di kartu statistik: total keseluruhan, tidak terpengaruh
     * halaman maupun pencarian.
     *
     * @return array{mails: int, messages: int}
     */
    public function stats(): array
    {
        return [
            'mails' => TempMailModel::count(),
            'messages' => TempMailMessage::count(),
        ];
    }

    /**
     * perPage datang dari dropdown di browser, jadi jangan dipercaya mentah
     */
    protected function perPage(): int
    {
        return in_array($this->perPage, self::PER_PAGE_OPTIONS, true)
            ? $this->perPage
            : self::PER_PAGE_OPTIONS[0];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    /**
     * Temp mail yang sedang dibuka inbox-nya
     */
    public function selectedMail(): ?TempMailModel
    {
        if (!$this->selectedId) {
            return null;
        }

        return TempMailModel::withCount('messages')->find($this->selectedId);
    }

    /**
     * Isi inbox temp mail aktif
     */
    public function inboxMessages(): Collection
    {
        if (!$this->selectedId) {
            return new Collection();
        }

        return TempMailMessage::where('temp_mail_id', $this->selectedId)
            ->latest('received_at')
            ->latest('id')
            ->limit(50)
            ->get();
    }

    /**
     * Pesan yang sedang dibaca
     */
    public function viewedMessage(): ?TempMailMessage
    {
        if (!$this->viewMessageId) {
            return null;
        }

        return TempMailMessage::find($this->viewMessageId);
    }

    public function generate(): void
    {
        $validated = $this->validate([
            'username' => ['nullable', 'string', 'max:255', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'domain' => ['required', 'string', 'max:255'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        $domains = app(TempMailService::class)->domains();

        if (!in_array($validated['domain'], $domains, true)) {
            $this->addError('domain', 'Domain tidak valid.');

            return;
        }

        $tempMail = app(TempMailService::class)->generate(
            username: $validated['username'] !== '' ? $validated['username'] : null,
            domain: $validated['domain'],
            keterangan: $validated['keterangan'] !== '' ? $validated['keterangan'] : null,
            sourceUser: auth()->user()?->name,
        );

        $this->reset(['username', 'keterangan']);
        $this->resetPage();
        $this->selectedId = $tempMail->id;
        $this->viewMessageId = null;

        Notification::make()
            ->title('Temp mail dibuat')
            ->body($tempMail->email)
            ->success()
            ->send();
    }

    public function randomUsername(): void
    {
        $this->username = app(TempMailService::class)->randomUsername();
    }

    public function selectMail(int $id): void
    {
        $this->selectedId = $id;
        $this->viewMessageId = null;
    }

    public function closeInbox(): void
    {
        $this->selectedId = null;
        $this->viewMessageId = null;
    }

    /**
     * Dipanggil wire:poll — render ulang otomatis ambil pesan terbaru
     */
    public function refreshMessages(): void
    {
        //
    }

    public function viewMessage(int $id): void
    {
        $this->viewMessageId = $id;
    }

    public function closeMessage(): void
    {
        $this->viewMessageId = null;
    }

    public function deleteMessage(int $id): void
    {
        TempMailMessage::findOrFail($id)->delete();

        if ($this->viewMessageId === $id) {
            $this->viewMessageId = null;
        }

        Notification::make()->title('Pesan dihapus')->success()->send();
    }

    public function deleteMail(int $id): void
    {
        $mail = TempMailModel::findOrFail($id);
        $email = $mail->email;

        app(TempMailService::class)->destroy($mail);

        if ($this->selectedId === $id) {
            $this->closeInbox();
        }

        // Hapus satu-satunya item di halaman terakhir -> mundur satu halaman,
        // jangan tinggalkan user di halaman kosong.
        $lastPage = max(1, (int) ceil($this->mailsQuery()->count() / $this->perPage()));

        if ($this->getPage() > $lastPage) {
            $this->setPage($lastPage);
        }

        Notification::make()
            ->title('Temp mail dihapus')
            ->body($email)
            ->success()
            ->send();
    }

    public function openSaveModal(): void
    {
        $mail = $this->selectedMail();

        if (!$mail) {
            return;
        }

        $this->savePassword = '';
        $this->saveKeterangan = $mail->keterangan ?? '';
        $this->showSaveModal = true;
    }

    public function closeSaveModal(): void
    {
        $this->showSaveModal = false;
        $this->reset(['savePassword', 'saveKeterangan']);
        $this->resetValidation(['savePassword', 'saveKeterangan']);
    }

    public function saveToEmail(): void
    {
        $validated = $this->validate([
            'savePassword' => ['required', 'string', 'max:255'],
            'saveKeterangan' => ['nullable', 'string', 'max:255'],
        ]);

        $mail = $this->selectedMail();

        if (!$mail) {
            $this->showSaveModal = false;

            return;
        }

        $email = app(TempMailService::class)->saveToEmail(
            $mail,
            $validated['savePassword'],
            $validated['saveKeterangan'] !== '' ? $validated['saveKeterangan'] : null,
        );

        $this->closeSaveModal();

        Notification::make()
            ->title('Tersimpan ke menu Email')
            ->body($email->akun)
            ->success()
            ->send();
    }

    public function openManualModal(): void
    {
        $this->reset(['manualSender', 'manualSubject', 'manualBody']);
        $this->resetValidation(['manualSender', 'manualSubject', 'manualBody']);
        $this->showManualModal = true;
    }

    public function closeManualModal(): void
    {
        $this->showManualModal = false;
        $this->reset(['manualSender', 'manualSubject', 'manualBody']);
        $this->resetValidation(['manualSender', 'manualSubject', 'manualBody']);
    }

    public function addManualMessage(): void
    {
        $validated = $this->validate([
            'manualSender' => ['required', 'string', 'max:255'],
            'manualSubject' => ['nullable', 'string', 'max:255'],
            'manualBody' => ['nullable', 'string'],
        ]);

        $mail = $this->selectedMail();

        if (!$mail) {
            $this->showManualModal = false;

            return;
        }

        app(TempMailService::class)->addMessage($mail, [
            'sender' => $validated['manualSender'],
            'subject' => $validated['manualSubject'] !== '' ? $validated['manualSubject'] : null,
            'text_body' => $validated['manualBody'] !== '' ? $validated['manualBody'] : null,
        ]);

        $this->closeManualModal();

        Notification::make()->title('Pesan ditambahkan')->success()->send();
    }
}

<?php

namespace App\Livewire\Help;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
class Index extends Component
{
    /** @var array<int, string> */
    private const ALLOWED_TABS = ['flow', 'tc', 'vendor', 'faq'];

    #[Url]
    public string $tab = 'flow'; // 'flow', 'tc', 'vendor', 'faq'

    public function mount(): void
    {
        if (! in_array($this->tab, self::ALLOWED_TABS, true)) {
            $this->tab = 'flow';
        }

        if (request()->missing('tab') && Auth::user()?->isVendor()) {
            $this->tab = 'vendor';
        }
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, self::ALLOWED_TABS, true)) {
            $this->tab = $tab;
        }
    }

    public function render(): View
    {
        $user = Auth::user();

        return view('livewire.help.index', [
            'currentUser' => $user,
            'isVendor' => $user?->isVendor(),
        ]);
    }
}

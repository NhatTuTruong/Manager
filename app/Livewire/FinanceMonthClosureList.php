<?php

namespace App\Livewire;

use App\Services\FinanceMonthService;
use DomainException;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class FinanceMonthClosureList extends Component
{
    public int $page = 1;

    public function reopen(string $month): void
    {
        try {
            app(FinanceMonthService::class)->reopen($month);
        } catch (DomainException) {
            return;
        }

        $this->dispatch('finance-month-reopened');
        $this->clampPage();
    }

    public function gotoPage(int $page): void
    {
        $this->page = max(1, $page);
        $this->clampPage();
    }

    public function render(): View
    {
        $listing = app(FinanceMonthService::class)->closurePage($this->page);

        $this->page = $listing['page'];

        return view('livewire.finance-month-closure-list', [
            'rows' => $listing['rows'],
            'lastPage' => $listing['last_page'],
            'total' => $listing['total'],
            'pageNumbers' => $this->pageNumbers($listing['page'], $listing['last_page']),
        ]);
    }

    private function clampPage(): void
    {
        $listing = app(FinanceMonthService::class)->closurePage($this->page);
        $this->page = $listing['page'];
    }

    /**
     * @return list<int>
     */
    private function pageNumbers(int $page, int $lastPage): array
    {
        if ($lastPage <= 1) {
            return [];
        }

        $start = max(1, $page - 2);
        $end = min($lastPage, $start + 4);
        $start = max(1, $end - 4);

        return range($start, $end);
    }
}

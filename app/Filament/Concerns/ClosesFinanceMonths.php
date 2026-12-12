<?php

namespace App\Filament\Concerns;

use App\Models\User;
use App\Services\FinanceMonthService;
use DomainException;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;

trait ClosesFinanceMonths
{
    /**
     * @return list<Action>
     */
    protected function financeMonthActions(): array
    {
        return [
            Action::make('closeFinanceMonth')
                ->label('Chốt tháng')
                ->modalDescription('Khóa hoa hồng, thanh toán và chi phí Ads của tháng đã kết thúc. Không thêm, sửa hoặc xóa cho đến khi mở lại.')
                ->visible(fn (): bool => $this->financeMonthActorIsAdmin())
                ->schema([$this->financeMonthInput()])
                ->action(function (array $data, FinanceMonthService $months): void {
                    try {
                        $months->close($data['month']);
                    } catch (DomainException $exception) {
                        Notification::make()->title($exception->getMessage())->warning()->send();

                        return;
                    }

                    Notification::make()->title('Đã chốt tháng')->success()->send();
                }),
            Action::make('financeMonthClosures')
                ->label('Danh sách chốt')
                ->modalHeading('Danh sách chốt')
                ->modalDescription('Các tháng đang khóa. Mở chốt để thêm, sửa hoặc xóa dữ liệu của tháng đó.')
                ->modalWidth(Width::ThreeExtraLarge)
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Đóng')
                ->visible(fn (): bool => $this->financeMonthActorIsAdmin())
                ->modalContent(fn (): View => view('filament.finance-month-closures')),
        ];
    }

    #[On('finance-month-reopened')]
    public function refreshAfterFinanceMonthReopened(): void {}

    private function financeMonthActorIsAdmin(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->isAdmin();
    }

    private function financeMonthInput(): TextInput
    {
        return TextInput::make('month')
            ->label('Tháng')
            ->type('month')
            ->default(now()->startOfMonth()->subMonth()->format('Y-m'))
            ->rule('date_format:Y-m')
            ->required();
    }
}

<?php

namespace App\Services;

use App\Models\GmailAccount;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class GmailMailer
{
    public function send(GmailAccount $account, string|array $to, string $subject, string $body): string
    {
        $recipients = PaymentReminderService::normalizeRecipients(is_array($to) ? $to : [$to]);

        if ($recipients === []) {
            throw new RuntimeException('Thiếu email người nhận.');
        }
        $password = (string) $account->app_password;

        if (blank($password)) {
            throw new RuntimeException('Thiếu mật khẩu ứng dụng Gmail. Hãy cập nhật hộp thư trong menu Kết nối Gmail.');
        }

        $mailer = 'gmail_smtp_'.$account->id;

        config([
            "mail.mailers.{$mailer}" => $this->mailerConfig($account->email, $password),
        ]);

        Mail::purge($mailer);

        try {
            Mail::mailer($mailer)->raw($body, function ($message) use ($account, $recipients, $subject): void {
                $message
                    ->from($account->email, $account->name ?: (string) config('app.name'))
                    ->to($recipients)
                    ->subject($subject);
            });
        } catch (Throwable $exception) {
            $account->forceFill([
                'last_error' => $exception->getMessage(),
            ])->save();

            throw $exception;
        }

        $account->forceFill([
            'last_used_at' => now(),
            'last_error' => null,
            'is_active' => true,
        ])->save();

        return '';
    }

    /**
     * @return array<string, mixed>
     */
    private function mailerConfig(string $username, string $password): array
    {
        if (app()->environment('testing')) {
            return [
                'transport' => 'array',
            ];
        }

        return [
            'transport' => 'smtp',
            'scheme' => null,
            'host' => 'smtp.gmail.com',
            'port' => 587,
            'encryption' => 'tls',
            'username' => $username,
            'password' => $password,
            'timeout' => 20,
        ];
    }
}

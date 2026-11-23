<?php

namespace App\Services;

use App\Enums\StoreStatus;
use App\Models\AffiliateNetwork;
use App\Models\Store;
use Illuminate\Support\Facades\Storage;

class StoreCsvService
{
    /**
     * @return array<int, string>
     */
    public function headers(): array
    {
        return [
            'name',
            'website',
            'affiliate_link',
            'network',
            'registration_email',
            'login_username',
            'commission_rate',
            'payment_term_days',
            'currency',
            'status',
            'next_payment_date',
            'notes',
        ];
    }

    public function importFromPath(string $absolutePath): int
    {
        $handle = fopen($absolutePath, 'r');

        if ($handle === false) {
            throw new \RuntimeException('Unable to read CSV file.');
        }

        $header = fgetcsv($handle);
        $count = 0;

        while (($row = fgetcsv($handle)) !== false) {
            if (count(array_filter($row, fn ($value) => $value !== null && $value !== '')) === 0) {
                continue;
            }

            $data = array_combine($header ?: $this->headers(), $row);
            $name = trim((string) ($data['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $networkName = trim((string) ($data['network'] ?? ''));
            $networkId = null;

            if ($networkName !== '') {
                $networkId = AffiliateNetwork::query()->firstOrCreate(
                    ['name' => $networkName],
                    ['is_active' => true],
                )->id;
            }

            $status = strtolower(trim((string) ($data['status'] ?? 'active'))) ?: 'active';

            Store::query()->updateOrCreate(
                ['name' => $name],
                [
                    'website' => $data['website'] ?? null,
                    'affiliate_link' => $data['affiliate_link'] ?? null,
                    'affiliate_network_id' => $networkId,
                    'registration_email' => $data['registration_email'] ?? null,
                    'login_username' => $data['login_username'] ?? null,
                    'commission_rate' => $data['commission_rate'] !== '' ? $data['commission_rate'] : null,
                    'payment_term_days' => $data['payment_term_days'] !== '' ? $data['payment_term_days'] : null,
                    'currency' => $data['currency'] ?: 'USD',
                    'status' => StoreStatus::tryFrom($status) ?? StoreStatus::Active,
                    'next_payment_date' => ($data['next_payment_date'] ?? '') ?: null,
                    'notes' => $data['notes'] ?? null,
                ],
            );

            $count++;
        }

        fclose($handle);

        return $count;
    }

    public function importUploaded(string $storedPath): int
    {
        $absolute = Storage::disk('local')->path($storedPath);

        if (! is_file($absolute)) {
            $absolute = Storage::path($storedPath);
        }

        return $this->importFromPath($absolute);
    }
}

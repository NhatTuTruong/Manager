<?php

namespace App\Support;

use App\Models\Store;
use Normalizer;

class StoreLookup
{
    public static function find(string $name): ?Store
    {
        $needle = self::normalize($name);

        if ($needle === '') {
            return null;
        }

        $lower = mb_strtolower($needle);

        $match = Store::query()
            ->where(function ($query) use ($lower, $needle): void {
                $query->whereRaw('lower(trim(name)) = ?', [$lower])
                    ->orWhere('name', $needle);
            })
            ->first();

        if ($match) {
            return $match;
        }

        return Store::query()->get()->first(
            fn (Store $store): bool => mb_strtolower(self::normalize($store->name)) === $lower,
        );
    }

    public static function normalize(string $name): string
    {
        $name = preg_replace('/^\xEF\xBB\xBF/u', '', $name) ?? $name;
        $name = str_replace(["\u{00A0}", "\u{200B}", "\u{200C}", "\u{200D}", "\u{FEFF}", "\u{00AD}"], ' ', $name);
        $name = trim($name, " \t\n\r\0\x0B'\"");

        if (class_exists(Normalizer::class)) {
            $normalized = Normalizer::normalize($name, Normalizer::FORM_C);

            if (is_string($normalized) && $normalized !== '') {
                $name = $normalized;
            }
        }

        return trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
    }
}

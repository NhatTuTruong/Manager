<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commissions', function (Blueprint $table): void {
            $table->unsignedInteger('order_count')->nullable()->after('order_reference');
        });

        foreach (DB::table('commissions')->whereNotNull('order_reference')->cursor() as $row) {
            $codes = $this->normalizeOrderReferences($row->order_reference);

            DB::table('commissions')->where('id', $row->id)->update([
                'order_reference' => $codes === [] ? null : json_encode(array_values($codes)),
                'order_count' => $codes === [] ? null : count($codes),
            ]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('commissions')->whereNotNull('order_reference')->cursor() as $row) {
            $codes = $this->normalizeOrderReferences($row->order_reference);

            DB::table('commissions')->where('id', $row->id)->update([
                'order_reference' => $codes === [] ? null : implode(', ', $codes),
            ]);
        }

        Schema::table('commissions', function (Blueprint $table): void {
            $table->dropColumn('order_count');
        });
    }

    /**
     * @return list<string>
     */
    private function normalizeOrderReferences(mixed $value): array
    {
        if (is_array($value)) {
            $parts = $value;
        } else {
            $decoded = json_decode((string) $value, true);
            $parts = is_array($decoded)
                ? $decoded
                : (preg_split('/[\s,;|]+/u', (string) $value) ?: []);
        }

        $codes = [];

        foreach ($parts as $part) {
            $part = trim((string) $part);

            if ($part !== '' && ! in_array($part, $codes, true)) {
                $codes[] = $part;
            }
        }

        return $codes;
    }
};

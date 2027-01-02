<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class AtomicCodeGenerator
{
    public static function next(string $prefix, int $padWidth, string $table, string $column): string
    {
        return DB::transaction(function () use ($prefix, $padWidth, $table, $column) {
            $now = now();
            $row = DB::table('billing_sequences')
                ->where('sequence_key', $prefix)
                ->lockForUpdate()
                ->first();

            if (!$row) {
                $existingMax = DB::table($table)
                    ->where($column, 'like', $prefix . '%')
                    ->pluck($column)
                    ->map(fn ($code) => (int) substr((string) $code, strlen($prefix)))
                    ->max() ?? 0;

                DB::table('billing_sequences')->insertOrIgnore([
                    'sequence_key' => $prefix,
                    'last_number' => $existingMax,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $row = DB::table('billing_sequences')
                    ->where('sequence_key', $prefix)
                    ->lockForUpdate()
                    ->first();
            }

            $next = ((int) ($row->last_number ?? 0)) + 1;
            $code = $prefix . str_pad((string) $next, $padWidth, '0', STR_PAD_LEFT);

            while (DB::table($table)->where($column, $code)->exists()) {
                $next++;
                $code = $prefix . str_pad((string) $next, $padWidth, '0', STR_PAD_LEFT);
            }

            DB::table('billing_sequences')
                ->where('sequence_key', $prefix)
                ->update([
                    'last_number' => $next,
                    'updated_at' => $now,
                ]);

            return $code;
        });
    }
}
